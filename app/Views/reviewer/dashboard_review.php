<?php
/**
 * @var string $title
 * @var string $nama_lengkap
 * @var string $jabatan
 * @var int $total_pengajuan
 * @var float $total_plafon
 * @var int $total_menunggu
 * @var int $total_disetujui
 * @var int $total_ditolak
 * @var int $total_draft
 * @var array $daftar_pengajuan
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Workspace Reviewer & Komite Kredit') ?></title>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('css/tailwind.min.css?v=' . (@filemtime(FCPATH . 'css/tailwind.min.css') ?: 1)) ?>">
    <link rel="stylesheet" href="<?= base_url('libs/sweetalert2/sweetalert2.min.css') ?>">
    <script src="<?= base_url('libs/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/otw-portal.css?v=' . (@filemtime(FCPATH . 'css/otw-portal.css') ?: 1)) ?>">
    <script src="<?= rtrim((string)(parse_url(base_url(), PHP_URL_PATH) ?: ''), '/') ?>/js/otw-slik-sync.js?v=<?= @filemtime(FCPATH . 'js/otw-slik-sync.js') ?: 1 ?>"></script>
    <style>
        html { color-scheme: light !important; }
        body { font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif; -webkit-font-smoothing: antialiased; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        input, textarea, select {
            background-color: #ffffff !important;
            color: #0f172a !important;
        }
        input::placeholder, textarea::placeholder {
            color: #94a3b8 !important;
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen flex flex-col">

<?php
    if (!isset($pengaturan_sistem)) {
        $pengaturan_sistem = \Config\Database::connect()->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
    }
    $rawNamaWeb  = !empty($pengaturan_sistem['nama_aplikasi']) ? trim($pengaturan_sistem['nama_aplikasi']) : '';
    $namaWeb     = (empty($rawNamaWeb) || preg_match('/(credit\s*engine|cam|bpr)/i', $rawNamaWeb)) ? 'OTW Approved' : $rawNamaWeb;
    $rawLembaga  = !empty($pengaturan_sistem['nama_lembaga']) ? trim($pengaturan_sistem['nama_lembaga']) : 'Lembaga Pembiayaan';
    $namaLembaga = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $rawLembaga));
    $namaLembaga = trim(preg_replace('/\bPT\.?\s*\/\s*/i', '', $namaLembaga));
    $namaLembaga = trim(preg_replace('/\s+/', ' ', $namaLembaga), " \t\n\r\0\x0B/") ?: 'Lembaga Pembiayaan';
    $logoWeb     = !empty($pengaturan_sistem['logo_aplikasi']) ? trim($pengaturan_sistem['logo_aplikasi']) : 'img/logo-oap.png?v=2';
?>
    <!-- Top Navigation -->
    <header class="bg-white border-t-2 border-t-blue-700 border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-15 sm:h-16 items-center gap-3">
                <div class="flex items-center gap-2.5 min-w-0 select-none">
                    <img src="<?= base_url($logoWeb) ?>"
                         alt="<?= esc($namaWeb) ?>"
                         class="w-8 h-8 object-contain shrink-0">
                    <div class="min-w-0 leading-tight">
                        <span class="text-sm sm:text-[15px] font-bold text-slate-950 tracking-tight block truncate"><?= esc($namaWeb) ?></span>
                        <span class="text-[11px] block text-slate-500 font-medium truncate"><?= esc($namaLembaga) ?></span>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <div class="text-right hidden sm:block">
                        <div class="text-sm font-bold text-slate-900 leading-tight"><?= esc($nama_lengkap) ?></div>
                        <span class="inline-flex items-center px-2 py-0.5 mt-0.5 rounded text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            <?= esc(!empty($jabatan) ? $jabatan : 'Reviewer Kredit') ?>
                        </span>
                    </div>

                    <!-- Profile Avatar & Dropdown -->
                    <div class="relative" id="userProfileDropdown">
                        <?php
                            $fotoProfil = session()->get('foto');
                            if (empty($fotoProfil) && session()->get('user_id')) {
                                $uRow = \Config\Database::connect()->table('users')->select('foto')->where('id', session()->get('user_id'))->get()->getRowArray();
                                $fotoProfil = $uRow['foto'] ?? '';
                            }
                            $fallbackAvatar = avatar_data_uri($nama_lengkap ?? 'Reviewer', '#4f46e5');
                            $avatarSrc = !empty($fotoProfil) ? base_url($fotoProfil) : $fallbackAvatar;
                        ?>
                        <button type="button" onclick="toggleProfileDropdown(event)" class="flex items-center gap-1.5 p-0.5 rounded-full hover:ring-2 hover:ring-indigo-400 focus:ring-2 focus:ring-indigo-500 transition cursor-pointer">
                            <img src="<?= esc($avatarSrc) ?>" 
                                 onerror="this.onerror=null; this.src='<?= esc($fallbackAvatar) ?>';" 
                                 alt="Foto Profil" 
                                 class="w-10 h-10 rounded-full object-cover border-2 border-white shadow-sm ring-1 ring-slate-200">
                            <svg class="w-3.5 h-3.5 text-slate-400 hover:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>

                        <!-- Dropdown Menu -->
                        <div id="dropdownMenuProfil" class="hidden absolute right-0 mt-2 w-48 bg-white rounded-2xl shadow-xl border border-slate-200 py-1.5 z-50 animate-in fade-in duration-150">
                            <div class="px-4 py-2 border-b border-slate-100 sm:hidden">
                                <p class="text-xs font-bold text-slate-800 truncate"><?= esc($nama_lengkap) ?></p>
                                <p class="text-[10px] text-slate-400"><?= esc(!empty($jabatan) ? $jabatan : 'Reviewer Kredit') ?></p>
                            </div>
                            
                            <a href="<?= base_url('profil') ?>" class="w-full text-left px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                Edit Profil
                            </a>
                            
                            <div class="border-t border-slate-100 my-1"></div>

                            <a href="<?= base_url('auth/logout') ?>" class="w-full text-left px-4 py-2.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                                Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="w-full max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6 flex-1 min-w-0 space-y-5">
        
        <!-- Welcome Hero Banner (Biru Elegan seperti Desain Pengusul) -->
        <div class="bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 rounded-2xl p-6 sm:p-7 text-white shadow-lg shadow-blue-500/10 relative overflow-hidden flex flex-col md:flex-row md:items-center justify-between gap-5" style="background-color: #1d4ed8; background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 50%, #4338ca 100%); color: #ffffff;">
            <!-- Ambient Decorative Elements -->
            <div class="pointer-events-none absolute -right-10 -bottom-10 w-64 h-64 bg-white/10 rounded-full blur-2xl"></div>
            <div class="pointer-events-none absolute -left-10 -top-10 w-48 h-48 bg-sky-400/15 rounded-full blur-xl"></div>

            <div class="relative z-10 min-w-0">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-white/15 text-blue-100 uppercase tracking-wider backdrop-blur-xs border border-white/10 mb-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Ruang Kerja <?= esc(!empty($jabatan) ? $jabatan : 'Reviewer Kredit') ?></span>
                </div>
                <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-white tracking-tight leading-tight">
                    Evaluasi &amp; Keputusan Kredit
                </h1>
                <p class="text-xs sm:text-sm text-blue-100/90 mt-1 max-w-2xl leading-relaxed">
                    Tinjau kelengkapan analisa 5C, riwayat SLIK OJK, serta arus kas debitur untuk menetapkan persetujuan, revisi, atau penolakan.
                </p>
            </div>
        </div>

        <!-- 5-Column Metric Cards (Wow & Clean) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 sm:gap-5 tabular-nums">
            <!-- Card 1: Total Berkas Masuk -->
            <div onclick="filterByStatusCard('semua')" role="button" tabindex="0" title="Tampilkan semua pengajuan"
                 class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-xs hover:shadow-md hover:border-slate-300 transition-all duration-200 relative overflow-hidden group cursor-pointer">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Berkas Masuk</span>
                    <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                </div>
                <div id="revStatTotal" class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-2"><?= number_format($total_pengajuan ?? 0) ?></div>
                <div class="text-xs text-slate-400 mt-1 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-300"></span>
                    <span>Total nasabah terdaftar</span>
                </div>
            </div>

            <!-- Card 2: Menunggu Review -->
            <div onclick="filterByStatusCard('menunggu')" role="button" tabindex="0" title="Filter status Menunggu Review"
                 class="bg-gradient-to-br from-blue-50/80 via-white to-blue-50/40 rounded-2xl p-5 border border-blue-200/90 shadow-sm shadow-blue-500/5 hover:shadow-md hover:border-blue-300 transition-all duration-200 relative overflow-hidden group cursor-pointer">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-blue-700 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
                        <span>Menunggu Review</span>
                    </span>
                    <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-sm shadow-blue-500/20 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
                <div id="revStatMenunggu" class="text-2xl sm:text-3xl font-extrabold text-blue-700 mt-2"><?= number_format($total_menunggu ?? 0) ?></div>
                <div class="mt-1">
                    <span class="text-xs text-blue-700 font-semibold bg-blue-50 px-2 py-0.5 rounded-md border border-blue-200/60 inline-flex items-center gap-1">Belum diputuskan</span>
                </div>
            </div>

            <!-- Card 3: Pengajuan Disetujui -->
            <div onclick="filterByStatusCard('disetujui')" role="button" tabindex="0" title="Filter status Disetujui"
                 class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-xs hover:shadow-md hover:border-slate-300 transition-all duration-200 relative overflow-hidden group cursor-pointer">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Disetujui</span>
                    </span>
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
                <div id="revStatDisetujui" class="text-2xl sm:text-3xl font-extrabold text-emerald-700 mt-2"><?= number_format($total_disetujui ?? 0) ?></div>
                <div class="mt-1">
                    <span class="text-xs text-emerald-700 font-semibold bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200/60 inline-flex items-center gap-1">Disetujui komite</span>
                </div>
            </div>

            <!-- Card 4: Bersyarat -->
            <div onclick="filterByStatusCard('bersyarat')" role="button" tabindex="0" title="Filter status Bersyarat"
                 class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-xs hover:shadow-md hover:border-amber-300 transition-all duration-200 relative overflow-hidden group cursor-pointer">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                        <span>Bersyarat</span>
                    </span>
                    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                    </div>
                </div>
                <div id="revStatBersyarat" class="text-2xl sm:text-3xl font-extrabold text-amber-700 mt-2"><?= number_format($total_bersyarat ?? 0) ?></div>
                <div class="mt-1">
                    <span class="text-xs text-amber-700 font-semibold bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200/60 inline-flex items-center gap-1">Disetujui bersyarat</span>
                </div>
            </div>

            <!-- Card 5: Pengajuan Ditolak -->
            <div onclick="filterByStatusCard('ditolak')" role="button" tabindex="0" title="Filter status Ditolak"
                 class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-xs hover:shadow-md hover:border-slate-300 transition-all duration-200 relative overflow-hidden group cursor-pointer">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        <span>Ditolak</span>
                    </span>
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path></svg>
                    </div>
                </div>
                <div id="revStatDitolak" class="text-2xl sm:text-3xl font-extrabold text-rose-700 mt-2"><?= number_format($total_ditolak ?? 0) ?></div>
                <div class="mt-1">
                    <span class="text-xs text-rose-700 font-semibold bg-rose-50 px-2 py-0.5 rounded-md border border-rose-200/60 inline-flex items-center gap-1">Risiko tidak lolos</span>
                </div>
            </div>
        </div>

        <!-- Table Card: Daftar Berkas Pengajuan untuk Reviewer (Full Width) -->
        <div class="bg-white rounded-lg border border-slate-200 overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full lg:w-auto">
                    <!-- Search Box -->
                    <div class="relative w-full sm:w-72">
                        <input type="text" id="searchInput" placeholder="Cari nomor aplikasi, debitur, usaha..."
                               class="w-full h-9 pl-9 pr-3 text-xs font-medium bg-white text-slate-900 placeholder-slate-400 border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-700/10 focus:border-blue-700 transition"
                               style="background-color: #ffffff !important; color: #0f172a !important;">
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>

                    <!-- Dropdown Filter Tipe Debitur -->
                    <div class="relative w-full sm:w-44 shrink-0">
                        <select id="filterTipeDebitur" onchange="filterTabelPengajuan()"
                                class="w-full h-9 appearance-none pl-3 pr-8 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-700/10 focus:border-blue-700 transition cursor-pointer">
                            <option value="semua">Semua Tipe Debitur</option>
                            <option value="perorangan">Perorangan</option>
                            <option value="badan_usaha">Badan Usaha</option>
                        </select>
                        <div class="absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>

                    <!-- Dropdown Filter Status Pengajuan -->
                    <div class="relative w-full sm:w-44 shrink-0">
                        <select id="filterStatus" onchange="filterTabelPengajuan()"
                                class="w-full h-9 appearance-none pl-3 pr-8 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-700/10 focus:border-blue-700 transition cursor-pointer">
                            <option value="semua">Semua Status</option>
                            <option value="menunggu">Menunggu Review</option>
                            <option value="diajukan">Diajukan</option>
                            <option value="menunggu_ceo">Menunggu CEO</option>
                            <option value="disetujui">Disetujui</option>
                            <option value="bersyarat">Bersyarat</option>
                            <option value="ditolak">Ditolak</option>
                        </select>
                        <div class="absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-3 justify-between sm:justify-end">
                    <span id="komiteSyncStatusPill" class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                        <span id="komiteSyncStatusDot" class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span id="komiteSyncStatusText">Sinkron Otomatis</span>
                    </span>
                    <div class="text-xs text-slate-500">
                        Total <span id="countDisplay" class="font-semibold text-slate-900 tabular-nums"><?= count($daftar_pengajuan ?? []) ?></span> pengajuan
                    </div>
                    <a href="<?= base_url('pengajuan') ?>" class="text-xs font-semibold text-blue-700 hover:text-blue-800 hidden sm:inline">
                        Lihat Semua &rarr;
                    </a>
                </div>
            </div>

            <?php
                $getStatusInfo = static fn($row) => getStatusPengajuanMeta($row);

                $getSlikInfo = function($row) {
                    $slikStatus = $row['status_slik'] ?? 'Belum Terbit';
                    if ($slikStatus === 'Terbit') {
                        if (!empty($row['ada_tunggakan_slik'])) {
                            return ['class' => 'bg-rose-50 text-rose-700 border-rose-200', 'text' => 'Kol 2-5 (Tunggakan)'];
                        } else {
                            return ['class' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'text' => 'Kol 1 (Lancar)'];
                        }
                    }
                    return ['class' => 'bg-amber-50 text-amber-700 border-amber-200', 'text' => 'Belum Terbit'];
                };
            ?>

            <!-- Desktop Table View (>= 768px) -->
            <div class="hidden md:block w-full overflow-x-auto" style="-webkit-overflow-scrolling: touch;">
                <table class="w-full min-w-[860px] text-left text-xs text-slate-600 tabular-nums" id="tabelPengajuan">
                    <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Tanggal Permohonan</th>
                            <th class="py-3 px-4">No. Aplikasi</th>
                            <th class="py-3 px-4">Nama Debitur &amp; Usaha</th>
                            <th class="py-3 px-4">Pengusul</th>
                            <th class="py-3 px-4">Tipe</th>
                            <th class="py-3 px-4 text-right">Plafon &amp; Tenor</th>
                            <th class="py-3 px-4 text-center">Status Pengajuan</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/80">
                        <?php if (empty($daftar_pengajuan)): ?>
                            <tr id="emptyTableRow">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    <p class="font-semibold text-slate-700 text-xs">Belum ada berkas pengajuan kredit yang masuk.</p>
                                    <p class="text-[11px] text-slate-400 mt-1">Daftar berkas nasabah yang diinput staf pengusul akan otomatis muncul di sini untuk ditinjau oleh Reviewer.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($daftar_pengajuan as $row): ?>
                                <?php
                                    $jdRaw = $row['jenis_debitur'] ?? '';
                                    $isBadan = (!empty($jdRaw) && (stripos($jdRaw, 'badan') !== false || stripos($jdRaw, 'pt') !== false || stripos($jdRaw, 'cv') !== false));
                                    $tipeKey = $isBadan ? 'badan_usaha' : 'perorangan';
                                    $stInfo = $getStatusInfo($row);
                                    $slInfo = $getSlikInfo($row);
                                    $catatanReviewer = trim($row['catatan_reviewer'] ?? '');
                                ?>
                                <tr class="hover:bg-blue-50/30 transition-colors" id="row-kredit-<?= $row['kredit_id'] ?>" data-jenis-debitur="<?= $tipeKey ?>" data-status="<?= $stInfo['key'] ?>">
                                    <td class="py-3 px-4 text-[11px] text-slate-600 whitespace-nowrap">
                                        <div class="font-semibold text-slate-800"><?= date('d M Y', strtotime($row['created_at'])) ?></div>
                                        <div class="text-[10px] text-slate-400"><?= date('H:i', strtotime($row['created_at'])) ?> WIB</div>
                                    </td>
                                    <td class="py-3 px-4 font-semibold text-slate-950 whitespace-nowrap">
                                        <?= esc($row['nomor_aplikasi']) ?>
                                        <span class="block text-[11px] font-normal text-slate-400"><?= esc($row['tipe_aplikasi'] ?? 'Fasilitas Baru') ?></span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-slate-900"><?= esc($row['nama_debitur'] ?: '-') ?></div>
                                        <div class="text-[11px] text-slate-500"><?= esc($row['nama_usaha'] ?: ($row['jenis_debitur'] ?? 'Individu')) ?></div>
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <div class="font-semibold text-slate-900"><?= esc($row['nama_pengusul'] ?? '-') ?></div>
                                        <div class="text-[10px] text-slate-400">Account Officer</div>
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap text-slate-700 font-medium">
                                        <?= $isBadan ? 'Badan Usaha' : 'Perorangan' ?>
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap">
                                        <div class="font-semibold text-blue-700">Rp <?= number_format((float)($row['plafon_pengajuan'] ?? 0), 0, ',', '.') ?></div>
                                        <div class="text-[11px] text-slate-500"><?= (int)($row['tenor_bulan'] ?? 12) ?> bln &middot; <?= esc($row['skema_pembayaran'] ?? 'Installment') ?></div>
                                    </td>
                                    <td class="py-3 px-4 text-center whitespace-nowrap" id="status-badge-container-<?= $row['kredit_id'] ?>">
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-semibold border <?= $stInfo['badge'] ?>">
                                            <span class="w-1.5 h-1.5 rounded-full <?= $stInfo['dot'] ?>"></span>
                                            <span><?= esc($stInfo['label']) ?></span>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="<?= base_url('reviewer/review/' . $row['kredit_id']) ?>"
                                               class="px-2.5 py-1 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-[11px] font-semibold rounded-md transition shadow-xs flex items-center gap-1"
                                               title="Buka Form Review &amp; Keputusan">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                                <span>Review</span>
                                            </a>
                                            <button type="button"
                                                    onclick="bukaModalHasilAI(<?= $row['kredit_id'] ?>)"
                                                    class="px-2.5 py-1 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200/80 text-[11px] font-semibold rounded-md transition cursor-pointer flex items-center gap-1 shadow-2xs"
                                                    title="Lihat Laporan Evaluasi AI &amp; Scoring 5C">
                                                <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                                <span>Hasil AI</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View (< 768px) -->
            <div class="block md:hidden divide-y divide-slate-100" id="mobileCardsContainer">
                <?php if (empty($daftar_pengajuan)): ?>
                    <div class="p-6 text-center text-slate-400" id="mobileEmptyState">
                        <p class="font-semibold text-slate-700 text-xs">Belum ada berkas pengajuan kredit yang masuk.</p>
                        <p class="text-[11px] text-slate-400 mt-1">Daftar berkas nasabah yang diinput staf pengusul akan otomatis muncul di sini.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($daftar_pengajuan as $row): ?>
                        <?php
                            $jdRaw = $row['jenis_debitur'] ?? '';
                            $isBadan = (!empty($jdRaw) && (stripos($jdRaw, 'badan') !== false || stripos($jdRaw, 'pt') !== false || stripos($jdRaw, 'cv') !== false));
                            $tipeKey = $isBadan ? 'badan_usaha' : 'perorangan';
                            $stInfo = $getStatusInfo($row);
                            $slInfo = $getSlikInfo($row);
                            $catatanReviewer = trim($row['catatan_reviewer'] ?? '');
                        ?>
                        <div class="p-4 space-y-3 hover:bg-blue-50/20 transition-colors" id="card-kredit-<?= $row['kredit_id'] ?>" data-jenis-debitur="<?= $tipeKey ?>" data-status="<?= $stInfo['key'] ?>">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-xs font-bold text-slate-900"><?= esc($row['nomor_aplikasi']) ?></div>
                                    <div class="text-[11px] text-slate-400 mt-0.5"><?= esc($row['tipe_aplikasi'] ?? 'Fasilitas Baru') ?> &middot; <?= date('d M Y', strtotime($row['created_at'])) ?></div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold border <?= $stInfo['badge'] ?> shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full <?= $stInfo['dot'] ?>"></span>
                                    <span><?= esc($stInfo['label']) ?></span>
                                </span>
                            </div>

                            <div class="bg-slate-50/80 rounded-lg p-2.5 space-y-1.5 text-xs border border-slate-100">
                                <div class="flex justify-between items-baseline gap-2">
                                    <span class="text-slate-400 text-[11px]">Debitur</span>
                                    <span class="font-semibold text-slate-800 text-right"><?= esc($row['nama_debitur'] ?: '-') ?></span>
                                </div>
                                <div class="flex justify-between items-baseline gap-2">
                                    <span class="text-slate-400 text-[11px]">Usaha / Tipe</span>
                                    <span class="text-slate-600 text-right"><?= esc($row['nama_usaha'] ?: ($row['jenis_debitur'] ?? 'Individu')) ?> &middot; <span class="font-medium text-slate-700"><?= $isBadan ? 'Badan Usaha' : 'Perorangan' ?></span></span>
                                </div>
                                <div class="flex justify-between items-baseline gap-2 pt-1 border-t border-slate-200/60">
                                    <span class="text-slate-500 font-medium text-[11px]">Plafon</span>
                                    <span class="font-bold text-blue-700">Rp <?= number_format((float)($row['plafon_pengajuan'] ?? 0), 0, ',', '.') ?></span>
                                </div>
                                <div class="flex justify-between items-baseline gap-2">
                                    <span class="text-slate-400 text-[11px]">Tenor &amp; Skema</span>
                                    <span class="text-slate-700 text-right"><?= (int)($row['tenor_bulan'] ?? 12) ?> bln &middot; <?= esc($row['skema_pembayaran'] ?? 'Installment') ?></span>
                                </div>
                                <div class="flex justify-between items-baseline gap-2">
                                    <span class="text-slate-400 text-[11px]">Pengusul</span>
                                    <span class="font-medium text-slate-800 text-right"><?= esc($row['nama_pengusul'] ?? '-') ?></span>
                                </div>
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-1">
                                <a href="<?= base_url('reviewer/review/' . $row['kredit_id']) ?>"
                                   class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-xs font-semibold rounded-md transition shadow-xs flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                    <span>Review</span>
                                </a>
                                <button type="button"
                                        onclick="bukaModalHasilAI(<?= $row['kredit_id'] ?>)"
                                        class="px-3 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 text-xs font-semibold rounded-md transition shadow-2xs flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                    <span>Hasil AI</span>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Bar Paginasi Responsif -->
            <div id="paginationBar" class="px-4 sm:px-5 py-3 border-t border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <div class="tabular-nums text-center sm:text-left">
                    Menampilkan <span id="pageInfoStart" class="font-bold text-slate-900">0</span> &minus; <span id="pageInfoEnd" class="font-bold text-slate-900">0</span> dari <span id="pageInfoTotal" class="font-bold text-slate-900"><?= count($daftar_pengajuan ?? []) ?></span> berkas
                </div>
                <div class="flex items-center gap-1.5" id="paginationButtons">
                    <!-- Tombol paginasi akan dirender oleh JavaScript -->
                </div>
            </div>
        </div>



    </main>

    <footer class="bg-white border-t border-slate-200 py-4 mt-auto">
        <div class="w-full px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-400">
            &copy; <?= date('Y') ?> <?= esc($namaWeb) ?> &bull; Portal Komite &amp; Reviewer Kredit Terintegrasi
        </div>
    </footer>

    <script>
        // Paginasi & Pencarian Responsif Tabel & Kartu Mobile
        let currentPage = 1;
        const pageSize = 5;

        function filterByStatusCard(statusKey) {
            const filterStatusElem = document.getElementById('filterStatus');
            if (!filterStatusElem) return;
            filterStatusElem.value = (filterStatusElem.value === statusKey && statusKey !== 'semua') ? 'semua' : statusKey;
            filterTabelPengajuan();
        }

        function filterTabelPengajuan() {
            currentPage = 1;
            renderPagination();
        }

        function goToPage(page) {
            currentPage = page;
            renderPagination();
        }

        function isStatusMatched(rowStatus, selectedStatus) {
            if (selectedStatus === 'semua') return true;
            if (selectedStatus === 'menunggu') return rowStatus === 'diajukan' || rowStatus === 'menunggu_ceo';
            return rowStatus === selectedStatus;
        }

        function renderPagination() {
            const filterDebitur = document.getElementById('filterTipeDebitur');
            const selectedTipe = filterDebitur ? filterDebitur.value : 'semua';

            const filterStatusElem = document.getElementById('filterStatus');
            const selectedStatus = filterStatusElem ? filterStatusElem.value : 'semua';

            const searchInput = document.getElementById('searchInput');
            const term = (searchInput?.value || '').toLowerCase().trim();

            const rows = Array.from(document.querySelectorAll('#tabelPengajuan tbody tr[id^="row-kredit-"]'));
            const cards = Array.from(document.querySelectorAll('#mobileCardsContainer div[id^="card-kredit-"]'));

            const matchedRows = [];
            const matchedCards = [];

            // Filter Desktop Rows
            rows.forEach(row => {
                const rowTipe = row.getAttribute('data-jenis-debitur') || '';
                const rowStatus = row.getAttribute('data-status') || '';
                const rowText = row.innerText.toLowerCase();

                const matchTipe = (selectedTipe === 'semua' || rowTipe === selectedTipe);
                const matchStatus = isStatusMatched(rowStatus, selectedStatus);
                const matchSearch = (!term || rowText.includes(term));

                if (matchTipe && matchStatus && matchSearch) {
                    matchedRows.push(row);
                } else {
                    row.style.display = 'none';
                }
            });

            // Filter Mobile Cards
            cards.forEach(card => {
                const cardTipe = card.getAttribute('data-jenis-debitur') || '';
                const cardStatus = card.getAttribute('data-status') || '';
                const cardText = card.innerText.toLowerCase();

                const matchTipe = (selectedTipe === 'semua' || cardTipe === selectedTipe);
                const matchStatus = isStatusMatched(cardStatus, selectedStatus);
                const matchSearch = (!term || cardText.includes(term));

                if (matchTipe && matchStatus && matchSearch) {
                    matchedCards.push(card);
                } else {
                    card.style.display = 'none';
                }
            });

            const totalMatches = matchedRows.length;
            const totalPages = Math.max(1, Math.ceil(totalMatches / pageSize));

            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            const startIndex = (currentPage - 1) * pageSize;
            const endIndex = startIndex + pageSize;

            // Render slice baris desktop
            matchedRows.forEach((row, idx) => {
                row.style.display = (idx >= startIndex && idx < endIndex) ? '' : 'none';
            });

            // Render slice kartu mobile
            matchedCards.forEach((card, idx) => {
                card.style.display = (idx >= startIndex && idx < endIndex) ? '' : 'none';
            });

            // Update info jumlah
            const countDisplay = document.getElementById('countDisplay');
            if (countDisplay) countDisplay.innerText = totalMatches;

            const pageInfoStart = document.getElementById('pageInfoStart');
            const pageInfoEnd = document.getElementById('pageInfoEnd');
            const pageInfoTotal = document.getElementById('pageInfoTotal');

            if (pageInfoStart && pageInfoEnd && pageInfoTotal) {
                if (totalMatches === 0) {
                    pageInfoStart.innerText = '0';
                    pageInfoEnd.innerText = '0';
                } else {
                    pageInfoStart.innerText = (startIndex + 1);
                    pageInfoEnd.innerText = Math.min(endIndex, totalMatches);
                }
                pageInfoTotal.innerText = totalMatches;
            }

            // Render Tombol Paginasi
            const paginationButtons = document.getElementById('paginationButtons');
            if (!paginationButtons) return;

            if (totalMatches <= pageSize) {
                if (totalMatches === 0) {
                    paginationButtons.innerHTML = '<span class="text-slate-400 text-xs italic">Tidak ada berkas yang cocok</span>';
                } else {
                    paginationButtons.innerHTML = `
                        <button type="button" disabled class="px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 text-slate-300 bg-white cursor-not-allowed">
                            Sebelumnya
                        </button>
                        <button type="button" class="w-7 h-7 text-xs font-bold rounded-md bg-blue-600 text-white shadow-xs">
                            1
                        </button>
                        <button type="button" disabled class="px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 text-slate-300 bg-white cursor-not-allowed">
                            Selanjutnya
                        </button>
                    `;
                }
                return;
            }

            let btnHtml = '';

            // Tombol Prev
            const prevDisabled = (currentPage === 1);
            btnHtml += `
                <button type="button" onclick="goToPage(${currentPage - 1})" ${prevDisabled ? 'disabled' : ''}
                        class="px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 ${prevDisabled ? 'text-slate-300 bg-white cursor-not-allowed' : 'text-slate-600 bg-white hover:bg-slate-50 hover:text-blue-700 hover:border-blue-300 cursor-pointer shadow-xs transition'}">
                    Sebelumnya
                </button>
            `;

            // Tombol Angka Halaman
            for (let p = 1; p <= totalPages; p++) {
                if (totalPages > 7) {
                    if (p !== 1 && p !== totalPages && Math.abs(p - currentPage) > 1) {
                        if (p === 2 && currentPage > 3) {
                            btnHtml += `<span class="px-1 text-slate-400">...</span>`;
                        } else if (p === totalPages - 1 && currentPage < totalPages - 2) {
                            btnHtml += `<span class="px-1 text-slate-400">...</span>`;
                        }
                        continue;
                    }
                }

                if (p === currentPage) {
                    btnHtml += `
                        <button type="button" class="w-7 h-7 text-xs font-bold rounded-md bg-blue-600 text-white shadow-xs flex items-center justify-center">
                            ${p}
                        </button>
                    `;
                } else {
                    btnHtml += `
                        <button type="button" onclick="goToPage(${p})"
                                class="w-7 h-7 text-xs font-semibold rounded-md border border-slate-200 text-slate-600 bg-white hover:bg-slate-50 hover:text-blue-700 hover:border-blue-300 transition flex items-center justify-center cursor-pointer shadow-xs">
                            ${p}
                        </button>
                    `;
                }
            }

            // Tombol Next
            const nextDisabled = (currentPage === totalPages);
            btnHtml += `
                <button type="button" onclick="goToPage(${currentPage + 1})" ${nextDisabled ? 'disabled' : ''}
                        class="px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 ${nextDisabled ? 'text-slate-300 bg-white cursor-not-allowed' : 'text-slate-600 bg-white hover:bg-slate-50 hover:text-blue-700 hover:border-blue-300 cursor-pointer shadow-xs transition'}">
                    Selanjutnya
                </button>
            `;

            paginationButtons.innerHTML = btnHtml;
        }

        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('input', filterTabelPengajuan);
        }

        document.addEventListener('DOMContentLoaded', function() {
            renderPagination();
        });

        // Dropdown Profil
        function toggleProfileDropdown(e) {
            e.stopPropagation();
            const menu = document.getElementById('dropdownMenuProfil');
            if (menu) menu.classList.toggle('hidden');
        }

        document.addEventListener('click', function(e) {
            const dropdown = document.getElementById('userProfileDropdown');
            const menu = document.getElementById('dropdownMenuProfil');
            if (dropdown && !dropdown.contains(e.target) && menu) {
                menu.classList.add('hidden');
            }
        });

        // Setujui Pengajuan Kredit
        function bukaModalSetujui(kreditId, noAplikasi, namaDebitur) {
            Swal.fire({
                title: 'Setujui Pengajuan Kredit?',
                html: `
                    <div class="text-left text-xs text-slate-600 mb-3">
                        <div class="font-bold text-slate-800 text-sm mb-1">${noAplikasi} - ${namaDebitur}</div>
                        <p class="mb-2">Anda akan memberikan persetujuan resmi (Approve) untuk permohonan kredit ini.</p>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[11px] mb-1">Catatan Persetujuan / Rekomendasi Reviewer:</label>
                        <textarea id="catatanApproval" rows="3" class="w-full text-xs bg-white text-slate-800 border border-slate-300 rounded-xl p-2.5 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none" style="background-color: #ffffff !important; color: #0f172a !important;" placeholder="Tuliskan catatan kelayakan atau rekomendasi komite..."></textarea>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Setujui Sekarang',
                cancelButtonText: 'Batal',
                preConfirm: () => {
                    return document.getElementById('catatanApproval').value;
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Memproses Persetujuan...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const formData = new FormData();
                    formData.append('kredit_id', kreditId);
                    formData.append('catatan', result.value);

                    fetch('<?= base_url('reviewer/setujui') ?>/' + kreditId, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status) {
                            if (window.OtwSlikSync) window.OtwSlikSync.broadcastPing({ action: 'komite_decision', kredit_id: String(kreditId) });
                            Swal.fire({
                                icon: 'success',
                                title: 'Berhasil Disetujui!',
                                text: data.message,
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                window.location.reload();
                            });
                        } else {
                            Swal.fire('Gagal', data.message || 'Terjadi kesalahan sistem.', 'error');
                        }
                    })
                    .catch(err => {
                        Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                    });
                }
            });
        }

        // Tolak Pengajuan Kredit
        function bukaModalTolak(kreditId, noAplikasi, namaDebitur) {
            Swal.fire({
                title: 'Tolak Pengajuan Kredit?',
                html: `
                    <div class="text-left text-xs text-slate-600 mb-3">
                        <div class="font-bold text-slate-800 text-sm mb-1">${noAplikasi} - ${namaDebitur}</div>
                        <p class="mb-2 text-rose-600 font-semibold">Pengajuan ini akan ditolak (Reject) dan tidak dapat dicairkan.</p>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[11px] mb-1">Alasan Penolakan (Wajib Diisi):</label>
                        <textarea id="alasanPenolakan" rows="3" class="w-full text-xs bg-white text-slate-800 border border-rose-300 rounded-xl p-2.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500 outline-none" style="background-color: #ffffff !important; color: #0f172a !important;" placeholder="Tuliskan alasan penolakan kredit (misal: DSC tidak mencukupi, riwayat macet SLIK, dll)..."></textarea>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Tolak Pengajuan',
                cancelButtonText: 'Batal',
                preConfirm: () => {
                    const alasan = document.getElementById('alasanPenolakan').value.trim();
                    if (!alasan) {
                        Swal.showValidationMessage('Alasan penolakan wajib diisi!');
                        return false;
                    }
                    return alasan;
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Memproses Penolakan...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const formData = new FormData();
                    formData.append('kredit_id', kreditId);
                    formData.append('alasan', result.value);

                    fetch('<?= base_url('reviewer/tolak') ?>/' + kreditId, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status) {
                            if (window.OtwSlikSync) window.OtwSlikSync.broadcastPing({ action: 'komite_decision', kredit_id: String(kreditId) });
                            Swal.fire({
                                icon: 'success',
                                title: 'Pengajuan Ditolak',
                                text: data.message,
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                window.location.reload();
                            });
                        } else {
                            Swal.fire('Gagal', data.message || 'Terjadi kesalahan sistem.', 'error');
                        }
                    })
                    .catch(err => {
                        Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                    });
                }
            });
        }

        // Review Evaluasi AI 5C Gemini
        function bukaModalReviewAI(kreditId, noAplikasi, namaDebitur) {
            Swal.fire({
                title: 'Memuat Analisa AI...',
                text: 'Mengambil data evaluasi risiko 5C Gemini AI...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch('<?= base_url('reviewer/detail-ai') ?>/' + kreditId, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (!data.status) {
                    Swal.fire('Gagal', data.message || 'Gagal memuat analisa AI.', 'error');
                    return;
                }

                const a = data.analisa || {};
                const e5 = data.eval_5c || {};
                const skor = parseInt(e5.skor_ai ?? a.skor_kelayakan_ai ?? 0);
                const rekomendasi = e5.rekom_ai || a.rekomendasi_keputusan_ai || 'Perlu Evaluasi Lanjutan';
                const plafonAiVal = e5.plafon_ai ?? a.rekomendasi_plafon_ai;
                const rekomendasiPlafon = plafonAiVal !== undefined && plafonAiVal !== null ? 'Rp ' + new Intl.NumberFormat('id-ID').format(plafonAiVal) : '-';
                const analisisRisiko = e5.risiko_ai || a.analisis_risiko_ai || 'Analisis risiko sesuai pedoman 5C Superadmin.';

                const pillars = e5.pillars || {};
                const pillarChips = Object.values(pillars).map(p => {
                    const cls = p.score >= 75 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : (p.score >= 60 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200');
                    return `<div class="p-2 rounded-lg border ${cls} text-center">
                        <div class="text-[10px] font-bold">${p.code} (${p.bobot}%)</div>
                        <div class="text-xs font-extrabold">${p.score}/100</div>
                    </div>`;
                }).join('');

                let badgeSkorClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                if (skor < 60) badgeSkorClass = 'bg-rose-100 text-rose-800 border-rose-300';
                else if (skor < 75) badgeSkorClass = 'bg-amber-100 text-amber-800 border-amber-300';

                Swal.fire({
                    title: `<div class="flex items-center justify-center gap-2 text-indigo-700 text-base font-extrabold uppercase">
                                <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                Review Analisa AI (5C Superadmin)
                            </div>`,
                    html: `
                        <div class="text-left space-y-4 text-xs">
                            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200">
                                <div class="font-bold text-slate-800 text-sm">${data.nomor_aplikasi} - ${data.nama_debitur}</div>
                                <div class="text-slate-500 mt-0.5">Plafon Pengajuan: <strong class="text-indigo-700">Rp ${new Intl.NumberFormat('id-ID').format(data.plafon || 0)}</strong></div>
                            </div>

                            <!-- Skor & Rekomendasi Grid -->
                            <div class="grid grid-cols-2 gap-3">
                                <div class="p-3.5 bg-gradient-to-br from-indigo-50 to-purple-50 rounded-xl border border-indigo-100 text-center">
                                    <span class="text-[10px] uppercase font-bold text-slate-500 block">Skor Kelayakan AI</span>
                                    <div class="text-3xl font-extrabold text-indigo-700 mt-1">${skor}<span class="text-xs text-slate-400">/100</span></div>
                                    <span class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${badgeSkorClass}">
                                        ${skor >= 75 ? 'Sangat Layak' : (skor >= 60 ? 'Cukup Layak' : 'Berisiko')}
                                    </span>
                                </div>
                                <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 text-center flex flex-col justify-center">
                                    <span class="text-[10px] uppercase font-bold text-slate-500 block">Rekomendasi Plafon AI</span>
                                    <div class="text-base font-extrabold text-emerald-700 mt-1">${rekomendasiPlafon}</div>
                                    <div class="text-[11px] font-semibold text-slate-600 mt-0.5">${rekomendasi}</div>
                                </div>
                            </div>

                            ${pillarChips ? `<div class="grid grid-cols-5 gap-1.5">${pillarChips}</div>` : ''}

                            <!-- Evaluasi Risiko 5C -->
                            <div>
                                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Analisis Risiko & Catatan 5C AI:</span>
                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 max-h-48 overflow-y-auto leading-relaxed text-slate-700 whitespace-pre-line text-[11px]">
                                    ${analisisRisiko}
                                </div>
                            </div>
                        </div>
                    `,
                    width: '600px',
                    showCancelButton: true,
                    confirmButtonColor: '#4f46e5',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Buka Form Review & Keputusan',
                    cancelButtonText: 'Tutup'
                }).then((res) => {
                    if (res.isConfirmed) {
                        window.location.href = '<?= base_url('reviewer/review') ?>/' + kreditId;
                    }
                });
            })
            .catch(err => {
                Swal.fire('Error', 'Gagal memproses permintaan ke server.', 'error');
            });
        }

        // ==========================================
        // Modal Pop-up Laporan CAM AI & Live Sync
        // ==========================================
        let pengajuanDataStore = <?= json_encode($daftar_pengajuan ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        if (window.OtwSlikSync && typeof window.OtwSlikSync.initKomiteLiveSync === 'function') {
            window.OtwSlikSync.initKomiteLiveSync({
                basePath: '<?= rtrim((string)(parse_url(base_url(), PHP_URL_PATH) ?: ''), '/') ?>',
                endpoint: '/dashboard/komite-live',
                intervalMs: 4000,
                initialCount: <?= (int)count($daftar_pengajuan ?? []) ?>,
                canDelete: false,
                emptySubtitle: 'Daftar berkas nasabah yang diinput staf pengusul akan otomatis muncul di sini untuk ditinjau oleh Reviewer.',
                statIds: {
                    total: 'revStatTotal',
                    menunggu: 'revStatMenunggu',
                    disetujui: 'revStatDisetujui',
                    bersyarat: 'revStatBersyarat',
                    ditolak: 'revStatDitolak'
                },
                onItemsUpdated: function (items) {
                    pengajuanDataStore = items;
                },
                renderPagination: renderPagination
            });
        }

        function bukaModalHasilAI(kreditId) {
            const item = (pengajuanDataStore || []).find(x => x.kredit_id == kreditId);
            const judul = item ? `Laporan Hasil AI (CAM) - ${item.nomor_aplikasi || ''}` : 'Laporan Hasil AI (CAM)';
            const judulElem = document.getElementById('aiModalJudul');
            if (judulElem) judulElem.innerText = judul;

            const iframe = document.getElementById('iframeLaporanCAM');
            if (iframe) {
                iframe.src = '<?= base_url('pengajuan/cetak/') ?>/' + kreditId + '?modal=1';
            }
            const modal = document.getElementById('modalHasilAI');
            if (modal) {
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
            }
        }

        function tutupModalHasilAI() {
            const modal = document.getElementById('modalHasilAI');
            if (modal) {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }
            const iframe = document.getElementById('iframeLaporanCAM');
            if (iframe) {
                iframe.src = '';
            }
        }

        function cetakIframeLaporanAI() {
            const iframe = document.getElementById('iframeLaporanCAM');
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        }

        document.addEventListener('click', function(e) {
            const mAi = document.getElementById('modalHasilAI');
            if (mAi && e.target === mAi) {
                tutupModalHasilAI();
            }
        });
    </script>

    <!-- Modal Pop-up Laporan Analisa AI & Rekomendasi Komite Kredit -->
    <div id="modalHasilAI" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-1.5 sm:p-5 transition-all">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl max-h-[96vh] sm:max-h-[94vh] flex flex-col overflow-hidden border border-slate-200">
            <!-- Modal Header -->
            <div class="px-3.5 sm:px-5 py-2.5 sm:py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-2 sm:gap-3">
                <div class="flex items-center gap-2 sm:gap-2.5 min-w-0">
                    <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate" id="aiModalJudul">Laporan Hasil AI</h3>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 truncate hidden xs:block">Evaluasi Risiko 5C & Rekomendasi Komite</p>
                    </div>
                </div>
                
                <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                    <!-- Tombol Download / Cetak PDF -->
                    <button type="button" onclick="cetakIframeLaporanAI()"
                       class="inline-flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-4 py-1.5 sm:py-2 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-[11px] sm:text-xs font-bold rounded-xl transition shadow-xs cursor-pointer">
                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        <span class="hidden sm:inline">Cetak / Simpan PDF</span>
                        <span class="inline sm:hidden">Cetak PDF</span>
                    </button>
                    <!-- Tombol Tutup Modal -->
                    <button type="button" onclick="tutupModalHasilAI()" 
                            class="p-1.5 sm:p-2 rounded-xl hover:bg-slate-200 text-slate-400 hover:text-slate-700 transition cursor-pointer" title="Tutup Modal">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Modal Body: Iframe Halaman Laporan CAM Sesuai Screenshot -->
            <div class="flex-1 overflow-hidden bg-slate-100 p-0">
                <iframe id="iframeLaporanCAM" src="" class="w-full h-[78vh] border-0"></iframe>
            </div>
        </div>
    </div>
</body>
</html>
