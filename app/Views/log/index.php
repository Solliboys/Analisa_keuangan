<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Log Aktivitas Sistem') ?> | <?= esc($pengaturan_sistem['nama_aplikasi'] ?? 'OTW Approved') ?></title>
    <link rel="stylesheet" href="<?= asset_versioned_url('css/tailwind.min.css') ?>">
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="stylesheet" href="<?= base_url('libs/sweetalert2/sweetalert2.min.css') ?>">
    <script src="<?= base_url('libs/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }
    </style>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= asset_versioned_url('css/otw-portal.css') ?>">
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen flex flex-col">

<?php
    if (!isset($pengaturan_sistem)) {
        $pengaturan_sistem = \Config\Database::connect()->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
    }
    $namaWeb       = !empty($pengaturan_sistem['nama_aplikasi']) ? $pengaturan_sistem['nama_aplikasi'] : 'OTW Approved';
    $namaLembaga   = !empty($pengaturan_sistem['nama_lembaga']) ? $pengaturan_sistem['nama_lembaga'] : 'Portal Account Officer';
    $logoWeb       = !empty($pengaturan_sistem['logo_aplikasi']) ? $pengaturan_sistem['logo_aplikasi'] : 'img/logo-oap.png?v=2';
    $jabatanUser   = session()->get('jabatan') ?? ($jabatan ?? 'User');
    $roleBadgeText = esc($jabatanUser);

    // Inisial dinamis
    $words = preg_split("/[\s,_-]+/", trim($namaWeb));
    $initials = '';
    foreach ($words as $w) {
        if (!empty($w)) $initials .= mb_substr($w, 0, 1);
        if (mb_strlen($initials) >= 2) break;
    }
    if (empty($initials)) $initials = 'OT';
    $initials = strtoupper($initials);
?>
    <!-- Top Navigation Bar (Sama seperti Tampilan Pengajuan) -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="w-full px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 items-center">
                <div class="flex items-center gap-3">
                    <?php if (!empty($logoWeb)): ?>
                        <img src="<?= base_url($logoWeb) ?>" 
                             alt="<?= esc($namaWeb) ?>" 
                             class="w-10 h-10 object-contain rounded-xl border border-slate-200 bg-white p-1 shadow-xs shrink-0">
                    <?php else: ?>
                        <div class="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white font-extrabold text-sm shadow-sm shrink-0 tracking-wider">
                            <?= esc($initials) ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span class="text-lg font-bold text-slate-900 tracking-tight"><?= esc($namaWeb) ?></span>
                        <span class="text-xs block text-slate-500 font-medium"><?= esc($namaLembaga) ?></span>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <div class="text-right hidden sm:block">
                        <div class="text-sm font-bold text-slate-900 leading-tight"><?= esc($nama_lengkap) ?></div>
                        <span class="inline-flex items-center px-2 py-0.5 mt-0.5 rounded text-[11px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                            <?= $roleBadgeText ?>
                        </span>
                    </div>
                    <a href="<?= base_url('dashboard') ?>" class="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                        Dashboard
                    </a>

                    <!-- Profile Avatar & Dropdown -->
                    <div class="relative" id="userProfileDropdown">
                        <?php
                            $fotoProfil = session()->get('foto');
                            if (empty($fotoProfil) && session()->get('user_id')) {
                                $uRow = \Config\Database::connect()->table('users')->select('foto')->where('id', session()->get('user_id'))->get()->getRowArray();
                                $fotoProfil = $uRow['foto'] ?? '';
                            }
                            $fallbackAvatar = avatar_data_uri($nama_lengkap ?? 'User', '#7c3aed');
                            $avatarSrc = !empty($fotoProfil) ? base_url($fotoProfil) : $fallbackAvatar;
                        ?>
                        <button type="button" onclick="toggleProfileDropdown(event)" class="flex items-center gap-1.5 p-0.5 rounded-full hover:ring-2 hover:ring-purple-400 focus:ring-2 focus:ring-purple-500 transition cursor-pointer">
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
                                <p class="text-[10px] text-slate-400"><?= $roleBadgeText ?></p>
                            </div>
                            
                            <a href="<?= base_url('profil') ?>" class="w-full text-left px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-purple-50 hover:text-purple-700 transition flex items-center gap-2.5">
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

    <!-- Main Content -->
    <main class="flex-1 w-full px-4 sm:px-6 lg:px-8 py-6">

        <!-- Tombol Kembali di Sebelah Kiri Atas Judul -->
        <div class="mb-4">
            <a href="<?= base_url('dashboard') ?>" 
               class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 hover:text-slate-900 font-bold text-xs rounded-xl shadow-xs transition" title="Kembali ke Dashboard">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                <span>Kembali</span>
            </a>
        </div>

        <!-- Action Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center text-lg shadow-2xs border border-purple-200">
                        📜
                    </span>
                    <span>Log Aktivitas Sistem & Audit Trail</span>
                </h1>
                <p class="text-sm text-slate-500 mt-1">Pemantauan riwayat jejak audit operasional, analisis risiko, dan aktivitas sistem secara real-time.</p>
            </div>

            <!-- Tombol Download & Dropdown Filter Rentang Waktu -->
            <?php
                $curRentang    = (string) ($filter_rentang ?? 'semua');
                $curTglMulai   = (string) ($filter_tgl_mulai ?? '');
                $curTglSelesai = (string) ($filter_tgl_selesai ?? '');
                $curSearch     = (string) ($filter_q ?? '');
                $logDlQuery    = http_build_query(array_filter([
                    'q'           => $curSearch,
                    'rentang'     => ($curRentang !== 'semua') ? $curRentang : '',
                    'tgl_mulai'   => ($curRentang === 'custom') ? $curTglMulai : '',
                    'tgl_selesai' => ($curRentang === 'custom') ? $curTglSelesai : '',
                ], static fn($v): bool => $v !== ''));
            ?>
            <form id="formFilterLog" method="GET" action="<?= base_url('log') ?>" class="flex flex-wrap items-center gap-2.5">
                <input type="hidden" name="q" id="hiddenFilterQ" value="<?= esc($curSearch) ?>">

                <!-- Tombol Download CSV/Excel -->
                <a href="<?= base_url('log/download') . ($logDlQuery !== '' ? '?' . esc($logDlQuery) : '') ?>"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-purple-700 font-bold text-xs rounded-xl shadow-xs transition" title="Download Ekspor Data Log (CSV/Excel)">
                    <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    <span>Download</span>
                </a>

                <!-- Dropdown Filter Rentang Waktu (Persis seperti yang di pengajuan) -->
                <div class="relative min-w-[200px]">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-purple-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <select id="filterRentangWaktu" name="rentang" onchange="handleRentangChange()"
                            class="w-full pl-10 pr-9 py-2.5 text-xs font-bold text-slate-800 bg-white border border-slate-300 rounded-xl appearance-none shadow-xs focus:ring-2 focus:ring-purple-100 focus:border-purple-500 transition outline-none cursor-pointer">
                        <option value="semua" <?= $curRentang === 'semua' ? 'selected' : '' ?>>Semua Rentang Waktu</option>
                        <option value="hari_ini" <?= $curRentang === 'hari_ini' ? 'selected' : '' ?>>Hari Ini</option>
                        <option value="7_hari" <?= $curRentang === '7_hari' ? 'selected' : '' ?>>7 Hari Terakhir</option>
                        <option value="30_hari" <?= $curRentang === '30_hari' ? 'selected' : '' ?>>30 Hari Terakhir</option>
                        <option value="bulan_ini" <?= $curRentang === 'bulan_ini' ? 'selected' : '' ?>>Bulan Ini</option>
                        <option value="bulan_lalu" <?= $curRentang === 'bulan_lalu' ? 'selected' : '' ?>>Bulan Lalu</option>
                        <option value="tahun_ini" <?= $curRentang === 'tahun_ini' ? 'selected' : '' ?>>Tahun Ini</option>
                        <option value="custom" <?= $curRentang === 'custom' ? 'selected' : '' ?>>Kustom Rentang Tanggal...</option>
                    </select>
                    <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                </div>

                <!-- Input Kustom Rentang Tanggal -->
                <div id="customDateRangeBox" class="<?= $curRentang === 'custom' ? '' : 'hidden' ?> flex items-center gap-1.5 bg-white border border-slate-300 rounded-xl px-2.5 py-1.5 shadow-xs">
                    <input type="date" id="tglMulai" name="tgl_mulai" value="<?= esc($curTglMulai) ?>" onchange="submitFilterLog()" class="text-xs font-semibold text-slate-700 outline-none border-none bg-transparent cursor-pointer" title="Tanggal Mulai">
                    <span class="text-xs text-slate-400 font-bold">&ndash;</span>
                    <input type="date" id="tglSelesai" name="tgl_selesai" value="<?= esc($curTglSelesai) ?>" onchange="submitFilterLog()" class="text-xs font-semibold text-slate-700 outline-none border-none bg-transparent cursor-pointer" title="Tanggal Selesai">
                </div>
            </form>
        </div>

        <!-- Summary Stats Cards (Format Mirip Pengajuan) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Log Tercatat</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($total_logs ?? 0) ?></div>
                <div class="text-xs text-slate-400 mt-1">Seluruh audit kejadian di sistem</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-purple-600 uppercase tracking-wider">Aktivitas Hari Ini</div>
                <div class="text-2xl font-extrabold text-purple-700 mt-1"><?= number_format($today_logs ?? 0) ?></div>
                <div class="text-xs text-slate-400 mt-1">Kejadian audit pada hari ini</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-emerald-600 uppercase tracking-wider">Status Berhasil</div>
                <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= number_format($success_logs ?? 0) ?></div>
                <div class="text-xs text-slate-400 mt-1">Operasi sukses (SUCCESS &bull; INFO)</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-amber-600 uppercase tracking-wider">Peringatan & Isu</div>
                <div class="text-2xl font-extrabold text-amber-700 mt-1"><?= number_format($warning_logs ?? 0) ?></div>
                <div class="text-xs text-slate-400 mt-1">Status WARNING / DANGER / ERROR</div>
            </div>
        </div>

        <!-- Table Card: Riwayat Log Aktivitas Komprehensif -->
        <?php
            $totalFilteredLog = (int) ($total_filtered ?? count($daftar_log ?? []));
            $curPageLog       = max(1, (int) ($current_page ?? 1));
            $perPageLog       = max(1, (int) ($per_page ?? 15));
            $totalPagesLog    = max(1, (int) ($total_pages ?? 1));
            $startRowLog      = $totalFilteredLog > 0 ? (($curPageLog - 1) * $perPageLog) + 1 : 0;
            $endRowLog        = $totalFilteredLog > 0 ? min($curPageLog * $perPageLog, $totalFilteredLog) : 0;

            $buildPublicLogUrl = static function (int $targetPage) use ($curSearch, $curRentang, $curTglMulai, $curTglSelesai): string {
                $params = array_filter([
                    'q'           => $curSearch,
                    'rentang'     => ($curRentang !== 'semua') ? $curRentang : '',
                    'tgl_mulai'   => ($curRentang === 'custom') ? $curTglMulai : '',
                    'tgl_selesai' => ($curRentang === 'custom') ? $curTglSelesai : '',
                ], static fn($v): bool => $v !== '');
                if ($targetPage > 1) {
                    $params['page'] = $targetPage;
                }
                $qs = http_build_query($params);
                return base_url('log') . ($qs !== '' ? '?' . $qs : '');
            };
        ?>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <div class="relative flex-1 sm:w-80">
                        <input type="text" id="searchInput" value="<?= esc($curSearch) ?>" placeholder="Cari nama pengguna, modul, aktivitas, IP..."
                               class="w-full pl-9 pr-3 py-2 text-xs font-medium border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-100 focus:border-purple-500 transition">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>
                    <button type="button" onclick="submitFilterLog()" class="px-3.5 py-2 bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold rounded-xl transition cursor-pointer shrink-0">
                        Cari
                    </button>
                    <?php if ($curSearch !== '' || $curRentang !== 'semua'): ?>
                        <a href="<?= base_url('log') ?>" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold rounded-xl transition shrink-0" title="Reset Filter">
                            ✕
                        </a>
                    <?php endif; ?>
                </div>
                <div class="text-xs text-slate-500 font-medium tabular-nums">
                    Total <span id="countDisplay" class="font-bold text-slate-800"><?= number_format($totalFilteredLog, 0, ',', '.') ?></span> aktivitas
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-600" id="tabelLog">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-700 uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4 w-12 text-center">No</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Waktu Kejadian</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Pengguna &amp; IP</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Modul</th>
                            <th class="py-3.5 px-4">Deskripsi Aktivitas</th>
                            <th class="py-3.5 px-4 text-center whitespace-nowrap">Status</th>
                            <th class="py-3.5 px-4 text-center whitespace-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-normal text-xs">
                        <?php if (empty($daftar_log)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-12 text-slate-400">
                                    <div class="w-12 h-12 mx-auto mb-3 text-slate-300">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    </div>
                                    <p class="font-medium text-slate-600">Belum ada data log aktivitas yang tercatat.</p>
                                    <p class="text-xs text-slate-400 mt-1">Setiap operasi pengguna dan sistem akan secara otomatis direkam di sini.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                                $no = max(1, $startRowLog);
                                foreach ($daftar_log as $row): 
                                    $stUpper = strtoupper((string) ($row['status'] ?? 'SUCCESS'));
                                    $stBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                    if ($stUpper === 'WARNING' || $stUpper === 'PENDING') $stBadge = 'bg-amber-50 text-amber-700 border-amber-200';
                                    elseif ($stUpper === 'DANGER' || $stUpper === 'ERROR') $stBadge = 'bg-rose-50 text-rose-700 border-rose-200';
                                    elseif ($stUpper === 'INFO') $stBadge = 'bg-blue-50 text-blue-700 border-blue-200';

                                    $rawCreated = (string) ($row['created_at'] ?? '');
                                    $rowTs      = $rawCreated !== '' ? strtotime($rawCreated) : false;
                                    $tglAttr    = $rowTs ? date('Y-m-d', $rowTs) : '';
                                    $tglText    = $rowTs ? date('d M Y', $rowTs) : '-';
                                    $jamText    = $rowTs ? (date('H:i:s', $rowTs) . ' WIB') : '-';
                            ?>
                                <tr class="hover:bg-slate-50 transition" data-tanggal="<?= esc($tglAttr) ?>">
                                    <!-- No -->
                                    <td class="py-3 px-4 text-center text-slate-400 font-medium">
                                        <?= $no++ ?>
                                    </td>

                                    <!-- Waktu -->
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <div class="font-mono-code font-bold text-slate-800 text-[11px]">
                                            <?= esc($tglText) ?>
                                        </div>
                                        <div class="font-mono-code text-[10px] text-slate-400">
                                            <?= esc($jamText) ?>
                                        </div>
                                    </td>

                                    <!-- Pengguna & IP -->
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <div class="font-bold text-slate-900 text-xs"><?= esc((string) ($row['nama_user'] ?? 'System')) ?></div>
                                        <div class="text-[10px] text-slate-400 font-mono-code flex items-center gap-1.5 mt-0.5">
                                            <span><?= esc((string) ($row['role'] ?? '-')) ?></span>
                                            <?php if (!empty($row['ip_address'])): ?>
                                                <span class="text-slate-300">&bull;</span>
                                                <span><?= esc((string) $row['ip_address']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Modul -->
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                            <?= esc((string) ($row['modul'] ?? 'SISTEM')) ?>
                                        </span>
                                    </td>

                                    <!-- Aktivitas -->
                                    <td class="py-3 px-4 text-slate-700 max-w-[360px]" title="<?= esc((string) ($row['aktivitas'] ?? '')) ?>">
                                        <div class="font-medium text-xs leading-relaxed">
                                            <?= esc((string) ($row['aktivitas'] ?? '-')) ?>
                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $stBadge ?>">
                                            <?= esc($stUpper) ?>
                                        </span>
                                    </td>

                                    <!-- Aksi: Detail -->
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        <button type="button"
                                                onclick="bukaDetailLog(<?= (int) ($row['id'] ?? 0) ?>)"
                                                class="px-2.5 py-1 bg-purple-50 text-purple-700 hover:bg-purple-100 border border-purple-200 text-xs font-bold rounded-lg transition cursor-pointer" title="Lihat Detail Payload">
                                            Detail
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalFilteredLog > 0): ?>
            <div class="px-4 sm:px-5 py-3.5 border-t border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <div class="tabular-nums text-center sm:text-left">
                    Menampilkan <span class="font-bold text-slate-800"><?= number_format($startRowLog, 0, ',', '.') ?></span> &minus; <span class="font-bold text-slate-800"><?= number_format($endRowLog, 0, ',', '.') ?></span> dari <span class="font-bold text-slate-800"><?= number_format($totalFilteredLog, 0, ',', '.') ?></span> aktivitas
                </div>
                <?php if ($totalPagesLog > 1): ?>
                <div class="inline-flex items-center gap-1 flex-wrap justify-center sm:justify-end">
                    <?php if ($curPageLog > 1): ?>
                        <a href="<?= esc($buildPublicLogUrl($curPageLog - 1)) ?>" class="px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold transition bg-white hover:bg-slate-50 text-slate-700">Sebelumnya</a>
                    <?php else: ?>
                        <span class="px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold opacity-40 cursor-not-allowed bg-slate-100 text-slate-400">Sebelumnya</span>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPagesLog; $i++): ?>
                        <?php if ($i === 1 || $i === $totalPagesLog || ($i >= $curPageLog - 1 && $i <= $curPageLog + 1)): ?>
                            <?php if ($i === $curPageLog): ?>
                                <span class="min-w-[28px] h-7 px-1.5 inline-flex items-center justify-center text-xs rounded-md font-bold bg-purple-600 text-white"><?= $i ?></span>
                            <?php else: ?>
                                <a href="<?= esc($buildPublicLogUrl($i)) ?>" class="min-w-[28px] h-7 px-1.5 inline-flex items-center justify-center text-xs rounded-md font-bold transition bg-white border border-slate-200 hover:bg-slate-50 text-slate-700"><?= $i ?></a>
                            <?php endif; ?>
                        <?php elseif ($i === $curPageLog - 2 || $i === $curPageLog + 2): ?>
                            <span class="px-1 text-slate-400 font-bold">...</span>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($curPageLog < $totalPagesLog): ?>
                        <a href="<?= esc($buildPublicLogUrl($curPageLog + 1)) ?>" class="px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold transition bg-white hover:bg-slate-50 text-slate-700">Selanjutnya</a>
                    <?php else: ?>
                        <span class="px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold opacity-40 cursor-not-allowed bg-slate-100 text-slate-400">Selanjutnya</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

    </main>

    <!-- Footer (Sama dengan Tampilan Pengajuan) -->
    <footer class="bg-white border-t border-slate-200 py-4 mt-auto">
        <div class="w-full px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-500">
            &copy; <?= date('Y') ?> <?= esc($namaWeb) ?>. Audit log terenkripsi & tersimpan permanen di database.
        </div>
    </footer>

    <script>
        const PUBLIC_LOG_DETAIL_URL = <?= json_encode(base_url('log/detail')) ?>;

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function submitFilterLog() {
            const form = document.getElementById('formFilterLog');
            const searchInput = document.getElementById('searchInput');
            const hiddenQ = document.getElementById('hiddenFilterQ');
            if (hiddenQ && searchInput) {
                hiddenQ.value = searchInput.value.trim();
            }
            if (form) form.submit();
        }

        function handleRentangChange() {
            const rentang = document.getElementById('filterRentangWaktu')?.value || 'semua';
            const customBox = document.getElementById('customDateRangeBox');
            if (rentang === 'custom') {
                customBox?.classList.remove('hidden');
                const tglM = document.getElementById('tglMulai')?.value;
                const tglS = document.getElementById('tglSelesai')?.value;
                if (tglM || tglS) submitFilterLog();
            } else {
                customBox?.classList.add('hidden');
                submitFilterLog();
            }
        }

        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    submitFilterLog();
                }
            });
        }

        // Buka Detail Modal Log
        function bukaDetailLog(id) {
            if (!id) return;
            Swal.fire({
                title: 'Memuat Detail Log...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch(PUBLIC_LOG_DETAIL_URL + '/' + encodeURIComponent(id), {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(async res => {
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.status || !json.data) {
                    throw new Error((json && json.message) || 'Detail log tidak ditemukan.');
                }
                return json;
            })
            .then(res => {
                const d = res.data;
                let payloadHtml = '<span class="text-slate-400 italic font-mono text-[11px]">Tidak ada payload tambahan.</span>';
                if (d.detail) {
                    try {
                        const parsed = JSON.parse(d.detail);
                        payloadHtml = `<pre class="bg-slate-900 text-slate-100 p-3 rounded-xl font-mono-code text-[11px] overflow-x-auto max-h-56">${escapeHtml(JSON.stringify(parsed, null, 2))}</pre>`;
                    } catch (e) {
                        payloadHtml = `<div class="bg-slate-50 p-3 rounded-xl border border-slate-200 font-mono-code text-[11px] text-slate-700 whitespace-pre-wrap">${escapeHtml(d.detail)}</div>`;
                    }
                }

                const uaFull = d.user_agent ? String(d.user_agent) : '';
                const uaShort = uaFull ? (uaFull.length > 35 ? uaFull.substring(0, 35) + '...' : uaFull) : '-';

                Swal.fire({
                    title: `<div class="text-base font-bold text-slate-900 flex items-center justify-center gap-2">
                                <span>📜 Detail Audit Log #${escapeHtml(d.id)}</span>
                            </div>`,
                    html: `
                        <div class="text-left space-y-3 text-xs">
                            <div class="grid grid-cols-2 gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                                <div><span class="text-slate-400 font-medium block text-[10px]">WAKTU:</span><strong class="text-slate-800">${escapeHtml(d.created_at || '-')}</strong></div>
                                <div><span class="text-slate-400 font-medium block text-[10px]">PENGGUNA:</span><strong class="text-slate-800">${escapeHtml(d.nama_user || 'System')}</strong> (${escapeHtml(d.role || '-')})</div>
                                <div><span class="text-slate-400 font-medium block text-[10px]">MODUL:</span><strong class="text-purple-700">${escapeHtml(d.modul || '-')}</strong></div>
                                <div><span class="text-slate-400 font-medium block text-[10px]">STATUS:</span><strong class="text-slate-800">${escapeHtml(d.status || '-')}</strong></div>
                                <div><span class="text-slate-400 font-medium block text-[10px]">IP ADDRESS:</span><span class="font-mono text-slate-700">${escapeHtml(d.ip_address || '-')}</span></div>
                                <div><span class="text-slate-400 font-medium block text-[10px]">PERANGKAT:</span><span class="text-slate-600 truncate block" title="${escapeHtml(uaFull || '-')}">${escapeHtml(uaShort)}</span></div>
                            </div>
                            <div>
                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Aktivitas:</span>
                                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-slate-800 font-semibold leading-relaxed">
                                    ${escapeHtml(d.aktivitas || '-')}
                                </div>
                            </div>
                            <div>
                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Payload / Detail JSON:</span>
                                ${payloadHtml}
                            </div>
                        </div>
                    `,
                    width: '620px',
                    confirmButtonText: 'Tutup',
                    confirmButtonColor: '#7c3aed'
                });
            })
            .catch(err => {
                Swal.fire('Error', err.message || 'Gagal memuat detail log dari server.', 'error');
            });
        }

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
    </script>
</body>
</html>
