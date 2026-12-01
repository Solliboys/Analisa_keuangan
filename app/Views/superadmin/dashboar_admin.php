<?php
/**
 * @var string $title
 * @var string $nama_lengkap
 * @var string $jabatan
 * @var int $total_pengajuan
 * @var float $total_plafon
 * @var int $total_pending
 * @var int $total_approved
 * @var int $total_rejected
 * @var int $total_users
 * @var int $users_pending
 * @var array $antrean_pengajuan
 * @var array $daftar_users
 * @var array $recent_logs
 * @var array $pengaturan_sistem
 * @var array $pengaturan_ai
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Executive Command Dashboard') ?></title>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('css/tailwind.min.css?v=' . (@filemtime(FCPATH . 'css/tailwind.min.css') ?: 1)) ?>">
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/otw-portal.css?v=' . (@filemtime(FCPATH . 'css/otw-portal.css') ?: 1)) ?>">
    <style>.font-mono-code { font-family: 'JetBrains Mono', monospace; }</style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased min-h-screen flex flex-col">

    <!-- Include Sidebar Navbar dari app/Views/navbar.php -->
    <?= $this->include('navbar', [
        'active_menu'  => 'dashboard',
        'nama_lengkap' => $nama_lengkap ?? session()->get('nama_lengkap') ?? 'Super Administrator',
        'jabatan'      => $jabatan ?? session()->get('jabatan') ?? 'Superadmin'
    ]) ?>

    <!-- MAIN WRAPPER (Full Width dengan offset sidebar md:pl-64) -->
    <div class="md:pl-64 flex flex-col min-h-screen w-full min-w-0 overflow-x-hidden">

        <!-- Mobile Header Bar Responsif -->
        <header class="md:hidden bg-white border-b border-slate-200 px-3.5 sm:px-4 py-2.5 sm:py-3 flex items-center justify-between gap-4 sm:gap-6 sticky top-0 z-20 w-full min-w-0">
            <div class="flex items-center gap-2.5 min-w-0 flex-1 mr-2 sm:mr-3">
                <button type="button" onclick="toggleSidebar()" class="p-1.5 sm:p-2 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 shrink-0 cursor-pointer" aria-label="Toggle Sidebar">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="flex items-center gap-2 min-w-0 flex-1 pr-1.5 sm:pr-2">
                    <?php 
                        $cfgHeader = !empty($pengaturan_sistem) ? $pengaturan_sistem : (\Config\Database::connect()->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? []);
                        $appHeaderLogo = !empty($cfgHeader['logo_aplikasi']) ? $cfgHeader['logo_aplikasi'] : '';
                        $appHeaderName = !empty($cfgHeader['nama_aplikasi']) ? $cfgHeader['nama_aplikasi'] : 'OTW Kredit';
                    ?>
                    <?php if (!empty($appHeaderLogo)): ?>
                        <img src="<?= base_url($appHeaderLogo) ?>" class="w-6 h-6 object-contain rounded shrink-0" alt="Logo">
                    <?php endif; ?>
                    <span class="font-bold text-slate-900 text-xs sm:text-sm truncate whitespace-nowrap min-w-0 block"><?= esc($appHeaderName) ?></span>
                </div>
            </div>
            <div class="flex items-center shrink-0">
                <a href="<?= base_url('auth/logout') ?>" class="text-xs text-rose-600 font-semibold px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 transition shrink-0 whitespace-nowrap">
                    Logout
                </a>
            </div>
        </header>

        <!-- Desktop Topbar Breadcrumb (Full Width) -->
        <div class="bg-white border-b border-slate-200/80 px-6 lg:px-8 py-3.5 hidden md:flex items-center justify-between sticky top-0 z-20 w-full">
            <div class="flex items-center gap-2.5">
                <span class="text-xs font-bold text-slate-900 uppercase tracking-wider">Super Administrator</span>
                <span class="text-slate-300">/</span>
                <span class="text-xs font-semibold text-blue-600 bg-blue-50 px-2.5 py-1 rounded-md">Executive Dashboard</span>
            </div>
            <div class="flex items-center gap-2.5 text-xs">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px]">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Engine Online
                </span>
                <span class="text-slate-400 font-mono-code text-[11px]"><?= date('d M Y') ?></span>
            </div>
        </div>

        <!-- MAIN CONTENT (RINGKAS & FULL WIDTH) -->
        <main class="w-full px-4 sm:px-6 lg:px-8 py-6 flex-1 space-y-6">
            
            <!-- Flash Alert -->
            <?php if (session()->getFlashdata('success')): ?>
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center justify-between shadow-2xs">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <?= session()->getFlashdata('success') ?>
                    </span>
                    <button onclick="this.parentElement.remove()" class="text-emerald-600 font-bold">&times;</button>
                </div>
            <?php endif; ?>

            <!-- EXECUTIVE HEADER (CLEAN CORPORATE BLUE ACCENT) -->
            <div class="bg-white border border-slate-200 border-l-4 border-l-blue-700 rounded-lg p-4 sm:p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-0.5">
                    <div class="text-[11px] font-semibold text-blue-700 uppercase tracking-[0.12em]">
                        Pusat Komando Superadmin
                    </div>
                    <h1 class="text-lg sm:text-xl font-bold tracking-tight text-slate-950">
                        Kontrol Operasional &amp; Manajemen Sistem
                    </h1>
                    <p class="text-xs text-slate-500">
                        Pusat kendali operasional: manajemen pengguna, konfigurasi model AI 5C, referensi data, dan audit log sistem.
                    </p>
                </div>

                <?php if (($users_pending ?? 0) > 0): ?>
                    <div class="shrink-0">
                        <a href="<?= base_url('superadmin/manajemen_user') ?>" class="inline-flex items-center gap-2 px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 font-semibold text-xs rounded-md transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>
                            <span>Persetujuan Pengusul Baru (<?= $users_pending ?>) &rarr;</span>
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 5 KPI STATISTIK UTAMA SISTEM ADMINISTRATOR -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5 sm:gap-4">
                
                <!-- 1. Total Pengguna Sistem -->
                <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Total Pengguna</span>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($total_users ?? 0) ?></div>
                    <span class="text-[11px] text-slate-500 mt-0.5 block">Akun terdaftar</span>
                </div>

                <!-- 2. Pengguna Aktif -->
                <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
                    <span class="text-[11px] font-bold text-emerald-600 uppercase tracking-wider block">Pengguna Aktif</span>
                    <div class="text-2xl font-extrabold text-emerald-600 mt-1">
                        <?= number_format($users_aktif ?? 0) ?>
                    </div>
                    <span class="text-[11px] text-slate-500 mt-0.5 block">Status siap bertugas</span>
                </div>

                <!-- 3. Menunggu Persetujuan -->
                <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
                    <span class="text-[11px] font-bold text-amber-600 uppercase tracking-wider block">Menunggu Approval</span>
                    <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= number_format($users_pending ?? 0) ?></div>
                    <span class="text-[11px] text-slate-500 mt-0.5 block">Pendaftaran staf baru</span>
                </div>

                <!-- 4. Total Log Aktivitas -->
                <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
                    <span class="text-[11px] font-bold text-purple-600 uppercase tracking-wider block">Log Aktivitas</span>
                    <div class="text-2xl font-extrabold text-purple-600 mt-1"><?= number_format($total_logs ?? 0) ?></div>
                    <span class="text-[11px] text-slate-500 mt-0.5 block">Audit trail tercatat</span>
                </div>

                <!-- 5. Status Engine AI 5C -->
                <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs col-span-2 lg:col-span-1">
                    <span class="text-[11px] font-bold text-blue-600 uppercase tracking-wider block">Engine AI 5C</span>
                    <div class="text-xl sm:text-2xl font-extrabold text-blue-700 mt-1 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span>Aktif</span>
                    </div>
                    <span class="text-[11px] text-slate-500 mt-0.5 block">Gemini Underwriting</span>
                </div>
            </div>

            <!-- DAFTAR TABEL DASHBOARD PER BARIS (FULL WIDTH) -->
            <div class="space-y-6">

                <!-- KOLOM KIRI: PENGGUNA SISTEM MENUNGGU PERSETUJUAN -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-sm">
                                👥
                            </div>
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Personel Sistem Menunggu Persetujuan</h2>
                                <p class="text-[11px] text-slate-400">Pendaftaran akun pengguna baru yang membutuhkan validasi Administrator</p>
                            </div>
                        </div>
                        <a href="<?= base_url('superadmin/manajemen_user') ?>" class="text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline">
                            Kelola Semua Pengguna &rarr;
                        </a>
                    </div>

                    <div class="w-full overflow-x-auto flex-1" style="-webkit-overflow-scrolling: touch;">
                        <table class="w-full min-w-[680px] text-left border-collapse text-xs">
                            <thead class="bg-slate-50/80 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="py-3 px-4">Nama Lengkap</th>
                                    <th class="py-3 px-4">Username</th>
                                    <th class="py-3 px-4">Jabatan / Role</th>
                                    <th class="py-3 px-4">Status</th>
                                    <th class="py-3 px-4 text-center">Aksi Cepat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (empty($pending_users)): ?>
                                    <tr>
                                        <td colspan="5" class="py-8 text-center text-slate-400 italic text-[11px]">
                                            Tidak ada personel baru yang menunggu persetujuan. Seluruh akun telah terverifikasi.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pending_users as $pUser): ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-3 px-4 font-bold text-slate-900 whitespace-nowrap text-[11px]">
                                                <?= esc($pUser['nama_lengkap']) ?>
                                            </td>
                                            <td class="py-3 px-4 whitespace-nowrap text-slate-600 font-mono-code text-[11px]">
                                                @<?= esc($pUser['username']) ?>
                                            </td>
                                            <td class="py-3 px-4 whitespace-nowrap">
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                                    <?= esc($pUser['jabatan']) ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 whitespace-nowrap">
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                    Menunggu Approval
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                                <div class="inline-flex items-center gap-1.5">
                                                    <form action="<?= base_url('dashboard/setujui-user/' . $pUser['id']) ?>" method="post" class="inline"
                                                          onsubmit="return confirm('Setujui akun <?= esc($pUser['nama_lengkap']) ?>?')">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="px-2.5 py-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition cursor-pointer">
                                                            Setujui
                                                        </button>
                                                    </form>
                                                    <form action="<?= base_url('dashboard/tolak-user/' . $pUser['id']) ?>" method="post" class="inline"
                                                          onsubmit="return confirm('Tolak akun <?= esc($pUser['nama_lengkap']) ?>?')">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="px-2.5 py-1 text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition cursor-pointer">
                                                            Tolak
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- KOLOM KANAN: AKTIVITAS SISTEM TERKINI (LOG AUDIT) -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-sm">
                                📜
                            </div>
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Log Aktivitas Sistem Terkini</h2>
                                <p class="text-[11px] text-slate-400">Riwayat audit kejadian dan operasi engine terbaru</p>
                            </div>
                        </div>
                        <a href="<?= base_url('superadmin/log') ?>" class="text-xs font-bold text-purple-600 hover:text-purple-800 hover:underline">
                            Buka Log &rarr;
                        </a>
                    </div>

                    <div class="w-full overflow-x-auto flex-1" style="-webkit-overflow-scrolling: touch;">
                        <table class="w-full min-w-[680px] text-left border-collapse text-xs">
                            <thead class="bg-slate-50/80 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="py-3 px-4">Waktu</th>
                                    <th class="py-3 px-4">Pengguna</th>
                                    <th class="py-3 px-4">Modul</th>
                                    <th class="py-3 px-4">Aktivitas</th>
                                    <th class="py-3 px-4 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (empty($recent_logs)): ?>
                                    <tr>
                                        <td colspan="5" class="py-8 text-center text-slate-400 italic text-[11px]">
                                            Belum ada log aktivitas tercatat.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_logs as $lg): ?>
                                        <?php
                                            $stUpper = strtoupper($lg['status'] ?? 'SUCCESS');
                                            $stClass = 'bg-emerald-50 text-emerald-700';
                                            if ($stUpper === 'WARNING') $stClass = 'bg-amber-50 text-amber-700';
                                            elseif ($stUpper === 'DANGER' || $stUpper === 'ERROR') $stClass = 'bg-rose-50 text-rose-700';
                                            elseif ($stUpper === 'INFO') $stClass = 'bg-blue-50 text-blue-700';
                                        ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-3 px-4 font-mono-code text-[10px] text-slate-500 whitespace-nowrap">
                                                <?= date('H:i:s', strtotime($lg['created_at'])) ?>
                                            </td>
                                            <td class="py-3 px-4 whitespace-nowrap font-bold text-slate-800 text-[11px]">
                                                <?= esc($lg['nama_user'] ?? 'System') ?>
                                            </td>
                                            <td class="py-3 px-4 whitespace-nowrap">
                                                <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600">
                                                    <?= esc($lg['modul'] ?? 'SISTEM') ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-[11px] text-slate-700" title="<?= esc($lg['aktivitas']) ?>">
                                                <?= esc($lg['aktivitas']) ?>
                                            </td>
                                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                                <span class="inline-flex px-1.5 py-0.5 rounded text-[9px] font-bold <?= $stClass ?>">
                                                    <?= esc($lg['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>

    </div>

</body>
</html>
