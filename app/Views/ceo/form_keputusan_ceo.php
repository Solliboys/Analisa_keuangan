<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Review & Keputusan Pengajuan Kredit') ?></title>
    <link rel="stylesheet" href="<?= base_url('css/tailwind.min.css?v=' . (@filemtime(FCPATH . 'css/tailwind.min.css') ?: 1)) ?>">
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="stylesheet" href="<?= base_url('libs/sweetalert2/sweetalert2.min.css') ?>">
    <script src="<?= base_url('libs/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('css/otw-portal.css?v=' . (@filemtime(FCPATH . 'css/otw-portal.css') ?: 1)) ?>">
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
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen flex flex-col">

<?php
    $namaWeb     = !empty($pengaturan_sistem['nama_aplikasi']) ? $pengaturan_sistem['nama_aplikasi'] : 'OTW Approved';
    $namaLembaga = !empty($pengaturan_sistem['nama_lembaga']) ? $pengaturan_sistem['nama_lembaga'] : 'Portal Account Officer';
    $logoWeb     = !empty($pengaturan_sistem['logo_aplikasi']) ? $pengaturan_sistem['logo_aplikasi'] : 'img/logo-oap.png?v=2';

    $statusAplikasi  = $kredit['status_pengajuan'] ?? 'Draft';

    // Role session pengguna
    $userRole = strtolower(session()->get('jabatan') ?? '');
    $isCeoRole = ($userRole === 'ceo' || $userRole === 'direktur' || $userRole === 'direksi' || strpos($userRole, 'ceo') !== false || strpos($userRole, 'direk') !== false);

    // Form khusus CEO
    $currentDecision = $keputusan_ceo['status_approval'] ?? '';
    $currentCatatan  = $keputusan_ceo['catatan_approval'] ?? '';
    if (empty($currentDecision) && in_array($statusAplikasi, ['Disetujui', 'Disetujui Bersyarat', 'Bersyarat', 'Ditolak', 'Revisi'])) {
        $currentDecision = $statusAplikasi;
    }
    if ($currentDecision === 'Bersyarat') $currentDecision = 'Disetujui Bersyarat';

    // Hitung parameter 5C & Skor AI dari kolom database aktual
    $omzetVal = (float)($keuangan['pendapatan_rk'] ?? ($keuangan['pendapatan_rata_rata_bulanan'] ?? ($keuangan['pendapatan_bersih_bulan'] ?? 0)));
    if ($omzetVal <= 0 && !empty($keuangan['detail_pendapatan_rk'])) {
        $decP = json_decode($keuangan['detail_pendapatan_rk'], true);
        if (is_array($decP)) {
            foreach ($decP as $dp) $omzetVal += (float)($dp['nominal'] ?? 0);
        }
    }
    if ($omzetVal <= 0 && !empty($rekening) && is_array($rekening)) {
        foreach ($rekening as $rk) {
            $blnRk = max(1, (int)($rk['jumlah_bulan'] ?? 6));
            $omzetVal += round((float)($rk['total_mutasi_kredit'] ?? 0) / $blnRk);
        }
    }

    $angsuranVal = (float)($keuangan['angsuran_dipilih'] ?? ($keuangan['angsuran_installment'] ?? ($keuangan['angsuran_bulanan_usulan'] ?? 0)));
    if ($angsuranVal <= 0) {
        $plfTmp = (float)($kredit['plafon_pengajuan'] ?? 0);
        $tnrTmp = max(1, (int)($kredit['tenor_bulan'] ?? 12));
        $bngTmp = (float)($kredit['bunga_per_bulan'] ?? ((float)($kredit['bunga_per_tahun'] ?? 12) / 12));
        $rTmp   = $bngTmp / 100;
        $mtdTmp = strtoupper($kredit['perhitungan_bunga'] ?? 'ANUITAS');
        if ($plfTmp > 0) {
            if ($mtdTmp === 'ANUITAS' && $rTmp > 0) {
                $angsuranVal = round($plfTmp * ($rTmp / (1 - pow(1 + $rTmp, -$tnrTmp))));
            } else {
                $angsuranVal = round(($plfTmp / $tnrTmp) + ($plfTmp * $rTmp));
            }
        }
    }

    $labaVal = (float)($keuangan['nett_cashflow_rk'] ?? ($keuangan['total_cashflow_tersedia'] ?? ($keuangan['laba_bersih_operasional'] ?? 0)));
    if ($labaVal <= 0 && $omzetVal > 0) {
        $hppNom = (float)($keuangan['hpp_nominal_rk'] ?? 0);
        $bhNom  = (float)($keuangan['biaya_hidup_nominal_rk'] ?? 0);
        $blNom  = (float)($keuangan['beban_lainnya_nominal_rk'] ?? 0);
        $labaVal = max(0, $omzetVal - $hppNom - $bhNom - $blNom);
    }

    $dscVal = (float)($keuangan['rasio_dsc_rk'] ?? ($keuangan['rasio_dsc_iv'] ?? ($keuangan['dsc_rasio_rk'] ?? ($keuangan['rasio_dsc_dscr'] ?? 0))));
    if ($dscVal <= 0 && $angsuranVal > 0 && $labaVal > 0) {
        $dscVal = round($labaVal / $angsuranVal, 2);
    }

    if (empty($eval_5c)) {
        $eval_5c = (new \App\Services\GeminiAiService())->buildViewModel5C((int)($kredit['kredit_id'] ?? 0), $analisa ?? []);
    }
?>

    <!-- Top Bar Navigation -->
    <header class="bg-white border-t-2 border-t-blue-700 border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-14 sm:h-16 items-center gap-3">
                <!-- Tombol Kembali Saja Sesuai Permintaan User -->
                <a href="<?= base_url('dashboard') ?>" class="inline-flex items-center gap-2 px-3.5 py-1.5 sm:py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:text-blue-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition shadow-xs" title="Kembali ke Dashboard">
                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    <span>Kembali</span>
                </a>

                <!-- Right Actions: Status Badge -->
                <div class="flex items-center gap-2 shrink-0">
                    <?php
                        $badgeHeader = 'bg-blue-50 text-blue-700 border-blue-200';
                        if ($statusAplikasi === 'Disetujui') $badgeHeader = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                        elseif (strpos(strtolower($statusAplikasi), 'bersyarat') !== false) $badgeHeader = 'bg-amber-50 text-amber-700 border-amber-200';
                        elseif (strpos(strtolower($statusAplikasi), 'revisi') !== false) $badgeHeader = 'bg-purple-50 text-purple-700 border-purple-300 ring-1 ring-purple-200/50';
                        elseif ($statusAplikasi === 'Ditolak') $badgeHeader = 'bg-rose-50 text-rose-700 border-rose-200';
                    ?>
                    <span class="inline-flex items-center px-2.5 sm:px-3 py-1 rounded-full text-xs font-semibold border whitespace-nowrap <?= $badgeHeader ?>">
                        Status: <?= esc($statusAplikasi) ?>
                    </span>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="w-full max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6 flex-1 min-w-0 space-y-6">
        
        <!-- ============================================================== -->
        <!-- 1. BAGIAN ATAS: RINGKASAN BERKAS INPUTAN PENGUSUL              -->
        <!-- ============================================================== -->
        <div class="w-full">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <!-- Header Card Ringkasan Inputan -->
                <div class="p-4 sm:p-5 border-b border-blue-100 bg-blue-50/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3 min-h-0 sm:min-h-[92px]">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-xs font-bold text-blue-700 uppercase tracking-wider">No. Aplikasi: <?= esc($kredit['nomor_aplikasi']) ?></span>
                            <span class="text-slate-300 hidden sm:inline">&bull;</span>
                            <span class="text-xs text-slate-500 font-medium"><?= date('d F Y', strtotime($kredit['created_at'])) ?></span>
                        </div>
                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">
                            <?= esc(($kredit['nama_debitur'] ?? '') ?: 'Nama Debitur Belum Terisi') ?>
                        </h2>
                        <span class="text-xs text-slate-500 font-medium"><?= esc(($kredit['nama_usaha'] ?? '') ?: ($kredit['jenis_debitur'] ?? 'Individu')) ?></span>
                    </div>
                    <div class="sm:text-right">
                        <span class="text-[11px] text-slate-500 uppercase font-bold tracking-wider block">Plafon Pengajuan</span>
                        <div class="text-lg sm:text-xl font-extrabold text-blue-700">
                            Rp <?= number_format((float)($kredit['plafon_pengajuan'] ?? 0), 0, ',', '.') ?>
                        </div>
                        <span class="text-xs text-slate-500 font-medium"><?= (int)($kredit['tenor_bulan'] ?? 12) ?> Bulan &bull; <?= esc($kredit['skema_pembayaran'] ?? 'Installment') ?></span>
                    </div>
                </div>

                <!-- Body: 4 Kotak Ringkas Data Pokok Pengajuan -->
                <div class="p-4 sm:p-5 flex flex-col justify-between space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-2 min-w-0">
                            <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                            <span>Ringkasan Berkas Inputan Pengusul</span>
                        </h3>
                        <span class="text-[11px] font-medium text-slate-400 shrink-0 whitespace-nowrap">Data Pokok Analisis</span>
                    </div>

                    <!-- Grid 4 Kotak (4 Kolom pada layar lebar) -->
                    <?php
                        // Helper kalkulasi untuk 4 Kotak Ringkasan
                        $isBadan = (isset($kredit['jenis_debitur']) && (stripos($kredit['jenis_debitur'], 'badan') !== false || stripos($kredit['jenis_debitur'], 'pt') !== false || stripos($kredit['jenis_debitur'], 'cv') !== false));
                        $labelIdentitas = $isBadan ? 'NPWP/NIB' : 'NIK';
                        $nomorIdentitas = $isBadan ? (($kredit['npwp_badan'] ?? '') ?: ($kredit['npwp_pribadi'] ?? '')) : ($kredit['npwp_pribadi'] ?? '');

                        // SLIK status & ringkasan
                        $statusSlik = $kredit['status_slik'] ?? 'Belum Terbit';
                        $isSlikTerbit = (strcasecmp($statusSlik, 'Terbit') === 0);
                        $statusColor = $isSlikTerbit ? 'text-emerald-700' : 'text-amber-700';

                        if ($isSlikTerbit) {
                            $ringkasanSlik = !empty($kredit['ringkasan_slik']) ? $kredit['ringkasan_slik'] : 'Riwayat pembayaran lancar, tidak ada catatan tunggakan fasilitas kredit aktif.';
                            $hasilSlik = !empty($kredit['hasil_slik']) ? $kredit['hasil_slik'] : 'Kol 1 (Lancar)';
                            $isAdaTunggakan = (stripos($hasilSlik, 'tunggakan') !== false || stripos($hasilSlik, 'kol 2') !== false || stripos($hasilSlik, 'kol 3') !== false || stripos($hasilSlik, 'kol 4') !== false || stripos($hasilSlik, 'kol 5') !== false);
                            $hasilColor = $isAdaTunggakan ? 'text-rose-600' : 'text-emerald-700';
                        } else {
                            $ringkasanSlik = 'Menunggu verifikasi riwayat fasilitas kredit aktif dari Petugas SLIK.';
                            $hasilSlik = 'Belum Terbit';
                            $hasilColor = 'text-amber-600';
                        }

                        // DSC Rasio status & warna
                        if ($dscVal <= 0 && ($labaVal <= 0 || $angsuranVal <= 0)) {
                            $dscDisplay = '— (Belum Dihitung)';
                            $dscColor   = 'text-slate-500';
                        } elseif ($dscVal >= 1.30) {
                            $dscDisplay = number_format($dscVal, 2) . 'x (Aman)';
                            $dscColor   = 'text-emerald-700';
                        } elseif ($dscVal >= 1.00) {
                            $dscDisplay = number_format($dscVal, 2) . 'x (Waspada)';
                            $dscColor   = 'text-amber-700';
                        } else {
                            $dscDisplay = number_format($dscVal, 2) . 'x (Defisit)';
                            $dscColor   = 'text-rose-600';
                        }
                    ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 items-stretch">
                            <!-- 1. Debitur & Usaha -->
                            <div class="p-3.5 bg-slate-50/80 rounded-xl border border-slate-200/80 flex flex-col justify-between min-h-[145px]">
                                <span class="font-bold text-slate-900 block text-xs border-b border-slate-200/80 pb-1 flex items-center justify-between">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-4 h-4 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-[10px] font-extrabold shrink-0">1</span>
                                        <span>Calon Debitur & Usaha</span>
                                    </div>
                                    <span class="text-[10px] font-semibold <?= $isBadan ? 'text-indigo-700 bg-indigo-50 border border-indigo-200' : 'text-slate-600 bg-slate-200/70' ?> px-1.5 py-0.5 rounded"><?= $isBadan ? 'Badan Usaha' : 'Perorangan' ?></span>
                                </span>
                                <div class="space-y-1 my-1.5 text-xs">
                                    <div class="truncate">
                                        <span class="text-slate-400 text-[10px] block"><?= $isBadan ? 'Nama Perusahaan / Debitur:' : 'Nama Debitur:' ?></span>
                                        <strong class="text-slate-800 text-xs block truncate"><?= esc(($kredit['nama_debitur'] ?? '') ?: '-') ?></strong>
                                    </div>
                                    <div class="truncate">
                                        <span class="text-slate-400 text-[11px] block">Usaha & Lama:</span>
                                        <span class="text-blue-800 font-bold block truncate"><?= esc(($kredit['nama_usaha'] ?? '') ?: '-') ?> (<?= esc(($kredit['lama_usaha'] ?? '') ?: '-') ?>)</span>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] pt-0.5">
                                        <span class="text-slate-400 text-[11px]">Pengusul:</span>
                                        <span class="font-semibold text-slate-700 truncate max-w-[150px]"><?= esc(($kredit['nama_pengusul'] ?? '') ?: '-') ?></span>
                                    </div>
                                </div>
                                <div class="text-[11px] text-slate-500 pt-1 border-t border-slate-200/50 flex justify-between">
                                    <span>HP: <?= esc(($kredit['nomor_hp'] ?? '') ?: '-') ?></span>
                                    <span><?= $labelIdentitas ?>: <?= esc($nomorIdentitas ?: '-') ?></span>
                                </div>
                            </div>

                            <!-- 2. Struktur Pembiayaan -->
                            <div class="p-3.5 bg-slate-50/80 rounded-xl border border-slate-200/80 flex flex-col justify-between min-h-[145px]">
                                <span class="font-bold text-slate-900 block text-xs border-b border-slate-200/80 pb-1 flex items-center gap-1.5">
                                    <span class="w-4 h-4 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-[10px] font-extrabold shrink-0">2</span>
                                    <span>Struktur Pembiayaan</span>
                                </span>
                                <div class="space-y-1 my-1.5 text-xs">
                                    <div>
                                        <span class="text-slate-400 text-[11px] block">Plafon Pinjaman:</span>
                                        <strong class="text-blue-700 text-sm block">Rp <?= number_format((float)($kredit['plafon_pengajuan'] ?? 0), 0, ',', '.') ?></strong>
                                    </div>
                                    <div class="flex justify-between text-xs">
                                        <span>Tenor: <strong><?= (int)($kredit['tenor_bulan'] ?? 12) ?> Bulan</strong></span>
                                        <span>Bunga: <strong><?= (float)($kredit['bunga_per_bulan'] ?? 2) ?>% / Bln</strong></span>
                                    </div>
                                </div>
                                <div class="text-[11px] text-blue-700 font-bold pt-1 border-t border-slate-200/50 flex justify-between">
                                    <span><?= esc($kredit['skema_pembayaran'] ?? 'Installment') ?></span>
                                    <span>Est: Rp <?= number_format($angsuranVal, 0, ',', '.') ?>/bln</span>
                                </div>
                            </div>

                            <!-- 3. SLIK OJK -->
                            <div class="p-3.5 bg-slate-50/80 rounded-xl border border-slate-200/80 flex flex-col justify-between min-h-[145px]">
                                <span class="font-bold text-slate-900 block text-xs border-b border-slate-200/80 pb-1 flex items-center gap-1.5">
                                    <span class="w-4 h-4 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-[10px] font-extrabold shrink-0">3</span>
                                    <span>SLIK OJK (iDeb)</span>
                                </span>
                                <div class="space-y-1 my-1.5 text-xs flex-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-400 text-[11px]">Status SLIK:</span>
                                        <span class="font-bold <?= $statusColor ?>">
                                            <?= esc($statusSlik) ?>
                                        </span>
                                    </div>
                                    <p class="text-slate-700 text-[11px] line-clamp-2 leading-relaxed mt-1">
                                        <?= esc($ringkasanSlik) ?>
                                    </p>
                                </div>
                                <div class="text-[11px] text-slate-500 pt-1 border-t border-slate-200/50 flex justify-between items-center">
                                    <span>Hasil:</span>
                                    <span class="font-bold <?= $hasilColor ?>">
                                        <?= esc($hasilSlik) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- 4. Agunan & Arus Kas -->
                            <div class="p-3.5 bg-slate-50/80 rounded-xl border border-slate-200/80 flex flex-col justify-between min-h-[145px]">
                                <span class="font-bold text-slate-900 block text-xs border-b border-slate-200/80 pb-1 flex items-center gap-1.5">
                                    <span class="w-4 h-4 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-[10px] font-extrabold shrink-0">4</span>
                                    <span>Agunan & Arus Kas</span>
                                </span>
                                <div class="space-y-1 my-1.5 text-xs">
                                    <div class="flex justify-between">
                                        <span class="text-slate-400 text-[11px]">Nilai Likuidasi (LV):</span>
                                        <strong class="text-slate-800">Rp <?= number_format($total_lv, 0, ',', '.') ?></strong>
                                    </div>
                                    <div class="flex justify-between items-baseline gap-2">
                                        <span class="text-slate-400 text-[11px] shrink-0">Coverage Jaminan:</span>
                                        <strong class="text-blue-700 truncate max-w-[140px] sm:max-w-[200px]" title="<?= $coverage_lv ?>%"><?= $coverage_lv ?>%</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-400 text-[11px]">Omzet Bulanan:</span>
                                        <strong class="text-slate-800">Rp <?= number_format($omzetVal, 0, ',', '.') ?></strong>
                                    </div>
                                </div>
                                <div class="text-[11px] pt-1 border-t border-slate-200/50 flex justify-between items-center">
                                    <span class="text-slate-500">Rasio DSC:</span>
                                    <strong class="<?= $dscColor ?> font-bold"><?= $dscDisplay ?></strong>
                                </div>
                            </div>
                        </div>


                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- 2. BAGIAN BAWAH: LEMBAR KEPUTUSAN CEO                          -->
            <!-- ============================================================== -->
            <div class="w-full">
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                    <!-- Header Card -->
                    <div class="p-4 sm:p-5 border-b border-slate-100 bg-blue-50/60 min-h-0 sm:min-h-[92px] flex flex-col justify-center">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full <?= !empty($currentDecision) ? 'bg-emerald-500' : 'bg-blue-600 animate-pulse' ?>"></span>
                                <h2 class="text-xs sm:text-sm font-extrabold text-blue-900 uppercase tracking-wider">
                                    Lembar Keputusan CEO
                                </h2>
                            </div>
                            <?php if (!empty($currentDecision) && in_array($currentDecision, ['Disetujui', 'Disetujui Bersyarat', 'Ditolak', 'Revisi'])): ?>
                                <span class="px-2.5 py-0.5 rounded-md text-[10px] font-extrabold bg-blue-100 text-blue-800 border border-blue-200 shrink-0">
                                    Mode Lihat (Sudah Diputuskan)
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-blue-700/80 mt-1">
                            <?php if (!empty($currentDecision) && in_array($currentDecision, ['Disetujui', 'Disetujui Bersyarat', 'Ditolak', 'Revisi'])): ?>
                                Pemeriksaan telaah selesai. Keputusan CEO tercatat resmi pada risalah komite.
                            <?php else: ?>
                                Tetapkan keputusan komite kredit resmi beserta catatan pertimbangan CEO.
                            <?php endif; ?>
                        </p>
                    </div>

                    <?php 
                        $isFinalized = in_array($statusAplikasi, ['Disetujui', 'Disetujui Bersyarat', 'Bersyarat', 'Ditolak', 'Revisi']) 
                                       || !empty($keputusan_ceo);
                        
                        // Di mode read-only (finalized), gunakan status keputusan resmi CEO / pengajuan
                        if ($isFinalized) {
                            if (!empty($keputusan_ceo['status_approval'])) {
                                $currentDecision = $keputusan_ceo['status_approval'];
                                $currentCatatan  = $keputusan_ceo['catatan_approval'] ?? '';
                            } else {
                                $currentDecision = in_array($statusAplikasi, ['Disetujui', 'Disetujui Bersyarat', 'Bersyarat', 'Ditolak', 'Revisi']) 
                                    ? $statusAplikasi 
                                    : ($keputusan_ceo['status_approval'] ?? $statusAplikasi);
                                $currentCatatan  = !empty($keputusan_ceo['catatan_approval']) 
                                    ? $keputusan_ceo['catatan_approval'] 
                                    : ($kredit['catatan_approval_ceo'] ?? ($kredit['catatan_analis'] ?? ''));
                            }
                            if ($currentDecision === 'Bersyarat') $currentDecision = 'Disetujui Bersyarat';
                        }
                    ?>

                    <?php if ($isFinalized): ?>
                        <!-- ============================================================== -->
                        <!-- TAMPILAN READ-ONLY: KETIKA PETUGAS REVIEW TELAH SELESAI       -->
                        <!-- CEO CUKUP MELIHAT, BEGITUPUN SEBALIKNYA                        -->
                        <!-- ============================================================== -->
                        <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between space-y-4">
                            <?php
                                $finalAlertClass = 'bg-slate-50 border-slate-200 text-slate-900';
                                $finalIconClass  = 'bg-slate-600 text-white';
                                $finalBadgeClass = 'bg-slate-100 text-slate-800 border-slate-300';
                                $finalDotClass   = 'bg-slate-600';
                                $finalTitle      = 'Keputusan Resmi Telah Ditetapkan';
                                $finalDesc       = 'Keputusan telah disahkan dalam risalah komite.';

                                if ($currentDecision === 'Disetujui') {
                                    $finalAlertClass = 'bg-emerald-50/80 border-emerald-200 text-emerald-900';
                                    $finalIconClass  = 'bg-emerald-600 text-white';
                                    $finalBadgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                                    $finalDotClass   = 'bg-emerald-600';
                                    $finalTitle      = $isCeoRole ? 'Pemberitahuan CEO: Pengajuan Disetujui' : 'Pengajuan Telah Disetujui Penuh';
                                    $finalDesc       = 'Pengajuan telah disetujui tanpa syarat dan siap untuk proses realisasi / pencairan.';
                                } elseif ($currentDecision === 'Disetujui Bersyarat' || $currentDecision === 'Bersyarat') {
                                    $finalAlertClass = 'bg-amber-50/80 border-amber-200 text-amber-900';
                                    $finalIconClass  = 'bg-amber-500 text-white';
                                    $finalBadgeClass = 'bg-amber-100 text-amber-800 border-amber-300';
                                    $finalDotClass   = 'bg-amber-600';
                                    $finalTitle      = 'Persetujuan Bersyarat Ditetapkan';
                                    $finalDesc       = 'Pengajuan disetujui dengan klausul syarat khusus sebelum realisasi akad kredit.';
                                } elseif ($currentDecision === 'Revisi') {
                                    $finalAlertClass = 'bg-purple-50/80 border-purple-200 text-purple-900';
                                    $finalIconClass  = 'bg-purple-600 text-white';
                                    $finalBadgeClass = 'bg-purple-100 text-purple-800 border-purple-300';
                                    $finalDotClass   = 'bg-purple-600';
                                    $finalTitle      = 'Berkas Dikembalikan untuk Revisi (AO)';
                                    $finalDesc       = 'Berkas telah dikembalikan ke Staf Pengusul (AO) untuk perbaikan data/dokumen sesuai catatan instruksi di bawah.';
                                } elseif ($currentDecision === 'Ditolak') {
                                    $finalAlertClass = 'bg-rose-50/80 border-rose-200 text-rose-900';
                                    $finalIconClass  = 'bg-rose-600 text-white';
                                    $finalBadgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                                    $finalDotClass   = 'bg-rose-600';
                                    $finalTitle      = 'Pengajuan Kredit Ditolak';
                                    $finalDesc       = 'Pengajuan tidak disetujui berdasarkan evaluasi mitigasi risiko kredit.';
                                }
                            ?>
                            <!-- Alert Status Final -->
                            <div class="p-4 rounded-xl border flex items-start gap-3 <?= $finalAlertClass ?>">
                                <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?= $finalIconClass ?>">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-black uppercase tracking-wider">
                                        <?= esc($finalTitle) ?>
                                    </h4>
                                    <p class="text-xs mt-0.5 leading-relaxed opacity-90">
                                        <?= $isCeoRole ? 'Anda berada dalam <strong>Mode Lihat (Read-Only)</strong>. ' . esc($finalDesc) : esc($finalDesc) ?>
                                    </p>
                                </div>
                            </div>

                            <!-- Ringkasan Hasil Keputusan -->
                            <div class="space-y-3">
                                <div>
                                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Status Keputusan:</span>
                                    <div class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-black border shadow-2xs <?= $finalBadgeClass ?>">
                                        <span class="w-2.5 h-2.5 rounded-full <?= $finalDotClass ?>"></span>
                                        <span><?= strtoupper(esc($currentDecision)) ?></span>
                                    </div>
                                </div>

                                <div>
                                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Catatan Keputusan CEO / Syarat Realisasi:</span>
                                    <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 leading-relaxed font-medium">
                                        <?= nl2br(esc($currentCatatan ?: 'Tidak ada catatan khusus yang dicantumkan.')) ?>
                                    </div>
                                </div>

                                <?php 
                                    $rawReadOnlyNotes = $daftar_catatan_reviewer ?? [];
                                    if (empty($rawReadOnlyNotes) && !empty($catatan_dari_reviewer)) {
                                        $rawReadOnlyNotes = [$catatan_dari_reviewer];
                                    }
                                    // Tampilkan HANYA catatan terbaru dari masing-masing reviewer
                                    $latestReadOnly = [];
                                    foreach ($rawReadOnlyNotes as $rNote) {
                                        $k = !empty($rNote['user_id']) ? 'u_' . $rNote['user_id'] : 'n_' . strtolower(trim($rNote['nama_approver'] ?? ''));
                                        if (empty($k) || $k === 'n_') $k = 'idx_' . uniqid();
                                        $latestReadOnly[$k] = $rNote;
                                    }
                                    $daftarReadOnlyNotes = array_values($latestReadOnly);
                                ?>
                                <?php if (!empty($daftarReadOnlyNotes)): ?>
                                <div>
                                    <span class="text-[11px] font-bold text-indigo-500 uppercase tracking-wider block mb-1">Catatan dari Reviewer (<?= count($daftarReadOnlyNotes) ?>):</span>
                                    <div class="space-y-2">
                                        <?php foreach ($daftarReadOnlyNotes as $rNote): ?>
                                            <?php 
                                                $noteText = trim($rNote['catatan_approval'] ?? '');
                                                if (empty($noteText)) continue;
                                                $revName  = $rNote['nama_approver'] ?? 'Reviewer';
                                                $revDate  = !empty($rNote['tanggal_approval']) ? date('d F Y', strtotime($rNote['tanggal_approval'])) : (!empty($rNote['created_at']) ? date('d F Y', strtotime($rNote['created_at'])) : '');
                                                $revRek   = $rNote['status_approval'] ?? '';
                                            ?>
                                            <div class="p-3 bg-indigo-50/70 border border-indigo-200/80 rounded-xl text-xs text-slate-800 leading-relaxed font-medium space-y-1.5">
                                                <div><?= nl2br(esc($noteText)) ?></div>
                                                <div class="pt-1.5 border-t border-indigo-200/50 text-[10px] text-indigo-500/80 flex items-center justify-between flex-wrap gap-1">
                                                    <div class="flex items-center gap-1.5">
                                                        <span>Oleh: <strong class="text-indigo-700"><?= esc($revName) ?></strong></span>
                                                        <?php if (!empty($revRek) && !in_array($revRek, ['Ditinjau Reviewer', 'Pending', 'Menunggu Review'])): ?>
                                                            <?php
                                                                $badgeClass = 'bg-indigo-100 text-indigo-800 border-indigo-200';
                                                                if (stripos($revRek, 'tidak') !== false || stripos($revRek, 'tolak') !== false) {
                                                                    $badgeClass = 'bg-rose-100 text-rose-800 border-rose-200';
                                                                } elseif (stripos($revRek, 'rekomendasi') !== false || stripos($revRek, 'setuju') !== false) {
                                                                    $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-200';
                                                                }
                                                            ?>
                                                            <span class="inline-flex px-1.5 py-0.5 rounded text-[9px] font-bold border <?= $badgeClass ?>"><?= esc($revRek) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if (!empty($revDate)): ?><span><?= $revDate ?></span><?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Detail Pemutus / CEO -->
                            <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs text-slate-600">
                                <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                    <span class="text-slate-400">Diputuskan Oleh:</span>
                                    <span class="font-bold text-slate-800"><?= esc($keputusan_ceo['nama_approver'] ?? ($nama_lengkap ?? 'Direktur Utama / CEO')) ?></span>
                                </div>
                                <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                    <span class="text-slate-400">Peran Komite:</span>
                                    <span class="font-semibold text-blue-700"><?= esc($keputusan_ceo['role_approver'] ?? 'Direktur Utama / CEO') ?></span>
                                </div>
                                <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                    <span class="text-slate-400">Tanggal Pengesahan:</span>
                                    <span class="font-medium text-slate-700"><?= !empty($keputusan_ceo['tanggal_approval']) ? date('d F Y', strtotime($keputusan_ceo['tanggal_approval'])) : (!empty($kredit['updated_at']) ? date('d F Y', strtotime($kredit['updated_at'])) : date('d F Y')) ?></span>
                                </div>
                            </div>

                            <!-- Action Buttons Mode Lihat: Tombol Surat Keputusan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                                <button type="button" onclick="bukaModalSuratKeputusan()"
                                   class="py-3 px-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-xs uppercase tracking-wider rounded-xl transition shadow-sm hover:shadow flex items-center justify-center gap-2 cursor-pointer">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                                    <span>Lihat Surat Keputusan</span>
                                </button>

                                <a href="<?= base_url('dashboard') ?>" 
                                   class="py-3 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition text-center flex items-center justify-center">
                                    Kembali ke Dashboard CEO
                                </a>
                            </div>

                            <?php if ($userRole === 'superadmin'): ?>
                                <button type="button" onclick="document.getElementById('containerFormEditReviewer').classList.toggle('hidden')" 
                                        class="w-full py-2 px-3 text-[11px] text-slate-400 hover:text-slate-600 font-medium transition text-center cursor-pointer">
                                    &bull; Superadmin: Buka Formulir Revisi Keputusan &bull;
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div id="containerFormEditReviewer" class="<?= $isFinalized ? 'hidden' : '' ?> flex-1 flex flex-col justify-between">
                    <form id="formKeputusanReviewer" action="<?= base_url('reviewer/simpan-keputusan') ?>" method="POST" class="p-4 sm:p-5 flex-1 flex flex-col justify-between space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="kredit_id" value="<?= esc($kredit['kredit_id']) ?>">

                        <?php 
                            // Tampilkan catatan reviewer (mendukung multi-review jika ada review tambahan)
                            $rawReviewerNotes = $daftar_catatan_reviewer ?? [];
                            if (empty($rawReviewerNotes) && !empty($catatan_dari_reviewer)) {
                                $rawReviewerNotes = [$catatan_dari_reviewer];
                            }
                            // Tampilkan HANYA catatan terbaru dari masing-masing reviewer
                            $latestPerRev = [];
                            foreach ($rawReviewerNotes as $rNote) {
                                $k = !empty($rNote['user_id']) ? 'u_' . $rNote['user_id'] : 'n_' . strtolower(trim($rNote['nama_approver'] ?? ''));
                                if (empty($k) || $k === 'n_') $k = 'idx_' . uniqid();
                                $latestPerRev[$k] = $rNote;
                            }
                            $daftarReviewerNotes = array_values($latestPerRev);
                        ?>
                        <?php if (!empty($daftarReviewerNotes)): ?>
                        <!-- Catatan Hasil Review dari Reviewer (Hanya Catatan Terbaru per Petugas) -->
                        <div class="p-4 rounded-xl border border-indigo-200 bg-indigo-50/60 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"></path></svg>
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-black text-indigo-900 uppercase tracking-wider">Catatan Hasil Review</h4>
                                        <p class="text-[11px] text-indigo-600/80">Catatan dari Reviewer untuk bahan pertimbangan keputusan</p>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700 border border-indigo-200 shadow-2xs">
                                    Catatan Terbaru
                                </span>
                            </div>

                            <div class="space-y-2.5">
                                <?php
                                    $filteredNotes = $daftarReviewerNotes;
                                ?>
                                <?php foreach ($filteredNotes as $idx => $rNote): ?>
                                    <?php 
                                        $noteText = trim($rNote['catatan_approval'] ?? '');
                                        if (empty($noteText)) continue;
                                        $revName  = $rNote['nama_approver'] ?? 'Reviewer';
                                        $revDate  = !empty($rNote['tanggal_approval']) ? date('d F Y', strtotime($rNote['tanggal_approval'])) : (!empty($rNote['created_at']) ? date('d F Y', strtotime($rNote['created_at'])) : '');
                                        $revRek   = $rNote['status_approval'] ?? '';
                                    ?>
                                    <div class="p-3 bg-white rounded-xl border border-indigo-200/80 shadow-2xs space-y-2">
                                        <div class="text-xs text-slate-800 leading-relaxed font-medium">
                                            <?= nl2br(esc($noteText)) ?>
                                        </div>

                                        <div class="flex items-center justify-between text-[10px] text-indigo-500/80 pt-1.5 border-t border-indigo-100/80 flex-wrap gap-1">
                                            <div class="flex items-center gap-1.5">
                                                <span>Oleh: <strong class="text-indigo-700"><?= esc($revName) ?></strong></span>
                                                <?php if (!empty($revRek) && !in_array($revRek, ['Ditinjau Reviewer', 'Pending', 'Menunggu Review'])): ?>
                                                    <?php
                                                        $rekBadgeClass = 'bg-slate-100 text-slate-700 border-slate-300';
                                                        if (stripos($revRek, 'tidak') !== false || stripos($revRek, 'tolak') !== false) {
                                                            $rekBadgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                                                        } elseif (stripos($revRek, 'rekomendasi') !== false || stripos($revRek, 'setuju') !== false) {
                                                            $rekBadgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                                                        } elseif (stripos($revRek, 'bersyarat') !== false) {
                                                            $rekBadgeClass = 'bg-amber-100 text-amber-800 border-amber-300';
                                                        } elseif (stripos($revRek, 'revisi') !== false) {
                                                            $rekBadgeClass = 'bg-purple-100 text-purple-800 border-purple-300';
                                                        }
                                                    ?>
                                                    <span class="inline-flex px-1.5 py-0.5 rounded text-[9px] font-bold border <?= $rekBadgeClass ?>"><?= esc($revRek) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($revDate)): ?>
                                                <span><?= $revDate ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Pilihan Keputusan: 4 OPSI Khusus CEO (Setuju, Bersyarat, Revisi ke AO, Tolak) -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Pilihan Keputusan Final <span class="text-rose-500">*</span>
                                </label>
                                <span class="text-[11px] text-slate-400">
                                    Pilih 1 dari 4 opsi keputusan
                                </span>
                            </div>
                            
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <!-- 1. Option Setuju -->
                                <label class="cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center <?= $currentDecision === 'Disetujui' ? 'border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-200' : 'border-slate-200 hover:border-emerald-300 hover:bg-emerald-50/30' ?>" id="labelPilihanSetuju">
                                    <input type="radio" name="keputusan" value="Disetujui" class="sr-only" <?= $currentDecision === 'Disetujui' ? 'checked' : '' ?> onchange="updateKeputusanUI()">
                                    <div class="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center mb-1.5 shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                    </div>
                                    <span class="text-xs font-extrabold text-emerald-800">Setuju</span>
                                    <span class="text-[10px] text-slate-500 mt-0.5 leading-tight">Disetujui Penuh</span>
                                </label>

                                <!-- 2. Option Bersyarat -->
                                <label class="cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center <?= ($currentDecision === 'Disetujui Bersyarat' || $currentDecision === 'Bersyarat') ? 'border-amber-500 bg-amber-50/70 ring-2 ring-amber-200' : 'border-slate-200 hover:border-amber-300 hover:bg-amber-50/30' ?>" id="labelPilihanBersyarat">
                                    <input type="radio" name="keputusan" value="Disetujui Bersyarat" class="sr-only" <?= ($currentDecision === 'Disetujui Bersyarat' || $currentDecision === 'Bersyarat') ? 'checked' : '' ?> onchange="updateKeputusanUI()">
                                    <div class="w-8 h-8 rounded-full bg-amber-500 text-white flex items-center justify-center mb-1.5 shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                    </div>
                                    <span class="text-xs font-extrabold text-amber-800">Bersyarat</span>
                                    <span class="text-[10px] text-slate-500 mt-0.5 leading-tight">Syarat Khusus</span>
                                </label>

                                <!-- 3. Option Revisi ke AO -->
                                <label class="cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center <?= $currentDecision === 'Revisi' ? 'border-purple-500 bg-purple-50/70 ring-2 ring-purple-200' : 'border-slate-200 hover:border-purple-300 hover:bg-purple-50/30' ?>" id="labelPilihanRevisi">
                                    <input type="radio" name="keputusan" value="Revisi" class="sr-only" <?= $currentDecision === 'Revisi' ? 'checked' : '' ?> onchange="updateKeputusanUI()">
                                    <div class="w-8 h-8 rounded-full bg-purple-600 text-white flex items-center justify-center mb-1.5 shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 10h10a5 5 0 015 5v2m0 0l-4-4m4 4l4-4M3 10l4-4m-4 4l4 4"></path></svg>
                                    </div>
                                    <span class="text-xs font-extrabold text-purple-800">Revisi ke AO</span>
                                    <span class="text-[10px] text-slate-500 mt-0.5 leading-tight">Kembalikan Berkas</span>
                                </label>

                                <!-- 4. Option Tolak -->
                                <label class="cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center <?= $currentDecision === 'Ditolak' ? 'border-rose-500 bg-rose-50/70 ring-2 ring-rose-200' : 'border-slate-200 hover:border-rose-300 hover:bg-rose-50/30' ?>" id="labelPilihanTolak">
                                    <input type="radio" name="keputusan" value="Ditolak" class="sr-only" <?= $currentDecision === 'Ditolak' ? 'checked' : '' ?> onchange="updateKeputusanUI()">
                                    <div class="w-8 h-8 rounded-full bg-rose-600 text-white flex items-center justify-center mb-1.5 shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
                                    </div>
                                    <span class="text-xs font-extrabold text-rose-800">Ditolak</span>
                                    <span class="text-[10px] text-slate-500 mt-0.5 leading-tight">Tolak Berkas</span>
                                </label>
                            </div>
                        </div>

                        <!-- Teks Input: Catatan & Pertimbangan CEO -->
                        <div class="flex-1 flex flex-col">
                            <div class="flex justify-between items-center mb-1.5">
                                <label for="catatanKeputusan" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Catatan Keputusan CEO <span class="text-rose-500 font-bold">*</span>
                                </label>
                            </div>
                            <textarea id="catatanKeputusan" name="catatan" rows="3" 
                                      class="w-full text-xs text-slate-800 bg-white border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-blue-200 focus:border-blue-600 transition placeholder:text-slate-400 shadow-2xs"
                                      style="background-color: #ffffff !important; color: #0f172a !important;"
                                      placeholder="Tuliskan catatan pertimbangan kelayakan kredit, klausul syarat pencairan, atau alasan penolakan..."><?= esc($currentCatatan) ?></textarea>
                            <p class="text-[11px] text-slate-400 mt-1" id="catatanHelperText">
                                Catatan ini akan dicatat resmi dalam risalah komite dan tertulis di dokumen keputusan.
                            </p>
                        </div>

                        <!-- Info Pejabat CEO -->
                        <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs text-slate-600">
                            <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                <span class="text-slate-400">Nama Pejabat:</span>
                                <span class="font-bold text-slate-800"><?= esc($nama_lengkap ?? 'Direktur Utama / CEO') ?></span>
                            </div>
                            <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                <span class="text-slate-400">Jabatan:</span>
                                <span class="font-semibold text-blue-700"><?= esc($jabatan ?? 'CEO') ?></span>
                            </div>
                            <div class="flex justify-between sm:flex-col sm:gap-0.5">
                                <span class="text-slate-400">Tanggal Keputusan:</span>
                                <span class="font-medium text-slate-700"><?= date('d F Y') ?></span>
                            </div>
                        </div>

                        <!-- Action Buttons CEO -->
                        <div class="flex flex-col sm:flex-row items-center justify-end gap-3 pt-2">
                            <a href="<?= base_url('dashboard') ?>" 
                               class="w-full sm:w-auto py-3 px-6 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition text-center block order-2 sm:order-1">
                                Kembali ke Dashboard CEO
                            </a>
                            <button type="submit" id="btnSubmitKeputusan" 
                                    class="w-full sm:w-auto py-3 px-6 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white font-bold text-xs uppercase tracking-wider rounded-xl transition shadow-sm hover:shadow flex items-center justify-center gap-2 cursor-pointer order-1 sm:order-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                                <span>Simpan Keputusan Final CEO</span>
                            </button>
                        </div>
                    </form>
                    </div>
                </div>
            </div>

        <!-- ============================================================== -->
        <!-- 3. BAGIAN BAWAH: HASIL ANALISIS EVALUASI 5C AI                 -->
        <!-- ============================================================== -->
        <?= view('components/evaluasi_5c_card', [
            'eval_5c'         => $eval_5c,
            'kredit'          => $kredit,
            'lihatAiBtnLabel' => 'Lihat Hasil AI',
            'lihatAiBtnTitle' => 'Buka Dokumen Laporan Hasil Telaah AI 10 Bab',
        ]) ?>

    </main>

    <footer class="bg-white border-t border-slate-200 py-4 mt-auto">
        <div class="w-full px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-400">
            &copy; <?= date('Y') ?> <?= esc($namaWeb) ?> &bull; Sistem Evaluasi & Keputusan Komite Kredit
        </div>
    </footer>



    <!-- Modal Pop-up Hasil Evaluasi AI Per Pilar 5C (Shared Component) -->
    <!-- Modal Pop-up Laporan 10 Bab (Preview Tanpa Pindah Tab) -->
    <div id="modalLaporan10Bab" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 lg:p-6 transition-all">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-6xl h-[94vh] flex flex-col overflow-hidden border border-slate-200 animate-in fade-in zoom-in duration-200">
            <!-- Modal Header -->
            <div class="px-4 sm:px-6 py-3 sm:py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold shrink-0 shadow-2xs">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">Laporan Analisa Kelayakan &amp; Rekomendasi Komite (Hasil AI)</h3>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">
                                Senior Credit Reviewer (Sistem AI)
                            </span>
                        </div>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 truncate hidden xs:block">
                            Draft Review Independen Berbasis Metode 5C dan Credit Scoring &bull; <?= esc($kredit['nomor_aplikasi'] ?? '') ?>
                        </p>
                    </div>
                </div>
                
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="cetakIframeLaporan()" 
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 sm:px-3.5 sm:py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg shadow-2xs transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        <span>Cetak / Unduh PDF</span>
                    </button>
                    <button type="button" onclick="tutupModalLaporan10Bab()" 
                            class="w-8 h-8 rounded-lg bg-white hover:bg-slate-100 text-slate-500 hover:text-slate-700 flex items-center justify-center transition border border-slate-200 cursor-pointer shadow-2xs" title="Tutup Modal">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Modal Body (Iframe) -->
            <div class="flex-1 bg-slate-100 relative overflow-hidden flex flex-col">
                <!-- Loading Indicator -->
                <div id="loadingIframeLaporan" class="absolute inset-0 bg-white/80 backdrop-blur-xs flex flex-col items-center justify-center z-10 transition-opacity">
                    <svg class="animate-spin h-8 w-8 text-blue-600 mb-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span class="text-xs font-semibold text-slate-600">Memuat Dokumen Laporan 10 Bab...</span>
                </div>
                
                <iframe id="iframeLaporan10Bab" src="" class="w-full h-full border-0 flex-1 bg-white" onload="document.getElementById('loadingIframeLaporan').classList.add('hidden')"></iframe>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- Modal Pop-up Surat Keputusan Kredit                            -->
    <!-- ============================================================== -->
    <div id="modalSuratKeputusan" class="fixed inset-0 z-[200] hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 lg:p-6 transition-all">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl h-[94vh] flex flex-col overflow-hidden border border-slate-200 animate-in fade-in zoom-in duration-200">
            <!-- Modal Header -->
            <div class="px-4 sm:px-6 py-3 sm:py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold shrink-0 shadow-2xs">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">Surat Keputusan Kredit</h3>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 truncate hidden xs:block">
                            Surat Keputusan Resmi CEO &bull; <?= esc($kredit['nomor_aplikasi'] ?? '') ?>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="cetakIframeSuratKeputusan()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 sm:px-3.5 sm:py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg shadow-2xs transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Cetak / Unduh PDF</span>
                    </button>
                    <button type="button" onclick="tutupModalSuratKeputusan()"
                            class="w-8 h-8 rounded-lg bg-white hover:bg-slate-100 text-slate-500 hover:text-slate-700 flex items-center justify-center transition border border-slate-200 cursor-pointer shadow-2xs" title="Tutup Modal">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <!-- Modal Body (Iframe) -->
            <div class="flex-1 bg-slate-100 relative overflow-hidden flex flex-col">
                <div id="loadingIframeSuratKeputusan" class="absolute inset-0 bg-white/80 backdrop-blur-xs flex flex-col items-center justify-center z-10 transition-opacity">
                    <svg class="animate-spin h-8 w-8 text-blue-600 mb-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span class="text-xs font-semibold text-slate-600">Memuat Surat Keputusan...</span>
                </div>
                <iframe id="iframeSuratKeputusan" src="" class="w-full h-full border-0 flex-1 bg-white"
                        onload="document.getElementById('loadingIframeSuratKeputusan').classList.add('hidden')"></iframe>
            </div>
        </div>
    </div>

    <?= view('components/evaluasi_5c_modal', ['eval_5c' => $eval_5c]) ?>

    <script>
        const IS_CEO_USER = true;

        // Buka Pop-up Dokumen Laporan Hasil AI (10 Bab Lengkap)
        function bukaModalLihatAI() {
            bukaModalLaporan10Bab();
        }
        window.bukaModalLihatAI = bukaModalLihatAI;

        // Tutup Pop-up Dokumen Laporan Hasil AI (10 Bab Lengkap)
        function tutupModalLihatAI() {
            tutupModalLaporan10Bab();
        }
        window.tutupModalLihatAI = tutupModalLihatAI;

        // Pop-up Detail Pilar 5C ditangani oleh komponen shared components/evaluasi_5c_modal.php

        // Buka Pop-up Modal Dokumen Laporan 10 Bab (Tanpa Pindah Tab)
        function bukaModalLaporan10Bab() {
            const modal = document.getElementById('modalLaporan10Bab');
            const iframe = document.getElementById('iframeLaporan10Bab');
            const urlLaporanCetak = '<?= base_url('pengajuan/cetak/' . $kredit['kredit_id']) ?>';

            if (iframe && !iframe.getAttribute('src')) {
                const loader = document.getElementById('loadingIframeLaporan');
                if (loader) loader.classList.remove('hidden');
                iframe.src = urlLaporanCetak;
            }
            if (modal) {
                modal.classList.remove('hidden');
                modal.style.display = 'flex';
                document.body.classList.add('overflow-hidden');
            }
        }
        window.bukaModalLaporan10Bab = bukaModalLaporan10Bab;

        // Tutup Pop-up Modal Dokumen Laporan 10 Bab
        function tutupModalLaporan10Bab() {
            const modal = document.getElementById('modalLaporan10Bab');
            if (modal) {
                modal.classList.add('hidden');
                modal.style.display = 'none';
                document.body.classList.remove('overflow-hidden');
            }
        }
        window.tutupModalLaporan10Bab = tutupModalLaporan10Bab;

        // Cetak / Unduh Surat Keputusan dari Iframe
        function cetakIframeSuratKeputusan() {
            const iframe = document.getElementById('iframeSuratKeputusan');
            const urlSK = '<?= base_url('reviewer/surat-keputusan/' . ($kredit['kredit_id'] ?? 0)) ?>';
            if (iframe && iframe.contentWindow) {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                    return;
                } catch (e) {
                    console.warn('Iframe SK print error, fallback:', e);
                }
            }
            const w = window.open(urlSK + '?print=1', '_blank');
            if (w) {
                w.addEventListener('load', () => {
                    try { w.focus(); w.print(); } catch (e) {}
                });
            } else {
                window.location.href = urlSK;
            }
        }
        window.cetakIframeSuratKeputusan = cetakIframeSuratKeputusan;

        // Buka Pop-up Modal Surat Keputusan
        function bukaModalSuratKeputusan() {
            const modal = document.getElementById('modalSuratKeputusan');
            const iframe = document.getElementById('iframeSuratKeputusan');
            const urlSK = '<?= base_url('reviewer/surat-keputusan/' . ($kredit['kredit_id'] ?? 0)) ?>';
            if (iframe && !iframe.getAttribute('src')) {
                const loader = document.getElementById('loadingIframeSuratKeputusan');
                if (loader) loader.classList.remove('hidden');
                iframe.src = urlSK;
            }
            if (modal) {
                modal.classList.remove('hidden');
                modal.style.display = 'flex';
                document.body.classList.add('overflow-hidden');
            }
        }
        window.bukaModalSuratKeputusan = bukaModalSuratKeputusan;

        // Tutup Pop-up Modal Surat Keputusan
        function tutupModalSuratKeputusan() {
            const modal = document.getElementById('modalSuratKeputusan');
            if (modal) {
                modal.classList.add('hidden');
                modal.style.display = 'none';
                document.body.classList.remove('overflow-hidden');
            }
        }
        window.tutupModalSuratKeputusan = tutupModalSuratKeputusan;

        // Cetak / Unduh dokumen analisis langsung dari Iframe
        function cetakIframeLaporan() {
            const iframe = document.getElementById('iframeLaporan10Bab');
            const urlCetak = '<?= base_url('pengajuan/cetak/' . $kredit['kredit_id']) ?>';
            if (iframe && iframe.contentWindow) {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                    return;
                } catch (e) {
                    console.warn('Iframe print focus error, fallback to open window:', e);
                }
            }
            const w = window.open(urlCetak + '?print=1', '_blank');
            if (w) {
                w.addEventListener('load', () => {
                    try { w.focus(); w.print(); } catch (e) {}
                });
            } else {
                window.location.href = urlCetak;
            }
        }
        window.cetakIframeLaporan = cetakIframeLaporan;

        // Tutup pop-up jika menekan tombol Escape atau klik di luar modal
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                tutupModalLihatAI();
                tutupModalDetail5C();
                tutupModalLaporan10Bab();
                tutupModalSuratKeputusan();
            }
        });
        document.addEventListener('DOMContentLoaded', function() {
            const modalAi = document.getElementById('modalDetailAI');
            if (modalAi) {
                modalAi.addEventListener('click', function(e) {
                    if (e.target === this) tutupModalLihatAI();
                });
            }
            const modal5C = document.getElementById('modalDetail5C');
            if (modal5C) {
                modal5C.addEventListener('click', function(e) {
                    if (e.target === this) tutupModalDetail5C();
                });
            }
            const modal10Bab = document.getElementById('modalLaporan10Bab');
            if (modal10Bab) {
                modal10Bab.addEventListener('click', function(e) {
                    if (e.target === this) tutupModalLaporan10Bab();
                });
            }
            const modalSK = document.getElementById('modalSuratKeputusan');
            if (modalSK) {
                modalSK.addEventListener('click', function(e) {
                    if (e.target === this) tutupModalSuratKeputusan();
                });
            }
        });

        function updateKeputusanUI() {
            const radSetuju    = document.querySelector('input[name="keputusan"][value="Disetujui"]');
            const radBersyarat = document.querySelector('input[name="keputusan"][value="Disetujui Bersyarat"]');
            const radRevisi    = document.querySelector('input[name="keputusan"][value="Revisi"]');
            const radTolak     = document.querySelector('input[name="keputusan"][value="Ditolak"]');

            const lblSetuju    = document.getElementById('labelPilihanSetuju');
            const lblBersyarat = document.getElementById('labelPilihanBersyarat');
            const lblRevisi    = document.getElementById('labelPilihanRevisi');
            const lblTolak     = document.getElementById('labelPilihanTolak');

            const wajibBadge   = document.getElementById('wajibCatatanBadge');
            const helperText   = document.getElementById('catatanHelperText');

            // Reset base classes
            if (lblSetuju) lblSetuju.className    = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-slate-200 hover:border-emerald-300 hover:bg-emerald-50/30';
            if (lblBersyarat) lblBersyarat.className = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-slate-200 hover:border-amber-300 hover:bg-amber-50/30';
            if (lblRevisi) lblRevisi.className    = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-slate-200 hover:border-purple-300 hover:bg-purple-50/30';
            if (lblTolak) lblTolak.className     = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-slate-200 hover:border-rose-300 hover:bg-rose-50/30';

            if (radSetuju && radSetuju.checked) {
                if (lblSetuju) lblSetuju.className = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-200';
                if (helperText) helperText.innerText = 'Catatan pertimbangan persetujuan kredit.';
            } else if (radBersyarat && radBersyarat.checked) {
                if (lblBersyarat) lblBersyarat.className = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-amber-500 bg-amber-50/70 ring-2 ring-amber-200';
                if (helperText) helperText.innerText = 'Tuliskan klausul syarat khusus sebelum realisasi akad kredit.';
            } else if (radRevisi && radRevisi.checked) {
                if (lblRevisi) lblRevisi.className = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-purple-500 bg-purple-50/70 ring-2 ring-purple-200';
                if (helperText) helperText.innerText = 'Tuliskan instruksi perbaikan data/dokumen yang wajib direvisi oleh Staf Pengusul (AO).';
            } else if (radTolak && radTolak.checked) {
                if (lblTolak) lblTolak.className = 'cursor-pointer relative flex flex-col items-center justify-center p-3 rounded-xl border-2 transition select-none text-center border-rose-500 bg-rose-50/70 ring-2 ring-rose-200';
                if (helperText) helperText.innerText = 'Tuliskan alasan penolakan pengajuan kredit untuk arsip komite.';
            } else {
                if (helperText) helperText.innerText = 'Catatan ini akan dicatat resmi dalam risalah komite dan tertulis di dokumen keputusan.';
            }
        }

        // Memungkinkan uncheck / batalkan pilihan rekomendasi saat diklik ulang
        let lastCheckedOption = null;
        document.querySelectorAll('input[name="keputusan"]').forEach(radio => {
            radio.addEventListener('click', function() {
                if (lastCheckedOption === this) {
                    this.checked = false;
                    lastCheckedOption = null;
                    updateKeputusanUI();
                } else {
                    lastCheckedOption = this;
                }
            });
        });

        // Submit Form Catatan / Keputusan Reviewer
        document.getElementById('formKeputusanReviewer').addEventListener('submit', function(e) {
            e.preventDefault();

            const form = this;
            const radKeputusan = form.querySelector('input[name="keputusan"]:checked');
            const catatan = document.getElementById('catatanKeputusan').value.trim();

            // Khusus CEO: Wajib memilih keputusan
            if (IS_CEO_USER && !radKeputusan) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Pilih Keputusan Final',
                    text: 'Sebagai CEO, silakan pilih salah satu keputusan final: Setuju, Bersyarat, Revisi ke AO, atau Tolak.'
                });
                return;
            }

            // Catatan WAJIB diisi
            if (!catatan) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Catatan Wajib Diisi',
                    text: IS_CEO_USER 
                        ? 'Harap berikan catatan pertimbangan keputusan final!' 
                        : 'Harap tuliskan catatan review hasil telaah berkas untuk CEO!'
                });
                document.getElementById('catatanKeputusan').focus();
                return;
            }

            const keputusan = radKeputusan ? radKeputusan.value : '';

            let confirmTitle = 'Kirim Catatan ke CEO?';
            let confirmText  = 'Catatan review ini akan dikirimkan kepada CEO untuk dasar pertimbangan keputusan kredit.';
            let confirmColor = '#2563eb';
            let confirmBtn   = 'Ya, Kirim ke CEO';

            if (IS_CEO_USER) {
                confirmTitle = 'Konfirmasi Keputusan Final';
                confirmText  = 'Apakah Anda yakin ingin menetapkan keputusan final: ' + keputusan + '?';
                confirmBtn   = 'Ya, Tetapkan Keputusan';
                if (keputusan === 'Disetujui') confirmColor = '#10b981';
                else if (keputusan === 'Disetujui Bersyarat') confirmColor = '#f59e0b';
                else if (keputusan === 'Revisi') confirmColor = '#9333ea';
                else if (keputusan === 'Ditolak') confirmColor = '#e11d48';
            } else if (keputusan) {
                confirmText = 'Catatan review beserta rekomendasi "' + keputusan + '" akan dikirimkan kepada CEO.';
                if (keputusan === 'Revisi') {
                    confirmTitle = 'Kembalikan Berkas ke AO?';
                    confirmText  = 'Catatan instruksi perbaikan akan dikirimkan ke Staf Pengusul (AO) untuk revisi berkas.';
                    confirmColor = '#9333ea';
                    confirmBtn   = 'Ya, Kembalikan ke AO';
                }
            }

            Swal.fire({
                title: confirmTitle,
                text: confirmText,
                icon: (keputusan === 'Ditolak') ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: confirmColor,
                cancelButtonColor: '#64748b',
                confirmButtonText: confirmBtn,
                cancelButtonText: 'Periksa Kembali'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: IS_CEO_USER ? 'Menyimpan Keputusan...' : 'Mengirim Catatan...',
                        text: 'Memproses ke sistem...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const formData = new FormData(form);

                    fetch('<?= base_url('reviewer/simpan-keputusan') ?>', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status) {
                            try {
                                localStorage.setItem('otw_slik_sync_ping', JSON.stringify({ action: 'komite_decision', ts: Date.now() }));
                                if (typeof BroadcastChannel !== 'undefined') {
                                    new BroadcastChannel('otw_slik_sync').postMessage({ action: 'komite_decision', ts: Date.now() });
                                }
                            } catch (e) {}
                            Swal.fire({
                                icon: 'success',
                                title: 'Berhasil Disimpan!',
                                text: data.message,
                                timer: 1800,
                                showConfirmButton: false
                            }).then(() => {
                                window.location.href = data.redirect_url || '<?= base_url('dashboard') ?>';
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal Menyimpan',
                                text: data.message || 'Terjadi kesalahan sistem.'
                            });
                        }
                    })
                    .catch(err => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Terjadi Kesalahan',
                            text: 'Gagal terhubung ke server. Silakan coba lagi.'
                        });
                    });
                }
            });
        });

        // Trigger on load
        document.addEventListener('DOMContentLoaded', () => {
            updateKeputusanUI();
        });
    </script>
</body>
</html>
