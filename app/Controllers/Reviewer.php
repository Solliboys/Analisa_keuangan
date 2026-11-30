<?php

namespace App\Controllers;

use App\Models\KreditModel;
use App\Models\KomiteModel;
use App\Models\LogAktivitasModel;

class Reviewer extends BaseController
{
    protected $kreditModel;
    protected $komiteModel;
    protected $db;

    public function __construct()
    {
        $this->kreditModel = new KreditModel();
        $this->komiteModel = new KomiteModel();
        $this->db          = \Config\Database::connect();
    }

    private function isAuthorizedReviewer()
    {
        $jabatan = strtolower(session()->get('jabatan') ?? '');
        return ($jabatan === 'superadmin' || 
                strpos($jabatan, 'review') !== false || 
                strpos($jabatan, 'ceo') !== false || 
                strpos($jabatan, 'direk') !== false);
    }

    private function cekAuthReviewer()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir, silakan login ulang.']);
        }

        if (!$this->isAuthorizedReviewer()) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akses khusus Reviewer / Komite Kredit / CEO.']);
        }

        return null;
    }

    /**
     * Cek apakah user yang login memiliki jabatan CEO / Direktur.
     */
    private function isCeoUser(): bool
    {
        $userRole = strtolower(session()->get('jabatan') ?? '');
        return (strpos($userRole, 'ceo') !== false || strpos($userRole, 'direk') !== false);
    }

    /**
     * Ambil catatan keputusan CEO terbaru sekaligus rapikan nama_approver jika masih placeholder generik.
     */
    private function getKeputusanCeo($kreditId): ?array
    {
        $keputusanCeo = $this->komiteModel->where('kredit_id', $kreditId)
                                          ->groupStart()
                                              ->where('role_approver', 'Direktur Utama / CEO')
                                              ->orLike('role_approver', 'CEO')
                                              ->orLike('role_approver', 'Direktur')
                                          ->groupEnd()
                                          ->orderBy('komite_id', 'DESC')
                                          ->first();

        if ($keputusanCeo) {
            $namaApprover = trim($keputusanCeo['nama_approver'] ?? '');
            if ($namaApprover === '' || preg_match('/^(direktur\s*utama|direktur|ceo|pimpinan)(\s*\/.*)?$/i', $namaApprover)) {
                $userModel = new \App\Models\UserModel();
                $ceoUser = !empty($keputusanCeo['user_id'])
                    ? $userModel->find($keputusanCeo['user_id'])
                    : $userModel->groupStart()
                                    ->where('jabatan', 'CEO')
                                    ->orLike('jabatan', 'CEO')
                                    ->orLike('jabatan', 'Direktur')
                                ->groupEnd()
                                ->where('status', 1)
                                ->first();
                if (!empty($ceoUser['nama_lengkap'])) {
                    $keputusanCeo['nama_approver'] = $ceoUser['nama_lengkap'];
                } else {
                    $pengaturan = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray();
                    if (!empty($pengaturan['nama_direktur'])) {
                        $keputusanCeo['nama_approver'] = $pengaturan['nama_direktur'];
                    }
                }
            }
        }

        return $keputusanCeo;
    }

    /**
     * Cek apakah pengajuan sudah dikunci oleh keputusan final CEO (Disetujui / Bersyarat / Ditolak).
     */
    private function isKeputusanFinalCeo(array $kredit, ?array $keputusanCeo = null): bool
    {
        $finalStatuses = ['disetujui', 'disetujui bersyarat', 'bersyarat', 'ditolak'];
        $statusKredit  = strtolower(trim($kredit['status_pengajuan'] ?? ''));
        $statusCeo     = strtolower(trim($keputusanCeo['status_approval'] ?? ''));

        if (in_array($statusKredit, $finalStatuses, true) || strpos($statusKredit, 'bersyarat') !== false) {
            return true;
        }
        if (in_array($statusCeo, $finalStatuses, true) || strpos($statusCeo, 'bersyarat') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Mengembalikan JSON error jika Reviewer mencoba mengubah/mengirim review setelah CEO menetapkan putusan final.
     */
    private function guardLockedByCeoForReviewer(array $kredit, ?array $keputusanCeo = null)
    {
        if ($this->isCeoUser()) {
            return null;
        }

        $keputusanCeo = $keputusanCeo ?? $this->getKeputusanCeo($kredit['kredit_id']);
        if ($this->isKeputusanFinalCeo($kredit, $keputusanCeo)) {
            $statusFinalLabel = !empty($keputusanCeo['status_approval'])
                ? $keputusanCeo['status_approval']
                : ($kredit['status_pengajuan'] ?? 'Final');
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Pengajuan ini sudah memiliki keputusan final dari CEO (' . $statusFinalLabel . '). Reviewer tidak dapat mengirim rekomendasi atau catatan lagi.'
            ]);
        }

        return null;
    }

    /**
     * Tampilan Form Review Khusus Reviewer & CEO
     * Layout 2 Kolom: Kiri Keputusan Reviewer/CEO, Kanan Ringkasan Inputan Pengajuan
     */
    public function review($kreditId = null)
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth');
        }

        if (!$this->isAuthorizedReviewer()) {
            return redirect()->to('/dashboard')->with('error', 'Akses khusus Reviewer / Komite Kredit / CEO.');
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return redirect()->to('/dashboard')->with('error', 'Data pengajuan kredit tidak ditemukan.');
        }

        // Pastikan nama_pengusul terisi dari user_id jika kosong di database
        if (empty($kredit['nama_pengusul']) && !empty($kredit['user_id'])) {
            $userModel = new \App\Models\UserModel();
            $uPembuat = $userModel->find($kredit['user_id']);
            if ($uPembuat) {
                $kredit['nama_pengusul'] = !empty($uPembuat['nama_lengkap']) ? $uPembuat['nama_lengkap'] : ($uPembuat['username'] ?? '-');
            }
        }

        $agunanModel   = new \App\Models\AgunanModel();
        $slikModel     = new \App\Models\SlikModel();
        $rekeningModel = new \App\Models\KreditRekeningModel();
        $keuanganModel = new \App\Models\KreditKeuanganDscModel();
        $webcheckModel = new \App\Models\KreditWebcheckModel();
        $analisaModel  = new \App\Models\KreditAnalisaModel();
        $dokumenModel  = new \App\Models\KreditDokumenModel();

        $agunan   = $agunanModel->where('kredit_id', $kreditId)->findAll();
        $slik     = $slikModel->where('kredit_id', $kreditId)->findAll();
        $rekening = $rekeningModel->where('kredit_id', $kreditId)->findAll();
        $keuangan = $keuanganModel->where('kredit_id', $kreditId)->first() ?? [];
        $webcheck = $webcheckModel->where('kredit_id', $kreditId)->first() ?? [];
        $analisa  = $analisaModel->where('kredit_id', $kreditId)->first() ?? [];
        $dokumen  = $dokumenModel->where('kredit_id', $kreditId)->findAll();

        // Evaluasi & sinkronisasi otomatis hasil AI 5C sesuai prompt Superadmin
        $aiService = new \App\Services\GeminiAiService();
        $evaluatedAnalisa = $aiService->evaluateAndPersistKredit((int)$kreditId, false, true);
        if (is_array($evaluatedAnalisa)) {
            $analisa = $evaluatedAnalisa;
        }
        $eval5c = $aiService->buildViewModel5C((int)$kreditId, $analisa);

        $komiteList = $this->komiteModel->where('kredit_id', $kreditId)->findAll();

        $userRole = strtolower(session()->get('jabatan') ?? '');
        $userId   = (int)session()->get('user_id');
        $isCeo    = $this->isCeoUser();

        // Ambil semua catatan dari reviewer (role_approver bukan CEO)
        $semuaCatatanReviewer = $this->komiteModel->where('kredit_id', $kreditId)
                                                  ->notLike('role_approver', 'CEO')
                                                  ->notLike('role_approver', 'Direktur')
                                                  ->orderBy('komite_id', 'ASC')
                                                  ->findAll();

        // Ambil hanya catatan terbaru dari masing-masing reviewer (jika 1 reviewer review > 1 kali, hanya yang terbaru yang dipakai)
        $terbaruPerReviewer = [];
        foreach ($semuaCatatanReviewer as $c) {
            $rKey = !empty($c['user_id']) ? 'u_' . $c['user_id'] : 'n_' . strtolower(trim($c['nama_approver'] ?? ''));
            $terbaruPerReviewer[$rKey] = $c;
        }
        $semuaCatatanReviewer = array_values($terbaruPerReviewer);

        // Untuk Reviewer: HANYA tampilkan catatan miliknya sendiri (catatan orang lain disembunyikan)
        // Untuk CEO: tampilkan catatan terbaru dari semua reviewer
        if (!$isCeo) {
            $userNama = strtolower(trim(session()->get('nama_lengkap') ?? ''));
            $daftarCatatanReviewer = array_values(array_filter($semuaCatatanReviewer, function($c) use ($userId, $userNama) {
                $cUserId = (int)($c['user_id'] ?? 0);
                $cNama   = strtolower(trim($c['nama_approver'] ?? ''));
                if ($userId > 0 && $cUserId === $userId) {
                    return true;
                }
                if ($cUserId === 0 && !empty($userNama) && $cNama === $userNama) {
                    return true;
                }
                return false;
            }));
        } else {
            $daftarCatatanReviewer = $semuaCatatanReviewer;
        }

        $keputusanReviewer   = !empty($daftarCatatanReviewer) ? end($daftarCatatanReviewer) : null;
        $catatanDariReviewer = $keputusanReviewer;

        // Ambil keputusan CEO (jika sudah ada) dan cek apakah form reviewer terkunci
        $keputusanCeo  = $this->getKeputusanCeo($kreditId);
        $isLockedByCeo = $this->isKeputusanFinalCeo($kredit, $keputusanCeo);

        // Hitung total MV dan LV Agunan
        $totalMV = 0;
        $totalLV = 0;
        foreach ($agunan as $ag) {
            $mv = (float)($ag['nilai_pasar_mv'] ?? 0);
            $lv = (float)($ag['nilai_likuidasi_lv'] ?? ($mv * 0.6));
            $totalMV += $mv;
            $totalLV += $lv;
        }

        $plafon = (float)($kredit['plafon_pengajuan'] ?? 0);
        $coverageMV = $plafon > 0 ? round(($totalMV / $plafon) * 100, 1) : 0;
        $coverageLV = $plafon > 0 ? round(($totalLV / $plafon) * 100, 1) : 0;

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [
            'nama_aplikasi' => 'OTW Credit Engine & CAM',
            'nama_lembaga'  => 'PT BPR / Lembaga Pembiayaan',
            'logo_aplikasi' => ''
        ];

        $data = [
            'title'              => 'Review Pengajuan Kredit - ' . esc($kredit['nomor_aplikasi']),
            'nama_lengkap'       => session()->get('nama_lengkap'),
            'jabatan'            => session()->get('jabatan'),
            'kredit_id'          => $kreditId,
            'kredit'             => $kredit,
            'agunan'             => $agunan,
            'slik'               => $slik,
            'rekening'           => $rekening,
            'keuangan'           => $keuangan,
            'webcheck'           => $webcheck,
            'analisa'            => $analisa,
            'eval_5c'            => $eval5c,
            'dokumen'            => $dokumen,
            'komite'                  => $komiteList,
            'keputusan_reviewer'      => $keputusanReviewer,
            'catatan_dari_reviewer'   => $catatanDariReviewer,
            'daftar_catatan_reviewer' => $daftarCatatanReviewer,
            'keputusan_ceo'           => $keputusanCeo,
            'is_locked_by_ceo'        => $isLockedByCeo,
            'total_mv'           => $totalMV,
            'total_lv'           => $totalLV,
            'coverage_mv'        => $coverageMV,
            'coverage_lv'        => $coverageLV,
            'pengaturan_sistem'  => $pengaturanSistem
        ];

        if ($isCeo) {
            $data['title'] = 'Lembar Keputusan CEO - ' . esc($kredit['nomor_aplikasi']);
            return view('ceo/form_keputusan_ceo', $data);
        }

        return view('reviewer/form_review', $data);
    }

    /**
     * Simpan Catatan / Keputusan Form Review
     * Reviewer bertugas mengirimkan catatan hasil review & rekomendasi (opsional) ke CEO.
     * CEO bertugas menetapkan keputusan resmi final komite.
     */
    public function simpanKeputusan()
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir.']);
        }

        if (!$this->isAuthorizedReviewer()) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akses khusus Reviewer / Komite Kredit / CEO.']);
        }

        $kreditId  = $this->request->getPost('kredit_id');
        $keputusan = $this->request->getPost('keputusan'); // Opsional bagi reviewer, wajib bagi CEO
        $catatan   = trim($this->request->getPost('catatan') ?? '');

        if (!$kreditId) {
            return $this->response->setJSON(['status' => false, 'message' => 'ID Pengajuan tidak valid.']);
        }

        $isCeo    = $this->isCeoUser();

        // Catatan wajib diisi karena tugas reviewer adalah mengirimkan catatan ke CEO
        if (empty($catatan)) {
            return $this->response->setJSON([
                'status'  => false, 
                'message' => $isCeo ? 'Catatan pertimbangan keputusan wajib diisi!' : 'Catatan hasil review untuk CEO wajib diisi!'
            ]);
        }

        $allowedKeputusan = [
            'Disetujui', 'Bersyarat', 'Disetujui Bersyarat', 'Ditolak', 'Revisi', 'Kembalikan untuk Revisi',
            'Rekomendasi', 'Tidak Rekomendasi'
        ];
        if (!empty($keputusan) && !in_array($keputusan, $allowedKeputusan)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Pilihan rekomendasi keputusan tidak valid.']);
        }

        // Khusus CEO: keputusan wajib dipilih
        if ($isCeo && empty($keputusan)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Silakan pilih keputusan final komite: Setuju, Bersyarat, Revisi, atau Tolak.']);
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        // Blokir Reviewer jika CEO sudah menetapkan keputusan final (Disetujui / Bersyarat / Ditolak)
        if ($lockResp = $this->guardLockedByCeoForReviewer($kredit)) {
            return $lockResp;
        }

        // Normalisasi status jika ada pilihan keputusan / rekomendasi
        $statusSave = null;
        if (!empty($keputusan)) {
            if ($keputusan === 'Bersyarat' || $keputusan === 'Disetujui Bersyarat') {
                $statusSave = 'Disetujui Bersyarat';
            } elseif ($keputusan === 'Revisi' || $keputusan === 'Kembalikan untuk Revisi') {
                $statusSave = 'Revisi';
            } else {
                $statusSave = $keputusan;
            }
        }

        $userId       = session()->get('user_id');
        $namaApprover = trim((string)(session()->get('nama_lengkap') ?? ''));
        if ($namaApprover === '' && !empty($userId)) {
            $uRow = (new \App\Models\UserModel())->find($userId);
            $namaApprover = trim((string)($uRow['nama_lengkap'] ?? ''));
        }
        if ($namaApprover === '') {
            $namaApprover = $isCeo ? 'Direktur Utama / CEO' : 'Senior Credit Reviewer';
        }
        $roleApprover = $isCeo ? 'Direktur Utama / CEO' : 'Reviewer / Analis Senior';

        // 1. Simpan / perbarui ke tabel komite
        if ($isCeo) {
            $komiteExist = $this->komiteModel->where('kredit_id', $kreditId)
                                             ->where('role_approver', 'Direktur Utama / CEO')
                                             ->first();
            $dataKomite = [
                'kredit_id'        => $kreditId,
                'user_id'          => $userId,
                'role_approver'    => 'Direktur Utama / CEO',
                'nama_approver'    => $namaApprover,
                'status_approval'  => $statusSave ?: 'Disetujui',
                'tanggal_approval' => date('Y-m-d'),
                'catatan_approval' => $catatan,
            ];

            if ($komiteExist) {
                $this->komiteModel->update($komiteExist['komite_id'], $dataKomite);
            } else {
                $this->komiteModel->insert($dataKomite);
            }
        } else {
            // Reviewer: SELALU insert catatan review baru agar bisa menambah review lainnya (multi-review/history)
            $dataKomite = [
                'kredit_id'        => $kreditId,
                'user_id'          => $userId,
                'role_approver'    => 'Reviewer / Analis Senior',
                'nama_approver'    => $namaApprover,
                'status_approval'  => $statusSave ?: 'Ditinjau Reviewer',
                'tanggal_approval' => date('Y-m-d'),
                'catatan_approval' => $catatan,
            ];
            $this->komiteModel->insert($dataKomite);
        }

        // 2. Update status_pengajuan di tabel kredit
        if ($isCeo) {
            // CEO menetapkan keputusan final
            $statusKreditUpdate = $statusSave ?: 'Disetujui';
        } else {
            // Reviewer: hanya mengirim catatan ke CEO
            if ($statusSave === 'Revisi') {
                $statusKreditUpdate = 'Revisi';
            } elseif (in_array($kredit['status_pengajuan'] ?? '', ['Disetujui', 'Disetujui Bersyarat', 'Ditolak'])) {
                // Pertahankan status keputusan final jika CEO sudah menetapkan keputusan
                $statusKreditUpdate = $kredit['status_pengajuan'];
            } else {
                $statusKreditUpdate = 'Menunggu Keputusan CEO';
            }
        }

        $this->kreditModel->update($kreditId, [
            'status_pengajuan' => $statusKreditUpdate,
            'updated_at'       => date('Y-m-d H:i:s')
        ]);

        // Catat ke log aktivitas sistem
        try {
            $nomorApp  = $kredit['nomor_aplikasi'] ?? ('ID #' . $kreditId);
            $namaDeb   = $kredit['nama_debitur'] ?? '-';
            $logAction = $isCeo 
                ? ('Menetapkan keputusan komite final: ' . strtoupper($statusKreditUpdate) . ' pada pengajuan ' . $nomorApp . ' (' . $namaDeb . ')')
                : ('Mengirimkan catatan review ke CEO untuk pengajuan ' . $nomorApp . ' (' . $namaDeb . ')' . ($statusSave ? ' [Rekomendasi: ' . $statusSave . ']' : ''));

            LogAktivitasModel::catat(
                $logAction,
                'KOMITE',
                ($statusKreditUpdate === 'Ditolak') ? 'DANGER' : (($statusKreditUpdate === 'Revisi') ? 'WARNING' : 'SUCCESS'),
                [
                    'kredit_id'       => $kreditId,
                    'nomor_aplikasi'  => $nomorApp,
                    'nama_debitur'    => $namaDeb,
                    'status_approval' => $statusKreditUpdate,
                    'catatan'         => $catatan
                ]
            );
        } catch (\Throwable $e) {}

        if ($isCeo) {
            $messageSukses = ($statusSave === 'Revisi')
                ? 'Pengajuan berhasil dikembalikan ke Staf Pengusul (AO) untuk dilakukan perbaikan / revisi.'
                : 'Keputusan Final CEO berhasil disimpan: Pengajuan telah di-' . strtoupper($statusKreditUpdate) . '.';
        } else {
            $messageSukses = ($statusSave === 'Revisi')
                ? 'Pengajuan berhasil dikembalikan ke Staf Pengusul (AO) untuk revisi data.'
                : 'Catatan review berhasil dikirimkan ke CEO untuk pengambilan keputusan final.';
        }

        return $this->response->setJSON([
            'status'       => true,
            'message'      => $messageSukses,
            'redirect_url' => base_url('dashboard')
        ]);
    }

    /**
     * Menyetujui Pengajuan Kredit oleh Reviewer
     */
    public function setujui($kreditId = null)
    {
        if ($res = $this->cekAuthReviewer()) return $res;

        if (!$kreditId) {
            $kreditId = $this->request->getPost('kredit_id');
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        if ($lockResp = $this->guardLockedByCeoForReviewer($kredit)) {
            return $lockResp;
        }

        $catatan = trim($this->request->getPost('catatan') ?? '');
        if (empty($catatan)) {
            $catatan = 'Pengajuan dinilai layak setelah dilakukan review mendalam terhadap prinsip 5C, kapasitas repayment (DSC), rekam jejak fasilitas kredit SLIK OJK, serta kelayakan nilai jaminan.';
        }

        // 1. Update status di tabel kredit induk
        $this->kreditModel->update($kreditId, [
            'status_pengajuan' => 'Disetujui',
            'updated_at'       => date('Y-m-d H:i:s')
        ]);

        // 2. Catat keputusan di tabel komite / approval log
        $userId       = session()->get('user_id');
        $namaApprover = session()->get('nama_lengkap') ?: 'Reviewer / Analis Senior';

        $komiteExist = $this->komiteModel->where('kredit_id', $kreditId)
                                         ->where('role_approver', 'Reviewer / Analis Senior')
                                         ->first();

        $dataKomite = [
            'kredit_id'        => $kreditId,
            'user_id'          => $userId,
            'role_approver'    => 'Reviewer / Analis Senior',
            'nama_approver'    => $namaApprover,
            'status_approval'  => 'Disetujui',
            'tanggal_approval' => date('Y-m-d'),
            'catatan_approval' => $catatan,
        ];

        if ($komiteExist) {
            $this->komiteModel->update($komiteExist['komite_id'], $dataKomite);
        } else {
            $this->komiteModel->insert($dataKomite);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Pengajuan ' . esc($kredit['nomor_aplikasi']) . ' (' . esc($kredit['nama_debitur']) . ') BERHASIL DISETUJUI oleh Reviewer!'
        ]);
    }

    /**
     * Menolak Pengajuan Kredit oleh Reviewer
     */
    public function tolak($kreditId = null)
    {
        if ($res = $this->cekAuthReviewer()) return $res;

        if (!$kreditId) {
            $kreditId = $this->request->getPost('kredit_id');
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        if ($lockResp = $this->guardLockedByCeoForReviewer($kredit)) {
            return $lockResp;
        }

        $alasan = trim($this->request->getPost('alasan') ?? $this->request->getPost('catatan') ?? '');
        if (empty($alasan)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Harap berikan alasan penolakan pengajuan kredit.']);
        }

        // 1. Update status di tabel kredit induk
        $this->kreditModel->update($kreditId, [
            'status_pengajuan' => 'Ditolak',
            'updated_at'       => date('Y-m-d H:i:s')
        ]);

        // 2. Catat keputusan di tabel komite
        $userId       = session()->get('user_id');
        $namaApprover = session()->get('nama_lengkap') ?: 'Reviewer / Analis Senior';

        $komiteExist = $this->komiteModel->where('kredit_id', $kreditId)
                                         ->where('role_approver', 'Reviewer / Analis Senior')
                                         ->first();

        $dataKomite = [
            'kredit_id'        => $kreditId,
            'user_id'          => $userId,
            'role_approver'    => 'Reviewer / Analis Senior',
            'nama_approver'    => $namaApprover,
            'status_approval'  => 'Ditolak',
            'tanggal_approval' => date('Y-m-d'),
            'catatan_approval' => $alasan,
        ];

        if ($komiteExist) {
            $this->komiteModel->update($komiteExist['komite_id'], $dataKomite);
        } else {
            $this->komiteModel->insert($dataKomite);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Pengajuan ' . esc($kredit['nomor_aplikasi']) . ' (' . esc($kredit['nama_debitur']) . ') telah DITOLAK.'
        ]);
    }

    /**
     * Ambil data hasil evaluasi AI untuk popup Review AI
     */
    public function detailAi($kreditId = null)
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir, silakan login ulang.']);
        }

        $userId = session()->get('user_id');
        $isReviewer = $this->isAuthorizedReviewer();

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        // Pengusul hanya dapat melihat hasil AI pengajuan miliknya
        if (!$isReviewer && $kredit['user_id'] != $userId) {
            return $this->response->setJSON(['status' => false, 'message' => 'Anda tidak memiliki hak akses untuk pengajuan ini.']);
        }

        $aiService = new \App\Services\GeminiAiService();
        $analisa = $aiService->evaluateAndPersistKredit((int)$kreditId, false, true);
        $eval5c  = $aiService->buildViewModel5C((int)$kreditId, $analisa);

        return $this->response->setJSON([
            'status'         => true,
            'nomor_aplikasi' => $kredit['nomor_aplikasi'],
            'nama_debitur'   => $kredit['nama_debitur'],
            'plafon'         => (float)($kredit['plafon_pengajuan'] ?? 0),
            'analisa'        => $analisa,
            'eval_5c'        => $eval5c,
        ]);
    }

    /**
     * Refresh / jalankan ulang analisa AI 5C sesuai prompt Superadmin pada data kredit terkini
     */
    public function refreshAi($kreditId = null)
    {
        if (!session()->get('logged_in')) {
            return $this->response->setStatusCode(401)->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir.']);
        }
        if (!$this->isAuthorizedReviewer()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Reviewer / CEO / Superadmin.']);
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        $aiService = new \App\Services\GeminiAiService();
        $analisa   = $aiService->evaluateAndPersistKredit((int)$kreditId, true, true);
        $eval5c    = $aiService->buildViewModel5C((int)$kreditId, $analisa);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Analisa AI 5C berhasil diperbarui sesuai prompt 5C Superadmin.',
            'analisa' => $analisa,
            'eval_5c' => $eval5c,
        ]);
    }

    /**
     * Ambil data hasil evaluasi & keputusan Reviewer / Komite
     */
    public function detailReview($kreditId = null)
    {
        if (!session()->get('logged_in')) {
            return $this->response->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir, silakan login ulang.']);
        }

        $userId = session()->get('user_id');
        $isReviewer = $this->isAuthorizedReviewer();

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data pengajuan kredit tidak ditemukan.']);
        }

        if (!$isReviewer && $kredit['user_id'] != $userId) {
            return $this->response->setJSON(['status' => false, 'message' => 'Anda tidak memiliki hak akses untuk pengajuan ini.']);
        }

        $komite = $this->komiteModel->where('kredit_id', $kreditId)
                                    ->orderBy('komite_id', 'DESC')
                                    ->first();

        return $this->response->setJSON([
            'status'           => true,
            'nomor_aplikasi'   => $kredit['nomor_aplikasi'],
            'nama_debitur'     => $kredit['nama_debitur'],
            'nama_usaha'       => $kredit['nama_usaha'] ?: ($kredit['jenis_debitur'] ?? 'Individu'),
            'plafon'           => (float)($kredit['plafon_pengajuan'] ?? 0),
            'status_pengajuan' => $kredit['status_pengajuan'] ?? 'Draft',
            'review'           => [
                'status_approval'  => $komite['status_approval'] ?? ($kredit['status_pengajuan'] ?? 'Menunggu Review'),
                'nama_approver'    => $komite['nama_approver'] ?? 'Belum ditentukan',
                'role_approver'    => $komite['role_approver'] ?? 'Reviewer / Komite Kredit',
                'tanggal_approval' => !empty($komite['tanggal_approval']) ? date('d M Y', strtotime($komite['tanggal_approval'])) : (!empty($komite['created_at']) ? date('d M Y', strtotime($komite['created_at'])) : '-'),
                'catatan_approval' => $komite['catatan_approval'] ?? ''
            ]
        ]);
    }

    /**
     * Tampilkan Surat Keputusan Kredit (SK Persetujuan / Penolakan)
     * Hanya tersedia setelah CEO menetapkan keputusan final.
     */
    public function suratKeputusan($kreditId = null)
    {
        if (!session()->get('logged_in')) {
            return view('ceo/surat_keputusan_error', [
                'title' => 'Sesi Berakhir',
                'kredit' => [],
                'pesan'  => 'Sesi login telah berakhir. Silakan login ulang dan coba lagi.',
            ]);
        }

        $kredit = $this->kreditModel->find($kreditId);
        if (!$kredit) {
            return view('ceo/surat_keputusan_error', [
                'title' => 'Data Tidak Ditemukan',
                'kredit' => [],
                'pesan'  => 'Data pengajuan kredit tidak ditemukan.',
            ]);
        }

        // Cek otorisasi: Izinkan Reviewer, CEO, Superadmin, atau Pengusul pemilik berkas
        $jabatanUser = strtolower(session()->get('jabatan') ?? '');
        $isStaffReviewerOrCeo = $this->isAuthorizedReviewer();
        $isOwnerPengusul = (!empty($kredit['user_id']) && $kredit['user_id'] == session()->get('user_id'));

        if (!$isStaffReviewerOrCeo && !$isOwnerPengusul) {
            return view('ceo/surat_keputusan_error', [
                'title' => 'Akses Ditolak',
                'kredit' => $kredit,
                'pesan'  => 'Akses ditolak: Anda tidak memiliki hak akses untuk melihat Surat Keputusan pengajuan ini.',
            ]);
        }

        // Pastikan ada keputusan CEO sebelum menampilkan surat
        $keputusanCeo = $this->getKeputusanCeo($kreditId);

        // Fallback: jika tidak ada record komite CEO tapi kredit sudah punya status final,
        // bangun data keputusan dari tabel kredit + reviewer terakhir
        $statusFinalList = ['Disetujui', 'Disetujui Bersyarat', 'Bersyarat', 'Ditolak', 'Revisi', 'Kembalikan untuk Revisi'];
        if (!$keputusanCeo && in_array($kredit['status_pengajuan'] ?? '', $statusFinalList)) {
            // Ambil reviewer terakhir untuk nama approver
            $reviewerTerakhir = $this->komiteModel->where('kredit_id', $kreditId)
                                                  ->orderBy('komite_id', 'DESC')
                                                  ->first();
            $namaApproverFallback = session()->get('nama_lengkap') ?: ($reviewerTerakhir['nama_approver'] ?? 'Direktur Utama / CEO');
            $keputusanCeo = [
                'komite_id'        => 0,
                'kredit_id'        => $kreditId,
                'user_id'          => session()->get('user_id') ?? 0,
                'role_approver'    => 'Direktur Utama / CEO',
                'nama_approver'    => $namaApproverFallback,
                'status_approval'  => $kredit['status_pengajuan'],
                'tanggal_approval' => $kredit['updated_at'] ?? date('Y-m-d'),
                'catatan_approval' => $reviewerTerakhir['catatan_approval'] ?? '',
            ];
        }

        if (!$keputusanCeo) {
            // Jangan redirect (menyebabkan iframe load halaman lain), tampilkan halaman error inline
            return view('ceo/surat_keputusan_error', [
                'title'  => 'Surat Keputusan Belum Tersedia',
                'kredit' => $kredit,
                'pesan'  => 'Keputusan CEO belum ditetapkan. Surat Keputusan belum dapat diterbitkan.',
            ]);
        }

        // Ambil data pendukung
        $agunanModel   = new \App\Models\AgunanModel();
        $keuanganModel = new \App\Models\KreditKeuanganDscModel();

        $agunan   = $agunanModel->where('kredit_id', $kreditId)->findAll();
        $keuangan = $keuanganModel->where('kredit_id', $kreditId)->first() ?? [];

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [
            'nama_aplikasi' => 'OTW Credit Engine & CAM',
            'nama_lembaga'  => 'PT BPR / Lembaga Pembiayaan',
            'logo_aplikasi' => ''
        ];

        // Ambil data user CEO untuk TTD digital
        $userModel = new \App\Models\UserModel();
        $ceoUser = null;
        if (!empty($keputusanCeo['user_id'])) {
            $ceoUser = $userModel->find($keputusanCeo['user_id']);
        }
        if (!$ceoUser) {
            $ceoUser = $userModel->groupStart()
                                     ->where('jabatan', 'CEO')
                                     ->orLike('jabatan', 'CEO')
                                     ->orLike('jabatan', 'Direktur')
                                 ->groupEnd()
                                 ->where('status', 1)
                                 ->first();
        }

        $data = [
            'title'             => 'Surat Keputusan Kredit – ' . esc($kredit['nomor_aplikasi']),
            'kredit'            => $kredit,
            'agunan'            => $agunan,
            'keuangan'          => $keuangan,
            'keputusan_ceo'     => $keputusanCeo,
            'pengaturan_sistem' => $pengaturanSistem,
            'ceo_user'          => $ceoUser,
        ];

        return view('ceo/surat_keputusan', $data);
    }
}
