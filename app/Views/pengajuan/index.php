<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | OTW Approved</title>
    <link rel="stylesheet" href="<?= asset_versioned_url('css/tailwind.min.css') ?>">
    <link rel="stylesheet" href="<?= base_url('libs/sweetalert2/sweetalert2.min.css') ?>">
    <script src="<?= base_url('libs/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        @media print {
            body > *:not(#printPreviewSheet) { display: none !important; }
            #printPreviewSheet { display: block !important; background: #fff !important; color: #0f172a !important; }
            @page { size: A4 landscape; margin: 10mm; }
        }
    </style>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= asset_versioned_url('css/otw-portal.css') ?>">
    <script src="<?= asset_versioned_url('js/otw-slik-sync.js', true) ?>"></script>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen flex flex-col">

<?php
    if (!isset($pengaturan_sistem)) {
        $pengaturan_sistem = \Config\Database::connect()->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
    }
    $namaWeb       = !empty($pengaturan_sistem['nama_aplikasi']) ? $pengaturan_sistem['nama_aplikasi'] : 'OTW Approved';
    $namaLembaga   = !empty($pengaturan_sistem['nama_lembaga']) ? $pengaturan_sistem['nama_lembaga'] : 'Portal Account Officer';
    $logoWeb       = !empty($pengaturan_sistem['logo_aplikasi']) ? $pengaturan_sistem['logo_aplikasi'] : 'img/logo-oap.png?v=2';
    $isPengusul    = strtolower(trim($jabatan ?? '')) === 'pengusul';
    $roleBadgeText = $isPengusul ? 'Petugas Pengusul' : esc($jabatan);

    // Hak akses tombol hapus & visibilitas Draft per peran
    $userRole = strtolower(trim($jabatan ?? session()->get('jabatan') ?? ''));
    $canDelete = (strpos($userRole, 'ceo') !== false || strpos($userRole, 'direk') !== false || $userRole === 'superadmin' || $userRole === 'admin');
    $hideDraftRole = isset($hide_draft_role) ? (bool)$hide_draft_role : (strpos($userRole, 'review') !== false || isCeoOrDirekturJabatan($userRole));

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
    <!-- Top Navigation Bar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 items-center gap-3 min-w-0">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <?php if (!empty($logoWeb)): ?>
                        <img src="<?= base_url($logoWeb) ?>"
                             alt="<?= esc($namaWeb) ?>"
                             class="w-9 h-9 sm:w-10 sm:h-10 object-contain rounded-xl border border-slate-200 bg-white p-1 shadow-xs shrink-0">
                    <?php else: ?>
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white font-extrabold text-sm shadow-sm shrink-0 tracking-wider">
                            <?= esc($initials) ?>
                        </div>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <span class="text-base sm:text-lg font-bold text-slate-900 tracking-tight truncate block"><?= esc($namaWeb) ?></span>
                        <span class="text-[11px] sm:text-xs block text-slate-500 font-medium truncate"><?= esc($namaLembaga) ?></span>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <div class="text-right hidden sm:block">
                        <div class="text-sm font-bold text-slate-900 leading-tight"><?= esc($nama_lengkap) ?></div>
                        <span class="inline-flex items-center px-2 py-0.5 mt-0.5 rounded text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                            <?= $roleBadgeText ?>
                        </span>
                    </div>
                    <a href="<?= base_url('dashboard') ?>" class="px-2.5 sm:px-3.5 py-1.5 sm:py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition whitespace-nowrap">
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
                            $fallbackAvatar = avatar_data_uri($nama_lengkap ?? 'AO', '#2563eb');
                            $avatarSrc = !empty($fotoProfil) ? base_url($fotoProfil) : $fallbackAvatar;
                        ?>
                        <button type="button" onclick="toggleProfileDropdown(event)" class="flex items-center gap-1 sm:gap-1.5 p-0.5 rounded-full hover:ring-2 hover:ring-blue-400 focus:ring-2 focus:ring-blue-500 transition cursor-pointer">
                            <img src="<?= esc($avatarSrc) ?>"
                                 onerror="this.onerror=null; this.src='<?= esc($fallbackAvatar) ?>';"
                                 alt="Foto Profil"
                                 class="w-9 h-9 sm:w-10 sm:h-10 rounded-full object-cover border-2 border-white shadow-sm ring-1 ring-slate-200">
                            <svg class="w-3.5 h-3.5 text-slate-400 hover:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>

                        <!-- Dropdown Menu (Edit Profil & Logout) -->
                        <div id="dropdownMenuProfil" class="hidden absolute right-0 mt-2 w-48 bg-white rounded-2xl shadow-xl border border-slate-200 py-1.5 z-50 animate-in fade-in duration-150">
                            <div class="px-4 py-2 border-b border-slate-100 sm:hidden">
                                <p class="text-xs font-bold text-slate-800 truncate"><?= esc($nama_lengkap) ?></p>
                                <p class="text-[10px] text-slate-400"><?= $roleBadgeText ?></p>
                            </div>
                            
                            <a href="<?= base_url('profil') ?>" class="w-full text-left px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700 transition flex items-center gap-2.5">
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
    <main class="w-full max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6 flex-1 min-w-0">
        
        <!-- Flash Messages -->
        <?php if (session()->getFlashdata('success')): ?>
            <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center justify-between">
                <span><?= session()->getFlashdata('success') ?></span>
                <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 font-bold">&times;</button>
            </div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?>
            <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm flex items-center justify-between">
                <span><?= session()->getFlashdata('error') ?></span>
                <button onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-800 font-bold">&times;</button>
            </div>
        <?php endif; ?>

        <!-- Tombol Kembali di Sebelah Kiri Atas Judul -->
        <div class="mb-4">
            <a href="<?= base_url('dashboard') ?>" 
               class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 hover:text-slate-900 font-bold text-xs rounded-xl shadow-xs transition" title="Kembali ke Dashboard">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                <span>Kembali</span>
            </a>
        </div>

        <!-- Action Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 sm:mb-8">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">Daftar Pengajuan Kredit (CAM)</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Kelola data pembiayaan, evaluasi profil risiko, dan cetak credit memo.</p>
            </div>
            <!-- Tombol Preview / Download PDF & Filter Rentang Waktu -->
            <div class="flex flex-wrap items-center gap-2.5 w-full md:w-auto sm:justify-end">
                <!-- Tombol Preview & Download PDF -->
                <button type="button" onclick="bukaPreviewPdfPengajuan()"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-xs rounded-xl shadow-xs transition cursor-pointer shrink-0"
                        title="Lihat Preview & Download Laporan PDF">
                    <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                    </svg>
                    <span>Download PDF</span>
                </button>

                <!-- Dropdown Filter Rentang Waktu -->
                <div class="relative flex-1 sm:flex-none min-w-0 sm:w-56">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-blue-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <select id="filterRentangWaktu" onchange="filterTabelPengajuan(true)"
                            class="w-full pl-10 pr-9 py-2.5 text-xs font-bold text-slate-800 bg-white border border-slate-300 rounded-xl appearance-none shadow-xs focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition outline-none cursor-pointer">
                        <option value="semua">Semua Rentang Waktu</option>
                        <option value="hari_ini">Hari Ini</option>
                        <option value="7_hari">7 Hari Terakhir</option>
                        <option value="30_hari">30 Hari Terakhir</option>
                        <option value="bulan_ini">Bulan Ini</option>
                        <option value="bulan_lalu">Bulan Lalu</option>
                        <option value="tahun_ini">Tahun Ini</option>
                        <option value="custom">Kustom Rentang Tanggal...</option>
                    </select>
                    <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                </div>

                <!-- Input Kustom Rentang Tanggal (Responsif tanpa konflik class hidden + flex) -->
                <div id="customDateRangeBox" class="hidden w-full sm:w-auto">
                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-1.5 bg-white border border-slate-300 rounded-xl px-2.5 py-1.5 shadow-xs">
                        <span class="text-[11px] font-bold text-slate-400 px-1">Dari</span>
                        <input type="date" id="tglMulai" onchange="filterTabelPengajuan(true)"
                               class="text-xs font-semibold text-slate-700 outline-none border border-slate-200 rounded-lg px-2 py-1 bg-slate-50/70 focus:border-blue-500 focus:bg-white cursor-pointer flex-1 sm:flex-none"
                               title="Tanggal Mulai">
                        <span class="text-xs text-slate-400 font-bold">&ndash;</span>
                        <input type="date" id="tglSelesai" onchange="filterTabelPengajuan(true)"
                               class="text-xs font-semibold text-slate-700 outline-none border border-slate-200 rounded-lg px-2 py-1 bg-slate-50/70 focus:border-blue-500 focus:bg-white cursor-pointer flex-1 sm:flex-none"
                               title="Tanggal Selesai">
                        <button type="button" onclick="resetCustomDateRange()"
                                class="px-2 py-1 text-[11px] font-bold text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer"
                                title="Bersihkan Tanggal Kustom">&times;</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Stats Cards -->
        <?php
            $totalPengajuan = count($daftar_kredit);
            $totalPlafon = 0;
            $approvedCount = 0;
            $processCount = 0;
            $processKeys = $hideDraftRole ? ['diajukan', 'menunggu_ceo', 'revisi'] : ['draft', 'diajukan', 'menunggu_ceo', 'revisi'];

            $roleUser = strtolower(session()->get('jabatan') ?? '');
            $currentUserId = (int)session()->get('user_id');
            $isCeoOrDirektur = isCeoOrDirekturJabatan($roleUser);
            $isExecutiveOrAdmin = ($roleUser === 'superadmin' || $roleUser === 'admin' || $isCeoOrDirektur);
            $isSlikUser = (strpos($roleUser, 'slik') !== false);
            $isReviewerRole = (strpos($roleUser, 'review') !== false);

            $preparedRows = [];
            foreach ($daftar_kredit as $row) {
                $totalPlafon += (float)($row['plafon_pengajuan'] ?? 0);
                $stMeta = $row['status_meta'] ?? getStatusPengajuanMeta($row);
                $stKey  = $stMeta['key'];
                if (in_array($stKey, ['disetujui', 'bersyarat'], true)) {
                    $approvedCount++;
                }
                if (in_array($stKey, $processKeys, true)) {
                    $processCount++;
                }

                $jdRaw = $row['jenis_debitur'] ?? '';
                $tipeKey = $row['tipe_debitur_key'] ?? ((!empty($jdRaw) && (stripos($jdRaw, 'badan') !== false || stripos($jdRaw, 'pt') !== false || stripos($jdRaw, 'cv') !== false || stripos($jdRaw, 'koperasi') !== false || stripos($jdRaw, 'yayasan') !== false || stripos($jdRaw, 'firma') !== false)) ? 'badan_usaha' : 'perorangan');
                $isBadan = ($tipeKey === 'badan_usaha');

                $rawCreated = !empty($row['created_at']) ? (string)$row['created_at'] : '';
                $tsCreated  = $rawCreated !== '' ? strtotime($rawCreated) : false;
                $tglIso     = $row['tanggal_iso'] ?? ($tsCreated !== false ? date('Y-m-d', $tsCreated) : '');
                $tglDisplay = $row['tanggal_display'] ?? ($tsCreated !== false ? date('d M Y', $tsCreated) : '-');

                $isPengusulOwner = (strpos($roleUser, 'pengusul') !== false || strpos($roleUser, 'ao') !== false) && (!empty($row['user_id']) ? (int)$row['user_id'] === $currentUserId : true);
                $isLockedFinal = isPengajuanTerkunciUntukPengusul($row);
                $isLockedForPengusul = !$isExecutiveOrAdmin && !$isReviewerRole && $isLockedFinal;
                $canDeleteRow = $isLockedFinal ? $isCeoOrDirektur : ($isExecutiveOrAdmin || $isPengusulOwner);

                $plafonStr = 'Rp ' . number_format((float)($row['plafon_pengajuan'] ?? 0), 0, ',', '.');
                $searchHaystack = $row['search_haystack'] ?? strtolower(implode(' ', [
                    $tglDisplay,
                    $row['nomor_aplikasi'] ?? '',
                    $row['tipe_aplikasi'] ?? 'Fasilitas Baru',
                    $row['nama_debitur'] ?? '',
                    $row['nama_usaha'] ?? '',
                    $row['jenis_debitur'] ?? '',
                    $isBadan ? 'Badan Usaha' : 'Perorangan',
                    $plafonStr,
                    $row['skema_pembayaran'] ?? 'Balloon',
                    (string)($row['tenor_bulan'] ?? 12) . ' Bulan',
                    $row['jenis_jaminan'] ?? 'On Hand',
                    $stMeta['label'],
                ]));

                $preparedRows[] = [
                    'raw'                   => $row,
                    'kredit_id'             => (int)$row['kredit_id'],
                    'st_meta'               => $stMeta,
                    'st_key'                => $stKey,
                    'is_badan'              => $isBadan,
                    'tipe_key'              => $tipeKey,
                    'tgl_iso'               => $tglIso,
                    'tgl_display'           => $tglDisplay,
                    'plafon_num'            => (float)($row['plafon_pengajuan'] ?? 0),
                    'plafon_str'            => $plafonStr,
                    'is_locked_for_pengusul'=> $isLockedForPengusul,
                    'can_delete'            => $canDeleteRow,
                    'search_haystack'       => $searchHaystack,
                ];
            }

            $renderActionButtons = static function (array $item) use ($isSlikUser, $isReviewerRole): string {
                $row = $item['raw'];
                $kid = $item['kredit_id'];
                $statusLabel = $item['st_meta']['label'];
                ob_start();
                ?>
                <?php if ($isSlikUser): ?>
                    <a href="<?= base_url('slik/verifikasi/' . $kid) ?>"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg transition shadow-2xs"
                       title="Verifikasi SLIK Debitur">
                        <svg class="w-3.5 h-3.5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>Verifikasi SLIK</span>
                    </a>
                <?php else: ?>
                    <button type="button"
                            onclick="bukaModalHasilReview(<?= $kid ?>)"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-purple-50 text-purple-700 hover:bg-purple-100 hover:text-purple-800 border border-purple-200/70 text-xs font-bold rounded-lg transition shadow-2xs cursor-pointer"
                            title="Lihat Keputusan & Catatan Reviewer">
                        <svg class="w-3.5 h-3.5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>Review</span>
                    </button>

                    <?php if ($isReviewerRole): ?>
                        <a href="<?= base_url('reviewer/review/' . $kid) ?>"
                           class="inline-flex items-center px-2.5 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-bold rounded-lg transition border border-indigo-200/70"
                           title="Buka Halaman Review Komite">
                            Review
                        </a>
                    <?php elseif ($item['is_locked_for_pengusul']): ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-slate-100 text-slate-500 text-xs font-semibold rounded-lg border border-slate-200 select-none"
                              title="Pengajuan sudah diputuskan <?= esc($statusLabel) ?> oleh CEO dan tidak dapat diedit lagi">
                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                            <span>Terkunci</span>
                        </span>
                    <?php else: ?>
                        <a href="<?= base_url('pengajuan/edit/' . $kid) ?>"
                           class="inline-flex items-center px-2.5 py-1.5 bg-blue-50 text-blue-700 hover:bg-blue-100 text-xs font-bold rounded-lg transition border border-blue-200/50"
                           title="Buka / Edit Analisa">
                            Edit Form
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($item['can_delete']): ?>
                    <button type="button"
                            onclick="hapusPengajuan(<?= $kid ?>, '<?= esc($row['nomor_aplikasi'], 'js') ?>')"
                            class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer"
                            title="Hapus">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    </button>
                <?php endif; ?>
                <?php
                return (string)ob_get_clean();
            };
        ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4 mb-6 sm:mb-8">
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Aplikasi</div>
                <div class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-1 tabular-nums" id="statTotalAplikasi"><?= number_format($totalPengajuan, 0, ',', '.') ?></div>
                <div class="text-xs text-slate-400 mt-1" id="statTotalAplikasiSub">Berkas terdaftar di sistem</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm min-w-0">
                <div class="text-xs font-bold text-blue-600 uppercase tracking-wider">Total Plafon Diajukan</div>
                <div class="text-lg sm:text-2xl font-extrabold text-blue-700 mt-1 tabular-nums break-words" id="statTotalPlafon">Rp <?= number_format($totalPlafon, 0, ',', '.') ?></div>
                <div class="text-xs text-slate-400 mt-1">Akumulasi aplikasi tampil</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-emerald-600 uppercase tracking-wider">Disetujui Komite</div>
                <div class="text-xl sm:text-2xl font-extrabold text-emerald-700 mt-1 tabular-nums" id="statDisetujuiKomite"><?= number_format($approvedCount, 0, ',', '.') ?></div>
                <div class="text-xs text-slate-400 mt-1">Siap proses akad & pencairan</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm">
                <div class="text-xs font-bold text-amber-600 uppercase tracking-wider"><?= $hideDraftRole ? 'Dalam Analisa / Proses' : 'Draft / Dalam Analisa' ?></div>
                <div class="text-xl sm:text-2xl font-extrabold text-amber-700 mt-1 tabular-nums" id="statDalamProses"><?= number_format($processCount, 0, ',', '.') ?></div>
                <div class="text-xs text-slate-400 mt-1"><?= $hideDraftRole ? 'Diajukan, menunggu CEO, atau revisi' : 'Menunggu finalisasi data' ?></div>
            </div>
        </div>

        <!-- Table / Responsive Card Container -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full lg:w-auto">
                    <!-- Search Box -->
                    <div class="relative w-full sm:w-72">
                        <input type="search" id="searchInput" placeholder="Cari nomor CAM, debitur, usaha..."
                               class="w-full pl-9 pr-3 py-2 text-xs font-medium border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>

                    <!-- Dropdown Filter Tipe Debitur -->
                    <div class="relative w-full sm:w-56 shrink-0">
                        <select id="filterTipeDebitur" onchange="filterTabelPengajuan(true)"
                                class="w-full appearance-none pl-9 pr-9 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs cursor-pointer">
                            <option value="semua">Semua Tipe Debitur</option>
                            <option value="perorangan">Perorangan</option>
                            <option value="badan_usaha">Badan Usaha</option>
                        </select>
                        <div class="absolute left-3 top-2.5 pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                        </div>
                        <div class="absolute right-3 top-2.5 pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 text-xs text-slate-500 font-medium">
                    <span id="activeRentangBadge" class="hidden inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-bold"></span>
                    <button type="button" id="btnResetSemuaFilter" onclick="resetSemuaFilterPengajuan()"
                            class="hidden px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                        Reset Filter
                    </button>
                    <div>
                        Menampilkan <span id="countDisplay" class="font-bold text-slate-800"><?= count($daftar_kredit) ?></span> pengajuan
                    </div>
                </div>
            </div>

            <!-- Desktop & Tablet Table -->
            <div class="hidden md:block w-full overflow-x-auto" style="-webkit-overflow-scrolling: touch;">
                <table class="w-full min-w-[900px] text-left text-sm text-slate-600" id="tabelPengajuan">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-700 uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4">Tanggal Buat</th>
                            <th class="py-3.5 px-4">No. Aplikasi</th>
                            <th class="py-3.5 px-4">Nama Debitur & Usaha</th>
                            <th class="py-3.5 px-4">Tipe Debitur</th>
                            <th class="py-3.5 px-4">Plafon Pinjaman</th>
                            <th class="py-3.5 px-4">Skema & Tenor</th>
                            <th class="py-3.5 px-4">Jaminan</th>
                            <th class="py-3.5 px-4 text-center">Status Pengajuan</th>
                            <th class="py-3.5 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-normal">
                        <?php if (empty($preparedRows)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-12 text-slate-400">
                                    <div class="w-12 h-12 mx-auto mb-3 text-slate-300">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    </div>
                                    <p class="font-medium text-slate-600">Belum ada pengajuan kredit yang tersedia.</p>
                                    <p class="text-xs text-slate-400 mt-1">Belum ada data pengajuan kredit yang dapat ditampilkan pada akun ini.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($preparedRows as $item): ?>
                                <?php
                                    $row = $item['raw'];
                                    $stMeta = $item['st_meta'];
                                ?>
                                <tr class="pengajuan-data-row hover:bg-slate-50 transition"
                                    id="row-kredit-<?= $item['kredit_id'] ?>"
                                    data-kredit-id="<?= $item['kredit_id'] ?>"
                                    data-jenis-debitur="<?= esc($item['tipe_key']) ?>"
                                    data-tanggal="<?= esc($item['tgl_iso']) ?>"
                                    data-plafon="<?= esc((string)$item['plafon_num']) ?>"
                                    data-status-key="<?= esc($item['st_key']) ?>"
                                    data-search="<?= esc($item['search_haystack']) ?>">
                                    <td class="py-3.5 px-4 text-xs text-slate-600 whitespace-nowrap font-medium">
                                        <?= esc($item['tgl_display']) ?>
                                    </td>
                                    <td class="py-3.5 px-4 font-bold text-slate-900 whitespace-nowrap">
                                        <?= esc($row['nomor_aplikasi']) ?>
                                        <span class="block text-xs font-normal text-slate-400"><?= esc($row['tipe_aplikasi'] ?? 'Fasilitas Baru') ?></span>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="font-bold text-slate-900"><?= esc($row['nama_debitur'] ?: '-') ?></div>
                                        <div class="text-xs text-slate-500"><?= esc($row['nama_usaha'] ?: ($row['jenis_debitur'] ?? 'Individu')) ?></div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <?php if ($item['is_badan']): ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/80 shadow-2xs">
                                                <svg class="w-3.5 h-3.5 text-indigo-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                                Badan Usaha
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/80 shadow-2xs">
                                                <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                                Perorangan
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3.5 px-4 font-bold text-blue-700 whitespace-nowrap">
                                        <?= esc($item['plafon_str']) ?>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <div class="font-semibold text-slate-800"><?= esc($row['skema_pembayaran'] ?? 'Balloon') ?></div>
                                        <div class="text-xs text-slate-500"><?= (int)($row['tenor_bulan'] ?? 12) ?> Bulan (<?= (float)($row['bunga_per_bulan'] ?? 0) ?>%/bln)</div>
                                    </td>
                                    <td class="py-3.5 px-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700">
                                            <?= esc($row['jenis_jaminan'] ?? 'On Hand') ?>
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold border <?= $stMeta['badge'] ?> shadow-2xs">
                                            <span class="w-1.5 h-1.5 rounded-full <?= $stMeta['dot'] ?>"></span>
                                            <span><?= esc($stMeta['label']) ?></span>
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <?= $renderActionButtons($item) ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="emptyFilterRow" class="hidden">
                                <td colspan="9" class="text-center py-12 px-4 text-slate-400">
                                    <p class="font-bold text-slate-600 text-sm">Tidak ada pengajuan yang sesuai dengan filter atau rentang waktu.</p>
                                    <p class="text-xs text-slate-400 mt-1">Ubah rentang tanggal, tipe debitur, atau kata kunci pencarian Anda.</p>
                                    <button type="button" onclick="resetSemuaFilterPengajuan()"
                                            class="mt-3 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                                        Tampilkan Semua Data
                                    </button>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Responsive Cards (< 768px) -->
            <div id="mobileCardsPengajuan" class="md:hidden divide-y divide-slate-100">
                <?php if (empty($preparedRows)): ?>
                    <div class="text-center py-10 px-4 text-slate-400">
                        <p class="font-semibold text-slate-600 text-sm">Belum ada pengajuan kredit yang tersedia.</p>
                        <p class="text-xs text-slate-400 mt-1">Belum ada data pengajuan kredit yang dapat ditampilkan pada akun ini.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($preparedRows as $item): ?>
                        <?php
                            $row = $item['raw'];
                            $stMeta = $item['st_meta'];
                        ?>
                        <div class="pengajuan-mobile-card p-4 space-y-3 bg-white"
                             id="card-kredit-<?= $item['kredit_id'] ?>"
                             data-kredit-id="<?= $item['kredit_id'] ?>">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-[11px] font-semibold text-slate-400"><?= esc($item['tgl_display']) ?> &bull; <?= esc($row['tipe_aplikasi'] ?? 'Fasilitas Baru') ?></div>
                                    <div class="text-sm font-extrabold text-slate-900 truncate"><?= esc($row['nomor_aplikasi']) ?></div>
                                </div>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border <?= $stMeta['badge'] ?> shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full <?= $stMeta['dot'] ?>"></span>
                                    <span><?= esc($stMeta['label']) ?></span>
                                </span>
                            </div>

                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 text-sm break-words"><?= esc($row['nama_debitur'] ?: '-') ?></div>
                                    <div class="text-xs text-slate-500 break-words"><?= esc($row['nama_usaha'] ?: ($row['jenis_debitur'] ?? 'Individu')) ?></div>
                                </div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[11px] font-bold shrink-0 border <?= $item['is_badan'] ? 'bg-indigo-50 text-indigo-700 border-indigo-200/80' : 'bg-blue-50 text-blue-700 border-blue-200/80' ?>">
                                    <?= $item['is_badan'] ? 'Badan Usaha' : 'Perorangan' ?>
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                                <div>
                                    <div class="text-[10px] font-bold text-slate-400 uppercase">Plafon</div>
                                    <div class="font-extrabold text-blue-700 mt-0.5 break-words"><?= esc($item['plafon_str']) ?></div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-bold text-slate-400 uppercase">Skema & Tenor</div>
                                    <div class="font-semibold text-slate-800 mt-0.5"><?= esc($row['skema_pembayaran'] ?? 'Balloon') ?></div>
                                    <div class="text-[11px] text-slate-500"><?= (int)($row['tenor_bulan'] ?? 12) ?> Bln (<?= (float)($row['bunga_per_bulan'] ?? 0) ?>%/bln)</div>
                                </div>
                                <div class="col-span-2">
                                    <div class="text-[10px] font-bold text-slate-400 uppercase">Jaminan</div>
                                    <div class="text-xs font-medium text-slate-700 mt-0.5"><?= esc($row['jenis_jaminan'] ?? 'On Hand') ?></div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-1.5 pt-1">
                                <?= $renderActionButtons($item) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div id="mobileEmptyFilterCard" class="hidden text-center py-10 px-4 text-slate-400">
                        <p class="font-bold text-slate-600 text-sm">Tidak ada pengajuan yang sesuai filter.</p>
                        <p class="text-xs text-slate-400 mt-1">Coba ubah rentang waktu atau kata kunci pencarian.</p>
                        <button type="button" onclick="resetSemuaFilterPengajuan()"
                                class="mt-3 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                            Tampilkan Semua Data
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Bar Paginasi Pengajuan (Default 10 per halaman) -->
            <div id="pengajuanPaginationBar" class="px-4 sm:px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <div id="pengajuanPaginationInfo" class="tabular-nums text-center sm:text-left">
                    Menampilkan <span id="pengajuanInfoShowingStart" class="font-bold text-slate-800"><?= count($preparedRows) === 0 ? '0' : '1' ?></span> &minus; <span id="pengajuanInfoShowingEnd" class="font-bold text-slate-800"><?= min(10, count($preparedRows)) ?></span> dari <span id="pengajuanInfoTotalCount" class="font-bold text-slate-800"><?= count($preparedRows) ?></span> pengajuan
                </div>
                <div class="inline-flex items-center gap-1 flex-wrap justify-center sm:justify-end" id="pengajuanPaginationControls">
                    <!-- Tombol paginasi pengajuan via JS -->
                </div>
            </div>
        </div>

    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 py-4 mt-auto">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-500">
            &copy; <?= date('Y') ?> <?= esc($namaWeb) ?>. Keamanan data terenkripsi & tersimpan permanen di database.
        </div>
    </footer>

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

    <!-- Modal Hasil Review & Keputusan Reviewer / Komite -->
    <div id="modalHasilReview" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-3xl border border-slate-200 max-w-2xl w-full p-6 sm:p-7 shadow-2xl relative max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in duration-200">
            <button type="button" onclick="tutupModalHasilReview()" class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>

            <!-- Header Modal -->
            <div class="flex items-center gap-3.5 pb-4 border-b border-slate-100">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-blue-600 to-indigo-600 text-white flex items-center justify-center shadow-md shadow-blue-500/20 shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 leading-tight">Hasil Review & Keputusan Komite / CEO</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Lembar Keputusan dan Notulensi Komite Kredit Terhadap Pengajuan</p>
                </div>
            </div>

            <!-- Modal Content (Scrollable) -->
            <div class="overflow-y-auto flex-1 py-4 space-y-4 text-xs pr-1">
                <!-- Info Aplikasi -->
                <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Aplikasi & Debitur</span>
                        <div class="font-bold text-slate-800 text-sm" id="revModalNoAplikasiNama">-</div>
                        <div class="text-slate-500 text-[11px]" id="revModalUsaha">-</div>
                    </div>
                    <div class="sm:text-right">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Plafon Pinjaman</span>
                        <div class="font-extrabold text-blue-700 text-sm" id="revModalPlafon">Rp 0</div>
                    </div>
                </div>

                <!-- Keputusan Utama Reviewer / CEO Banner -->
                <div class="p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5" id="revModalStatusBanner">
                    <span class="text-[10px] font-bold uppercase tracking-wider opacity-80" id="revModalStatusLabel">Keputusan Resmi Direktur Utama / CEO:</span>
                    <div class="text-xl font-black flex items-center gap-2" id="revModalStatusText">
                        <span id="revModalStatusBadge">-</span>
                    </div>
                    <div class="text-xs opacity-90" id="revModalStatusSub">-</div>
                </div>

                <!-- Reviewer & Tanggal Info -->
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block" id="revModalApproverLabel">Pejabat Pemutus / Approver</span>
                        <div class="font-bold text-slate-800 mt-0.5" id="revModalApprover">-</div>
                    </div>
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Tanggal Keputusan</span>
                        <div class="font-bold text-slate-800 mt-0.5" id="revModalTanggal">-</div>
                    </div>
                </div>

                <!-- Catatan & Notulensi -->
                <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-extrabold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"></path></svg>
                            Catatan Pertimbangan & Notulensi Keputusan
                        </span>
                        <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md border border-blue-100">Evaluasi Komite</span>
                    </div>
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 text-slate-700 text-xs leading-relaxed italic whitespace-pre-line min-h-[64px]" id="revModalCatatan">
                        -
                    </div>
                </div>

                <!-- Petunjuk Tindak Lanjut Pengusul -->
                <div class="p-3.5 rounded-2xl border text-xs" id="revModalPanduanBox">
                    <span class="font-bold text-slate-800 block mb-0.5" id="revModalPanduanTitle">Instruksi Bagi Petugas Pengusul:</span>
                    <p class="text-slate-600 text-[11px]" id="revModalPanduanDesc">-</p>
                </div>
            </div>

            <!-- Footer Modal -->
            <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                <div>
                    <button type="button" id="btnUnduhSuratKeputusanModal" onclick="bukaModalSuratKeputusanDariPengusul()" 
                            class="hidden px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm hover:shadow flex items-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Unduh / Cetak Surat Keputusan</span>
                    </button>
                </div>
                <button type="button" onclick="tutupModalHasilReview()" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold transition cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Pop-up Surat Keputusan Kredit -->
    <div id="modalSuratKeputusan" class="fixed inset-0 z-[200] hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 lg:p-6 transition-all">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl h-[94vh] flex flex-col overflow-hidden border border-slate-200 animate-in fade-in zoom-in duration-200">
            <!-- Modal Header -->
            <div class="px-4 sm:px-6 py-3 sm:py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold shrink-0 shadow-2xs">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate" id="skModalJudul">Surat Keputusan Kredit</h3>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 truncate hidden xs:block" id="skModalSubJudul">
                            Surat Keputusan Resmi Direktur Utama / CEO
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="cetakIframeSuratKeputusanPengusul()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 sm:px-3.5 sm:py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg shadow-2xs transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Cetak / Unduh PDF</span>
                    </button>
                    <button type="button" onclick="tutupModalSuratKeputusanPengusul()"
                            class="w-8 h-8 rounded-lg bg-white hover:bg-slate-100 text-slate-500 hover:text-slate-700 flex items-center justify-center transition border border-slate-200 cursor-pointer shadow-2xs" title="Tutup Modal">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <!-- Modal Body (Iframe) -->
            <div class="flex-1 bg-slate-100 relative overflow-hidden flex flex-col">
                <div id="loadingIframeSuratKeputusanPengusul" class="absolute inset-0 bg-white/80 backdrop-blur-xs flex flex-col items-center justify-center z-10 transition-opacity">
                    <svg class="animate-spin h-8 w-8 text-blue-600 mb-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span class="text-xs font-semibold text-slate-600">Memuat Surat Keputusan...</span>
                </div>
                <iframe id="iframeSuratKeputusanPengusul" src="" class="w-full h-full border-0 flex-1 bg-white"
                        onload="document.getElementById('loadingIframeSuratKeputusanPengusul').classList.add('hidden')"></iframe>
            </div>
        </div>
    </div>

    <!-- Modal Preview PDF Daftar Pengajuan Kredit (Responsif Desktop & Mobile) -->
    <div id="modalPreviewPdfPengajuan" class="fixed inset-0 z-[200] hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 lg:p-6 transition-all">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-6xl max-h-[94vh] flex flex-col overflow-hidden border border-slate-200">
            <!-- Header Modal Preview -->
            <div class="px-3.5 sm:px-5 py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">Preview Laporan PDF Daftar Pengajuan</h3>
                        <p class="text-[11px] text-slate-500 truncate" id="previewPdfMetaSubtitle">Tinjau data sebelum mengunduh file PDF</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0 w-full sm:w-auto justify-end">
                    <button type="button" onclick="cetakPreviewPdfPengajuan()"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold rounded-xl transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                        </svg>
                        <span>Cetak</span>
                    </button>
                    <button type="button" onclick="unduhPdfPengajuan()" id="btnConfirmDownloadPdf"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        <span>Download PDF</span>
                    </button>
                    <button type="button" onclick="tutupPreviewPdfPengajuan()"
                            class="w-8 h-8 rounded-xl bg-white hover:bg-slate-200 text-slate-500 hover:text-slate-800 border border-slate-200 flex items-center justify-center transition cursor-pointer"
                            title="Tutup Preview">&times;</button>
                </div>
            </div>

            <!-- Body Modal Preview (Responsif) -->
            <div class="flex-1 overflow-y-auto bg-slate-100 p-2.5 sm:p-5">
                <div id="previewPdfPaper" class="bg-white rounded-2xl border border-slate-200 shadow-sm max-w-6xl mx-auto p-3.5 sm:p-6 space-y-4">
                    <!-- Kop Dokumen -->
                    <div class="rounded-xl bg-slate-900 text-white p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-l-4 border-blue-500">
                        <div class="min-w-0">
                            <div class="text-sm sm:text-base font-extrabold tracking-tight">LAPORAN REKAPITULASI PENGAJUAN KREDIT (CAM)</div>
                            <div class="text-xs text-blue-200 mt-0.5 truncate"><?= esc($namaWeb) ?> &bull; <?= esc($namaLembaga) ?></div>
                        </div>
                        <div class="text-[11px] text-slate-300 sm:text-right shrink-0">
                            <div>Oleh: <span class="font-bold text-white"><?= esc($nama_lengkap) ?></span> (<?= $roleBadgeText ?>)</div>
                            <div id="previewPdfTimestamp">-</div>
                        </div>
                    </div>

                    <!-- Filter Aktif -->
                    <div class="flex flex-wrap items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px]" id="previewPdfFilterBar"></div>

                    <!-- KPI Ringkasan Preview -->
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3" id="previewPdfKpiGrid"></div>

                    <!-- Tabel Preview Desktop/Tablet -->
                    <div class="hidden md:block overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left text-xs text-slate-700">
                            <thead class="bg-slate-800 text-white text-[11px] uppercase tracking-wider">
                                <tr>
                                    <th class="py-2.5 px-3 text-center w-10">No</th>
                                    <th class="py-2.5 px-3">Tanggal Buat</th>
                                    <th class="py-2.5 px-3">No. Aplikasi</th>
                                    <th class="py-2.5 px-3">Nama Debitur & Usaha</th>
                                    <th class="py-2.5 px-3">Tipe</th>
                                    <th class="py-2.5 px-3 text-right">Plafon Pinjaman</th>
                                    <th class="py-2.5 px-3">Skema & Tenor</th>
                                    <th class="py-2.5 px-3">Jaminan</th>
                                    <th class="py-2.5 px-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody id="previewPdfTableBody" class="divide-y divide-slate-100"></tbody>
                            <tfoot id="previewPdfTableFoot" class="bg-blue-50/80 border-t-2 border-blue-200 font-extrabold text-blue-900"></tfoot>
                        </table>
                    </div>

                    <!-- Kartu Preview Mobile (< 768px) -->
                    <div id="previewPdfMobileBody" class="md:hidden space-y-2.5"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Area Cetak Khusus Print Browser -->
    <div id="printPreviewSheet" class="hidden"></div>

    <script>
        // Data pengajuan yang dikirim dari controller untuk modal cepat & preview PDF
        const pengajuanDataStore = <?= json_encode($daftar_kredit ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const hideDraftRoleFlag = <?= $hideDraftRole ? 'true' : 'false' ?>;
        const previewAppMeta = {
            namaWeb: <?= json_encode((string)$namaWeb, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
            namaLembaga: <?= json_encode((string)$namaLembaga, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
            namaUser: <?= json_encode((string)$nama_lengkap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
            roleLabel: <?= json_encode(strip_tags((string)$roleBadgeText), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
        };

        let pengajuanCurrentPage = 1;
        const pengajuanPerPage = 10;

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function (ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function formatRupiahJS(amount) {
            const num = Number(amount || 0);
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Number.isFinite(num) ? num : 0);
        }

        function formatTanggalPendek(isoDate) {
            if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return '-';
            const [y, m, d] = isoDate.split('-').map(Number);
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            return `${String(d).padStart(2, '0')} ${months[(m - 1)] || ''} ${y}`;
        }

        function resolveRentangFilterInfo() {
            const rentang = document.getElementById('filterRentangWaktu')?.value || 'semua';
            const tipeSelect = document.getElementById('filterTipeDebitur');
            const selectedTipe = tipeSelect ? tipeSelect.value : 'semua';
            const searchInput = document.getElementById('searchInput');
            const term = (searchInput?.value || '').toLowerCase().trim();

            const now = new Date();
            const padZero = (n) => String(n).padStart(2, '0');
            const toIso = (dt) => `${dt.getFullYear()}-${padZero(dt.getMonth() + 1)}-${padZero(dt.getDate())}`;
            const todayStr = toIso(now);

            let startDate = null;
            let endDate = null;
            let baseLabel = 'Semua Rentang Waktu';

            if (rentang === 'hari_ini') {
                startDate = todayStr;
                endDate = todayStr;
                baseLabel = 'Hari Ini';
            } else if (rentang === '7_hari') {
                const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 7);
                startDate = toIso(d);
                endDate = todayStr;
                baseLabel = '7 Hari Terakhir';
            } else if (rentang === '30_hari') {
                const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 30);
                startDate = toIso(d);
                endDate = todayStr;
                baseLabel = '30 Hari Terakhir';
            } else if (rentang === 'bulan_ini') {
                const y = now.getFullYear();
                const m = padZero(now.getMonth() + 1);
                const lastDay = new Date(y, now.getMonth() + 1, 0).getDate();
                startDate = `${y}-${m}-01`;
                endDate = `${y}-${m}-${padZero(lastDay)}`;
                baseLabel = 'Bulan Ini';
            } else if (rentang === 'bulan_lalu') {
                const prev = new Date(now.getFullYear(), now.getMonth() - 1, 1);
                const y = prev.getFullYear();
                const m = padZero(prev.getMonth() + 1);
                const lastDay = new Date(y, prev.getMonth() + 1, 0).getDate();
                startDate = `${y}-${m}-01`;
                endDate = `${y}-${m}-${padZero(lastDay)}`;
                baseLabel = 'Bulan Lalu';
            } else if (rentang === 'tahun_ini') {
                const y = now.getFullYear();
                startDate = `${y}-01-01`;
                endDate = `${y}-12-31`;
                baseLabel = 'Tahun Ini';
            } else if (rentang === 'custom') {
                const tglM = document.getElementById('tglMulai')?.value || '';
                const tglS = document.getElementById('tglSelesai')?.value || '';
                if (tglM) startDate = tglM;
                if (tglS) endDate = tglS;
                baseLabel = 'Kustom Tanggal';
            }

            if (startDate && endDate && startDate > endDate) {
                const swapped = startDate;
                startDate = endDate;
                endDate = swapped;
            }

            let fullLabel = baseLabel;
            if (startDate && endDate) {
                fullLabel += ` (${formatTanggalPendek(startDate)} - ${formatTanggalPendek(endDate)})`;
            } else if (startDate) {
                fullLabel += ` (Mulai ${formatTanggalPendek(startDate)})`;
            } else if (endDate) {
                fullLabel += ` (Sampai ${formatTanggalPendek(endDate)})`;
            }

            const tipeLabel = selectedTipe === 'badan_usaha'
                ? 'Badan Usaha'
                : (selectedTipe === 'perorangan' ? 'Perorangan' : 'Semua Tipe Debitur');

            return {
                rentang,
                startDate,
                endDate,
                baseLabel,
                fullLabel,
                selectedTipe,
                tipeLabel,
                term,
                rawSearch: (searchInput?.value || '').trim()
            };
        }

        function getFilteredDomContext() {
            const info = resolveRentangFilterInfo();
            const hasDateBound = Boolean(info.startDate || info.endDate);
            const rows = Array.from(document.querySelectorAll('#tabelPengajuan tbody tr.pengajuan-data-row'));

            const filtered = rows.filter(row => {
                const rowDate = row.getAttribute('data-tanggal') || '';
                const rowTipe = row.getAttribute('data-jenis-debitur') || '';
                const rowSearch = row.getAttribute('data-search') || row.innerText.toLowerCase();

                let matchDate = true;
                if (hasDateBound) {
                    if (!rowDate) {
                        matchDate = false;
                    } else {
                        if (info.startDate && rowDate < info.startDate) matchDate = false;
                        if (info.endDate && rowDate > info.endDate) matchDate = false;
                    }
                }

                const matchTipe = (info.selectedTipe === 'semua' || rowTipe === info.selectedTipe);
                const matchSearch = (!info.term || rowSearch.includes(info.term));

                return matchDate && matchTipe && matchSearch;
            });

            return { info, rows, filtered };
        }

        function updateSummaryCardsFromRows(filteredRows) {
            let totalPlafon = 0;
            let approvedCount = 0;
            let processCount = 0;
            const processKeys = hideDraftRoleFlag
                ? ['diajukan', 'menunggu_ceo', 'revisi']
                : ['draft', 'diajukan', 'menunggu_ceo', 'revisi'];

            filteredRows.forEach(row => {
                totalPlafon += parseFloat(row.getAttribute('data-plafon') || '0') || 0;
                const stKey = (row.getAttribute('data-status-key') || '').toLowerCase();
                if (stKey === 'disetujui' || stKey === 'bersyarat') {
                    approvedCount++;
                }
                if (processKeys.includes(stKey)) {
                    processCount++;
                }
            });

            const elTotal = document.getElementById('statTotalAplikasi');
            const elPlafon = document.getElementById('statTotalPlafon');
            const elApp = document.getElementById('statDisetujuiKomite');
            const elProc = document.getElementById('statDalamProses');

            if (elTotal) elTotal.innerText = new Intl.NumberFormat('id-ID').format(filteredRows.length);
            if (elPlafon) elPlafon.innerText = formatRupiahJS(totalPlafon);
            if (elApp) elApp.innerText = new Intl.NumberFormat('id-ID').format(approvedCount);
            if (elProc) elProc.innerText = new Intl.NumberFormat('id-ID').format(processCount);
        }

        function filterTabelPengajuan(resetPage = true) {
            const customBox = document.getElementById('customDateRangeBox');
            const { info, rows, filtered } = getFilteredDomContext();

            if (info.rentang === 'custom') {
                customBox?.classList.remove('hidden');
            } else {
                customBox?.classList.add('hidden');
            }

            if (resetPage === true) {
                pengajuanCurrentPage = 1;
            }

            // Sinkronisasi kartu statistik KPI dan lencana filter aktif
            updateSummaryCardsFromRows(filtered);

            const activeRentangBadge = document.getElementById('activeRentangBadge');
            const btnResetFilter = document.getElementById('btnResetSemuaFilter');
            const hasAnyFilter = (info.rentang !== 'semua' || info.selectedTipe !== 'semua' || info.term !== '');
            if (activeRentangBadge) {
                if (info.rentang !== 'semua') {
                    activeRentangBadge.innerText = info.fullLabel;
                    activeRentangBadge.classList.remove('hidden');
                } else {
                    activeRentangBadge.classList.add('hidden');
                }
            }
            if (btnResetFilter) {
                btnResetFilter.classList.toggle('hidden', !hasAnyFilter);
            }

            // Sembunyikan seluruh baris desktop & kartu mobile
            rows.forEach(r => r.style.display = 'none');
            document.querySelectorAll('#mobileCardsPengajuan .pengajuan-mobile-card').forEach(c => c.classList.add('hidden'));

            const total = filtered.length;
            const totalPages = Math.ceil(total / pengajuanPerPage) || 1;
            if (pengajuanCurrentPage > totalPages) pengajuanCurrentPage = totalPages;
            if (pengajuanCurrentPage < 1) pengajuanCurrentPage = 1;

            const startIndex = (pengajuanCurrentPage - 1) * pengajuanPerPage;
            const endIndex = Math.min(startIndex + pengajuanPerPage, total);

            for (let i = startIndex; i < endIndex; i++) {
                const row = filtered[i];
                row.style.display = '';
                const kid = row.getAttribute('data-kredit-id');
                if (kid) {
                    const mobileCard = document.getElementById('card-kredit-' + kid);
                    if (mobileCard) mobileCard.classList.remove('hidden');
                }
            }

            const emptyRow = document.getElementById('emptyFilterRow');
            const mobileEmptyCard = document.getElementById('mobileEmptyFilterCard');
            const showEmptyFiltered = (rows.length > 0 && total === 0);
            if (emptyRow) emptyRow.classList.toggle('hidden', !showEmptyFiltered);
            if (mobileEmptyCard) mobileEmptyCard.classList.toggle('hidden', !showEmptyFiltered);

            const countDisplay = document.getElementById('countDisplay');
            if (countDisplay) {
                countDisplay.innerText = total === 0 ? '0' : `${startIndex + 1} - ${endIndex} dari ${total}`;
            }

            const infoStart = document.getElementById('pengajuanInfoShowingStart');
            const infoEnd = document.getElementById('pengajuanInfoShowingEnd');
            const infoTotal = document.getElementById('pengajuanInfoTotalCount');
            if (infoStart) infoStart.innerText = total === 0 ? '0' : String(startIndex + 1);
            if (infoEnd) infoEnd.innerText = String(endIndex);
            if (infoTotal) infoTotal.innerText = String(total);

            renderPengajuanPaginationControls(totalPages);
        }

        function renderPengajuanPaginationControls(totalPages) {
            const container = document.getElementById('pengajuanPaginationControls');
            if (!container) return;
            container.innerHTML = '';

            if (totalPages <= 1) return;

            const prevBtn = document.createElement('button');
            prevBtn.type = 'button';
            prevBtn.innerText = 'Sebelumnya';
            prevBtn.disabled = (pengajuanCurrentPage === 1);
            prevBtn.className = `px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold transition ${pengajuanCurrentPage === 1 ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white hover:bg-slate-50 text-slate-700 cursor-pointer shadow-2xs'}`;
            prevBtn.onclick = () => {
                if (pengajuanCurrentPage > 1) {
                    pengajuanCurrentPage--;
                    filterTabelPengajuan(false);
                }
            };
            container.appendChild(prevBtn);

            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || (i >= pengajuanCurrentPage - 1 && i <= pengajuanCurrentPage + 1)) {
                    const pageBtn = document.createElement('button');
                    pageBtn.type = 'button';
                    pageBtn.innerText = String(i);
                    pageBtn.className = `min-w-[28px] h-7 px-1.5 text-xs rounded-md font-bold transition ${i === pengajuanCurrentPage ? 'bg-blue-600 text-white shadow-2xs' : 'bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 cursor-pointer'}`;
                    pageBtn.onclick = () => {
                        pengajuanCurrentPage = i;
                        filterTabelPengajuan(false);
                    };
                    container.appendChild(pageBtn);
                } else if (i === pengajuanCurrentPage - 2 || i === pengajuanCurrentPage + 2) {
                    const dots = document.createElement('span');
                    dots.className = 'px-1 text-slate-400 font-bold';
                    dots.innerText = '...';
                    container.appendChild(dots);
                }
            }

            const nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.innerText = 'Selanjutnya';
            nextBtn.disabled = (pengajuanCurrentPage === totalPages);
            nextBtn.className = `px-2.5 py-1 text-xs rounded-md border border-slate-200 font-semibold transition ${pengajuanCurrentPage === totalPages ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white hover:bg-slate-50 text-slate-700 cursor-pointer shadow-2xs'}`;
            nextBtn.onclick = () => {
                if (pengajuanCurrentPage < totalPages) {
                    pengajuanCurrentPage++;
                    filterTabelPengajuan(false);
                }
            };
            container.appendChild(nextBtn);
        }

        function resetCustomDateRange() {
            const tM = document.getElementById('tglMulai');
            const tS = document.getElementById('tglSelesai');
            if (tM) tM.value = '';
            if (tS) tS.value = '';
            filterTabelPengajuan(true);
        }

        function resetSemuaFilterPengajuan() {
            const selRentang = document.getElementById('filterRentangWaktu');
            const selTipe = document.getElementById('filterTipeDebitur');
            const searchInput = document.getElementById('searchInput');
            const tM = document.getElementById('tglMulai');
            const tS = document.getElementById('tglSelesai');
            if (selRentang) selRentang.value = 'semua';
            if (selTipe) selTipe.value = 'semua';
            if (searchInput) searchInput.value = '';
            if (tM) tM.value = '';
            if (tS) tS.value = '';
            filterTabelPengajuan(true);
        }

        function getPreviewFilteredItems() {
            const { info, filtered } = getFilteredDomContext();
            const mapById = new Map();
            (pengajuanDataStore || []).forEach(it => mapById.set(String(it.kredit_id), it));

            const items = filtered
                .map(row => mapById.get(String(row.getAttribute('data-kredit-id'))))
                .filter(Boolean);

            return { info, items };
        }

        function bukaPreviewPdfPengajuan() {
            const { info, items } = getPreviewFilteredItems();
            const modal = document.getElementById('modalPreviewPdfPengajuan');
            const subtitle = document.getElementById('previewPdfMetaSubtitle');
            const tsElem = document.getElementById('previewPdfTimestamp');
            const filterBar = document.getElementById('previewPdfFilterBar');
            const kpiGrid = document.getElementById('previewPdfKpiGrid');
            const tbody = document.getElementById('previewPdfTableBody');
            const tfoot = document.getElementById('previewPdfTableFoot');
            const mobileBody = document.getElementById('previewPdfMobileBody');
            const printSheet = document.getElementById('printPreviewSheet');

            if (subtitle) {
                subtitle.innerText = `${items.length} pengajuan • ${info.fullLabel}`;
            }
            if (tsElem) {
                const nowStr = new Intl.DateTimeFormat('id-ID', {
                    day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
                }).format(new Date());
                tsElem.innerText = 'Waktu Cetak: ' + nowStr;
            }

            if (filterBar) {
                const searchBadge = info.rawSearch
                    ? `<span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-semibold">Kata Kunci: "${escapeHtml(info.rawSearch)}"</span>`
                    : '';
                filterBar.innerHTML = `
                    <span class="font-bold text-slate-600">Filter Aktif:</span>
                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 font-semibold">${escapeHtml(info.fullLabel)}</span>
                    <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 font-semibold">${escapeHtml(info.tipeLabel)}</span>
                    ${searchBadge}
                `;
            }

            let totalPlafon = 0;
            let approvedCount = 0;
            let processCount = 0;
            const processKeys = hideDraftRoleFlag
                ? ['diajukan', 'menunggu_ceo', 'revisi']
                : ['draft', 'diajukan', 'menunggu_ceo', 'revisi'];

            items.forEach(it => {
                totalPlafon += parseFloat(it.plafon_pengajuan || 0) || 0;
                const stKey = (it.status_key || '').toLowerCase();
                if (stKey === 'disetujui' || stKey === 'bersyarat') approvedCount++;
                if (processKeys.includes(stKey)) processCount++;
            });

            if (kpiGrid) {
                const procTitle = hideDraftRoleFlag ? 'Dalam Analisa / Proses' : 'Draft / Dalam Analisa';
                kpiGrid.innerHTML = `
                    <div class="p-3 rounded-xl border border-slate-200 bg-white">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Total Aplikasi</div>
                        <div class="text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">${items.length}</div>
                    </div>
                    <div class="p-3 rounded-xl border border-blue-200 bg-blue-50/50">
                        <div class="text-[10px] font-bold text-blue-700 uppercase">Total Plafon</div>
                        <div class="text-sm sm:text-base font-extrabold text-blue-800 mt-0.5 break-words">${escapeHtml(formatRupiahJS(totalPlafon))}</div>
                    </div>
                    <div class="p-3 rounded-xl border border-emerald-200 bg-emerald-50/50">
                        <div class="text-[10px] font-bold text-emerald-700 uppercase">Disetujui Komite</div>
                        <div class="text-base sm:text-lg font-extrabold text-emerald-800 mt-0.5">${approvedCount}</div>
                    </div>
                    <div class="p-3 rounded-xl border border-amber-200 bg-amber-50/50">
                        <div class="text-[10px] font-bold text-amber-700 uppercase">${procTitle}</div>
                        <div class="text-base sm:text-lg font-extrabold text-amber-800 mt-0.5">${processCount}</div>
                    </div>
                `;
            }

            if (items.length === 0) {
                if (tbody) {
                    tbody.innerHTML = `<tr><td colspan="9" class="py-10 text-center text-slate-400">Tidak ada data pengajuan yang sesuai filter aktif.</td></tr>`;
                }
                if (tfoot) tfoot.innerHTML = '';
                if (mobileBody) {
                    mobileBody.innerHTML = `<div class="p-6 text-center rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-500">Tidak ada data pengajuan yang sesuai filter aktif.</div>`;
                }
            } else {
                const tableRowsHtml = items.map((it, idx) => {
                    const stMeta = it.status_meta || { label: it.status_label || it.status_pengajuan || '-', badge: 'bg-slate-100 text-slate-700 border-slate-200' };
                    const isBadan = (it.tipe_debitur_key === 'badan_usaha');
                    const tipeText = isBadan ? 'Badan Usaha' : 'Perorangan';
                    const plafonText = formatRupiahJS(it.plafon_pengajuan || 0);
                    return `
                        <tr class="${idx % 2 === 1 ? 'bg-slate-50/70' : 'bg-white'}">
                            <td class="py-2.5 px-3 text-center font-bold text-slate-500">${idx + 1}</td>
                            <td class="py-2.5 px-3 whitespace-nowrap">${escapeHtml(it.tanggal_display || '-')}</td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <div class="font-bold text-slate-900">${escapeHtml(it.nomor_aplikasi || '-')}</div>
                                <div class="text-[10px] text-slate-400">${escapeHtml(it.tipe_aplikasi || 'Fasilitas Baru')}</div>
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="font-bold text-slate-900">${escapeHtml(it.nama_debitur || '-')}</div>
                                <div class="text-[11px] text-slate-500">${escapeHtml(it.nama_usaha || it.jenis_debitur || 'Individu')}</div>
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap font-semibold ${isBadan ? 'text-indigo-700' : 'text-blue-700'}">${tipeText}</td>
                            <td class="py-2.5 px-3 text-right whitespace-nowrap font-bold text-blue-700">${escapeHtml(plafonText)}</td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <div class="font-semibold text-slate-800">${escapeHtml(it.skema_pembayaran || 'Balloon')}</div>
                                <div class="text-[10px] text-slate-500">${parseInt(it.tenor_bulan || 12, 10)} Bln (${parseFloat(it.bunga_per_bulan || 0)}%/bln)</div>
                            </td>
                            <td class="py-2.5 px-3">${escapeHtml(it.jenis_jaminan || 'On Hand')}</td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold border ${stMeta.badge || ''}">${escapeHtml(stMeta.label || '-')}</span>
                            </td>
                        </tr>
                    `;
                }).join('');

                if (tbody) tbody.innerHTML = tableRowsHtml;
                if (tfoot) {
                    tfoot.innerHTML = `
                        <tr>
                            <td colspan="5" class="py-2.5 px-3 text-xs">TOTAL AKUMULASI (${items.length} PENGAJUAN)</td>
                            <td class="py-2.5 px-3 text-right whitespace-nowrap text-xs">${escapeHtml(formatRupiahJS(totalPlafon))}</td>
                            <td colspan="3"></td>
                        </tr>
                    `;
                }

                if (mobileBody) {
                    mobileBody.innerHTML = items.map((it, idx) => {
                        const stMeta = it.status_meta || { label: it.status_label || it.status_pengajuan || '-', badge: 'bg-slate-100 text-slate-700 border-slate-200' };
                        const isBadan = (it.tipe_debitur_key === 'badan_usaha');
                        return `
                            <div class="p-3 rounded-xl border border-slate-200 bg-white space-y-2 text-xs">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="text-[10px] font-bold text-slate-400">#${idx + 1} &bull; ${escapeHtml(it.tanggal_display || '-')}</span>
                                        <div class="font-extrabold text-slate-900 truncate">${escapeHtml(it.nomor_aplikasi || '-')}</div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${stMeta.badge || ''} shrink-0">${escapeHtml(stMeta.label || '-')}</span>
                                </div>
                                <div>
                                    <div class="font-bold text-slate-800">${escapeHtml(it.nama_debitur || '-')}</div>
                                    <div class="text-[11px] text-slate-500">${escapeHtml(it.nama_usaha || it.jenis_debitur || 'Individu')} &bull; <span class="font-semibold ${isBadan ? 'text-indigo-700' : 'text-blue-700'}">${isBadan ? 'Badan Usaha' : 'Perorangan'}</span></div>
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                                    <div>
                                        <span class="text-[10px] text-slate-400 block">Plafon Pinjaman</span>
                                        <span class="font-extrabold text-blue-700">${escapeHtml(formatRupiahJS(it.plafon_pengajuan || 0))}</span>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-[10px] text-slate-400 block">${escapeHtml(it.skema_pembayaran || 'Balloon')}</span>
                                        <span class="font-semibold text-slate-700">${parseInt(it.tenor_bulan || 12, 10)} Bln &bull; ${escapeHtml(it.jenis_jaminan || 'On Hand')}</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }

            if (printSheet) {
                const paperClone = document.getElementById('previewPdfPaper')?.cloneNode(true);
                if (paperClone) {
                    const hiddenDesk = paperClone.querySelector('.hidden.md\\:block');
                    const mobOnly = paperClone.querySelector('.md\\:hidden');
                    if (hiddenDesk) {
                        hiddenDesk.classList.remove('hidden', 'md:block');
                    }
                    if (mobOnly) {
                        mobOnly.remove();
                    }
                    printSheet.innerHTML = '';
                    printSheet.appendChild(paperClone);
                }
            }

            if (modal) {
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
            }
        }

        function tutupPreviewPdfPengajuan() {
            const modal = document.getElementById('modalPreviewPdfPengajuan');
            if (modal) {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }
        }

        function unduhPdfPengajuan() {
            const info = resolveRentangFilterInfo();
            const params = new URLSearchParams();
            params.set('rentang', info.rentang || 'semua');
            if (info.startDate) params.set('tgl_mulai', info.startDate);
            if (info.endDate) params.set('tgl_selesai', info.endDate);
            if (info.selectedTipe && info.selectedTipe !== 'semua') params.set('tipe', info.selectedTipe);
            if (info.rawSearch) params.set('q', info.rawSearch);

            const url = '<?= base_url('pengajuan/download-pdf') ?>?' + params.toString();
            window.location.assign(url);
        }

        function cetakPreviewPdfPengajuan() {
            window.print();
        }

        // Data pengajuan yang dikirim dari controller untuk modal cepat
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

        // Cetak dokumen dari iframe modal
        function cetakIframeLaporanAI() {
            const iframe = document.getElementById('iframeLaporanCAM');
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        }

        let activeKreditIdForSK = null;

        // Modal Hasil Review & Keputusan CEO / Komite
        function bukaModalHasilReview(kreditId) {
            const item = (pengajuanDataStore || []).find(x => x.kredit_id == kreditId);
            if (!item) return;

            activeKreditIdForSK = kreditId;

            document.getElementById('revModalNoAplikasiNama').innerText = (item.nomor_aplikasi || '-') + ' \u2022 ' + (item.nama_debitur || '-');
            document.getElementById('revModalUsaha').innerText = item.nama_usaha || item.jenis_debitur || 'Individu';
            document.getElementById('revModalPlafon').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(parseFloat(item.plafon_pengajuan || 0));

            // Utamakan keputusan CEO jika sudah ada keputusan final
            let rawStatus = (item.status_komite || item.status_pengajuan || 'Draft').trim();
            const pSt = (item.status_pengajuan || '').toLowerCase();
            const finalStList = ['disetujui', 'bersyarat', 'ditolak', 'revisi'];
            if (finalStList.some(x => pSt.includes(x))) {
                rawStatus = item.status_pengajuan;
            }
            const st = rawStatus.toLowerCase();

            const banner = document.getElementById('revModalStatusBanner');
            const badge = document.getElementById('revModalStatusBadge');
            const sub = document.getElementById('revModalStatusSub');
            const panduanBox = document.getElementById('revModalPanduanBox');
            const panduanTitle = document.getElementById('revModalPanduanTitle');
            const panduanDesc = document.getElementById('revModalPanduanDesc');
            const statusLabel = document.getElementById('revModalStatusLabel');
            const approverLabel = document.getElementById('revModalApproverLabel');

            if (statusLabel) {
                statusLabel.innerText = item.is_ceo_decision ? 'Keputusan Resmi Direktur Utama / CEO:' : 'Keputusan Resmi Komite Kredit / Reviewer:';
            }
            if (approverLabel) {
                approverLabel.innerText = item.is_ceo_decision ? 'Pejabat Pemutus (CEO / Direktur)' : 'Reviewer / Approver';
            }

            if (st.includes('bersyarat')) {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-amber-50 text-amber-900 border-amber-300 ring-1 ring-amber-200/50';
                badge.innerText = 'DISETUJUI BERSYARAT';
                sub.innerText = 'Pengajuan disetujui dengan klausul / ketentuan khusus dari Direktur Utama / CEO';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-amber-50/60 border-amber-200 text-amber-900';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Periksa klausul pada catatan di atas. Hubungi debitur untuk memenuhi syarat sebelum proses penandatanganan akad kredit.';
            } else if (st.includes('setuju')) {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-emerald-50 text-emerald-900 border-emerald-300 ring-1 ring-emerald-200/50';
                badge.innerText = 'DISETUJUI PENUH';
                sub.innerText = 'Pengajuan telah disetujui resmi oleh Direktur Utama / CEO';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-emerald-50/60 border-emerald-200 text-emerald-900';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Pengajuan telah disetujui. Anda dapat mengunduh / mencetak Surat Keputusan Kredit dan melanjutkan proses akad serta pencairan pembiayaan.';
            } else if (st.includes('tolak')) {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-rose-50 text-rose-900 border-rose-300 ring-1 ring-rose-200/50';
                badge.innerText = 'DITOLAK';
                sub.innerText = 'Pengajuan tidak disetujui berdasarkan telaah dan keputusan Direktur Utama / CEO';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-rose-50/60 border-rose-200 text-rose-900';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Pengajuan ditolak berdasarkan mitigasi risiko di atas. Anda dapat melihat Surat Keputusan Penolakan resmi dan menyampaikan penjelasan kepada nasabah secara profesional.';
            } else if (st.includes('revisi')) {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-purple-50 text-purple-900 border-purple-300 ring-1 ring-purple-200/50';
                badge.innerText = 'PERLU REVISI (DIKEMBALIKAN KE AO)';
                sub.innerText = 'Berkas dikembalikan untuk perbaikan data / dokumen pendukung';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-purple-50/60 border-purple-200 text-purple-900';
                panduanTitle.innerText = 'Instruksi Tindak Lanjut AO:';
                panduanDesc.innerText = 'Periksa catatan perbaikan di atas. Buka tombol "Edit Form" untuk merevisi isian atau dokumen yang diminta, kemudian ajukan ulang pada Tab 12.';
            } else if (st.includes('rekomendasi') || st.includes('tinjau') || st.includes('review') || st.includes('menunggu')) {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-blue-50 text-blue-900 border-blue-200';
                badge.innerText = 'MENUNGGU KEPUTUSAN FINAL CEO';
                sub.innerText = 'Berkas telah dievaluasi Reviewer dan sedang menunggu penetapan keputusan oleh Direktur Utama / CEO';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-blue-50/60 border-blue-200 text-blue-900';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Menunggu sidang komite atau penetapan keputusan oleh CEO. Pantau status pengajuan secara berkala.';
            } else if (st === 'diajukan') {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-blue-50 text-blue-900 border-blue-200';
                badge.innerText = 'SEDANG DIAJUKAN';
                sub.innerText = 'Berkas berada dalam antrean peninjauan oleh Tim Reviewer & Komite';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-blue-50/60 border-blue-200 text-blue-900';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Menunggu sidang atau evaluasi oleh Reviewer. Pastikan berkas pendukung sudah lengkap agar tidak ada kendala.';
            } else {
                banner.className = 'p-4 rounded-2xl border text-center flex flex-col items-center justify-center space-y-1.5 bg-slate-50 text-slate-800 border-slate-200';
                badge.innerText = 'STATUS DRAFT';
                sub.innerText = 'Berkas pengajuan masih berstatus draft (belum diajukan ke Reviewer)';
                panduanBox.className = 'p-3.5 rounded-2xl border text-xs bg-slate-50 border-slate-200 text-slate-700';
                panduanTitle.innerText = 'Tindak Lanjut Pengusul:';
                panduanDesc.innerText = 'Selesaikan pengisian 12 tahap formulir analisa kredit agar berkas dapat diajukan ke Reviewer & Komite Kredit.';
            }

            document.getElementById('revModalApprover').innerText = item.nama_reviewer || (item.is_ceo_decision ? 'Direktur Utama / CEO' : 'Reviewer / Komite Kredit');
            document.getElementById('revModalTanggal').innerText = item.tanggal_review ? item.tanggal_review : '-';

            const catatanElem = document.getElementById('revModalCatatan');
            if (item.catatan_reviewer && item.catatan_reviewer.trim() !== '') {
                catatanElem.innerText = '"' + item.catatan_reviewer.trim() + '"';
                catatanElem.classList.remove('text-slate-400');
                catatanElem.classList.add('text-slate-700');
            } else {
                catatanElem.innerText = 'Belum ada catatan khusus. Keputusan resmi tercatat pada sistem komite.';
                catatanElem.classList.remove('text-slate-700');
                catatanElem.classList.add('text-slate-400');
            }

            // Tampilkan tombol unduh/cetak Surat Keputusan jika keputusan sudah final
            const btnSK = document.getElementById('btnUnduhSuratKeputusanModal');
            const isFinalStatus = ['setuju', 'bersyarat', 'tolak', 'revisi'].some(x => st.includes(x)) || !!item.sudah_ada_sk || !!item.is_ceo_decision;
            if (btnSK) {
                if (isFinalStatus && !st.includes('draft') && !st.includes('diajukan') && !st.includes('menunggu')) {
                    btnSK.classList.remove('hidden');
                } else {
                    btnSK.classList.add('hidden');
                }
            }

            document.getElementById('modalHasilReview').classList.remove('hidden');
        }

        function tutupModalHasilReview() {
            document.getElementById('modalHasilReview').classList.add('hidden');
        }

        // Pop-up Surat Keputusan Kredit untuk Pengusul
        function bukaModalSuratKeputusanDariPengusul() {
            if (!activeKreditIdForSK) return;
            const modal = document.getElementById('modalSuratKeputusan');
            const iframe = document.getElementById('iframeSuratKeputusanPengusul');
            const item = (pengajuanDataStore || []).find(x => x.kredit_id == activeKreditIdForSK);
            if (item) {
                const subElem = document.getElementById('skModalSubJudul');
                if (subElem) subElem.innerText = 'Surat Keputusan Resmi Direktur Utama / CEO \u2022 ' + (item.nomor_aplikasi || '');
            }
            const urlSK = '<?= base_url('reviewer/surat-keputusan/') ?>/' + activeKreditIdForSK;
            const loader = document.getElementById('loadingIframeSuratKeputusanPengusul');
            if (loader) loader.classList.remove('hidden');
            if (iframe) iframe.src = urlSK;
            if (modal) {
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
            }
        }

        function tutupModalSuratKeputusanPengusul() {
            const modal = document.getElementById('modalSuratKeputusan');
            if (modal) {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }
            const iframe = document.getElementById('iframeSuratKeputusanPengusul');
            if (iframe) iframe.src = '';
        }

        function cetakIframeSuratKeputusanPengusul() {
            const iframe = document.getElementById('iframeSuratKeputusanPengusul');
            if (iframe && iframe.contentWindow) {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                    return;
                } catch(e) {}
            }
            if (activeKreditIdForSK) {
                window.open('<?= base_url('reviewer/surat-keputusan/') ?>/' + activeKreditIdForSK + '?print=1', '_blank');
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            filterTabelPengajuan(false);
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    filterTabelPengajuan(true);
                });
            }
        });

        // Dropdown Profil
        function toggleProfileDropdown(e) {
            e.stopPropagation();
            const menu = document.getElementById('dropdownMenuProfil');
            if (menu) menu.classList.toggle('hidden');
        }

        // Tutup dropdown & modal saat klik di luar
        document.addEventListener('click', function(e) {
            const dropdown = document.getElementById('userProfileDropdown');
            const menu = document.getElementById('dropdownMenuProfil');
            if (dropdown && !dropdown.contains(e.target) && menu) {
                menu.classList.add('hidden');
            }

            const mAi = document.getElementById('modalHasilAI');
            if (mAi && e.target === mAi) {
                tutupModalHasilAI();
            }
            const mRev = document.getElementById('modalHasilReview');
            if (mRev && e.target === mRev) {
                tutupModalHasilReview();
            }
            const mSK = document.getElementById('modalSuratKeputusan');
            if (mSK && e.target === mSK) {
                tutupModalSuratKeputusanPengusul();
            }
            const mPdf = document.getElementById('modalPreviewPdfPengajuan');
            if (mPdf && e.target === mPdf) {
                tutupPreviewPdfPengajuan();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                tutupModalHasilAI();
                tutupModalHasilReview();
                tutupModalSuratKeputusanPengusul();
                tutupPreviewPdfPengajuan();
            }
        });

        function hapusPengajuan(id, nomor) {
            const tr = document.getElementById(`row-kredit-${id}`);
            const mobileCard = document.getElementById(`card-kredit-${id}`);
            window.OtwSlikSync.confirmDeletePengajuan({
                id: id,
                nomor: nomor,
                basePath: '<?= rtrim((string)(parse_url(base_url(), PHP_URL_PATH) ?: ''), '/') ?>',
                endpointPath: '/pengajuan/hapus/' + id,
                trElement: tr,
                onSuccess: function () {
                    const idx = Array.isArray(pengajuanDataStore)
                        ? pengajuanDataStore.findIndex(x => String(x.kredit_id) === String(id))
                        : -1;
                    if (idx !== -1) {
                        pengajuanDataStore.splice(idx, 1);
                    }
                    if (tr) tr.remove();
                    if (mobileCard) mobileCard.remove();

                    filterTabelPengajuan(false);
                    const tbody = document.querySelector('#tabelPengajuan tbody');
                    if (tbody && tbody.querySelectorAll('tr.pengajuan-data-row').length === 0) {
                        tbody.innerHTML = `<tr><td colspan="9" class="text-center py-12 text-slate-400"><p class="font-medium text-slate-600">Belum ada pengajuan kredit yang tersedia.</p></td></tr>`;
                    }
                    const mobWrap = document.getElementById('mobileCardsPengajuan');
                    if (mobWrap && mobWrap.querySelectorAll('.pengajuan-mobile-card').length === 0) {
                        mobWrap.innerHTML = `<div class="text-center py-10 px-4 text-slate-400"><p class="font-semibold text-slate-600 text-sm">Belum ada pengajuan kredit yang tersedia.</p></div>`;
                    }
                }
            });
        }
    </script>
</body>
</html>
