<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\Models\LogAktivitasModel;

class Auth extends BaseController
{
    public function index()
    {
        // Redirect jika sudah login agar user aktif tidak tertahan di halaman login
        if (session()->get('logged_in')) {
            return redirect()->to('/dashboard');
        }

        $this->ensureDemoAccounts();

        return view('auth/login', $this->getPengaturanSistem());
    }

    /**
     * Bersihkan seluruh atribut autentikasi pada session aktif
     */
    private function clearAuthSession(): void
    {
        session()->remove([
            'user_id',
            'username',
            'nama_lengkap',
            'email',
            'nomor_hp',
            'foto',
            'jabatan',
            'logged_in',
        ]);
    }

    /**
     * Pastikan seluruh akun operasional utama (1 Superadmin, 1 CEO, 1 Petugas SLIK, 4 Pengusul, 4 Reviewer) selalu aktif & siap pakai
     */
    private function ensureDemoAccounts(): void
    {
        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('users')) return;

            $defaultUsers = [
                // 1 Super Administrator
                'superadmin' => [
                    'pass'     => 'admin123',
                    'nama'     => 'Super Administrator Sistem',
                    'jabatan'  => 'Superadmin',
                    'email'    => 'admin@otwkredit.id',
                    'nomor_hp' => '081234567890'
                ],
                // 1 Direktur Utama / CEO
                'ceo' => [
                    'pass'     => 'ceo123',
                    'nama'     => 'Dr. H. Hendra Wijaya, S.E., M.M.',
                    'jabatan'  => 'CEO',
                    'email'    => 'ceo@otwkredit.id',
                    'nomor_hp' => '081122334455'
                ],
                // 1 Petugas Verifikasi SLIK OJK
                'slik' => [
                    'pass'     => 'slik123',
                    'nama'     => 'Ahmad Fauzi, S.Kom.',
                    'jabatan'  => 'Petugas SLIK',
                    'email'    => 'slik@otwkredit.id',
                    'nomor_hp' => '081399887766'
                ],
                // 4 Staff Pengusul Kredit (Account Officer)
                'pengusul' => [
                    'pass'     => 'pengusul123',
                    'nama'     => 'Budi Pratama, S.E.',
                    'jabatan'  => 'Pengusul',
                    'email'    => 'budi.pratama@otwkredit.id',
                    'nomor_hp' => '081211112221'
                ],
                'pengusul2' => [
                    'pass'     => 'pengusul123',
                    'nama'     => 'Siti Rahmawati, S.E.',
                    'jabatan'  => 'Pengusul',
                    'email'    => 'siti.rahmawati@otwkredit.id',
                    'nomor_hp' => '081211112222'
                ],
                'pengusul3' => [
                    'pass'     => 'pengusul123',
                    'nama'     => 'Dedi Kurniawan, S.E.',
                    'jabatan'  => 'Pengusul',
                    'email'    => 'dedi.kurniawan@otwkredit.id',
                    'nomor_hp' => '081211112223'
                ],
                'pengusul4' => [
                    'pass'     => 'pengusul123',
                    'nama'     => 'Maya Anggraini, S.M.',
                    'jabatan'  => 'Pengusul',
                    'email'    => 'maya.anggraini@otwkredit.id',
                    'nomor_hp' => '081211112224'
                ],
                // 4 Senior Credit Reviewer & Risk Analyst
                'reviewer' => [
                    'pass'     => 'reviewer123',
                    'nama'     => 'Rian Hidayat, S.E., CRA',
                    'jabatan'  => 'Reviewer',
                    'email'    => 'rian.hidayat@otwkredit.id',
                    'nomor_hp' => '081322223331'
                ],
                'reviewer2' => [
                    'pass'     => 'reviewer123',
                    'nama'     => 'Ratna Kusuma Dewi, S.E., CRP',
                    'jabatan'  => 'Reviewer',
                    'email'    => 'ratna.kusuma@otwkredit.id',
                    'nomor_hp' => '081322223332'
                ],
                'reviewer3' => [
                    'pass'     => 'reviewer123',
                    'nama'     => 'Agus Setiawan, M.M., CRA',
                    'jabatan'  => 'Reviewer',
                    'email'    => 'agus.setiawan@otwkredit.id',
                    'nomor_hp' => '081322223333'
                ],
                'reviewer4' => [
                    'pass'     => 'reviewer123',
                    'nama'     => 'Dewi Lestari, S.E., Ak.',
                    'jabatan'  => 'Reviewer',
                    'email'    => 'dewi.lestari@otwkredit.id',
                    'nomor_hp' => '081322223334'
                ],
            ];

            $builder      = $db->table('users');
            $hasDeletedAt = $db->fieldExists('deleted_at', 'users');
            $hasEmail     = $db->fieldExists('email', 'users');
            $hasHp        = $db->fieldExists('nomor_hp', 'users');

            // Ambil seluruh akun demo sekaligus dalam 1 query dan skip bcrypt jika signature DB masih identik
            $rows = $builder->whereIn('username', array_keys($defaultUsers))->get()->getResultArray();
            $existingByUsername = [];
            foreach ($rows as $r) {
                $existingByUsername[$r['username']] = $r;
            }

            $sigPayload = [];
            foreach ($defaultUsers as $uname => $meta) {
                $u = $existingByUsername[$uname] ?? null;
                $sigPayload[$uname] = $u ? [
                    (int) ($u['status'] ?? 0),
                    $u['deleted_at'] ?? null,
                    $u['password'] ?? '',
                    $u['nama_lengkap'] ?? '',
                    $u['email'] ?? '',
                    $u['nomor_hp'] ?? '',
                ] : null;
            }
            $currentSig = md5((string) json_encode($sigPayload));
            if (function_exists('cache') && cache('demo_accounts_sig_v1') === $currentSig) {
                return;
            }

            $mutated = false;
            foreach ($defaultUsers as $uname => $meta) {
                $user = $existingByUsername[$uname] ?? null;
                if (!$user) {
                    $ins = [
                        'username'     => $uname,
                        'password'     => password_hash($meta['pass'], PASSWORD_DEFAULT),
                        'nama_lengkap' => $meta['nama'],
                        'jabatan'      => $meta['jabatan'],
                        'status'       => 1,
                        'created_at'   => date('Y-m-d H:i:s'),
                        'updated_at'   => date('Y-m-d H:i:s'),
                    ];
                    if ($hasEmail && !empty($meta['email'])) $ins['email'] = $meta['email'];
                    if ($hasHp && !empty($meta['nomor_hp']))  $ins['nomor_hp'] = $meta['nomor_hp'];
                    if ($hasDeletedAt) $ins['deleted_at'] = null;
                    $db->table('users')->insert($ins);
                    $mutated = true;
                } else {
                    // Hormati keputusan Superadmin: akun yang dinonaktifkan/dihapus tidak boleh diaktifkan atau dipulihkan paksa
                    if (($hasDeletedAt && !empty($user['deleted_at'])) || (int) ($user['status'] ?? 0) !== 1) {
                        continue;
                    }

                    $upd = [];
                    if ($hasEmail && (empty($user['email']) || $user['email'] === 'info@instansi.id') && !empty($meta['email'])) {
                        $upd['email'] = $meta['email'];
                    }
                    if ($hasHp && empty($user['nomor_hp']) && !empty($meta['nomor_hp'])) {
                        $upd['nomor_hp'] = $meta['nomor_hp'];
                    }
                    // Jika nama masih berupa placeholder generic lama, perbarui dengan nama profesional lengkap
                    if (!empty($meta['nama']) && in_array($user['nama_lengkap'], [
                        'Staff Pengusul Kredit', 'Senior Credit Reviewer', 'Direktur Utama / CEO', 'Petugas Verifikasi SLIK'
                    ], true)) {
                        $upd['nama_lengkap'] = $meta['nama'];
                    }
                    // Pastikan password cocok
                    if (!password_verify($meta['pass'], $user['password']) && !hash_equals((string)$user['password'], $meta['pass'])) {
                        $upd['password'] = password_hash($meta['pass'], PASSWORD_DEFAULT);
                    }
                    if (!empty($upd)) {
                        $db->table('users')->where('id', $user['id'])->update($upd);
                        $mutated = true;
                    }
                }
            }

            if (function_exists('cache')) {
                if ($mutated) {
                    $rowsAfter = $db->table('users')->whereIn('username', array_keys($defaultUsers))->get()->getResultArray();
                    $byU = [];
                    foreach ($rowsAfter as $r) {
                        $byU[$r['username']] = $r;
                    }
                    $sigAfter = [];
                    foreach ($defaultUsers as $uname => $meta) {
                        $u = $byU[$uname] ?? null;
                        $sigAfter[$uname] = $u ? [
                            (int) ($u['status'] ?? 0),
                            $u['deleted_at'] ?? null,
                            $u['password'] ?? '',
                            $u['nama_lengkap'] ?? '',
                            $u['email'] ?? '',
                            $u['nomor_hp'] ?? '',
                        ] : null;
                    }
                    $currentSig = md5((string) json_encode($sigAfter));
                }
                cache()->save('demo_accounts_sig_v1', $currentSig, 3600);
            }
        } catch (\Throwable $e) {
            // Abaikan agar tidak menghambat aliran login utama
        }
    }

    /**
     * Ambil pengaturan sistem dari DB (dipanggil di controller, bukan di view)
     */
    private function getPengaturanSistem(): array
    {
        try {
            $pengaturan = \Config\Database::connect()
                ->table('pengaturan_sistem')
                ->where('id', 1)
                ->get()
                ->getRowArray() ?? [];
        } catch (\Throwable $e) {
            $pengaturan = [];
        }
        return ['pengaturan_sistem' => $pengaturan];
    }

    public function process()
    {
        $this->ensureDemoAccounts();

        $userModel = new UserModel();
        $username = trim((string) ($this->request->getPost('username') ?? ''));
        $password = (string) ($this->request->getPost('password') ?? '');

        // Proteksi brute-force berbasis server (IP + username, maks 10 percobaan per 5 menit)
        $throttler = \Config\Services::throttler();
        $ipAddress = (string) $this->request->getIPAddress();
        $throttleKey = 'login_' . md5($ipAddress . '|' . strtolower($username));
        $ipThrottleKey = 'login_ip_' . md5($ipAddress);

        try {
            if (!$throttler->check($throttleKey, 10, 300) || !$throttler->check($ipThrottleKey, 30, 300)) {
                $sisaMenit = max(1, (int) ceil(max(1, $throttler->getTokenTime()) / 60));
                return redirect()->to('/auth')->withInput()->with('error', "Terlalu banyak percobaan login gagal. Coba lagi dalam {$sisaMenit} menit.");
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Auth throttler unavailable: ' . $e->getMessage());
        }

        // Cari user termasuk yang di-soft delete (data tidak hilang dari database)
        $user = $userModel->withDeleted()->where('username', $username)->first();

        // Jika user tidak terdaftar sama sekali atau sudah dihapus (deleted_at terisi)
        if (!$user || !empty($user['deleted_at'])) {
            try {
                LogAktivitasModel::catat(
                    'Percobaan login ditolak (' . ($user ? 'akun telah dihapus' : 'username tidak ditemukan') . '): ' . $username,
                    'AUTH',
                    'WARNING',
                    ['username' => $username]
                );
            } catch (\Throwable $e) {}

            return redirect()->to('/auth')->withInput()->with('error', 'Username atau kata sandi salah.');
        }

        // Verifikasi password yang aman (auto-hash plaintext legacy)
        $passwordValid = false;
        if ($password !== '' && password_verify($password, (string) $user['password'])) {
            $passwordValid = true;
            if (password_needs_rehash($user['password'], PASSWORD_BCRYPT, ['cost' => 10])) {
                $userModel->update($user['id'], ['password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10])]);
            }
        } elseif ($password !== '' && (string) $user['password'] !== '' && hash_equals((string) $user['password'], $password)) {
            // Akun legacy plaintext — cocokkan lalu langsung upgrade ke bcrypt hash
            $passwordValid = true;
            $userModel->update($user['id'], ['password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10])]);
        }

        if ($passwordValid) {
            if ($user['status'] == 1) {
                // Reset throttle & regenerasi ID sesi (cegah Session Fixation)
                try {
                    $throttler->remove($throttleKey);
                    $throttler->remove($ipThrottleKey);
                } catch (\Throwable $e) {}
                session()->regenerate(true);

                $sessionData = [
                    'user_id'      => $user['id'],
                    'username'     => $user['username'],
                    'nama_lengkap' => $user['nama_lengkap'],
                    'email'        => $user['email'] ?? '',
                    'nomor_hp'     => $user['nomor_hp'] ?? '',
                    'foto'         => $user['foto'] ?? '',
                    'jabatan'      => $user['jabatan'],
                    'logged_in'    => true,
                ];
                session()->set($sessionData);

                // Update terakhir login
                $userModel->update($user['id'], [
                    'terakhir_login' => date('Y-m-d H:i:s')
                ]);

                // Catat ke log aktivitas sistem
                try {
                    LogAktivitasModel::catat(
                        'Pengguna @' . $user['username'] . ' (' . $user['nama_lengkap'] . ') berhasil login sebagai ' . $user['jabatan'],
                        'AUTH',
                        'SUCCESS',
                        ['username' => $user['username'], 'jabatan' => $user['jabatan']],
                        (int)$user['id'],
                        $user['nama_lengkap'],
                        $user['jabatan']
                    );
                } catch (\Throwable $e) {}

                return redirect()->to('/dashboard');
            } else {
                // Status 0/2: Tidak Aktif / Dinonaktifkan / Belum Disetujui
                try {
                    LogAktivitasModel::catat(
                        'Login ditolak: Akun @' . $user['username'] . ' berstatus TIDAK AKTIF / Belum Disetujui',
                        'AUTH',
                        'WARNING',
                        ['username' => $user['username']]
                    );
                } catch (\Throwable $e) {}

                $this->clearAuthSession();
                session()->set('inactive_req_user_id', (int) $user['id']);
                session()->setFlashdata('inactive_account', [
                    'username'     => (string) $user['username'],
                    'nama_lengkap' => (string) ($user['nama_lengkap'] ?? $user['username']),
                    'email'        => (string) ($user['email'] ?? ''),
                ]);
                session()->setFlashdata('error', '⛔ Akun Anda (@' . $user['username'] . ') berstatus TIDAK AKTIF atau belum disetujui oleh administrator.');
                return redirect()->to('/auth')->withInput();
            }
        } else {
            try {
                LogAktivitasModel::catat(
                    'Percobaan login gagal (password salah) untuk username: ' . $username,
                    'AUTH',
                    'WARNING',
                    ['username' => $username]
                );
            } catch (\Throwable $e) {}

            return redirect()->to('/auth')->withInput()->with('error', 'Username atau kata sandi salah.');
        }
    }

    public function register()
    {
        // Jika membuka halaman registrasi, bersihkan sesi login sebelumnya agar murni sebagai pendaftar baru
        $this->clearAuthSession();

        return view('auth/register');
    }

    public function registerProcess()
    {
        // Pastikan tidak ada sesi login yang aktif
        $this->clearAuthSession();

        $userModel = new UserModel();

        $username    = trim($this->request->getPost('username') ?? '');
        $password    = (string) ($this->request->getPost('password') ?? '');
        $konfirmasi  = (string) ($this->request->getPost('konfirmasi_password') ?? '');
        $namaLengkap = trim($this->request->getPost('nama_lengkap') ?? '');
        $email       = trim($this->request->getPost('email') ?? '');
        $nomorHp     = trim($this->request->getPost('nomor_hp') ?? '');

        if (empty($username) || empty($password) || empty($namaLengkap)) {
            session()->setFlashdata('error', 'Mohon lengkapi seluruh kolom wajib.');
            return redirect()->back()->withInput();
        }

        // Validasi password minimal 8 karakter dan berkarakter (huruf besar, kecil, angka, simbol)
        if (strlen($password) < 8) {
            session()->setFlashdata('error', 'Password wajib memiliki panjang minimal 8 karakter.');
            return redirect()->back()->withInput();
        }

        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^a-zA-Z0-9]/', $password)) {
            session()->setFlashdata('error', 'Keamanan Password: Wajib mengandung kombinasi huruf besar (A-Z), huruf kecil (a-z), angka (0-9), dan simbol khusus (!@#$%^&* dll).');
            return redirect()->back()->withInput();
        }

        if ($password !== $konfirmasi) {
            session()->setFlashdata('error', 'Konfirmasi password tidak cocok.');
            return redirect()->back()->withInput();
        }

        // Cek username unik termasuk akun yang di-soft delete karena indeks username DB bersifat UNIQUE
        $existing = $userModel->withDeleted()->where('username', $username)->first();
        if ($existing) {
            session()->setFlashdata('error', 'Username "' . $username . '" sudah digunakan. Silakan gunakan username lain.');
            return redirect()->back()->withInput();
        }

        // Simpan pendaftaran dengan status = 0 (Menunggu Approval)
        $userModel->insert([
            'username'     => $username,
            'password'     => password_hash($password, PASSWORD_DEFAULT),
            'nama_lengkap' => $namaLengkap,
            'email'        => $email,
            'nomor_hp'     => $nomorHp,
            'jabatan'      => 'Pengusul',
            'status'       => 0 // 0: Menunggu persetujuan Superadmin
        ]);

        // Pastikan sesi login tetap bersih
        $this->clearAuthSession();

        session()->setFlashdata('success', 'Pendaftaran akun Pengusul atas nama "' . $namaLengkap . '" (@' . $username . ') BERHASIL! Status akun Anda adalah MENUNGGU PERSETUJUAN (PENDING). Harap menunggu Super Administrator menyetujui akun Anda sebelum login.');
        return redirect()->to('/auth');
    }

    public function logout()
    {
        $uId   = session()->get('user_id');
        $uName = session()->get('nama_lengkap') ?? session()->get('username');
        $uRole = session()->get('jabatan');
        if ($uName) {
            try {
                LogAktivitasModel::catat(
                    'Pengguna ' . $uName . ' keluar (logout) dari sistem',
                    'AUTH',
                    'INFO',
                    null,
                    $uId ? (int)$uId : null,
                    $uName,
                    $uRole
                );
            } catch (\Throwable $e) {}
        }

        session()->destroy();
        return redirect()->to('/login');
    }

    private function isPublicEndpointThrottled(string $prefix, int $limit = 5, int $seconds = 300): bool
    {
        $throttler = \Config\Services::throttler();
        $key = $prefix . '_' . md5((string) $this->request->getIPAddress());
        try {
            return !$throttler->check($key, $limit, $seconds);
        } catch (\Throwable $e) {
            log_message('warning', 'Public auth throttler unavailable: ' . $e->getMessage());
            return false;
        }
    }

    private function enqueuePendingAdminRequest(array $user, string $modul, string $aktivitas, array $extraDetail = []): void
    {
        $db = \Config\Database::connect();
        $detail = array_merge([
            'user_id'      => (int) $user['id'],
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'email'        => trim((string) ($user['email'] ?? '')),
            'jabatan'      => $user['jabatan'] ?? 'Pengusul',
        ], $extraDetail);

        $existingRow = $db->table('log_aktivitas')
            ->where('modul', $modul)
            ->where('status', 'PENDING')
            ->where('user_id', (int) $user['id'])
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if (!$existingRow) {
            LogAktivitasModel::catat(
                mb_substr($aktivitas, 0, 255),
                $modul,
                'PENDING',
                $detail,
                (int) $user['id'],
                $user['nama_lengkap'],
                $user['jabatan'] ?? 'Pengusul'
            );
        } else {
            $db->table('log_aktivitas')
                ->where('id', (int) $existingRow['id'])
                ->update([
                    'aktivitas'  => mb_substr($aktivitas, 0, 255),
                    'detail'     => json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
        }
    }

    /**
     * Pengajuan Reset Kata Sandi oleh User -> masuk ke antrean Superadmin (Manajemen User)
     */
    public function requestResetPassword()
    {
        if ($this->isPublicEndpointThrottled('reset_pw', 5, 300)) {
            return $this->response->setStatusCode(429)->setJSON([
                'status'  => false,
                'message' => 'Terlalu banyak permintaan reset kata sandi. Silakan coba lagi dalam beberapa menit.'
            ]);
        }

        $username = trim((string) ($this->request->getPost('username') ?? ''));
        $email    = trim((string) ($this->request->getPost('email') ?? ''));

        if ($username === '' || $email === '') {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Username dan Email terdaftar wajib diisi.'
            ]);
        }

        $userModel = new UserModel();
        $user = $userModel->where('username', $username)->first();
        $registeredEmail = $user ? trim((string) ($user['email'] ?? '')) : '';

        if (!$user || $registeredEmail === '' || strcasecmp($registeredEmail, $email) !== 0) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Username atau email tidak cocok dengan data akun terdaftar. Hubungi Admin IT bila email belum terdaftar.'
            ]);
        }

        try {
            $this->enqueuePendingAdminRequest(
                $user,
                'RESET_PASSWORD',
                'Permintaan reset kata sandi dari @' . $user['username'] . ' (' . $user['nama_lengkap'] . ') — Email: ' . $registeredEmail,
                ['email' => $registeredEmail]
            );
        } catch (\Throwable $e) {
            log_message('error', 'requestResetPassword error: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => false,
                'message' => 'Gagal mencatat permintaan reset. Silakan coba lagi nanti.'
            ]);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Permintaan reset kata sandi telah dikirim ke Superadmin. Setelah diproses, sandi default akan dikembalikan kepada Anda.'
        ]);
    }

    /**
     * Pengajuan Aktivasi Kembali Akun Nonaktif -> masuk ke antrean Superadmin (Manajemen User)
     */
    public function requestActivation()
    {
        if ($this->isPublicEndpointThrottled('activate_req', 5, 300)) {
            return $this->response->setStatusCode(429)->setJSON([
                'status'  => false,
                'message' => 'Terlalu banyak permintaan aktivasi. Silakan coba lagi dalam beberapa menit.'
            ]);
        }

        $username = trim((string) ($this->request->getPost('username') ?? ''));
        $email    = trim((string) ($this->request->getPost('email') ?? ''));
        $alasan   = trim((string) ($this->request->getPost('alasan') ?? ''));

        if ($username === '') {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Username wajib diisi.'
            ]);
        }

        $userModel = new UserModel();
        $user = $userModel->where('username', $username)->first();
        if (!$user) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Akun tidak ditemukan atau sudah dihapus.'
            ]);
        }

        if ((int) ($user['status'] ?? 0) === 1) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Akun Anda sudah aktif. Silakan login kembali.'
            ]);
        }

        $verifiedSessionUid = (int) (session()->get('inactive_req_user_id') ?? 0);
        $registeredEmail = trim((string) ($user['email'] ?? ''));
        $emailMatches = ($email !== '' && $registeredEmail !== '' && strcasecmp($registeredEmail, $email) === 0);

        if ($verifiedSessionUid !== (int) $user['id'] && !$emailMatches) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Silakan verifikasi login terlebih dahulu atau masukkan email terdaftar yang sesuai.'
            ]);
        }

        try {
            $ket = $alasan !== '' ? ' — Alasan: ' . $alasan : '';
            $this->enqueuePendingAdminRequest(
                $user,
                'AKTIVASI_AKUN',
                'Permintaan aktivasi kembali akun @' . $user['username'] . ' (' . $user['nama_lengkap'] . ')' . $ket,
                ['alasan' => $alasan]
            );
            session()->remove('inactive_req_user_id');
        } catch (\Throwable $e) {
            log_message('error', 'requestActivation error: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => false,
                'message' => 'Gagal mencatat permintaan aktivasi. Silakan coba lagi nanti.'
            ]);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Permintaan aktivasi akun telah dikirim ke Superadmin. Silakan tunggu persetujuan sebelum login kembali.'
        ]);
    }
}
