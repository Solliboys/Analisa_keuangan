<?php

namespace App\Controllers;

use App\Models\KreditModel;
use App\Models\UserModel;
use App\Models\LogAktivitasModel;
use App\Models\SettingReferensiModel;

class Superadmin extends BaseController
{
    /**
     * Helper untuk memverifikasi hak akses Superadmin
     */
    protected function checkSuperadmin()
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth')->with('error', 'Silakan login terlebih dahulu');
        }

        $jabatan = strtolower(session()->get('jabatan') ?? '');
        if ($jabatan !== 'superadmin') {
            return redirect()->to('/dashboard')->with('error', 'Akses dibatasi hanya untuk Super Administrator');
        }

        return null;
    }

    /**
     * Helper untuk memverifikasi hak akses Superadmin atau CEO/Direksi (misal audit log)
     */
    protected function checkSuperadminOrCeo()
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth')->with('error', 'Silakan login terlebih dahulu');
        }

        $jabatan = strtolower(session()->get('jabatan') ?? '');
        if ($jabatan !== 'superadmin' && $jabatan !== 'ceo' && strpos($jabatan, 'direk') === false && strpos($jabatan, 'ceo') === false) {
            return redirect()->to('/dashboard')->with('error', 'Akses dibatasi hanya untuk Super Administrator & CEO/Direksi');
        }

        return null;
    }

    /**
     * Halaman index: arahkan ke Dashboard
     */
    public function index()
    {
        return redirect()->to('/dashboard');
    }

    /**
     * Menampilkan view superadmin/simulasi.php dengan data berkas kredit dari database
     */
    public function simulasi()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        // Pengajuan kredit hanya diperuntukkan bagi Staf Pengusul (AO)
        return redirect()->to('/dashboard')->with('info', 'Pengelolaan pengajuan kredit hanya diperuntukkan bagi Staf Pengusul (AO).');
    }

    /**
     * Menghapus data simulasi / berkas kredit (Asinkronus & Sinkronus)
     */
    public function hapusSimulasi($id = null)
    {
        $isAjax = $this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        if ($redirect = $this->checkSuperadmin()) {
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Akses ditolak atau sesi telah habis.']);
            }
            return $redirect;
        }

        $kreditModel = new \App\Models\KreditModel();
        $kredit = $kreditModel->find($id);

        if (!$kredit) {
            $msg = 'Berkas simulasi/pengajuan tidak ditemukan.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/simulasi')->with('error', $msg);
        }

        if ($lockMsg = $kreditModel->cekKunciHapusBerkas($kredit, session()->get('jabatan'))) {
            if ($isAjax) {
                return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $lockMsg]);
            }
            return redirect()->to('/superadmin/simulasi')->with('error', $lockMsg);
        }

        $nomorAplikasi = $kredit['nomor_aplikasi'] ?? ('ID #' . $id);
        if (!$kreditModel->hapusDenganRelasi((int)$id)) {
            $msg = 'Gagal menghapus berkas pengajuan beserta data SLIK terkait.';
            if ($isAjax) {
                return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/simulasi')->with('error', $msg);
        }

        // Catat Audit Trail Log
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

        $successMsg = 'Berkas simulasi kredit ' . esc($nomorAplikasi) . ' berhasil dihapus.';

        if ($isAjax) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg
            ]);
        }

        return redirect()->to('/superadmin/simulasi')->with('success', $successMsg);
    }

    /**
     * Menampilkan view superadmin/ai_5c.php
     */
    public function ai_5c()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $db = \Config\Database::connect();
        $this->ensurePengaturanSistemSchema($db);
        $pengaturanSistem = $db->table('pengaturan_sistem')->get()->getFirstRow('array') ?? [];
        $pengaturanAi = $db->table('pengaturan_ai')->where('id', 1)->get()->getRowArray() ?? [];

        $data = [
            'title'             => 'Konfigurasi Parameter Analisis 5C | OTW Kredit',
            'nama_lengkap'      => session()->get('nama_lengkap') ?? 'Super Administrator',
            'jabatan'           => session()->get('jabatan') ?? 'Superadmin',
            'active_menu'       => 'ai_5c',
            'pengaturan_sistem' => $pengaturanSistem,
            'pengaturan_ai'     => $pengaturanAi,
        ];

        return view('superadmin/ai_5c', $data);
    }

    /**
     * Simpan konfigurasi API, Model AI, Link Gateway, dan Prompt secara asinkron
     */
    public function simpanPengaturanAi()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $modelAi     = trim($this->request->getPost('model_ai') ?? '');
        $apiEndpoint = trim($this->request->getPost('api_endpoint') ?? '');
        $apiKey      = trim($this->request->getPost('api_key') ?? '');
        $pillar      = trim($this->request->getPost('pillar') ?? '');
        $prompt      = trim($this->request->getPost('prompt') ?? '');

        $db = \Config\Database::connect();

        $updateSistem = [];
        if (!empty($modelAi)) {
            $updateSistem['model_ai'] = $modelAi;
        }
        if (!empty($apiEndpoint)) {
            $updateSistem['api_endpoint'] = $apiEndpoint;
        }
        if (!empty($apiKey)) {
            $updateSistem['api_key'] = $apiKey;
        }
        if (!empty($updateSistem)) {
            $db->table('pengaturan_sistem')->where('id', 1)->update($updateSistem);
        }

        $updateAi = [];
        if (!empty($modelAi)) {
            $updateAi['model_ai'] = $modelAi;
        }
        if (!empty($apiKey)) {
            $updateAi['api_key'] = $apiKey;
        }

        if (!empty($pillar) && !empty($prompt)) {
            if (strlen(trim($prompt)) < 15) {
                $msg = 'Prompt analisis pilar 5C tidak boleh terlalu pendek (minimal 15 karakter).';
                if ($this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest') {
                    return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
                }
                return redirect()->to('/superadmin/ai_5c')->with('error', $msg);
            }
            $pKey = strtolower($pillar);
            $promptCol = ($pKey === 'reviewer') ? 'prompt_final' : 'prompt_' . $pKey;
            if (in_array($promptCol, ['prompt_character', 'prompt_capacity', 'prompt_capital', 'prompt_collateral', 'prompt_condition', 'prompt_final'])) {
                $updateAi[$promptCol] = trim($prompt);
            }
        }
        if (!empty($updateAi)) {
            $rawUserId   = session()->get('user_id') ?? session()->get('id');
            $validUserId = (is_numeric($rawUserId) && (int)$rawUserId > 0) ? (int)$rawUserId : null;
            if ($validUserId) {
                $userExists = $db->table('users')->where('id', $validUserId)->countAllResults() > 0;
                $updateAi['diubah_oleh'] = $userExists ? $validUserId : null;
            }
            $updateAi['updated_at'] = date('Y-m-d H:i:s');
            $db->table('pengaturan_ai')->where('id', 1)->update($updateAi);
        }

        // Ambil data sistem terkini untuk respons & log
        $currentSys = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        $activeModel = $currentSys['model_ai'] ?? 'gemini-3.6-flash';
        $activeGateway = $currentSys['api_endpoint'] ?? 'https://generativelanguage.googleapis.com/v1beta/models';

        // Catat Audit Trail Log
        LogAktivitasModel::catat(
            'Memperbarui konfigurasi AI 5C (' . ($pillar ? strtoupper($pillar) : 'Pipeline') . ')',
            'AI_ENGINE',
            'SUCCESS',
            [
                'model_ai'     => $activeModel,
                'api_endpoint' => $activeGateway,
                'pillar'       => $pillar ?: 'Global Directives'
            ]
        );

        if ($this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest') {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Konfigurasi prompt pilar ' . strtoupper($pillar ?: '5C') . ' berhasil disimpan ke sistem.',
                'model'   => $activeModel,
                'gateway' => $activeGateway
            ]);
        }

        return redirect()->to('/superadmin/ai_5c')->with('success', 'Konfigurasi model AI & gateway berhasil diperbarui');
    }

    /**
     * Tes koneksi API AI (Gemini / DeepSeek / OpenAI / Claude) secara langsung dari Pengaturan Superadmin
     */
    public function tesKoneksiAi()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Superadmin.']);
        }

        $modelAi     = trim((string)$this->request->getPost('model_ai'));
        $apiEndpoint = trim((string)$this->request->getPost('api_endpoint'));
        $apiKey      = trim((string)$this->request->getPost('api_key'));

        $aiService = new \App\Services\GeminiAiService();
        $res = $aiService->tesKoneksiAi($modelAi ?: null, $apiEndpoint, $apiKey ?: null);

        return $this->response->setJSON($res);
    }

    /**
     * Alias route review dari simulasi menuju ke modul AI 5C
     */
    public function review()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        return redirect()->to('/superadmin/ai_5c');
    }

    /**
     * Menampilkan view superadmin/manajemen_user.php
     */
    public function manajemen_user()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $userModel   = new UserModel();
        $daftarUsers = $userModel->orderBy('id', 'DESC')->findAll();

        $currentUserId = (int)(session()->get('user_id') ?? 0);

        // Prioritaskan Super Administrator di paling atas (No. 1)
        usort($daftarUsers, function ($a, $b) use ($currentUserId) {
            $isSuperA = (strtolower($a['jabatan'] ?? '') === 'superadmin' || strtolower($a['username'] ?? '') === 'superadmin' || (int)$a['id'] === $currentUserId);
            $isSuperB = (strtolower($b['jabatan'] ?? '') === 'superadmin' || strtolower($b['username'] ?? '') === 'superadmin' || (int)$b['id'] === $currentUserId);

            if ($isSuperA && !$isSuperB) return -1;
            if (!$isSuperA && $isSuperB) return 1;
            return (int)$b['id'] <=> (int)$a['id'];
        });

        $totalUsers    = count($daftarUsers);
        $totalAktif    = 0;
        $totalNonaktif = 0;

        foreach ($daftarUsers as $u) {
            if ((int)($u['status'] ?? 0) === 1) {
                $totalAktif++;
            } else {
                $totalNonaktif++;
            }
        }

        // Ambil antrean permintaan reset sandi & aktivasi akun yang masih PENDING
        $resetRequests      = $this->getPendingLogRequests('RESET_PASSWORD');
        $activationRequests = $this->getPendingLogRequests('AKTIVASI_AKUN');

        $data = [
            'title'               => 'Manajemen Pengguna & Akses | OTW Approved',
            'nama_lengkap'        => session()->get('nama_lengkap') ?? 'Super Administrator',
            'jabatan'             => session()->get('jabatan') ?? 'Superadmin',
            'daftar_users'        => $daftarUsers,
            'total_users'         => $totalUsers,
            'total_aktif'         => $totalAktif,
            'total_nonaktif'      => $totalNonaktif,
            'reset_requests'      => $resetRequests,
            'activation_requests' => $activationRequests,
            'active_menu'         => 'users',
        ];

        return view('superadmin/manajemen_user', $data);
    }

    /**
     * Ambil & normalisasi daftar permintaan log PENDING berdasarkan modul (RESET_PASSWORD / AKTIVASI_AKUN).
     */
    private function getPendingLogRequests(string $modul = 'RESET_PASSWORD'): array
    {
        try {
            $db = \Config\Database::connect();
            $rows = $db->table('log_aktivitas')
                ->where('modul', $modul)
                ->where('status', 'PENDING')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->getResultArray() ?? [];

            if (empty($rows)) {
                return [];
            }

            $userIds = [];
            $parsed = [];
            foreach ($rows as $req) {
                $rawDetail = !empty($req['detail']) ? $req['detail'] : ($req['detail_json'] ?? '');
                $meta = is_string($rawDetail) && $rawDetail !== '' ? (json_decode($rawDetail, true) ?: []) : [];
                $uid = (int) ($req['user_id'] ?? ($meta['user_id'] ?? 0));
                if ($uid > 0) {
                    $userIds[$uid] = $uid;
                }
                $parsed[] = ['row' => $req, 'meta' => $meta, 'uid' => $uid];
            }

            $usersById = [];
            if (!empty($userIds)) {
                $userRows = $db->table('users')
                    ->select('id, username, nama_lengkap, email, status, deleted_at')
                    ->whereIn('id', array_values($userIds))
                    ->get()
                    ->getResultArray() ?? [];
                foreach ($userRows as $u) {
                    $usersById[(int) $u['id']] = $u;
                }
            }

            $seenUids = [];
            $result = [];
            foreach ($parsed as $item) {
                $req = $item['row'];
                $meta = $item['meta'];
                $uid = $item['uid'];
                if ($uid > 0 && isset($seenUids[$uid])) {
                    continue;
                }
                $dbUser = $uid > 0 ? ($usersById[$uid] ?? null) : null;
                if ($dbUser && !empty($dbUser['deleted_at'])) {
                    continue;
                }
                if ($modul === 'AKTIVASI_AKUN' && $dbUser && (int) ($dbUser['status'] ?? 0) === 1) {
                    continue;
                }
                if ($uid > 0) {
                    $seenUids[$uid] = true;
                }
                $createdAt = (string) ($req['created_at'] ?? '');

                $alasan = trim((string) ($meta['alasan'] ?? ''));
                if ($alasan === '' && !empty($req['aktivitas']) && preg_match('/Alasan:\s*(.+)$/u', (string) $req['aktivitas'], $m)) {
                    $alasan = trim($m[1]);
                }

                $result[] = [
                    'log_id'               => (int) ($req['id'] ?? 0),
                    'user_id'              => $uid,
                    'username'             => (string) ($meta['username'] ?? ($dbUser['username'] ?? ($req['nama_user'] ?? '-'))),
                    'nama_lengkap'         => (string) ($meta['nama_lengkap'] ?? ($dbUser['nama_lengkap'] ?? ($req['nama_user'] ?? '-'))),
                    'email'                => (string) ($meta['email'] ?? ($dbUser['email'] ?? '-')),
                    'alasan'               => $alasan,
                    'created_at'           => $createdAt,
                    'created_at_formatted' => $createdAt !== '' ? date('d M Y H:i', strtotime($createdAt)) : '-',
                ];
            }

            return $result;
        } catch (\Throwable $e) {
            log_message('warning', 'getPendingLogRequests error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Endpoint polling real-time daftar permintaan reset sandi & aktivasi akun untuk Superadmin
     */
    public function resetRequestsLive()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => 'Akses ditolak.'
            ]);
        }

        $requests           = $this->getPendingLogRequests('RESET_PASSWORD');
        $activationRequests = $this->getPendingLogRequests('AKTIVASI_AKUN');

        return $this->response->setJSON([
            'status'              => true,
            'count'               => count($requests),
            'requests'            => $requests,
            'activation_count'    => count($activationRequests),
            'activation_requests' => $activationRequests,
        ]);
    }

    /**
     * Setujui permintaan aktivasi kembali akun nonaktif dan tandai antrean selesai
     */
    public function approveActivation($userId = null)
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
        }

        $userModel = new UserModel();
        $user = $userModel->find($userId);
        if (!$user) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Pengguna tidak ditemukan atau sudah dihapus.']);
        }

        $userModel->update($userId, [
            'status'     => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        try {
            $db = \Config\Database::connect();
            $db->table('log_aktivitas')
                ->where('modul', 'AKTIVASI_AKUN')
                ->where('status', 'PENDING')
                ->where('user_id', (int) $userId)
                ->update(['status' => 'RESOLVED']);

            LogAktivitasModel::catat(
                'Superadmin mengaktifkan kembali akun @' . $user['username'] . ' (' . $user['nama_lengkap'] . ')',
                'AKTIVASI_AKUN',
                'SUCCESS',
                ['target_user_id' => (int) $userId, 'username' => $user['username']]
            );
            if (function_exists('cache')) {
                cache()->delete('demo_accounts_sig_v1');
            }
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'status'       => 'success',
            'user_id'      => (int) $userId,
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'new_status'   => 1,
            'counts'       => $this->getUserCounts(),
            'message'      => 'Akun @' . $user['username'] . ' berhasil diaktifkan kembali dan dapat login sekarang.'
        ]);
    }

    /**
     * Reset kata sandi user ke sandi default (otw12345) dan tandai permintaan selesai
     */
    public function resetPasswordDefault($userId = null)
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
        }

        $userModel = new UserModel();
        $user = $userModel->find($userId);
        if (!$user) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Pengguna tidak ditemukan.']);
        }

        $defaultPass = 'otw12345';
        $userModel->update($userId, [
            'password'   => password_hash($defaultPass, PASSWORD_BCRYPT, ['cost' => 10]),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        try {
            $db = \Config\Database::connect();
            $db->table('log_aktivitas')
                ->where('modul', 'RESET_PASSWORD')
                ->where('status', 'PENDING')
                ->where('user_id', (int) $userId)
                ->update(['status' => 'RESOLVED']);

            LogAktivitasModel::catat(
                'Superadmin mereset kata sandi akun @' . $user['username'] . ' (' . $user['nama_lengkap'] . ') ke sandi default',
                'RESET_PASSWORD',
                'SUCCESS',
                ['target_user_id' => (int) $userId, 'username' => $user['username']]
            );
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'status'           => 'success',
            'username'         => $user['username'],
            'nama_lengkap'     => $user['nama_lengkap'],
            'email'            => $user['email'] ?? '-',
            'default_password' => $defaultPass,
            'message'          => 'Kata sandi akun @' . $user['username'] . ' berhasil direset ke sandi default.'
        ]);
    }

    /**
     * Helper untuk menghitung total, aktif, dan nonaktif user
     */
    private function getUserCounts()
    {
        $userModel = new UserModel();
        $all = $userModel->findAll();
        $total = count($all);
        $aktif = 0;
        $nonaktif = 0;
        foreach ($all as $u) {
            if ((int)($u['status'] ?? 0) === 1) {
                $aktif++;
            } else {
                $nonaktif++;
            }
        }
        return ['total' => $total, 'aktif' => $aktif, 'nonaktif' => $nonaktif];
    }

    /**
     * Menyimpan Pengguna Baru yang disesuaikan dengan Profil Akun (Asinkronus & Sinkronus)
     */
    public function simpanUser()
    {
        $isAjax = $this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        if ($redirect = $this->checkSuperadmin()) {
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Akses ditolak atau sesi habis.']);
            }
            return $redirect;
        }

        $userModel = new UserModel();

        $namaLengkap = trim($this->request->getPost('nama_lengkap') ?? '');
        $username    = trim($this->request->getPost('username') ?? '');
        $email       = trim($this->request->getPost('email') ?? '');
        $nomorHp     = trim($this->request->getPost('nomor_hp') ?? '');
        $jabatan     = trim($this->request->getPost('jabatan') ?? 'Pengusul');
        $password    = $this->request->getPost('password');
        $status      = (int)($this->request->getPost('status') ?? 1);

        // Validasi field wajib
        if (empty($namaLengkap) || empty($username) || empty($password)) {
            $msg = 'Nama lengkap, username, dan kata sandi wajib diisi.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        // Validasi password minimal 8 karakter & berkarakter
        if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $msg = 'Password wajib minimal 8 karakter dan berkarakter (kombinasi huruf besar A-Z, kecil a-z, angka 0-9, dan simbol khusus).';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        // Cek duplikasi username
        $existing = $userModel->where('username', $username)->first();
        if ($existing) {
            $msg = 'Username @' . esc($username) . ' sudah digunakan. Silakan gunakan username lain.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        // Handle upload foto profil jika diunggah
        $fotoPath = '';
        $fotoFile = $this->request->getFile('foto_file');
        if ($fotoFile && $fotoFile->isValid() && !$fotoFile->hasMoved()) {
            $ext = strtolower($fotoFile->getClientExtension() ?: $fotoFile->guessExtension() ?: '');
            $mime = $fotoFile->getMimeType();
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || strpos((string)$mime, 'image/') !== 0 || $fotoFile->getSize() > 5 * 1024 * 1024) {
                $errMsg = 'Format foto profil harus berupa gambar (JPG/PNG/WEBP) maksimal 5 MB.';
                if ($isAjax) {
                    return $this->response->setJSON(['status' => 'error', 'message' => $errMsg]);
                }
                return redirect()->to('/superadmin/manajemen_user')->with('error', $errMsg);
            }

            $uploadFolder = FCPATH . 'uploads/profil/';
            if (!is_dir($uploadFolder)) {
                mkdir($uploadFolder, 0777, true);
            }
            $newName = $fotoFile->getRandomName();
            $fotoFile->move($uploadFolder, $newName);
            $fullFotoPath = $uploadFolder . $newName;

            // Kompresi otomatis foto profil pengguna (maks 500x500 px, kualitas 80%)
            \App\Libraries\ImageCompressor::compress($fullFotoPath, 500, 500, 80);

            $fotoPath = 'uploads/profil/' . $newName;
        }

        $dataInsert = [
            'nama_lengkap'   => $namaLengkap,
            'username'       => $username,
            'email'          => $email,
            'nomor_hp'       => $nomorHp,
            'jabatan'        => $jabatan,
            'foto'           => $fotoPath,
            'password'       => password_hash($password, PASSWORD_DEFAULT),
            'status'         => ($status === 1) ? 1 : 0,
            'created_at'     => date('Y-m-d H:i:s'),
            'updated_at'     => date('Y-m-d H:i:s')
        ];

        $insertId = $userModel->insert($dataInsert);

        // Catat Audit Trail Log
        LogAktivitasModel::catat(
            'Menambahkan pengguna baru: ' . $namaLengkap . ' (@' . $username . ')',
            'USER_MANAGEMENT',
            'SUCCESS',
            [
                'new_user_id' => $insertId,
                'username'    => $username,
                'jabatan'     => $jabatan,
                'status'      => $status === 1 ? 'Aktif' : 'Non-aktif'
            ]
        );

        $successMsg = 'Pengguna baru "' . esc($namaLengkap) . '" (@' . esc($username) . ') berhasil ditambahkan dengan status ' . ($status === 1 ? 'Aktif' : 'Tidak Aktif') . '.';

        if ($isAjax) {
            $avatarUrl = !empty($fotoPath) 
                ? base_url($fotoPath) 
                : avatar_data_uri($namaLengkap, '#2563eb');

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg,
                'user'    => [
                    'id'           => $insertId,
                    'nama_lengkap' => $namaLengkap,
                    'username'     => $username,
                    'email'        => $email,
                    'nomor_hp'     => $nomorHp,
                    'jabatan'      => $jabatan,
                    'foto'         => $fotoPath,
                    'avatar_url'   => $avatarUrl,
                    'status'       => $status,
                    'created_at'   => date('d M Y')
                ],
                'counts'  => $this->getUserCounts()
            ]);
        }

        return redirect()->to('/superadmin/manajemen_user')->with('success', $successMsg);
    }

    /**
     * Mengubah status aktif / tidak aktif pengguna (Asinkronus & Sinkronus)
     */
    public function toggleStatusUser($id)
    {
        $isAjax = $this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        if ($redirect = $this->checkSuperadmin()) {
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
            }
            return $redirect;
        }

        $currentUserId = session()->get('user_id');
        if ((int)$id === (int)$currentUserId) {
            $msg = 'Anda tidak dapat mengubah status akun Anda sendiri.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        $userModel = new UserModel();
        $user = $userModel->find($id);

        if (!$user) {
            $msg = 'Pengguna tidak ditemukan.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        $newStatus = ((int)($user['status'] ?? 0) === 1) ? 0 : 1;
        $userModel->update($id, [
            'status'     => $newStatus,
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        $statusText = ($newStatus === 1) ? 'diaktifkan' : 'dinonaktifkan';
        $successMsg = 'Akun pengguna "' . esc($user['nama_lengkap']) . '" telah ' . $statusText . '.';

        if ($isAjax) {
            return $this->response->setJSON([
                'status'     => 'success',
                'message'    => $successMsg,
                'new_status' => $newStatus,
                'counts'     => $this->getUserCounts()
            ]);
        }

        return redirect()->to('/superadmin/manajemen_user')->with('success', $successMsg);
    }

    /**
     * Menghapus pengguna dari sistem (Asinkronus & Sinkronus)
     */
    public function hapusUser($id)
    {
        $isAjax = $this->request->isAJAX() || $this->request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        if ($redirect = $this->checkSuperadmin()) {
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
            }
            return $redirect;
        }

        $currentUserId = session()->get('user_id');
        if ((int)$id === (int)$currentUserId) {
            $msg = 'Anda tidak dapat menghapus akun Anda sendiri.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        $userModel = new UserModel();
        $user = $userModel->find($id);

        if (!$user) {
            $msg = 'Pengguna tidak ditemukan.';
            if ($isAjax) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to('/superadmin/manajemen_user')->with('error', $msg);
        }

        // Nonaktifkan status (0) dan jalankan soft delete (deleted_at terisi, data tidak hilang dari database)
        $userModel->update($id, ['status' => 0]);
        $userModel->delete($id);

        // Catat Audit Trail Log
        LogAktivitasModel::catat(
            'Menghapus akun pengguna: ' . ($user['nama_lengkap'] ?? '-') . ' (@' . ($user['username'] ?? '-') . ')',
            'USER_MANAGEMENT',
            'WARNING',
            [
                'deleted_user_id' => $id,
                'username'        => $user['username'] ?? '',
                'jabatan'         => $user['jabatan'] ?? ''
            ]
        );

        $successMsg = 'Pengguna "' . esc($user['nama_lengkap']) . '" (@' . esc($user['username']) . ') berhasil dihapus dari sistem.';

        if ($isAjax) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg,
                'counts'  => $this->getUserCounts()
            ]);
        }

        return redirect()->to('/superadmin/manajemen_user')->with('success', $successMsg);
    }

    /**
     * Menampilkan halaman Pengaturan Sistem & Konfigurasi Lembaga
     */
    public function pengaturan()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $db = \Config\Database::connect();
        $this->ensurePengaturanSistemSchema($db);
        $maintenanceService = new \App\Services\MaintenanceService();
        $cronConfig         = $maintenanceService->getCronConfig($db);
        $cronBackups        = $maintenanceService->listBackups();

        $pengaturanSistem = $db->table('pengaturan_sistem')->get()->getFirstRow('array') ?? [];
        $pengaturanAi = $db->table('pengaturan_ai')->where('id', 1)->get()->getRowArray() ?? [];

        $data = [
            'title'             => 'Pengaturan Sistem & Konfigurasi Lembaga | OTW Kredit',
            'nama_lengkap'      => session()->get('nama_lengkap') ?? 'Super Administrator',
            'jabatan'           => session()->get('jabatan') ?? 'Superadmin',
            'active_menu'       => 'pengaturan',
            'pengaturan_sistem' => $pengaturanSistem,
            'pengaturan_ai'     => $pengaturanAi,
            'cron_config'       => $cronConfig,
            'cron_backups'      => $cronBackups,
        ];

        return view('superadmin/pengaturan', $data);
    }

    /**
     * Toggle status fitur Petugas SLIK (Aktif / Nonaktif) via AJAX oleh Superadmin
     */
    public function togglePetugasSlik()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Superadmin.']);
        }

        $db = \Config\Database::connect();
        $pengaturan = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        
        $currentAktif = (int)($pengaturan['petugas_slik_aktif'] ?? (($pengaturan['ijin_pengusul_isi_slik'] ?? 1) == 0 ? 1 : 0));
        $newAktif = ($currentAktif === 1) ? 0 : 1;
        $ijinPengusul = ($newAktif === 1) ? 0 : 1;

        $db->table('pengaturan_sistem')->where('id', 1)->update([
            'petugas_slik_aktif'     => $newAktif,
            'ijin_pengusul_isi_slik' => $ijinPengusul,
            'updated_at'             => date('Y-m-d H:i:s')
        ]);

        $statusText = ($newAktif === 1) ? 'DIAKTIFKAN (Mode Standar / SOP Ketat)' : 'DINONAKTIFKAN (Mode Fleksibel / Single AO)';

        // Catat Log Aktivitas
        LogAktivitasModel::catat(
            'Mengubah alur verifikasi SLIK OJK menjadi: ' . $statusText,
            'PENGATURAN',
            'SUCCESS',
            [
                'petugas_slik_aktif'     => $newAktif,
                'ijin_pengusul_isi_slik' => $ijinPengusul
            ]
        );

        return $this->response->setJSON([
            'status'             => true,
            'is_active'          => $newAktif,
            'petugas_slik_aktif' => $newAktif,
            'ijin_pengusul_isi_slik' => $ijinPengusul,
            'message'            => 'Fitur Petugas SLIK berhasil ' . $statusText
        ]);
    }

    /**
     * Toggle status fitur individual (Feature Flag) via AJAX oleh Superadmin
     */
    public function toggleFeatureFlag()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Superadmin.']);
        }

        $feature = trim($this->request->getPost('feature') ?? '');
        $value   = $this->request->getPost('value');

        $allowedFeatures = [
            'fitur_ai_aktif',
            'fitur_badan_usaha_aktif',
            'mode_approval_komite',
            'fitur_disbursement_aktif',
            'mode_strict_dokumen'
        ];

        if (!in_array($feature, $allowedFeatures)) {
            return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => 'Fitur tidak dikenali.']);
        }

        $db = \Config\Database::connect();
        $pengaturan = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];

        if ($feature === 'mode_approval_komite') {
            $newVal = in_array($value, ['cepat', 'bertingkat']) ? $value : (($pengaturan['mode_approval_komite'] ?? 'cepat') === 'cepat' ? 'bertingkat' : 'cepat');
            $statusText = ($newVal === 'bertingkat') ? 'Mode Bertingkat (Hierarki Reviewer lalu CEO)' : 'Mode Cepat (Siapa cepat Reviewer/CEO)';
        } else {
            if ($value !== null && $value !== '') {
                $newVal = (int)$value === 1 ? 1 : 0;
            } else {
                $currentVal = (int)($pengaturan[$feature] ?? 1);
                $newVal = ($currentVal === 1) ? 0 : 1;
            }
            $statusText = ($newVal === 1) ? 'DIAKTIFKAN' : 'DINONAKTIFKAN';
        }

        $db->table('pengaturan_sistem')->where('id', 1)->update([
            $feature     => $newVal,
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        // Catat Log Aktivitas
        LogAktivitasModel::catat(
            "Mengubah switch fitur [{$feature}] menjadi: {$statusText}",
            'PENGATURAN',
            'SUCCESS',
            [
                'feature'   => $feature,
                'new_value' => $newVal
            ]
        );

        return $this->response->setJSON([
            'status'     => true,
            'feature'    => $feature,
            'new_value'  => $newVal,
            'status_text'=> $statusText,
            'message'    => "Fitur {$feature} berhasil {$statusText}."
        ]);
    }

    /**
     * Backup database lengkap (struktur + data) ke file .sql, lalu diunduh langsung oleh Superadmin.
     * Salinan juga disimpan di writable/backups/ agar ada arsip di server.
     */
    public function backupDatabase()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        @set_time_limit(0);
        $db     = \Config\Database::connect();
        $tables = $db->listTables();

        $sql  = "-- OTW Credit Engine - Backup Database\n";
        $sql .= "-- Dibuat: " . date('Y-m-d H:i:s') . " oleh " . (session()->get('nama_lengkap') ?? '-') . "\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n";

        foreach ($tables as $table) {
            $create = $db->query('SHOW CREATE TABLE `' . $table . '`')->getRowArray();
            $createSql = $create['Create Table'] ?? array_values($create)[1] ?? '';
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n\n";

            $rows = $db->table($table)->get()->getResultArray();
            foreach (array_chunk($rows, 200) as $chunk) {
                $cols = '`' . implode('`,`', array_keys($chunk[0])) . '`';
                $vals = [];
                foreach ($chunk as $row) {
                    $vals[] = '(' . implode(',', array_map(
                        static fn($v) => $v === null ? 'NULL' : $db->escape((string) $v),
                        array_values($row)
                    )) . ')';
                }
                $sql .= "INSERT INTO `{$table}` ({$cols}) VALUES\n" . implode(",\n", $vals) . ";\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        $filename = 'backup_otw_' . date('Ymd_His') . '.sql';
        $dir      = WRITEPATH . 'backups/';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir . $filename, $sql);

        LogAktivitasModel::catat(
            'Mengunduh backup database: ' . $filename,
            'PENGATURAN',
            'SUCCESS',
            ['file' => $filename, 'jumlah_tabel' => count($tables)]
        );

        return $this->response->download($dir . $filename, null)->setFileName($filename);
    }

    /**
     * Backup folder uploads (dokumen, bukti, foto) dalam satu file ZIP untuk disalin ke flashdisk.
     */
    public function backupBerkas()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        if (!class_exists('ZipArchive')) {
            return redirect()->to('/superadmin/pengaturan')->with('error', 'Ekstensi PHP ZipArchive belum aktif di server.');
        }

        @set_time_limit(0);
        $src = FCPATH . 'uploads';
        if (!is_dir($src)) {
            return redirect()->to('/superadmin/pengaturan')->with('error', 'Folder uploads belum ada / belum ada berkas.');
        }

        $dir = WRITEPATH . 'backups/';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $filename = 'backup_berkas_' . date('Ymd_His') . '.zip';
        $zipPath  = $dir . $filename;

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return redirect()->to('/superadmin/pengaturan')->with('error', 'Gagal membuat file ZIP backup.');
        }

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $zip->addFile($file->getPathname(), 'uploads/' . substr($file->getPathname(), strlen($src) + 1));
            }
        }
        $zip->close();

        LogAktivitasModel::catat('Mengunduh backup berkas upload: ' . $filename, 'PENGATURAN', 'SUCCESS', ['file' => $filename]);

        return $this->response->download($zipPath, null)->setFileName($filename);
    }

    /**
     * Menampilkan tabel aktivitas log sistem (Hanya Bisa Download dan Lihat Detail)
     */
    public function log()
    {
        if ($redirect = $this->checkSuperadminOrCeo()) {
            return $redirect;
        }

        $logModel     = new LogAktivitasModel();
        $search       = trim((string) ($this->request->getGet('q') ?? ''));
        $filterModul  = trim((string) ($this->request->getGet('modul') ?? ''));
        $filterStatus = trim((string) ($this->request->getGet('status') ?? ''));
        $page         = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage      = 10;

        $result = $logModel->getPaginatedLogs([
            'q'      => $search,
            'modul'  => $filterModul,
            'status' => $filterStatus,
        ], $page, $perPage);

        $pengaturanSistem = [];
        try {
            $db               = \Config\Database::connect();
            $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        } catch (\Throwable $e) {
            log_message('warning', 'Pengaturan sistem gagal dimuat di halaman log: ' . $e->getMessage());
        }

        $data = [
            'title'             => 'Log Aktivitas & Audit Trail Sistem | ' . ($pengaturanSistem['nama_aplikasi'] ?? 'OTW Kredit'),
            'nama_lengkap'      => session()->get('nama_lengkap') ?? 'Super Administrator',
            'jabatan'           => session()->get('jabatan') ?? 'Superadmin',
            'active_menu'       => 'log',
            'pengaturan_sistem' => $pengaturanSistem,
            'logs'              => $result['logs'],
            'total_filtered'    => $result['total_filtered'],
            'current_page'      => $result['page'],
            'per_page'          => $result['per_page'],
            'total_pages'       => $result['total_pages'],
            'total_logs'        => $result['stats']['total'],
            'today_logs'        => $result['stats']['today'],
            'warning_logs'      => $result['stats']['warning'],
            'success_logs'      => $result['stats']['success'],
            'daftar_modul'      => $result['daftar_modul'],
            'filter_q'          => $search,
            'filter_modul'      => $filterModul,
            'filter_status'     => $filterStatus,
        ];

        return view('superadmin/log', $data);
    }

    /**
     * Download/Ekspor tabel aktivitas log ke format CSV yang kompatibel dengan Excel (UTF-8 BOM)
     */
    public function downloadLog()
    {
        if ($redirect = $this->checkSuperadminOrCeo()) {
            return $redirect;
        }

        $logModel = new LogAktivitasModel();
        $logModel->streamCsvExport([
            'q'      => trim((string) ($this->request->getGet('q') ?? '')),
            'modul'  => trim((string) ($this->request->getGet('modul') ?? '')),
            'status' => trim((string) ($this->request->getGet('status') ?? '')),
        ]);
    }

    /**
     * Mengambil detail satu record log untuk tampilan modal Lihat Detail (Asinkronus / AJAX)
     */
    public function detailLog($id)
    {
        if ($redirect = $this->checkSuperadminOrCeo()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
        }

        $logModel = new LogAktivitasModel();
        $detail   = $logModel->getLogDetailWithRelated($id, 5);

        if (!$detail) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Data log tidak ditemukan.']);
        }

        return $this->response->setJSON([
            'status'       => 'success',
            'data'         => $detail['log'],
            'related_logs' => $detail['related_logs'],
        ]);
    }

    /**
     * Halaman Setting Referensi Sistem
     */
    public function referensi()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $referensiModel = new SettingReferensiModel();
        
        // Ambil filter jenis dari query param jika ada
        $filterJenis = trim($this->request->getGet('jenis_referensi') ?? '');
        
        $builder = $referensiModel->orderBy('jenis_referensi', 'ASC')
                                   ->orderBy('urutan', 'ASC')
                                   ->orderBy('id', 'ASC');

        if (!empty($filterJenis) && $filterJenis !== 'Semua Jenis') {
            $builder->where('jenis_referensi', $filterJenis);
        }

        $daftarReferensi = $builder->findAll();
        
        // Ambil seluruh distinct jenis referensi untuk filter dan dropdown modal
        $rawJenis = $referensiModel->getDistinctJenis();
        $daftarJenis = array_map(function($item) {
            return $item['jenis_referensi'];
        }, $rawJenis);

        // Metadata nama lengkap, kategori hak akses, dan deskripsi sesuai struktur form input saat ini
        $mapJenisMetadata = [
            // Kategori 1: Formulir Dinamis (Bebas Tambah / Edit / Hapus)
            'kre_jaminan' => [
                'label'     => 'Jenis Jaminan / Agunan Kredit',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan jenis agunan pada Tab 1 & Tab 4 (SHM, SHGB, BPKB Mobil, BPKB Motor, Deposito, dll.)',
            ],
            'kre_tujuan' => [
                'label'     => 'Tujuan Pembiayaan Kredit',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan tujuan penggunaan kredit pada Tab 1 (Modal Kerja, Investasi, Konsumsi/Multiguna, Take Over)',
            ],
            'kre_jns' => [
                'label'     => 'Tipe Aplikasi Kredit',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan permohonan pada Tab 1 (Fasilitas Baru, Perpanjangan, Top Up, Restrukturisasi)',
            ],
            'kre_skema' => [
                'label'     => 'Skema Pembayaran / Angsuran',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan skema angsuran pada Tab 1 (Installment, Balloon Payment, Grace Period, Step Up)',
            ],
            'bu_bentuk' => [
                'label'     => 'Bentuk Legalitas Badan Usaha',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan legalitas perusahaan pada Tab 2 Badan Usaha (PT, CV, Koperasi, Yayasan, Firma, dll.)',
            ],
            'dom_status' => [
                'label'     => 'Status Kepemilikan Tempat Usaha / Domisili',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan status kepemilikan kantor / tempat tinggal pada Tab 2 (Milik Sendiri, Sewa, HGB, dll.)',
            ],
            'disb_biaya' => [
                'label'     => 'Komponen Biaya Pencairan (Disbursement)',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Rincian komponen potongan biaya pencairan pada Tab 11 (Provisi, Admin, Agent Fee, Asuransi, dll.)',
            ],
            'slik_keterkaitan' => [
                'label'     => 'Keterkaitan Subjek Permohonan SLIK',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan relasi subjek pada Tab 6 SLIK (Pemohon, Pasangan, Penjamin, Pengurus, Pemegang Saham, dll.)',
            ],
            'kre_lampberkas' => [
                'label'     => 'Kategori Dokumen Persyaratan',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Kategori upload dokumen pada Tab 5 Berkas Persyaratan (Identitas, Agunan, Rekening Koran, Legalitas, dll.)',
            ],
            'kre_referral' => [
                'label'     => 'Sumber Referral / Saluran Pemasaran',
                'kategori'  => 'fleksibel',
                'deskripsi' => 'Pilihan asal perolehan nasabah pada formulir (Direct, Broker, Agen Properti, Karyawan, dll.)',
            ],

            // Kategori 2: Data Inti Sistem & Regulasi (Terkunci - Hanya Edit Keterangan / Warna, Tidak Boleh Dihapus)
            'jns_entitas' => [
                'label'     => 'Jenis Entitas Debitur [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Entitas dasar aplikasi: Perorangan (I) & Badan Usaha (B). Terkunci untuk menjaga logika alur.',
            ],
            'kre_sts' => [
                'label'     => 'Status Alur Pengajuan Kredit [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Status siklus hidup kredit (Draft, Diajukan, Disetujui, Ditolak). Terkunci sistem.',
            ],
            'kre_kepkomite' => [
                'label'     => 'Keputusan Komite & Reviewer [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Hasil sidang komite (Disetujui, Disetujui Bersyarat, Ditolak, Revisi ke AO, Pending). Terkunci sistem.',
            ],
            'slik_hsl' => [
                'label'     => 'Hasil Kolektibilitas SLIK OJK [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Standar regulasi OJK Kolektibilitas 1 s/d 5 (Lancar s/d Macet). Terkunci sistem.',
            ],
            'target_kategori' => [
                'label'     => 'Kategori Prinsip Analisa 5C [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Pilar analisa 5C: Character, Capacity, Capital, Collateral, Condition. Terkunci sistem.',
            ],
            'target_kode' => [
                'label'     => 'Parameter Batasan Rasio (DSC / LTV) [Sistem]',
                'kategori'  => 'sistem',
                'deskripsi' => 'Batas ambang parameter rasio kelayakan keuangan (DSC min, LTV max, Tenor max). Terkunci sistem.',
            ],
        ];

        // Pastikan seluruh jenis referensi standar selalu terdaftar
        foreach (array_keys($mapJenisMetadata) as $sj) {
            if (!in_array($sj, $daftarJenis)) {
                $daftarJenis[] = $sj;
            }
        }
        sort($daftarJenis);

        $db = \Config\Database::connect();
        $pengaturanSistem = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];

        return view('superadmin/referensi', [
            'title'             => 'Setting Referensi | OTW Kredit',
            'active_menu'       => 'referensi',
            'daftar_referensi'  => $daftarReferensi,
            'daftar_jenis'      => $daftarJenis,
            'map_metadata'      => $mapJenisMetadata,
            'selected_jenis'    => $filterJenis,
            'pengaturan_sistem' => $pengaturanSistem,
            'nama_lengkap'      => session()->get('nama_lengkap'),
            'jabatan'           => session()->get('jabatan')
        ]);
    }

    /**
     * Simpan Tambah Referensi Baru
     */
    public function simpanReferensi()
    {
        if ($redirect = $this->checkSuperadmin()) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi login telah habis.']);
            }
            return $redirect;
        }

        $jenisReferensi       = trim($this->request->getPost('jenis_referensi') ?? '');
        $keteranganReferensi  = trim($this->request->getPost('keterangan_referensi') ?? '');
        $tipeReferensi        = trim($this->request->getPost('tipe_referensi') ?? '');
        $colorReferensi       = trim($this->request->getPost('color_referensi') ?? 'primary');

        if (empty($jenisReferensi) || empty($keteranganReferensi)) {
            $msg = 'Jenis Referensi dan Keterangan Referensi wajib diisi.';
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->back()->withInput()->with('error', $msg);
        }

        $referensiModel = new SettingReferensiModel();

        // Hitung urutan terakhir untuk jenis ini
        $last = $referensiModel->where('jenis_referensi', $jenisReferensi)
                               ->orderBy('urutan', 'DESC')
                               ->first();
        $nextUrutan = ($last && isset($last['urutan'])) ? ((int)$last['urutan'] + 1) : 1;

        $insertData = [
            'jenis_referensi'      => $jenisReferensi,
            'keterangan_referensi' => $keteranganReferensi,
            'tipe_referensi'       => $tipeReferensi,
            'color_referensi'      => !empty($colorReferensi) ? $colorReferensi : 'primary',
            'urutan'               => $nextUrutan,
            'is_active'            => 1
        ];

        $insertedId = $referensiModel->insert($insertData);

        // Catat Audit Trail
        LogAktivitasModel::catat(
            'Menambahkan referensi baru: ' . $jenisReferensi . ' - ' . $keteranganReferensi,
            'SISTEM',
            'INFO',
            [
                'id'                   => $insertedId,
                'jenis_referensi'      => $jenisReferensi,
                'keterangan_referensi' => $keteranganReferensi,
                'tipe_referensi'       => $tipeReferensi,
                'color_referensi'      => $colorReferensi
            ]
        );

        $successMsg = 'Referensi berhasil ditambahkan.';
        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg,
                'data'    => array_merge(['id' => $insertedId], $insertData)
            ]);
        }

        return redirect()->to(base_url('superadmin/referensi'))->with('success', $successMsg);
    }

    /**
     * Update Data Referensi
     */
    public function updateReferensi($id)
    {
        if ($redirect = $this->checkSuperadmin()) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi login telah habis.']);
            }
            return $redirect;
        }

        $referensiModel = new SettingReferensiModel();
        $ref = $referensiModel->find($id);

        if (!$ref) {
            $msg = 'Data referensi tidak ditemukan.';
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to(base_url('superadmin/referensi'))->with('error', $msg);
        }

        $jenisReferensi       = trim($this->request->getPost('jenis_referensi') ?? '');
        $keteranganReferensi  = trim($this->request->getPost('keterangan_referensi') ?? '');
        $tipeReferensi        = trim($this->request->getPost('tipe_referensi') ?? '');
        $colorReferensi       = trim($this->request->getPost('color_referensi') ?? 'primary');

        if (empty($jenisReferensi) || empty($keteranganReferensi)) {
            $msg = 'Jenis Referensi dan Keterangan Referensi wajib diisi.';
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->back()->withInput()->with('error', $msg);
        }

        $updateData = [
            'jenis_referensi'      => $jenisReferensi,
            'keterangan_referensi' => $keteranganReferensi,
            'tipe_referensi'       => $tipeReferensi,
            'color_referensi'      => !empty($colorReferensi) ? $colorReferensi : 'primary',
        ];

        $referensiModel->update($id, $updateData);

        // Catat Audit Trail
        LogAktivitasModel::catat(
            'Mengubah referensi ID #' . $id . ': ' . $jenisReferensi . ' - ' . $keteranganReferensi,
            'SISTEM',
            'INFO',
            [
                'id'       => $id,
                'sebelum'  => $ref,
                'sesudah'  => $updateData
            ]
        );

        $successMsg = 'Referensi berhasil diperbarui.';
        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg
            ]);
        }

        return redirect()->to(base_url('superadmin/referensi'))->with('success', $successMsg);
    }

    /**
     * Hapus Referensi
     */
    public function hapusReferensi($id)
    {
        if ($redirect = $this->checkSuperadmin()) {
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi login telah habis.']);
            }
            return $redirect;
        }

        $referensiModel = new SettingReferensiModel();
        $ref = $referensiModel->find($id);

        if (!$ref) {
            $msg = 'Data referensi tidak ditemukan.';
            if ($this->request->isAJAX()) {
                return $this->response->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to(base_url('superadmin/referensi'))->with('error', $msg);
        }

        // Cek apakah data bawaan sistem yang terkunci
        if (!empty($ref['is_locked']) && (int)$ref['is_locked'] === 1) {
            $msg = 'Data referensi ini adalah bawaan sistem inti dan tidak boleh dihapus agar alur aplikasi tidak terganggu.';
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => $msg]);
            }
            return redirect()->to(base_url('superadmin/referensi'))->with('error', $msg);
        }

        $referensiModel->delete($id);

        // Catat Audit Trail
        LogAktivitasModel::catat(
            'Menghapus referensi: ' . ($ref['jenis_referensi'] ?? '') . ' - ' . ($ref['keterangan_referensi'] ?? ''),
            'SISTEM',
            'WARNING',
            $ref
        );

        $successMsg = 'Referensi berhasil dihapus.';
        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $successMsg
            ]);
        }

        return redirect()->to(base_url('superadmin/referensi'))->with('success', $successMsg);
    }

    /**
     * Ambil detail data referensi dalam format JSON untuk modal Edit
     */
    public function getReferensiDetail($id)
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Akses ditolak.']);
        }

        $referensiModel = new SettingReferensiModel();
        $ref = $referensiModel->find($id);

        if (!$ref) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Data tidak ditemukan.']);
        }

        return $this->response->setJSON([
            'status' => 'success',
            'data'   => $ref
        ]);
    }

    /**
     * Simpan konfigurasi Cron Job Auto-Backup oleh Superadmin
     */
    public function simpanPengaturanCron()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Superadmin.']);
        }

        $db = \Config\Database::connect();
        $service = new \App\Services\MaintenanceService();
        $service->ensureCronSchema($db);

        $aktif   = ((int)$this->request->getPost('cron_backup_aktif') === 1) ? 1 : 0;
        $retensi = max(1, min(365, (int)($this->request->getPost('cron_retensi_hari') ?? 30)));

        $db->table('pengaturan_sistem')->where('id', 1)->update([
            'cron_backup_aktif' => $aktif,
            'cron_retensi_hari' => $retensi,
        ]);

        try {
            LogAktivitasModel::catat(
                'Superadmin mengubah pengaturan Cron Auto-Backup (Aktif: ' . ($aktif ? 'YA' : 'TIDAK') . ', Retensi: ' . $retensi . ' hari)',
                'CRON_MAINTENANCE',
                'INFO',
                ['cron_backup_aktif' => $aktif, 'cron_retensi_hari' => $retensi],
                (int)session()->get('user_id'),
                session()->get('nama_lengkap') ?? 'Superadmin',
                'Superadmin'
            );
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Pengaturan Cron Job berhasil disimpan.',
            'aktif'   => $aktif,
            'retensi' => $retensi,
        ]);
    }

    /**
     * Jalankan tugas Cron Maintenance (Auto-Backup + Rotasi + Bersih Chunk) secara langsung oleh Superadmin
     */
    public function jalankanCron()
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses khusus Superadmin.']);
        }

        $service = new \App\Services\MaintenanceService();
        $cfg     = $service->getCronConfig();
        $res     = $service->runMaintenance((int)$cfg['retensi'], 86400, 'Manual Superadmin (Cron Test)');

        return $this->response->setJSON([
            'status'         => $res['status'],
            'message'        => $res['status']
                ? 'Maintenance selesai! Backup: ' . $res['backup_file'] . ' (' . $res['rotated_count'] . ' backup lama dihapus, ' . $res['cleaned_chunks'] . ' chunk sampah dibersihkan).'
                : ('Gagal membuat auto-backup: ' . ($res['backup_error'] ?? 'Unknown error')),
            'backup_file'    => $res['backup_file'],
            'rotated_count'  => $res['rotated_count'],
            'cleaned_chunks' => $res['cleaned_chunks'],
            'backups'        => $service->listBackups(),
        ]);
    }

    /**
     * Unduh file hasil auto-backup .sql dari writable/backups/
     */
    public function unduhAutoBackup($filename = '')
    {
        if ($redirect = $this->checkSuperadmin()) {
            return $redirect;
        }

        $service  = new \App\Services\MaintenanceService();
        $fullPath = $service->resolveBackupFile((string)$filename);
        if (!$fullPath) {
            return redirect()->to(base_url('superadmin/pengaturan'))->with('error', 'File auto-backup tidak ditemukan.');
        }

        return $this->response->download($fullPath, null)->setFileName(basename($fullPath));
    }
}
