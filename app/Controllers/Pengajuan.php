<?php

namespace App\Controllers;

use App\Models\KreditModel;
use App\Models\KreditUsahaModel;
use App\Models\AgunanModel;
use App\Models\KreditDokumenModel;
use App\Models\SlikModel;
use App\Models\KreditWebcheckModel;
use App\Models\KreditAnalisaModel;
use App\Models\KreditRekeningModel;
use App\Models\KreditKeuanganDscModel;
use App\Models\KreditDisbursementModel;
use App\Models\KomiteModel;
use App\Models\LogAktivitasModel;
use App\Models\SettingReferensiModel;
use App\Services\GeminiAiService;
use App\Models\KreditLaporanKeuanganModel;
use App\Services\LaporanKeuanganService;

class Pengajuan extends BaseController
{
    protected $db;
    protected $kreditModel;
    protected $usahaModel;
    protected $agunanModel;
    protected $dokumenModel;
    protected $slikModel;
    protected $webcheckModel;
    protected $analisaModel;
    protected $rekeningModel;
    protected $keuanganModel;
    protected $disbursementModel;
    protected $komiteModel;
    protected $referensiModel;

    public function __construct()
    {
        $this->db                = \Config\Database::connect();
        $this->kreditModel       = new KreditModel();
        $this->usahaModel        = new KreditUsahaModel();
        $this->agunanModel       = new AgunanModel();
        $this->dokumenModel      = new KreditDokumenModel();
        $this->slikModel         = new SlikModel();
        $this->webcheckModel     = new KreditWebcheckModel();
        $this->analisaModel      = new KreditAnalisaModel();
        $this->rekeningModel     = new KreditRekeningModel();
        $this->keuanganModel     = new KreditKeuanganDscModel();
        $this->disbursementModel = new KreditDisbursementModel();
        $this->komiteModel       = new KomiteModel();
        $this->referensiModel     = new SettingReferensiModel();
    }

    private function cekAuth()
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth');
        }
        return null;
    }

    /**
     * API heartbeat: kembalikan status sesi login saat ini (user_id, jabatan, nama).
     * Dipanggil oleh JS saat tab mendapat fokus kembali untuk mendeteksi
     * perubahan sesi (mis. login role lain di tab baru tanpa logout).
     */
    public function cekSesi()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON([
                'logged_in' => false,
                'message'   => 'Sesi login telah berakhir.',
            ]);
        }
        return $this->response->setJSON([
            'logged_in' => true,
            'user_id'   => session()->get('user_id'),
            'jabatan'   => strtolower(session()->get('jabatan') ?? 'pengusul'),
            'nama'      => session()->get('nama_lengkap') ?? '',
        ]);
    }

    /**
     * Generate format nomor aplikasi dinamis berbasis konfigurasi pengaturan sistem
     */
    private function generateNomorAplikasi(?array $pengaturan = null): string
    {
        try {
            if ($pengaturan === null) {
                $db = \Config\Database::connect();
                $pengaturan = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
            }
            $prefix = !empty($pengaturan['prefix_nomor_aplikasi']) ? trim($pengaturan['prefix_nomor_aplikasi']) : 'CAM';
            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $prefix)) ?: 'CAM';
        } catch (\Throwable $e) {
            $prefix = 'CAM';
        }

        return $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    }

    /**
     * Ambil status keputusan CEO/Direktur terakhir pada tabel komite untuk kredit tertentu.
     */
    private function getKeputusanCeoTerakhir(int $kreditId): ?string
    {
        if ($kreditId <= 0) {
            return null;
        }
        $ceoKm = $this->komiteModel
            ->where('kredit_id', $kreditId)
            ->groupStart()
                ->where('role_approver', 'Direktur Utama / CEO')
                ->orLike('role_approver', 'CEO')
                ->orLike('role_approver', 'Direktur')
            ->groupEnd()
            ->orderBy('komite_id', 'DESC')
            ->first();

        return !empty($ceoKm['status_approval']) ? (string)$ceoKm['status_approval'] : null;
    }

    /**
     * Mengembalikan pesan error jika pengajuan terkunci untuk Pengusul
     * (sudah diputuskan Disetujui / Ditolak oleh CEO; Bersyarat tetap boleh diedit).
     */
    private function guardPengusulTerkunci(array $kredit, bool $allowPetugasSlik = false): ?string
    {
        $jabatan = strtolower(trim((string)(session()->get('jabatan') ?? '')));
        $isPrivileged = ($jabatan === 'superadmin' || $jabatan === 'admin' || strpos($jabatan, 'ceo') !== false || strpos($jabatan, 'direk') !== false || strpos($jabatan, 'review') !== false);
        if ($isPrivileged || ($allowPetugasSlik && strpos($jabatan, 'slik') !== false)) {
            return null;
        }

        $ceoDecision = $this->getKeputusanCeoTerakhir((int)($kredit['kredit_id'] ?? 0));
        if (!isPengajuanTerkunciUntukPengusul($kredit, $ceoDecision)) {
            return null;
        }

        $meta = getStatusPengajuanMeta($ceoDecision ?: $kredit);
        return 'Pengajuan telah diputuskan ' . $meta['label'] . ' oleh CEO dan terkunci. Hanya pengajuan berstatus Bersyarat atau belum final yang dapat diedit oleh Pengusul.';
    }

    /**
     * Guard versi kredit_id untuk endpoint upload/aksi yang menerima kredit_id dari POST.
     */
    private function guardPengusulTerkunciById($kreditId, bool $allowPetugasSlik = false): ?string
    {
        $kid = (int)$kreditId;
        if ($kid <= 0) {
            return null;
        }
        $kredit = $this->kreditModel->find($kid);
        if (!$kredit) {
            return null;
        }
        return $this->guardPengusulTerkunci($kredit, $allowPetugasSlik);
    }

    private function getNormalizedRole(): string
    {
        return strtolower(trim((string)(session()->get('jabatan') ?? '')));
    }

    private function isReviewerOrAdminRole(?string $role = null): bool
    {
        $j = $role ?? $this->getNormalizedRole();
        return ($j === 'superadmin' || $j === 'admin' || strpos($j, 'ceo') !== false || strpos($j, 'direk') !== false || strpos($j, 'review') !== false);
    }

    private function isGlobalRole(?string $role = null): bool
    {
        $j = $role ?? $this->getNormalizedRole();
        return $this->isReviewerOrAdminRole($j) || strpos($j, 'slik') !== false;
    }

    private function isPengusulRole(?string $role = null): bool
    {
        $j = $role ?? $this->getNormalizedRole();
        return ($j === 'pengusul' || strpos($j, 'pengusul') !== false || strpos($j, 'ao') !== false || strpos($j, 'officer') !== false);
    }

    private function isPetugasSlikAktif(): bool
    {
        $row = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        return (int)($row['petugas_slik_aktif'] ?? (($row['ijin_pengusul_isi_slik'] ?? 1) == 0 ? 1 : 0)) === 1;
    }

    /**
     * Cek hak akses terhadap satu record pengajuan kredit (anti-IDOR).
     */
    private function canAccessKredit(array $kredit, bool $allowPetugasSlik = true): bool
    {
        if ($allowPetugasSlik ? $this->isGlobalRole() : $this->isReviewerOrAdminRole()) {
            return true;
        }
        $userId = (int)session()->get('user_id');
        return $userId > 0 && !empty($kredit['user_id']) && (int)$kredit['user_id'] === $userId;
    }

    /**
     * Validasi terpusat otorisasi + status kunci CEO untuk endpoint aksi/upload kredit.
     */
    private function authorizeKreditRequest($kreditId, bool $requireId = false, bool $allowPetugasSlik = false, bool $checkLock = true, bool $allowSlikUnlock = false): array
    {
        if (!session()->get('logged_in')) {
            return ['ok' => false, 'response' => $this->response->setStatusCode(401)->setJSON(['status' => false, 'message' => 'Unauthorized'])];
        }
        $kid = (int)$kreditId;
        if ($kid <= 0) {
            if ($requireId) {
                return ['ok' => false, 'response' => $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => 'ID pengajuan tidak valid.'])];
            }
            if (!$this->isPengusulRole() && !$this->isReviewerOrAdminRole() && !($allowPetugasSlik && $this->isGlobalRole())) {
                return ['ok' => false, 'response' => $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak.'])];
            }
            return ['ok' => true, 'kredit' => null];
        }
        $kredit = $this->kreditModel->find($kid);
        if (!$kredit) {
            return ['ok' => false, 'response' => $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Data pengajuan tidak ditemukan.'])];
        }
        if (!$this->canAccessKredit($kredit, $allowPetugasSlik)) {
            return ['ok' => false, 'response' => $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak: Anda tidak berhak mengakses pengajuan ini.'])];
        }
        if ($checkLock && ($lockMsg = $this->guardPengusulTerkunci($kredit, $allowSlikUnlock))) {
            return ['ok' => false, 'response' => $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => $lockMsg])];
        }
        return ['ok' => true, 'kredit' => $kredit];
    }

    /**
     * Normalisasi relative path berkas upload agar konsisten (uploads/... atau writable/uploads/...).
     */
    private function normalizeStoredUploadPath(string $path): string
    {
        $p = trim(str_replace('\\', '/', $path));
        if ($p === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $p)) {
            $p = (string)(parse_url($p, PHP_URL_PATH) ?? '');
        }
        $p = ltrim(urldecode($p), '/');
        return preg_replace('#^(public/)#', '', $p);
    }

    private function rememberUploadedTempFile(string $relPath): void
    {
        $norm = $this->normalizeStoredUploadPath($relPath);
        if ($norm === '') {
            return;
        }
        $list = session()->get('uploaded_temp_files');
        if (!is_array($list)) {
            $list = [];
        }
        if (!in_array($norm, $list, true)) {
            $list[] = $norm;
            if (count($list) > 100) {
                $list = array_slice($list, -100);
            }
            session()->set('uploaded_temp_files', $list);
        }
    }

    private function isUploadedTempFileOwnedBySession(string $path): bool
    {
        $norm = $this->normalizeStoredUploadPath($path);
        if ($norm === '') {
            return false;
        }
        $list = session()->get('uploaded_temp_files');
        return is_array($list) && in_array($norm, $list, true);
    }

    /**
     * Kumpulkan semua path berkas yang sah dimiliki oleh sebuah kredit_id.
     */
    private function collectKreditFilePaths(array $kredit): array
    {
        $kid = (int)($kredit['kredit_id'] ?? 0);
        if ($kid <= 0) {
            return [];
        }
        $paths = [];
        foreach (['berkas_rekening_koran', 'berkas_slik_pdf', 'berkas_slik_txt', 'slik_ktp_file', 'slik_surat_kuasa_file'] as $col) {
            if (!empty($kredit[$col])) {
                $paths[] = $kredit[$col];
            }
        }
        if (!empty($kredit['daftar_permohonan_slik'])) {
            $slikList = json_decode((string)$kredit['daftar_permohonan_slik'], true);
            if (is_array($slikList)) {
                foreach ($slikList as $row) {
                    foreach (['berkas_pdf', 'berkas_txt'] as $k) {
                        if (!empty($row[$k])) {
                            $paths[] = $row[$k];
                        }
                    }
                    foreach (['file_identitas', 'file_permohonan'] as $fk) {
                        if (!empty($row[$fk]['path'])) {
                            $paths[] = $row[$fk]['path'];
                        }
                    }
                }
            }
        }
        foreach ($this->rekeningModel->where('kredit_id', $kid)->findAll() as $rek) {
            if (!empty($rek['file_rekening'])) {
                $paths[] = $rek['file_rekening'];
            }
        }
        foreach ($this->dokumenModel->where('kredit_id', $kid)->findAll() as $doc) {
            if (!empty($doc['path_file'])) {
                $paths[] = $doc['path_file'];
            }
        }
        if ($wb = $this->webcheckModel->where('kredit_id', $kid)->first()) {
            foreach ($wb as $k => $v) {
                if (is_string($v) && $v !== '' && (str_starts_with($k, 'bukti_') || str_contains($k, 'file') || str_contains($k, 'uploads/'))) {
                    $paths[] = $v;
                }
            }
        }
        if ($keu = $this->keuanganModel->where('kredit_id', $kid)->first()) {
            if (!empty($keu['bukti_pendapatan_lain_rk'])) {
                $dec = json_decode((string)$keu['bukti_pendapatan_lain_rk'], true);
                if (is_array($dec)) {
                    foreach ($dec as $item) {
                        if (!empty($item['path_file'])) {
                            $paths[] = $item['path_file'];
                        } elseif (!empty($item['path'])) {
                            $paths[] = $item['path'];
                        }
                    }
                } else {
                    $paths[] = (string)$keu['bukti_pendapatan_lain_rk'];
                }
            }
        }

        $normalized = [];
        foreach ($paths as $p) {
            $n = $this->normalizeStoredUploadPath((string)$p);
            if ($n !== '') {
                $normalized[] = $n;
            }
        }
        return array_values(array_unique($normalized));
    }

    private function canAccessFilePath(string $resolvedFullPath, ?array $kredit = null): bool
    {
        if ($this->isGlobalRole()) {
            return true;
        }
        $normFull = str_replace('\\', '/', $resolvedFullPath);
        $baseName = basename($normFull);
        if ($kredit !== null) {
            if (!$this->canAccessKredit($kredit, true)) {
                return false;
            }
            foreach ($this->collectKreditFilePaths($kredit) as $allowedRel) {
                if (basename($allowedRel) === $baseName || str_ends_with($normFull, '/' . $allowedRel)) {
                    return true;
                }
            }
        }
        foreach ((session()->get('uploaded_temp_files') ?? []) as $tmpRel) {
            $tmpNorm = $this->normalizeStoredUploadPath((string)$tmpRel);
            if ($tmpNorm !== '' && (basename($tmpNorm) === $baseName || str_ends_with($normFull, '/' . $tmpNorm))) {
                return true;
            }
        }
        // Cari pemilik di DB jika kredit_id tidak disertakan
        $userId = (int)session()->get('user_id');
        if ($userId <= 0) {
            return false;
        }
        $myCredits = $this->kreditModel->where('user_id', $userId)->findAll();
        foreach ($myCredits as $kr) {
            foreach ($this->collectKreditFilePaths($kr) as $allowedRel) {
                if (basename($allowedRel) === $baseName || str_ends_with($normFull, '/' . $allowedRel)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Sanitize nama file asli klien sebelum disimpan atau ditampilkan.
     */
    private function sanitizeClientFilename(string $name): string
    {
        $base = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $name));
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"|?*]/', '', $base);
        $clean = trim((string)$clean);
        if ($clean === '') {
            return 'dokumen';
        }
        return mb_substr($clean, 0, 180);
    }

    /**
     * Validasi file upload berbasis ekstensi, ukuran, server MIME, dan magic bytes.
     */
    private function validateUploadedFileContent(string $tmpPath, string $ext, string $detectedMime, int $size, array $allowedExt, int $maxBytes): array
    {
        $ext = strtolower(trim($ext));
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'message' => 'Format file tidak diizinkan.'];
        }
        if ($size <= 0 || $size > $maxBytes) {
            $mb = round($maxBytes / (1024 * 1024), 1);
            return ['ok' => false, 'message' => "Ukuran file melebihi batas maksimal {$mb} MB atau file kosong."];
        }
        if (!is_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Berkas sementara upload tidak ditemukan.'];
        }

        $head = (string)@file_get_contents($tmpPath, false, null, 0, 4096);
        if ($head === '') {
            return ['ok' => false, 'message' => 'Berkas kosong atau tidak dapat dibaca.'];
        }

        $mime = strtolower(trim($detectedMime));
        $mimeMap = [
            'pdf'  => ['application/pdf', 'application/x-pdf', 'application/octet-stream'],
            'jpg'  => ['image/jpeg', 'image/jpg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/jpg', 'image/pjpeg'],
            'png'  => ['image/png', 'image/x-png'],
            'webp' => ['image/webp'],
            'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/octet-stream'],
            'txt'  => ['text/plain', 'application/json', 'text/x-json', 'application/octet-stream'],
        ];

        $allowedMimes = $mimeMap[$ext] ?? [];
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            return ['ok' => false, 'message' => 'Tipe konten berkas tidak sesuai dengan ekstensi .' . $ext . '.'];
        }

        if ($ext === 'pdf') {
            if (!str_contains(substr($head, 0, 1024), '%PDF-')) {
                return ['ok' => false, 'message' => 'Berkas bukan dokumen PDF yang valid.'];
            }
        } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $imgInfo = @getimagesize($tmpPath);
            $typeMap = [
                'jpg'  => [IMAGETYPE_JPEG],
                'jpeg' => [IMAGETYPE_JPEG],
                'png'  => [IMAGETYPE_PNG],
                'webp' => defined('IMAGETYPE_WEBP') ? [IMAGETYPE_WEBP] : [],
            ];
            if (!$imgInfo || (!empty($typeMap[$ext]) && !in_array($imgInfo[2], $typeMap[$ext], true))) {
                return ['ok' => false, 'message' => 'Berkas gambar rusak atau bukan format ' . strtoupper($ext) . ' yang valid.'];
            }
        } elseif (in_array($ext, ['docx', 'xlsx'], true)) {
            if (substr($head, 0, 4) !== "PK\x03\x04") {
                return ['ok' => false, 'message' => 'Berkas dokumen Office tidak valid.'];
            }
        } elseif (in_array($ext, ['doc', 'xls'], true)) {
            if (substr($head, 0, 4) !== "\xD0\xCF\x11\xE0") {
                return ['ok' => false, 'message' => 'Berkas dokumen Office biner tidak valid.'];
            }
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            if (str_contains($head, "\0") || preg_match('/<\?php|<!doctype\s+html|<html\b|<script\b/i', $head)) {
                return ['ok' => false, 'message' => 'Isi berkas teks mengandung konten yang tidak diizinkan.'];
            }
        }

        return ['ok' => true, 'ext' => $ext, 'mime' => $mime ?: ($allowedMimes[0] ?? 'application/octet-stream')];
    }

    /**
     * Cegah CSV / Excel Formula Injection pada ekspor spreadsheet.
     */
    private function sanitizeCsvCell($val): string
    {
        $str = (string)($val ?? '');
        if ($str === '') {
            return '';
        }
        if (is_numeric($str)) {
            return $str;
        }
        $trimmed = ltrim($str);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    private function isRoleExcludedDraft(string $jabatan): bool
    {
        helper('status');
        $role = strtolower(trim($jabatan));
        return strpos($role, 'review') !== false || isCeoOrDirekturJabatan($role);
    }

    private function classifyTipeDebiturKey(?string $jenisDebitur): string
    {
        $jdRaw = trim((string)($jenisDebitur ?? ''));
        if ($jdRaw === '') {
            return 'perorangan';
        }
        $isBadan = (
            stripos($jdRaw, 'badan') !== false
            || stripos($jdRaw, 'pt') !== false
            || stripos($jdRaw, 'cv') !== false
            || stripos($jdRaw, 'koperasi') !== false
            || stripos($jdRaw, 'yayasan') !== false
            || stripos($jdRaw, 'firma') !== false
        );
        return $isBadan ? 'badan_usaha' : 'perorangan';
    }

    /**
     * Resolusi batas tanggal & label rentang waktu untuk filter/ekspor agar konsisten dengan frontend.
     *
     * @return array{rentang: string, start: ?string, end: ?string, label: string}
     */
    private function resolveDateRangeFilter(string $rentang = 'semua', ?string $tglMulai = null, ?string $tglSelesai = null): array
    {
        $rentang = strtolower(trim($rentang)) ?: 'semua';
        $isIso   = static fn (?string $d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;

        $explicitStart = $isIso($tglMulai) ? $tglMulai : null;
        $explicitEnd   = $isIso($tglSelesai) ? $tglSelesai : null;

        $today      = date('Y-m-d');
        $start      = null;
        $end        = null;
        $baseLabel  = 'Semua Rentang Waktu';

        switch ($rentang) {
            case 'hari_ini':
                $start     = $explicitStart ?? $today;
                $end       = $explicitEnd ?? $today;
                $baseLabel = 'Hari Ini';
                break;
            case '7_hari':
                $start     = $explicitStart ?? date('Y-m-d', strtotime('-7 days'));
                $end       = $explicitEnd ?? $today;
                $baseLabel = '7 Hari Terakhir';
                break;
            case '30_hari':
                $start     = $explicitStart ?? date('Y-m-d', strtotime('-30 days'));
                $end       = $explicitEnd ?? $today;
                $baseLabel = '30 Hari Terakhir';
                break;
            case 'bulan_ini':
                $start     = $explicitStart ?? date('Y-m-01');
                $end       = $explicitEnd ?? date('Y-m-t');
                $baseLabel = 'Bulan Ini';
                break;
            case 'bulan_lalu':
                $firstPrev = date('Y-m-01', strtotime('first day of last month'));
                $start     = $explicitStart ?? $firstPrev;
                $end       = $explicitEnd ?? date('Y-m-t', strtotime($firstPrev));
                $baseLabel = 'Bulan Lalu';
                break;
            case 'tahun_ini':
                $y         = date('Y');
                $start     = $explicitStart ?? ($y . '-01-01');
                $end       = $explicitEnd ?? ($y . '-12-31');
                $baseLabel = 'Tahun Ini';
                break;
            case 'custom':
                $start     = $explicitStart;
                $end       = $explicitEnd;
                $baseLabel = 'Kustom Rentang Tanggal';
                break;
            default:
                $rentang   = 'semua';
                $start     = null;
                $end       = null;
                $baseLabel = 'Semua Rentang Waktu';
                break;
        }

        if ($start !== null && $end !== null && $start > $end) {
            [$start, $end] = [$end, $start];
        }

        $label = $baseLabel;
        if ($start !== null && $end !== null) {
            $label .= ' (' . date('d M Y', strtotime($start)) . ' s/d ' . date('d M Y', strtotime($end)) . ')';
        } elseif ($start !== null) {
            $label .= ' (Mulai ' . date('d M Y', strtotime($start)) . ')';
        } elseif ($end !== null) {
            $label .= ' (Sampai ' . date('d M Y', strtotime($end)) . ')';
        }

        return [
            'rentang' => $rentang,
            'start'   => $start,
            'end'     => $end,
            'label'   => $label,
        ];
    }

    /**
     * Ambil & perkaya daftar pengajuan sesuai hak akses peran serta filter opsional.
     * Pengusul tetap melihat pengajuan Draft miliknya; CEO & Reviewer tidak pernah melihat Draft.
     *
     * @return array{rows: array, filter: array, hide_draft_role: bool}
     */
    private function fetchDaftarKreditByRole(
        string $rentang = 'semua',
        ?string $tglMulai = null,
        ?string $tglSelesai = null,
        string $tipeDebitur = 'semua',
        string $search = ''
    ): array {
        helper('status');

        $userId          = session()->get('user_id');
        $jabatan         = strtolower(trim((string)(session()->get('jabatan') ?? '')));
        $hideDraftRole   = $this->isRoleExcludedDraft($jabatan);
        $isSuperadmin    = ($jabatan === 'superadmin');

        if ($isSuperadmin) {
            $daftarKredit = $this->kreditModel->orderBy('created_at', 'DESC')->findAll();
        } elseif ($hideDraftRole) {
            $daftarKredit = $this->kreditModel
                ->where('status_pengajuan IS NOT NULL', null, false)
                ->where('status_pengajuan !=', '')
                ->where('status_pengajuan !=', 'Draft')
                ->where('status_pengajuan !=', 'draft')
                ->orderBy('created_at', 'DESC')
                ->findAll();
        } elseif (strpos($jabatan, 'slik') !== false) {
            $pengaturan = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
            $ijinSlik = (int)($pengaturan['ijin_pengusul_isi_slik'] ?? 1);
            if ($ijinSlik === 0) {
                $daftarKredit = $this->kreditModel->groupStart()
                                                  ->whereIn('status_slik', ['Menunggu Pengecekan', 'Terbit'])
                                                  ->orWhere('status_pengajuan !=', 'Draft')
                                                  ->groupEnd()
                                                  ->orderBy('created_at', 'DESC')->findAll();
            } else {
                $daftarKredit = $this->kreditModel->orderBy('created_at', 'DESC')->findAll();
            }
        } else {
            // Pengusul hanya melihat pengajuan miliknya (termasuk Draft)
            $daftarKredit = $this->kreditModel->where('user_id', $userId)->orderBy('created_at', 'DESC')->findAll();
        }

        $kreditIds      = !empty($daftarKredit) ? array_column($daftarKredit, 'kredit_id') : [];
        $mapAnalisa     = [];
        $komiteByKredit = [];

        if (!empty($kreditIds)) {
            $semuaAnalisa = $this->analisaModel->whereIn('kredit_id', $kreditIds)->findAll();
            foreach ($semuaAnalisa as $a) {
                $mapAnalisa[$a['kredit_id']] = $a;
            }

            $semuaKomite = $this->komiteModel->whereIn('kredit_id', $kreditIds)->orderBy('komite_id', 'DESC')->findAll();
            foreach ($semuaKomite as $km) {
                $komiteByKredit[$km['kredit_id']][] = $km;
            }
        }

        $statusFinalList = ['Disetujui', 'Disetujui Bersyarat', 'Bersyarat', 'Ditolak', 'Revisi', 'Kembalikan untuk Revisi'];
        $dateFilter      = $this->resolveDateRangeFilter($rentang, $tglMulai, $tglSelesai);
        $tipeDebiturNorm = strtolower(trim($tipeDebitur)) ?: 'semua';
        $searchTerm      = strtolower(trim($search));
        $hasDateBound    = ($dateFilter['start'] !== null || $dateFilter['end'] !== null);

        $filteredRows = [];
        foreach ($daftarKredit as $k) {
            $listKm = $komiteByKredit[$k['kredit_id']] ?? [];
            $ceoKm  = null;
            $revKm  = null;

            foreach ($listKm as $itemKm) {
                $roleAp = strtolower($itemKm['role_approver'] ?? '');
                if ((strpos($roleAp, 'ceo') !== false || strpos($roleAp, 'direk') !== false) && !$ceoKm) {
                    $ceoKm = $itemKm;
                } elseif (strpos($roleAp, 'ceo') === false && strpos($roleAp, 'direk') === false && !$revKm) {
                    $revKm = $itemKm;
                }
            }

            $isStatusFinal = in_array($k['status_pengajuan'] ?? '', $statusFinalList, true);

            if ($ceoKm) {
                $k['status_komite']    = $ceoKm['status_approval'];
                $k['catatan_reviewer'] = !empty($ceoKm['catatan_approval']) ? $ceoKm['catatan_approval'] : ($revKm['catatan_approval'] ?? '');
                $k['nama_reviewer']    = $ceoKm['nama_approver'] ?: 'Direktur Utama / CEO';
                $k['role_approver']    = $ceoKm['role_approver'] ?: 'Direktur Utama / CEO';
                $k['tanggal_review']   = !empty($ceoKm['tanggal_approval']) ? $ceoKm['tanggal_approval'] : (!empty($ceoKm['created_at']) ? date('Y-m-d', strtotime($ceoKm['created_at'])) : '');
                $k['is_ceo_decision']  = true;
            } elseif ($isStatusFinal) {
                $k['status_komite']    = $k['status_pengajuan'];
                $k['catatan_reviewer'] = !empty($revKm['catatan_approval']) ? $revKm['catatan_approval'] : '';
                $k['nama_reviewer']    = !empty($revKm['nama_approver']) ? $revKm['nama_approver'] . ' (Pengesahan CEO)' : 'Direktur Utama / CEO';
                $k['role_approver']    = 'Direktur Utama / CEO';
                $k['tanggal_review']   = !empty($k['updated_at']) ? date('Y-m-d', strtotime($k['updated_at'])) : date('Y-m-d');
                $k['is_ceo_decision']  = true;
            } elseif ($revKm) {
                $k['status_komite']    = $revKm['status_approval'];
                $k['catatan_reviewer'] = $revKm['catatan_approval'] ?? '';
                $k['nama_reviewer']    = $revKm['nama_approver'] ?: 'Reviewer / Analis Senior';
                $k['role_approver']    = $revKm['role_approver'] ?: 'Reviewer / Analis Senior';
                $k['tanggal_review']   = !empty($revKm['tanggal_approval']) ? $revKm['tanggal_approval'] : (!empty($revKm['created_at']) ? date('Y-m-d', strtotime($revKm['created_at'])) : '');
                $k['is_ceo_decision']  = false;
            } else {
                $k['status_komite']    = $k['status_pengajuan'] ?? 'Draft';
                $k['catatan_reviewer'] = '';
                $k['nama_reviewer']    = '-';
                $k['role_approver']    = '-';
                $k['tanggal_review']   = '';
                $k['is_ceo_decision']  = false;
            }

            $k['sudah_ada_sk'] = in_array($k['status_komite'], $statusFinalList, true) || $isStatusFinal;

            if (!empty($k['status_komite']) && in_array($k['status_komite'], $statusFinalList, true)) {
                $k['status_pengajuan'] = $k['status_komite'];
            }

            $stMeta = getStatusPengajuanMeta($k);

            // Penjagaan berlapis: CEO dan Reviewer tidak pernah melihat berkas berstatus Draft
            if ($hideDraftRole && ($stMeta['key'] === 'draft' || strtolower(trim((string)($k['status_pengajuan'] ?? ''))) === 'draft')) {
                continue;
            }

            $an = $mapAnalisa[$k['kredit_id']] ?? null;
            $k['skor_ai']               = !empty($an['skor_kelayakan_ai']) ? (int)$an['skor_kelayakan_ai'] : null;
            $k['rekomendasi_ai']        = !empty($an['rekomendasi_keputusan_ai']) ? $an['rekomendasi_keputusan_ai'] : '';
            $k['rekomendasi_plafon_ai'] = !empty($an['rekomendasi_plafon_ai']) ? (float)$an['rekomendasi_plafon_ai'] : null;
            $k['analisis_risiko_ai']    = !empty($an['analisis_risiko_ai']) ? $an['analisis_risiko_ai'] : '';

            $rawCreated = !empty($k['created_at']) ? (string)$k['created_at'] : '';
            $tsCreated  = $rawCreated !== '' ? strtotime($rawCreated) : false;
            $tglIso     = $tsCreated !== false ? date('Y-m-d', $tsCreated) : '';
            $tglDisplay = $tsCreated !== false ? date('d M Y', $tsCreated) : '-';

            $tipeKey            = $this->classifyTipeDebiturKey($k['jenis_debitur'] ?? '');
            $k['tanggal_iso']     = $tglIso;
            $k['tanggal_display'] = $tglDisplay;
            $k['tipe_debitur_key'] = $tipeKey;
            $k['status_meta']     = $stMeta;
            $k['status_key']      = $stMeta['key'];
            $k['status_label']    = $stMeta['label'];

            $plafonFormatted = 'Rp ' . number_format((float)($k['plafon_pengajuan'] ?? 0), 0, ',', '.');
            $tipeLabelText   = ($tipeKey === 'badan_usaha') ? 'Badan Usaha' : 'Perorangan';
            $searchHaystack  = strtolower(implode(' ', [
                $tglDisplay,
                $k['nomor_aplikasi'] ?? '',
                $k['tipe_aplikasi'] ?? 'Fasilitas Baru',
                $k['nama_debitur'] ?? '',
                $k['nama_usaha'] ?? '',
                $k['jenis_debitur'] ?? '',
                $tipeLabelText,
                $plafonFormatted,
                $k['skema_pembayaran'] ?? 'Balloon',
                (string)($k['tenor_bulan'] ?? 12) . ' Bulan',
                $k['jenis_jaminan'] ?? 'On Hand',
                $stMeta['label'],
            ]));
            $k['search_haystack'] = $searchHaystack;

            if ($hasDateBound) {
                if ($tglIso === '') {
                    continue;
                }
                if ($dateFilter['start'] !== null && $tglIso < $dateFilter['start']) {
                    continue;
                }
                if ($dateFilter['end'] !== null && $tglIso > $dateFilter['end']) {
                    continue;
                }
            }

            if ($tipeDebiturNorm !== 'semua' && $tipeKey !== $tipeDebiturNorm) {
                continue;
            }

            if ($searchTerm !== '' && strpos($searchHaystack, $searchTerm) === false) {
                continue;
            }

            $filteredRows[] = $k;
        }

        return [
            'rows'            => $filteredRows,
            'filter'          => $dateFilter,
            'hide_draft_role' => $hideDraftRole,
        ];
    }

    public function index()
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $dataset      = $this->fetchDaftarKreditByRole();
        $daftarKredit = $dataset['rows'];

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [
            'nama_aplikasi' => 'OTW Credit Engine & CAM',
            'nama_lembaga'  => 'PT BPR / Lembaga Pembiayaan',
            'logo_aplikasi' => ''
        ];

        $data = [
            'title'             => 'Daftar Pengajuan Kredit | ' . ($pengaturanSistem['nama_aplikasi'] ?? 'Credit Engine'),
            'nama_lengkap'      => session()->get('nama_lengkap'),
            'jabatan'           => session()->get('jabatan'),
            'daftar_kredit'     => $daftarKredit,
            'hide_draft_role'   => $dataset['hide_draft_role'],
            'server_today'      => date('Y-m-d'),
            'referensi'         => $this->referensiModel->where('is_active', 1)->orderBy('urutan', 'ASC')->findAll(),
            'pengaturan_sistem' => $pengaturanSistem,
            'laporan_keuangan'  => [],
        ];

        return view('pengajuan/index', $data);
    }

    /**
     * Download Ekspor PDF Daftar Pengajuan Kredit (menghormati filter aktif & aturan Draft per peran)
     */
    public function downloadPdf()
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $rentang    = (string)($this->request->getGet('rentang') ?? 'semua');
        $tglMulai   = $this->request->getGet('tgl_mulai');
        $tglSelesai = $this->request->getGet('tgl_selesai');
        $tipe       = (string)($this->request->getGet('tipe') ?? 'semua');
        $search     = (string)($this->request->getGet('q') ?? '');

        $dataset      = $this->fetchDaftarKreditByRole(
            $rentang,
            is_string($tglMulai) ? $tglMulai : null,
            is_string($tglSelesai) ? $tglSelesai : null,
            $tipe,
            $search
        );
        $daftarKredit = $dataset['rows'];
        $filterInfo   = $dataset['filter'];

        $pengaturanSistem = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [
            'nama_aplikasi' => 'OTW Kredit',
            'nama_lembaga'  => 'Lembaga Pembiayaan',
        ];

        $jabatanRaw   = (string)(session()->get('jabatan') ?? '');
        $jabatanLabel = (strtolower(trim($jabatanRaw)) === 'pengusul') ? 'Petugas Pengusul' : ($jabatanRaw ?: '-');
        $tipeLabels   = [
            'semua'       => 'Semua Tipe Debitur',
            'perorangan'  => 'Perorangan',
            'badan_usaha' => 'Badan Usaha',
        ];
        $tipeNorm = strtolower(trim($tipe)) ?: 'semua';

        $pdfLib = new \App\Libraries\DaftarPengajuanPdf($daftarKredit, [
            'nama_aplikasi'   => $pengaturanSistem['nama_aplikasi'] ?? 'OTW Kredit',
            'nama_lembaga'    => $pengaturanSistem['nama_lembaga'] ?? 'Lembaga Pembiayaan',
            'dicetak_oleh'    => (string)(session()->get('nama_lengkap') ?? '-'),
            'jabatan_label'   => $jabatanLabel,
            'printed_at'      => date('d M Y H:i'),
            'rentang_label'   => $filterInfo['label'],
            'tipe_label'      => $tipeLabels[$tipeNorm] ?? 'Semua Tipe Debitur',
            'search_query'    => trim($search),
            'hide_draft_role' => $dataset['hide_draft_role'],
        ]);

        $pdfContent = $pdfLib->generate();
        $filename   = 'Daftar_Pengajuan_Kredit_' . date('Ymd_His') . '.pdf';

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Content-Length', (string)strlen($pdfContent))
            ->setBody($pdfContent);
    }

    /**
     * Download Ekspor Data Pengajuan Kredit ke PDF (?format=pdf) atau CSV (default untuk backup Superadmin)
     */
    public function download()
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        if (strtolower(trim((string)($this->request->getGet('format') ?? ''))) === 'pdf') {
            return $this->downloadPdf();
        }

        $rentang    = (string)($this->request->getGet('rentang') ?? 'semua');
        $tglMulai   = $this->request->getGet('tgl_mulai');
        $tglSelesai = $this->request->getGet('tgl_selesai');
        $tipe       = (string)($this->request->getGet('tipe') ?? 'semua');
        $search     = (string)($this->request->getGet('q') ?? '');

        $dataset      = $this->fetchDaftarKreditByRole(
            $rentang,
            is_string($tglMulai) ? $tglMulai : null,
            is_string($tglSelesai) ? $tglSelesai : null,
            $tipe,
            $search
        );
        $daftarKredit = $dataset['rows'];

        $filename = 'Daftar_Pengajuan_Kredit_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            'No',
            'No. Aplikasi',
            'Tipe Aplikasi',
            'Nama Debitur',
            'Nama Usaha',
            'Jenis Debitur',
            'Plafon Pinjaman (Rp)',
            'Tenor (Bulan)',
            'Skema Pembayaran',
            'Bunga per Bulan (%)',
            'Jenis Jaminan',
            'Status Pengajuan',
            'Tanggal Buat'
        ], ';');

        $no = 1;
        foreach ($daftarKredit as $row) {
            fputcsv($output, [
                $no++,
                $this->sanitizeCsvCell($row['nomor_aplikasi'] ?? '-'),
                $this->sanitizeCsvCell($row['tipe_aplikasi'] ?? 'Fasilitas Baru'),
                $this->sanitizeCsvCell($row['nama_debitur'] ?? '-'),
                $this->sanitizeCsvCell($row['nama_usaha'] ?? '-'),
                $this->sanitizeCsvCell($row['jenis_debitur'] ?? 'Individu'),
                (float)($row['plafon_pengajuan'] ?? 0),
                (int)($row['tenor_bulan'] ?? 12),
                $this->sanitizeCsvCell($row['skema_pembayaran'] ?? 'Installment'),
                (float)($row['bunga_per_bulan'] ?? 0),
                $this->sanitizeCsvCell($row['jenis_jaminan'] ?? 'On Hand'),
                $this->sanitizeCsvCell($row['status_pengajuan'] ?? 'Draft'),
                $this->sanitizeCsvCell($row['created_at'] ?? '-')
            ], ';');
        }

        fclose($output);
        exit;
    }

    public function baru()
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        // Validasi Hak Akses: Pembuatan pengajuan kredit HANYA untuk Staf Pengusul (AO)
        $jabatan = strtolower(session()->get('jabatan') ?? '');
        $isPengusul = ($jabatan === 'pengusul' || strpos($jabatan, 'pengusul') !== false || strpos($jabatan, 'ao') !== false || strpos($jabatan, 'officer') !== false);
        if (!$isPengusul) {
            return redirect()->to('/dashboard')->with('error', 'Pembuatan berkas pengajuan kredit baru hanya diperuntukkan bagi Staf Pengusul (AO).');
        }

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];

        $nomorAplikasi = $this->generateNomorAplikasi($pengaturanSistem);

        $jenisDebitur = $this->request->getGet('tipe') ?? 'perorangan';
        $viewFolder = (stripos($jenisDebitur, 'badan') !== false) ? 'badan_usaha' : 'perorangan';

        $data = [
            'title'             => 'Form Pengajuan & Analisa Kredit (' . (($viewFolder === 'badan_usaha') ? 'Badan Usaha' : 'Perorangan') . ')',
            'view_folder'       => $viewFolder,
            'nama_lengkap'      => session()->get('nama_lengkap'),
            'jabatan'           => session()->get('jabatan'),
            'kredit_id'         => null,
            'nomor_aplikasi'    => $nomorAplikasi,
            'kredit'            => [],
            'agunan'            => [],
            'daftar_usaha'      => [],
            'daftar_karyawan'   => [],
            'slik'              => [],
            'webcheck'          => [],
            'analisa'           => [],
            'rekening'          => [],
            'keuangan'          => [],
            'disbursement'      => [],
            'dokumen'           => [],
            'komite'            => [],
            'referensi'         => $this->referensiModel->where('is_active', 1)->orderBy('urutan', 'ASC')->findAll(),
            'pengaturan_sistem' => $pengaturanSistem,
            'laporan_keuangan'  => [],
        ];

        return view('pengajuan/' . $viewFolder . '/form', $data);
    }

    public function edit($id = null)
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            return redirect()->to('/pengajuan')->with('error', 'Data pengajuan tidak ditemukan.');
        }

        // Pengusul hanya dapat mengakses pengajuan miliknya sendiri
        if (!$this->canAccessKredit($kredit, true)) {
            return redirect()->to('/pengajuan')->with('error', 'Akses ditolak: Anda hanya dapat mengakses dan mengedit pengajuan yang Anda buat sendiri.');
        }

        // Pengusul tidak dapat mengedit lagi jika CEO sudah memutuskan Disetujui atau Ditolak (kecuali Bersyarat)
        if ($lockMsg = $this->guardPengusulTerkunci($kredit)) {
            return redirect()->to('/dashboard')->with('error', $lockMsg);
        }

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];

        $rawJd = $kredit['jenis_debitur'] ?? 'Perorangan';
        $viewFolder = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false) ? 'badan_usaha' : 'perorangan';

        // Pastikan skema tabel kredit_rekening & kredit_keuangan_dsc lengkap
        $this->ensureRekeningSchema($this->db);
        $this->ensureKeuanganSchema($this->db);

        // Auto-link file_rekening jika kosong di kredit_rekening (hanya jika berkas rekening fisik benar-benar ada)
        $rekeningList = $this->rekeningModel->where('kredit_id', $id)->findAll();
        $dokumenList  = $this->dokumenModel->where('kredit_id', $id)->findAll();
        $globalFileRk = $kredit['berkas_rekening_koran'] ?? '';
        $candidateFile = ($globalFileRk !== '' && $this->resolveBerkasPath($globalFileRk) !== null) ? $globalFileRk : '';
        if (empty($candidateFile) && !empty($dokumenList)) {
            foreach ($dokumenList as $doc) {
                $kat = strtolower($doc['kategori_dokumen'] ?? '');
                $namaF = strtolower($doc['nama_file_asli'] ?? '');
                $pathF = $doc['path_file'] ?? '';
                if (!empty($pathF) && (strpos($kat, 'rekening') !== false || strpos($namaF, 'rekening') !== false || strpos($namaF, 'mutasi') !== false || strpos($namaF, 'koran') !== false)) {
                    if ($this->resolveBerkasPath($pathF) !== null) {
                        $candidateFile = $pathF;
                        break;
                    }
                }
            }
        }
        if (!empty($candidateFile) && !empty($rekeningList)) {
            foreach ($rekeningList as $rRow) {
                $rowId = $rRow['id'] ?? ($rRow['rekening_id'] ?? null);
                if (empty($rRow['file_rekening']) && !empty($rowId)) {
                    $this->rekeningModel->update($rowId, ['file_rekening' => $candidateFile]);
                }
            }
            $rekeningList = $this->rekeningModel->where('kredit_id', $id)->findAll();
        }

        $keuangan = $this->keuanganModel->where('kredit_id', $id)->first() ?? [];
        $laporanKeuangan = (new KreditLaporanKeuanganModel())->where('kredit_id', $id)->first() ?? [];

        // Hitung hasil laporan aktual yang selalu sinkron dengan input langkah-langkah
        $slikList     = $this->slikModel->where('kredit_id', $id)->findAll();
        $hasilAktual  = $this->hitungHasilLaporanAktual($id, $kredit, $viewFolder, $keuangan, $rekeningList, $slikList);
        $laporanKeuangan = [
            'kredit_id'    => $id,
            'tipe_pemohon' => $viewFolder,
            'json_laporan' => json_encode($hasilAktual),
            'generated_at' => date('Y-m-d H:i:s'),
            'status_neraca'=> $hasilAktual['validasi']['status_neraca'] ?? 'Seimbang',
        ];

        $data = [
            'title'             => 'Edit Analisa Kredit - ' . $kredit['nomor_aplikasi'] . ' (' . (($viewFolder === 'badan_usaha') ? 'Badan Usaha' : 'Perorangan') . ')',
            'view_folder'       => $viewFolder,
            'nama_lengkap'      => session()->get('nama_lengkap'),
            'jabatan'           => session()->get('jabatan'),
            'kredit_id'         => $id,
            'nomor_aplikasi'    => $kredit['nomor_aplikasi'],
            'kredit'            => $kredit,
            'agunan'            => $this->agunanModel->where('kredit_id', $id)->findAll(),
            'daftar_usaha'      => $this->usahaModel->where('kredit_id', $id)->orderBy('id', 'ASC')->findAll(),
            'daftar_karyawan'   => !empty($kredit['daftar_karyawan']) ? json_decode($kredit['daftar_karyawan'], true) : [],
            'slik'              => $this->slikModel->where('kredit_id', $id)->findAll(),
            'webcheck'          => $this->webcheckModel->where('kredit_id', $id)->first() ?? [],
            'analisa'           => $this->analisaModel->where('kredit_id', $id)->first() ?? [],
            'rekening'          => $this->rekeningModel->where('kredit_id', $id)->findAll(),
            'keuangan'          => $keuangan,
            'disbursement'      => $this->disbursementModel->where('kredit_id', $id)->first() ?? [],
            'dokumen'           => $this->dokumenModel->where('kredit_id', $id)->findAll(),
            'komite'            => $this->komiteModel->where('kredit_id', $id)->findAll(),
            'referensi'         => $this->referensiModel->where('is_active', 1)->orderBy('urutan', 'ASC')->findAll(),
            'pengaturan_sistem' => $pengaturanSistem,
            'laporan_keuangan'  => $laporanKeuangan,
        ];

        return view('pengajuan/' . $viewFolder . '/form', $data);
    }

    public function simpan()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Sesi berakhir, silakan login ulang']);
        }

        $input    = $this->request->getPost();
        $userId   = session()->get('user_id');
        $jabatan  = strtolower(session()->get('jabatan') ?? '');
        $isReviewer = ($jabatan === 'superadmin' || strpos($jabatan, 'review') !== false || strpos($jabatan, 'direk') !== false || strpos($jabatan, 'ceo') !== false);
        $kreditId = !empty($input['kredit_id']) ? $input['kredit_id'] : null;

        // Cegah Duplicate Entry nomor_aplikasi akibat klik ganda / autosave paralel saat kredit_id masih kosong
        $reqNomorApp = trim($input['nomor_aplikasi'] ?? '');
        if (!$kreditId && !empty($reqNomorApp)) {
            $dupApp = $this->kreditModel->where('nomor_aplikasi', $reqNomorApp)->first();
            if ($dupApp) {
                if ($isReviewer || $dupApp['user_id'] == $userId) {
                    $kreditId = $dupApp['kredit_id'];
                } else {
                    $input['nomor_aplikasi'] = $this->generateNomorAplikasi();
                }
            }
        }

        // Tentukan status pengajuan yang sah
        $statusPengajuan = 'Draft';
        if ($kreditId) {
            $existing = $this->kreditModel->find($kreditId);
            if (!$existing) {
                return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Data pengajuan tidak ditemukan']);
            }
            if (!$this->canAccessKredit($existing, false)) {
                return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak: Anda hanya dapat memperbarui pengajuan milik Anda sendiri']);
            }
            if ($lockMsg = $this->guardPengusulTerkunci($existing)) {
                return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => $lockMsg]);
            }
            $userIdPembuat = $existing['user_id'];

            // Pertahankan status komite / antrean review / keputusan CEO untuk non-Reviewer
            $existingStLower = strtolower(trim((string)($existing['status_pengajuan'] ?? '')));
            $protectedStatuses = [
                'diajukan',
                'disetujui',
                'disetujui bersyarat',
                'bersyarat',
                'ditolak',
                'menunggu keputusan ceo',
                'menunggu review',
                'ditinjau reviewer',
            ];
            if (!$isReviewer && in_array($existingStLower, $protectedStatuses, true)) {
                $statusPengajuan = $existing['status_pengajuan'];
            } else {
                $reqStatus = trim((string)($input['status_pengajuan'] ?? $existing['status_pengajuan'] ?? 'Draft'));
                if (!$isReviewer) {
                    $reqLower = strtolower($reqStatus);
                    if ($reqLower === 'diajukan') {
                        $statusPengajuan = 'Diajukan';
                    } elseif ($reqLower === 'revisi') {
                        $statusPengajuan = 'Revisi';
                    } else {
                        $statusPengajuan = ($existingStLower === 'revisi') ? 'Revisi' : 'Draft';
                    }
                } else {
                    $statusPengajuan = $reqStatus ?: ($existing['status_pengajuan'] ?? 'Draft');
                }
            }
        } else {
            if (!$this->isPengusulRole() && !$isReviewer) {
                return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak: Role Anda tidak diizinkan membuat pengajuan baru.']);
            }
            $userIdPembuat = $userId;
            $reqStatus = trim((string)($input['status_pengajuan'] ?? 'Draft'));
            if (!$isReviewer) {
                $statusPengajuan = (strtolower($reqStatus) === 'diajukan') ? 'Diajukan' : 'Draft';
            } else {
                $statusPengajuan = $reqStatus ?: 'Draft';
            }
        }

        // Ambil data usaha pertama jika dikirim sebagai array dinamis usaha
        $firstUsaha = (!empty($input['usaha']) && is_array($input['usaha'])) ? ($input['usaha'][0] ?? []) : [];
        $valNamaUsaha = !empty($firstUsaha['nama_usaha']) ? $firstUsaha['nama_usaha'] : ($input['nama_usaha'] ?? '');
        $valJenisPekerjaan = !empty($firstUsaha['jenis_pekerjaan']) ? $firstUsaha['jenis_pekerjaan'] : ($input['jenis_pekerjaan'] ?? '');
        $valStatusPekerjaan = !empty($firstUsaha['status_pekerjaan']) ? $firstUsaha['status_pekerjaan'] : ($input['status_pekerjaan'] ?? '');
        $valBidangUsaha = !empty($firstUsaha['bidang_usaha']) ? $firstUsaha['bidang_usaha'] : ($input['bidang_usaha'] ?? ($input['jenis_usaha'] ?? ''));
        $valJabatan = !empty($firstUsaha['jabatan']) ? $firstUsaha['jabatan'] : ($input['jabatan'] ?? '');
        $valLamaUsaha = !empty($firstUsaha['lama_usaha']) ? $firstUsaha['lama_usaha'] : ($input['lama_usaha'] ?? '');
        $valAlamatUsaha = !empty($firstUsaha['alamat_usaha']) ? $firstUsaha['alamat_usaha'] : ($input['alamat_usaha'] ?? '');
        $valNpwpUsaha = !empty($firstUsaha['npwp_usaha']) ? $firstUsaha['npwp_usaha'] : ($input['npwp_usaha'] ?? '');
        $valNib = !empty($firstUsaha['nomor_induk_berusaha_nib']) ? $firstUsaha['nomor_induk_berusaha_nib'] : ($input['nomor_induk_berusaha_nib'] ?? '');
        $valSumberBayar = !empty($firstUsaha['sumber_pembayaran']) ? $firstUsaha['sumber_pembayaran'] : ($input['sumber_pembayaran'] ?? '');

        // Olah daftar karyawan untuk Badan Usaha jika dikirim
        $jsonKaryawan = null;
        if (!empty($input['karyawan']) && is_array($input['karyawan'])) {
            $jsonKaryawan = json_encode(array_values($input['karyawan']));
        }

        $valNamaDebitur = trim($input['nama_debitur'] ?? '');
        if (empty($valNamaDebitur) && !empty($input['nama_debitur_tab2'])) {
            $valNamaDebitur = trim($input['nama_debitur_tab2']);
        }

        $dataKredit = [
            'user_id'                 => $userIdPembuat,
            'nomor_aplikasi'          => !empty($input['nomor_aplikasi']) ? trim($input['nomor_aplikasi']) : $this->generateNomorAplikasi(),
            'tipe_aplikasi'           => $input['tipe_aplikasi'] ?? 'Fasilitas Baru',
            'jenis_debitur'           => $input['jenis_debitur'] ?? 'Individu',
            'nama_debitur'            => $valNamaDebitur,
            'plafon_pengajuan'        => $this->cleanNumber($input['plafon_pengajuan'] ?? 0),
            'tenor_bulan'             => (int)($input['tenor_bulan'] ?? 12),
            'jenis_jaminan'           => $input['jenis_jaminan'] ?? 'On Hand',
            'tujuan_pembiayaan'       => $input['tujuan_pembiayaan'] ?? 'Modal Kerja',
            'skema_pembayaran'        => $input['skema_pembayaran'] ?? 'Balloon Payment',
            'perhitungan_bunga'       => $input['perhitungan_bunga'] ?? 'ANUITAS',
            'bunga_per_bulan'         => (float)($input['bunga_per_bulan'] ?? 3),
            'bunga_per_tahun'         => (float)($input['bunga_per_tahun'] ?? 36),
            'alamat_ktp'              => $input['alamat_ktp'] ?? '',
            'alamat_domisili'         => $input['alamat_domisili'] ?? '',
            'kepemilikan_domisili'    => $input['kepemilikan_domisili'] ?? 'Milik Sendiri',
            'jenis_usaha'             => $valBidangUsaha,
            'bidang_usaha'            => $valBidangUsaha,
            'nomor_hp'                => $input['nomor_hp'] ?? '',
            'nomor_emergency'         => $input['nomor_emergency'] ?? '',
            'nama_kontak_darurat'     => $input['nama_kontak_darurat'] ?? ($input['nama_ibu_kandung'] ?? ''),
            'hubungan_kontak_darurat' => $input['hubungan_kontak_darurat'] ?? '',
            'npwp_pribadi'            => $input['npwp_pribadi'] ?? '',
            'nama_ibu_kandung'        => $input['nama_kontak_darurat'] ?? ($input['nama_ibu_kandung'] ?? ''),
            'tempat_tanggal_lahir'    => (!empty($input['tempat_lahir']) && !empty($input['tanggal_lahir']))
                                            ? (trim($input['tempat_lahir']) . ', ' . trim($input['tanggal_lahir']))
                                            : (!empty($input['tempat_lahir']) ? trim($input['tempat_lahir']) : ($input['tempat_tanggal_lahir'] ?? '')),
            'tempat_lahir'            => $input['tempat_lahir'] ?? '',
            'tanggal_lahir'           => !empty($input['tanggal_lahir']) ? $input['tanggal_lahir'] : null,
            'akta_pendirian'          => $input['akta_pendirian'] ?? '',
            'akta_perubahan'          => $input['akta_perubahan'] ?? '',
            'sk_pendirian'            => $input['sk_pendirian'] ?? '',
            'sk_perubahan'            => $input['sk_perubahan'] ?? '',
            'nama_usaha'              => $valNamaUsaha,
            'jabatan'                 => $valJabatan,
            'status_pekerjaan'        => $valStatusPekerjaan,
            'lama_usaha'              => $valLamaUsaha,
            'alamat_usaha'            => $valAlamatUsaha,
            'npwp_usaha'              => $valNpwpUsaha,
            'nomor_induk_berusaha_nib'=> $valNib,
            'daftar_karyawan'         => $jsonKaryawan ?? ($input['daftar_karyawan'] ?? null),
            'sumber_pembayaran'       => $valSumberBayar,
            'ringkasan_slik'          => $input['ringkasan_slik'] ?? '',
            'status_pengajuan'        => $statusPengajuan
        ];

        // Jika terdapat input karyawan (Badan Usaha), update data penanggung jawab dari karyawan pertama
        if (!empty($input['karyawan']) && is_array($input['karyawan'])) {
            $firstKaryawan = $input['karyawan'][0] ?? [];
            // Untuk Badan Usaha, nama_debitur adalah nama perusahaan. Fallback ke nama_usaha sebelum nama direktur
            if (empty($dataKredit['nama_debitur'])) {
                $dataKredit['nama_debitur'] = !empty($valNamaUsaha) ? $valNamaUsaha : ($firstKaryawan['nama'] ?? '');
            }
            if (!empty($firstKaryawan['nik'])) {
                $dataKredit['npwp_pribadi'] = $firstKaryawan['nik'];
            }
            if (!empty($firstKaryawan['no_hp'])) {
                $dataKredit['nomor_hp'] = $firstKaryawan['no_hp'];
            }
            if (!empty($firstKaryawan['tempat_lahir'])) {
                $dataKredit['tempat_lahir'] = $firstKaryawan['tempat_lahir'];
            }
            if (!empty($firstKaryawan['tanggal_lahir'])) {
                $dataKredit['tanggal_lahir'] = $firstKaryawan['tanggal_lahir'];
            }
            if (!empty($firstKaryawan['alamat'])) {
                $dataKredit['alamat_ktp'] = $firstKaryawan['alamat'];
            } elseif (!empty($valAlamatUsaha)) {
                $dataKredit['alamat_ktp'] = $valAlamatUsaha;
            }
            if (!empty($firstKaryawan['jabatan'])) {
                $dataKredit['jabatan'] = $firstKaryawan['jabatan'];
            }
        }

        $pengaturanSys = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        $petugasSlikAktif = (int)($pengaturanSys['petugas_slik_aktif'] ?? (($pengaturanSys['ijin_pengusul_isi_slik'] ?? 1) == 0 ? 1 : 0));
        $isPetugasSlikUser = ($jabatan === 'superadmin' || strpos($jabatan, 'slik') !== false);
        $lockSlikResultFromPengusul = ($kreditId && !$isPetugasSlikUser && $petugasSlikAktif === 1);

        if ($lockSlikResultFromPengusul && !empty($existing)) {
            // Mode Petugas SLIK Aktif: pengusul tidak boleh menimpa status/hasil/ringkasan/berkas hasil verifikasi Petugas SLIK
            unset($dataKredit['ringkasan_slik']);
        } else {
            if (!empty($input['status_slik'])) {
                $dataKredit['status_slik'] = $input['status_slik'];
                if ($input['status_slik'] === 'Menunggu Pengecekan' && empty($dataKredit['hasil_slik'])) {
                    $dataKredit['hasil_slik'] = 'Menunggu Pengecekan Petugas SLIK';
                }
            }
            if (!empty($input['hasil_slik'])) {
                $dataKredit['hasil_slik'] = $input['hasil_slik'];
            }
            if (!empty($input['berkas_slik_pdf'])) {
                $dataKredit['berkas_slik_pdf'] = $input['berkas_slik_pdf'];
            }
            if (!empty($input['berkas_slik_txt'])) {
                $dataKredit['berkas_slik_txt'] = $input['berkas_slik_txt'];
            }
        }

        // Sinkronisasi daftar_permohonan_slik agar tambah/edit/hapus subjek selalu tersimpan & tetap melindungi hasil terbit Petugas SLIK.
        // Jika pengusul auto-save dari tab lain (slik_subjects_dirty === '0') dan DB sudah memiliki data, pertahankan snapshot DB agar tidak menimpa update paralel Petugas SLIK.
        $removedSubjekIndices = [];
        $slikDirtyFlag = $input['slik_subjects_dirty'] ?? null;
        $skipStaleSlikOverwrite = ($kreditId && !$isPetugasSlikUser && $slikDirtyFlag === '0' && isset($existing['daftar_permohonan_slik']) && $existing['daftar_permohonan_slik'] !== null && $existing['daftar_permohonan_slik'] !== '');
        if (!$skipStaleSlikOverwrite && array_key_exists('daftar_permohonan_slik', $input) && $input['daftar_permohonan_slik'] !== '') {
            $postSlikList = json_decode((string)$input['daftar_permohonan_slik'], true);
            if (is_array($postSlikList)) {
                $dbSlikList = ($kreditId && !empty($existing['daftar_permohonan_slik']))
                    ? (json_decode($existing['daftar_permohonan_slik'], true) ?: [])
                    : [];
                $allowEmptySlik = ($slikDirtyFlag === '1' || empty($dbSlikList));
                $mergedSlikList = $this->mergeDaftarPermohonanSlik(
                    $postSlikList,
                    is_array($dbSlikList) ? $dbSlikList : [],
                    $lockSlikResultFromPengusul,
                    $allowEmptySlik
                );
                $dataKredit['daftar_permohonan_slik'] = json_encode(array_values($mergedSlikList));

                if ($slikDirtyFlag === '1' && is_array($dbSlikList)) {
                    $survivingIndices = [];
                    foreach ($mergedSlikList as $mRow) {
                        if (isset($mRow['index']) && is_numeric($mRow['index'])) {
                            $survivingIndices[] = (int)$mRow['index'];
                        }
                    }
                    foreach ($dbSlikList as $dbRowIdx) {
                        if (isset($dbRowIdx['index']) && is_numeric($dbRowIdx['index'])) {
                            $oldIdx = (int)$dbRowIdx['index'];
                            if (!in_array($oldIdx, $survivingIndices, true)) {
                                $removedSubjekIndices[] = $oldIdx;
                            }
                        }
                    }
                }

                if ($slikDirtyFlag === '1' && empty($mergedSlikList)) {
                    $dbHasPublishedAny = false;
                    foreach ((is_array($dbSlikList) ? $dbSlikList : []) as $dbRow) {
                        $dbSt = strtolower(trim((string)($dbRow['status'] ?? '')));
                        if ($dbSt === 'telah terbit' || $dbSt === 'terbit' || !empty($dbRow['berkas_pdf']) || !empty($dbRow['berkas_txt'])) {
                            $dbHasPublishedAny = true;
                            break;
                        }
                    }
                    if (!$lockSlikResultFromPengusul || !$dbHasPublishedAny) {
                        $dataKredit['status_slik'] = 'Belum Terbit';
                        $dataKredit['hasil_slik']  = 'Menunggu';
                    }
                }
            }
        }
        if (!empty($input['slik_permohonan_nik'])) {
            $dataKredit['slik_permohonan_nik'] = $input['slik_permohonan_nik'];
        }

        try {
            // Filter kolom agar hanya menyimpan kolom yang benar-benar ada di tabel database (mencegah error Unknown Column di VPS)
            try {
                $tableCols = $this->kreditModel->db->getFieldNames('kredit');
                if (is_array($tableCols) && !empty($tableCols)) {
                    $dataKredit = array_intersect_key($dataKredit, array_flip($tableCols));
                }
            } catch (\Throwable $e) {}

            // Proteksi berlapis kolom baru jika migrasi belum dijalankan di server/VPS
            $newOptionalCols = [
                'berkas_slik_pdf', 'berkas_slik_txt', 'daftar_permohonan_slik', 'metode_slik',
                'kesimpulan_kolektibilitas', 'slik_permohonan_nama', 'slik_permohonan_nik', 'slik_permohonan_hubungan',
                'slik_ktp_file', 'slik_surat_kuasa_file'
            ];
            foreach ($newOptionalCols as $colName) {
                if (isset($dataKredit[$colName])) {
                    try {
                        if (!$this->kreditModel->db->fieldExists($colName, 'kredit')) {
                            unset($dataKredit[$colName]);
                        }
                    } catch (\Throwable $e) {
                        unset($dataKredit[$colName]);
                    }
                }
            }

            // Pastikan kolom detail SLIK, rekening, & keuangan tersedia sebelum transaksi (ALTER TABLE auto-commit)
            $this->ensureSlikSchema($this->db);
            $this->ensureRekeningSchema($this->db);
            $this->ensureKeuanganSchema($this->db);

            // Mulai Transaksi Database untuk menjamin ACID & integritas data multi-tabel
            $this->db->transBegin();

            if ($kreditId) {
                $this->kreditModel->update($kreditId, $dataKredit);
            } else {
                $kreditId = $this->kreditModel->insert($dataKredit);
            }

            if (!$kreditId) {
                $this->db->transRollback();
                $errs = $this->kreditModel->errors();
                $errMsg = !empty($errs) ? implode(', ', $errs) : 'Gagal menyimpan data induk kredit';
                return $this->response->setJSON(['status' => false, 'message' => $errMsg]);
            }

            // 0. Simpan Daftar Usaha (Multi Usaha Dinamis)
            $this->simpanUsaha($kreditId, $input);

            // 1. Simpan Agunan
            $this->simpanAgunan($kreditId, $input);

            // 2. Simpan SLIK
            $this->simpanSlik($kreditId, $input);
            if (!empty($removedSubjekIndices) && $this->db->fieldExists('subjek_index', 'slik')) {
                $this->slikModel->where('kredit_id', $kreditId)->whereIn('subjek_index', $removedSubjekIndices)->delete();
            }

            // 3. Simpan Web Check
            $this->simpanWebcheck($kreditId, $input);

            // 4. Simpan Analisa (Tab 8)
            $this->simpanAnalisa($kreditId, $input);

            // 5. Simpan Rekening Koran (Tab 9)
            $this->simpanRekening($kreditId, $input);

            // 6. Simpan Laba Rugi & Repayment DSC (Tab 10 & 11)
            $this->simpanKeuangan($kreditId, $input);

            // 7. Simpan Disbursement (Tab 12)
            $this->simpanDisbursement($kreditId, $input);

            // 8. Simpan Approval Komite (HANYA boleh disimpan oleh Reviewer / Komite / Superadmin, BUKAN oleh pengusul)
            if ($isReviewer) {
                $this->simpanKomite($kreditId, $input);
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->response->setJSON([
                    'status'  => false,
                    'message' => 'Gagal memproses transaksi database pengajuan kredit.'
                ]);
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'Gagal simpan pengajuan: ' . $e->getMessage());
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Gagal menyimpan: ' . $e->getMessage()
            ]);
        }

        // Evaluasi AI 5C deterministik cepat saat pengajuan dikirim (evaluasi remote AI dijalankan saat Reviewer membuka berkas)
        if ($statusPengajuan === 'Diajukan' && !empty($kreditId)) {
            try {
                (new GeminiAiService())->evaluateAndPersistKredit((int)$kreditId, true, false);
            } catch (\Throwable $e) {
                log_message('warning', 'Auto-evaluasi AI 5C saat submit gagal: ' . $e->getMessage());
            }
        }

        // Catat ke log aktivitas sistem
        try {
            $nomorApp = $nomorAplikasi ?? ('ID #' . $kreditId);
            $namaDeb  = $input['nama_debitur'] ?? '-';
            if ($statusPengajuan === 'Diajukan') {
                LogAktivitasModel::catat(
                    'Mengajukan berkas pengajuan kredit ' . $nomorApp . ' (' . $namaDeb . ') ke Komite Kredit',
                    'PENGAJUAN',
                    'SUCCESS',
                    [
                        'kredit_id'       => $kreditId,
                        'nomor_aplikasi'  => $nomorApp,
                        'nama_debitur'    => $namaDeb,
                        'status'          => 'Diajukan',
                        'plafon'          => $input['plafon_pengajuan'] ?? 0
                    ]
                );
            } else {
                LogAktivitasModel::catat(
                    'Menyimpan draf / pembaruan berkas pengajuan kredit ' . $nomorApp . ' (' . $namaDeb . ')',
                    'PENGAJUAN',
                    'SUCCESS',
                    [
                        'kredit_id'       => $kreditId,
                        'nomor_aplikasi'  => $nomorApp,
                        'nama_debitur'    => $namaDeb,
                        'status'          => $statusPengajuan,
                        'plafon'          => $input['plafon_pengajuan'] ?? 0
                    ]
                );
            }
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'status'    => true,
            'message'   => ($statusPengajuan === 'Diajukan') ? 'Pengajuan berhasil diajukan ke Reviewer / Komite Kredit!' : 'Data berhasil disimpan',
            'kredit_id' => $kreditId
        ]);
    }

    private function simpanUsaha($kreditId, $input)
    {
        $this->usahaModel->where('kredit_id', $kreditId)->delete();

        $daftar = $input['usaha'] ?? [];
        $usahaCols = [];
        try {
            $usahaCols = $this->usahaModel->db->getFieldNames('kredit_usaha');
        } catch (\Throwable $e) {}

        if (!empty($daftar) && is_array($daftar)) {
            $isFirst = true;
            foreach ($daftar as $row) {
                if (empty($row['nama_usaha']) && empty($row['bidang_usaha']) && empty($row['alamat_usaha'])) {
                    continue;
                }
                $rowUsaha = [
                    'kredit_id'                => $kreditId,
                    'is_utama'                 => $isFirst ? 1 : 0,
                    'nama_usaha'               => $row['nama_usaha'] ?? '',
                    'jenis_pekerjaan'          => $row['jenis_pekerjaan'] ?? '',
                    'status_pekerjaan'         => $row['status_pekerjaan'] ?? '',
                    'bidang_usaha'             => $row['bidang_usaha'] ?? '',
                    'jabatan'                  => $row['jabatan'] ?? '',
                    'lama_usaha'               => $row['lama_usaha'] ?? '',
                    'sumber_pembayaran'        => $row['sumber_pembayaran'] ?? '',
                    'alamat_usaha'             => $row['alamat_usaha'] ?? '',
                    'npwp_usaha'               => $row['npwp_usaha'] ?? '',
                    'nomor_induk_berusaha_nib' => $row['nomor_induk_berusaha_nib'] ?? '',
                ];
                if (!empty($usahaCols)) {
                    $rowUsaha = array_intersect_key($rowUsaha, array_flip($usahaCols));
                }
                $this->usahaModel->insert($rowUsaha);
                $isFirst = false;
            }
        } elseif (!empty($input['nama_usaha']) || !empty($input['bidang_usaha'])) {
            $rowUsaha = [
                'kredit_id'                => $kreditId,
                'is_utama'                 => 1,
                'nama_usaha'               => $input['nama_usaha'] ?? '',
                'jenis_pekerjaan'          => $input['jenis_pekerjaan'] ?? '',
                'status_pekerjaan'         => $input['status_pekerjaan'] ?? '',
                'bidang_usaha'             => $input['bidang_usaha'] ?? ($input['jenis_usaha'] ?? ''),
                'jabatan'                  => $input['jabatan'] ?? '',
                'lama_usaha'               => $input['lama_usaha'] ?? '',
                'sumber_pembayaran'        => $input['sumber_pembayaran'] ?? '',
                'alamat_usaha'             => $input['alamat_usaha'] ?? '',
                'npwp_usaha'               => $input['npwp_usaha'] ?? '',
                'nomor_induk_berusaha_nib' => $input['nomor_induk_berusaha_nib'] ?? '',
            ];
            if (!empty($usahaCols)) {
                $rowUsaha = array_intersect_key($rowUsaha, array_flip($usahaCols));
            }
            $this->usahaModel->insert($rowUsaha);
        }
    }

    private function simpanAgunan($kreditId, $input)
    {
        $this->agunanModel->where('kredit_id', $kreditId)->delete();
        if (isset($input['agunan']) && is_array($input['agunan'])) {
            foreach ($input['agunan'] as $row) {
                if (empty($row['nomor_sertifikat']) && empty($row['alamat_agunan'])) continue;
                $mv = $this->cleanNumber($row['nilai_pasar_mv'] ?? 0);
                $lvPct = (float)($row['persen_likuidasi'] ?? 60);
                $lv = $mv * ($lvPct / 100);
                $plafon = $this->cleanNumber($input['plafon_pengajuan'] ?? 0);

                $this->agunanModel->insert([
                    'kredit_id'           => $kreditId,
                    'alamat_agunan'       => $row['alamat_agunan'] ?? '',
                    'jenis_agunan'        => $row['jenis_agunan'] ?? 'SHM',
                    'nomor_sertifikat'    => $row['nomor_sertifikat'] ?? '',
                    'luas_tanah_m2'       => (int)($row['luas_tanah_m2'] ?? 0),
                    'luas_bangunan_m2'    => (int)($row['luas_bangunan_m2'] ?? 0),
                    'status_imb'          => $row['status_imb'] ?? 'Ada',
                    'pemilik_agunan'      => $row['pemilik_agunan'] ?? '',
                    'hubungan_kepemilikan'=> $row['hubungan_kepemilikan'] ?? 'Milik Sendiri',
                    'lama_kepemilikan'    => $row['lama_kepemilikan'] ?? '',
                    'nilai_pasar_mv'      => $mv,
                    'nilai_njop'          => $this->cleanNumber($row['nilai_njop'] ?? 0),
                    'persen_likuidasi'    => $lvPct,
                    'nilai_likuidasi_lv'  => $lv,
                    'coverage_mv'         => $plafon > 0 ? round($mv / $plafon, 2) : 0,
                    'coverage_lv'         => $plafon > 0 ? round($lv / $plafon, 2) : 0,
                ]);
            }
        }
    }

    /**
     * Hitung Angsuran Bulanan Resmi Fasilitas Pinjaman (SLIK / Utang):
     * Formula Resmi Komite:
     * 1. Tenor Tahun = Tenor Bulan / 12 (Konversi bulan ke tahun)
     * 2. Total Bunga Persen = Bunga Pertahun (%) * Tenor Tahun
     * 3. Total Pengembalian = Plafon * (1 + Total Bunga Persen / 100)
     * 4. Angsuran Bulanan = Total Pengembalian / Tenor Bulan
     */
    private function hitungAngsuranPinjamanResmi($plafon, $bungaStr = '10%', $jwStr = '12 bln')
    {
        $plafon = (float)$plafon;
        if ($plafon <= 0) return 0;

        $bungaPct = 10;
        if (preg_match('/([0-9]+([.,][0-9]+)?)/', (string)$bungaStr, $bm)) {
            $bungaPct = (float)str_replace(',', '.', $bm[1]);
        }
        if ($bungaPct <= 0) $bungaPct = 10;

        $tenorBulan = 12;
        if (preg_match('/([0-9]+)/', (string)$jwStr, $jwm)) {
            $tenorBulan = (int)$jwm[1];
        }
        if ($tenorBulan <= 0) $tenorBulan = 12;

        $tenorTahun = $tenorBulan / 12;
        $totalBungaPct = ($bungaPct / 100) * $tenorTahun;
        $totalPengembalian = $plafon * (1 + $totalBungaPct);
        $angsuranBulanan = (int)round($totalPengembalian / $tenorBulan);

        return $angsuranBulanan;
    }

    private function simpanSlik($kreditId, $input)
    {
        $db = \Config\Database::connect();
        $pengaturan = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        $ijinPengusul = (int)($pengaturan['ijin_pengusul_isi_slik'] ?? 1);

        $jabatan = strtolower(session()->get('jabatan') ?? '');
        $isPetugasSlik = ($jabatan === 'superadmin' || strpos($jabatan, 'slik') !== false);

        // Jika bukan Petugas SLIK dan izin pengisian dinonaktifkan, jangan ubah data SLIK yang sudah ada
        if (!$isPetugasSlik && $ijinPengusul === 0) {
            return;
        }

        // Jika tidak ada baris fasilitas SLIK valid yang dikirim pada request ini,
        // jangan hapus data SLIK yang sudah tersimpan di database saat Simpan Draft / auto-save
        $hasValidSlikInput = false;
        if (isset($input['slik']) && is_array($input['slik'])) {
            foreach ($input['slik'] as $rowCheck) {
                if (!empty($rowCheck['bank_lembaga']) || !empty($rowCheck['nama_debitur'])) {
                    $hasValidSlikInput = true;
                    break;
                }
            }
        }
        if (!$hasValidSlikInput && empty($input['slik_clear_all'])) {
            return;
        }

        // Jika bukan Petugas SLIK dan data resmi SLIK sudah diverifikasi (is_verified = 1), jangan ditimpa oleh pengusul
        $dataResmiAda = $this->slikModel->where('kredit_id', $kreditId)->where('is_verified', 1)->countAllResults();
        if (!$isPetugasSlik && $dataResmiAda > 0) {
            return;
        }

        // Hapus data SLIK lama
        if (!$isPetugasSlik) {
            // Pengusul hanya memperbarui data draf miliknya (is_verified = 0)
            $this->slikModel->where('kredit_id', $kreditId)->where('is_verified', 0)->delete();
        } else {
            $this->slikModel->where('kredit_id', $kreditId)->delete();
        }

        if (isset($input['slik']) && is_array($input['slik'])) {
            foreach ($input['slik'] as $row) {
                if (empty($row['bank_lembaga']) && empty($row['nama_debitur'])) continue;

                $plafon     = $this->cleanNumber($row['plafon'] ?? 0);
                $out        = $this->cleanNumber($row['outstanding'] ?? 0);
                $pAcuan     = $plafon > 0 ? $plafon : $out;
                $bungaStr   = trim((string)($row['suku_bunga'] ?? ''));
                $bungaStr   = ($bungaStr !== '') ? $bungaStr : '-';
                $jwStr      = trim((string)($row['jangka_waktu'] ?? ''));
                $jwStr      = ($jwStr !== '') ? $jwStr : '-';
                $tglAkad    = trim((string)($row['tgl_akad'] ?? ''));
                $tglAkad    = ($tglAkad !== '') ? $tglAkad : '-';
                $jatuhTempo = trim((string)($row['jatuh_tempo'] ?? ''));
                $jatuhTempo = ($jatuhTempo !== '') ? $jatuhTempo : '-';
                $tunggakan  = (isset($row['tunggakan']) && trim((string)$row['tunggakan']) !== '') ? trim((string)$row['tunggakan']) : '0';
                $angs       = $this->cleanNumber($row['angsuran'] ?? 0);

                if ($angs <= 0 && $pAcuan > 0) {
                    $angs = $this->hitungAngsuranPinjamanResmi($pAcuan, $bungaStr, $jwStr);
                }

                $dataSlikInsert = [
                    'kredit_id'       => $kreditId,
                    'nama_debitur'    => $row['nama_debitur'] ?? '',
                    'plafon'          => $plafon,
                    'outstanding'     => $out,
                    'angsuran'        => $angs,
                    'kelancaran'      => $row['kelancaran'] ?? 'Lancar',
                    'bank_lembaga'    => $row['bank_lembaga'] ?? '',
                    'jenis_fasilitas' => $row['jenis_fasilitas'] ?? ($row['keterangan'] ?? 'Kredit Usaha'),
                    'keterangan'      => $row['keterangan'] ?? ($row['jenis_fasilitas'] ?? 'Modal Kerja'),
                    'is_verified'     => $isPetugasSlik ? 1 : 0,
                    'diinput_oleh'    => $isPetugasSlik ? 'petugas_slik' : 'pengusul'
                ];

                // Tambahkan field detail jika kolom tersedia di DB
                if ($db->fieldExists('subjek_index', 'slik') && isset($row['subjek_index']) && $row['subjek_index'] !== '' && is_numeric($row['subjek_index'])) {
                    $dataSlikInsert['subjek_index'] = (int)$row['subjek_index'];
                }
                if ($db->fieldExists('suku_bunga', 'slik')) $dataSlikInsert['suku_bunga'] = $bungaStr;
                if ($db->fieldExists('jangka_waktu', 'slik')) $dataSlikInsert['jangka_waktu'] = $jwStr;
                if ($db->fieldExists('tgl_akad', 'slik')) $dataSlikInsert['tgl_akad'] = $tglAkad;
                if ($db->fieldExists('jatuh_tempo', 'slik')) $dataSlikInsert['jatuh_tempo'] = $jatuhTempo;
                if ($db->fieldExists('tunggakan', 'slik')) $dataSlikInsert['tunggakan'] = $tunggakan;

                $this->slikModel->insert($dataSlikInsert);
            }
        }
    }

    private function simpanWebcheck($kreditId, $input)
    {
        $dataWeb = [
            'kredit_id'            => $kreditId,
            'sipp_keterangan'      => $input['sipp_keterangan'] ?? '',
            'internet_keterangan'  => $input['internet_keterangan'] ?? '',
            'watchlist_keterangan' => $input['watchlist_keterangan'] ?? '',
            'lelang_keterangan'    => $input['lelang_keterangan'] ?? '',
            'negatif_keterangan'   => $input['negatif_keterangan'] ?? ''
        ];

        if (!empty($input['sipp_file'])) $dataWeb['sipp_file'] = $input['sipp_file'];
        if (!empty($input['internet_file'])) $dataWeb['internet_file'] = $input['internet_file'];
        if (!empty($input['watchlist_file'])) $dataWeb['watchlist_file'] = $input['watchlist_file'];
        if (!empty($input['lelang_file'])) $dataWeb['lelang_file'] = $input['lelang_file'];
        if (!empty($input['negatif_file'])) $dataWeb['negatif_file'] = $input['negatif_file'];

        $cek = $this->webcheckModel->where('kredit_id', $kreditId)->first();
        if ($cek) {
            $this->webcheckModel->update($cek['webcheck_id'], $dataWeb);
        } else {
            $this->webcheckModel->insert($dataWeb);
        }
    }

    private function simpanAnalisa($kreditId, $input)
    {
        $cek = $this->analisaModel->where('kredit_id', $kreditId)->first();

        $dataAnalisa = [
            'kredit_id'        => $kreditId,
            'analisa_jaminan'  => $input['analisa_jaminan'] ?? '',
            'business_review'  => $input['business_review'] ?? '',
            'business_catatan' => $input['business_catatan'] ?? '',
            'detail_kebutuhan' => $input['detail_kebutuhan'] ?? '',
        ];

        $skorPost   = isset($input['skor_kelayakan_ai']) && $input['skor_kelayakan_ai'] !== '' ? (int)$input['skor_kelayakan_ai'] : null;
        $rekomPost  = trim((string)($input['rekomendasi_keputusan_ai'] ?? ''));
        $plafonPost = isset($input['rekomendasi_plafon_ai']) && $input['rekomendasi_plafon_ai'] !== '' ? $this->cleanNumber($input['rekomendasi_plafon_ai']) : null;
        $risikoPost = trim((string)($input['analisis_risiko_ai'] ?? ''));

        if ($skorPost !== null) {
            $dataAnalisa['skor_kelayakan_ai'] = $skorPost;
        }
        if ($rekomPost !== '') {
            $dataAnalisa['rekomendasi_keputusan_ai'] = $rekomPost;
        }
        if ($plafonPost !== null) {
            $dataAnalisa['rekomendasi_plafon_ai'] = $plafonPost;
        }
        if ($risikoPost !== '') {
            $dataAnalisa['analisis_risiko_ai'] = $risikoPost;
        }

        if ($cek) {
            $this->analisaModel->update($cek['analisa_id'], $dataAnalisa);
        } else {
            $this->analisaModel->insert($dataAnalisa);
        }
    }

    private function simpanRekening($kreditId, $input)
    {
        // Pastikan skema klasifikasi & rincian transaksi di tabel kredit_rekening tersedia
        $this->ensureRekeningSchema($this->db);

        // Simpan peta file_rekening lama agar tidak hilang menjadi kosong saat Simpan Draft
        $existingRows = $this->rekeningModel->where('kredit_id', $kreditId)->findAll();
        $mapByKey = [];
        $mapByBank = [];
        $mapByIdx = [];
        $mapTxByKey = [];
        foreach ($existingRows as $exIdx => $exRow) {
            $exFile = trim((string)($exRow['file_rekening'] ?? ''));
            $norekKey = strtolower(trim((string)($exRow['nomor_rekening'] ?? '')));
            $bankKey  = strtolower(trim((string)($exRow['nama_bank'] ?? '')));
            if ($norekKey !== '' && $bankKey !== '' && !empty($exRow['transaksi_json'])) {
                $mapTxByKey[$norekKey . '|' . $bankKey] = $exRow;
            }
            if ($exFile === '') continue;
            if ($norekKey !== '' && $bankKey !== '') {
                $mapByKey[$norekKey . '|' . $bankKey] = $exFile;
            }
            if ($bankKey !== '' && !isset($mapByBank[$bankKey])) {
                $mapByBank[$bankKey] = $exFile;
            }
            $mapByIdx[$exIdx] = $exFile;
        }

        $this->rekeningModel->where('kredit_id', $kreditId)->delete();
        $rekCols = $this->rekeningModel->db->getFieldNames('kredit_rekening');
        $lastValidFilePath = '';
        if (isset($input['rekening']) && is_array($input['rekening'])) {
            $rowIdx = 0;
            foreach ($input['rekening'] as $row) {
                if (empty($row['nama_bank'])) continue;
                $saldoAwal  = $this->cleanNumber($row['saldo_awal'] ?? 0);
                $credit     = $this->cleanNumber($row['total_mutasi_kredit'] ?? 0);
                $debit      = $this->cleanNumber($row['total_mutasi_debit'] ?? 0);
                $months     = max(1, (int)($row['jumlah_bulan'] ?? 6));
                $saldoAkhir = isset($row['saldo_akhir']) && $row['saldo_akhir'] !== ''
                    ? $this->cleanNumber($row['saldo_akhir'])
                    : ($saldoAwal + $credit - $debit);

                $norekKey = strtolower(trim((string)($row['nomor_rekening'] ?? '')));
                $bankKey  = strtolower(trim((string)($row['nama_bank'] ?? '')));

                $filePathRow = trim((string)($row['file_rekening'] ?? ''));
                if ($filePathRow === '') {
                    if ($norekKey !== '' && $bankKey !== '' && isset($mapByKey[$norekKey . '|' . $bankKey])) {
                        $filePathRow = $mapByKey[$norekKey . '|' . $bankKey];
                    } elseif ($bankKey !== '' && isset($mapByBank[$bankKey])) {
                        $filePathRow = $mapByBank[$bankKey];
                    } elseif (isset($mapByIdx[$rowIdx])) {
                        $filePathRow = $mapByIdx[$rowIdx];
                    }
                }
                if ($filePathRow !== '') {
                    $lastValidFilePath = $filePathRow;
                }

                // Sinkronkan klasifikasi mutasi & transaksi_json secara konsisten
                $txJsonRaw = trim((string)($row['transaksi_json'] ?? ''));
                $pendDiakui = isset($row['pendapatan_diakui']) && $row['pendapatan_diakui'] !== ''
                    ? $this->cleanNumber($row['pendapatan_diakui'])
                    : null;
                $bukanPend  = isset($row['bukan_pendapatan']) && $row['bukan_pendapatan'] !== ''
                    ? $this->cleanNumber($row['bukan_pendapatan'])
                    : 0.0;
                $perluVerif = isset($row['perlu_verifikasi']) && $row['perlu_verifikasi'] !== ''
                    ? $this->cleanNumber($row['perlu_verifikasi'])
                    : 0.0;

                if ($txJsonRaw !== '' && $txJsonRaw !== '[]') {
                    $decTx = json_decode($txJsonRaw, true);
                    if (is_array($decTx) && !empty($decTx)) {
                        $sumP = 0.0;
                        $sumB = 0.0;
                        $sumV = 0.0;
                        $hasCreditCat = false;
                        foreach ($decTx as $txItem) {
                            $tk = (float)($txItem['kredit'] ?? 0);
                            if ($tk <= 0) continue;
                            $cat = strtolower(trim((string)($txItem['kategori'] ?? '')));
                            if ($cat === 'pendapatan') {
                                $sumP += $tk;
                                $hasCreditCat = true;
                            } elseif ($cat === 'bukan_pendapatan') {
                                $sumB += $tk;
                                $hasCreditCat = true;
                            } elseif ($cat !== '' && $cat !== 'debit') {
                                $sumV += $tk;
                                $hasCreditCat = true;
                            }
                        }
                        if ($hasCreditCat) {
                            $pendDiakui = $sumP;
                            $bukanPend  = $sumB;
                            $perluVerif = $sumV;
                        }
                    }
                } elseif (isset($mapTxByKey[$norekKey . '|' . $bankKey])) {
                    $prevRow = $mapTxByKey[$norekKey . '|' . $bankKey];
                    $txJsonRaw = (string)($prevRow['transaksi_json'] ?? '[]');
                    if ($pendDiakui === null && isset($prevRow['pendapatan_diakui'])) {
                        $pendDiakui = (float)$prevRow['pendapatan_diakui'];
                        $bukanPend  = (float)($prevRow['bukan_pendapatan'] ?? 0);
                        $perluVerif = (float)($prevRow['perlu_verifikasi'] ?? 0);
                    }
                }

                $dataRek = [
                    'kredit_id'           => $kreditId,
                    'nama_bank'           => $row['nama_bank'] ?? '',
                    'periode'             => $row['periode'] ?? '',
                    'nomor_rekening'      => $row['nomor_rekening'] ?? '',
                    'atas_nama'           => $row['atas_nama'] ?? '',
                    'saldo_awal'          => $saldoAwal,
                    'total_mutasi_kredit' => $credit,
                    'total_mutasi_debit'  => $debit,
                    'saldo_akhir'         => $saldoAkhir,
                    'jumlah_bulan'        => $months,
                    'rata_rata_kredit'    => round($credit / $months, 2),
                    'rata_rata_debit'     => round($debit / $months, 2),
                    'pendapatan_diakui'   => $pendDiakui,
                    'bukan_pendapatan'    => $bukanPend,
                    'perlu_verifikasi'    => $perluVerif,
                    'transaksi_json'      => ($txJsonRaw !== '' ? $txJsonRaw : '[]'),
                    'file_rekening'       => $filePathRow
                ];
                if (!empty($rekCols)) {
                    $dataRek = array_intersect_key($dataRek, array_flip($rekCols));
                }
                $this->rekeningModel->insert($dataRek);
                $rowIdx++;
            }
        }

        if ($lastValidFilePath !== '') {
            try {
                if ($this->kreditModel->db->fieldExists('berkas_rekening_koran', 'kredit')) {
                    $this->db->table('kredit')->where('kredit_id', $kreditId)->update([
                        'berkas_rekening_koran' => $lastValidFilePath
                    ]);
                }
            } catch (\Throwable $e) {}
        }
    }

    private function simpanKeuangan($kreditId, $input)
    {
        $pRK   = $this->cleanNumber($input['pendapatan_rk'] ?? 0);
        $detailPendapatanRK = !empty($input['detail_pendapatan_rk']) ? $input['detail_pendapatan_rk'] : null;
        if ($detailPendapatanRK === '[]') $detailPendapatanRK = null;
        if ($pRK == 0 && !empty($detailPendapatanRK)) {
            $parsedPend = is_array($detailPendapatanRK) ? $detailPendapatanRK : json_decode($detailPendapatanRK, true);
            if (is_array($parsedPend)) {
                foreach ($parsedPend as $dp) {
                    $pRK += $this->cleanNumber($dp['nominal'] ?? 0);
                }
            }
        }
        $isBU = false;
        if (!empty($input['jenis_debitur'])) {
            $isBU = (stripos($input['jenis_debitur'], 'badan') !== false || stripos($input['jenis_debitur'], 'pt') !== false || stripos($input['jenis_debitur'], 'cv') !== false);
        } else {
            $kreditData = $this->kreditModel->find($kreditId);
            $rawJd = $kreditData['jenis_debitur'] ?? 'Perorangan';
            $isBU = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false);
        }
        $defaultHppPct = $isBU ? 60 : 0;

        // Detail HPP & Aset Dinamis
        $detailHppRK = !empty($input['detail_hpp_rk']) ? $input['detail_hpp_rk'] : null;
        if ($detailHppRK === '[]') $detailHppRK = null;
        $totalNomHppDinamis = 0;
        $totalNomAsetDinamis = 0;
        if (!empty($detailHppRK)) {
            $parsedHpp = json_decode($detailHppRK, true);
            if (is_array($parsedHpp)) {
                foreach ($parsedHpp as $itemHpp) {
                    $nom = $this->cleanNumber($itemHpp['nominal'] ?? 0);
                    $kat = strtolower($itemHpp['kategori'] ?? 'hpp');
                    if ($kat === 'aset') {
                        $totalNomAsetDinamis += $nom;
                    } else {
                        $totalNomHppDinamis += $nom;
                    }
                }
            }
        }

        // HPP Nominal & Persentase
        if (isset($input['hpp_nominal_rk']) && $input['hpp_nominal_rk'] !== '') {
            $hppNomRK = $this->cleanNumber($input['hpp_nominal_rk']);
        } elseif ($totalNomHppDinamis > 0) {
            $hppNomRK = $totalNomHppDinamis;
        } else {
            $hppPctAwal = isset($input['hpp_persen_rk']) && $input['hpp_persen_rk'] !== '' ? (float)$input['hpp_persen_rk'] : $defaultHppPct;
            $hppNomRK = round($pRK * ($hppPctAwal / 100), 2);
        }

        $hppPctRK = ($pRK > 0) ? round(($hppNomRK / $pRK) * 100, 2) : (float)($input['hpp_persen_rk'] ?? 0);
        $grossRK  = max(0, $pRK - $hppNomRK);
        // Biaya hidup nominal langsung & persentase
        $bhNomRK = isset($input['biaya_hidup_nominal_rk']) ? $this->cleanNumber($input['biaya_hidup_nominal_rk']) : 0;
        if ($bhNomRK == 0 && !empty($input['biaya_hidup_persen_rk']) && $pRK > 0) {
            $bhPctRK = (float)$input['biaya_hidup_persen_rk'];
            $bhNomRK = $pRK * ($bhPctRK / 100);
        } else {
            $bhPctRK = $pRK > 0 ? round(($bhNomRK / $pRK) * 100, 2) : (float)($input['biaya_hidup_persen_rk'] ?? 0);
        }

        // Beban lain nominal langsung & rincian beban lainnya
        $blNomRK = isset($input['beban_lainnya_nominal_rk']) ? $this->cleanNumber($input['beban_lainnya_nominal_rk']) : 0;
        $detailBebanRK = !empty($input['detail_beban_lainnya_rk']) ? $input['detail_beban_lainnya_rk'] : null;
        if ($detailBebanRK === '[]') $detailBebanRK = null;

        // Jika rincian beban dinamis tersedia, gunakan hasil penjumlahan rincian tersebut sebagai sumber utama agar selalu sinkron
        if (!empty($detailBebanRK)) {
            $decBeban = is_array($detailBebanRK) ? $detailBebanRK : json_decode($detailBebanRK, true);
            if (is_array($decBeban) && count($decBeban) > 0) {
                $sumDetailBeban = 0;
                foreach ($decBeban as $itemB) {
                    $sumDetailBeban += $this->cleanNumber($itemB['nominal'] ?? 0);
                }
                $blNomRK = $sumDetailBeban;
            }
        }

        // Biaya hidup nominal langsung & persentase
        $bhNomRK = isset($input['biaya_hidup_nominal_rk']) ? $this->cleanNumber($input['biaya_hidup_nominal_rk']) : 0;
        // Pada Badan Usaha, biaya_hidup_nominal_rk adalah hidden mirror dari beban operasional dinamis (hindari nilai lama tertinggal & dobel hitung)
        if ($isBU) {
            $bhNomRK = $blNomRK;
        } elseif ($bhNomRK == 0 && $blNomRK > 0) {
            $bhNomRK = $blNomRK;
        }

        if ($blNomRK == 0 && !empty($input['beban_lainnya_persen_rk']) && $pRK > 0) {
            $blPctRK = (float)$input['beban_lainnya_persen_rk'];
            $blNomRK = $pRK * ($blPctRK / 100);
        } else {
            $blPctRK = $pRK > 0 ? round(($blNomRK / $pRK) * 100, 2) : (float)($input['beban_lainnya_persen_rk'] ?? 0);
        }
        $bhPctRK = $pRK > 0 ? round(($bhNomRK / $pRK) * 100, 2) : (float)($input['biaya_hidup_persen_rk'] ?? 0);

        // Pengeluaran bulanan total (jika input biaya hidup dihapus dari form dan murni beban dinamis)
        $totalPengeluaranBulanan = ($bhNomRK > 0 && $bhNomRK != $blNomRK) ? ($bhNomRK + $blNomRK) : $blNomRK;
        $nettRK   = $grossRK - $totalPengeluaranBulanan;

        $pIV   = $this->cleanNumber($input['pendapatan_iv'] ?? 0);
        $hppPctIV = (float)($input['hpp_persen_iv'] ?? 60);
        $hppNomIV = $pIV * ($hppPctIV / 100);
        $grossIV  = $pIV - $hppNomIV;
        $bhPctIV  = (float)($input['biaya_hidup_persen_iv'] ?? 10);
        $bhNomIV  = $pIV * ($bhPctIV / 100);
        $blPctIV  = (float)($input['beban_lainnya_persen_iv'] ?? 10);
        $blNomIV  = $pIV * ($blPctIV / 100);
        $nettIV   = $grossIV - $bhNomIV - $blNomIV;

        // Tambahan Pendapatan Lain-lain
        $adaPendapatanLain = !empty($input['ada_bukti_pendapatan_lain_rk']) ? 1 : 0;
        $pLainRK           = $adaPendapatanLain ? $this->cleanNumber($input['pendapatan_lain_rk'] ?? 0) : 0;
        $ketLainRK         = $adaPendapatanLain ? trim($input['keterangan_pendapatan_lain_rk'] ?? '') : null;
        
        // Cek file upload bukti pendapatan lain (JSON atau single path)
        $pathBukti = !empty($input['bukti_pendapatan_lain_rk']) ? $input['bukti_pendapatan_lain_rk'] : null;
        if ($pathBukti === '[]') $pathBukti = null;

        $totalNettRK = $nettRK + $pLainRK;
        $angsuran = $this->cleanNumber($input['angsuran_dipilih'] ?? 0);
        if ($angsuran <= 0) {
            $angsuranBalloon = $this->cleanNumber($input['angsuran_balloon'] ?? 0);
            $angsuranInstallment = $this->cleanNumber($input['angsuran_installment'] ?? 0);
            $angsuran = $angsuranInstallment > 0 ? $angsuranInstallment : $angsuranBalloon;
        }
        $dscRK = $angsuran > 0 ? round($totalNettRK / $angsuran, 2) : 0;
        $dscIV = $angsuran > 0 ? round($nettIV / $angsuran, 2) : 0;

        $statusRK = $dscRK >= 1.3 ? 'Aman' : ($dscRK >= 1.0 ? 'Hati-hati' : 'Berisiko');
        $statusIV = $dscIV >= 1.3 ? 'Aman' : ($dscIV >= 1.0 ? 'Hati-hati' : 'Berisiko');

        // =========================================================================
        // EKSTRAKSI & KALKULASI DATA HARTA & UTANG PERORANGAN (TAB 9 & TAB 10)
        // =========================================================================
        $hartaKasUsaha     = $this->cleanNumber($input['keu_harta_kas_usaha'] ?? ($input['input_harta_kas_usaha'] ?? 0));
        $hartaPiutangUsaha = $this->cleanNumber($input['keu_harta_piutang_usaha'] ?? ($input['input_harta_piutang_usaha'] ?? 0));
        $hartaStokUsaha    = $this->cleanNumber($input['keu_harta_stok_usaha'] ?? ($input['input_harta_stok_usaha'] ?? 0));
        $hartaAlatUsaha    = $this->cleanNumber($input['keu_harta_alat_usaha'] ?? ($input['input_harta_alat_usaha'] ?? 0));
        $subtotalAsetUsaha = $hartaKasUsaha + $hartaPiutangUsaha + $hartaStokUsaha + $hartaAlatUsaha;

        $hartaTabungan     = $this->cleanNumber($input['keu_harta_tabungan'] ?? ($input['input_harta_tabungan'] ?? ($input['input_harta_gaji_tabungan'] ?? 0)));
        $hartaDeposito     = $this->cleanNumber($input['keu_harta_deposito'] ?? ($input['input_harta_deposito'] ?? ($input['input_harta_gaji_deposito'] ?? 0)));
        $statusDeposito    = trim($input['keu_status_deposito'] ?? ($input['status_deposito'] ?? ($input['status_gaji_deposito'] ?? 'bebas')));

        $hartaTanah        = $this->cleanNumber($input['keu_harta_tanah'] ?? ($input['input_harta_tanah'] ?? ($input['input_harta_gaji_tanah'] ?? 0)));
        $statusTanah       = trim($input['keu_status_tanah'] ?? ($input['status_tanah'] ?? ($input['status_gaji_tanah'] ?? 'bebas')));

        $hartaBangunan     = $this->cleanNumber($input['keu_harta_bangunan'] ?? ($input['input_harta_bangunan'] ?? ($input['input_harta_gaji_bangunan'] ?? 0)));
        $statusBangunan    = trim($input['keu_status_bangunan'] ?? ($input['status_bangunan'] ?? ($input['status_gaji_bangunan'] ?? 'bebas')));

        $hartaKendaraan    = $this->cleanNumber($input['keu_harta_kendaraan'] ?? ($input['input_harta_kendaraan'] ?? ($input['input_harta_gaji_kendaraan'] ?? 0)));
        $statusKendaraan   = trim($input['keu_status_kendaraan'] ?? ($input['status_kendaraan'] ?? ($input['status_gaji_kendaraan'] ?? 'bebas')));

        $subtotalAsetPribadiBruto = $hartaTabungan + $hartaDeposito + $hartaTanah + $hartaBangunan + $hartaKendaraan;
        $totalHartaBruto          = $subtotalAsetUsaha + $subtotalAsetPribadiBruto;

        // Filter: Dikecualikan jika berstatus sedang dijaminkan / belum pasti kepemilikannya
        $asetTerikat = 0;
        if ($statusDeposito === 'terikat')  $asetTerikat += $hartaDeposito;
        if ($statusTanah !== 'bebas')       $asetTerikat += $hartaTanah;
        if ($statusBangunan !== 'bebas')    $asetTerikat += $hartaBangunan;
        if ($statusKendaraan !== 'bebas')   $asetTerikat += $hartaKendaraan;

        $totalHartaEligible = max(0, $totalHartaBruto - $asetTerikat);

        // Ekstraksi Daftar Harta & Utang jika dikirim melalui detail_harta_json
        $rawDetailHartaPost = $input['detail_harta_json'] ?? '';
        $listHartaPost = [];
        $listUtangPost = [];
        if (!empty($rawDetailHartaPost)) {
            $decHPost = json_decode($rawDetailHartaPost, true);
            if (is_array($decHPost)) {
                if (isset($decHPost['daftar_harta']) && is_array($decHPost['daftar_harta'])) {
                    $listHartaPost = $decHPost['daftar_harta'];
                }
                if (isset($decHPost['daftar_utang']) && is_array($decHPost['daftar_utang'])) {
                    $listUtangPost = $decHPost['daftar_utang'];
                }
            }
        }

        if (!empty($listHartaPost)) {
            $totalHartaBruto = 0;
            $asetTerikat = 0;
            foreach ($listHartaPost as $h) {
                $nom = $this->cleanNumber($h['nominal'] ?? 0);
                $totalHartaBruto += $nom;
                if (($h['status'] ?? 'bebas') === 'terikat') {
                    $asetTerikat += $nom;
                }
            }
            $totalHartaEligible = max(0, $totalHartaBruto - $asetTerikat);
        }

        // Tarik Data Utang Komprehensif dari SLIK OJK (Badan Usaha mengecualikan fasilitas pengurus)
        $kreditRowKeu = $this->kreditModel->find($kreditId) ?? [];
        $rawJdKeu = $kreditRowKeu['jenis_debitur'] ?? ($input['jenis_debitur'] ?? 'Perorangan');
        $isBUKeu = (stripos($rawJdKeu, 'badan') !== false || stripos($rawJdKeu, 'pt') !== false || stripos($rawJdKeu, 'cv') !== false);
        $dataSlik = $this->slikModel->where('kredit_id', $kreditId)->findAll();
        if ($isBUKeu) {
            $dataSlik = $this->filterSlikBadanUsaha($kreditRowKeu, $dataSlik);
        }
        $totOutSlik = 0;
        $totAngsSlik = 0;
        if (!empty($dataSlik) && is_array($dataSlik)) {
            foreach ($dataSlik as $slk) {
                $out = (float)($slk['outstanding'] ?? 0);
                $pl = (float)($slk['plafon'] ?? 0);
                $angs = (float)($slk['angsuran'] ?? 0);
                if ($angs <= 0) {
                    $pAcuan = $pl > 0 ? $pl : $out;
                    if ($pAcuan > 0) {
                        $angs = $this->hitungAngsuranPinjamanResmi($pAcuan, $slk['suku_bunga'] ?? '10%', $slk['jangka_waktu'] ?? '12 bln');
                    }
                }
                $totOutSlik += $out;
                $totAngsSlik += $angs;
            }
        }

        // Konsolidasi daftar utang dinamis (Tab 9 mengirim detail_utang_json; fallback ke detail_harta_json['daftar_utang'])
        $rawDetailUtangPost = $input['detail_utang_json'] ?? '';
        if (!empty($rawDetailUtangPost) && $rawDetailUtangPost !== '[]') {
            $decUtangPost = json_decode($rawDetailUtangPost, true);
            if (is_array($decUtangPost) && count($decUtangPost) > 0) {
                $listUtangPost = $decUtangPost;
            }
        }

        $utangDagang = $this->cleanNumber($input['keu_neraca_utang_dagang'] ?? ($input['utang_dagang'] ?? ($input['neraca_utang_usaha'] ?? 0)));
        $utangBankInput = $this->cleanNumber($input['keu_neraca_utang_bank'] ?? ($input['neraca_utang_bank_lancar'] ?? 0));
        $utangBank = $utangBankInput > 0 ? $utangBankInput : $totOutSlik;
        $utangKoperasi = $this->cleanNumber($input['keu_neraca_utang_koperasi'] ?? 0);
        $utangLain = $this->cleanNumber($input['keu_neraca_utang_lain'] ?? 0);

        $subtotalUtangDinamis = 0;
        $subtotalAngsuranDinamis = 0;
        $hasSlikInUtangPost = false;
        if (!empty($listUtangPost)) {
            foreach ($listUtangPost as $u) {
                if (!empty($u['is_slik'])) {
                    $hasSlikInUtangPost = true;
                }
                $uPokok = $u['baki_debet'] ?? ($u['plafon'] ?? ($u['nominal'] ?? 0));
                $uAngs  = $u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0);
                $subtotalUtangDinamis += $this->cleanNumber($uPokok);
                $subtotalAngsuranDinamis += $this->cleanNumber($uAngs);
            }
            $totalUtangRiil = $hasSlikInUtangPost ? $subtotalUtangDinamis : ($totOutSlik + $subtotalUtangDinamis);
            $totAngsSlik    = $hasSlikInUtangPost ? $subtotalAngsuranDinamis : ($totAngsSlik + $subtotalAngsuranDinamis);
        } else {
            $totalUtangRiil = $utangBank + $utangDagang + $utangKoperasi + $utangLain;
        }
        $kekayaanBersih = max(0, $totalHartaEligible - $totalUtangRiil);
        $modalDisetor = $this->cleanNumber($input['keu_neraca_modal_disetor'] ?? ($input['neraca_modal_disetor'] ?? 0));

        // Estimasi Angsuran Fasilitas Kredit Baru (hormati metode Balloon / Anuitas / Flat)
        $kreditData = $this->kreditModel->find($kreditId) ?? [];
        $plafonBaru = (float)($kreditData['plafon_pengajuan'] ?? 0);
        $tenorBaru  = (int)($kreditData['tenor_bulan'] ?? 12);
        if ($tenorBaru <= 0) $tenorBaru = 12;
        $bungaTahunPersenSave = (float)($kreditData['bunga_per_tahun'] ?? 0);
        $bungaBaruPct = ($bungaTahunPersenSave > 0) ? ($bungaTahunPersenSave / 12) : (float)($kreditData['bunga_per_bulan'] ?? 1.25);
        $rateBaruSave = $bungaBaruPct / 100;
        $skemaBaru    = strtolower(trim((string)($kreditData['skema_pembayaran'] ?? $input['skema_pembayaran'] ?? '') . ' ' . (string)($kreditData['skema_kredit'] ?? '')));
        $metodeBunga  = strtoupper((string)($kreditData['perhitungan_bunga'] ?? $input['perhitungan_bunga'] ?? 'ANUITAS'));

        $angsBaruRaw = 0.0;
        if ($plafonBaru > 0) {
            if (strpos($skemaBaru, 'balloon') !== false) {
                $angsBaruRaw = $plafonBaru * $rateBaruSave;
            } elseif ($metodeBunga === 'FLAT') {
                $angsBaruRaw = ($plafonBaru / $tenorBaru) + ($plafonBaru * $rateBaruSave);
            } else {
                $angsBaruRaw = ($rateBaruSave > 0)
                    ? ($plafonBaru * ($rateBaruSave / (1 - pow(1 + $rateBaruSave, -$tenorBaru))))
                    : ($plafonBaru / $tenorBaru);
            }
        } elseif ($angsuran > 0) {
            $angsBaruRaw = (float)$angsuran;
        }
        $angsBaru = round($angsBaruRaw);
        $totAngsuranGabungan = $totAngsSlik + $angsBaruRaw;

        // DSCR standar = (EBITDA_bulanan - Pajak_bulanan - Prive_bulanan) / (Angsuran_Baru + Cicilan_Pinjaman_Berjalan)
        $priveBulananSave = $this->cleanNumber($input['input_prive_dividen'] ?? 0);
        $pajakBulananSave = $this->cleanNumber($input['input_beban_pajak'] ?? ($input['pajak'] ?? 0));
        if ($isBUKeu) {
            $surplusKapasitas = $totalNettRK - $pajakBulananSave - $priveBulananSave;
            $dscrDinamis = ($totAngsuranGabungan > 0) ? round($surplusKapasitas / $totAngsuranGabungan, 2) : ($surplusKapasitas > 0 ? 99.99 : 0);
        } else {
            $surplusKapasitas = $totalNettRK - $totAngsSlik;
            $dscrDinamis = ($totAngsuranGabungan > 0) ? round(($totalNettRK - $pajakBulananSave - $priveBulananSave) / $totAngsuranGabungan, 2) : 0;
        }
        $dscRK = $dscrDinamis;
        $statusRK = $dscRK >= 1.3 ? 'Aman' : ($dscRK >= 1.0 ? 'Hati-hati' : 'Berisiko');

        // 5 Rasio Finansial
        $pemasukanAcuan = $pRK + $pLainRK;
        $dsr = ($pemasukanAcuan > 0) ? round(($totAngsuranGabungan / $pemasukanAcuan) * 100, 2) : 0;
        $dar = ($totalHartaEligible > 0) ? round(($totalUtangRiil / $totalHartaEligible) * 100, 1) : 0;
        $der = ($kekayaanBersih > 0) ? round($totalUtangRiil / $kekayaanBersih, 2) : 0;
        $agunanBebas = ($statusTanah === 'bebas' ? $hartaTanah : 0) + ($statusBangunan === 'bebas' ? $hartaBangunan : 0);
        $ltv = ($agunanBebas > 0 && $plafonBaru > 0) ? round(($plafonBaru / $agunanBebas) * 100, 1) : 0;
        $kasLiquidBebas = $hartaKasUsaha + $hartaTabungan + ($statusDeposito === 'bebas' ? $hartaDeposito : 0);
        $bebanBulanan = $totalPengeluaranBulanan + $totAngsuranGabungan;
        $buffer = ($bebanBulanan > 0) ? round($kasLiquidBebas / $bebanBulanan, 1) : 0;

        $detailHartaJson = json_encode([
            'daftar_harta' => $listHartaPost,
            'daftar_utang' => $listUtangPost,
            'aset_usaha' => [
                'kas'       => $hartaKasUsaha,
                'piutang'   => $hartaPiutangUsaha,
                'persediaan'=> $hartaStokUsaha,
                'peralatan' => $hartaAlatUsaha,
                'subtotal'  => $subtotalAsetUsaha,
            ],
            'aset_pribadi' => [
                'tabungan'         => $hartaTabungan,
                'deposito'         => $hartaDeposito,
                'status_deposito'  => $statusDeposito,
                'tanah'            => $hartaTanah,
                'status_tanah'     => $statusTanah,
                'bangunan'         => $hartaBangunan,
                'status_bangunan'  => $statusBangunan,
                'kendaraan'        => $hartaKendaraan,
                'status_kendaraan' => $statusKendaraan,
                'subtotal_bruto'   => $subtotalAsetPribadiBruto,
                'aset_terikat'     => $asetTerikat,
                'subtotal_eligible'=> max(0, $subtotalAsetPribadiBruto - $asetTerikat),
            ],
            'total_harta_bruto'    => $totalHartaBruto,
            'total_harta_eligible' => $totalHartaEligible,
            'total_utang'          => $totalUtangRiil,
            'kekayaan_bersih'      => $kekayaanBersih,
            'slik' => [
                'outstanding'       => $totOutSlik,
                'angsuran_slik'     => $totAngsSlik,
                'angsuran_baru'     => $angsBaru,
                'angsuran_gabungan' => $totAngsuranGabungan,
            ],
            'rasio' => [
                'dsr'             => $dsr,
                'dar'             => $dar,
                'der'             => $der,
                'ltv'             => $ltv,
                'liquidity_buffer'=> $buffer,
            ],
            'aset_sudah_dimiliki' => !empty($input['aset_sudah_dimiliki']) ? 1 : 0,
        ]);

        $totUtangBankSlik = $hasSlikInUtangPost ? $subtotalUtangDinamis : ($totOutSlik + $subtotalUtangDinamis);
        if ($totUtangBankSlik <= 0 && !empty($input['total_baki_debet_slik'])) {
            $totUtangBankSlik = $this->cleanNumber($input['total_baki_debet_slik']);
        }
        $totCicilanSlikSave = $totAngsSlik;
        if ($totCicilanSlikSave <= 0 && !empty($input['cicilan_slik_per_bulan'])) {
            $totCicilanSlikSave = $this->cleanNumber($input['cicilan_slik_per_bulan']);
        }

        $cek = $this->keuanganModel->where('kredit_id', $kreditId)->first();
        $keepNum = function (string $key, float $default = 0.0) use ($input, $cek): float {
            if (array_key_exists($key, $input) && $input[$key] !== '' && $input[$key] !== null) {
                return $this->cleanNumber($input[$key]);
            }
            return ($cek && isset($cek[$key]) && $cek[$key] !== null && $cek[$key] !== '') ? (float)$cek[$key] : $default;
        };
        $keepNullableNum = function (string $key) use ($input, $cek): ?float {
            if (array_key_exists($key, $input)) {
                return ($input[$key] !== '' && $input[$key] !== null) ? $this->cleanNumber($input[$key]) : null;
            }
            return ($cek && isset($cek[$key]) && $cek[$key] !== null && $cek[$key] !== '') ? (float)$cek[$key] : null;
        };

        $piutangSave = null;
        if (array_key_exists('input_piutang_akhir', $input)) {
            $piutangSave = ($input['input_piutang_akhir'] !== '' && $input['input_piutang_akhir'] !== null) ? $this->cleanNumber($input['input_piutang_akhir']) : null;
        } elseif (array_key_exists('piutang_aset', $input) && $input['piutang_aset'] !== '') {
            $piutangSave = $this->cleanNumber($input['piutang_aset']);
        } elseif ($cek && isset($cek['input_piutang_akhir']) && $cek['input_piutang_akhir'] !== null && $cek['input_piutang_akhir'] !== '') {
            $piutangSave = (float)$cek['input_piutang_akhir'];
        }

        // Badan Usaha tidak memiliki input manual pembayaran pokok; jangan simpan total angsuran (pokok + bunga) ke input_pembayaran_pokok
        if (array_key_exists('input_pembayaran_pokok', $input) && $input['input_pembayaran_pokok'] !== '' && $this->cleanNumber($input['input_pembayaran_pokok']) > 0) {
            $pokokSave = $this->cleanNumber($input['input_pembayaran_pokok']);
        } elseif ($isBUKeu) {
            $pokokSave = 0;
        } else {
            $pokokSave = $totCicilanSlikSave;
        }

        $bungaSave = $isBUKeu
            ? (array_key_exists('input_beban_bunga', $input) ? $this->cleanNumber($input['input_beban_bunga']) : 0)
            : $keepNum('input_beban_bunga', 0.0);

        $dataKeu = [
            'kredit_id'                     => $kreditId,
            'pendapatan_rk'                 => $pRK,
            'detail_pendapatan_rk'          => $detailPendapatanRK,
            'pendapatan_lain_rk'            => $pLainRK,
            'keterangan_pendapatan_lain_rk' => $ketLainRK,
            'ada_bukti_pendapatan_lain_rk'  => $adaPendapatanLain,
            'bukti_pendapatan_lain_rk'      => $pathBukti,
            'hpp_persen_rk'                 => $hppPctRK,
            'hpp_nominal_rk'                => $hppNomRK,
            'detail_hpp_rk'                 => $detailHppRK,
            'total_aset_hpp_rk'             => $totalNomAsetDinamis,
            'laba_kotor_rk'                 => $grossRK,
            'biaya_hidup_persen_rk'         => $bhPctRK,
            'biaya_hidup_nominal_rk'        => $bhNomRK,
            'beban_lainnya_persen_rk'       => $blPctRK,
            'beban_lainnya_nominal_rk'      => $blNomRK,
            'detail_beban_lainnya_rk'       => $detailBebanRK,
            'laba_bersih_rk'                => $nettRK,
            'pendapatan_iv'                 => $pIV,
            'hpp_persen_iv'                 => $hppPctIV,
            'hpp_nominal_iv'                => $hppNomIV,
            'laba_kotor_iv'                 => $grossIV,
            'biaya_hidup_persen_iv'         => $bhPctIV,
            'biaya_hidup_nominal_iv'        => $bhNomIV,
            'beban_lainnya_persen_iv'       => $blPctIV,
            'beban_lainnya_nominal_iv'      => $blNomIV,
            'laba_bersih_iv'                => $nettIV,
            'angsuran_balloon'              => $this->cleanNumber($input['angsuran_balloon'] ?? 0),
            'angsuran_installment'          => $this->cleanNumber($input['angsuran_installment'] ?? 0),
            'angsuran_dipilih'              => $angsuran,
            'rasio_dsc_rk'                  => $dscRK,
            'rasio_dsc_iv'                  => $dscIV,
            'status_dsc_rk'                 => $statusRK,
            'status_dsc_iv'                 => $statusIV,

            // === INPUT NERACA & ARUS KAS TAHAP 9 (jangan timpa field yang tidak dikirim form menjadi 0) ===
            'neraca_awal_kas'               => $keepNum('neraca_awal_kas', 0.0),
            'input_piutang_akhir'           => $piutangSave,
            'input_persediaan_akhir'        => $keepNullableNum('input_persediaan_akhir'),
            'neraca_awal_piutang'           => $keepNum('neraca_awal_piutang', 0.0),
            'neraca_awal_persediaan'        => $keepNum('neraca_awal_persediaan', 0.0),
            'neraca_aset_tetap_bruto'       => $keepNum('neraca_aset_tetap_bruto', 0.0),
            'neraca_akumulasi_penyusutan'   => $keepNum('neraca_akumulasi_penyusutan', 0.0),
            'input_capex'                   => ($isBUKeu && !array_key_exists('input_capex', $input)) ? $totalNomAsetDinamis : $keepNum('input_capex', 0.0),
            'input_capex_umur_ekonomis'     => !empty($input['input_capex_umur_ekonomis']) ? (int)$input['input_capex_umur_ekonomis'] : ((int)($cek['input_capex_umur_ekonomis'] ?? 5) ?: 5),
            'beban_depresiasi'              => $keepNullableNum('beban_depresiasi'),
            'neraca_awal_aset_tetap'        => $keepNum('neraca_awal_aset_tetap', 0.0),
            'input_utang_usaha_akhir'       => $keepNullableNum('input_utang_usaha_akhir'),
            'neraca_utang_bank_lancar'      => 0,
            'neraca_utang_bank_panjang'     => $totUtangBankSlik,
            'input_pembayaran_pokok'        => $pokokSave,
            'neraca_awal_utang_usaha'       => $keepNum('neraca_awal_utang_usaha', 0.0),
            'neraca_awal_utang_bank'        => $keepNum('neraca_awal_utang_bank', 0.0),
            'neraca_hari_utang_dpo'         => !empty($input['neraca_hari_utang_dpo']) ? (int)$input['neraca_hari_utang_dpo'] : ((int)($cek['neraca_hari_utang_dpo'] ?? 30) ?: 30),
            'neraca_awal_modal_disetor'     => $this->cleanNumber($input['keu_neraca_modal_disetor'] ?? ($input['neraca_modal_disetor'] ?? 0)),
            'neraca_awal_laba_ditahan'      => $keepNum('neraca_awal_laba_ditahan', 0.0),
            'input_prive_dividen'           => $this->cleanNumber($input['input_prive_dividen'] ?? 0),
            'input_beban_bunga'             => $bungaSave,
            'input_beban_pajak'             => $keepNullableNum('input_beban_pajak'),
            'input_pinjaman_baru'           => $keepNum('input_pinjaman_baru', 0.0),
            'input_setoran_modal'           => $keepNum('input_setoran_modal', 0.0),
            'neraca_hari_stok_dio'          => !empty($input['neraca_hari_stok_dio']) ? (int)$input['neraca_hari_stok_dio'] : ((int)($cek['neraca_hari_stok_dio'] ?? 45) ?: 45),

            // === HARTA & NERACA PERORANGAN (TAB 9 & TAB 10) ===
            'harta_kas_usaha'               => $hartaKasUsaha,
            'harta_piutang_usaha'           => $hartaPiutangUsaha,
            'harta_stok_usaha'              => $hartaStokUsaha,
            'harta_alat_usaha'              => $hartaAlatUsaha,
            'harta_tabungan'                => $hartaTabungan,
            'harta_deposito'                => $hartaDeposito,
            'status_deposito'               => $statusDeposito,
            'harta_tanah'                   => $hartaTanah,
            'status_tanah'                  => $statusTanah,
            'harta_bangunan'                => $hartaBangunan,
            'status_bangunan'               => $statusBangunan,
            'harta_kendaraan'               => $hartaKendaraan,
            'status_kendaraan'              => $statusKendaraan,
            'total_harta_bruto'             => $totalHartaBruto,
            'aset_terikat_jaminan'          => $asetTerikat,
            'total_harta_eligible'          => $totalHartaEligible,
            'total_utang_riil'              => $totalUtangRiil,
            'total_angsuran_bulanan'        => $totAngsuranGabungan,
            'kekayaan_bersih'               => $kekayaanBersih,
            'neraca_utang_usaha'            => $utangDagang,
            'neraca_utang_bank_lancar'      => 0,
            'neraca_utang_bank_panjang'     => $totUtangBankSlik,
            'neraca_modal_disetor'          => $modalDisetor,
            'neraca_laba_ditahan'           => $kekayaanBersih,
            'neraca_total_ekuitas'          => $modalDisetor + $kekayaanBersih,
            'rasio_dsr'                     => $dsr,
            'rasio_dar'                     => $dar,
            'rasio_der'                     => $der,
            'rasio_ltv'                     => $ltv,
            'rasio_liquidity_buffer'        => $buffer,
            'detail_harta_json'             => $detailHartaJson,
        ];

        $keuCols = $this->keuanganModel->db->getFieldNames('kredit_keuangan_dsc');
        if (!empty($keuCols)) {
            $dataKeu = array_intersect_key($dataKeu, array_flip($keuCols));
        }

        if ($cek) {
            $this->keuanganModel->update($cek['keuangan_id'], $dataKeu);
        } else {
            $this->keuanganModel->insert($dataKeu);
        }

        // Auto-sinkronisasi perhitungan Laporan Keuangan ke tabel kredit_laporan_keuangan memakai pipeline aktual lengkap
        try {
            $kreditData = $this->kreditModel->find($kreditId);
            if ($kreditData) {
                $rawJd = $kreditData['jenis_debitur'] ?? 'Perorangan';
                $tipePemohon = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false) ? 'badan_usaha' : 'perorangan';
                $dataRekening = $this->rekeningModel->where('kredit_id', $kreditId)->findAll();
                $calcKeu = array_merge($dataKeu, [
                    'pendapatan'              => $pRK ?: $pIV,
                    'hpp'                     => $hppNomRK ?: $hppNomIV,
                    'detail_hpp_rk'           => $detailHppRK,
                    'total_aset_hpp_rk'       => $totalNomAsetDinamis,
                    'piutang_aset'            => $input['piutang_aset'] ?? null,
                    'detail_utang_json'       => $input['detail_utang_json'] ?? null,
                    'total_baki_debet_slik'   => $input['total_baki_debet_slik'] ?? null,
                    'cicilan_slik_per_bulan'  => $input['cicilan_slik_per_bulan'] ?? null,
                ]);
                $hasilSync = $this->hitungHasilLaporanAktual($kreditId, $kreditData, $tipePemohon, $calcKeu, $dataRekening, $dataSlik);
                if ($tipePemohon === 'badan_usaha' && !empty($hasilSync['rasio']) && !empty($hasilSync['neraca'])) {
                    $nrS = $hasilSync['neraca'];
                    $rsS = $hasilSync['rasio'];
                    $dscrSync = (float)($rsS['dscr'] ?? 0);
                    $syncUpdateKeu = [
                        'total_utang_riil'       => (float)($nrS['total_liabilitas'] ?? 0),
                        'total_angsuran_bulanan' => (float)($rsS['total_angsuran'] ?? 0),
                        'angsuran_dipilih'       => round((float)($rsS['angsuran_baru'] ?? 0)),
                        'rasio_dsc_rk'           => $dscrSync,
                        'status_dsc_rk'          => $dscrSync >= 1.3 ? 'Aman' : ($dscrSync >= 1.0 ? 'Hati-hati' : 'Berisiko'),
                        'rasio_dsr'              => (float)($rsS['dsr'] ?? 0),
                        'rasio_der'              => (float)($rsS['der_pro_forma'] ?? 0),
                        'neraca_modal_disetor'   => (float)($nrS['modal_disetor'] ?? 0),
                        'neraca_laba_ditahan'    => (float)($nrS['laba_ditahan_akhir'] ?? 0),
                        'neraca_total_ekuitas'   => (float)($nrS['total_ekuitas'] ?? 0),
                    ];
                    if (!empty($keuCols)) {
                        $syncUpdateKeu = array_intersect_key($syncUpdateKeu, array_flip($keuCols));
                    }
                    if (!empty($syncUpdateKeu)) {
                        $this->keuanganModel->where('kredit_id', $kreditId)->set($syncUpdateKeu)->update();
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Error auto-sync laporan keuangan: ' . $e->getMessage());
        }
    }

    public function uploadBuktiPendapatanLain()
    {
        $auth = $this->authorizeKreditRequest($this->request->getPost('kredit_id'), false, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $folder = FCPATH . 'uploads/keuangan/';
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xls', 'xlsx', 'csv', 'doc', 'docx'];
        $uploaded = [];

        $processSingle = function ($f) use ($folder, $allowedExt): array {
            if (!$f || !$f->isValid() || $f->hasMoved()) {
                return ['ok' => false, 'message' => 'File tidak valid'];
            }
            $ext = strtolower($f->getClientExtension() ?: $f->guessExtension() ?: '');
            $check = $this->validateUploadedFileContent(
                $f->getTempName(),
                $ext,
                (string)($f->getMimeType() ?: $f->getClientMimeType() ?: ''),
                (int)$f->getSize(),
                $allowedExt,
                10 * 1024 * 1024
            );
            if (!$check['ok']) {
                return $check;
            }
            $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
            $f->move($folder, $newName);
            $relPath = 'uploads/keuangan/' . $newName;
            $this->rememberUploadedTempFile($relPath);
            return [
                'ok'        => true,
                'nama_file' => $this->sanitizeClientFilename((string)$f->getClientName()),
                'path_file' => $relPath,
            ];
        };

        $lastErr = 'File tidak valid atau tidak ditemukan';
        $filesObj = $this->request->getFiles();
        if (isset($filesObj['files']) && is_array($filesObj['files'])) {
            foreach ($filesObj['files'] as $f) {
                $res = $processSingle($f);
                if (!empty($res['ok'])) {
                    $uploaded[] = ['nama_file' => $res['nama_file'], 'path_file' => $res['path_file']];
                } elseif (!empty($res['message'])) {
                    $lastErr = $res['message'];
                }
            }
        } elseif ($f = $this->request->getFile('file')) {
            $res = $processSingle($f);
            if (!empty($res['ok'])) {
                $uploaded[] = ['nama_file' => $res['nama_file'], 'path_file' => $res['path_file']];
            } elseif (!empty($res['message'])) {
                $lastErr = $res['message'];
            }
        }

        if (empty($uploaded)) {
            return $this->response->setJSON(['status' => false, 'message' => $lastErr]);
        }

        return $this->response->setJSON([
            'status'    => true,
            'message'   => count($uploaded) . ' berkas berhasil diunggah',
            'files'     => $uploaded,
            'path_file' => $uploaded[0]['path_file'],
            'nama_file' => $uploaded[0]['nama_file']
        ]);
    }

    private function simpanDisbursement($kreditId, $input)
    {
        $plafon     = $this->cleanNumber($input['plafon_pengajuan'] ?? 0);
        $provPct    = (float)($input['provisi_persen'] ?? 7);
        $provNom    = $plafon * ($provPct / 100);
        $adminPct   = (float)($input['admin_persen'] ?? 1);
        $adminNom   = $plafon * ($adminPct / 100);

        // Rincian Biaya / Potongan Lainnya (Dinamis: Keterangan & Nominal)
        $biayaLainList = [];
        $totalBiayaLain = 0;
        if (!empty($input['biaya_lain']) && is_array($input['biaya_lain'])) {
            foreach ($input['biaya_lain'] as $item) {
                $ket = trim($item['keterangan'] ?? '');
                $nom = $this->cleanNumber($item['nominal'] ?? 0);
                if ($ket !== '' || $nom > 0) {
                    $biayaLainList[] = [
                        'keterangan' => $ket ?: 'Biaya Tambahan',
                        'nominal'    => $nom
                    ];
                    $totalBiayaLain += $nom;
                }
            }
        }

        $totalPot   = $provNom + $adminNom + $totalBiayaLain;
        $netCair    = max(0, $plafon - $totalPot);

        $dataDisb = [
            'kredit_id'             => $kreditId,
            'provisi_persen'        => $provPct,
            'provisi_nominal'       => $provNom,
            'admin_persen'          => $adminPct,
            'admin_nominal'         => $adminNom,
            'agent_persen'          => 0,
            'agent_nominal'         => 0,
            'hold_angsuran_bulan'   => 0,
            'hold_angsuran_nominal' => 0,
            'asuransi_jiwa'         => 0,
            'asuransi_kebakaran'    => 0,
            'rincian_biaya_lain'    => !empty($biayaLainList) ? json_encode($biayaLainList) : null,
            'total_potongan'        => $totalPot,
            'dana_bersih_cair'      => $netCair
        ];

        $cek = $this->disbursementModel->where('kredit_id', $kreditId)->first();
        if ($cek) {
            $this->disbursementModel->update($cek['disbursement_id'], $dataDisb);
        } else {
            $this->disbursementModel->insert($dataDisb);
        }
    }

    private function simpanKomite($kreditId, $input)
    {
        $this->komiteModel->where('kredit_id', $kreditId)->delete();
        if (isset($input['komite']) && is_array($input['komite'])) {
            foreach ($input['komite'] as $row) {
                if (empty($row['role_approver'])) continue;
                $this->komiteModel->insert([
                    'kredit_id'        => $kreditId,
                    'user_id'          => session()->get('user_id'),
                    'role_approver'    => $row['role_approver'] ?? 'Komite 1',
                    'nama_approver'    => $row['nama_approver'] ?? '',
                    'status_approval'  => $row['status_approval'] ?? 'Pending',
                    'tanggal_approval' => !empty($row['tanggal_approval']) ? $row['tanggal_approval'] : date('Y-m-d'),
                    'catatan_approval' => $row['catatan_approval'] ?? ''
                ]);
            }
        }
    }

    public function uploadDokumen()
    {
        $kreditId = (int)$this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, true, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $kategori = trim((string)($this->request->getPost('kategori') ?? 'lainnya'));
        $file     = $this->request->getFile('file');

        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => false, 'message' => 'File tidak valid']);
        }

        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        $clientExt  = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        $maxBytes   = ($clientExt === 'pdf') ? (10 * 1024 * 1024) : (15 * 1024 * 1024);
        $check      = $this->validateUploadedFileContent(
            $file->getTempName(),
            $clientExt,
            (string)($file->getMimeType() ?: $file->getClientMimeType() ?: ''),
            (int)$file->getSize(),
            $allowedExt,
            $maxBytes
        );
        if (!$check['ok']) {
            return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
        }

        $folder = FCPATH . 'uploads/dokumen/';
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
        $file->move($folder, $newName);
        $destPath = $folder . $newName;

        // Server-side image optimization / compression jika ekstensi gambar
        $ext = strtolower(pathinfo($newName, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && function_exists('imagecreatefromstring')) {
            try {
                $imageInfo = @getimagesize($destPath);
                if ($imageInfo) {
                    $src = @imagecreatefromstring(file_get_contents($destPath));
                    if ($src) {
                        $width  = imagesx($src);
                        $height = imagesy($src);
                        $maxDim = 1280;
                        if ($width > $maxDim || $height > $maxDim) {
                            $ratio = min($maxDim / $width, $maxDim / $height);
                            $newW  = max(1, (int)round($width * $ratio));
                            $newH  = max(1, (int)round($height * $ratio));
                            $dst   = imagecreatetruecolor($newW, $newH);
                            if ($ext === 'png' || $ext === 'webp') {
                                imagealphablending($dst, false);
                                imagesavealpha($dst, true);
                            }
                            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);
                            if ($ext === 'png') {
                                imagepng($dst, $destPath, 9);
                            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                                imagewebp($dst, $destPath, 72);
                            } else {
                                imagejpeg($dst, $destPath, 72);
                            }
                            imagedestroy($dst);
                        } else {
                            if ($ext === 'jpg' || $ext === 'jpeg') {
                                imagejpeg($src, $destPath, 72);
                            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                                imagewebp($src, $destPath, 72);
                            } elseif ($ext === 'png') {
                                imagepng($src, $destPath, 9);
                            }
                        }
                        imagedestroy($src);
                    }
                }
            } catch (\Throwable $e) {
                // Biarkan file asli jika terjadi kendala pada GD
            }
        } elseif ($ext === 'pdf' && is_file($destPath) && filesize($destPath) > 300 * 1024 && function_exists('exec')) {
            // Optimasi PDF sisi server jika Ghostscript (gs / gswin64c) tersedia di environment
            try {
                $gsBin = '';
                foreach (['gs', 'gswin64c', 'gswin32c'] as $candBin) {
                    $checkCmd = stripos(PHP_OS, 'WIN') === 0 ? "where $candBin 2>NUL" : "command -v $candBin 2>/dev/null";
                    $found = [];
                    @exec($checkCmd, $found, $rc);
                    if ($rc === 0 && !empty($found[0])) {
                        $gsBin = trim($found[0]);
                        break;
                    }
                }
                if ($gsBin !== '') {
                    $tmpOut = $destPath . '.tmp.pdf';
                    $cmd = escapeshellarg($gsBin) . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=/ebook -dNOPAUSE -dQUIET -dBATCH -sOutputFile=' . escapeshellarg($tmpOut) . ' ' . escapeshellarg($destPath);
                    @exec($cmd, $gsOut, $gsRc);
                    if ($gsRc === 0 && is_file($tmpOut) && filesize($tmpOut) > 1024 && filesize($tmpOut) < filesize($destPath)) {
                        @rename($tmpOut, $destPath);
                    } elseif (is_file($tmpOut)) {
                        @unlink($tmpOut);
                    }
                }
            } catch (\Throwable $e) {}
        }

        $finalBytes = is_file($destPath) ? (int)filesize($destPath) : (int)$file->getSize();
        $catatan = trim($this->request->getPost('catatan') ?? '');
        $cleanName = $this->sanitizeClientFilename((string)$file->getClientName());
        $relPath   = 'uploads/dokumen/' . $newName;
        $docId = $this->dokumenModel->insert([
            'kredit_id'        => $kreditId,
            'kategori_dokumen' => $kategori,
            'nama_file_asli'   => $cleanName,
            'path_file'        => $relPath,
            'ukuran_file_bytes'=> $finalBytes,
            'tipe_file'        => $check['mime'],
            'catatan_dokumen'  => $catatan ?: $kategori
        ]);

        return $this->response->setJSON([
            'status'     => true,
            'dokumen_id' => $docId,
            'nama_file'  => $cleanName,
            'kategori'   => $kategori,
            'catatan'    => $catatan ?: $kategori,
            'ukuran_kb'  => number_format($finalBytes / 1024, 1),
            'path'       => base_url('pengajuan/stream-berkas?file=' . rawurlencode($relPath) . '&kredit_id=' . $kreditId)
        ]);
    }

    public function hapusDokumen()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setStatusCode(401)->setJSON(['status' => false, 'message' => 'Unauthorized']);
        }

        $docId = (int)($this->request->getPost('dokumen_id') ?? 0);
        $doc = $this->dokumenModel->find($docId);
        if (!$doc) {
            return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Dokumen tidak ditemukan']);
        }
        $auth = $this->authorizeKreditRequest($doc['kredit_id'] ?? null, true, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        // Hapus file fisik hanya jika tidak sedang direferensikan di kredit_rekening (Tab 8)
        if (!empty($doc['path_file'])) {
            $stillUsedInRekening = 0;
            try {
                if ($this->rekeningModel->db->fieldExists('file_rekening', 'kredit_rekening')) {
                    $stillUsedInRekening = $this->rekeningModel->where('file_rekening', $doc['path_file'])->countAllResults();
                }
            } catch (\Throwable $e) {}

            if ($stillUsedInRekening === 0) {
                $filePath = $this->resolveBerkasPath($doc['path_file']);
                if ($filePath && file_exists($filePath) && is_file($filePath)) {
                    @unlink($filePath);
                }
            }
        }

        $this->dokumenModel->delete($docId);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Dokumen berhasil dihapus'
        ]);
    }

    public function updateKategoriDokumen()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setStatusCode(401)->setJSON(['status' => false, 'message' => 'Unauthorized']);
        }

        $docId    = (int)$this->request->getPost('dokumen_id');
        $kategori = trim($this->request->getPost('kategori') ?? '');
        $catatan  = $this->request->getPost('catatan');

        $doc = $this->dokumenModel->find($docId);
        if (!$doc) {
            return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Dokumen tidak ditemukan']);
        }
        $auth = $this->authorizeKreditRequest($doc['kredit_id'] ?? null, true, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $updateData = [];
        if (!empty($kategori)) {
            $updateData['kategori_dokumen'] = $kategori;
        }
        if ($catatan !== null) {
            $updateData['catatan_dokumen'] = trim($catatan);
        }

        if (!empty($updateData)) {
            $this->dokumenModel->update($docId, $updateData);
        }

        return $this->response->setJSON([
            'status'   => true,
            'message'  => 'Keterangan / kategori dokumen berhasil diperbarui',
            'kategori' => $kategori ?: ($doc['kategori_dokumen'] ?? ''),
            'catatan'  => $catatan !== null ? trim($catatan) : ($doc['catatan_dokumen'] ?? '')
        ]);
    }

    public function hapus($id = null)
    {
        $isAjax = $this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        if ($redirect = $this->cekAuth()) {
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi login telah habis.']);
            }
            return $redirect;
        }

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            $msg = 'Data berkas pengajuan kredit tidak ditemukan.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->back()->with('error', $msg);
        }

        $userId   = (int)session()->get('user_id');
        $userRole = strtolower(trim(session()->get('jabatan') ?? ''));
        $isExecutiveOrAdmin = (strpos($userRole, 'ceo') !== false || strpos($userRole, 'direk') !== false || $userRole === 'superadmin' || $userRole === 'admin');
        $isPengusul = ($userRole === 'pengusul' || strpos($userRole, 'pengusul') !== false || strpos($userRole, 'ao') !== false || strpos($userRole, 'officer') !== false);

        // Pengusul hanya dapat menghapus berkas pengajuan miliknya (strict user_id)
        $isOwner = ($userId > 0 && !empty($kredit['user_id']) && (int)$kredit['user_id'] === $userId);

        if (!$isExecutiveOrAdmin && !($isPengusul && $isOwner)) {
            $msg = 'Akses ditolak: Anda tidak memiliki izin untuk menghapus berkas pengajuan ini.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->back()->with('error', $msg);
        }

        if ($lockMsg = $this->kreditModel->cekKunciHapusBerkas($kredit, $userRole)) {
            if ($isAjax) {
                return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $lockMsg]);
            }
            return redirect()->back()->with('error', $lockMsg);
        }

        $nomorAplikasi = $kredit['nomor_aplikasi'] ?? ('ID #' . $id);
        if (!$this->kreditModel->hapusDenganRelasi((int)$id)) {
            $msg = 'Gagal menghapus berkas pengajuan beserta data SLIK terkait.';
            if ($isAjax) {
                return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->back()->with('error', $msg);
        }

        try {
            LogAktivitasModel::catat(
                'Menghapus berkas pengajuan kredit ' . $nomorAplikasi,
                'KREDIT',
                'WARNING',
                [
                    'kredit_id'       => $id,
                    'nomor_aplikasi'  => $nomorAplikasi,
                    'nama_debitur'    => $kredit['nama_debitur'] ?? '-',
                    'plafon_pengajuan'=> $kredit['plafon_pengajuan'] ?? 0
                ]
            );
        } catch (\Throwable $e) {
            // Abaikan jika log aktivitas gagal
        }

        if ($isAjax) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Berkas pengajuan ' . esc($nomorAplikasi) . ' berhasil dihapus.'
            ]);
        }

        return redirect()->back()->with('success', 'Berkas pengajuan ' . esc($nomorAplikasi) . ' berhasil dihapus.');
    }

    public function cetak($id = null)
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            return redirect()->to('/pengajuan')->with('error', 'Data tidak ditemukan');
        }
        if (!$this->canAccessKredit($kredit, true)) {
            return redirect()->to('/dashboard')->with('error', 'Akses ditolak: Anda tidak berhak mencetak pengajuan milik pengguna lain.');
        }

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [
            'nama_aplikasi' => 'OTW Credit Engine & CAM',
            'nama_lembaga'  => 'PT BPR / Lembaga Pembiayaan',
            'logo_aplikasi' => ''
        ];

        $pengusul = $db->table('users')->where('id', $kredit['user_id'] ?? 0)->get()->getRowArray() ?? [];

        // Ambil data komite kredit (Reviewer & CEO)
        $daftarKomite = $this->komiteModel->where('kredit_id', $id)->findAll();
        $catatanDariReviewer = null;
        $keputusanCeo = null;
        if (!empty($daftarKomite)) {
            foreach ($daftarKomite as $km) {
                $roleAp = strtolower($km['role_approver'] ?? '');
                if (strpos($roleAp, 'ceo') !== false || strpos($roleAp, 'direk') !== false) {
                    $keputusanCeo = $km;
                } else {
                    $catatanDariReviewer = $km;
                }
            }
        }

        // Hitung total MV dan LV Agunan
        $agunanList = $this->agunanModel->where('kredit_id', $id)->findAll();
        $totalMV = 0;
        $totalLV = 0;
        foreach ($agunanList as $ag) {
            $mv = (float)($ag['nilai_pasar_mv'] ?? 0);
            $lv = (float)($ag['nilai_likuidasi_lv'] ?? ($mv * 0.6));
            $totalMV += $mv;
            $totalLV += $lv;
        }
        $plafonKredit = (float)($kredit['plafon_pengajuan'] ?? 0);
        $coverageMV = $plafonKredit > 0 ? round(($totalMV / $plafonKredit) * 100, 1) : 0;
        $coverageLV = $plafonKredit > 0 ? round(($totalLV / $plafonKredit) * 100, 1) : 0;

        $analisaRow = $this->analisaModel->where('kredit_id', $id)->first() ?? [];
        $eval5c = [];
        try {
            $aiService = new \App\Services\GeminiAiService();
            $eval5c = $aiService->buildViewModel5C((int)$id, !empty($analisaRow) ? $analisaRow : null);
        } catch (\Throwable $e) {
            log_message('error', 'cetak buildViewModel5C error: ' . $e->getMessage());
        }

        $rawJdCetak = $kredit['jenis_debitur'] ?? 'Perorangan';
        $tipePemohonCetak = (stripos($rawJdCetak, 'badan') !== false || stripos($rawJdCetak, 'pt') !== false || stripos($rawJdCetak, 'cv') !== false) ? 'badan_usaha' : 'perorangan';
        $slikCetakRows = $this->slikModel->where('kredit_id', $id)->findAll();
        $rekeningCetakRows = $this->rekeningModel->where('kredit_id', $id)->findAll();
        $keuanganCetakRow = $this->keuanganModel->where('kredit_id', $id)->first() ?? [];
        $hasilCetak = $this->hitungHasilLaporanAktual($id, $kredit, $tipePemohonCetak, $keuanganCetakRow, $rekeningCetakRows, $slikCetakRows);
        $slikCetakMerged = $this->mergeSlikWithDetailUtang($slikCetakRows, $keuanganCetakRow, $kredit);

        $data = [
            'title'                 => 'Credit Application & Memo (CAM) - ' . $kredit['nomor_aplikasi'],
            'kredit'                => $kredit,
            'pengusul'              => $pengusul,
            'agunan'                => $agunanList,
            'slik'                  => $slikCetakMerged,
            'webcheck'              => $this->webcheckModel->where('kredit_id', $id)->first() ?? [],
            'analisa'               => $analisaRow,
            'eval_5c'               => $eval5c,
            'rekening'              => $rekeningCetakRows,
            'keuangan'              => $keuanganCetakRow,
            'disbursement'          => $this->disbursementModel->where('kredit_id', $id)->first() ?? [],
            'komite'                => $daftarKomite,
            'catatan_dari_reviewer' => $catatanDariReviewer,
            'keputusan_ceo'         => $keputusanCeo,
            'total_mv'              => $totalMV,
            'total_lv'              => $totalLV,
            'coverage_mv'           => $coverageMV,
            'coverage_lv'           => $coverageLV,
            'referensi'             => $this->referensiModel->where('is_active', 1)->orderBy('urutan', 'ASC')->findAll(),
            'pengaturan_sistem'     => $pengaturanSistem,
            'hasil'                 => $hasilCetak,
            'laporan_keuangan'      => $hasilCetak,
        ];

        return view('pengajuan/cetak', $data);
    }

    public function aiWebCheck()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Unauthorized']);
        }

        $namaDebitur     = $this->request->getPost('nama_debitur') ?? '';
        $namaUsaha       = $this->request->getPost('nama_usaha') ?? '';
        $kota            = $this->request->getPost('kota') ?? '';
        $bidangUsaha     = $this->request->getPost('bidang_usaha') ?? '';
        $catatanTambahan = $this->request->getPost('catatan_tambahan') ?? '';
        $jenisForm       = $this->request->getPost('jenis_form') ?? 'perorangan';
        $daftarPengurus  = $this->request->getPost('daftar_pengurus') ?? '';

        // Tambahan parameter 4 Variabel Inti Pembeda Homonim (Nama & Kota Sama)
        $metaIdentitas = [
            'bentuk_usaha'   => $this->request->getPost('bentuk_usaha') ?? '',
            'tanggal_lahir'  => $this->request->getPost('tanggal_lahir') ?? '',
            'umur_debitur'   => $this->request->getPost('umur_debitur') ?? '',
            'jabatan'        => $this->request->getPost('jabatan') ?? '',
            'alamat_lengkap' => $this->request->getPost('alamat_lengkap') ?? '',
        ];

        $service = new GeminiAiService();
        $hasil = $service->investigasiWebcheck(
            $namaDebitur,
            $namaUsaha,
            $kota,
            $bidangUsaha,
            $catatanTambahan,
            $jenisForm,
            $daftarPengurus,
            $metaIdentitas
        );

        return $this->response->setJSON($hasil);
    }

    public function uploadBuktiWebcheck()
    {
        $kreditId = (int)$this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, false, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $field = trim((string)($this->request->getPost('field') ?? ''));
        $file  = $this->request->getFile('file');

        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => false, 'message' => 'File bukti tidak valid atau tidak terbaca.']);
        }

        $ext = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'];
        $check = $this->validateUploadedFileContent(
            $file->getTempName(),
            $ext,
            (string)($file->getMimeType() ?: $file->getClientMimeType() ?: ''),
            (int)$file->getSize(),
            $allowedExt,
            15 * 1024 * 1024
        );
        if (!$check['ok']) {
            return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
        }

        $folder = FCPATH . 'uploads/webcheck/';
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
        $file->move($folder, $newName);

        $pathRelatif = 'uploads/webcheck/' . $newName;
        $this->rememberUploadedTempFile($pathRelatif);
        $qs = http_build_query(array_filter([
            'file'      => $pathRelatif,
            'kredit_id' => $kreditId > 0 ? $kreditId : null,
        ], static fn($v) => $v !== null));

        return $this->response->setJSON([
            'status'    => true,
            'field'     => $field,
            'nama_file' => $this->sanitizeClientFilename((string)$file->getClientName()),
            'path'      => $pathRelatif,
            'url'       => base_url('pengajuan/stream-berkas?' . $qs)
        ]);
    }

    public function cekPerkaraMa()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Unauthorized']);
        }

        $namaDebitur = trim($this->request->getPost('nama_debitur') ?? '');
        $kota        = trim($this->request->getPost('kota') ?? '');
        $namaUsaha   = trim($this->request->getPost('nama_usaha') ?? '');

        if (empty($namaDebitur)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Nama debitur wajib diisi untuk melakukan penelusuran perkara.'
            ]);
        }

        $service = new GeminiAiService();
        $hasil = $service->cekPerkaraPengadilan($namaDebitur, $kota, $namaUsaha);

        return $this->response->setJSON($hasil);
    }

    public function analisaAi()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Unauthorized']);
        }

        $input = $this->request->getPost();
        
        $totalMV = 0;
        $totalLV = 0;
        $rincianAgunanArr = [];
        if (isset($input['agunan']) && is_array($input['agunan'])) {
            foreach ($input['agunan'] as $row) {
                $mv = $this->cleanNumber($row['nilai_pasar_mv'] ?? 0);
                $lvPct = (float)($row['persen_likuidasi'] ?? 60);
                $totalMV += $mv;
                $totalLV += $mv * ($lvPct / 100);
                $jns = !empty($row['jenis_agunan']) ? $row['jenis_agunan'] : (!empty($row['jenis_jaminan']) ? $row['jenis_jaminan'] : 'Properti/Kendaraan');
                $dok = !empty($row['dokumen_agunan']) ? $row['dokumen_agunan'] : (!empty($row['bukti_kepemilikan']) ? $row['bukti_kepemilikan'] : 'SHM/BPKB');
                if ($mv > 0) {
                    $rincianAgunanArr[] = "{$jns} ({$dok}) MV Rp " . number_format($mv, 0, ',', '.');
                }
            }
        }
        $rincianAgunan = !empty($rincianAgunanArr) ? implode('; ', $rincianAgunanArr) : ($input['jenis_jaminan'] ?? 'Agunan Properti / Kendaraan');

        $plafon = $this->cleanNumber($input['plafon_pengajuan'] ?? 0);
        $covMV = $plafon > 0 ? round(($totalMV / $plafon) * 100, 1) : 0;
        $covLV = $plafon > 0 ? round(($totalLV / $plafon) * 100, 1) : 0;

        $omzet = $this->cleanNumber($input['pendapatan_rk'] ?? ($input['pendapatan_iv'] ?? 0));
        $angsuran = $this->cleanNumber($input['angsuran_dipilih'] ?? 0);
        if ($angsuran <= 0) {
            $angsuranBalloon = $this->cleanNumber($input['angsuran_balloon'] ?? 0);
            $angsuranInstallment = $this->cleanNumber($input['angsuran_installment'] ?? 0);
            $angsuran = $angsuranInstallment > 0 ? $angsuranInstallment : $angsuranBalloon;
        }

        $tenor = max(1, (int)($input['tenor_bulan'] ?? 12));
        $bungaPct = (float)($input['bunga_per_bulan'] ?? 3);
        $skema = $input['skema_pembayaran'] ?? 'Balloon Payment';
        if ($angsuran <= 0 && $plafon > 0) {
            if (stripos($skema, 'balloon') !== false) {
                $angsuran = round($plafon * ($bungaPct / 100));
            } else {
                $angsuran = round(($plafon / $tenor) + ($plafon * ($bungaPct / 100)));
            }
        }

        $isBUAi = (stripos($input['jenis_debitur'] ?? '', 'badan') !== false || stripos($input['jenis_debitur'] ?? '', 'pt') !== false || stripos($input['jenis_debitur'] ?? '', 'cv') !== false);
        $defaultHppAi = $isBUAi ? 60 : 0;
        $hppPct = isset($input['hpp_persen_rk']) && $input['hpp_persen_rk'] !== '' ? (float)$input['hpp_persen_rk'] : $defaultHppAi;
        $bhNom  = isset($input['biaya_hidup_nominal_rk']) ? $this->cleanNumber($input['biaya_hidup_nominal_rk']) : ($omzet * ((float)($input['biaya_hidup_persen_rk'] ?? 10) / 100));
        $blNom  = isset($input['beban_lainnya_nominal_rk']) ? $this->cleanNumber($input['beban_lainnya_nominal_rk']) : ($omzet * ((float)($input['beban_lainnya_persen_rk'] ?? 10) / 100));
        $labaBersih = $omzet - ($omzet * $hppPct/100) - $bhNom - $blNom;
        $dsc = $angsuran > 0 ? round($labaBersih / $angsuran, 2) : 0;

        // Hitung struktur permodalan & neraca (Capital)
        $totalAset = 0;
        $totalUtang = 0;
        if ($isBUAi) {
            $totalAset = $this->cleanNumber($input['neraca_total_aset'] ?? 0);
            if ($totalAset <= 0) {
                $kas = $this->cleanNumber($input['neraca_awal_kas'] ?? 0);
                $piutang = $this->cleanNumber($input['input_piutang_akhir'] ?? 0);
                $persediaan = $this->cleanNumber($input['input_persediaan_akhir'] ?? 0);
                $asetTetap = $this->cleanNumber($input['neraca_aset_tetap_bruto'] ?? 0);
                $totalAset = $kas + $piutang + $persediaan + $asetTetap;
            }
            $utangUsaha = $this->cleanNumber($input['input_utang_usaha_akhir'] ?? 0);
            $utangBank1 = $this->cleanNumber($input['neraca_utang_bank_lancar'] ?? 0);
            $utangBank2 = $this->cleanNumber($input['neraca_utang_bank_panjang'] ?? 0);
            $totalUtang = $utangUsaha + $utangBank1 + $utangBank2;
        } else {
            if (!empty($input['detail_harta_json'])) {
                $decH = json_decode($input['detail_harta_json'], true);
                $listHarta = $decH['daftar_harta'] ?? (is_array($decH) && !isset($decH['daftar_utang']) ? $decH : []);
                if (is_array($listHarta)) {
                    foreach ($listHarta as $h) {
                        $nomH = is_numeric($h['nominal'] ?? null) ? (float)$h['nominal'] : (float)str_replace(['.', ','], ['', '.'], $h['nominal'] ?? 0);
                        $totalAset += $nomH;
                    }
                }
                $listUtang = $decH['daftar_utang'] ?? [];
                if (is_array($listUtang)) {
                    foreach ($listUtang as $u) {
                        $nomU = is_numeric($u['nominal'] ?? null) ? (float)$u['nominal'] : (float)str_replace(['.', ','], ['', '.'], $u['nominal'] ?? 0);
                        $totalUtang += $nomU;
                    }
                }
            }
            if ($totalAset <= 0) {
                $totalAset = $this->cleanNumber($input['total_aset'] ?? ($input['total_harta_bersih_eligible'] ?? $totalMV));
            }
        }
        $modalBersih = $totalAset - $totalUtang;
        $darStr = $totalAset > 0 ? round(($totalUtang / $totalAset) * 100, 1) . '%' : '0%';

        $service = new GeminiAiService();
        $hasil = $service->analisaKredit([
            'nama_debitur'              => $input['nama_debitur'] ?? '',
            'jenis_debitur'             => $isBUAi ? 'Badan Usaha' : 'Perorangan',
            'nama_usaha'                => $input['nama_usaha'] ?? '',
            'bidang_usaha'              => $input['bidang_usaha'] ?? ($input['jenis_usaha'] ?? 'Perdagangan / Jasa'),
            'lama_usaha'                => $input['lama_usaha'] ?? '-',
            'tujuan_pembiayaan'         => $input['tujuan_pembiayaan'] ?? 'Modal Kerja Operasional',
            'plafon_pengajuan'          => $plafon,
            'tenor_bulan'               => $tenor,
            'skema_pembayaran'          => $skema,
            'bunga_per_bulan'           => $bungaPct,
            'rincian_agunan'            => $rincianAgunan,
            'total_mv'                  => $totalMV,
            'total_lv'                  => $totalLV,
            'coverage_mv'               => $covMV,
            'coverage_lv'               => $covLV,
            'omzet'                     => $omzet,
            'laba_bersih'               => $labaBersih,
            'angsuran'                  => $angsuran,
            'rasio_dsc'                 => $dsc,
            'total_aset'                => $totalAset,
            'total_utang'               => $totalUtang,
            'modal_bersih'              => $modalBersih,
            'rasio_dar'                 => $darStr,
            'kesimpulan_kolektibilitas' => $input['kesimpulan_kolektibilitas'] ?? ($input['ringkasan_slik'] ?? 'Kolektibilitas 1 (Lancar)'),
            'ringkasan_slik'            => $input['ringkasan_slik'] ?? 'Catatan kredit lancar, tidak ada tunggakan berjalan.',
            'webcheck_status'           => 'Hasil Web Check (SIPP Pengadilan & DTTOT): Bersih, tidak ada perkara hukum aktif.'
        ]);

        return $this->response->setJSON($hasil);
    }

    public function uploadDokumenSlik()
    {
        $kreditId = (int)$this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, false, true, true, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $folder = FCPATH . 'uploads/slik';
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $uploaded = [];
        $filesObj = $this->request->getFiles();
        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

        foreach (['file_identitas' => 'identitas', 'file_permohonan' => 'permohonan'] as $key => $type) {
            if (isset($filesObj[$key]) && $filesObj[$key]->isValid() && !$filesObj[$key]->hasMoved()) {
                $f = $filesObj[$key];
                $ext = strtolower($f->getClientExtension() ?: $f->guessExtension() ?: '');
                $check = $this->validateUploadedFileContent(
                    $f->getTempName(),
                    $ext,
                    (string)($f->getMimeType() ?: $f->getClientMimeType() ?: ''),
                    (int)$f->getSize(),
                    $allowedExt,
                    15 * 1024 * 1024
                );
                if (!$check['ok']) {
                    return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
                }
                $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
                $targetFile = $folder . DIRECTORY_SEPARATOR . $newName;
                $f->move($folder, $newName);

                $mime = @mime_content_type($targetFile);
                if ($mime && str_starts_with($mime, 'image/')) {
                    $this->kompresGambarServer($targetFile, 1600, 75);
                }

                $relPath = 'uploads/slik/' . $newName;
                $this->rememberUploadedTempFile($relPath);
                $qs = http_build_query(array_filter([
                    'file'      => $relPath,
                    'kredit_id' => $kreditId > 0 ? $kreditId : null,
                ], static fn($v) => $v !== null));

                $uploaded[$type] = [
                    'name' => $this->sanitizeClientFilename((string)$f->getClientName()),
                    'path' => $relPath,
                    'url'  => base_url('pengajuan/stream-berkas?' . $qs),
                    'size' => number_format(filesize($targetFile) / 1024, 1) . ' KB'
                ];
            }
        }

        return $this->response->setJSON([
            'status' => true,
            'message' => 'Berkas berhasil diunggah',
            'files' => $uploaded
        ]);
    }

    private function kompresGambarServer($filePath, $maxWidth = 1600, $quality = 75)
    {
        if (!extension_loaded('gd') || !file_exists($filePath)) return;
        $info = @getimagesize($filePath);
        if (!$info) return;

        $mime = $info['mime'];
        $src = null;
        switch ($mime) {
            case 'image/jpeg':
                $src = @imagecreatefromjpeg($filePath);
                break;
            case 'image/png':
                $src = @imagecreatefrompng($filePath);
                break;
            case 'image/webp':
                $src = @imagecreatefromwebp($filePath);
                break;
        }
        if (!$src) return;

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w > $maxWidth || $h > $maxWidth) {
            if ($w > $h) {
                $newH = (int)round(($h * $maxWidth) / $w);
                $newW = $maxWidth;
            } else {
                $newW = (int)round(($w * $maxWidth) / $h);
                $newH = $maxWidth;
            }
            $dst = imagecreatetruecolor($newW, $newH);
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }

        if ($mime === 'image/png') {
            imagepng($src, $filePath, 6);
        } elseif ($mime === 'image/webp') {
            imagewebp($src, $filePath, $quality);
        } else {
            imagejpeg($src, $filePath, $quality);
        }
        imagedestroy($src);
    }

    public function uploadPdfSlik()
    {
        $kreditId = (int)$this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, false, true, true, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $jabatan = $this->getNormalizedRole();
        $isPetugasSlik = ($jabatan === 'superadmin' || strpos($jabatan, 'slik') !== false);
        if (!$isPetugasSlik && $this->isPetugasSlikAktif()) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => 'Akses ditolak: Pengunggahan berkas hasil SLIK khusus Petugas SLIK.'
            ]);
        }

        $file = $this->request->getFile('file_pdf');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => false, 'message' => 'File PDF tidak valid atau gagal diunggah']);
        }

        $ext = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        $check = $this->validateUploadedFileContent(
            $file->getTempName(),
            $ext,
            (string)($file->getMimeType() ?: $file->getClientMimeType() ?: ''),
            (int)$file->getSize(),
            ['pdf'],
            20 * 1024 * 1024
        );
        if (!$check['ok']) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format berkas harus PDF resmi maksimal 20 MB.']);
        }

        $newName = bin2hex(random_bytes(12)) . '.pdf';
        $targetDir = FCPATH . 'uploads/slik';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $file->move($targetDir, $newName);
        $filePath = 'uploads/slik/' . $newName;
        $this->rememberUploadedTempFile($filePath);

        if ($kreditId > 0) {
            try {
                if ($this->kreditModel->db->fieldExists('berkas_slik_pdf', 'kredit')) {
                    $this->kreditModel->update($kreditId, [
                        'berkas_slik_pdf' => $filePath
                    ]);
                }
            } catch (\Throwable $e) {}
        }

        $qs = http_build_query(array_filter([
            'file'      => $filePath,
            'kredit_id' => $kreditId > 0 ? $kreditId : null,
        ], static fn($v) => $v !== null));

        return $this->response->setJSON([
            'status'   => true,
            'message'  => 'Berkas PDF SLIK iDeb berhasil diunggah',
            'filepath' => $filePath,
            'url'      => base_url('pengajuan/stream-berkas?' . $qs),
            'filename' => $this->sanitizeClientFilename((string)$file->getClientName())
        ]);
    }

    /**
     * Pastikan setiap item pada daftar_permohonan_slik memiliki key 'index' integer unik
     */
    private function normalizeDaftarPermohonanSlik(array $list): array
    {
        $used = [];
        $nextIdx = 0;
        foreach ($list as &$row) {
            if (!is_array($row)) continue;
            if (isset($row['index']) && $row['index'] !== '' && is_numeric($row['index'])) {
                $cand = (int)$row['index'];
                if (!in_array($cand, $used, true)) {
                    $row['index'] = $cand;
                    $used[] = $cand;
                    $nextIdx = max($nextIdx, $cand + 1);
                    continue;
                }
            }
            while (in_array($nextIdx, $used, true)) {
                $nextIdx++;
            }
            $row['index'] = $nextIdx;
            $used[] = $nextIdx;
            $nextIdx++;
        }
        unset($row);
        return array_values(array_filter($list, 'is_array'));
    }

    /**
     * Gabungkan daftar_permohonan_slik dari client dengan data DB tanpa menghilangkan hasil terbit Petugas SLIK
     */
    private function mergeDaftarPermohonanSlik(array $postList, array $dbList, bool $preservePublishedFromDb = true, bool $allowEmpty = false): array
    {
        $normDb = $this->normalizeDaftarPermohonanSlik($dbList);
        if (empty($postList)) {
            return $allowEmpty ? [] : $normDb;
        }
        $normPost = $this->normalizeDaftarPermohonanSlik($postList);
        if (!$preservePublishedFromDb || empty($normDb)) {
            return $normPost;
        }

        $dbMap = [];
        foreach ($normDb as $d) {
            $dbMap[(int)$d['index']] = $d;
        }

        foreach ($normPost as &$item) {
            $idx = (int)$item['index'];
            if (!isset($dbMap[$idx])) {
                continue;
            }
            $dbRow = $dbMap[$idx];
            $dbSt = strtolower(trim((string)($dbRow['status'] ?? '')));
            $dbHasPublished = ($dbSt === 'telah terbit' || $dbSt === 'terbit' || !empty($dbRow['berkas_pdf']) || !empty($dbRow['berkas_txt']));
            if ($dbHasPublished) {
                $item['status'] = $dbRow['status'] ?? 'Telah Terbit';
                $item['hasil']  = $dbRow['hasil'] ?? ($item['hasil'] ?? 'Lancar');
                if (!empty($dbRow['berkas_pdf'])) $item['berkas_pdf'] = $dbRow['berkas_pdf'];
                if (!empty($dbRow['berkas_txt'])) $item['berkas_txt'] = $dbRow['berkas_txt'];
            }
        }
        unset($item);
        return $normPost;
    }

    /**
     * Hitung status_slik & hasil_slik agregat dari seluruh subjek daftar_permohonan_slik
     */
    private function hitungAgregatStatusSlik(array $daftarSlik, string $fallbackHasil = 'Lancar'): array
    {
        if (empty($daftarSlik)) {
            return [
                'status_slik'  => 'Terbit',
                'hasil_slik'   => $fallbackHasil,
                'semua_terbit' => true,
            ];
        }

        $semuaTerbit = true;
        $priorityMap = ['lancar' => 1, 'dpk' => 2, 'kurang lancar' => 3, 'diragukan' => 4, 'macet' => 5];
        $worstRank = 0;
        $worstHasil = $fallbackHasil;

        foreach ($daftarSlik as $row) {
            $st = strtolower(trim((string)($row['status'] ?? '')));
            $isPublished = ($st === 'telah terbit' || $st === 'terbit');
            if (!$isPublished) {
                $semuaTerbit = false;
                continue;
            }
            $h = trim((string)($row['hasil'] ?? ''));
            if ($h !== '' && strtolower($h) !== 'menunggu') {
                $rank = $priorityMap[strtolower($h)] ?? 1;
                if ($rank >= $worstRank) {
                    $worstRank = $rank;
                    $worstHasil = $h;
                }
            }
        }

        return [
            'status_slik'  => $semuaTerbit ? 'Terbit' : 'Menunggu Pengecekan',
            'hasil_slik'   => $semuaTerbit ? $worstHasil : 'Menunggu Pengecekan Petugas SLIK',
            'semua_terbit' => $semuaTerbit,
        ];
    }

    public function uploadHasilSlik()
    {
        $kreditId = $this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, false, true, true, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $jabatan    = $this->getNormalizedRole();
        $isPetugasSlik = ($jabatan === 'superadmin' || strpos($jabatan, 'slik') !== false);
        if (!$isPetugasSlik && $this->isPetugasSlikAktif()) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => 'Akses ditolak: Verifikasi dan penerbitan hasil SLIK khusus dilakukan oleh Petugas SLIK.'
            ]);
        }

        $this->ensureSlikSchema($this->db);

        $activeIdx  = $this->request->getPost('active_index');
        $hasilSlik  = $this->request->getPost('hasil_slik') ?? 'Lancar';
        $statusItem = 'Telah Terbit';

        $filePdf = $this->request->getFile('file_pdf');
        $fileTxt = $this->request->getFile('file_txt');

        if ($filePdf && $filePdf->isValid() && !$filePdf->hasMoved()) {
            $extPdf = strtolower($filePdf->getClientExtension() ?: $filePdf->guessExtension() ?: '');
            $pdfCheck = $this->validateUploadedFileContent(
                $filePdf->getTempName(),
                $extPdf,
                (string)($filePdf->getMimeType() ?: $filePdf->getClientMimeType() ?: ''),
                (int)$filePdf->getSize(),
                ['pdf'],
                20 * 1024 * 1024
            );
            if (!$pdfCheck['ok']) {
                return $this->response->setJSON(['status' => false, 'message' => 'Format file PDF harus .pdf resmi maksimal 20 MB']);
            }
        }

        if ($fileTxt && $fileTxt->isValid() && !$fileTxt->hasMoved()) {
            $extTxt = strtolower($fileTxt->getClientExtension() ?: $fileTxt->guessExtension() ?: '');
            $txtCheck = $this->validateUploadedFileContent(
                $fileTxt->getTempName(),
                $extTxt,
                (string)($fileTxt->getMimeType() ?: $fileTxt->getClientMimeType() ?: ''),
                (int)$fileTxt->getSize(),
                ['txt'],
                10 * 1024 * 1024
            );
            if (!$txtCheck['ok']) {
                return $this->response->setJSON(['status' => false, 'message' => 'Format file teks harus .txt resmi maksimal 10 MB']);
            }
        }

        $existingKredit = $auth['kredit'];

        $targetDir = FCPATH . 'uploads/slik';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $pdfPath = null;
        if ($filePdf && $filePdf->isValid()) {
            $newNamePdf = bin2hex(random_bytes(12)) . '.pdf';
            $filePdf->move($targetDir, $newNamePdf);
            $pdfPath = 'uploads/slik/' . $newNamePdf;
            $this->rememberUploadedTempFile($pdfPath);
        }

        $txtPath = null;
        if ($fileTxt && $fileTxt->isValid()) {
            $newNameTxt = bin2hex(random_bytes(12)) . '.txt';
            $fileTxt->move($targetDir, $newNameTxt);
            $txtPath = 'uploads/slik/' . $newNameTxt;
            $this->rememberUploadedTempFile($txtPath);
        }

        // Sinkronisasi daftar_permohonan_slik JSON berbasis data DB agar perubahan paralel antar peran tidak saling menimpa
        $dbList = [];
        if ($existingKredit && !empty($existingKredit['daftar_permohonan_slik'])) {
            $decodedDb = json_decode($existingKredit['daftar_permohonan_slik'], true);
            if (is_array($decodedDb)) $dbList = $decodedDb;
        }
        $postList = [];
        $daftarSlikPost = $this->request->getPost('daftar_permohonan_slik');
        if (!empty($daftarSlikPost)) {
            $decodedPost = json_decode($daftarSlikPost, true);
            if (is_array($decodedPost)) $postList = $decodedPost;
        }

        if (!empty($dbList) && $isPetugasSlik) {
            $daftarSlikArray = $this->normalizeDaftarPermohonanSlik($dbList);
        } elseif (!empty($postList)) {
            $daftarSlikArray = $this->mergeDaftarPermohonanSlik($postList, $dbList, true);
        } else {
            $daftarSlikArray = $this->normalizeDaftarPermohonanSlik($dbList);
        }

        $targetIdx = null;
        $targetNamaDeb = '';
        if (!empty($daftarSlikArray)) {
            $matched = false;
            if ($activeIdx !== null && $activeIdx !== '') {
                $targetIdx = (int)$activeIdx;
                foreach ($daftarSlikArray as &$item) {
                    if (isset($item['index']) && (int)$item['index'] === $targetIdx) {
                        $item['status'] = $statusItem;
                        $item['hasil']  = $hasilSlik;
                        if ($pdfPath) $item['berkas_pdf'] = $pdfPath;
                        if ($txtPath) $item['berkas_txt'] = $txtPath;
                        if (!empty($item['nama'])) $targetNamaDeb = trim((string)$item['nama']);
                        $matched = true;
                        break;
                    }
                }
                unset($item);
                if (!$matched) {
                    return $this->response->setJSON([
                        'status'  => false,
                        'message' => 'Subjek permohonan SLIK tidak ditemukan atau daftar subjek telah berubah. Silakan muat ulang halaman lalu coba lagi.'
                    ]);
                }
            } elseif (isset($daftarSlikArray[0])) {
                $targetIdx = isset($daftarSlikArray[0]['index']) ? (int)$daftarSlikArray[0]['index'] : 0;
                $daftarSlikArray[0]['status'] = $statusItem;
                $daftarSlikArray[0]['hasil']  = $hasilSlik;
                if ($pdfPath) $daftarSlikArray[0]['berkas_pdf'] = $pdfPath;
                if ($txtPath) $daftarSlikArray[0]['berkas_txt'] = $txtPath;
                if (!empty($daftarSlikArray[0]['nama'])) $targetNamaDeb = trim((string)$daftarSlikArray[0]['nama']);
            }
        }

        $agregat = $this->hitungAgregatStatusSlik($daftarSlikArray, $hasilSlik);
        $statusSlikParent = $agregat['status_slik'];
        $hasilSlikParent  = $agregat['hasil_slik'];

        $updateData = [
            'status_slik'      => $statusSlikParent,
            'hasil_slik'       => $hasilSlikParent,
            'slik_verified_by' => session()->get('nama_lengkap') ?: ($isPetugasSlik ? 'Petugas SLIK OJK' : 'Staff Pengusul Kredit')
        ];
        if (!empty($agregat['semua_terbit'])) {
            $updateData['slik_verified_at'] = date('Y-m-d H:i:s');
        }
        if ($pdfPath) {
            $updateData['berkas_slik_pdf'] = $pdfPath;
        }
        if ($txtPath) {
            $updateData['berkas_slik_txt'] = $txtPath;
        }
        if (!empty($daftarSlikArray)) {
            $updateData['daftar_permohonan_slik'] = json_encode(array_values($daftarSlikArray));
        }

        $statusSlik = $statusSlikParent;
        $hasilSlik  = $hasilSlikParent;

        if ($kreditId) {
            try {
                $tableCols = $this->kreditModel->db->getFieldNames('kredit');
                if (is_array($tableCols) && !empty($tableCols)) {
                    $updateData = array_intersect_key($updateData, array_flip($tableCols));
                }
            } catch (\Throwable $e) {}
            $this->kreditModel->update($kreditId, $updateData);
        }

        // Otomatis ekstrak data fasilitas dari berkas hasil SLIK (prioritas TXT JSON resmi OJK -> PDF regex -> AI Vision)
        $extractedFacilities = [];
        $namaDeb = $targetNamaDeb;
        if ($namaDeb === '' && $kreditId) {
            $krRef = $existingKredit ?? $this->kreditModel->find($kreditId);
            $namaDeb = !empty($krRef['nama_debitur']) ? $krRef['nama_debitur'] : '';
        }
        if ($txtPath && file_exists(FCPATH . $txtPath)) {
            $extractedFacilities = $this->parseSlikFacilitiesFromTxt(FCPATH . $txtPath, $namaDeb);
        }
        if (empty($extractedFacilities) && $pdfPath && file_exists(FCPATH . $pdfPath)) {
            $extractedFacilities = $this->parseSlikFacilitiesFromPdf(FCPATH . $pdfPath, $namaDeb);
            if (empty($extractedFacilities)) {
                $aiSlik = (new \App\Services\GeminiAiService())->ekstrakSlikPdf(FCPATH . $pdfPath, $namaDeb);
                if (!empty($aiSlik['status']) && !empty($aiSlik['facilities'])) {
                    $extractedFacilities = $aiSlik['facilities'];
                }
            }
        }
        if (!empty($extractedFacilities) && $kreditId) {
            $this->simpanFasilitasSlikTerEkstrak($kreditId, $extractedFacilities, $targetIdx, $namaDeb);
        } else {
            // Fallback simpan rincian fasilitas SLIK yang dikirim secara eksplisit bila tanpa ekstraksi file baru
            $hasUploadedResultFile = (($txtPath !== null && is_file(FCPATH . $txtPath)) || ($pdfPath !== null && is_file(FCPATH . $pdfPath)));
            $slikFasilitasPost = $this->request->getPost('slik_fasilitas');
            if (!$hasUploadedResultFile && !empty($slikFasilitasPost)) {
                $fasilitasArray = json_decode($slikFasilitasPost, true);
                if (is_array($fasilitasArray) && !empty($fasilitasArray) && $kreditId) {
                    foreach ($fasilitasArray as &$facItem) {
                        if (empty($facItem['nama_debitur'])) {
                            $facItem['nama_debitur'] = $namaDeb ?: 'Debitur';
                        }
                    }
                    unset($facItem);
                    $this->simpanFasilitasSlikTerEkstrak($kreditId, $fasilitasArray, $targetIdx, $namaDeb);
                }
            } elseif ($hasUploadedResultFile && $kreditId) {
                // Jika file hasil SLIK baru bersih (0 fasilitas), bersihkan baris lama milik subjek ini saja
                $this->hapusFasilitasSlikSubjek((int)$kreditId, $targetIdx, $namaDeb);
            }
        }

        $allFacilities = $kreditId ? $this->slikModel->where('kredit_id', $kreditId)->findAll() : $extractedFacilities;

        $pdfStreamUrl = null;
        if ($pdfPath) {
            $qsPdf = http_build_query(array_filter([
                'file'      => $pdfPath,
                'kredit_id' => !empty($kreditId) ? (int)$kreditId : null,
            ], static fn($v) => $v !== null));
            $pdfStreamUrl = base_url('pengajuan/stream-berkas?' . $qsPdf);
        }

        return $this->response->setJSON([
            'status'                 => true,
            'message'                => 'Hasil SLIK berhasil disimpan dan diterbitkan!',
            'hasil_slik'             => $hasilSlik,
            'status_slik'            => $statusSlik,
            'semua_terbit'           => !empty($agregat['semua_terbit']),
            'pdf_path'               => $pdfPath,
            'pdf_url'                => $pdfStreamUrl,
            'txt_path'               => $txtPath,
            'facilities'             => $extractedFacilities,
            'all_facilities'         => $allFacilities,
            'daftar_permohonan_slik' => $updateData['daftar_permohonan_slik'] ?? null
        ]);
    }

    /**
     * Upload berkas Rekening Koran (PDF / Gambar) dan ekstraksi otomatis dengan Gemini AI
     * Mendukung mode fast-path (teks/canvas PDF.js tanpa biner penuh bila PDF berukuran besar)
     */
    public function uploadOcrRekening()
    {
        try {
            $kreditId = $this->request->getPost('kredit_id');
            $auth = $this->authorizeKreditRequest($kreditId, false, false, true);
            if (!$auth['ok']) {
                return $auth['response'];
            }

            $preExtractedText   = trim((string)($this->request->getPost('extracted_pdf_text') ?? ''));
            $rawExtractedImages = trim((string)($this->request->getPost('extracted_pdf_images') ?? ''));
            $preExtractedImages = [];
            if ($rawExtractedImages !== '') {
                $decImgs = json_decode($rawExtractedImages, true);
                if (is_array($decImgs)) {
                    $preExtractedImages = $decImgs;
                }
            }
            $hasPreContent = (mb_strlen($preExtractedText) >= 40) || !empty($preExtractedImages);

            $file         = $this->request->getFile('file_rekening');
            $hasValidFile = ($file && $file->isValid() && !$file->hasMoved());
            $fileUploadError = ($file && !$file->isValid()) ? $file->getErrorString() : '';

            if (!$hasValidFile && !$hasPreContent) {
                return $this->response->setJSON([
                    'status'  => false,
                    'message' => 'Berkas rekening koran tidak valid atau gagal diunggah: ' . ($file ? $file->getErrorString() : 'File kosong')
                ]);
            }

            $filePath   = '';
            $fullPath   = '';
            $clientName = trim((string)($this->request->getPost('file_name_hint') ?? 'rekening_koran.pdf'));
            $clientMime = 'application/pdf';

            if ($hasValidFile) {
                $clientName = $this->sanitizeClientFilename((string)$file->getClientName());
                $ext = strtolower($file->getClientExtension() ?: pathinfo($clientName, PATHINFO_EXTENSION) ?: $file->guessExtension() ?: '');
                $check = $this->validateUploadedFileContent(
                    $file->getTempName(),
                    $ext,
                    (string)($file->getMimeType() ?: $file->getClientMimeType() ?: ''),
                    (int)$file->getSize(),
                    ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
                    35 * 1024 * 1024
                );
                if (!$check['ok']) {
                    return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
                }
                $clientMime = $check['mime'];

                $targetDir = FCPATH . 'uploads/rekening_koran';
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }

                $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
                try {
                    $file->move($targetDir, $newName);
                    $filePath = 'uploads/rekening_koran/' . $newName;
                    $fullPath = $targetDir . '/' . $newName;
                } catch (\Throwable $moveErr) {
                    $targetDir = WRITEPATH . 'uploads/rekening_koran';
                    if (!is_dir($targetDir)) {
                        @mkdir($targetDir, 0755, true);
                    }
                    $file->move($targetDir, $newName);
                    $filePath = 'writable/uploads/rekening_koran/' . $newName;
                    $fullPath = $targetDir . '/' . $newName;
                }
                $this->rememberUploadedTempFile($filePath);

                if ($kreditId && $filePath !== '') {
                    try {
                        if ($this->kreditModel->db->fieldExists('berkas_rekening_koran', 'kredit')) {
                            $this->db->table('kredit')->where('kredit_id', $kreditId)->update([
                                'berkas_rekening_koran' => $filePath
                            ]);
                        }
                    } catch (\Throwable $e) {}

                    try {
                        $this->dokumenModel->insert([
                            'kredit_id'         => $kreditId,
                            'kategori_dokumen'  => 'Rekening Koran',
                            'nama_file_asli'    => $clientName,
                            'path_file'         => $filePath,
                            'ukuran_file_bytes' => is_file($fullPath) ? filesize($fullPath) : 0,
                            'tipe_file'         => $clientMime,
                            'catatan_dokumen'   => 'Rekening Koran (Ekstraksi Otomatis)'
                        ]);
                    } catch (\Throwable $e) {}
                }
            }

            // Kumpulkan konteks debitur & daftar rekening yang sudah diunggah (untuk deteksi transfer sendiri & profil karyawan)
            $kreditRowOcr = $auth['kredit'] ?? [];
            $existingRekOcr = [];
            if ($kreditId) {
                $existingRekOcr = $this->rekeningModel->where('kredit_id', $kreditId)->findAll();
            }
            $clientRekJson = trim((string)($this->request->getPost('existing_rekenings') ?? ''));
            if ($clientRekJson !== '') {
                $decClientRek = json_decode($clientRekJson, true);
                if (is_array($decClientRek)) {
                    $existingRekOcr = array_merge($existingRekOcr, $decClientRek);
                }
            }
            $rawJdOcr = strtolower((string)($this->request->getPost('jenis_debitur') ?? ($kreditRowOcr['jenis_debitur'] ?? 'Perorangan')));
            $isBuOcr = (strpos($rawJdOcr, 'badan') !== false || strpos($rawJdOcr, 'pt') !== false || strpos($rawJdOcr, 'cv') !== false);
            $usahaOcr = $kreditId ? $this->usahaModel->where('kredit_id', $kreditId)->findAll() : [];
            $postJenisPekerjaan = trim((string)($this->request->getPost('jenis_pekerjaan') ?? ''));
            if ($postJenisPekerjaan !== '') {
                $usahaOcr = [['jenis_pekerjaan' => $postJenisPekerjaan, 'status_pekerjaan' => trim((string)($this->request->getPost('status_pekerjaan') ?? ''))]];
            }
            $ocrContext = [
                'is_perorangan'      => !$isBuOcr,
                'is_karyawan'        => !$isBuOcr && \App\Models\KreditRekeningModel::isPeroranganKaryawan($kreditRowOcr, $usahaOcr),
                'nama_debitur'       => trim((string)($this->request->getPost('nama_debitur') ?? ($kreditRowOcr['nama_debitur'] ?? ''))),
                'existing_rekenings' => $existingRekOcr,
            ];

            // Panggil AI Service untuk mengekstrak & mengklasifikasikan transaksi
            $aiService = new \App\Services\GeminiAiService();
            $res = $aiService->ekstrakRekeningKoran($fullPath, $clientMime, $preExtractedText, $preExtractedImages, $ocrContext);

            $streamFileUrl = '';
            if ($filePath !== '') {
                $qs = http_build_query(array_filter([
                    'file'      => $filePath,
                    'kredit_id' => $kreditId ?: null,
                ], static fn($v) => $v !== '' && $v !== null));
                $streamFileUrl = base_url('pengajuan/stream-berkas?' . $qs);
            }

            return $this->response->setJSON([
                'status'            => $res['status'] ?? true,
                'message'           => $res['message'] ?? 'Ekstraksi rekening koran berhasil',
                'file_path'         => $filePath,
                'file_saved'        => ($filePath !== ''),
                'file_upload_error' => $fileUploadError,
                'file_name'         => $clientName,
                'file_url'          => $streamFileUrl,
                'data'              => $res['data'] ?? []
            ]);
        } catch (\Throwable $err) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Gagal memproses berkas rekening koran: ' . $err->getMessage()
            ]);
        }
    }

    /**
     * Simpan lampiran berkas Rekening Koran secara terpisah di latar belakang (untuk berkas PDF besar)
     */
    public function uploadFileRekeningSaja()
    {
        try {
            $kreditId   = $this->request->getPost('kredit_id');
            $rekeningId = $this->request->getPost('rekening_id');
            $auth = $this->authorizeKreditRequest($kreditId, false, false, true);
            if (!$auth['ok']) {
                return $auth['response'];
            }
            if (!empty($rekeningId)) {
                $rekRow = $this->rekeningModel->find((int)$rekeningId);
                if (!$rekRow) {
                    return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Baris rekening tidak ditemukan.']);
                }
                if (!empty($kreditId) && (int)$rekRow['kredit_id'] !== (int)$kreditId) {
                    return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak: rekening tidak sesuai pengajuan.']);
                }
                $rekAuth = $this->authorizeKreditRequest($rekRow['kredit_id'] ?? null, true, false, true);
                if (!$rekAuth['ok']) {
                    return $rekAuth['response'];
                }
            }

            $file = $this->request->getFile('file_rekening');
            if (!$file || !$file->isValid() || $file->hasMoved()) {
                return $this->response->setJSON(['status' => false, 'message' => 'File tidak tersedia']);
            }
            $cleanName = $this->sanitizeClientFilename((string)$file->getClientName());
            $ext = strtolower($file->getClientExtension() ?: pathinfo($cleanName, PATHINFO_EXTENSION) ?: $file->guessExtension() ?: '');
            $check = $this->validateUploadedFileContent(
                $file->getTempName(),
                $ext,
                (string)($file->getMimeType() ?: $file->getClientMimeType() ?: ''),
                (int)$file->getSize(),
                ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
                35 * 1024 * 1024
            );
            if (!$check['ok']) {
                return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
            }

            $targetDir = FCPATH . 'uploads/rekening_koran';
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            $newName = bin2hex(random_bytes(12)) . '.' . $check['ext'];
            try {
                $file->move($targetDir, $newName);
                $filePath = 'uploads/rekening_koran/' . $newName;
            } catch (\Throwable $moveErr) {
                $targetDir = WRITEPATH . 'uploads/rekening_koran';
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }
                $file->move($targetDir, $newName);
                $filePath = 'writable/uploads/rekening_koran/' . $newName;
            }
            $this->rememberUploadedTempFile($filePath);

            $nomorRek = trim((string)($this->request->getPost('nomor_rekening') ?? ''));
            $this->tautkanFileRekeningKeDatabase($kreditId, $rekeningId, $nomorRek, $filePath, $cleanName, (int)$file->getSize(), $check['mime'], 'Rekening Koran (Diunggah Langsung dari Modal)');

            $qs = http_build_query(array_filter([
                'file'        => $filePath,
                'kredit_id'   => $kreditId ?: null,
                'rekening_id' => $rekeningId ?: null,
            ], static fn($v) => $v !== '' && $v !== null));
            $streamFileUrl = base_url('pengajuan/stream-berkas?' . $qs);
            return $this->response->setJSON([
                'status'    => true,
                'file_path' => $filePath,
                'file_name' => $cleanName,
                'file_url'  => $streamFileUrl,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Unggah berkas Rekening Koran secara bertahap (chunk base64 <= 800KB per request)
     * agar PDF besar tetap tersimpan permanen meski ada batas upload_max_filesize / post_max_size.
     */
    public function uploadFileRekeningChunk()
    {
        try {
            $kreditId    = $this->request->getPost('kredit_id');
            $rekeningId  = $this->request->getPost('rekening_id');
            $auth = $this->authorizeKreditRequest($kreditId, false, false, true);
            if (!$auth['ok']) {
                return $auth['response'];
            }
            if (!empty($rekeningId)) {
                $rekRow = $this->rekeningModel->find((int)$rekeningId);
                if (!$rekRow) {
                    return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Baris rekening tidak ditemukan.']);
                }
                if (!empty($kreditId) && (int)$rekRow['kredit_id'] !== (int)$kreditId) {
                    return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak: rekening tidak sesuai pengajuan.']);
                }
                $rekAuth = $this->authorizeKreditRequest($rekRow['kredit_id'] ?? null, true, false, true);
                if (!$rekAuth['ok']) {
                    return $rekAuth['response'];
                }
            }

            $uploadId    = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($this->request->getPost('upload_id') ?? ''));
            $chunkIndex  = (int)($this->request->getPost('chunk_index') ?? -1);
            $totalChunks = (int)($this->request->getPost('total_chunks') ?? 0);
            $fileName    = $this->sanitizeClientFilename((string)($this->request->getPost('file_name') ?? 'rekening_koran.pdf'));
            $chunkData   = (string)($this->request->getPost('chunk_data') ?? '');
            $nomorRek    = trim((string)($this->request->getPost('nomor_rekening') ?? ''));

            if ($uploadId === '' || $chunkIndex < 0 || $totalChunks <= 0 || $totalChunks > 40 || $chunkIndex >= $totalChunks || $chunkData === '') {
                return $this->response->setJSON(['status' => false, 'message' => 'Parameter chunk tidak valid.']);
            }

            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
                return $this->response->setJSON(['status' => false, 'message' => 'Format file tidak didukung.']);
            }

            $decoded = base64_decode($chunkData, true);
            if ($decoded === false || strlen($decoded) > 1024 * 1024) {
                return $this->response->setJSON(['status' => false, 'message' => 'Data potongan berkas tidak valid.']);
            }

            $userPrefix = (int)session()->get('user_id');
            $tmpDir = WRITEPATH . 'uploads/tmp_rek_chunks/';
            if (!is_dir($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }
            $partPath = $tmpDir . $userPrefix . '_' . $uploadId . '_' . $chunkIndex . '.part';
            if (file_put_contents($partPath, $decoded) === false) {
                return $this->response->setJSON(['status' => false, 'message' => 'Gagal menyimpan potongan berkas.']);
            }

            if ($chunkIndex < $totalChunks - 1) {
                return $this->response->setJSON(['status' => true, 'completed' => false, 'chunk_index' => $chunkIndex]);
            }

            // Gabungkan semua potongan di temp terlebih dahulu sebelum memindahkan ke direktori publik
            $newName  = bin2hex(random_bytes(12)) . '.' . $ext;
            $assembledTmp = $tmpDir . $userPrefix . '_' . $uploadId . '_assembled.' . $ext;
            $outHandle = @fopen($assembledTmp, 'wb');
            if (!$outHandle) {
                return $this->response->setJSON(['status' => false, 'message' => 'Gagal menyusun file sementara di server.']);
            }

            for ($i = 0; $i < $totalChunks; $i++) {
                $pFile = $tmpDir . $userPrefix . '_' . $uploadId . '_' . $i . '.part';
                if (!is_file($pFile)) {
                    fclose($outHandle);
                    @unlink($assembledTmp);
                    return $this->response->setJSON(['status' => false, 'message' => 'Potongan berkas tidak lengkap.']);
                }
                fwrite($outHandle, (string)file_get_contents($pFile));
                @unlink($pFile);
            }
            fclose($outHandle);

            $fileSize = is_file($assembledTmp) ? (int)filesize($assembledTmp) : 0;
            $detectedMime = function_exists('mime_content_type') ? (string)@mime_content_type($assembledTmp) : '';
            $check = $this->validateUploadedFileContent($assembledTmp, $ext, $detectedMime, $fileSize, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], 35 * 1024 * 1024);
            if (!$check['ok']) {
                @unlink($assembledTmp);
                return $this->response->setJSON(['status' => false, 'message' => $check['message']]);
            }

            $targetDir = FCPATH . 'uploads/rekening_koran';
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            $fullPath = $targetDir . '/' . $newName;
            $filePath = 'uploads/rekening_koran/' . $newName;
            if (!@rename($assembledTmp, $fullPath)) {
                $targetDir = WRITEPATH . 'uploads/rekening_koran';
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }
                $fullPath = $targetDir . '/' . $newName;
                $filePath = 'writable/uploads/rekening_koran/' . $newName;
                if (!@rename($assembledTmp, $fullPath)) {
                    @unlink($assembledTmp);
                    return $this->response->setJSON(['status' => false, 'message' => 'Gagal memindahkan file ke tujuan di server.']);
                }
            }
            $this->rememberUploadedTempFile($filePath);

            $this->tautkanFileRekeningKeDatabase($kreditId, $rekeningId, $nomorRek, $filePath, $fileName, $fileSize, $check['mime'], 'Rekening Koran (Upload Bertahap)');

            $qs = http_build_query(array_filter([
                'file'        => $filePath,
                'kredit_id'   => $kreditId ?: null,
                'rekening_id' => $rekeningId ?: null,
            ], static fn($v) => $v !== '' && $v !== null));

            return $this->response->setJSON([
                'status'    => true,
                'completed' => true,
                'file_path' => $filePath,
                'file_name' => $fileName,
                'file_url'  => base_url('pengajuan/stream-berkas?' . $qs),
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Simpan tautan path berkas Rekening Koran ke kredit, kredit_rekening, dan kredit_dokumen
     */
    private function tautkanFileRekeningKeDatabase($kreditId, $rekeningId, string $nomorRek, string $filePath, string $clientName, int $fileSize, string $clientMime, string $catatan)
    {
        if ($kreditId && $filePath !== '') {
            try {
                if ($this->kreditModel->db->fieldExists('berkas_rekening_koran', 'kredit')) {
                    $this->db->table('kredit')->where('kredit_id', $kreditId)->update([
                        'berkas_rekening_koran' => $filePath
                    ]);
                }
            } catch (\Throwable $e) {}

            try {
                $this->dokumenModel->insert([
                    'kredit_id'         => $kreditId,
                    'kategori_dokumen'  => 'Rekening Koran',
                    'nama_file_asli'    => $clientName,
                    'path_file'         => $filePath,
                    'ukuran_file_bytes' => $fileSize,
                    'tipe_file'         => $clientMime,
                    'catatan_dokumen'   => $catatan
                ]);
            } catch (\Throwable $e) {}
        }

        if ($rekeningId) {
            try {
                $rekRow = $this->rekeningModel->find((int)$rekeningId);
                if ($rekRow && (empty($kreditId) || (int)$rekRow['kredit_id'] === (int)$kreditId)) {
                    $krOwner = $this->kreditModel->find((int)$rekRow['kredit_id']);
                    if ($krOwner && $this->canAccessKredit($krOwner, false)) {
                        $this->rekeningModel->update($rekeningId, ['file_rekening' => $filePath]);
                    }
                }
            } catch (\Throwable $e) {}
        } elseif ($kreditId && $nomorRek !== '') {
            try {
                if ($this->rekeningModel->db->fieldExists('file_rekening', 'kredit_rekening')) {
                    $this->db->table('kredit_rekening')
                        ->where('kredit_id', $kreditId)
                        ->where('nomor_rekening', $nomorRek)
                        ->update(['file_rekening' => $filePath]);
                }
            } catch (\Throwable $e) {}
        }
    }

    /**
     * Endpoint streaming berkas PDF/Gambar secara inline, mendukung berkas di FCPATH maupun WRITEPATH,
     * Hanya menampilkan berkas PDF/gambar asli yang diunggah (tanpa e-Statement buatan).
     */
    public function streamBerkas()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        $file       = trim((string)($this->request->getGet('file') ?? ''));
        $kreditId   = $this->request->getGet('kredit_id');
        $rekeningId = $this->request->getGet('rekening_id');
        $krContext  = null;

        $paths = [];
        if ($rekeningId) {
            $rek = $this->rekeningModel->find((int)$rekeningId);
            if ($rek) {
                if (!empty($kreditId) && (int)$rek['kredit_id'] !== (int)$kreditId) {
                    return $this->response->setStatusCode(403)->setBody('Forbidden');
                }
                $kreditId = $rek['kredit_id'];
                if (!empty($rek['file_rekening'])) {
                    $paths[] = $rek['file_rekening'];
                }
            } elseif ($file === '' && empty($kreditId)) {
                return $this->response->setStatusCode(404)->setBody('Rekening tidak ditemukan');
            }
        }
        if ($kreditId) {
            $krContext = $this->kreditModel->find((int)$kreditId);
            if (!$krContext) {
                return $this->response->setStatusCode(404)->setBody('Data pengajuan tidak ditemukan');
            }
            if (!$this->canAccessKredit($krContext, true)) {
                return $this->response->setStatusCode(403)->setBody('Forbidden');
            }
        }

        if ($file !== '') {
            array_unshift($paths, $file);
        }
        if ($krContext !== null) {
            if (!empty($krContext['berkas_rekening_koran'])) {
                $paths[] = $krContext['berkas_rekening_koran'];
            }
            foreach ($this->rekeningModel->where('kredit_id', $krContext['kredit_id'])->findAll() as $rekRow) {
                if (!empty($rekRow['file_rekening'])) {
                    $paths[] = $rekRow['file_rekening'];
                }
            }
            foreach ($this->dokumenModel->where('kredit_id', $krContext['kredit_id'])->findAll() as $doc) {
                if (!empty($doc['path_file'])) {
                    $paths[] = $doc['path_file'];
                }
            }
        }

        $denied = false;
        foreach ($paths as $p) {
            $foundPath = $this->resolveBerkasPath((string)$p);
            if ($foundPath) {
                if (!$this->canAccessFilePath($foundPath, $krContext)) {
                    $denied = true;
                    continue;
                }
                $ext = strtolower(pathinfo($foundPath, PATHINFO_EXTENSION));
                $inlineMap = [
                    'pdf'  => 'application/pdf',
                    'jpg'  => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png'  => 'image/png',
                    'webp' => 'image/webp',
                ];
                $downloadMap = [
                    'doc'  => 'application/msword',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'xls'  => 'application/vnd.ms-excel',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'csv'  => 'text/csv',
                    'txt'  => 'text/plain; charset=utf-8',
                ];
                $isInline = isset($inlineMap[$ext]);
                $mime = $inlineMap[$ext] ?? ($downloadMap[$ext] ?? 'application/octet-stream');
                $disp = $isInline ? 'inline' : 'attachment';

                while (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: ' . $mime);
                header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: ' . $disp . '; filename="' . basename($foundPath) . '"');
                header('Content-Length: ' . filesize($foundPath));
                header('Cache-Control: private, max-age=3600');
                readfile($foundPath);
                exit;
            }
        }

        if ($denied) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>body{margin:0;height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif;background:#f8fafc;color:#475569;text-align:center}h4{margin:0 0 6px;color:#0f172a;font-size:14px}p{margin:0;font-size:12px}</style></head><body><div><h4>Berkas tidak ditemukan</h4><p>Silakan unggah ulang berkas melalui formulir pengajuan.</p></div></body></html>';
        return $this->response->setStatusCode(404)->setHeader('Content-Type', 'text/html; charset=UTF-8')->setBody($html);
    }

    /**
     * Cari lokasi fisik berkas di FCPATH/uploads atau WRITEPATH/uploads secara aman (anti path traversal)
     */
    private function resolveBerkasPath(string $file): ?string
    {
        $file = trim($file);
        if ($file === '') return null;
        if (preg_match('#^https?://#i', $file)) {
            $parsedQuery = (string)(parse_url($file, PHP_URL_QUERY) ?? '');
            if ($parsedQuery !== '') {
                parse_str($parsedQuery, $qp);
                if (!empty($qp['file'])) {
                    $file = (string)$qp['file'];
                } else {
                    $file = (string)(parse_url($file, PHP_URL_PATH) ?? '');
                }
            } else {
                $file = (string)(parse_url($file, PHP_URL_PATH) ?? '');
            }
        }
        $file = str_replace('\\', '/', urldecode($file));
        $segments = array_values(array_filter(explode('/', ltrim($file, '/')), static fn($s) => $s !== '' && $s !== '.' && $s !== '..'));
        $file = implode('/', $segments);
        $file = preg_replace('#^(public/)#', '', $file);
        $writableRel = preg_replace('#^writable/#', '', $file);
        $base = basename($file);

        $allowedRoots = array_filter([
            realpath(FCPATH . 'uploads'),
            realpath(WRITEPATH . 'uploads'),
        ]);
        $tmpChunkRoot = realpath(WRITEPATH . 'uploads/tmp_rek_chunks');

        $candidates = [
            FCPATH . $file,
            WRITEPATH . $writableRel,
            FCPATH . 'uploads/slik/' . $base,
            WRITEPATH . 'uploads/slik/' . $base,
            FCPATH . 'uploads/rekening_koran/' . $base,
            WRITEPATH . 'uploads/rekening_koran/' . $base,
            FCPATH . 'uploads/dokumen/' . $base,
            WRITEPATH . 'uploads/dokumen/' . $base,
            FCPATH . 'uploads/keuangan/' . $base,
            FCPATH . 'uploads/webcheck/' . $base,
        ];
        foreach ($candidates as $cand) {
            $real = realpath($cand);
            if ($real === false || !is_file($real)) {
                continue;
            }
            if ($tmpChunkRoot && str_starts_with($real, $tmpChunkRoot)) {
                continue;
            }
            foreach ($allowedRoots as $root) {
                if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    return $real;
                }
            }
        }
        return null;
    }

    /**
     * Meneruskan permohonan pengecekan SLIK debitur ke antrean kerja Petugas Verifikator SLIK OJK
     */
    public function kirimKePetugasSlik()
    {
        $kreditId = $this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, true, true, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }
        $kredit = $auth['kredit'];

        // Ambil daftar permohonan slik yang dikirim lalu gabungkan dengan DB agar hasil yang sudah terbit tidak hilang
        $dbList = [];
        if (!empty($kredit['daftar_permohonan_slik'])) {
            $decodedDb = json_decode($kredit['daftar_permohonan_slik'], true);
            if (is_array($decodedDb)) {
                $dbList = $decodedDb;
            }
        }
        $hasPostListKey = false;
        $postList = [];
        $daftarPermohonanPost = $this->request->getPost('daftar_permohonan_slik');
        if ($daftarPermohonanPost !== null && $daftarPermohonanPost !== '') {
            $decodedPost = json_decode((string)$daftarPermohonanPost, true);
            if (is_array($decodedPost)) {
                $hasPostListKey = true;
                $postList = $decodedPost;
            }
        }

        $daftarPermohonan = $hasPostListKey
            ? $this->mergeDaftarPermohonanSlik($postList, $dbList, true, true)
            : $this->normalizeDaftarPermohonanSlik($dbList);

        if (empty($daftarPermohonan)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Belum ada subjek permohonan SLIK. Silakan klik "+ Tambah SLIK" terlebih dahulu.'
            ]);
        }

        // Update status hanya untuk permohonan yang belum terbit
        if (!empty($daftarPermohonan)) {
            foreach ($daftarPermohonan as &$row) {
                $st = strtolower(trim((string)($row['status'] ?? '')));
                if ($st !== 'telah terbit' && $st !== 'terbit') {
                    $row['status'] = 'Menunggu Pengecekan';
                    $row['hasil']  = 'Menunggu';
                }
            }
            unset($row);
        }

        $agregat = $this->hitungAgregatStatusSlik($daftarPermohonan, $kredit['hasil_slik'] ?? 'Menunggu Pengecekan Petugas SLIK');
        $statusSlikBaru = !empty($daftarPermohonan) ? $agregat['status_slik'] : 'Menunggu Pengecekan';

        $updateData = [
            'status_slik' => $statusSlikBaru,
            'updated_at'  => date('Y-m-d H:i:s')
        ];
        if (!empty($daftarPermohonan)) {
            $updateData['daftar_permohonan_slik'] = json_encode(array_values($daftarPermohonan));
        }

        $this->kreditModel->update($kreditId, $updateData);

        // Catat Audit Trail
        LogAktivitasModel::catat(
            'Mengirimkan permohonan verifikasi SLIK debitur (' . ($kredit['nama_debitur'] ?? '-') . ') ke Petugas Verifikator SLIK',
            'SLIK',
            'SUCCESS',
            [
                'kredit_id'       => $kreditId,
                'nomor_aplikasi'  => $kredit['nomor_aplikasi'] ?? '',
                'nama_debitur'    => $kredit['nama_debitur'] ?? '',
                'pengusul'        => session()->get('nama_lengkap')
            ]
        );

        return $this->response->setJSON([
            'status'                 => true,
            'status_slik'            => $statusSlikBaru,
            'daftar_permohonan_slik' => $updateData['daftar_permohonan_slik'] ?? null,
            'message'                => 'Permohonan SLIK berhasil dikirimkan ke Petugas Verifikator SLIK OJK!'
        ]);
    }

    public function ambilRingkasanSlik()
    {
        $kreditId = $this->request->getPost('kredit_id');
        $auth = $this->authorizeKreditRequest($kreditId, false, true, false);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $this->ensureSlikSchema($this->db);

        $activeIdx    = $this->request->getPost('active_index');
        $pdfPathReq   = trim((string)($this->request->getPost('pdf_path') ?? ''));
        $txtPathReq   = trim((string)($this->request->getPost('txt_path') ?? ''));
        $forceReparse = (bool)$this->request->getPost('force_reparse');

        $kredit = $auth['kredit'];
        $namaDebitur = $kredit['nama_debitur'] ?? '';

        if ($pdfPathReq !== '') {
            $candPdf = $this->resolveBerkasPath($pdfPathReq);
            if ($candPdf && !$this->canAccessFilePath($candPdf, $kredit)) {
                return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak terhadap berkas PDF SLIK tersebut.']);
            }
        }
        if ($txtPathReq !== '') {
            $candTxt = $this->resolveBerkasPath($txtPathReq);
            if ($candTxt && !$this->canAccessFilePath($candTxt, $kredit)) {
                return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak terhadap berkas TXT SLIK tersebut.']);
            }
        }

        // Cari berkas PDF & TXT dari parameter, daftar permohonan JSON, atau kolom kredit
        $pdfPath = $pdfPathReq;
        $txtPath = $txtPathReq;
        $daftarSlik = [];
        $matchedRow = null;
        if (!empty($kredit['daftar_permohonan_slik'])) {
            $decodedDaftar = json_decode($kredit['daftar_permohonan_slik'], true);
            if (is_array($decodedDaftar)) {
                $daftarSlik = $this->normalizeDaftarPermohonanSlik($decodedDaftar);
                if ($activeIdx !== null && $activeIdx !== '') {
                    foreach ($daftarSlik as $row) {
                        if (isset($row['index']) && (int)$row['index'] === (int)$activeIdx) {
                            $matchedRow = $row;
                            break;
                        }
                    }
                }
                if ($matchedRow !== null) {
                    if ($pdfPath === '' && !empty($matchedRow['berkas_pdf'])) $pdfPath = $matchedRow['berkas_pdf'];
                    if ($txtPath === '' && !empty($matchedRow['berkas_txt'])) $txtPath = $matchedRow['berkas_txt'];
                    if (!empty($matchedRow['nama'])) $namaDebitur = $matchedRow['nama'];
                } else {
                    foreach ($daftarSlik as $row) {
                        if ($pdfPath === '' && !empty($row['berkas_pdf'])) {
                            $pdfPath = $row['berkas_pdf'];
                            if (!empty($row['nama'])) $namaDebitur = $row['nama'];
                        }
                        if ($txtPath === '' && !empty($row['berkas_txt'])) {
                            $txtPath = $row['berkas_txt'];
                        }
                        if ($pdfPath !== '' && $txtPath !== '') break;
                    }
                }
            }
        }
        $isMultiSubjek = count($daftarSlik) > 1;
        $activeIdxInt  = ($activeIdx !== null && $activeIdx !== '' && is_numeric($activeIdx)) ? (int)$activeIdx : null;
        $multiSubjectUnuploaded = ($matchedRow !== null && $isMultiSubjek && $pdfPath === '' && $txtPath === '');
        if (!$multiSubjectUnuploaded) {
            if ($pdfPath === '' && !empty($kredit['berkas_slik_pdf'])) {
                $pdfPath = $kredit['berkas_slik_pdf'];
            }
            if ($txtPath === '' && !empty($kredit['berkas_slik_txt'])) {
                $txtPath = $kredit['berkas_slik_txt'];
            }
        }

        $resolvedTxt = ($txtPath !== '') ? $this->resolveBerkasPath($txtPath) : null;
        $resolvedPdf = ($pdfPath !== '') ? $this->resolveBerkasPath($pdfPath) : null;
        if ($resolvedTxt && !$this->canAccessFilePath($resolvedTxt, $kredit)) {
            $resolvedTxt = null;
        }
        if ($resolvedPdf && !$this->canAccessFilePath($resolvedPdf, $kredit)) {
            $resolvedPdf = null;
        }
        $hasTxtFile  = ($resolvedTxt !== null && is_file($resolvedTxt));
        $hasPdfFile  = ($resolvedPdf !== null && is_file($resolvedPdf));
        $hasAnyFile  = ($hasTxtFile || $hasPdfFile);

        $existingAll = $kreditId ? $this->slikModel->where('kredit_id', $kreditId)->findAll() : [];

        if ($multiSubjectUnuploaded && !$hasAnyFile) {
            return $this->response->setJSON([
                'status'         => false,
                'has_file'       => false,
                'is_clean'       => false,
                'message'        => 'Berkas hasil SLIK untuk subjek ' . ($namaDebitur ?: 'ini') . ' belum diunggah.',
                'facilities'     => [],
                'all_facilities' => $existingAll
            ]);
        }

        // Jalur cepat: jika DB sudah menyimpan rincian fasilitas lengkap untuk subjek ini & bukan force_reparse, langsung kembalikan
        $existingFallback = [];
        $allowAiOnExisting = $forceReparse;
        if (!$forceReparse && $kreditId) {
            $existing = $this->filterFasilitasSlikBySubjek($existingAll, $activeIdxInt, $namaDebitur, $isMultiSubjek);
            if (!empty($existing)) {
                $needsReparseSchema = false;
                $allDetailsDash = false;
                if ($hasAnyFile) {
                    foreach ($existing as $exCheck) {
                        $sb = $exCheck['suku_bunga'] ?? null;
                        $ta = $exCheck['tgl_akad'] ?? null;
                        $jt = $exCheck['jatuh_tempo'] ?? null;
                        $jw = $exCheck['jangka_waktu'] ?? null;
                        if ($sb === null || trim((string)$sb) === ''
                            || $ta === null || trim((string)$ta) === ''
                            || $jt === null || trim((string)$jt) === ''
                            || $jw === null || trim((string)$jw) === '') {
                            $needsReparseSchema = true;
                            break;
                        }
                        if (trim((string)$sb) === '-' && trim((string)$ta) === '-' && trim((string)$jt) === '-' && trim((string)$jw) === '-') {
                            $allDetailsDash = true;
                        }
                    }
                }

                if (!$hasAnyFile || (!$needsReparseSchema && !$allDetailsDash)) {
                    foreach ($existing as &$ex) {
                        $p = (float)($ex['plafon'] ?? 0);
                        $o = (float)($ex['outstanding'] ?? 0);
                        $pa = $p > 0 ? $p : $o;
                        $ang = (float)($ex['angsuran'] ?? 0);
                        if ($ang <= 0 && $pa > 0) {
                            $ex['angsuran'] = $this->hitungAngsuranPinjamanResmi($pa, $ex['suku_bunga'] ?? '10%', $ex['jangka_waktu'] ?? '12 bln');
                        }
                    }
                    unset($ex);
                    return $this->response->setJSON([
                        'status'         => true,
                        'has_file'       => $hasAnyFile,
                        'is_clean'       => false,
                        'message'        => 'Data ringkasan SLIK berhasil dimuat.',
                        'facilities'     => $existing,
                        'all_facilities' => $existingAll,
                        'pdf_path'       => $pdfPath,
                        'txt_path'       => $txtPath
                    ]);
                }

                // Data lama ada namun kolom detail belum terisi; simpan fallback & izinkan ekstraksi ulang
                $existingFallback = $existing;
                $allowAiOnExisting = $needsReparseSchema;
            }
        }

        $facilities    = [];
        $verifiedClean = false;
        $parseErrorMsg = '';

        // 1. Coba parse file TXT JSON resmi OJK
        if ($hasTxtFile) {
            $facilities = $this->parseSlikFacilitiesFromTxt($resolvedTxt, $namaDebitur);
            if (empty($facilities)) {
                $rawTxtCheck = preg_replace('/^\xEF\xBB\xBF/', '', (string)@file_get_contents($resolvedTxt));
                $decTxtCheck = json_decode($rawTxtCheck, true);
                if (is_array($decTxtCheck) && (isset($decTxtCheck['individual']) || isset($decTxtCheck['perusahaan']) || isset($decTxtCheck['fasilitas']))) {
                    $verifiedClean = true;
                }
            }
        }

        // 2. Fallback parser regex PDF lama
        if (empty($facilities) && $hasPdfFile) {
            $facilities = $this->parseSlikFacilitiesFromPdf($resolvedPdf, $namaDebitur);
        }

        // 3. Fallback AI membaca langsung PDF iDeb SLIK OJK
        if (empty($facilities) && !$verifiedClean && $hasPdfFile && ($allowAiOnExisting || empty($existingFallback))) {
            $aiRes = (new \App\Services\GeminiAiService())->ekstrakSlikPdf($resolvedPdf, $namaDebitur);
            if (!empty($aiRes['status'])) {
                if (!empty($aiRes['facilities'])) {
                    $facilities = $aiRes['facilities'];
                } elseif (!empty($aiRes['is_clean'])) {
                    $verifiedClean = true;
                }
            } else {
                $parseErrorMsg = (string)($aiRes['message'] ?? 'PDF SLIK tidak dapat diekstrak secara otomatis.');
            }
        }

        if (!empty($facilities) && $kreditId) {
            $this->simpanFasilitasSlikTerEkstrak($kreditId, $facilities, $activeIdxInt, $namaDebitur);
            $existingAll = $this->slikModel->where('kredit_id', $kreditId)->findAll();
        }

        if (empty($facilities) && !empty($existingFallback)) {
            foreach ($existingFallback as &$exFb) {
                $p = (float)($exFb['plafon'] ?? 0);
                $o = (float)($exFb['outstanding'] ?? 0);
                $pa = $p > 0 ? $p : $o;
                $ang = (float)($exFb['angsuran'] ?? 0);
                if ($ang <= 0 && $pa > 0) {
                    $exFb['angsuran'] = $this->hitungAngsuranPinjamanResmi($pa, $exFb['suku_bunga'] ?? '10%', $exFb['jangka_waktu'] ?? '12 bln');
                }
            }
            unset($exFb);
            $facilities = $existingFallback;
        }

        if (empty($facilities)) {
            if ($hasAnyFile && $verifiedClean) {
                if ($forceReparse && $kreditId) {
                    $this->hapusFasilitasSlikSubjek((int)$kreditId, $activeIdxInt, $namaDebitur);
                    $existingAll = $this->slikModel->where('kredit_id', $kreditId)->findAll();
                }
                return $this->response->setJSON([
                    'status'         => true,
                    'has_file'       => true,
                    'is_clean'       => true,
                    'message'        => 'Berkas hasil SLIK telah terunggah. Tidak ditemukan fasilitas kredit aktif (SLIK Bersih / Nihil Kewajiban).',
                    'facilities'     => [],
                    'all_facilities' => $existingAll,
                    'pdf_path'       => $pdfPath,
                    'txt_path'       => $txtPath,
                ]);
            }
            if ($hasAnyFile) {
                return $this->response->setJSON([
                    'status'         => false,
                    'has_file'       => true,
                    'is_clean'       => false,
                    'parse_failed'   => true,
                    'pdf_path'       => $pdfPath,
                    'txt_path'       => $txtPath,
                    'message'        => 'Berkas PDF SLIK ditemukan, namun rincian fasilitas gagal dibaca otomatis' . ($parseErrorMsg !== '' ? ' (' . $parseErrorMsg . ')' : '') . '. Klik Ekstrak Ulang (AI) atau periksa langsung melalui Lihat PDF SLIK.',
                    'facilities'     => [],
                    'all_facilities' => $existingAll
                ]);
            }
            return $this->response->setJSON([
                'status'         => false,
                'has_file'       => false,
                'is_clean'       => false,
                'message'        => 'Berkas hasil SLIK belum diunggah. Silakan unggah berkas PDF/TXT hasil SLIK terlebih dahulu.',
                'facilities'     => [],
                'all_facilities' => $existingAll
            ]);
        }

        return $this->response->setJSON([
            'status'         => true,
            'has_file'       => $hasAnyFile,
            'is_clean'       => false,
            'message'        => 'Data ringkasan SLIK berhasil dimuat dari berkas hasil SLIK.',
            'facilities'     => $facilities,
            'all_facilities' => $existingAll,
            'pdf_path'       => $pdfPath,
            'txt_path'       => $txtPath
        ]);
    }

    /**
     * Endpoint polling ringan (tanpa refresh) untuk sinkronisasi dua arah antara Pengusul dan Petugas SLIK.
     */
    public function slikLiveStatus($kreditId = null)
    {
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $this->response->setHeader('Pragma', 'no-cache');

        $kid = (int)$kreditId;
        if ($kid <= 0) {
            $kid = (int)($this->request->getGet('kredit_id') ?? $this->request->getPost('kredit_id') ?? 0);
        }
        $auth = $this->authorizeKreditRequest($kid, true, true, false);
        if (!$auth['ok']) {
            return $auth['response'];
        }

        $kredit = $auth['kredit'];
        $payload = $this->buildSlikLivePayload($kredit);
        $knownHash = trim((string)($this->request->getGet('v') ?? $this->request->getPost('v') ?? $this->request->getGet('known_hash') ?? $this->request->getPost('known_hash') ?? ''));

        if ($knownHash !== '' && hash_equals($payload['version_hash'], $knownHash)) {
            return $this->response->setJSON([
                'status'       => true,
                'changed'      => false,
                'version_hash' => $payload['version_hash'],
            ]);
        }

        return $this->response->setJSON([
            'status'       => true,
            'changed'      => true,
            'version_hash' => $payload['version_hash'],
            'data'         => $payload['data'],
        ]);
    }

    /**
     * Bangun snapshot terstruktur SLIK + hash versi untuk sinkronisasi real-time Pengusul <-> Petugas SLIK.
     */
    private function buildSlikLivePayload(array $kredit): array
    {
        $kid = (int)($kredit['kredit_id'] ?? 0);
        $pengaturan = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        $petugasSlikAktif = (int)($pengaturan['petugas_slik_aktif'] ?? (($pengaturan['ijin_pengusul_isi_slik'] ?? 1) == 0 ? 1 : 0));

        $rawDaftar = $kredit['daftar_permohonan_slik'] ?? null;
        $daftarSlik = [];
        if ($rawDaftar !== null && $rawDaftar !== '') {
            $dec = json_decode((string)$rawDaftar, true);
            if (is_array($dec)) {
                $daftarSlik = $dec;
            }
        }

        $tglTs = !empty($kredit['created_at']) ? strtotime($kredit['created_at']) : time();
        $isBu = (isset($kredit['jenis_debitur']) && (
            stripos($kredit['jenis_debitur'], 'badan') !== false
            || stripos($kredit['jenis_debitur'], 'usaha') !== false
            || stripos($kredit['jenis_debitur'], 'pt') !== false
            || stripos($kredit['jenis_debitur'], 'cv') !== false
        ));

        if ($isBu) {
            $noIdVal = !empty($kredit['slik_permohonan_nik'])
                ? $kredit['slik_permohonan_nik']
                : (!empty($kredit['npwp_usaha']) ? $kredit['npwp_usaha'] : (!empty($kredit['nomor_induk_berusaha_nib']) ? $kredit['nomor_induk_berusaha_nib'] : ''));
        } else {
            $noIdVal = !empty($kredit['slik_permohonan_nik'])
                ? $kredit['slik_permohonan_nik']
                : (!empty($kredit['npwp_pribadi']) ? $kredit['npwp_pribadi'] : (!empty($kredit['nik']) ? $kredit['nik'] : ''));
        }

        $namaDebiturVal = !empty($kredit['nama_debitur'])
            ? strtoupper((string)$kredit['nama_debitur'])
            : (!empty($kredit['nama_usaha']) ? strtoupper((string)$kredit['nama_usaha']) : 'DEBITUR');

        $statusSlikVal = !empty($kredit['status_slik']) ? (string)$kredit['status_slik'] : 'Belum Terbit';
        $hasilSlikVal  = !empty($kredit['hasil_slik']) ? (string)$kredit['hasil_slik'] : 'Menunggu';

        // Jangan auto-generate subjek fallback; subjek SLIK hanya berasal dari entri "+ Tambah SLIK"
        $daftarSlik = $this->normalizeDaftarPermohonanSlik($daftarSlik);

        $buildStreamUrl = static function (string $relOrUrl) use ($kid): string {
            $val = trim($relOrUrl);
            if ($val === '' || preg_match('#^(https?://|blob:)#i', $val)) {
                return $val;
            }
            $qs = http_build_query([
                'file'      => ltrim($val, '/'),
                'kredit_id' => $kid,
            ]);
            return base_url('pengajuan/stream-berkas?' . $qs);
        };

        // Cek KTP dokumen fallback untuk subjek indeks 0 jika belum memiliki identitas
        $ktpDok = null;
        foreach ($this->dokumenModel->where('kredit_id', $kid)->findAll() as $doc) {
            $kat = strtolower((string)($doc['kategori_dokumen'] ?? ''));
            $nm  = strtolower((string)($doc['nama_dokumen'] ?? ''));
            if (str_contains($kat, 'ktp') || str_contains($nm, 'ktp')) {
                $ktpDok = $doc;
                break;
            }
        }

        $docsMap = [];
        foreach ($daftarSlik as $pos => &$row) {
            $rIdx = (int)$row['index'];
            foreach (['file_identitas', 'file_permohonan'] as $fk) {
                if (!empty($row[$fk])) {
                    if (is_array($row[$fk])) {
                        $p = (string)($row[$fk]['path'] ?? '');
                        if ($p !== '') {
                            $row[$fk]['url'] = $buildStreamUrl($p);
                        }
                    } elseif (is_string($row[$fk])) {
                        $p = $row[$fk];
                        $row[$fk] = [
                            'name' => basename($p),
                            'path' => $p,
                            'url'  => $buildStreamUrl($p),
                            'size' => '',
                        ];
                    }
                }
            }
            if ((int)$pos === 0 && empty($row['file_identitas'])) {
                if (!empty($kredit['slik_ktp_file'])) {
                    $row['file_identitas'] = [
                        'name' => basename((string)$kredit['slik_ktp_file']),
                        'path' => (string)$kredit['slik_ktp_file'],
                        'url'  => $buildStreamUrl((string)$kredit['slik_ktp_file']),
                        'size' => '',
                    ];
                } elseif (!empty($ktpDok['path_file']) || !empty($ktpDok['file_path'])) {
                    $ktpRelPath = (string)(!empty($ktpDok['path_file']) ? $ktpDok['path_file'] : $ktpDok['file_path']);
                    $row['file_identitas'] = [
                        'name' => (string)($ktpDok['nama_file_asli'] ?? ($ktpDok['nama_dokumen'] ?? 'Berkas KTP')),
                        'path' => $ktpRelPath,
                        'url'  => $buildStreamUrl($ktpRelPath),
                        'size' => '',
                    ];
                }
            }
            if ((int)$pos === 0 && empty($row['file_permohonan']) && !empty($kredit['slik_surat_kuasa_file'])) {
                $row['file_permohonan'] = [
                    'name' => basename((string)$kredit['slik_surat_kuasa_file']),
                    'path' => (string)$kredit['slik_surat_kuasa_file'],
                    'url'  => $buildStreamUrl((string)$kredit['slik_surat_kuasa_file']),
                    'size' => '',
                ];
            }
            if (!empty($row['berkas_pdf'])) {
                $row['berkas_pdf_url'] = $buildStreamUrl((string)$row['berkas_pdf']);
            }
            $docsMap[(string)$rIdx] = [
                'nama'       => (string)($row['nama'] ?? ''),
                'identitas'  => $row['file_identitas'] ?? null,
                'permohonan' => $row['file_permohonan'] ?? null,
            ];
        }
        unset($row);

        $facilities = $this->slikModel->where('kredit_id', $kid)->findAll();
        foreach ($facilities as &$fac) {
            $p = (float)($fac['plafon'] ?? 0);
            $o = (float)($fac['outstanding'] ?? 0);
            $pa = $p > 0 ? $p : $o;
            $ang = (float)($fac['angsuran'] ?? 0);
            if ($ang <= 0 && $pa > 0) {
                $fac['angsuran'] = $this->hitungAngsuranPinjamanResmi($pa, $fac['suku_bunga'] ?? '10%', $fac['jangka_waktu'] ?? '12 bln');
            }
        }
        unset($fac);

        $namaUsahaStr = trim((string)($kredit['nama_usaha'] ?? ''));
        $bidangUsahaStr = trim((string)($kredit['bidang_usaha'] ?? ''));
        if ($namaUsahaStr !== '' && strcasecmp($namaUsahaStr, $namaDebiturVal) === 0 && $bidangUsahaStr !== '') {
            $usahaDisplay = $bidangUsahaStr;
        } elseif ($namaUsahaStr !== '' && $bidangUsahaStr !== '') {
            $usahaDisplay = $namaUsahaStr . ' (' . $bidangUsahaStr . ')';
        } else {
            $usahaDisplay = $namaUsahaStr !== '' ? $namaUsahaStr : ($bidangUsahaStr !== '' ? $bidangUsahaStr : '-');
        }

        $data = [
            'kredit_id'              => $kid,
            'status_slik'            => $statusSlikVal,
            'hasil_slik'             => $hasilSlikVal,
            'slik_verified_at'       => (string)($kredit['slik_verified_at'] ?? ''),
            'slik_verified_by'       => (string)($kredit['slik_verified_by'] ?? ''),
            'ringkasan_slik'         => (string)($kredit['ringkasan_slik'] ?? ''),
            'berkas_slik_pdf'        => (string)($kredit['berkas_slik_pdf'] ?? ''),
            'berkas_slik_pdf_url'    => !empty($kredit['berkas_slik_pdf']) ? $buildStreamUrl((string)$kredit['berkas_slik_pdf']) : '',
            'berkas_slik_txt'        => (string)($kredit['berkas_slik_txt'] ?? ''),
            'petugas_slik_aktif'     => $petugasSlikAktif,
            'nama_debitur'           => (string)($kredit['nama_debitur'] ?: 'Debitur'),
            'usaha_display'          => $usahaDisplay,
            'plafon_pengajuan'       => (float)($kredit['plafon_pengajuan'] ?? 0),
            'daftar_permohonan_slik' => $daftarSlik,
            'dokumen_map'            => !empty($docsMap) ? (object)$docsMap : new \stdClass(),
            'facilities'             => $facilities,
        ];

        $versionHash = md5(json_encode($data));
        return [
            'version_hash' => $versionHash,
            'data'         => $data,
        ];
    }

    /**
     * Hapus baris SLIK milik subjek tertentu (atau seluruh kredit_id bila mode single/tanpa subjek_index)
     */
    private function hapusFasilitasSlikSubjek(int $kreditId, ?int $subjekIdx = null, string $subjectName = ''): void
    {
        if ($kreditId <= 0) {
            return;
        }
        $db = \Config\Database::connect();
        $this->ensureSlikSchema($db);
        if ($subjekIdx === null || !$db->fieldExists('subjek_index', 'slik')) {
            $this->slikModel->where('kredit_id', $kreditId)->delete();
            return;
        }

        $kreditRow = $this->kreditModel->find($kreditId) ?? [];
        $daftarRaw = !empty($kreditRow['daftar_permohonan_slik']) ? json_decode((string)$kreditRow['daftar_permohonan_slik'], true) : [];
        $isSingleSubject = (!is_array($daftarRaw) || count($daftarRaw) <= 1);
        $normTargetName = mb_strtolower(trim($subjectName));

        $rows = $this->slikModel->where('kredit_id', $kreditId)->findAll();
        $idsToDelete = [];
        foreach ($rows as $row) {
            $rowSubjek = $row['subjek_index'] ?? null;
            if ($rowSubjek !== null && $rowSubjek !== '') {
                if ((int)$rowSubjek === $subjekIdx) {
                    $idsToDelete[] = (int)$row['slik_id'];
                }
            } else {
                $rowName = mb_strtolower(trim((string)($row['nama_debitur'] ?? '')));
                if ($isSingleSubject || ($normTargetName !== '' && $rowName === $normTargetName)) {
                    $idsToDelete[] = (int)$row['slik_id'];
                }
            }
        }
        if (!empty($idsToDelete)) {
            $this->slikModel->whereIn('slik_id', $idsToDelete)->delete();
        }
    }

    /**
     * Saring baris fasilitas SLIK agar modal ringkasan hanya menampilkan data subjek yang dipilih
     */
    private function filterFasilitasSlikBySubjek(array $rows, ?int $subjekIdx, string $subjectName, bool $isMultiSubjek): array
    {
        if ($subjekIdx === null || !$isMultiSubjek) {
            return array_values($rows);
        }

        $normTargetName = mb_strtolower(trim($subjectName));
        $filtered = [];
        foreach ($rows as $row) {
            $rowSubjek = $row['subjek_index'] ?? null;
            if ($rowSubjek !== null && $rowSubjek !== '') {
                if ((int)$rowSubjek === $subjekIdx) {
                    $filtered[] = $row;
                }
            } elseif ($normTargetName !== '') {
                $rowName = mb_strtolower(trim((string)($row['nama_debitur'] ?? '')));
                if ($rowName === $normTargetName) {
                    $filtered[] = $row;
                }
            }
        }
        return array_values($filtered);
    }

    /**
     * Simpan fasilitas SLIK hasil ekstraksi TXT/PDF ke tabel slik dengan kolom lengkap per subjek
     */
    private function simpanFasilitasSlikTerEkstrak($kreditId, array &$facilities, ?int $subjekIdx = null, string $subjectName = ''): void
    {
        if (!$kreditId || empty($facilities)) return;
        $db = \Config\Database::connect();
        $this->ensureSlikSchema($db);
        $hasSubjekCol = $db->fieldExists('subjek_index', 'slik');
        $this->hapusFasilitasSlikSubjek((int)$kreditId, $subjekIdx, $subjectName);
        foreach ($facilities as &$fac) {
            $plafon     = (float)($fac['plafon'] ?? 0);
            $out        = (float)($fac['outstanding'] ?? ($fac['baki_debet'] ?? 0));
            $pAcuan     = $plafon > 0 ? $plafon : $out;
            $bungaStr   = trim((string)($fac['suku_bunga'] ?? ($fac['bunga'] ?? '')));
            $bungaStr   = ($bungaStr !== '') ? $bungaStr : '-';
            $jwStr      = trim((string)($fac['jangka_waktu'] ?? ($fac['tenor'] ?? '')));
            $jwStr      = ($jwStr !== '') ? $jwStr : '-';
            $tglAkad    = trim((string)($fac['tgl_akad'] ?? ''));
            $tglAkad    = ($tglAkad !== '') ? $tglAkad : '-';
            $jatuhTempo = trim((string)($fac['jatuh_tempo'] ?? ''));
            $jatuhTempo = ($jatuhTempo !== '') ? $jatuhTempo : '-';
            $tunggakan  = (isset($fac['tunggakan']) && trim((string)$fac['tunggakan']) !== '') ? trim((string)$fac['tunggakan']) : '0';

            $angs = (float)($fac['angsuran'] ?? 0);
            if ($angs <= 0 && $pAcuan > 0) {
                $angs = $this->hitungAngsuranPinjamanResmi($pAcuan, $bungaStr, $jwStr);
                $fac['angsuran'] = $angs;
            }

            if ($subjekIdx !== null) {
                $fac['subjek_index'] = $subjekIdx;
            }
            $fac['outstanding']  = $out;
            $fac['suku_bunga']   = $bungaStr;
            $fac['jangka_waktu'] = $jwStr;
            $fac['tgl_akad']     = $tglAkad;
            $fac['jatuh_tempo']  = $jatuhTempo;
            $fac['tunggakan']    = $tunggakan;

            $dataInsert = [
                'kredit_id'       => $kreditId,
                'nama_debitur'    => $fac['nama_debitur'] ?? ($subjectName ?: 'Debitur'),
                'plafon'          => $plafon,
                'outstanding'     => $out,
                'angsuran'        => $angs,
                'kelancaran'      => $fac['kelancaran'] ?? 'Lancar',
                'bank_lembaga'    => $fac['bank_lembaga'] ?? ($fac['bank'] ?? '-'),
                'jenis_fasilitas' => $fac['jenis_fasilitas'] ?? ($fac['jenis_kredit'] ?? ($fac['keterangan'] ?? 'Kredit Usaha')),
                'keterangan'      => $fac['keterangan'] ?? ($fac['jenis_penggunaan'] ?? 'Modal Kerja'),
                'is_verified'     => 1,
                'diinput_oleh'    => session()->get('nama_lengkap') ?: 'Sistem SLIK'
            ];

            if ($hasSubjekCol && $subjekIdx !== null) $dataInsert['subjek_index'] = $subjekIdx;
            if ($db->fieldExists('suku_bunga', 'slik')) $dataInsert['suku_bunga'] = $bungaStr;
            if ($db->fieldExists('jangka_waktu', 'slik')) $dataInsert['jangka_waktu'] = $jwStr;
            if ($db->fieldExists('tgl_akad', 'slik')) $dataInsert['tgl_akad'] = $tglAkad;
            if ($db->fieldExists('jatuh_tempo', 'slik')) $dataInsert['jatuh_tempo'] = $jatuhTempo;
            if ($db->fieldExists('tunggakan', 'slik')) $dataInsert['tunggakan'] = $tunggakan;

            $this->slikModel->insert($dataInsert);
        }
        unset($fac);
    }

    /**
     * Ekstrak fasilitas kredit aktif dari file TXT JSON resmi iDeb SLIK OJK
     */
    private function parseSlikFacilitiesFromTxt(string $filePath, string $defaultDebitur = ''): array
    {
        if (!is_file($filePath)) return [];
        $raw = @file_get_contents($filePath);
        if ($raw === false || trim($raw) === '') return [];

        // Buang UTF-8 BOM jika ada
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $json = json_decode($raw, true);
        if (!is_array($json)) return [];

        $namaDebitur = $defaultDebitur ?: '-';
        $rootEntity = $json['individual'] ?? ($json['perusahaan'] ?? $json);
        if (!empty($rootEntity['dataPokokDebitur'][0]['namaDebitur'])) {
            $namaDebitur = trim((string)$rootEntity['dataPokokDebitur'][0]['namaDebitur']);
        } elseif (!empty($json['header']['namaDebitur'])) {
            $namaDebitur = trim((string)$json['header']['namaDebitur']);
        }

        $fasilitasRoot = $rootEntity['fasilitas'] ?? ($json['fasilitas'] ?? []);
        $rawItems = [];
        foreach (['kreditPembiayan', 'kreditPembiayaan', 'suratBerharga', 'garansi', 'fasilitasLain'] as $key) {
            if (!empty($fasilitasRoot[$key]) && is_array($fasilitasRoot[$key])) {
                foreach ($fasilitasRoot[$key] as $it) {
                    if (is_array($it)) $rawItems[] = $it;
                }
            }
        }
        if (empty($rawItems)) return [];

        $fmtYmd = static function ($val): string {
            $s = preg_replace('/[^0-9]/', '', (string)$val);
            if (strlen($s) === 8) {
                return substr($s, 6, 2) . '-' . substr($s, 4, 2) . '-' . substr($s, 0, 4);
            }
            return trim((string)$val) !== '' ? trim((string)$val) : '-';
        };

        $normKol = static function ($val): string {
            $v = strtolower(trim((string)$val));
            if ($v === '' || strpos($v, 'lancar') !== false || $v === '1') return 'Lancar';
            if (strpos($v, 'dpk') !== false || strpos($v, 'perhatian khusus') !== false || $v === '2') return 'DPK';
            if (strpos($v, 'kurang lancar') !== false || $v === '3') return 'Kurang Lancar';
            if (strpos($v, 'diragukan') !== false || $v === '4') return 'Diragukan';
            if (strpos($v, 'macet') !== false || $v === '5') return 'Macet';
            return ucwords($v);
        };

        $facilities = [];
        foreach ($rawItems as $f) {
            $kondisiKet  = strtolower(trim((string)($f['kondisiKet'] ?? '')));
            $kondisiKode = trim((string)($f['kondisi'] ?? ''));
            $bakiDebet   = (float)($f['bakiDebet'] ?? 0);
            if ((strpos($kondisiKet, 'lunas') !== false || in_array($kondisiKode, ['02', '03'], true)) && $bakiDebet <= 0) {
                continue;
            }

            $plafon     = (float)($f['plafon'] ?? ($f['plafonAwal'] ?? ($f['nominal'] ?? 0)));
            $tglAkadRaw = (string)($f['tanggalAkadAwal'] ?? ($f['tanggalMulai'] ?? ''));
            $tglJthRaw  = (string)($f['tanggalJatuhTempo'] ?? '');

            $tenorBln = 12;
            $sAkad = preg_replace('/[^0-9]/', '', $tglAkadRaw);
            $sJth  = preg_replace('/[^0-9]/', '', $tglJthRaw);
            if (strlen($sAkad) === 8 && strlen($sJth) === 8) {
                try {
                    $d1 = new \DateTime(substr($sAkad, 0, 4) . '-' . substr($sAkad, 4, 2) . '-' . substr($sAkad, 6, 2));
                    $d2 = new \DateTime(substr($sJth, 0, 4) . '-' . substr($sJth, 4, 2) . '-' . substr($sJth, 6, 2));
                    if ($d2 > $d1) {
                        $diff = $d1->diff($d2);
                        $calcBln = ($diff->y * 12) + $diff->m + ($diff->d > 15 ? 1 : 0);
                        if ($calcBln > 0) $tenorBln = $calcBln;
                    }
                } catch (\Throwable $e) {}
            }
            $jwStr = $tenorBln . ' bln';

            $bungaRaw = $f['sukuBungaImbalan'] ?? '';
            $bungaStr = (is_numeric($bungaRaw) && (float)$bungaRaw > 0) ? ((float)$bungaRaw . '%') : (trim((string)$bungaRaw) !== '' ? trim((string)$bungaRaw) : '-');
            $pAcuan = $plafon > 0 ? $plafon : $bakiDebet;
            $angsuran = $pAcuan > 0 ? $this->hitungAngsuranPinjamanResmi($pAcuan, $bungaStr !== '-' ? $bungaStr : '10%', $jwStr) : 0;

            $jenisPenggunaan = trim((string)($f['jenisPenggunaanKet'] ?? ($f['jenisPenggunaan'] ?? 'Modal Kerja')));
            $jenisKredit     = trim((string)($f['jenisKreditPembiayaanKet'] ?? ($f['jenisKreditPembiayaan'] ?? 'Kredit Usaha')));

            $facilities[] = [
                'nama_debitur'     => $namaDebitur,
                'bank_lembaga'     => trim((string)($f['ljkKet'] ?? ($f['pelaporKet'] ?? ($f['ljk'] ?? '-')))),
                'jenis_penggunaan' => $jenisPenggunaan ?: 'Modal Kerja',
                'jenis_kredit'     => $jenisKredit ?: 'Kredit Usaha',
                'jenis_fasilitas'  => $jenisKredit ?: 'Kredit Usaha',
                'keterangan'       => $jenisPenggunaan ?: ($f['kondisiKet'] ?? 'Modal Kerja'),
                'plafon'           => $plafon,
                'outstanding'      => $bakiDebet,
                'suku_bunga'       => $bungaStr,
                'tgl_akad'         => $fmtYmd($tglAkadRaw),
                'jatuh_tempo'      => $fmtYmd($tglJthRaw),
                'jangka_waktu'     => $jwStr,
                'tunggakan'        => (string)($f['jumlahHariTunggakan'] ?? ($f['tunggakanPokok'] ?? '0')),
                'kelancaran'       => $normKol($f['kualitasKet'] ?? ($f['kualitas'] ?? 'Lancar')),
                'angsuran'         => $angsuran,
            ];
        }

        return $facilities;
    }

    private function ascii85_decode($str)
    {
        $str = preg_replace('/\s+/', '', $str);
        if (str_starts_with($str, '<~')) $str = substr($str, 2);
        if (str_ends_with($str, '~>')) $str = substr($str, 0, -2);
        
        $out = '';
        $len = strlen($str);
        $tuple = 0;
        $count = 0;
        
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($c === 'z' && $count === 0) {
                $out .= "\0\0\0\0";
                continue;
            }
            $val = ord($c) - 33;
            if ($val < 0 || $val > 84) continue;
            $tuple = $tuple * 85 + $val;
            $count++;
            if ($count === 5) {
                $out .= chr(($tuple >> 24) & 0xFF) . chr(($tuple >> 16) & 0xFF) . chr(($tuple >> 8) & 0xFF) . chr($tuple & 0xFF);
                $tuple = 0;
                $count = 0;
            }
        }
        if ($count > 0) {
            $padding = 5 - $count;
            for ($i = 0; $i < $padding; $i++) {
                $tuple = $tuple * 85 + 84;
            }
            for ($i = 0; $i < $count - 1; $i++) {
                $out .= chr(($tuple >> (24 - $i * 8)) & 0xFF);
            }
        }
        return $out;
    }

    private function extractPdfText($filePath)
    {
        if (!file_exists($filePath)) return '';
        $raw = file_get_contents($filePath);
        $text = '';
        
        $offset = 0;
        while (($sPos = strpos($raw, 'stream', $offset)) !== false) {
            $dictStart = strrpos(substr($raw, 0, $sPos), '<<');
            $dict = '';
            if ($dictStart !== false) {
                $dict = substr($raw, $dictStart, $sPos - $dictStart);
            }
            
            $nlPos = $sPos + 6;
            while ($nlPos < strlen($raw) && ($raw[$nlPos] === "\r" || $raw[$nlPos] === "\n")) {
                $nlPos++;
            }
            $ePos = strpos($raw, 'endstream', $nlPos);
            if ($ePos === false) break;
            
            $streamData = substr($raw, $nlPos, $ePos - $nlPos);
            $offset = $ePos + 9;
            
            $decoded = $streamData;
            if (stripos($dict, 'ASCII85Decode') !== false) {
                $decoded = $this->ascii85_decode($decoded);
            }
            if (stripos($dict, 'FlateDecode') !== false) {
                $uncompressed = @gzuncompress($decoded);
                if (!$uncompressed) $uncompressed = @gzinflate($decoded);
                if (!$uncompressed) $uncompressed = @zlib_decode($decoded);
                if ($uncompressed) $decoded = $uncompressed;
            }
            
            $text .= ' ' . $decoded;
        }
        return $text;
    }

    private function parseSlikFacilitiesFromPdf($filePath, $defaultDebitur = '')
    {
        $rawText = $this->extractPdfText($filePath);
        if (empty($rawText)) return [];

        preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*Tj|\[(.*?)\]\s*TJ|<([0-9a-fA-F]+)>\s*T[jJ]/s', $rawText, $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as $m) {
            if (isset($m[1]) && $m[1] !== '') {
                $tokens[] = stripcslashes($m[1]);
            } elseif (isset($m[2]) && $m[2] !== '') {
                preg_match_all('/<([0-9a-fA-F]+)>|\(((?:\\\\.|[^\\\\)])*)\)/s', $m[2], $innerMatches, PREG_SET_ORDER);
                $part = '';
                foreach ($innerMatches as $im) {
                    if (isset($im[1]) && $im[1] !== '') {
                        $bin = @hex2bin($im[1]);
                        if ($bin !== false) $part .= $bin;
                    } elseif (isset($im[2]) && $im[2] !== '') {
                        $part .= stripcslashes($im[2]);
                    }
                }
                if ($part !== '') $tokens[] = $part;
            } elseif (isset($m[3]) && $m[3] !== '') {
                $bin = @hex2bin($m[3]);
                if ($bin !== false && $bin !== '') $tokens[] = $bin;
            }
        }

        if (empty($tokens)) return [];

        $facilities = [];
        $count = count($tokens);
        $lastConsumedIdx = -1;

        for ($i = 0; $i < $count; $i++) {
            $t = trim($tokens[$i]);
            $prevT = $i > 0 ? trim($tokens[$i - 1]) : '';
            if (!preg_match('/^([1-9][0-9]?)$/', $t, $numMatch) || preg_match('/Hal\.?$/i', $prevT)) {
                continue;
            }

            $rowNum = (int)$numMatch[1];
            $rowTokens = [];
            $seenAmountOrStatus = false;

            for ($j = $i + 1; $j < $count; $j++) {
                $nextT = trim($tokens[$j]);
                if ($nextT === 'Ringkasan Analisa SLIK' || preg_match('/^Hal\.\s*\d+/i', $nextT)) {
                    break;
                }
                if ($seenAmountOrStatus && $nextT === (string)($rowNum + 1)) {
                    $peek = trim($tokens[$j + 1] ?? '');
                    if (!in_array(strtolower($peek), ['lancar', 'dpk', 'kurang lancar', 'diragukan', 'macet'], true)) {
                        break;
                    }
                }

                $rowTokens[] = $nextT;
                if (stripos($nextT, 'Rp') !== false || in_array(strtolower($nextT), ['lancar', 'dpk', 'kurang lancar', 'diragukan', 'macet'], true)) {
                    $seenAmountOrStatus = true;
                }

                // Hentikan tepat setelah kolom Kondisi ('Fasilitas Aktif' / 'Lunas') agar footer/nama debitur di luar tabel tidak ikut terbaca
                $lastPair = count($rowTokens) >= 2 ? strtolower($rowTokens[count($rowTokens) - 2] . ' ' . $nextT) : '';
                if ($seenAmountOrStatus && ($lastPair === 'fasilitas aktif' || strcasecmp($nextT, 'Fasilitas Aktif') === 0 || strcasecmp($nextT, 'Lunas') === 0)) {
                    $j++;
                    break;
                }
            }

            if (empty($rowTokens)) continue;
            $lastConsumedIdx = max($lastConsumedIdx, $j - 1);

            $fullRowStr = implode('§', $rowTokens);
            $fullRowStr = str_replace(['\(', '\)'], ['(', ')'], $fullRowStr);
            $fullRowStr = preg_replace('/Rp§\s*([0-9.,]+)/i', 'Rp $1', $fullRowStr);
            for ($pass = 0; $pass < 3; $pass++) {
                $fullRowStr = preg_replace('/(Rp\s*[0-9.,]*\.[0-9]{0,2})§([0-9.,]+)(?=§|$)/i', '$1$2', $fullRowStr);
                $fullRowStr = preg_replace('/(Rp\s*[0-9.,]+)§(\.[0-9.,]+)(?=§|$)/i', '$1$2', $fullRowStr);
            }
            // Gabungkan tanggal DD-MM-YYYY atau DD/MM/YYYY yang terpotong di titik mana pun
            $fullRowStr = preg_replace('/(\b[0-9]{1,2}[-\/])§([0-9]{1,2}[-\/][0-9]{1,4})/', '$1$2', $fullRowStr);
            $fullRowStr = preg_replace('/(\b[0-9]{1,2})§([-\/][0-9]{1,2}[-\/][0-9]{2,4})/', '$1$2', $fullRowStr);
            $fullRowStr = preg_replace('/(\b[0-9]{1,2}[-\/][0-9]{1,2})§([-\/][0-9]{2,4})/', '$1$2', $fullRowStr);
            $fullRowStr = preg_replace('/(\b[0-9]{1,2}[-\/][0-9]{1,2}[-\/][0-9]{0,3})§([0-9]{1,4}\b)/', '$1$2', $fullRowStr);
            // Gabungkan suku bunga dan jangka waktu yang terpotong (hanya jika token kiri berdiri sendiri setelah batas §)
            $fullRowStr = preg_replace('/(^|§)([0-9]{1,2}(?:[.,][0-9]*)?)§([0-9.,]*%)/', '$1$2$3', $fullRowStr);
            $fullRowStr = preg_replace('/(^|§)([0-9]+)§(bln|bulan|thn|tahun)\b/i', '$1$2 $3', $fullRowStr);
            // Gabungkan kata umum yang terpotong per suku kata atau tanda hubung
            $fullRowStr = preg_replace('/Konsum§si/i', 'Konsumsi', $fullRowStr);
            $fullRowStr = preg_replace('/Investa§si/i', 'Investasi', $fullRowStr);
            $fullRowStr = preg_replace('/([a-zA-Z])\/§([a-zA-Z])/', '$1/$2', $fullRowStr);

            $reTokens = array_values(array_filter(array_map('trim', explode('§', $fullRowStr)), static function ($v) {
                return $v !== '';
            }));

            $bank = '';
            $jenisPenggunaan = 'Modal Kerja';
            $jenisKredit = 'Kredit Usaha';
            $plafon = 0;
            $outstanding = 0;
            $sukuBunga = '-';
            $tglAkad = '-';
            $jatuhTempo = '-';
            $jangkaWaktu = '-';
            $tunggakan = '0';
            $kelancaran = 'Lancar';
            $kondisi = 'Fasilitas Aktif';

            // Cari indeks pembatas antar kolom berdasarkan urutan tabel
            $firstRpIdx = null;
            $firstUsageIdx = null;
            $lastUsageIdx = null;
            $amounts = [];
            $dates = [];
            $bungaIdx = null;
            $jwIdx = null;
            $kolIdx = null;

            foreach ($reTokens as $k => $item) {
                $isModalPair = (strcasecmp($item, 'Modal') === 0 && isset($reTokens[$k + 1]) && strcasecmp($reTokens[$k + 1], 'Kerja') === 0);
                if ($firstUsageIdx === null && ($isModalPair || preg_match('/^(Modal\s+Kerja|Konsumsi|Investasi)$/i', $item))) {
                    $firstUsageIdx = $k;
                    $lastUsageIdx = $k;
                    if ($isModalPair) {
                        $jenisPenggunaan = 'Modal Kerja';
                        $lastUsageIdx = $k + 1;
                    } elseif (stripos($item, 'Konsum') !== false) {
                        $jenisPenggunaan = 'Konsumsi';
                    } elseif (stripos($item, 'Investasi') !== false) {
                        $jenisPenggunaan = 'Investasi';
                    } elseif (stripos($item, 'Modal') !== false) {
                        $jenisPenggunaan = 'Modal Kerja';
                    }
                }
                if (preg_match('/Rp\s*([0-9.,]+)/i', $item, $amtMatch)) {
                    if ($firstRpIdx === null) $firstRpIdx = $k;
                    $amounts[] = (float)str_replace(['.', ','], '', $amtMatch[1]);
                }
                if (preg_match('/[0-9]{2}[-\/][0-9]{2}[-\/][0-9]{4}/', $item, $dMatch)) {
                    $dates[] = $dMatch[0];
                }
                if ($bungaIdx === null && preg_match('/([0-9]+(?:[.,][0-9]+)?\s*%)/', $item, $bMatch)) {
                    $sukuBunga = preg_replace('/\s+/', '', $bMatch[1]);
                    $bungaIdx = $k;
                }
                if ($jwIdx === null && preg_match('/([0-9]+\s*(?:bln|bulan|thn|tahun))/i', $item, $jwMatch)) {
                    $jangkaWaktu = preg_replace('/\s+/', ' ', trim($jwMatch[1]));
                    $jwIdx = $k;
                }
                if ($kolIdx === null && in_array(strtolower($item), ['lancar', 'dpk', 'dalam perhatian khusus', 'kurang lancar', 'diragukan', 'macet'], true)) {
                    $kelancaran = (strtolower($item) === 'dpk') ? 'DPK' : ucwords(strtolower($item));
                    $kolIdx = $k;
                }
                if (strcasecmp($item, 'Lunas') === 0) {
                    $kondisi = 'Lunas';
                } elseif (strcasecmp($item, 'Aktif') === 0 || strcasecmp($item, 'Fasilitas Aktif') === 0) {
                    $kondisi = 'Fasilitas Aktif';
                }
            }

            if (!$seenAmountOrStatus && empty($amounts) && empty($dates) && $sukuBunga === '-' && $jwIdx === null) {
                continue;
            }

            if (isset($amounts[0])) $plafon = $amounts[0];
            if (isset($amounts[1])) $outstanding = $amounts[1];
            if (isset($dates[0])) $tglAkad = $dates[0];
            if (isset($dates[1])) $jatuhTempo = $dates[1];

            // Nama Bank berada sebelum Jenis Penggunaan (atau sebelum nominal Rp pertama)
            $bankStopIdx = $firstUsageIdx ?? $firstRpIdx ?? count($reTokens);
            $bankParts = [];
            for ($k = 0; $k < $bankStopIdx; $k++) {
                $bankParts[] = $reTokens[$k];
            }
            if (!empty($bankParts)) {
                $bank = trim(implode(' ', $bankParts));
            }

            // Jenis Kredit berada di antara Jenis Penggunaan dan nominal Rp pertama
            if ($lastUsageIdx !== null && $firstRpIdx !== null && $firstRpIdx > $lastUsageIdx + 1) {
                $kreditParts = array_slice($reTokens, $lastUsageIdx + 1, $firstRpIdx - ($lastUsageIdx + 1));
                if (!empty($kreditParts)) {
                    $jenisKredit = trim(preg_replace('/\s*\/\s*/', '/', implode(' ', $kreditParts)));
                }
            } elseif ($jenisPenggunaan === 'Modal Kerja') {
                $jenisKredit = 'Modal Kerja Lainnya (Dengan Perjanjian)';
            }

            // Tunggakan berada di antara Jangka Waktu dan Kolektibilitas
            if ($kolIdx !== null) {
                $tungStart = ($jwIdx !== null) ? ($jwIdx + 1) : 0;
                if ($tungStart < $kolIdx) {
                    $tungParts = array_slice($reTokens, $tungStart, $kolIdx - $tungStart);
                    $tungStr = trim(implode(' ', $tungParts));
                    if ($tungStr !== '') {
                        $tunggakan = $tungStr;
                    }
                }
            }

            $pAcuan = $plafon > 0 ? $plafon : $outstanding;
            $angsuran = $this->hitungAngsuranPinjamanResmi($pAcuan, $sukuBunga, $jangkaWaktu);

            $facilities[] = [
                'nama_debitur'     => $defaultDebitur ?: 'Debitur',
                'bank_lembaga'     => $bank ?: 'Bank Mitra',
                'jenis_penggunaan' => $jenisPenggunaan,
                'jenis_kredit'     => $jenisKredit,
                'keterangan'       => $jenisPenggunaan,
                'jenis_fasilitas'  => $jenisKredit,
                'plafon'           => $plafon,
                'outstanding'      => $outstanding,
                'angsuran'         => $angsuran,
                'suku_bunga'       => $sukuBunga,
                'tgl_akad'         => $tglAkad,
                'jatuh_tempo'      => $jatuhTempo,
                'jangka_waktu'     => $jangkaWaktu,
                'tunggakan'        => $tunggakan,
                'kelancaran'       => $kelancaran,
                'kondisi'          => $kondisi
            ];

            $i = $j - 1;
        }

        // Jika defaultDebitur kosong atau generik, deteksi nama debitur dari PDF (teks di luar baris tabel atau metadata)
        $detectedDebitur = '';
        if (!empty($facilities) && $lastConsumedIdx >= 0 && $lastConsumedIdx + 1 < $count) {
            $trailingParts = [];
            for ($k = $lastConsumedIdx + 1; $k < $count; $k++) {
                $cand = trim($tokens[$k]);
                if ($cand === '' || preg_match('/^(Contoh dokumen|Hal\.|Ringkasan|Dicetak|\W+)$/i', $cand)) {
                    continue;
                }
                if (preg_match('/[A-Za-z]{2,}/', $cand)) {
                    $trailingParts[] = $cand;
                }
            }
            if (!empty($trailingParts)) {
                $detectedDebitur = trim(implode(' ', $trailingParts));
                // Jika nama debitur tertulis berulang per baris (mis. "UD SUMBER REJEKI UD SUMBER REJEKI"), ambil 1x saja
                $detectedDebitur = trim(preg_replace('/^(.+?)(?:\s+\1)+$/i', '$1', $detectedDebitur));
            }
        }
        if ($detectedDebitur !== '') {
            $usePdfName = ($defaultDebitur === '' || stripos($detectedDebitur, $defaultDebitur) !== false);
            if ($usePdfName) {
                foreach ($facilities as &$facRow) {
                    $facRow['nama_debitur'] = $detectedDebitur;
                }
                unset($facRow);
            }
        }

        return $facilities;
    }

    private function cleanNumber($val)
    {
        if ($val === null || $val === '') return 0.0;
        if (is_int($val) || is_float($val)) return (float)$val;

        $s = trim((string)$val);
        if ($s === '' || $s === '-') return 0.0;

        $isNeg = strpos($s, '-') === 0;
        $s = preg_replace('/[^0-9.,-]/', '', $s);

        // 1. Format Rupiah dengan koma sen desimal di akhir: misal "500.000,00" atau "250.000,50" -> buang koma & sen
        if (preg_match('/,\d{1,2}$/', $s)) {
            $parts = explode(',', $s);
            $s = $parts[0];
        }

        // 2. Format float MySQL database murni: misal "250000000.00" atau "125000.5" atau "0.00"
        // HANYA jika ada tepat 1 titik DAN setelah titik HANYA 1 atau 2 digit desimal (misal .00, .5, .50)
        // PENTING: Jika setelah titik ada 3 digit (cth "500.000", "250.000", "1.000"), itu adalah format RIBUAN Indonesia, BUKAN desimal!
        if (preg_match('/^-?\d+\.\d{1,2}$/', $s)) {
            return (float)$s;
        }

        // 3. Format Rupiah Indonesia (titik sebagai pemisah ribuan): "500.000", "250.000", "400.000.000"
        $clean = preg_replace('/[^0-9]/', '', $s);
        $num = $clean !== '' ? (float)$clean : 0.0;
        return $isNeg ? -$num : $num;
    }

    /**
     * Ambil suku bunga tahunan (%) dari string/angka pinjaman dengan fallback aman.
     */
    private function extractLoanRatePct($rawRate, float $defaultRate = 11.0): float
    {
        if (is_int($rawRate) || is_float($rawRate)) {
            return (float)$rawRate > 0 ? (float)$rawRate : $defaultRate;
        }
        $str = trim((string)$rawRate);
        if ($str === '' || $str === '-') {
            return $defaultRate;
        }
        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/', $str, $m)) {
            $val = (float)str_replace(',', '.', $m[1]);
            return $val > 0 ? $val : $defaultRate;
        }
        return $defaultRate;
    }

    /**
     * Sinkronisasi fasilitas SLIK DB dengan daftar utang pada form Tab 9 (detail_utang_json)
     * agar PDF/Laporan SLIK tidak pernah menulis "tidak ada fasilitas aktif" bila form memiliki pinjaman aktif (misal Bank Mitra).
     */
    private function mergeSlikWithDetailUtang(array $dataSlik, array $dataKeuangan, array $kredit = []): array
    {
        $rows = [];
        $seenKeys = [];
        $normBankKey = static function ($name, $baki): string {
            $cleanName = strtolower(trim((string)preg_replace('/\([^)]*\)/', '', (string)$name)));
            $cleanName = preg_replace('/\s+/', ' ', $cleanName);
            return $cleanName . '|' . (int)round((float)$baki);
        };

        foreach ($dataSlik as $sl) {
            $rows[] = $sl;
            $seenKeys[$normBankKey($sl['bank_lembaga'] ?? ($sl['nama_debitur'] ?? ''), $sl['outstanding'] ?? ($sl['baki_debet'] ?? 0))] = true;
        }

        if (!empty($dataKeuangan['detail_utang_json'])) {
            $dec = is_array($dataKeuangan['detail_utang_json'])
                ? $dataKeuangan['detail_utang_json']
                : json_decode((string)$dataKeuangan['detail_utang_json'], true);
            if (is_array($dec)) {
                foreach ($dec as $u) {
                    $baki = $this->cleanNumber($u['baki_debet'] ?? ($u['outstanding'] ?? ($u['plafon'] ?? 0)));
                    $plaf = $this->cleanNumber($u['plafon'] ?? $baki);
                    $angs = $this->cleanNumber($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
                    if ($baki <= 0 && $plaf <= 0 && $angs <= 0) {
                        continue;
                    }
                    $nama = trim((string)($u['nama'] ?? ($u['bank_lembaga'] ?? 'Pinjaman Bank')));
                    $key = $normBankKey($nama, $baki);
                    if (isset($seenKeys[$key])) {
                        continue;
                    }
                    $seenKeys[$key] = true;
                    $tenorBln = (int)($u['tenor_bulan'] ?? 12);
                    if ($tenorBln <= 0) $tenorBln = 12;
                    $ratePct = $this->extractLoanRatePct($u['bunga_persen'] ?? ($u['suku_bunga'] ?? null), 11.0);
                    $rows[] = [
                        'nama_debitur'    => $kredit['nama_debitur'] ?? ($kredit['nama_usaha'] ?? 'Debitur'),
                        'bank_lembaga'    => $nama,
                        'jenis_fasilitas' => !empty($u['is_slik']) ? 'Pinjaman Bank (SLIK OJK)' : 'Fasilitas Pinjaman Aktif',
                        'keterangan'      => !empty($u['is_slik']) ? 'Pinjaman Bank (SLIK OJK)' : 'Pinjaman Form Tab 9',
                        'plafon'          => $plaf,
                        'outstanding'     => $baki,
                        'angsuran'        => $angs,
                        'suku_bunga'      => $ratePct . '%',
                        'jangka_waktu'    => $tenorBln . ' bln',
                        'kelancaran'      => 'Lancar',
                        'tunggakan'       => '0',
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * Kecualikan fasilitas SLIK milik pengurus/pasangan/penjamin untuk pemohon Badan Usaha.
     */
    private function filterSlikBadanUsaha(array $kredit, array $dataSlik): array
    {
        if (empty($dataSlik)) {
            return [];
        }
        $subjekKetMap = [];
        if (!empty($kredit['daftar_permohonan_slik'])) {
            $decSub = json_decode((string)$kredit['daftar_permohonan_slik'], true);
            if (is_array($decSub)) {
                foreach ($decSub as $iSub => $subItem) {
                    $sIdx = (int)($subItem['index'] ?? $iSub);
                    $subjekKetMap[$sIdx] = strtolower(trim((string)($subItem['keterkaitan'] ?? '')));
                }
            }
        }
        $filtered = [];
        foreach ($dataSlik as $sl) {
            $sIdxRow = isset($sl['subjek_index']) && $sl['subjek_index'] !== '' ? (int)$sl['subjek_index'] : null;
            if ($sIdxRow !== null) {
                $ketRow = $subjekKetMap[$sIdxRow] ?? '';
                $isNonEntity = ($ketRow !== '' && preg_match('/pasangan|penjamin|pengurus|direk|komisaris|pemegang\s+saham|pemilik\s+agunan|suami|istri/i', $ketRow) && !preg_match('/pemohon|badan usaha|perusahaan|\bpt\b|\bcv\b/i', $ketRow));
                if ($isNonEntity || ($sIdxRow > 0 && $ketRow === '')) {
                    continue;
                }
            }
            $filtered[] = $sl;
        }
        return $filtered;
    }

    /**
     * Konsolidasikan input laporan keuangan (SLIK aktif, daftar utang dinamis, piutang aset, rekening koran & kas awal)
     * agar generateLaporan(), edit(), simpan(), dan cetakLaporan() menghasilkan angka 100% identik.
     */
    private function siapkanInputLaporanKonsolidasi($id, array $kredit, string $tipePemohon, array $rawInput, array $dataRekening, array $dataSlik): array
    {
        $calcInput = array_merge($rawInput, [
            'daftar_karyawan' => $kredit['daftar_karyawan'] ?? '[]',
        ]);

        // Pastikan parameter pinjaman pengajuan tersedia untuk perhitungan rasio (Angsuran Baru, CR Pro Forma, DER Pro Forma)
        if (!isset($calcInput['plafon_pengajuan']) || $calcInput['plafon_pengajuan'] === '') {
            $calcInput['plafon_pengajuan'] = $kredit['plafon_pengajuan'] ?? 0;
        }
        if (!isset($calcInput['tenor_bulan']) || $calcInput['tenor_bulan'] === '') {
            $calcInput['tenor_bulan'] = $kredit['tenor_bulan'] ?? 12;
        }
        if ((!isset($calcInput['bunga_per_tahun']) || $calcInput['bunga_per_tahun'] === '') && isset($kredit['bunga_per_tahun'])) {
            $calcInput['bunga_per_tahun'] = $kredit['bunga_per_tahun'];
        }
        if ((!isset($calcInput['bunga_per_bulan']) || $calcInput['bunga_per_bulan'] === '') && isset($kredit['bunga_per_bulan'])) {
            $calcInput['bunga_per_bulan'] = $kredit['bunga_per_bulan'];
        }
        if (empty($calcInput['skema_pembayaran']) && !empty($kredit['skema_pembayaran'])) {
            $calcInput['skema_pembayaran'] = $kredit['skema_pembayaran'];
        }
        if (empty($calcInput['perhitungan_bunga']) && !empty($kredit['perhitungan_bunga'])) {
            $calcInput['perhitungan_bunga'] = $kredit['perhitungan_bunga'];
        }

        // 1. Agregasi Rekening Koran (Tahap 8)
        $aggRekening     = \App\Models\KreditRekeningModel::hitungAgregatRekening($dataRekening);
        $totMutasiKredit = ($tipePemohon === 'badan_usaha')
            ? (float)$aggRekening['total_avg_kredit_kotor']
            : (float)$aggRekening['total_avg_pendapatan_diakui'];

        if ((empty($calcInput['input_prive_dividen']) || $this->cleanNumber($calcInput['input_prive_dividen']) <= 0) && ($aggRekening['total_prive_bulanan'] ?? 0) > 0) {
            $calcInput['input_prive_dividen']  = $aggRekening['total_prive_bulanan'];
            $calcInput['prive_tahunan_mutasi'] = $aggRekening['total_prive_tahunan'];
        }

        if (empty($calcInput['pendapatan']) && empty($calcInput['pendapatan_rk']) && (empty($calcInput['detail_pendapatan_rk']) || $calcInput['detail_pendapatan_rk'] === '[]')) {
            if ($totMutasiKredit > 0) {
                $calcInput['pendapatan_rk'] = $totMutasiKredit;
                $calcInput['pendapatan']    = $totMutasiKredit;
            }
        }

        // 2. Hitung Utang Akhir (Utang_Akhir), Pembayaran Pokok Murni, & Beban Bunga Pinjaman secara seragam
        if ($tipePemohon === 'badan_usaha') {
            $dataSlik = $this->filterSlikBadanUsaha($kredit, $dataSlik);
        }

        $totSlikOut   = 0.0;
        $totSlikPokok = 0.0;
        $totSlikBunga = 0.0;
        $totSlikAngs  = 0.0;
        foreach ($dataSlik as $sl) {
            $angsuran = $this->cleanNumber($sl['angsuran'] ?? 0);
            $out      = $this->cleanNumber($sl['outstanding'] ?? ($sl['baki_debet'] ?? 0));
            $pl       = $this->cleanNumber($sl['plafon'] ?? 0);
            $pAcuan   = $pl > 0 ? $pl : $out;
            $ratePct  = $this->extractLoanRatePct($sl['suku_bunga'] ?? null, 11.0);
            if ($angsuran <= 0 && $pAcuan > 0) {
                $angsuran = $this->hitungAngsuranPinjamanResmi($pAcuan, $sl['suku_bunga'] ?? ($ratePct . '%'), $sl['jangka_waktu'] ?? '12 bln');
            }
            $totSlikOut  += $out;
            $totSlikAngs += $angsuran;
            $bungaBln     = ($out > 0) ? round(($out * ($ratePct / 100.0)) / 12.0) : 0;
            $totSlikBunga += $bungaBln;
            if ($angsuran > 0) {
                $totSlikPokok += max(0, round($angsuran - $bungaBln));
            } elseif ($out > 0) {
                $totSlikPokok += round($out / 36);
            }
        }

        $totManualOut    = 0.0;
        $totManualPokok  = 0.0;
        $totManualBunga  = 0.0;
        $totManualAngs   = 0.0;
        $totDomSlikOut   = 0.0;
        $totDomSlikPokok = 0.0;
        $totDomSlikBunga = 0.0;
        $totDomSlikAngs  = 0.0;

        if (!empty($calcInput['detail_utang_json'])) {
            $decUtang = is_array($calcInput['detail_utang_json'])
                ? $calcInput['detail_utang_json']
                : json_decode((string)$calcInput['detail_utang_json'], true);
            if (is_array($decUtang) && !empty($decUtang)) {
                foreach ($decUtang as $u) {
                    $uOut    = $this->cleanNumber($u['baki_debet'] ?? ($u['plafon'] ?? 0));
                    $uAngs   = $this->cleanNumber($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
                    $uRate   = $this->extractLoanRatePct($u['bunga_persen'] ?? ($u['suku_bunga'] ?? null), 11.0);
                    if ($uAngs <= 0 && $uOut > 0) {
                        $uAngs = $this->hitungAngsuranPinjamanResmi($uOut, $u['bunga_persen'] ?? ($uRate . '%'), $u['tenor_bulan'] ?? '12 bln');
                    }
                    $uBunga = ($uOut > 0) ? round(($uOut * ($uRate / 100.0)) / 12.0) : 0;
                    $uPokok = ($uAngs > 0) ? max(0, round($uAngs - $uBunga)) : (($uOut > 0) ? round($uOut / 36) : 0);
                    if (!empty($u['is_slik'])) {
                        $totDomSlikOut   += $uOut;
                        $totDomSlikBunga += $uBunga;
                        $totDomSlikPokok += $uPokok;
                        $totDomSlikAngs  += $uAngs;
                    } else {
                        $totManualOut   += $uOut;
                        $totManualBunga += $uBunga;
                        $totManualPokok += $uPokok;
                        $totManualAngs  += $uAngs;
                    }
                }
            }
        }

        // Gabungkan SLIK aktif DB (atau DOM bila SLIK DB belum disimpan) + utang manual non-SLIK Tab 9
        if (!empty($dataSlik)) {
            $totOutstanding  = $totSlikOut + $totManualOut;
            $totBungaBulan   = $totSlikBunga + $totManualBunga;
            $totPokokBulan   = $totSlikPokok + $totManualPokok;
            $totAngsBerjalan = $totSlikAngs + $totManualAngs;
        } else {
            $totOutstanding  = $totDomSlikOut + $totManualOut;
            $totBungaBulan   = $totDomSlikBunga + $totManualBunga;
            $totPokokBulan   = $totDomSlikPokok + $totManualPokok;
            $totAngsBerjalan = $totDomSlikAngs + $totManualAngs;
        }

        if ($totOutstanding <= 0 && !empty($calcInput['total_baki_debet_slik'])) {
            $totOutstanding = $this->cleanNumber($calcInput['total_baki_debet_slik']);
            if ($totBungaBulan <= 0 && $totOutstanding > 0) {
                $totBungaBulan = round(($totOutstanding * 0.11) / 12);
            }
        }
        if ($totAngsBerjalan <= 0 && !empty($calcInput['cicilan_slik_per_bulan'])) {
            $totAngsBerjalan = $this->cleanNumber($calcInput['cicilan_slik_per_bulan']);
        }
        if ($totPokokBulan <= 0 && $totAngsBerjalan > 0) {
            $totPokokBulan = max(0, round($totAngsBerjalan - $totBungaBulan));
        }

        // Utang Pinjaman ke Bank di Neraca selalu disinkronkan dengan Utang_Akhir (SLIK + Utang Dinamis Tab 9)
        $calcInput['neraca_utang_bank_lancar']  = 0;
        $calcInput['neraca_utang_bank_panjang'] = $totOutstanding;
        $calcInput['cicilan_slik_per_bulan']    = $totAngsBerjalan;

        if ($tipePemohon === 'badan_usaha') {
            // Pada Badan Usaha tidak ada input manual pokok/bunga/modal disetor; paksa gunakan rumus konsolidasi
            $calcInput['input_pembayaran_pokok'] = $totPokokBulan;
            $calcInput['input_beban_bunga']      = $totBungaBulan;
            unset($calcInput['neraca_modal_disetor'], $calcInput['modal_disetor'], $calcInput['neraca_awal_modal_disetor'], $calcInput['neraca_awal_utang_bank'], $calcInput['saldo_awal_utang_bank']);
        } else {
            if (empty($calcInput['input_pembayaran_pokok']) || $this->cleanNumber($calcInput['input_pembayaran_pokok']) <= 0) {
                if ($totPokokBulan > 0) {
                    $calcInput['input_pembayaran_pokok'] = $totPokokBulan;
                }
            }
            if (empty($calcInput['input_beban_bunga']) || $this->cleanNumber($calcInput['input_beban_bunga']) <= 0) {
                if ($totBungaBulan > 0) {
                    $calcInput['input_beban_bunga'] = $totBungaBulan;
                }
            }
        }

        // 3. Piutang Usaha: Wajib bersumber dari data Aset (Kotak 3 tagihan/invoice), bukan SLIK/agunan
        $piutangAset = 0.0;
        if (!empty($calcInput['piutang_aset'])) {
            $piutangAset = $this->cleanNumber($calcInput['piutang_aset']);
        } elseif (!empty($calcInput['neraca_piutang_usaha'])) {
            $piutangAset = $this->cleanNumber($calcInput['neraca_piutang_usaha']);
        } else {
            $rawHppBU = $calcInput['detail_hpp_rk'] ?? '';
            if (!empty($rawHppBU)) {
                $decHppBU = is_array($rawHppBU) ? $rawHppBU : json_decode((string)$rawHppBU, true);
                if (is_array($decHppBU)) {
                    foreach ($decHppBU as $it) {
                        if (strtolower((string)($it['kategori'] ?? '')) === 'aset') {
                            $nm = strtolower((string)($it['nama'] ?? ''));
                            if (strpos($nm, 'piutang') !== false || strpos($nm, 'tagihan') !== false || strpos($nm, 'invoice') !== false) {
                                $piutangAset += $this->cleanNumber($it['nominal'] ?? 0);
                            }
                        }
                    }
                }
            }
        }
        $calcInput['input_piutang_akhir']  = $piutangAset;
        $calcInput['neraca_piutang_usaha'] = $piutangAset;

        // 4. Uang Kas Awal Tahun dari Saldo Awal Rekening Koran (Tahap 8)
        if (empty($calcInput['neraca_awal_kas']) || $this->cleanNumber($calcInput['neraca_awal_kas']) <= 0) {
            $totSaldoAwalRekening = 0.0;
            $totAvgKredit         = 0.0;
            foreach ($dataRekening as $rek) {
                $totSaldoAwalRekening += (float)($rek['saldo_awal'] ?? 0);
                $totAvgKredit         += (float)($rek['rata_rata_kredit'] ?? 0);
            }
            if ($totSaldoAwalRekening > 0) {
                $calcInput['neraca_awal_kas'] = $totSaldoAwalRekening;
            } elseif ($totAvgKredit > 0) {
                $calcInput['neraca_awal_kas'] = round($totAvgKredit * 0.20);
            }
        }

        // 5. Pajak Penghasilan (PPh) opsional; PPN tidak pernah dianggap beban
        if (!isset($calcInput['input_beban_pajak']) || $calcInput['input_beban_pajak'] === '') {
            $calcInput['input_beban_pajak'] = $this->cleanNumber($calcInput['pajak'] ?? 0);
        }

        return $calcInput;
    }

    // ==========================================
    // TAHAP 10: GENERATE LAPORAN KEUANGAN ESTIMASI
    // ==========================================
    public function generateLaporan()
    {
        $input    = $this->request->getPost();
        $kreditId = (int)($input['kredit_id'] ?? 0);
        $auth = $this->authorizeKreditRequest($kreditId, true, false, true);
        if (!$auth['ok']) {
            return $auth['response'];
        }
        $kredit = $auth['kredit'];

        $rawJd       = $kredit['jenis_debitur'] ?? 'Perorangan';
        $tipePemohon = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false)
            ? 'badan_usaha' : 'karyawan';

        // Ambil data laba rugi dari kredit_keuangan_dsc sebagai base
        $keuangan = $this->keuanganModel->where('kredit_id', $kreditId)->first() ?? [];

        // Gabungkan data DB dengan input POST (input POST override DB)
        $rawMerged    = array_merge($keuangan, $input);
        $dataSlik     = $this->slikModel->where('kredit_id', $kreditId)->findAll();
        $dataRekening = $this->rekeningModel->where('kredit_id', $kreditId)->findAll();
        $mergedInput  = $this->siapkanInputLaporanKonsolidasi($kreditId, $kredit, $tipePemohon, $rawMerged, $dataRekening, $dataSlik);

        // Hitung laporan menggunakan service
        $service = new LaporanKeuanganService();
        $hasil   = $service->hitungLaporan($mergedInput, $tipePemohon);

        // Validasi keseimbangan neraca (badan usaha)
        $validasi = $hasil['validasi'];
        $warningMsg = null;
        if ($tipePemohon === 'badan_usaha' && !$validasi['is_seimbang']) {
            $selisih = abs($validasi['selisih_neraca']);
            $warningMsg = 'Neraca tidak seimbang — Selisih: Rp ' . number_format($selisih, 0, ',', '.') . '. Periksa kembali data input di Tahap 9.';
        }

        // Simpan ke tabel kredit_laporan_keuangan (upsert by kredit_id)
        $laporanModel  = new KreditLaporanKeuanganModel();
        $existingLaporan = $laporanModel->where('kredit_id', $kreditId)->first();

        $labaRugi  = $hasil['laba_rugi'];
        $arusKas   = $hasil['arus_kas'];
        $neraca    = $hasil['neraca'] ?? [];
        $asumsi    = $hasil['asumsi'];

        $dataLaporan = [
            'kredit_id'                 => $kreditId,
            'tipe_pemohon'              => $tipePemohon,
            // Asumsi & Saldo Awal
            'asumsi_dso'                => $asumsi['dso'] ?? 30,
            'asumsi_dio'                => $asumsi['dio'] ?? 45,
            'asumsi_dpo'                => $asumsi['dpo'] ?? 30,
            'saldo_awal_piutang'        => $asumsi['saldo_awal_piutang'] ?? 0,
            'saldo_awal_persediaan'     => $asumsi['saldo_awal_persediaan'] ?? 0,
            'saldo_awal_utang_usaha'    => $asumsi['saldo_awal_utang_usaha'] ?? 0,
            'saldo_awal_aset_tetap'     => $asumsi['saldo_awal_aset_tetap'] ?? 0,
            'saldo_awal_kas'            => $asumsi['saldo_awal_kas'] ?? 0,
            // Input Neraca
            'kas_bank_neraca'           => $neraca['kas_bank'] ?? ($arusKas['kas_akhir'] ?? 0),
            'piutang_usaha_neraca'      => $neraca['piutang_usaha'] ?? 0,
            'persediaan_neraca'         => $neraca['persediaan'] ?? 0,
            'aset_lancar_lain_neraca'   => $neraca['aset_lancar_lain'] ?? 0,
            'harga_perolehan_aset_tetap'=> $neraca['harga_perolehan_aset_tetap'] ?? 0,
            'akumulasi_penyusutan'      => $neraca['akumulasi_penyusutan'] ?? 0,
            'umur_ekonomis_tahun'       => $neraca['umur_ekonomis_tahun'] ?? 5,
            'utang_usaha'               => $neraca['utang_usaha'] ?? 0,
            'utang_bank_pendek'         => $neraca['utang_bank_pendek'] ?? 0,
            'utang_jangka_panjang'      => $neraca['utang_jangka_panjang'] ?? 0,
            'modal_disetor'             => $neraca['modal_disetor'] ?? 0,
            'laba_ditahan_awal'         => $neraca['laba_ditahan_awal'] ?? 0,
            'laba_ditahan_akhir'        => $neraca['laba_ditahan_akhir'] ?? 0,
            'prive_dividen'             => $neraca['prive_dividen'] ?? (float)($input['prive_dividen'] ?? $input['input_prive_dividen'] ?? 0),
            // Laba Rugi Summary
            'pendapatan'                => $labaRugi['pendapatan'],
            'hpp'                       => $labaRugi['hpp'],
            'laba_kotor'                => $labaRugi['laba_kotor'],
            'beban_gaji'                => $labaRugi['beban_gaji'],
            'beban_operasional'         => $labaRugi['beban_operasional'],
            'beban_sewa'                => $labaRugi['beban_sewa'] ?? 0,
            'beban_lainnya'             => $labaRugi['beban_lainnya'],
            'beban_penyusutan'          => $labaRugi['beban_penyusutan'] ?? 0,
            'laba_operasional'          => $labaRugi['laba_operasional'],
            'pendapatan_lain'           => $labaRugi['pendapatan_lain'],
            'beban_bunga'               => $labaRugi['beban_bunga'],
            'laba_sebelum_pajak'        => $labaRugi['laba_sebelum_pajak'],
            'pajak'                     => $labaRugi['pajak'],
            'laba_bersih'               => $labaRugi['laba_bersih'],
            // Arus Kas
            'kas_operasional'           => $arusKas['kas_operasional'],
            'kas_investasi'             => $arusKas['kas_investasi'],
            'kas_pendanaan'             => $arusKas['kas_pendanaan'],
            'kenaikan_bersih_kas'       => $arusKas['kenaikan_bersih_kas'],
            'kas_akhir'                 => $arusKas['kas_akhir'],
            // Neraca Ringkas
            'total_aset'                => $neraca['total_aset'] ?? 0,
            'total_liabilitas'          => $neraca['total_liabilitas'] ?? 0,
            'total_ekuitas'             => $neraca['total_ekuitas'] ?? 0,
            // Validasi
            'status_neraca'             => $validasi['status_neraca'],
            'selisih_neraca'            => $validasi['selisih_neraca'],
            'status_kas'                => $validasi['status_kas'],
            'selisih_kas'               => $validasi['selisih_kas'],
            // Simpan JSON lengkap
            'json_laporan'              => json_encode($hasil),
            'generated_at'              => date('Y-m-d H:i:s'),
            'generated_by'              => session()->get('user_id'),
        ];

        try {
            if ($existingLaporan) {
                $laporanModel->update($existingLaporan['id'], $dataLaporan);
            } else {
                $laporanModel->insert($dataLaporan);
            }

            // Juga update status ke tabel kredit_keuangan_dsc jika ada
            if ($keuangan && !empty($keuangan['keuangan_id'])) {
                $this->keuanganModel->update($keuangan['keuangan_id'], [
                    'is_laporan_generated' => 1,
                    'laporan_generated_at' => date('Y-m-d H:i:s'),
                    'laporan_json_data'    => json_encode($hasil),
                    'neraca_total_aset'    => $neraca['total_aset'] ?? 0,
                    'cf_kas_akhir'         => $arusKas['kas_akhir'] ?? 0,
                ]);
            }
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => false, 'message' => 'Gagal menyimpan laporan: ' . $e->getMessage()]);
        }

        // Catat ke log aktivitas
        try {
            LogAktivitasModel::catat(
                'Generate Laporan Keuangan Estimasi untuk pengajuan #' . $kredit['nomor_aplikasi'] . ' (' . ($kredit['nama_debitur'] ?? '-') . ')',
                'LAPORAN',
                'SUCCESS',
                [
                    'kredit_id'      => $kreditId,
                    'tipe_pemohon'   => $tipePemohon,
                    'laba_bersih'    => $labaRugi['laba_bersih'],
                    'kas_akhir'      => $arusKas['kas_akhir'],
                    'status_neraca'  => $validasi['status_neraca'],
                ]
            );
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'status'   => true,
            'warning'  => $warningMsg,
            'message'  => $warningMsg
                ? ('Laporan berhasil dibuat. ⚠️ ' . $warningMsg)
                : 'Laporan Keuangan Estimasi berhasil dibuat.',
            'data'     => $hasil,
        ]);
    }

    /**
     * Helper kalkulasi Laporan Keuangan Konsolidasi yang selalu sinkron dengan input aktual
     */
    private function hitungHasilLaporanAktual($id, $kredit, $tipePemohon, $dataKeuangan, $dataRekening, $dataSlik)
    {
        $service   = new LaporanKeuanganService();
        $calcInput = $this->siapkanInputLaporanKonsolidasi($id, $kredit, $tipePemohon, $dataKeuangan, $dataRekening, $dataSlik);

        // Hitung laporan keuangan menggunakan service
        $hasil = $service->hitungLaporan($calcInput, $tipePemohon);

        // Update cache laporan keuangan di tabel kredit_laporan_keuangan
        try {
            $laporanModel = new KreditLaporanKeuanganModel();
            $laporanExist = $laporanModel->where('kredit_id', $id)->first();
            $payload = [
                'kredit_id'    => $id,
                'tipe_pemohon' => $tipePemohon,
                'json_laporan' => json_encode($hasil),
                'generated_at' => date('Y-m-d H:i:s'),
                'status_neraca'=> $hasil['validasi']['status_neraca'] ?? 'Seimbang',
            ];
            if ($laporanExist) {
                $laporanModel->update($laporanExist['id'], $payload);
            } else {
                $laporanModel->insert($payload);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Error update cache laporan: ' . $e->getMessage());
        }

        return $hasil;
    }

    /**
     * Server-side Cetak / Preview Laporan Keuangan Konsolidasi Lengkap
     */
    public function cetakLaporan($id = null)
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            return redirect()->to('/pengajuan')->with('error', 'Data pengajuan tidak ditemukan');
        }

        // Cegah IDOR: Pengusul hanya boleh mencetak laporan pengajuan miliknya sendiri
        $jabatanLap = strtolower(session()->get('jabatan') ?? '');
        $isGlobalLap = ($jabatanLap === 'superadmin' || strpos($jabatanLap, 'ceo') !== false || strpos($jabatanLap, 'direk') !== false || strpos($jabatanLap, 'review') !== false || strpos($jabatanLap, 'slik') !== false);
        if (!$isGlobalLap && $kredit['user_id'] != session()->get('user_id')) {
            return redirect()->to('/dashboard')->with('error', 'Akses ditolak: Anda tidak berhak membuka laporan debitur ini.');
        }

        $rawJd = $kredit['jenis_debitur'] ?? 'Perorangan';
        $tipePemohon = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false) ? 'badan_usaha' : 'perorangan';

        // Load semua data pendukung untuk laporan konsolidasi
        $dataKeuangan = $this->keuanganModel->where('kredit_id', $id)->first() ?? [];
        $dataSlik     = $this->slikModel->where('kredit_id', $id)->findAll();
        $dataRekening = $this->rekeningModel->where('kredit_id', $id)->findAll();
        $dataAgunan   = $this->agunanModel->where('kredit_id', $id)->findAll();
        $dataWebcheck = $this->webcheckModel->where('kredit_id', $id)->first();
        $dataAnalisa  = $this->analisaModel->where('kredit_id', $id)->first();

        // Hitung hasil laporan aktual langsung dari data yang diinputkan
        $hasil = $this->hitungHasilLaporanAktual($id, $kredit, $tipePemohon, $dataKeuangan, $dataRekening, $dataSlik);
        $mergedSlikReport = $this->mergeSlikWithDetailUtang($dataSlik, $dataKeuangan, $kredit);

        $tipeTarget = $this->request->getGet('tipe') ?? 'semua';

        return view('pengajuan/cetak_laporan_keuangan', [
            'kredit'       => $kredit,
            'hasil'        => $hasil,
            'tipeTarget'   => $tipeTarget,
            'tipePemohon'  => $tipePemohon,
            'dataSlik'     => $mergedSlikReport,
            'dataRekening' => $dataRekening,
            'dataAgunan'   => $dataAgunan,
            'dataWebcheck' => $dataWebcheck,
            'dataAnalisa'  => $dataAnalisa,
            'dataKeuangan' => $dataKeuangan,
        ]);
    }

    /**
     * Server-side Langsung Download File PDF Laporan Keuangan Konsolidasi
     * Mengembalikan file PDF binary dengan Content-Disposition: attachment sehingga langsung terdownload
     */
    public function unduhLaporanPdf($id = null)
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            return redirect()->to('/pengajuan')->with('error', 'Data pengajuan tidak ditemukan');
        }

        // Jika tidak secara spesifik meminta laporan keuangan 3 lembar (legacy/tipe),
        // arahkan otomatis ke Cetak Laporan Komite 10 Bab resmi (?print=1)
        if (empty($this->request->getGet('tipe')) && empty($this->request->getGet('legacy'))) {
            return redirect()->to(base_url('pengajuan/cetak/' . $id . '?print=1'));
        }

        // Cegah IDOR: Pengusul hanya boleh mencetak laporan pengajuan miliknya sendiri
        $jabatanLap = strtolower(session()->get('jabatan') ?? '');
        $isGlobalLap = ($jabatanLap === 'superadmin' || strpos($jabatanLap, 'ceo') !== false || strpos($jabatanLap, 'direk') !== false || strpos($jabatanLap, 'review') !== false || strpos($jabatanLap, 'slik') !== false);
        if (!$isGlobalLap && $kredit['user_id'] != session()->get('user_id')) {
            return redirect()->to('/dashboard')->with('error', 'Akses ditolak: Anda tidak berhak membuka laporan debitur ini.');
        }

        $rawJd = $kredit['jenis_debitur'] ?? 'Perorangan';
        $tipePemohon = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false) ? 'badan_usaha' : 'perorangan';

        // Load semua data pendukung untuk laporan konsolidasi
        $dataKeuangan = $this->keuanganModel->where('kredit_id', $id)->first() ?? [];
        $dataSlik     = $this->slikModel->where('kredit_id', $id)->findAll();
        $dataRekening = $this->rekeningModel->where('kredit_id', $id)->findAll();
        $dataAgunan   = $this->agunanModel->where('kredit_id', $id)->findAll();
        $dataWebcheck = $this->webcheckModel->where('kredit_id', $id)->first();
        $dataAnalisa  = $this->analisaModel->where('kredit_id', $id)->first();

        // Hitung hasil laporan aktual langsung dari data yang diinputkan
        $hasil = $this->hitungHasilLaporanAktual($id, $kredit, $tipePemohon, $dataKeuangan, $dataRekening, $dataSlik);
        $mergedSlikPdf = $this->mergeSlikWithDetailUtang($dataSlik, $dataKeuangan, $kredit);

        $tipeTarget = $this->request->getGet('tipe') ?? 'semua';

        $extra = [
            'dataSlik'     => $mergedSlikPdf,
            'dataRekening' => $dataRekening,
            'dataAgunan'   => $dataAgunan,
            'dataWebcheck' => $dataWebcheck,
            'dataAnalisa'  => $dataAnalisa,
            'dataKeuangan' => $dataKeuangan,
        ];

        $pdfLib = new \App\Libraries\LaporanKeuanganPdf($kredit, $hasil, $tipeTarget, $extra);
        $pdfContent = $pdfLib->generate();

        $namaDebitur = $kredit['nama_debitur'] ?? 'Debitur';
        $safeName    = preg_replace('/[^a-zA-Z0-9_-]/', '_', $namaDebitur);
        $prefixMap   = [
            'semua' => 'Laporan_Lengkap_',
            'lr'    => 'Laporan_Data_Keuangan_',
            'nr'    => 'Laporan_Neraca_',
            'ak'    => 'Laporan_Arus_Kas_',
        ];
        $prefix      = $prefixMap[$tipeTarget] ?? 'Laporan_Konsolidasi_';
        $filename    = $prefix . $safeName . '_' . date('Ymd') . '.pdf';

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Content-Length', (string)strlen($pdfContent))
            ->setBody($pdfContent);
    }

    /**
     * Server-side Unduh Excel Laporan Keuangan Konsolidasi
     */
    public function unduhLaporanExcel($id = null)
    {
        if ($redirect = $this->cekAuth()) return $redirect;

        $kredit = $this->kreditModel->find($id);
        if (!$kredit) {
            return redirect()->to('/pengajuan')->with('error', 'Data pengajuan tidak ditemukan');
        }

        // Cegah IDOR: Pengusul hanya boleh mencetak laporan pengajuan miliknya sendiri
        $jabatanLap = strtolower(session()->get('jabatan') ?? '');
        $isGlobalLap = ($jabatanLap === 'superadmin' || strpos($jabatanLap, 'ceo') !== false || strpos($jabatanLap, 'direk') !== false || strpos($jabatanLap, 'review') !== false || strpos($jabatanLap, 'slik') !== false);
        if (!$isGlobalLap && $kredit['user_id'] != session()->get('user_id')) {
            return redirect()->to('/dashboard')->with('error', 'Akses ditolak: Anda tidak berhak membuka laporan debitur ini.');
        }

        $rawJd = $kredit['jenis_debitur'] ?? 'Perorangan';
        $tipePemohon = (stripos($rawJd, 'badan') !== false || stripos($rawJd, 'pt') !== false || stripos($rawJd, 'cv') !== false) ? 'badan_usaha' : 'perorangan';

        // Load semua data pendukung untuk laporan konsolidasi
        $dataKeuangan = $this->keuanganModel->where('kredit_id', $id)->first() ?? [];
        $dataSlik     = $this->slikModel->where('kredit_id', $id)->findAll();
        $dataRekening = $this->rekeningModel->where('kredit_id', $id)->findAll();
        $dataAgunan   = $this->agunanModel->where('kredit_id', $id)->findAll();
        $dataWebcheck = $this->webcheckModel->where('kredit_id', $id)->first();
        $dataAnalisa  = $this->analisaModel->where('kredit_id', $id)->first();

        // Hitung hasil laporan aktual langsung dari data yang diinputkan
        $hasil = $this->hitungHasilLaporanAktual($id, $kredit, $tipePemohon, $dataKeuangan, $dataRekening, $dataSlik);
        $mergedSlikXls = $this->mergeSlikWithDetailUtang($dataSlik, $dataKeuangan, $kredit);

        $namaDebitur = $kredit['nama_debitur'] ?? 'Debitur';
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $namaDebitur);
        $filename = 'Laporan_Konsolidasi_' . $safeName . '_' . date('Ymd') . '.xls';

        $html = view('pengajuan/unduh_laporan_excel', [
            'kredit'       => $kredit,
            'hasil'        => $hasil,
            'filename'     => $filename,
            'dataSlik'     => $mergedSlikXls,
            'dataRekening' => $dataRekening,
            'dataAgunan'   => $dataAgunan,
            'dataWebcheck' => $dataWebcheck,
            'dataAnalisa'  => $dataAnalisa,
            'dataKeuangan' => $dataKeuangan,
        ]);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setBody($html);
    }
}
