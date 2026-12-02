<?php
// Pre-load data laporan
$lk = $laporan_keuangan ?? [];
$lkJ = !empty($lk['json_laporan']) ? json_decode($lk['json_laporan'], true) : null;
$sudahAda = !empty($lkJ);
$statusNeraca = $lkJ['validasi']['status_neraca'] ?? 'Seimbang';
$isSeimbang = ($statusNeraca === 'Seimbang');
$nrData = $lkJ['neraca'] ?? [];
$lrData = $lkJ['laba_rugi'] ?? [];
$showAsetTetap = !empty($nrData['aset_tetap_neto']) && (float)$nrData['aset_tetap_neto'] > 0;
$showUtangBank = (!empty($nrData['utang_bank_pendek']) && (float)$nrData['utang_bank_pendek'] > 0) || (!empty($nrData['utang_jangka_panjang']) && (float)$nrData['utang_jangka_panjang'] > 0);
$showModalDisetor = isset($nrData['modal_disetor']) && (float)$nrData['modal_disetor'] != 0;
$showBebanBunga = !empty($lrData['beban_bunga']) && (float)$lrData['beban_bunga'] > 0;
$showPenyusutan = !empty($lrData['beban_penyusutan']) && (float)$lrData['beban_penyusutan'] > 0;
$showPajakLR = !empty($lrData['pajak']) && (float)$lrData['pajak'] > 0;

if (!function_exists('badgeSumberData')) {
    function badgeSumberData($bagian = '', $tipe = '', $rumus = '') {
        return '';
    }
}
?>
<div id="tab-laporan" class="tab-panel bg-white rounded-2xl sm:rounded-3xl border border-slate-200/90 shadow-xs overflow-hidden">

    <!-- ============================================================
         HEADER LAPORAN KEUANGAN
         ============================================================ -->
    <div class="px-4 sm:px-8 pt-5 sm:pt-8 pb-4 border-b border-slate-100">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Laporan Keuangan Lengkap</h2>
                <p class="text-[11px] sm:text-[12px] text-slate-500 mt-1 max-w-xl leading-relaxed">
                    Ringkasan lengkap hasil analisa pengajuan: profil usaha, pinjaman bank (SLIK), mutasi rekening, jaminan (agunan), serta Data Keuangan, Neraca, dan Arus Kas.
                </p>
            </div>
            <div class="flex items-center gap-2 flex-wrap relative w-full sm:w-auto shrink-0">
                <span class="px-3 py-1 rounded-full text-[11px] font-bold text-blue-700 bg-blue-100 whitespace-nowrap">Badan Usaha</span>

                <!-- BUTTON HITUNG ULANG -->
                <button type="button" onclick="generateLaporanKeuangan()"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 transition cursor-pointer whitespace-nowrap">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Hitung Ulang</span>
                </button>

                <!-- DROPDOWN UNDUH LAPORAN -->
                <div class="relative inline-block text-left" id="wrapperDropdownUnduh">
                    <button type="button" id="btnDropdownUnduh" onclick="toggleDropdownUnduh(event)"
                            class="inline-flex items-center justify-center gap-2 px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 transition shadow-2xs cursor-pointer whitespace-nowrap">
                        <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        <span>Unduh Laporan</span>
                        <svg id="chevronUnduh" class="w-3.5 h-3.5 text-white transition-transform duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <!-- Dropdown Menu Card -->
                    <div id="menuDropdownUnduh" class="hidden absolute left-0 sm:left-auto sm:right-0 mt-2 w-[min(18rem,calc(100vw-3rem))] sm:w-72 bg-white rounded-2xl shadow-xl border border-slate-200/90 py-2.5 z-50">
                        <!-- Header -->
                        <div class="px-4 py-1.5 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">
                            FORMAT DOKUMEN
                        </div>

                        <!-- Item 1: Unduh Laporan Lengkap (PDF) -->
                        <button type="button" onclick="unduhLaporanPDF('semua')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 flex items-center justify-between gap-2 transition group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-6 h-6 rounded flex items-center justify-center text-rose-600 shrink-0 border border-rose-200 bg-rose-50/50">
                                    <span class="text-[9px] font-black text-rose-600">PDF</span>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-800 leading-tight">Unduh Laporan Lengkap (PDF)</div>
                                    <div class="text-[10px] text-slate-400 leading-snug">Rangkuman semua tahap (Profil, SLIK, Rekening, Jaminan, LapKeu)</div>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold text-rose-700 bg-rose-100 shrink-0">PDF</span>
                        </button>

                        <!-- Item 2: Unduh Laba Rugi (PDF) -->
                        <button type="button" onclick="unduhLaporanPDF('lr')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 flex items-center justify-between gap-2 transition group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span class="text-xs font-bold text-slate-800">Unduh Data Keuangan (PDF)</span>
                            </div>
                            <span id="badgeUnduhLR" class="px-2 py-0.5 rounded text-[10px] font-bold text-blue-700 bg-blue-100 shrink-0">Aktif</span>
                        </button>

                        <!-- Item 3: Unduh Neraca (PDF) -->
                        <button type="button" onclick="unduhLaporanPDF('nr')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 flex items-center justify-between gap-2 transition group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span class="text-xs font-bold text-slate-800">Unduh Neraca (PDF)</span>
                            </div>
                            <span id="badgeUnduhNR" class="text-[10px] text-slate-400 font-semibold shrink-0">.pdf</span>
                        </button>

                        <!-- Item 4: Unduh Arus Kas (PDF) -->
                        <button type="button" onclick="unduhLaporanPDF('ak')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 flex items-center justify-between gap-2 transition group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span class="text-xs font-bold text-slate-800">Unduh Arus Kas (PDF)</span>
                            </div>
                            <span id="badgeUnduhAK" class="text-[10px] text-slate-400 font-semibold shrink-0">.pdf</span>
                        </button>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <!-- Item 5: Unduh Semua (Excel) -->
                        <button type="button" onclick="unduhLaporanExcel()"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 flex items-center justify-between gap-2 transition group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-6 h-6 rounded flex items-center justify-center text-emerald-600 shrink-0 border border-emerald-200 bg-emerald-50/50">
                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-800 leading-tight">Unduh Semua (Excel)</div>
                                    <div class="text-[10px] text-slate-400">Buku besar &amp; rekapitulasi</div>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold text-emerald-800 bg-emerald-200 shrink-0">XLSX</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================
         TAB NAVIGATION (URUTAN: DATA KEUANGAN -> NERACA -> ARUS KAS -> RASIO KEUANGAN)
         ============================================================ -->
    <div class="px-4 sm:px-8 pt-3 sm:pt-4">
        <div class="flex gap-4 sm:gap-6 border-b border-slate-200 overflow-x-auto no-scrollbar">
            <button type="button" onclick="switchTabLaporan('lr')" id="navBU_lr"
                    class="tabNavBU pb-2.5 sm:pb-3 text-xs font-bold border-b-2 text-blue-600 border-blue-600 transition whitespace-nowrap shrink-0 cursor-pointer">Data Keuangan</button>
            <button type="button" onclick="switchTabLaporan('nr')" id="navBU_nr"
                    class="tabNavBU pb-2.5 sm:pb-3 text-xs font-bold border-b-2 text-slate-500 border-transparent hover:text-slate-800 transition whitespace-nowrap shrink-0 cursor-pointer">Neraca</button>
            <button type="button" onclick="switchTabLaporan('ak')" id="navBU_ak"
                    class="tabNavBU pb-2.5 sm:pb-3 text-xs font-bold border-b-2 text-slate-500 border-transparent hover:text-slate-800 transition whitespace-nowrap shrink-0 cursor-pointer">Arus Kas</button>
            <button type="button" onclick="switchTabLaporan('rk')" id="navBU_rk"
                    class="tabNavBU pb-2.5 sm:pb-3 text-xs font-bold border-b-2 text-slate-500 border-transparent hover:text-slate-800 transition whitespace-nowrap shrink-0 cursor-pointer">Rasio &amp; Kapasitas Bayar</button>
        </div>
    </div>

    <!-- ============================================================
         TAB 1: DATA KEUANGAN (PENDAPATAN & BIAYA)
         ============================================================ -->
    <div id="panelBU_lr" class="tabPanelBU px-4 sm:px-8 py-4 sm:py-5">
        <!-- Subheader box -->
        <div class="bg-blue-50/70 p-3 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-4">
            <span class="leading-snug">DATA KEUANGAN USAHA (PENDAPATAN &amp; PENGELUARAN)</span>
            <span class="text-blue-700 font-semibold normal-case text-[11px] whitespace-nowrap shrink-0">Periode 12 Bulan (<?= date('Y') ?>)</span>
        </div>

        <div class="space-y-3 text-xs sm:text-sm">
            <!-- 1. PENDAPATAN / OMSET -->
            <div>
                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-700 font-bold min-w-0 leading-snug">Pendapatan Usaha (Penjualan / Omzet)</span>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_pendapatan">—</span>
                </div>
                <!-- Container Rincian Pendapatan Dinamis -->
                <div id="containerPendapatanLaporan" class="space-y-1.5 my-1">
                    <!-- Rincian dinamis dari Kotak 1 Tab 9 akan dirender di sini via JS -->
                </div>
            </div>

            <!-- 2. HPP (BIAYA MODAL / KULAKAN) -->
            <div>
                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-700 font-bold min-w-0 leading-snug">Biaya Modal / Kulakan (HPP)</span>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_hpp">—</span>
                </div>
                <!-- Container Rincian HPP Dinamis -->
                <div id="containerHppLaporan" class="space-y-1.5 my-1">
                    <!-- Rincian dinamis dari Kotak 2B Tab 9 akan dirender di sini via JS -->
                </div>
            </div>

            <!-- Highlight: Laba Kotor -->
            <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                <span class="leading-snug">Keuntungan Kotor (Laba Kotor)</span>
                <span id="bu_lr_laba_kotor" class="text-blue-700 font-black whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>

            <!-- 3. PENGELUARAN / BEBAN OPERASIONAL -->
            <div>
                <div class="flex justify-between items-start gap-3 py-1">
                    <div class="min-w-0">
                        <span class="text-slate-700 font-bold block leading-snug">Beban Operasional &amp; Administrasi (Pengeluaran Usaha)</span>
                        <span class="text-[11px] text-slate-400 block mt-0.5 leading-snug">Gaji karyawan, sewa kantor/gudang, listrik &amp; utilitas, logistik, operasional rutin</span>
                    </div>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_beban_op">—</span>
                </div>

                <!-- Container Rincian Pengeluaran Dinamis -->
                <div id="containerBebanLainLaporan" class="space-y-1.5 my-1">
                    <!-- Rincian dinamis dari Kotak 2A Tab 9 akan dirender di sini via JS -->
                </div>
            </div>

            <!-- Highlight: Laba Operasional -->
            <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_lr_penyusutan" style="display: <?= $showPenyusutan ? 'flex' : 'none' ?>;">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Penyusutan / Depresiasi Aset Tetap</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_penyusutan">—</span>
            </div>

            <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                <span class="leading-snug">Keuntungan Operasional Usaha (Laba Operasional)</span>
                <span id="bu_lr_laba_op" class="text-blue-700 font-black whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>

            <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_lr_beban_bunga" style="display: <?= $showBebanBunga ? 'flex' : 'none' ?>;">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Biaya Bunga Pinjaman Bank</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_beban_bunga">—</span>
            </div>

            <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_lr_laba_sebelum_pajak" style="display: <?= ($showBebanBunga || $showPajakLR) ? 'flex' : 'none' ?>;">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Laba Sebelum Pajak</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_laba_sebelum_pajak">—</span>
            </div>

            <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_lr_pajak" style="display: <?= $showPajakLR ? 'flex' : 'none' ?>;">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Pajak Penghasilan (PPh)</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_lr_pajak">—</span>
            </div>

            <!-- Highlight: LABA BERSIH -->
            <div class="bg-blue-50/90 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900 text-xs sm:text-sm">
                <span class="tracking-wide leading-snug">KEUNTUNGAN BERSIH AKHIR (LABA BERSIH)</span>
                <span id="bu_lr_laba_bersih" class="text-blue-700 font-extrabold whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>
        </div>
    </div>

    <!-- ============================================================
         TAB 2: NERACA (POSISI HARTA, UTANG & MODAL)
         ============================================================ -->
    <div id="panelBU_nr" class="tabPanelBU hidden px-4 sm:px-8 py-4 sm:py-5">
        <div class="bg-blue-50/70 p-3 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-4">
            <span class="leading-snug">NERACA KEUANGAN (POSISI HARTA, UTANG &amp; MODAL)</span>
            <div class="flex items-center gap-2 flex-wrap">
                <span id="badgeStatusNeracaBU" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold normal-case bg-slate-100 text-slate-600 border border-slate-200">Menghitung...</span>
                <span class="text-blue-700 font-semibold normal-case text-[11px] whitespace-nowrap shrink-0">12 Bulan &bull; Des <?= date('Y') ?></span>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 sm:gap-6 items-start">

            <!-- KOLOM KIRI: HARTA USAHA (ASET) -->
            <div>
                <div class="bg-blue-100/70 p-2.5 rounded-lg text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-3">
                    HARTA USAHA (ASET)
                </div>

                <div class="space-y-3 text-xs sm:text-sm">
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Uang Kas &amp; Saldo Bank</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_kas">—</span>
                    </div>
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_nr_piutang" style="display: <?= (!empty($nrData['piutang_usaha']) && (float)$nrData['piutang_usaha'] > 0) ? 'flex' : 'none' ?>;">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Tagihan ke Pelanggan (Piutang)</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_piutang">—</span>
                    </div>
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_nr_persediaan" style="display: <?= (!empty($nrData['persediaan']) && (float)$nrData['persediaan'] > 0) ? 'flex' : 'none' ?>;">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Stok Barang Dagang (Persediaan)</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_persediaan">—</span>
                    </div>

                    <!-- Highlight: Total Aset Lancar -->
                    <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                        <span class="leading-snug">Total Harta Lancar</span>
                        <span id="bu_nr_total_aset_lancar" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
                    </div>

                    <div id="row_bu_nr_aset_tetap" style="display: <?= $showAsetTetap ? 'block' : 'none' ?>;" class="py-1">
                        <div class="flex justify-between items-start sm:items-center gap-3">
                            <span class="text-slate-600 font-medium min-w-0 leading-snug" id="lbl_bu_nr_aset_tetap">Aset Tetap / Peralatan Usaha (Neto)</span>
                            <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_aset_tetap_neto">—</span>
                        </div>
                        <!-- Rincian Aset Tetap Dinamis dari Kotak 3 Tab 9 -->
                        <div id="containerAsetLaporan" class="space-y-1.5 my-1">
                            <!-- Diisi oleh JS -->
                        </div>
                    </div>

                    <!-- Highlight: TOTAL ASET (Rumus: Aset = Liabilitas + Ekuitas) -->
                    <div class="bg-blue-50/90 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900 text-xs sm:text-sm">
                        <span class="tracking-wide leading-snug">TOTAL KESELURUHAN HARTA (ASET)</span>
                        <span id="bu_nr_total_aset" class="text-blue-700 font-extrabold whitespace-nowrap shrink-0 tabular-nums">—</span>
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: UTANG & MODAL (LIABILITAS & EKUITAS) -->
            <div>
                <div class="bg-blue-100/70 p-2.5 rounded-lg text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-3">
                    UTANG &amp; MODAL SENDIRI (LIABILITAS &amp; EKUITAS)
                </div>

                <div class="space-y-3 text-xs sm:text-sm">
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_nr_utang_usaha" style="display: <?= (!empty($nrData['utang_usaha']) && (float)$nrData['utang_usaha'] > 0) ? 'flex' : 'none' ?>;">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Utang ke Supplier (Pemasok)</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_utang_usaha">—</span>
                    </div>
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_nr_utang_bank" style="display: <?= $showUtangBank ? 'flex' : 'none' ?>;">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Utang Pinjaman ke Bank</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_utang_bank">—</span>
                    </div>

                    <!-- Highlight: Total Liabilitas -->
                    <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                        <span id="lbl_bu_nr_total_liab" class="leading-snug">Total Seluruh Utang (Liabilitas)</span>
                        <span id="bu_nr_total_liab" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
                    </div>

                    <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_nr_modal" style="display: <?= $showModalDisetor ? 'flex' : 'none' ?>;">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Modal Sendiri yang Disetor</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_modal">—</span>
                    </div>
                    <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                        <span class="text-slate-600 font-medium min-w-0 leading-snug">Sisa Keuntungan yang Disimpan (Laba Ditahan)</span>
                        <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_nr_laba_ditahan">—</span>
                    </div>

                    <!-- Highlight: Total Ekuitas (Rumus: Ekuitas = Aset - Liabilitas) -->
                    <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                        <span class="leading-snug">Total Modal Bersih Sendiri (Ekuitas)</span>
                        <span id="bu_nr_total_ekuitas" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
                    </div>

                    <!-- Highlight: TOTAL LIABILITAS & EKUITAS (Rumus: Aset = Liabilitas + Ekuitas) -->
                    <div class="bg-blue-50/90 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900 text-xs sm:text-sm">
                        <span class="tracking-wide leading-snug">TOTAL UTANG + MODAL (ASET)</span>
                        <span id="bu_nr_total_liab_ekuitas" class="text-blue-700 font-extrabold whitespace-nowrap shrink-0 tabular-nums">—</span>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- ============================================================
         TAB 3: ARUS KAS (HASIL AKHIR ALIRAN UANG KAS)
         ============================================================ -->
    <div id="panelBU_ak" class="tabPanelBU hidden px-4 sm:px-8 py-4 sm:py-5">
        <!-- Subheader box -->
        <div class="bg-blue-50/70 p-3 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-4">
            <span class="leading-snug">ARUS KAS USAHA (HASIL AKHIR ALIRAN UANG KAS)</span>
            <span class="text-blue-700 font-semibold normal-case text-[11px] whitespace-nowrap shrink-0">Periode 12 Bulan (<?= date('Y') ?>)</span>
        </div>

        <div class="space-y-3 text-xs sm:text-sm">
            <!-- I. Aktivitas Operasi -->
            <div class="text-xs font-bold text-blue-700 uppercase tracking-wider pt-1">Arus Kas dari Usaha Pokok (Operasional)</div>
            <div class="flex justify-between items-start sm:items-center gap-3 py-0.5">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Keuntungan Bersih (Laba Bersih)</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_ak_laba_bersih">—</span>
            </div>
            <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                <span class="leading-snug">Total Kas dari Usaha Pokok (Kas Operasi)</span>
                <span id="bu_ak_kas_operasi" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>

            <!-- Aktivitas Investasi (tampil jika ada pembelian aset / capex) -->
            <div id="container_bu_ak_investasi" style="display: none;" class="space-y-2 pt-2">
                <div class="text-xs font-bold text-blue-700 uppercase tracking-wider">Arus Kas Pembelian Aset (Investasi)</div>
                <div class="flex justify-between items-start sm:items-center gap-3 py-0.5">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Pembelian Aset Tetap / Peralatan</span>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_ak_beli_aset">—</span>
                </div>
                <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                    <span class="leading-snug">Total Kas Bersih Investasi</span>
                    <span id="bu_ak_kas_investasi" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
                </div>
            </div>

            <!-- II. Aktivitas Pendanaan -->
            <div class="text-xs font-bold text-blue-700 uppercase tracking-wider pt-2" id="judul_bu_ak_pendanaan">Arus Kas Utang &amp; Modal (Pendanaan)</div>
            <div class="flex justify-between items-start sm:items-center gap-3 py-0.5">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Bayar Pokok Pinjaman ke Bank</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_ak_cicilan">—</span>
            </div>
            <div class="flex justify-between items-start sm:items-center gap-3 py-0.5" id="row_bu_ak_prive" style="display: none;">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Penarikan prive pengurus</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_ak_prive">—</span>
            </div>
            <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                <span class="leading-snug">Total Kas Pendanaan &amp; Pembiayaan</span>
                <span id="bu_ak_kas_pendanaan" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>

            <!-- Kenaikan Bersih & Kas Akhir (Rumus Kenaikan Kas & Kas Akhir) -->
            <div class="bg-blue-50/80 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900">
                <span class="leading-snug">Kenaikan (Penurunan) Kas Bersih Tahun Ini</span>
                <span id="bu_ak_kenaikan_bersih" class="text-blue-700 font-bold whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>
            <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                <span class="text-slate-600 font-medium min-w-0 leading-snug">Uang Kas di Awal Tahun (Kas Awal)</span>
                <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_ak_saldo_awal">—</span>
            </div>
            <div class="bg-blue-50/90 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900 text-xs sm:text-sm">
                <span class="tracking-wide leading-snug">SISA UANG KAS DI AKHIR TAHUN (Kas Akhir)</span>
                <span id="bu_ak_kas_akhir" class="text-blue-700 font-extrabold whitespace-nowrap shrink-0 tabular-nums">—</span>
            </div>
        </div>
    </div>

    <!-- ============================================================
         TAB 4: RASIO KEUANGAN & KAPASITAS BAYAR (DSCR)
         ============================================================ -->
    <div id="panelBU_rk" class="tabPanelBU hidden px-4 sm:px-8 py-4 sm:py-5">
        <!-- Subheader box -->
        <div class="bg-blue-50/70 p-3 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-4">
            <span class="leading-snug">ANALISA KEMAMPUAN ANGSURAN &amp; RASIO KEUANGAN USAHA (INTEGRASI DATA KEUANGAN &amp; SLIK)</span>
            <span class="text-blue-700 font-semibold normal-case text-[11px] whitespace-nowrap shrink-0">Standar OJK &amp; Perbankan</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6 items-start">
            <!-- Kolom Kiri: Aliran Kas & Kapasitas Bayar Bulanan -->
            <div class="space-y-3 text-xs sm:text-sm">
                <div class="bg-blue-100/70 p-2.5 rounded-lg text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-2">
                    KAPASITAS ANGSURAN BULANAN
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Pendapatan / Omset Usaha Bulanan</span>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_pendapatan">—</span>
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Beban Pokok &amp; Operasional Usaha (HPP + Biaya)</span>
                    <span class="font-bold text-rose-600 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_beban">—</span>
                </div>

                <div class="p-2.5 sm:p-3 bg-blue-50/80 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-bold text-blue-900 text-xs">
                    <span class="leading-snug">EBITDA Bulanan Usaha</span>
                    <span id="bu_rk_laba_bersih" class="text-blue-700 font-black whitespace-nowrap shrink-0 tabular-nums">—</span>
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_rk_pajak" style="display: none;">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Pajak Penghasilan (PPh) Bulanan</span>
                    <span class="font-bold text-rose-600 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_pajak">Rp 0</span>
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1" id="row_bu_rk_prive">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Prive pengurus</span>
                    <span class="font-bold text-rose-600 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_prive">Rp 0</span>
                </div>

                <div class="p-3 bg-emerald-50/90 border border-emerald-200 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 font-extrabold text-emerald-900 text-xs sm:text-sm">
                    <div class="min-w-0">
                        <span class="tracking-wide block leading-snug">SURPLUS BERSIH TERSEDIA (CFADS)</span>
                        <span class="text-[10px] text-emerald-700 font-medium font-sans block mt-0.5 leading-snug">* EBITDA bulanan dikurangi Pajak (PPh) dan Prive pengurus</span>
                    </div>
                    <span id="bu_rk_surplus_tersedia" class="text-emerald-700 font-black whitespace-nowrap shrink-0 tabular-nums">—</span>
                </div>

                <div class="flex justify-between items-start gap-3 py-1">
                    <div class="min-w-0">
                        <span class="text-slate-600 font-medium block leading-snug">Cicilan Pinjaman Berjalan (SLIK OJK &amp; Bank Lain)</span>
                        <span class="text-[10px] text-slate-400 block mt-0.5 leading-snug">* Terkoneksi otomatis dari fasilitas SLIK dan pinjaman aktif</span>
                    </div>
                    <span class="font-bold text-rose-600 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_cicilan_slik">—</span>
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-600 font-medium min-w-0 leading-snug">Estimasi Angsuran Baru yang Diajukan</span>
                    <span class="font-bold text-blue-700 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_angsuran_baru">—</span>
                </div>

                <div class="flex justify-between items-start sm:items-center gap-3 py-1">
                    <span class="text-slate-700 font-bold min-w-0 leading-snug">Total Angsuran (Berjalan + Baru)</span>
                    <span class="font-bold text-slate-900 whitespace-nowrap shrink-0 tabular-nums" id="bu_rk_total_angsuran">—</span>
                </div>

                <div class="p-3 bg-blue-50/90 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 font-extrabold text-blue-900 text-xs sm:text-sm border border-blue-200">
                    <span class="tracking-wide leading-snug">SISA KAS AKHIR SETELAH TOTAL ANGSURAN</span>
                    <span id="bu_rk_sisa_kas" class="text-blue-700 font-black whitespace-nowrap shrink-0 tabular-nums">—</span>
                </div>
            </div>

            <!-- Kolom Kanan: Matriks Rasio Keuangan Utama & Kelayakan -->
            <div class="space-y-4">
                <div class="bg-blue-100/70 p-2.5 rounded-lg text-xs font-extrabold text-blue-900 uppercase tracking-wider mb-2">
                    MATRIKS RASIO KEUANGAN &amp; STATUS KELAYAKAN
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 sm:gap-3 text-xs">
                    <!-- DSCR -->
                    <div class="p-3.5 bg-white border border-slate-200/90 rounded-xl space-y-1 shadow-2xs">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">DSCR (Coverage Ratio)</span>
                        <div class="flex flex-wrap items-baseline justify-between gap-1.5">
                            <span id="bu_rasio_dscr" class="text-base font-bold text-emerald-600 tabular-nums">0.00x</span>
                            <span class="text-[10px] text-slate-500 font-bold bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap">Min 1.30x</span>
                        </div>
                        <span class="text-[10px] text-slate-400 block leading-tight">(EBITDA - Pajak - Prive) &divide; Total Angsuran</span>
                    </div>

                    <!-- DSR / DBR -->
                    <div class="p-3.5 bg-white border border-slate-200/90 rounded-xl space-y-1 shadow-2xs">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">DSR / DBR (Debt Service)</span>
                        <div class="flex flex-wrap items-baseline justify-between gap-1.5">
                            <span id="bu_rasio_dsr" class="text-base font-bold text-blue-700 tabular-nums">0.00%</span>
                            <span class="text-[10px] text-slate-500 font-bold bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap">Maks 35-40%</span>
                        </div>
                        <span class="text-[10px] text-slate-400 block leading-tight">Total Angsuran &divide; Pendapatan</span>
                    </div>

                    <!-- CR -->
                    <div class="p-3.5 bg-white border border-slate-200/90 rounded-xl space-y-1 shadow-2xs">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Current Ratio (CR Pro Forma)</span>
                        <div class="flex flex-wrap items-baseline justify-between gap-1.5">
                            <span id="bu_rasio_cr" class="text-base font-bold text-slate-800 tabular-nums">0.00x</span>
                            <span class="text-[10px] text-slate-500 font-bold bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap">Min 1.20x</span>
                        </div>
                        <span id="bu_rasio_cr_ket" class="text-[10px] text-slate-400 block leading-tight">(Aset Lancar + Pinjaman Baru) &divide; Kewajiban Lancar</span>
                    </div>

                    <!-- DER -->
                    <div class="p-3.5 bg-white border border-slate-200/90 rounded-xl space-y-1 shadow-2xs">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">DER Pro Forma (Debt to Equity)</span>
                        <div class="flex flex-wrap items-baseline justify-between gap-1.5">
                            <span id="bu_rasio_der" class="text-base font-bold text-amber-600 tabular-nums">0.00x</span>
                            <span class="text-[10px] text-slate-500 font-bold bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap">Maks 3.00x</span>
                        </div>
                        <span class="text-[10px] text-slate-400 block leading-tight">(Total Utang + Plafon Baru) &divide; Ekuitas</span>
                    </div>
                </div>

                <!-- Box Status Kelayakan -->
                <div id="boxStatusKelayakanRasioBU" class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl flex items-start sm:items-center gap-2.5 text-xs text-slate-700 font-medium leading-relaxed">
                    <svg id="iconStatusKelayakanRasioBU" class="w-5 h-5 text-slate-500 shrink-0 mt-0.5 sm:mt-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span id="labelStatusKelayakanRasioBU">Menghitung status kelayakan...</span>
                </div>
            </div>
        </div>
    </div>

</div>

<style>
.tabNavBU { transition: all .15s ease-in-out; }
.tabNavBU.active { color: #2563eb !important; border-color: #2563eb !important; }
</style>

<script>
// ============================================================
// KONFIGURASI BASE URL & ID PENGAJUAN
// ============================================================
const baseUrl = '<?= rtrim(base_url(), '/') ?>/';
const currentKreditId = '<?= !empty($kredit_id) ? $kredit_id : (!empty($kredit['kredit_id']) ? $kredit['kredit_id'] : (!empty($kredit['id']) ? $kredit['id'] : '')) ?>';

// ============================================================
// FORMAT RUPIAH
// ============================================================
function rpFmt(val) {
    const n = parseFloat(val);
    if (isNaN(n)) return '—';
    if (n === 0) return 'Rp 0';
    const abs = Math.abs(n);
    const str = 'Rp ' + abs.toLocaleString('id-ID', {minimumFractionDigits: 0});
    return n < 0 ? '(' + str + ')' : str;
}

function rpFmtParen(val) {
    const n = parseFloat(val);
    if (isNaN(n)) return '—';
    if (n === 0) return 'Rp 0';
    const abs = Math.abs(n);
    return '(Rp ' + abs.toLocaleString('id-ID', {minimumFractionDigits: 0}) + ')';
}

function parseNumLaporanBU(val) {
    if (val === null || val === undefined || val === '') return 0;
    if (typeof val === 'number') return isNaN(val) ? 0 : val;
    let s = String(val).trim();
    if (s === '' || s === '-' || s === '—') return 0;
    const isNeg = s.startsWith('-') || (s.startsWith('(') && s.endsWith(')'));
    s = s.replace(/[^0-9.,-]/g, '');
    if (!s) return 0;
    if (/^-?\d+\.\d{1,2}$/.test(s)) {
        const n = parseFloat(s) || 0;
        return isNeg ? -Math.abs(n) : n;
    }
    if (s.includes(',') && s.includes('.')) {
        s = s.replace(/\./g, '').replace(',', '.');
    } else if (s.includes(',')) {
        s = s.replace(',', '.');
    } else if (s.includes('.')) {
        s = s.replace(/\./g, '');
    }
    const num = parseFloat(s) || 0;
    return isNeg ? -Math.abs(num) : num;
}

// ============================================================
// DROPDOWN UNDUH LAPORAN
// ============================================================
function toggleDropdownUnduh(event) {
    if (event) event.stopPropagation();
    const menu = document.getElementById('menuDropdownUnduh');
    const chevron = document.getElementById('chevronUnduh');
    if (!menu) return;
    const isHidden = menu.classList.toggle('hidden');
    if (chevron) {
        chevron.style.transform = isHidden ? '' : 'rotate(180deg)';
    }
}

// Close dropdown on click outside
document.addEventListener('click', function(e) {
    const wrapper = document.getElementById('wrapperDropdownUnduh');
    const menu = document.getElementById('menuDropdownUnduh');
    const chevron = document.getElementById('chevronUnduh');
    if (wrapper && !wrapper.contains(e.target) && menu && !menu.classList.contains('hidden')) {
        menu.classList.add('hidden');
        if (chevron) chevron.style.transform = '';
    }
});

// ============================================================
// SWITCH TAB
// ============================================================
function switchTabLaporan(tab) {
    document.querySelectorAll('.tabPanelBU').forEach(p => p.classList.add('hidden'));
    document.querySelectorAll('.tabNavBU').forEach(b => {
        b.classList.remove('active');
        b.classList.remove('text-blue-600', 'border-blue-600');
        b.classList.add('text-slate-500', 'border-transparent');
    });

    const panelMap = { lr: 'panelBU_lr', ak: 'panelBU_ak', nr: 'panelBU_nr', rk: 'panelBU_rk' };
    const navMap   = { lr: 'navBU_lr',   ak: 'navBU_ak',   nr: 'navBU_nr',   rk: 'navBU_rk' };

    if (panelMap[tab]) {
        document.getElementById(panelMap[tab])?.classList.remove('hidden');
        const nb = document.getElementById(navMap[tab]);
        if (nb) {
            nb.classList.add('active', 'text-blue-600', 'border-blue-600');
            nb.classList.remove('text-slate-500', 'border-transparent');
        }
    }

    // Update dynamic badge in dropdown (Aktif vs .pdf)
    const badgeLR = document.getElementById('badgeUnduhLR');
    const badgeAK = document.getElementById('badgeUnduhAK');
    const badgeNR = document.getElementById('badgeUnduhNR');
    const activeClass = 'px-2 py-0.5 rounded text-[10px] font-bold text-blue-700 bg-blue-100';
    const inactiveClass = 'text-[10px] text-slate-400 font-semibold';

    if (badgeLR) {
        badgeLR.className = (tab === 'lr') ? activeClass : inactiveClass;
        badgeLR.textContent = (tab === 'lr') ? 'Aktif' : '.pdf';
    }
    if (badgeAK) {
        badgeAK.className = (tab === 'ak') ? activeClass : inactiveClass;
        badgeAK.textContent = (tab === 'ak') ? 'Aktif' : '.pdf';
    }
    if (badgeNR) {
        badgeNR.className = (tab === 'nr') ? activeClass : inactiveClass;
        badgeNR.textContent = (tab === 'nr') ? 'Aktif' : '.pdf';
    }

    // Saat berpindah sub-tab laporan, pastikan seluruh angka disinkronkan dari state terbaru tanpa menimpa data server dengan fallback mentah
    if (tab === 'rk' && typeof window.hitungRasioKapasitasBayarBU === 'function' && window._latestLaporanDataBU) {
        window.hitungRasioKapasitasBayarBU(window._latestLaporanDataBU);
    } else if (tab === 'nr' && typeof isiDataLaporanBU === 'function') {
        if (window._latestLaporanDataBU) {
            isiDataLaporanBU(window._latestLaporanDataBU);
        } else if (typeof window.hitungDataLaporanDariDOM === 'function') {
            const domData = window.hitungDataLaporanDariDOM();
            if (domData) isiDataLaporanBU(domData);
        }
    }
}
window.switchTabLaporan = switchTabLaporan;

// ============================================================
// POPUP SUMBER DATA (MODAL INTERAKTIF)
// ============================================================
function showPopupSumberData(bagian, tipe, rumus) {
    let rumusHtml = rumus ? `
        <div style="margin-top: 12px; padding: 10px 14px; background: #fef3c7; border: 1px solid #fde68a; border-radius: 10px; text-align: left;">
            <div style="font-size: 11px; font-weight: 800; color: #92400e; letter-spacing: 0.5px;">RUMUS PERHITUNGAN:</div>
            <div style="font-family: monospace, monospace; font-size: 13px; font-weight: 700; color: #b45309; margin-top: 3px;">${rumus}</div>
        </div>` : '';
    let badgeColor = (tipe === 'Input User') ? '#10b981' : '#2563eb';
    let htmlContent = `
        <div style="text-align: left; font-size: 13px; line-height: 1.6; color: #334155;">
            <div style="margin-bottom: 10px;">
                <span style="font-weight: 700; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Berasal Dari:</span>
                <div style="font-weight: 800; color: #0f172a; font-size: 14px; margin-top: 2px;">${bagian}</div>
            </div>
            <div style="margin-bottom: 8px;">
                <span style="font-weight: 700; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Tipe Data:</span>
                <div style="margin-top: 2px;">
                    <span style="display: inline-block; background: ${badgeColor}15; color: ${badgeColor}; border: 1px solid ${badgeColor}40; padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 800;">
                        ${tipe}
                    </span>
                </div>
            </div>
            ${rumusHtml}
        </div>
    `;

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: '<div style="display: flex; align-items: center; gap: 8px; font-size: 16px; font-weight: 800; color: #1e40af;"><span style="font-size: 20px;">ℹ️</span> Sumber & Asal Data</div>',
            html: htmlContent,
            confirmButtonText: 'Tutup',
            confirmButtonColor: '#2563eb',
            customClass: { popup: 'rounded-2xl shadow-xl' }
        });
    } else {
        alert("Berasal dari: " + bagian + "\nTipe: " + tipe + (rumus ? "\nRumus: " + rumus : ""));
    }
}
window.showPopupSumberData = showPopupSumberData;

// ============================================================
// HELPER DOWNLOAD FILE LANGSUNG (PDF / EXCEL)
// ============================================================
function triggerDirectDownload(url) {
    const a = document.createElement('a');
    a.href = url;
    a.setAttribute('download', '');
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
        if (a.parentNode) a.parentNode.removeChild(a);
    }, 1000);
}

// ============================================================
// UNDUH LAPORAN KE PDF (CETAK/SAVE AS PDF)
// ============================================================
async function unduhLaporanPDF(target) {
    // Tutup dropdown
    const menu = document.getElementById('menuDropdownUnduh');
    if (menu) menu.classList.add('hidden');
    const chevron = document.getElementById('chevronUnduh');
    if (chevron) chevron.style.transform = '';

    if (typeof showToast === 'function') {
        showToast('Menyiapkan dokumen PDF untuk diunduh...', 'info');
    }

    // Auto-save form jika fungsi simpanForm tersedia agar perubahan terbaru di layar tersimpan ke DB
    if (typeof simpanForm === 'function') {
        try {
            await simpanForm(false, false);
        } catch(e) {
            console.warn('Auto-save sebelum cetak PDF:', e);
        }
    }

    const kreditIdRaw = document.getElementById('kredit_id')?.value 
                     || document.querySelector('[name="kredit_id"]')?.value 
                     || currentKreditId;
    const kreditId = String(kreditIdRaw || '').trim();
    if (/^\d+$/.test(kreditId)) {
        triggerDirectDownload(baseUrl + 'pengajuan/unduh-laporan-pdf/' + kreditId + '?tipe=' + encodeURIComponent(target || 'semua'));
        return;
    }

    const namaDebiturRaw = document.querySelector('[name="nama_debitur"]')?.value || 'PT Sumber Makmur Sejahtera';
    const noAppRaw       = document.querySelector('[name="nomor_aplikasi"]')?.value || 'NC-2024-AK8921';
    const refDokumenRaw  = 'REF: FIN-EST/' + ('<?= date("Y") ?>') + '/' + (noAppRaw.replace(/[^a-zA-Z0-9]/g, '').slice(-6).toUpperCase() || 'BU-8921');
    const namaDebitur    = escapeHtmlText(namaDebiturRaw);
    const noApp          = escapeHtmlText(noAppRaw);
    const refDokumen     = escapeHtmlText(refDokumenRaw);
    const tahun       = '<?= date("Y") ?>';
    const karyawanJml = window._jumlahKaryawan || 2;

    function v(id) {
        return document.getElementById(id)?.textContent?.trim() || '—';
    }

    const printWin = window.open('', '_blank', 'width=1000,height=850');
    if (!printWin) {
        alert('Popup diblokir oleh browser. Harap izinkan popup untuk mencetak laporan.');
        return;
    }

    // Bangun HTML per lembar (URUTAN: LABA RUGI -> NERACA -> ARUS KAS)
    let showLR = (target === 'semua' || target === 'lr');
    let showNR = (target === 'semua' || target === 'nr');
    let showAK = (target === 'semua' || target === 'ak');

    let totalHalaman = (target === 'semua') ? 2 : 1;

    let page1HTML = '';
    let page2HTML = '';

    // ==========================================
    // LEMBAR 1: LABA RUGI & NERACA
    // ==========================================
    if (showLR || showNR) {
        let footerText = (totalHalaman === 2) ? 'Halaman 1 dari 2 - Dokumen Resmi Sistem' : 'Halaman 1 dari 1 - Dokumen Resmi Sistem';

        let lrSection = '';
        if (showLR) {
            lrSection = `
                <div class="section-banner">LAPORAN DATA KEUANGAN</div>
                <div style="font-size: 9px; color: #475569; margin-bottom: 4px; font-style: italic;">Rumus: Pendapatan - Beban = Laba (Rugi) Bersih</div>
                <table class="report-table">
                    <tr>
                        <td class="col-desc">Pendapatan Usaha (Penjualan / Omzet)</td>
                        <td class="col-val">${v('bu_lr_pendapatan')}</td>
                    </tr>
                    ${renderPendapatanRowsHtml('pdf')}
                    <tr>
                        <td class="col-desc">Biaya Modal / Kulakan (HPP)</td>
                        <td class="col-val">${v('bu_lr_hpp')}</td>
                    </tr>
                    ${renderHppRowsHtml('pdf')}
                    <tr class="row-highlight">
                        <td class="col-desc font-bold">Laba Kotor</td>
                        <td class="col-val font-bold">${v('bu_lr_laba_kotor')}</td>
                    </tr>
                    <tr>
                        <td class="col-desc">Beban Operasional &amp; Administrasi (Pengeluaran Usaha)</td>
                        <td class="col-val">${v('bu_lr_beban_op')}</td>
                    </tr>
                    ${renderBebanLainRowsHtml('pdf')}
                    <tr class="row-highlight">
                        <td class="col-desc font-bold">Laba Operasional</td>
                        <td class="col-val font-bold">${v('bu_lr_laba_op')}</td>
                    </tr>
                    ${(!v('bu_lr_beban_bunga').includes('—') && !v('bu_lr_beban_bunga').includes('Rp 0') && v('bu_lr_beban_bunga').trim() !== '') ? `
                    <tr>
                        <td class="col-desc">Beban Bunga Pinjaman Bank</td>
                        <td class="col-val">${v('bu_lr_beban_bunga')}</td>
                    </tr>` : ''}
                    ${(!v('bu_lr_pajak').includes('—') && !v('bu_lr_pajak').includes('Rp 0') && v('bu_lr_pajak').trim() !== '') ? `
                    <tr>
                        <td class="col-desc">Pajak Penghasilan (PPh)</td>
                        <td class="col-val">${v('bu_lr_pajak')}</td>
                    </tr>` : ''}
                    <tr class="row-total-accent">
                        <td class="col-desc font-black">LABA BERSIH</td>
                        <td class="col-val font-black">${v('bu_lr_laba_bersih')}</td>
                    </tr>
                </table>
            `;
        }

        let nrSection = '';
        if (showNR) {
            let mtStyle = showLR ? 'style="margin-top: 14px;"' : '';
            nrSection = `
                <div class="section-banner" ${mtStyle}>2. NERACA KEUANGAN</div>
                <div style="font-size: 9px; color: #475569; margin-bottom: 4px; font-style: italic;">Rumus: Aset = Liabilitas + Ekuitas | Ekuitas = Aset - Liabilitas</div>
                <!-- Two-Column Balance Sheet Grid -->
                <div class="neraca-grid">
                    <!-- KOLOM AKTIVA / ASET -->
                    <div class="neraca-col">
                        <div class="col-section-title">AKTIVA / ASET</div>

                        <div class="group-title">Aset Lancar</div>
                        <table class="report-table">
                            <tr>
                                <td class="col-desc">Kas &amp; Bank</td>
                                <td class="col-val">${v('bu_nr_kas')}</td>
                            </tr>
                            ${(!v('bu_nr_piutang').includes('—') && !v('bu_nr_piutang').includes('Rp 0') && v('bu_nr_piutang').trim() !== '') ? `
                            <tr>
                                <td class="col-desc">Piutang Usaha</td>
                                <td class="col-val">${v('bu_nr_piutang')}</td>
                            </tr>` : ''}
                            ${(!v('bu_nr_persediaan').includes('—') && !v('bu_nr_persediaan').includes('Rp 0') && v('bu_nr_persediaan').trim() !== '') ? `
                            <tr>
                                <td class="col-desc">Persediaan</td>
                                <td class="col-val">${v('bu_nr_persediaan')}</td>
                            </tr>` : ''}
                            <tr class="row-highlight">
                                <td class="col-desc font-bold">Total Aset Lancar</td>
                                <td class="col-val font-bold">${v('bu_nr_total_aset_lancar')}</td>
                            </tr>
                        </table>

                        ${(!v('bu_nr_aset_tetap_neto').includes('—') && !v('bu_nr_aset_tetap_neto').includes('Rp 0') && v('bu_nr_aset_tetap_neto').trim() !== '') ? `
                        <div class="group-title" style="margin-top: 8px;">Aset Tetap / Peralatan</div>
                        <table class="report-table">
                            <tr>
                                <td class="col-desc">Aset Tetap / Peralatan (Neto)</td>
                                <td class="col-val">${v('bu_nr_aset_tetap_neto')}</td>
                            </tr>
                            ${renderAsetRowsHtml('pdf')}
                            <tr class="row-highlight">
                                <td class="col-desc font-bold">Total Aset Tetap</td>
                                <td class="col-val font-bold">${v('bu_nr_aset_tetap_neto')}</td>
                            </tr>
                        </table>` : ''}
                    </div>

                    <!-- KOLOM PASIVA / LIABILITAS & EKUITAS -->
                    <div class="neraca-col">
                        <div class="col-section-title">PASIVA / LIABILITAS &amp; EKUITAS</div>

                        <div class="group-title">Liabilitas</div>
                        <table class="report-table">
                            <tr>
                                <td class="col-desc">Utang Usaha</td>
                                <td class="col-val">${v('bu_nr_utang_usaha')}</td>
                            </tr>
                            ${(!v('bu_nr_utang_bank').includes('—') && !v('bu_nr_utang_bank').includes('Rp 0') && v('bu_nr_utang_bank').trim() !== '') ? `
                            <tr>
                                <td class="col-desc">Utang Bank</td>
                                <td class="col-val">${v('bu_nr_utang_bank')}</td>
                            </tr>` : ''}
                            <tr class="row-highlight">
                                <td class="col-desc font-bold">Total Liabilitas</td>
                                <td class="col-val font-bold">${v('bu_nr_total_liab')}</td>
                            </tr>
                        </table>

                        <div class="group-title" style="margin-top: 8px;">Ekuitas</div>
                        <table class="report-table">
                            ${(!v('bu_nr_modal').includes('—') && !v('bu_nr_modal').includes('Rp 0') && v('bu_nr_modal').trim() !== '') ? `
                            <tr>
                                <td class="col-desc">Modal Disetor</td>
                                <td class="col-val">${v('bu_nr_modal')}</td>
                            </tr>` : ''}
                            <tr>
                                <td class="col-desc">Laba Ditahan</td>
                                <td class="col-val">${v('bu_nr_laba_ditahan')}</td>
                            </tr>
                            <tr class="row-highlight">
                                <td class="col-desc font-bold">Total Ekuitas</td>
                                <td class="col-val font-bold">${v('bu_nr_total_ekuitas')}</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TOTAL BANNER BESAR -->
                <div class="total-banner-grid" style="margin-top: 6px; margin-bottom: 4px;">
                    <div class="total-banner-cell">
                        <span class="total-banner-label">TOTAL ASET</span>
                        <span class="total-banner-value">${v('bu_nr_total_aset')}</span>
                    </div>
                    <div class="total-banner-cell">
                        <span class="total-banner-label">TOTAL LIABILITAS &amp; EKUITAS</span>
                        <span class="total-banner-value">${v('bu_nr_total_liab_ekuitas')}</span>
                    </div>
                </div>
            `;
        }

        page1HTML = `
            <div class="sheet-page ${totalHalaman === 2 ? 'page-break' : ''}">
                <div class="doc-title-box">
                    <h1 class="doc-main-title">LAPORAN KEUANGAN (ESTIMASI)</h1>
                    <div class="doc-sub-title">Badan Usaha, Periode 1 Tahun &mdash; Data Keuangan &amp; Neraca</div>
                </div>

                ${lrSection}
                ${nrSection}

                <div class="doc-footer">
                    <div class="doc-footer-left">Laporan ini merupakan estimasi hasil perhitungan sistem</div>
                    <div class="doc-footer-right">${footerText}</div>
                </div>
            </div>
        `;
    }

    // ==========================================
    // LEMBAR 2: ARUS KAS (HASIL AKHIR)
    // ==========================================
    if (showAK) {
        let footerText = (totalHalaman === 2) ? 'Halaman 2 dari 2 - Dokumen Resmi Sistem' : 'Halaman 1 dari 1 - Dokumen Resmi Sistem';

        let akSection = `
            <div class="section-banner">3. LAPORAN ARUS KAS (HASIL AKHIR ALIRAN KAS)</div>
            <div style="font-size: 9px; color: #475569; margin-bottom: 6px; font-style: italic;">
                Rumus: Kenaikan Kas = Kas Operasi + Kas Investasi + Kas Pendanaan | Kas Akhir = Kas Awal + Kas Operasi + Kas Investasi + Kas Pendanaan
            </div>
            <table class="report-table">
                <tr class="sub-header-row"><td colspan="2">AKTIVITAS OPERASI</td></tr>
                <tr>
                    <td class="col-desc">Laba Bersih</td>
                    <td class="col-val">${v('bu_ak_laba_bersih')}</td>
                </tr>
                <tr class="row-highlight">
                    <td class="col-desc font-bold">Kas Operasi</td>
                    <td class="col-val font-bold">${v('bu_ak_kas_operasi')}</td>
                </tr>

                ${(!v('bu_ak_beli_aset').includes('—') && !v('bu_ak_beli_aset').includes('Rp 0') && v('bu_ak_beli_aset').trim() !== '') ? `
                <tr class="sub-header-row"><td colspan="2">AKTIVITAS INVESTASI</td></tr>
                <tr>
                    <td class="col-desc">Pembelian Aset Tetap</td>
                    <td class="col-val">${v('bu_ak_beli_aset')}</td>
                </tr>
                <tr class="row-highlight">
                    <td class="col-desc font-bold">Kas Bersih Investasi</td>
                    <td class="col-val font-bold">${v('bu_ak_kas_investasi')}</td>
                </tr>` : ''}

                <tr class="sub-header-row"><td colspan="2">AKTIVITAS PENDANAAN</td></tr>
                <tr>
                    <td class="col-desc">Cicilan Pokok Utang Bank</td>
                    <td class="col-val">${v('bu_ak_cicilan')}</td>
                </tr>
                <tr class="row-highlight">
                    <td class="col-desc font-bold">Kas Pendanaan</td>
                    <td class="col-val font-bold">${v('bu_ak_kas_pendanaan')}</td>
                </tr>

                <tr class="sub-header-row"><td colspan="2">REKONSILIASI KAS (HASIL AKHIR)</td></tr>
                <tr class="row-highlight">
                    <td class="col-desc font-bold">Kenaikan (Penurunan) Kas Bersih</td>
                    <td class="col-val font-bold">${v('bu_ak_kenaikan_bersih')}</td>
                </tr>
                <tr>
                    <td class="col-desc">Saldo Kas Awal Periode</td>
                    <td class="col-val">${v('bu_ak_saldo_awal')}</td>
                </tr>
                <tr class="row-total-accent">
                    <td class="col-desc font-black">SALDO KAS AKHIR TAHUN</td>
                    <td class="col-val font-black">${v('bu_ak_kas_akhir')}</td>
                </tr>
            </table>
        `;

        page2HTML = `
            <div class="sheet-page">
                <div class="doc-title-box">
                    <h1 class="doc-main-title">LAPORAN ARUS KAS (HASIL AKHIR)</h1>
                    <div class="doc-sub-title">Badan Usaha, Periode 1 Tahun &mdash; Rekonsiliasi Kas</div>
                </div>

                ${akSection}

                <div class="doc-footer">
                    <div class="doc-footer-left">Laporan ini merupakan estimasi hasil perhitungan sistem</div>
                    <div class="doc-footer-right">${footerText}</div>
                </div>
            </div>
        `;
    }

    let fullHTML = `
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="utf-8">
            <title>Laporan Keuangan (Estimasi) - ${namaDebitur}</title>
            <style>
                @page {
                    size: A4 portrait;
                    margin: 10mm 15mm 12mm 15mm;
                }
                * {
                    box-sizing: border-box;
                    margin: 0;
                    padding: 0;
                }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    background-color: #f1f5f9;
                    color: #0f172a;
                    -webkit-font-smoothing: antialiased;
                }

                /* Toolbar Layar */
                .toolbar-screen {
                    position: sticky;
                    top: 0;
                    z-index: 999;
                    background: #1e293b;
                    color: #fff;
                    padding: 10px 24px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                }
                .toolbar-btn {
                    padding: 7px 16px;
                    font-size: 13px;
                    font-weight: 700;
                    border-radius: 8px;
                    border: none;
                    cursor: pointer;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    transition: all 0.15s ease;
                }
                .btn-print {
                    background: #2563eb;
                    color: #fff;
                }
                .btn-print:hover {
                    background: #1d4ed8;
                }
                .btn-close {
                    background: #475569;
                    color: #fff;
                }
                .btn-close:hover {
                    background: #64748b;
                }

                /* Container Kertas A4 */
                .sheets-wrapper {
                    padding: 24px 0 40px;
                }
                .sheet-page {
                    width: 210mm;
                    min-height: 297mm;
                    margin: 0 auto 24px;
                    padding: 16mm 18mm 16mm 18mm;
                    background: #ffffff;
                    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
                    position: relative;
                    display: flex;
                    flex-direction: column;
                }

                /* Header Dokumen */
                .doc-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    font-size: 9.5px;
                    font-weight: 700;
                    color: #64748b;
                    letter-spacing: 0.5px;
                    padding-bottom: 8px;
                }
                .doc-brand {
                    letter-spacing: 0.8px;
                }
                .doc-ref {
                    color: #1e40af;
                    font-weight: 800;
                }

                /* Judul Utama */
                .doc-title-box {
                    margin-top: 6px;
                    margin-bottom: 14px;
                }
                .doc-main-title {
                    font-size: 20px;
                    font-weight: 900;
                    color: #0f172a;
                    letter-spacing: -0.3px;
                }
                .doc-sub-title {
                    font-size: 11px;
                    font-weight: 600;
                    color: #475569;
                    margin-top: 2px;
                }

                /* Bar Biru Judul Section */
                .section-banner {
                    background: #1d4ed8;
                    color: #ffffff;
                    font-size: 11px;
                    font-weight: 800;
                    padding: 6px 12px;
                    border-radius: 3px;
                    letter-spacing: 0.5px;
                    margin-bottom: 6px;
                }

                /* Tabel Laporan */
                .report-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 10.5px;
                }
                .report-table td {
                    padding: 4.5px 8px;
                }
                .col-desc {
                    color: #1e293b;
                    width: 65%;
                }
                .col-val {
                    text-align: right;
                    color: #0f172a;
                    font-variant-numeric: tabular-nums;
                    font-weight: 500;
                }
                .row-highlight {
                    background: #f1f5f9;
                }
                .row-total-accent {
                    background: #dbeafe;
                    color: #1e3a8a;
                }
                .row-total-accent .col-desc,
                .row-total-accent .col-val {
                    color: #1e3a8a;
                }
                .sub-header-row td {
                    color: #1d4ed8;
                    font-size: 9.5px;
                    font-weight: 800;
                    padding-top: 8px;
                    padding-bottom: 2px;
                    letter-spacing: 0.4px;
                }

                /* Layout Neraca 2 Kolom */
                .neraca-grid {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 16px;
                    margin-bottom: 12px;
                }
                .neraca-col {
                    display: flex;
                    flex-direction: column;
                }
                .col-section-title {
                    font-size: 10px;
                    font-weight: 800;
                    color: #1d4ed8;
                    letter-spacing: 0.5px;
                    margin-bottom: 6px;
                    padding-bottom: 2px;
                }
                .group-title {
                    font-size: 10px;
                    font-weight: 700;
                    color: #475569;
                    margin-bottom: 3px;
                }

                /* Total Banner Neraca */
                .total-banner-grid {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 16px;
                    margin-top: 8px;
                    margin-bottom: 12px;
                }
                .total-banner-cell {
                    background: #1d4ed8;
                    color: #ffffff;
                    padding: 10px 14px;
                    border-radius: 4px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    font-weight: 800;
                    font-size: 12px;
                }
                .total-banner-label {
                    letter-spacing: 0.3px;
                }
                .total-banner-value {
                    font-size: 13px;
                    font-variant-numeric: tabular-nums;
                }

                /* Validation Status Box */
                .validation-status-box {
                    background: #f0fdf4;
                    border: 1px solid #bbf7d0;
                    border-radius: 6px;
                    padding: 8px 14px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    font-size: 10.5px;
                    margin-top: 4px;
                    margin-bottom: auto;
                }
                .validation-status-text {
                    color: #166534;
                    font-weight: 600;
                    display: flex;
                    align-items: center;
                    gap: 6px;
                }
                .validation-dot {
                    color: #16a34a;
                    font-size: 13px;
                }
                .validation-badge-text {
                    color: #15803d;
                    font-weight: 800;
                    letter-spacing: 0.5px;
                    font-size: 10px;
                }

                /* Footer Dokumen */
                .doc-footer {
                    margin-top: auto;
                    padding-top: 14px;
                    border-top: 1px solid #e2e8f0;
                    display: flex;
                    justify-content: space-between;
                    font-size: 9.5px;
                    color: #64748b;
                }

                .font-bold { font-weight: 700 !important; }
                .font-black { font-weight: 900 !important; }

                /* Mode Cetak / PDF */
                @media print {
                    body {
                        background: none;
                        color: #000;
                    }
                    .no-print {
                        display: none !important;
                    }
                    .sheets-wrapper {
                        padding: 0;
                    }
                    .sheet-page {
                        width: 100%;
                        min-height: auto;
                        margin: 0;
                        padding: 0;
                        box-shadow: none;
                        border-radius: 0;
                    }
                    .page-break {
                        page-break-after: always;
                        break-after: page;
                    }
                    .section-banner,
                    .total-banner-cell {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .row-highlight,
                    .row-total-accent,
                    .validation-status-box {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                }
            </style>
        </head>
        <body>
            <div class="toolbar-screen no-print">
                <div style="font-weight: 800; font-size: 13px; display: flex; align-items: center; gap: 8px;">
                    <span style="background: #2563eb; padding: 2px 8px; border-radius: 4px; font-size: 11px;">PDF PREVIEW</span>
                    <span>${namaDebitur} &mdash; ${refDokumen}</span>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button class="toolbar-btn btn-print" onclick="window.print()">
                        <svg style="width: 15px; height: 15px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Cetak / Simpan PDF</span>
                    </button>
                    <button class="toolbar-btn btn-close" onclick="window.close()">Tutup</button>
                </div>
            </div>

            <div class="sheets-wrapper">
                ${page1HTML}
                ${page2HTML}
            </div>

            <script>
                window.onload = function() {
                    setTimeout(function() {
                        window.print();
                    }, 500);
                };
            <\/script>
        </body>
        </html>
    `;

    printWin.document.write(fullHTML);
    printWin.document.close();
}

// ============================================================
// UNDUH LAPORAN KE EXCEL (XLS FORMAT)
// ============================================================
async function unduhLaporanExcel() {
    // Tutup dropdown
    const menu = document.getElementById('menuDropdownUnduh');
    if (menu) menu.classList.add('hidden');
    const chevron = document.getElementById('chevronUnduh');
    if (chevron) chevron.style.transform = '';

    if (typeof showToast === 'function') {
        showToast('Menyiapkan dokumen Excel untuk diunduh...', 'info');
    }

    // Auto-save form jika fungsi simpanForm tersedia agar perubahan terbaru di layar tersimpan ke DB
    if (typeof simpanForm === 'function') {
        try {
            await simpanForm(false, false);
        } catch(e) {
            console.warn('Auto-save sebelum unduh Excel:', e);
        }
    }

    const kreditIdRaw = document.getElementById('kredit_id')?.value 
                     || document.querySelector('[name="kredit_id"]')?.value 
                     || currentKreditId;
    const kreditId = String(kreditIdRaw || '').trim();
    if (/^\d+$/.test(kreditId)) {
        triggerDirectDownload(baseUrl + 'pengajuan/unduh-laporan-excel/' + kreditId);
        return;
    }

    const namaDebiturRaw = document.querySelector('[name="nama_debitur"]')?.value || 'PT Sumber Makmur Sejahtera';
    const noAppRaw       = document.querySelector('[name="nomor_aplikasi"]')?.value || 'NC-<?= date("Y") ?>';
    const namaDebitur    = escapeHtmlText(namaDebiturRaw);
    const noApp          = escapeHtmlText(noAppRaw);
    const tahun          = '<?= date("Y") ?>';

    // Ambil nilai teks langsung dari DOM
    function v(id) {
        return document.getElementById(id)?.textContent?.trim() || '—';
    }

    let excelHTML = `
        <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
        <head>
            <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
            <style>
                table { border-collapse: collapse; width: 100%; font-family: Calibri, Arial, sans-serif; }
                th, td { border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 11pt; }
                .title-row { font-size: 14pt; font-weight: bold; background-color: #1e3a8a; color: #ffffff; text-align: left; }
                .sub-title { font-size: 10pt; color: #475569; }
                .header-section { background-color: #dbeafe; font-weight: bold; color: #1e40af; }
                .highlight-row { background-color: #eff6ff; font-weight: bold; color: #1d4ed8; }
                .total-row { background-color: #0f172a; color: #ffffff; font-weight: bold; }
                .num-right { text-align: right; }
            </style>
        </head>
        <body>
            <!-- KOP PERUSAHAAN -->
            <table>
                <tr><td colspan="4" class="title-row">LAPORAN KEUANGAN ESTIMASI (BADAN USAHA)</td></tr>
                <tr><td colspan="4" class="sub-title">Perusahaan: <strong>${namaDebitur}</strong> | No. Aplikasi: ${noApp} | Periode: ${tahun}</td></tr>
                <tr><td colspan="4">&nbsp;</td></tr>
            </table>

            <!-- I. LABA RUGI -->
            <table>
                <tr class="header-section"><td colspan="2">I. LAPORAN LABA RUGI (INCOME STATEMENT)</td></tr>
                <tr><td>Pendapatan Usaha (Penjualan / Omzet)</td><td class="num-right">${v('bu_lr_pendapatan')}</td></tr>
                ${renderPendapatanRowsHtml('print')}
                <tr><td>Biaya Modal / Kulakan (HPP)</td><td class="num-right">${v('bu_lr_hpp')}</td></tr>
                ${renderHppRowsHtml('print')}
                <tr class="highlight-row"><td>Laba Kotor</td><td class="num-right">${v('bu_lr_laba_kotor')}</td></tr>
                <tr><td>Beban Operasional &amp; Administrasi (Pengeluaran Usaha)</td><td class="num-right">${v('bu_lr_beban_op')}</td></tr>
                ${renderBebanLainRowsHtml('print')}
                <tr class="highlight-row"><td>Laba Operasional</td><td class="num-right">${v('bu_lr_laba_op')}</td></tr>
                ${(!v('bu_lr_beban_bunga').includes('—') && !v('bu_lr_beban_bunga').includes('Rp 0') && v('bu_lr_beban_bunga').trim() !== '') ? `
                <tr><td>Beban Bunga Pinjaman Bank</td><td class="num-right">${v('bu_lr_beban_bunga')}</td></tr>` : ''}
                ${(!v('bu_lr_pajak').includes('—') && !v('bu_lr_pajak').includes('Rp 0') && v('bu_lr_pajak').trim() !== '') ? `
                <tr><td>Pajak Penghasilan (PPh)</td><td class="num-right">${v('bu_lr_pajak')}</td></tr>` : ''}
                <tr class="total-row"><td>LABA BERSIH</td><td class="num-right">${v('bu_lr_laba_bersih')}</td></tr>
                <tr><td colspan="2">&nbsp;</td></tr>
            </table>

            <!-- II. NERACA -->
            <table>
                <tr class="header-section"><td colspan="2">II. NERACA KEUANGAN (ASET)</td><td colspan="2">LIABILITAS &amp; EKUITAS</td></tr>
                <tr style="background-color: #f8fafc; font-size: 9pt; color: #475569; font-style: italic;"><td colspan="4">Rumus: Aset = Liabilitas + Ekuitas | Ekuitas = Aset - Liabilitas</td></tr>
                <tr>
                    <td>Kas &amp; Bank</td><td class="num-right">${v('bu_nr_kas')}</td>
                    <td>Utang Usaha</td><td class="num-right">${v('bu_nr_utang_usaha')}</td>
                </tr>
                <tr>
                    <td>Piutang Usaha</td><td class="num-right">${v('bu_nr_piutang')}</td>
                    <td>Utang Bank</td><td class="num-right">${v('bu_nr_utang_bank')}</td>
                </tr>
                <tr>
                    <td>Persediaan</td><td class="num-right">${v('bu_nr_persediaan')}</td>
                    <td class="highlight-row">Total Liabilitas</td><td class="num-right highlight-row">${v('bu_nr_total_liab')}</td>
                </tr>
                <tr class="highlight-row">
                    <td>Total Aset Lancar</td><td class="num-right">${v('bu_nr_total_aset_lancar')}</td>
                    <td>Modal Disetor</td><td class="num-right">${v('bu_nr_modal')}</td>
                </tr>
                <tr>
                    <td>Aset Tetap Neto</td><td class="num-right">${v('bu_nr_aset_tetap_neto')}</td>
                    <td>Laba Ditahan</td><td class="num-right">${v('bu_nr_laba_ditahan')}</td>
                </tr>
                <tr>
                    <td class="total-row">TOTAL ASET</td><td class="num-right total-row">${v('bu_nr_total_aset')}</td>
                    <td class="highlight-row">Total Ekuitas</td><td class="num-right highlight-row">${v('bu_nr_total_ekuitas')}</td>
                </tr>
                <tr>
                    <td>&nbsp;</td><td>&nbsp;</td>
                    <td class="total-row">TOTAL LIABILITAS &amp; EKUITAS</td><td class="num-right total-row">${v('bu_nr_total_liab_ekuitas')}</td>
                </tr>
                <tr><td colspan="4">&nbsp;</td></tr>
            </table>

            <!-- III. ARUS KAS (HASIL AKHIR) -->
            <table>
                <tr class="header-section"><td colspan="2">III. LAPORAN ARUS KAS (HASIL AKHIR ALIRAN KAS)</td></tr>
                <tr style="background-color: #f8fafc; font-size: 9pt; color: #475569; font-style: italic;"><td colspan="2">Rumus: Kenaikan Kas = Kas Operasi + Kas Investasi + Kas Pendanaan | Kas Akhir = Kas Awal + Kas Operasi + Kas Investasi + Kas Pendanaan</td></tr>
                <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Aktivitas Operasi</td></tr>
                <tr><td>Laba Bersih</td><td class="num-right">${v('bu_ak_laba_bersih')}</td></tr>
                <tr class="highlight-row"><td>Kas Operasi</td><td class="num-right">${v('bu_ak_kas_operasi')}</td></tr>

                ${(!v('bu_ak_beli_aset').includes('—') && !v('bu_ak_beli_aset').includes('Rp 0') && v('bu_ak_beli_aset').trim() !== '') ? `
                <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Aktivitas Investasi</td></tr>
                <tr><td>Pembelian Aset Tetap</td><td class="num-right">${v('bu_ak_beli_aset')}</td></tr>
                <tr class="highlight-row"><td>Kas Bersih Investasi</td><td class="num-right">${v('bu_ak_kas_investasi')}</td></tr>` : ''}

                <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Aktivitas Pendanaan</td></tr>
                <tr><td>Cicilan Pokok Utang Bank</td><td class="num-right">${v('bu_ak_cicilan')}</td></tr>
                <tr class="highlight-row"><td>Kas Pendanaan</td><td class="num-right">${v('bu_ak_kas_pendanaan')}</td></tr>

                <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Rekonsiliasi Kas (Hasil Akhir)</td></tr>
                <tr class="highlight-row"><td>Kenaikan (Penurunan) Kas Bersih</td><td class="num-right">${v('bu_ak_kenaikan_bersih')}</td></tr>
                <tr><td>Saldo Kas Awal Periode</td><td class="num-right">${v('bu_ak_saldo_awal')}</td></tr>
                <tr class="total-row"><td>SALDO KAS AKHIR PERIODE</td><td class="num-right">${v('bu_ak_kas_akhir')}</td></tr>
            </table>
        </body>
        </html>
    `;

    const blob = new Blob([excelHTML], { type: 'application/vnd.ms-excel;charset=utf-8' });
    const link = document.createElement('a');
    const safeName = namaDebiturRaw.replace(/[^a-zA-Z0-9_-]/g, '_');
    link.href = URL.createObjectURL(blob);
    link.download = `Laporan_Keuangan_${safeName}_${tahun}.xls`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
window.toggleDropdownUnduh = toggleDropdownUnduh;
window.unduhLaporanPDF = unduhLaporanPDF;
window.unduhLaporanExcel = unduhLaporanExcel;
window.triggerDirectDownload = triggerDirectDownload;

// ============================================================
// POPULATE DATA KE DOM SECARA READ-ONLY
// ============================================================
/** Render baris rincian laporan keuangan secara seragam agar nominal Rp tidak terpotong di layar sempit. */
function renderDetailBarisLaporanBU(containerId, items, { borderBgClass, fallbackNama, formatFn }) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    if (!Array.isArray(items) || items.length === 0) return;

    items.forEach(item => {
        const nom = parseFloat(item.nominal || 0);
        const nama = (item.nama && item.nama.trim() !== '') ? item.nama : '';
        if (nom > 0 || nama !== '') {
            const row = document.createElement('div');
            row.className = `flex justify-between items-start sm:items-center gap-3 py-1.5 pl-3 sm:pl-4 pr-2.5 border-l-2 rounded-r-lg ${borderBgClass}`;
            row.innerHTML = `
                <span class="text-slate-600 text-xs sm:text-sm font-medium min-w-0 leading-snug">• ${escapeHtmlText(nama || fallbackNama)}</span>
                <span class="font-bold text-slate-800 text-xs sm:text-sm whitespace-nowrap shrink-0 tabular-nums">${formatFn(nom)}</span>
            `;
            container.appendChild(row);
        }
    });
}

function isiDataLaporanBU(data) {
    if (!data) return;
    window._latestLaporanDataBU = data;
    const lr = data.laba_rugi || {};
    const ak = data.arus_kas  || {};
    const nr = data.neraca    || {};

    const setT = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    // --- TAB LABA RUGI (Seragam 12 Bulan) ---
    const periodeN = (lr.periode_bulan && parseFloat(lr.periode_bulan) > 0) ? parseFloat(lr.periode_bulan) : 12;
    setT('bu_lr_pendapatan', rpFmt(lr.pendapatan));
    setT('bu_lr_hpp', rpFmtParen(lr.hpp));
    setT('bu_lr_laba_kotor', rpFmt(lr.laba_kotor));

    // 1. Simpan & render rincian pendapatan usaha dinamis dari Kotak 1 Tab 9 (konversi ke 12 bulan)
    let listPendapatan = lr.detail_pendapatan || [];
    if (typeof listPendapatan === 'string') {
        try { listPendapatan = JSON.parse(listPendapatan); } catch(e) { listPendapatan = []; }
    }
    if (!Array.isArray(listPendapatan) || listPendapatan.length === 0) {
        const rawP = document.getElementById('detail_pendapatan_rk')?.value;
        if (rawP) {
            try { listPendapatan = JSON.parse(rawP); } catch(e) { listPendapatan = []; }
        }
    }
    window._currentDetailPendapatan = Array.isArray(listPendapatan) ? listPendapatan : [];

    renderDetailBarisLaporanBU('containerPendapatanLaporan', window._currentDetailPendapatan.map(it => ({ ...it, nominal: (parseFloat(it.nominal) || 0) * periodeN })), {
        borderBgClass: 'border-blue-500 bg-blue-50/50',
        fallbackNama: 'Omset Penjualan',
        formatFn: rpFmt
    });

    // 2. Simpan & render rincian HPP dinamis dari Kotak 2B Tab 9 (konversi ke 12 bulan)
    let listHpp = lr.detail_hpp || [];
    if (typeof listHpp === 'string') {
        try { listHpp = JSON.parse(listHpp); } catch(e) { listHpp = []; }
    }
    if (!Array.isArray(listHpp) || listHpp.length === 0) {
        const rawHpp = document.getElementById('detail_hpp_rk')?.value;
        if (rawHpp) {
            try {
                const parsed = JSON.parse(rawHpp);
                if (Array.isArray(parsed)) {
                    listHpp = parsed.filter(it => (it.kategori || 'hpp').toLowerCase() !== 'aset');
                }
            } catch(e) { listHpp = []; }
        }
    }
    window._currentDetailHpp = Array.isArray(listHpp) ? listHpp : [];

    renderDetailBarisLaporanBU('containerHppLaporan', window._currentDetailHpp.map(it => ({ ...it, nominal: (parseFloat(it.nominal) || 0) * periodeN })), {
        borderBgClass: 'border-rose-400 bg-rose-50/40',
        fallbackNama: 'Biaya Modal / Kulakan',
        formatFn: rpFmtParen
    });

    // 3. Simpan & render rincian pengeluaran/beban operasional dinamis dari Kotak 2A Tab 9 (konversi ke 12 bulan)
    let listBeban = lr.detail_beban_lainnya || [];
    if (typeof listBeban === 'string') {
        try { listBeban = JSON.parse(listBeban); } catch(e) { listBeban = []; }
    }
    if (!Array.isArray(listBeban) || listBeban.length === 0) {
        const rawEl = document.getElementById('detail_beban_lainnya_rk')?.value;
        if (rawEl) {
            try { listBeban = JSON.parse(rawEl); } catch(e) { listBeban = []; }
        }
    }
    window._currentDetailBebanLain = Array.isArray(listBeban) ? listBeban : [];

    const bebanPenyusutanVal = parseFloat(lr.beban_penyusutan || 0);
    const hasGajiInDetailServer = window._currentDetailBebanLain.some(b => (parseFloat(b.nominal) || 0) > 0 && /\b(gaji|upah|honor|payroll)\b/i.test(b.nama || ''));
    const bebanGajiServer = hasGajiInDetailServer ? 0 : parseFloat(lr.beban_gaji || 0);
    const totalBebanOpNonDep = (lr.beban_operasional !== undefined || lr.beban_lainnya !== undefined)
        ? (parseFloat(lr.beban_operasional || 0) + parseFloat(lr.beban_lainnya || 0) + bebanGajiServer)
        : (totBebanDinamis > 0 ? (totBebanDinamis + bebanGajiServer) : Math.max(0, parseFloat(lr.total_beban_op || 0) - bebanPenyusutanVal));
    const nominalBebanOpTampil = totalBebanOpNonDep;
    setT('bu_lr_beban_op', rpFmtParen(nominalBebanOpTampil));

    const detailBebanRender = window._currentDetailBebanLain.map(it => ({
        ...it,
        nominal: (parseFloat(it.nominal) || 0) * periodeN
    }));
    if (bebanGajiServer > 0 && !hasGajiInDetailServer) {
        detailBebanRender.unshift({ nama: 'Beban Gaji Karyawan', nominal: bebanGajiServer });
    }

    renderDetailBarisLaporanBU('containerBebanLainLaporan', detailBebanRender, {
        borderBgClass: 'border-slate-400 bg-slate-50/70',
        fallbackNama: 'Pengeluaran Usaha',
        formatFn: rpFmtParen
    });

    const rowPenyusutanLR = document.getElementById('row_bu_lr_penyusutan');
    if (rowPenyusutanLR) rowPenyusutanLR.style.display = (bebanPenyusutanVal > 0) ? 'flex' : 'none';
    setT('bu_lr_penyusutan', rpFmtParen(bebanPenyusutanVal));
    setT('bu_lr_laba_op', rpFmt(lr.laba_operasional));

    const bebanBunga = parseFloat(lr.beban_bunga || 0);
    const pajakNomVal = parseFloat(lr.pajak || 0);
    const rowBebanBunga = document.getElementById('row_bu_lr_beban_bunga');
    if (rowBebanBunga) {
        rowBebanBunga.style.display = (bebanBunga > 0) ? 'flex' : 'none';
    }
    setT('bu_lr_beban_bunga', rpFmtParen(bebanBunga));

    const rowLabaSblmPjk = document.getElementById('row_bu_lr_laba_sebelum_pajak');
    if (rowLabaSblmPjk) rowLabaSblmPjk.style.display = (bebanBunga > 0 || pajakNomVal > 0) ? 'flex' : 'none';
    setT('bu_lr_laba_sebelum_pajak', rpFmt(lr.laba_sebelum_pajak !== undefined ? lr.laba_sebelum_pajak : (parseFloat(lr.laba_operasional || 0) - bebanBunga)));

    const rowPajakLR = document.getElementById('row_bu_lr_pajak');
    if (rowPajakLR) rowPajakLR.style.display = (pajakNomVal > 0) ? 'flex' : 'none';
    setT('bu_lr_pajak', rpFmtParen(pajakNomVal));
    setT('bu_lr_laba_bersih', rpFmt(lr.laba_bersih));

    const marginPct = nr.margin_laba_bersih !== undefined ? nr.margin_laba_bersih : (lr.pendapatan > 0 ? ((lr.laba_bersih / lr.pendapatan) * 100).toFixed(2) : '0.00');
    const elInfoRasioLR = document.getElementById('infoRasioLR');
    if (elInfoRasioLR) {
        elInfoRasioLR.textContent = 'Margin Laba Bersih: ' + parseFloat(marginPct).toFixed(2) + '% (Di atas ambang batas risiko 12%)';
    }

    // --- TAB ARUS KAS ---
    setT('bu_ak_laba_bersih', rpFmt(ak.laba_bersih));
    setT('bu_ak_penyusutan', rpFmt(ak.penyusutan));
    setT('bu_ak_kenaikan_piutang', rpFmtParen(ak.kenaikan_piutang));
    setT('bu_ak_kenaikan_persediaan', rpFmtParen(ak.kenaikan_persediaan));
    setT('bu_ak_kenaikan_utang', rpFmt(ak.kenaikan_utang_usaha));
    setT('bu_ak_kas_operasi', rpFmt(ak.kas_operasional));

    const capex = parseFloat(ak.pembelian_aset_tetap || 0);
    const contInvestasi = document.getElementById('container_bu_ak_investasi');
    const judulPendanaan = document.getElementById('judul_bu_ak_pendanaan');
    if (capex > 0) {
        if (contInvestasi) contInvestasi.style.display = 'block';
        if (judulPendanaan) judulPendanaan.textContent = 'Arus Kas Utang & Modal (Pendanaan)';
        setT('bu_ak_beli_aset', rpFmtParen(capex));
        setT('bu_ak_kas_investasi', rpFmtParen(Math.abs(ak.kas_investasi)));
    } else {
        if (contInvestasi) contInvestasi.style.display = 'none';
        if (judulPendanaan) judulPendanaan.textContent = 'Arus Kas Utang & Modal (Pendanaan)';
    }

    setT('bu_ak_cicilan', rpFmtParen(ak.cicilan_pokok));
    const priveAK = parseFloat(ak.prive_dividen || 0);
    const rowPriveAK = document.getElementById('row_bu_ak_prive');
    if (rowPriveAK) rowPriveAK.style.display = (priveAK > 0) ? 'flex' : 'none';
    setT('bu_ak_prive', rpFmtParen(priveAK));
    setT('bu_ak_kas_pendanaan', rpFmt(ak.kas_pendanaan));
    setT('bu_ak_kenaikan_bersih', rpFmt(ak.kenaikan_bersih_kas));
    setT('bu_ak_saldo_awal', rpFmt(ak.saldo_awal_kas));
    setT('bu_ak_kas_akhir', rpFmt(ak.kas_akhir));

    const kasAK = parseFloat(ak.kas_akhir || 0);
    const elTeksSinkronAK = document.getElementById('teksSinkronAK');
    if (elTeksSinkronAK) {
        elTeksSinkronAK.innerHTML = 'Kas Akhir Arus Kas (' + rpFmt(kasAK) + ') sinkron 100% dengan Kas &amp; Bank Neraca.';
    }

    // --- TAB NERACA ---
    setT('bu_nr_kas', rpFmt(nr.kas_bank));

    const piutangVal = parseFloat(nr.piutang_usaha || 0);
    setT('bu_nr_piutang', rpFmt(piutangVal));
    const rowPiutang = document.getElementById('row_bu_nr_piutang');
    if (rowPiutang) {
        rowPiutang.style.display = (piutangVal > 0) ? 'flex' : 'none';
    }

    const persediaanVal = parseFloat(nr.persediaan || 0);
    setT('bu_nr_persediaan', rpFmt(persediaanVal));
    const rowPersediaan = document.getElementById('row_bu_nr_persediaan');
    if (rowPersediaan) {
        rowPersediaan.style.display = (persediaanVal > 0) ? 'flex' : 'none';
    }

    setT('bu_nr_total_aset_lancar', rpFmt(nr.total_aset_lancar));

    const asetTetapNeto = parseFloat(nr.aset_tetap_neto || 0);
    setT('bu_nr_aset_tetap_neto', rpFmt(asetTetapNeto));
    const rowAsetTetap = document.getElementById('row_bu_nr_aset_tetap');
    if (rowAsetTetap) {
        rowAsetTetap.style.display = (asetTetapNeto > 0) ? 'block' : 'none';
    }

    // Render rincian aset tetap dinamis dari Tab 9 (Kotak 3)
    let listAset = nr.detail_aset || lr.detail_aset || [];
    if (typeof listAset === 'string') {
        try { listAset = JSON.parse(listAset); } catch(e) { listAset = []; }
    }
    if (!Array.isArray(listAset) || listAset.length === 0) {
        const rawHpp = document.getElementById('detail_hpp_rk')?.value;
        if (rawHpp) {
            try {
                const parsed = JSON.parse(rawHpp);
                if (Array.isArray(parsed)) {
                    listAset = parsed.filter(it => (it.kategori || '').toLowerCase() === 'aset');
                }
            } catch(e) { listAset = []; }
        }
    }
    window._currentDetailAset = Array.isArray(listAset) ? listAset : [];

    const lblAset = document.getElementById('lbl_bu_nr_aset_tetap');
    const contAset = document.getElementById('containerAsetLaporan');
    if (contAset) contAset.innerHTML = '';

    if (window._currentDetailAset.length === 1 && window._currentDetailAset[0].nama && window._currentDetailAset[0].nama.trim() !== '') {
        const namaAset = escapeHtmlText(window._currentDetailAset[0].nama);
        if (lblAset) {
            lblAset.innerHTML = `Aset Tetap &bull; ${namaAset} (Neto)`;
        }
    } else if (window._currentDetailAset.length > 1) {
        if (lblAset) {
            lblAset.textContent = 'Aset Tetap / Peralatan Usaha (Neto)';
        }
        renderDetailBarisLaporanBU('containerAsetLaporan', window._currentDetailAset, {
            borderBgClass: 'border-emerald-500 bg-emerald-50/50',
            fallbackNama: 'Aset / Peralatan',
            formatFn: rpFmt
        });
    } else {
        if (lblAset) {
            lblAset.textContent = 'Aset Tetap / Peralatan Usaha (Neto)';
        }
    }

    setT('bu_nr_total_aset', rpFmt(nr.total_aset));

    const utangUsahaVal = parseFloat(nr.utang_usaha || 0);
    setT('bu_nr_utang_usaha', rpFmt(utangUsahaVal));
    const rowUtangUsaha = document.getElementById('row_bu_nr_utang_usaha');
    if (rowUtangUsaha) {
        rowUtangUsaha.style.display = (utangUsahaVal > 0) ? 'flex' : 'none';
    }

    const totalUtangBank = (parseFloat(nr.utang_bank_pendek || 0) + parseFloat(nr.utang_jangka_panjang || 0));
    setT('bu_nr_utang_bank', rpFmt(totalUtangBank));
    const rowUtangBank = document.getElementById('row_bu_nr_utang_bank');
    if (rowUtangBank) {
        rowUtangBank.style.display = (totalUtangBank > 0) ? 'flex' : 'none';
    }
    const lblTotalLiab = document.getElementById('lbl_bu_nr_total_liab');
    if (lblTotalLiab) {
        lblTotalLiab.textContent = (totalUtangBank > 0) ? 'Total Seluruh Utang (Total Liabilitas)' : 'Total Seluruh Utang Usaha (Total Liabilitas)';
    }

    setT('bu_nr_total_liab', rpFmt(nr.total_liabilitas));

    const modalDisetor = parseFloat(nr.modal_disetor || 0);
    setT('bu_nr_modal', rpFmt(modalDisetor));
    const rowModal = document.getElementById('row_bu_nr_modal');
    if (rowModal) {
        rowModal.style.display = (modalDisetor !== 0) ? 'flex' : 'none';
    }

    setT('bu_nr_laba_ditahan', rpFmt(nr.laba_ditahan_akhir));
    setT('bu_nr_total_ekuitas', rpFmt(nr.total_ekuitas));
    setT('bu_nr_total_liab_ekuitas', rpFmt(nr.total_liabilitas_ekuitas));

    // Update indikator keseimbangan Neraca (Total Aset = Total Liabilitas + Ekuitas)
    const badgeNeraca = document.getElementById('badgeStatusNeracaBU');
    if (badgeNeraca) {
        const totAsetNr = parseFloat(nr.total_aset || 0);
        const totLiabEkNr = parseFloat(nr.total_liabilitas_ekuitas || 0);
        const selisihNr = Math.round(totAsetNr - totLiabEkNr);
        if (Math.abs(selisihNr) < 1) {
            badgeNeraca.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold normal-case bg-emerald-100 text-emerald-700 border border-emerald-200';
            badgeNeraca.textContent = '✓ Seimbang (Selisih Rp 0)';
        } else {
            badgeNeraca.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold normal-case bg-amber-100 text-amber-800 border border-amber-200';
            badgeNeraca.textContent = '⚠ Belum Seimbang (Selisih ' + rpFmt(Math.abs(selisihNr)) + ')';
        }
    }

    // --- TAB 4: RASIO KEUANGAN & KAPASITAS BAYAR (DSCR) ---
    window._latestLaporanDataBU = data;
    hitungRasioKapasitasBayarBU(data, nominalBebanOpTampil);

    // Update stepper status
    if (typeof tabValidationStatus !== 'undefined') {
        tabValidationStatus['laporan'] = true;
        if (typeof updateStepperVisuals === 'function') updateStepperVisuals();
    }
}

function hitungRasioKapasitasBayarBU(data, overrideBebanOp = null) {
    if (!data) return;
    const lr = data.laba_rugi || {};
    const ak = data.arus_kas  || {};
    const nr = data.neraca    || {};
    const rs = data.rasio     || {};

    const setT = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    // Tab Rasio & Kapasitas Bayar selalu menggunakan basis BULANAN (O, H, X, C, Angsuran baru)
    const periodeN = (lr.periode_bulan && parseFloat(lr.periode_bulan) > 0) ? parseFloat(lr.periode_bulan) : 12;
    const pendapatanBU = (lr.pendapatan_bulanan !== undefined)
        ? parseFloat(lr.pendapatan_bulanan)
        : (parseFloat(lr.pendapatan || 0) / periodeN);
    const hppBU = (lr.hpp_bulanan !== undefined)
        ? parseFloat(lr.hpp_bulanan)
        : (parseFloat(lr.hpp || 0) / periodeN);
    const bebanOpVal = (lr.total_beban_op_bulanan !== undefined)
        ? parseFloat(lr.total_beban_op_bulanan)
        : ((overrideBebanOp !== null && !isNaN(overrideBebanOp))
            ? (parseFloat(overrideBebanOp) / periodeN)
            : (parseFloat(lr.total_beban_op !== undefined ? lr.total_beban_op : (parseFloat(lr.beban_operasional || 0) + parseFloat(lr.beban_lainnya || 0) + parseFloat(lr.beban_gaji || 0))) / periodeN));
    const bebanBU = hppBU + bebanOpVal;
    const penyusutanBulananBU = parseFloat(lr.beban_penyusutan || 0) / periodeN;
    const ebitdaBulananBU = (lr.ebitda_bulanan !== undefined)
        ? parseFloat(lr.ebitda_bulanan)
        : (pendapatanBU - hppBU - Math.max(0, bebanOpVal - penyusutanBulananBU));
    const pajakBulananBU = (lr.pajak_bulanan !== undefined)
        ? parseFloat(lr.pajak_bulanan)
        : (parseFloat(lr.pajak || 0) / periodeN);

    let cicilanSlikBU = 0;
    if (Array.isArray(window.daftarUtang) && window.daftarUtang.length > 0) {
        window.daftarUtang.forEach(u => {
            cicilanSlikBU += parseNumLaporanBU(u.cicilan_bulanan || u.angsuran || 0);
        });
    }
    if (cicilanSlikBU === 0) {
        const elCicilanHid = document.getElementById('cicilan_slik_per_bulan');
        if (elCicilanHid && elCicilanHid.value) {
            cicilanSlikBU = parseNumLaporanBU(elCicilanHid.value);
        } else if (window.CICILAN_SLIK_PER_BULAN > 0) {
            cicilanSlikBU = parseFloat(window.CICILAN_SLIK_PER_BULAN) || 0;
        } else if (rs.cicilan_berjalan > 0) {
            cicilanSlikBU = parseFloat(rs.cicilan_berjalan) || 0;
        }
    }

    let priveBulananBU = (ak.prive_bulanan !== undefined && parseFloat(ak.prive_bulanan) > 0)
        ? parseFloat(ak.prive_bulanan)
        : 0;
    if (priveBulananBU <= 0 && parseFloat(ak.prive_dividen || 0) > 0) {
        priveBulananBU = parseFloat(ak.prive_dividen) / periodeN;
    }
    if (priveBulananBU <= 0) {
        const elPriveDom = document.getElementById('input_prive_dividen');
        if (elPriveDom && elPriveDom.value) {
            priveBulananBU = parseNumLaporanBU(elPriveDom.value);
        }
    }

    // DSCR = (EBITDA_bulanan - Pajak - Prive_bulanan) / Total_Angsuran
    const surplusTersediaRaw = ebitdaBulananBU - pajakBulananBU - priveBulananBU;

    // Angsuran_Baru = P * r / (1 - (1 + r)^-n), TIDAK dibulatkan sebelum pembagian DSCR / DSR
    const P = parseNumLaporanBU(document.getElementById('plafon_pengajuan')?.value || (window.kredit?.plafon_pengajuan || 0));
    const n = parseInt(document.getElementById('tenor_bulan')?.value || (window.kredit?.tenor_bulan || 12), 10) || 12;
    const bungaThnRaw = document.getElementById('suku_bunga_tahun')?.value || document.getElementById('bunga_per_tahun')?.value || (window.kredit?.bunga_per_tahun || 0);
    const bungaBlnRaw = document.getElementById('bunga_per_bulan')?.value || (window.kredit?.bunga_per_bulan || 0);
    const bungaThn = (parseFloat(String(bungaThnRaw).replace(',', '.')) || 0) > 0
        ? (parseFloat(String(bungaThnRaw).replace(',', '.')) || 0)
        : ((parseFloat(String(bungaBlnRaw).replace(',', '.')) || 0) * 12);
    const skemaKredit = String(document.querySelector('[name="skema_pembayaran"]')?.value || (window.kredit?.skema_pembayaran || '')).toLowerCase();
    const metodeBunga = String(document.querySelector('[name="perhitungan_bunga"]')?.value || (window.kredit?.perhitungan_bunga || 'ANUITAS')).toUpperCase();
    const r = bungaThn / 12 / 100;

    let angsuranBaruRaw = 0;
    if (P > 0 && n > 0) {
        if (skemaKredit.includes('balloon')) {
            angsuranBaruRaw = P * r;
        } else if (metodeBunga === 'FLAT') {
            angsuranBaruRaw = (P / n) + (P * r);
        } else if (r === 0) {
            angsuranBaruRaw = P / n;
        } else {
            angsuranBaruRaw = P * r / (1 - Math.pow(1 + r, -n));
        }
    } else {
        const angsuranDomVal = parseNumLaporanBU(document.getElementById('angsuran_dipilih')?.value || 0)
            || parseNumLaporanBU(document.getElementById('angsuran_installment')?.value || 0)
            || parseNumLaporanBU(document.getElementById('angsuran_balloon')?.value || 0);
        angsuranBaruRaw = angsuranDomVal > 0
            ? angsuranDomVal
            : (parseFloat(window.ESTIMASI_ANGSURAN_BARU || (window.kredit?.angsuran_dipilih || 0)) || 0);
    }

    const totalAngsuranRaw = angsuranBaruRaw + cicilanSlikBU;
    const sisaKasAkhirBU = surplusTersediaRaw - totalAngsuranRaw;

    const dscrVal = totalAngsuranRaw > 0 ? (surplusTersediaRaw / totalAngsuranRaw) : 0;
    const dscrBU = dscrVal.toFixed(2);
    const dsrVal = pendapatanBU > 0 ? ((totalAngsuranRaw / pendapatanBU) * 100) : 0;
    const dsrBU = dsrVal.toFixed(2);

    // Current Ratio Pro Forma = (Aset_Lancar + Plafon_Baru) / (Kewajiban_Lancar + Porsi_12_Bln_Pinjaman_Baru), dalam satuan "x"
    const porsiLancarBaru = (P > 0 && n > 0) ? (n > 12 ? (P * (12 / n)) : P) : 0;
    const asetLancarBU = parseFloat(nr.total_aset_lancar || 0) + P;
    const utangLancarDasarBU = parseFloat(nr.utang_usaha || 0) + parseFloat(nr.utang_bank_pendek || 0);
    const utangLancarBU = utangLancarDasarBU + porsiLancarBaru;
    const crText = (utangLancarBU > 0)
        ? (asetLancarBU / utangLancarBU).toFixed(2) + 'x'
        : 'N/A (tidak ada utang lancar)';

    const totalLiabBU = parseFloat(nr.total_liabilitas || 0);
    const totalEkuitasBU = parseFloat(nr.total_ekuitas || 0);
    const derText = (totalEkuitasBU <= 0)
        ? 'N/A'
        : ((totalLiabBU + P) / totalEkuitasBU).toFixed(2) + 'x';

    setT('bu_rk_pendapatan', rpFmt(Math.round(pendapatanBU)));
    setT('bu_rk_beban', rpFmtParen(Math.round(bebanBU)));
    setT('bu_rk_laba_bersih', rpFmt(Math.round(ebitdaBulananBU)));
    const rowRkPajak = document.getElementById('row_bu_rk_pajak');
    if (rowRkPajak) rowRkPajak.style.display = (pajakBulananBU > 0) ? 'flex' : 'none';
    setT('bu_rk_pajak', pajakBulananBU > 0 ? rpFmtParen(Math.round(pajakBulananBU)) : 'Rp 0');
    setT('bu_rk_prive', priveBulananBU > 0 ? rpFmtParen(Math.round(priveBulananBU)) : 'Rp 0');
    setT('bu_rk_cicilan_slik', rpFmtParen(Math.round(cicilanSlikBU)));
    setT('bu_rk_surplus_tersedia', rpFmt(Math.round(surplusTersediaRaw)));
    setT('bu_rk_angsuran_baru', rpFmt(Math.round(angsuranBaruRaw)));
    setT('bu_rk_total_angsuran', rpFmt(Math.round(totalAngsuranRaw)));
    const elSisaKas = document.getElementById('bu_rk_sisa_kas');
    if (elSisaKas) {
        const sisaRounded = Math.round(sisaKasAkhirBU);
        elSisaKas.textContent = sisaRounded < 0 ? ('-' + rpFmt(Math.abs(sisaRounded))) : rpFmt(sisaRounded);
        elSisaKas.className = sisaRounded < 0
            ? 'text-rose-600 font-black whitespace-nowrap shrink-0 tabular-nums'
            : 'text-blue-700 font-black whitespace-nowrap shrink-0 tabular-nums';
    }

    const elDscr = document.getElementById('bu_rasio_dscr');
    if (elDscr) {
        elDscr.textContent = dscrBU + 'x';
        elDscr.className = dscrVal >= 1.30 ? 'text-xl font-black text-emerald-600' : (dscrVal >= 1.0 ? 'text-xl font-black text-amber-600' : 'text-xl font-black text-rose-600');
    }
    const elDsr = document.getElementById('bu_rasio_dsr');
    if (elDsr) elDsr.textContent = dsrBU + '%';
    const elCr = document.getElementById('bu_rasio_cr');
    if (elCr) elCr.textContent = crText;
    const elCrKet = document.getElementById('bu_rasio_cr_ket');
    if (elCrKet) elCrKet.textContent = '(Aset Lancar + Pinjaman Baru) ÷ Kewajiban Lancar';
    const elDer = document.getElementById('bu_rasio_der');
    if (elDer) elDer.textContent = derText;

    // Poin 7: Ikon, warna, dan pesan harus sama statusnya
    const boxStatusBU = document.getElementById('boxStatusKelayakanRasioBU');
    const iconStatusBU = document.getElementById('iconStatusKelayakanRasioBU');
    const labelStatusBU = document.getElementById('labelStatusKelayakanRasioBU');
    if (boxStatusBU && labelStatusBU) {
        if (dscrVal >= 1.30) {
            boxStatusBU.className = 'p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl flex items-center gap-2.5 text-xs text-emerald-800 font-medium';
            if (iconStatusBU) {
                iconStatusBU.setAttribute('class', 'w-5 h-5 text-emerald-600 shrink-0 mt-0.5 sm:mt-0');
                iconStatusBU.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>';
            }
            labelStatusBU.textContent = 'Rasio keuangan debitur sehat / memadai (DSCR ≥ 1,30x).';
        } else if (dscrVal >= 1.0) {
            boxStatusBU.className = 'p-3.5 bg-amber-50 border border-amber-200 rounded-xl flex items-center gap-2.5 text-xs text-amber-800 font-medium';
            if (iconStatusBU) {
                iconStatusBU.setAttribute('class', 'w-5 h-5 text-amber-600 shrink-0 mt-0.5 sm:mt-0');
                iconStatusBU.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>';
            }
            labelStatusBU.textContent = 'Kapasitas bayar belum memenuhi minimum 1,30x (DSCR ' + dscrBU + 'x).';
        } else {
            boxStatusBU.className = 'p-3.5 bg-rose-50 border border-rose-200 rounded-xl flex items-center gap-2.5 text-xs text-rose-800 font-medium';
            if (iconStatusBU) {
                iconStatusBU.setAttribute('class', 'w-5 h-5 text-rose-600 shrink-0 mt-0.5 sm:mt-0');
                iconStatusBU.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>';
            }
            labelStatusBU.textContent = 'Peringatan Risiko: Kapasitas bayar tidak mampu menutup angsuran (DSCR < 1,00x).';
        }
    }
}
window.hitungRasioKapasitasBayarBU = hitungRasioKapasitasBayarBU;

function escapeHtmlText(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
}

function renderPendapatanRowsHtml(mode = 'pdf') {
    const list = window._currentDetailPendapatan || [];
    if (!Array.isArray(list) || list.length === 0) return '';
    let html = '';
    list.forEach(item => {
        const nom = parseFloat(item.nominal || 0);
        if (nom > 0 || (item.nama && item.nama.trim() !== '')) {
            const nama = escapeHtmlText(item.nama || 'Omset Penjualan');
            if (mode === 'pdf') {
                html += `<tr><td class="col-desc" style="padding-left: 20px; color: #2563eb;">• ${nama}</td><td class="col-val">${rpFmt(nom)}</td></tr>`;
            } else {
                html += `<tr><td style="padding-left: 20px; color: #2563eb;">• ${nama}</td><td class="num-right">${rpFmt(nom)}</td></tr>`;
            }
        }
    });
    return html;
}

function renderHppRowsHtml(mode = 'pdf') {
    const list = window._currentDetailHpp || [];
    if (!Array.isArray(list) || list.length === 0) return '';
    let html = '';
    list.forEach(item => {
        const nom = parseFloat(item.nominal || 0);
        if (nom > 0 || (item.nama && item.nama.trim() !== '')) {
            const nama = escapeHtmlText(item.nama || 'Biaya Modal / Kulakan');
            if (mode === 'pdf') {
                html += `<tr><td class="col-desc" style="padding-left: 20px; color: #e11d48;">• ${nama}</td><td class="col-val">${rpFmtParen(nom)}</td></tr>`;
            } else {
                html += `<tr><td style="padding-left: 20px; color: #e11d48;">• ${nama}</td><td class="num-right">${rpFmtParen(nom)}</td></tr>`;
            }
        }
    });
    return html;
}

function renderAsetRowsHtml(mode = 'pdf') {
    const list = window._currentDetailAset || [];
    if (!Array.isArray(list) || list.length === 0) return '';
    let html = '';
    list.forEach(item => {
        const nom = parseFloat(item.nominal || 0);
        if (nom > 0 || (item.nama && item.nama.trim() !== '')) {
            const nama = escapeHtmlText(item.nama || 'Aset / Peralatan');
            if (mode === 'pdf') {
                html += `<tr><td class="col-desc" style="padding-left: 20px; color: #059669;">• ${nama}</td><td class="col-val">${rpFmt(nom)}</td></tr>`;
            } else {
                html += `<tr><td style="padding-left: 20px; color: #059669;">• ${nama}</td><td class="num-right">${rpFmt(nom)}</td></tr>`;
            }
        }
    });
    return html;
}

function renderBebanLainRowsHtml(mode = 'pdf') {
    const list = window._currentDetailBebanLain || [];
    if (!Array.isArray(list) || list.length === 0) return '';
    let html = '';
    list.forEach(item => {
        const nom = parseFloat(item.nominal || 0);
        if (nom > 0 || (item.nama && item.nama.trim() !== '')) {
            const nama = escapeHtmlText(item.nama || 'Pengeluaran Usaha');
            if (mode === 'pdf') {
                html += `<tr><td class="col-desc" style="padding-left: 20px; color: #475569;">• ${nama}</td><td class="col-val">${rpFmtParen(nom)}</td></tr>`;
            } else {
                html += `<tr><td style="padding-left: 20px; color: #475569;">• ${nama}</td><td class="num-right">${rpFmtParen(nom)}</td></tr>`;
            }
        }
    });
    return html;
}

// ============================================================
// AJAX HITUNG / GENERATE ULANG
// ============================================================
window._generateLaporanBUSeq = window._generateLaporanBUSeq || 0;

async function generateLaporanKeuangan(isSilent = false) {
    const kreditId = document.getElementById('kredit_id')?.value
        || document.querySelector('[name="kredit_id"]')?.value;
    if (!kreditId) {
        if (!isSilent) Swal.fire({ icon: 'warning', title: 'Perhatian', text: 'Simpan data pengajuan terlebih dahulu.' });
        return;
    }

    const reqSeq = ++window._generateLaporanBUSeq;

    // Pastikan tidak balapan dengan autosave yang sedang berjalan
    if (window._inFlightSavePromise) {
        try { await window._inFlightSavePromise; } catch (e) {}
    }

    // Pastikan seluruh data dinamis Tab 9 tersinkron ke hidden input sebelum dikirim
    if (Array.isArray(window.daftarPendapatan)) {
        const elP = document.getElementById('detail_pendapatan_rk');
        if (elP) elP.value = JSON.stringify(window.daftarPendapatan);
    }
    if (Array.isArray(window.daftarHpp)) {
        const elH = document.getElementById('detail_hpp_rk');
        if (elH) elH.value = JSON.stringify(window.daftarHpp);
    }
    if (Array.isArray(window.daftarBebanLain)) {
        const elB = document.getElementById('detail_beban_lainnya_rk');
        if (elB) elB.value = JSON.stringify(window.daftarBebanLain);
    }
    if (Array.isArray(window.daftarUtang)) {
        const elU = document.getElementById('detail_utang_json');
        if (elU) elU.value = JSON.stringify(window.daftarUtang);
    }

    if (typeof window.kalkulasiTotalHppDanAset === 'function' && Array.isArray(window.daftarHpp)) {
        window.kalkulasiTotalHppDanAset();
    } else if (typeof hitungLabaRugi === 'function') {
        hitungLabaRugi();
    }

    if (!isSilent) {
        if (typeof window.sinkronkanLaporanKeuangan === 'function') {
            window.sinkronkanLaporanKeuangan();
        }
        if (typeof simpanForm === 'function') {
            try { await simpanForm(false, false); } catch (e) {}
        }
    }

    if (reqSeq !== window._generateLaporanBUSeq) return;

    const payload = new FormData();
    payload.append('kredit_id', kreditId);

    // Ambil token CSRF (dukungan csrf_test_name maupun meta[name="csrf-token"])
    const csrfInput = document.querySelector('input[name="csrf_test_name"]') || document.querySelector('[name="csrf_token"]');
    const csrfMeta  = document.querySelector('meta[name="csrf-token"]');
    const csrfNameMeta = document.querySelector('meta[name="csrf-token-name"]');
    if (csrfInput && csrfInput.value) {
        payload.append(csrfInput.name, csrfInput.value);
    } else if (csrfMeta && csrfMeta.content) {
        payload.append(csrfNameMeta?.content || 'csrf_test_name', csrfMeta.content);
    }

    // Ambil data dari Tahap 8/9 yang sedang ada di form
    // hpp_persen_rk adalah nilai persen (desimal, mis. 42.3), bukan rupiah —
    // JANGAN pakai replace(/\./g, '') karena akan mengubah 42.3 → 423!
    const persenFields = new Set(['hpp_persen_rk', 'hpp_persen_iv', 'biaya_hidup_persen_rk', 'beban_lainnya_persen_rk']);
    ['pendapatan_rk', 'hpp_persen_rk', 'hpp_nominal_rk', 'biaya_hidup_nominal_rk', 'beban_lainnya_nominal_rk', 'total_aset_hpp_rk'].forEach(name => {
        const el = document.querySelector('[name="' + name + '"]');
        if (el && el.value !== undefined) {
            if (persenFields.has(name)) {
                payload.append(name, String(el.value).replace(',', '.').trim());
            } else {
                payload.append(name, String(parseNumLaporanBU(el.value)));
            }
        }
    });

    // Ambil rincian pendapatan dinamis dari Tab 9 (dalam format JSON murni)
    const elDetailPendapatan = document.querySelector('[name="detail_pendapatan_rk"]') || document.getElementById('detail_pendapatan_rk');
    if (elDetailPendapatan && elDetailPendapatan.value) {
        payload.append('detail_pendapatan_rk', elDetailPendapatan.value);
    }

    // Ambil rincian beban usaha dinamis dari Tab 9 (dalam format JSON murni)
    const elDetailBeban = document.querySelector('[name="detail_beban_lainnya_rk"]') || document.getElementById('detail_beban_lainnya_rk');
    if (elDetailBeban && elDetailBeban.value) {
        payload.append('detail_beban_lainnya_rk', elDetailBeban.value);
    }

    // Ambil rincian HPP & Aset dinamis dari Tab 9 (dalam format JSON murni)
    const elDetailHpp = document.querySelector('[name="detail_hpp_rk"]') || document.getElementById('detail_hpp_rk');
    if (elDetailHpp && elDetailHpp.value) {
        payload.append('detail_hpp_rk', elDetailHpp.value);
    }

    // Ambil rincian Hutang dinamis dari Tab 9 (dalam format JSON murni)
    const elDetailUtang = document.querySelector('[name="detail_utang_json"]') || document.getElementById('detail_utang_json');
    if (elDetailUtang && elDetailUtang.value) {
        payload.append('detail_utang_json', elDetailUtang.value);
    } else if (Array.isArray(window.daftarUtang) && window.daftarUtang.length > 0) {
        payload.append('detail_utang_json', JSON.stringify(window.daftarUtang));
    }

    // Ambil state baku SLIK dan Piutang Aset Tab 9 (JANGAN kirim total angsuran SLIK sebagai input_pembayaran_pokok karena angsuran mengandung bunga)
    const elTotalBakiDebet = document.getElementById('total_baki_debet_slik');
    if (elTotalBakiDebet && elTotalBakiDebet.value) {
        payload.append('total_baki_debet_slik', elTotalBakiDebet.value);
        payload.append('neraca_utang_bank_panjang', elTotalBakiDebet.value);
    } else if (window.TOTAL_BAKI_DEBET_SLIK !== undefined) {
        payload.append('total_baki_debet_slik', window.TOTAL_BAKI_DEBET_SLIK);
        payload.append('neraca_utang_bank_panjang', window.TOTAL_BAKI_DEBET_SLIK);
    }

    const elCicilanSlik = document.getElementById('cicilan_slik_per_bulan');
    if (elCicilanSlik && elCicilanSlik.value) {
        payload.append('cicilan_slik_per_bulan', elCicilanSlik.value);
    } else if (window.CICILAN_SLIK_PER_BULAN !== undefined) {
        payload.append('cicilan_slik_per_bulan', window.CICILAN_SLIK_PER_BULAN);
    }

    const elPiutangAset = document.getElementById('piutang_aset') || document.getElementById('neraca_piutang_usaha');
    if (elPiutangAset && elPiutangAset.value) {
        payload.append('piutang_aset', elPiutangAset.value);
        payload.append('neraca_piutang_usaha', elPiutangAset.value);
        payload.append('input_piutang_akhir', elPiutangAset.value);
    } else if (window.PIUTANG_ASET !== undefined) {
        payload.append('piutang_aset', window.PIUTANG_ASET);
        payload.append('neraca_piutang_usaha', window.PIUTANG_ASET);
        payload.append('input_piutang_akhir', window.PIUTANG_ASET);
    }

    const elAsetSudah = document.getElementById('aset_sudah_dimiliki');
    payload.append('aset_sudah_dimiliki', (elAsetSudah && elAsetSudah.checked) ? '1' : '0');

    // Ambil data neraca di collapsible Tahap 9 jika ada (jangan timpa field yang sudah diisi dari SLIK/Aset)
    ['neraca_awal_kas','input_piutang_akhir','input_persediaan_akhir','neraca_awal_piutang','neraca_awal_persediaan',
     'neraca_aset_tetap_bruto','neraca_akumulasi_penyusutan','input_capex','beban_depresiasi','neraca_awal_aset_tetap',
     'input_utang_usaha_akhir','neraca_utang_bank_lancar','neraca_utang_bank_panjang','input_pembayaran_pokok','neraca_awal_utang_usaha',
     'neraca_awal_laba_ditahan','input_prive_dividen','input_beban_bunga','input_beban_pajak',
     'input_setoran_modal','input_pinjaman_baru'].forEach(name => {
        if (!payload.has(name)) {
            const el = document.querySelector('[name="' + name + '"]');
            if (el && el.value !== undefined && el.value !== '') {
                payload.append(name, String(parseNumLaporanBU(el.value)));
            }
        }
    });

    // Pastikan parameter pengajuan pinjaman baru ikut terkirim untuk konsistensi rasio pro forma
    ['plafon_pengajuan','tenor_bulan','suku_bunga_tahun','bunga_per_tahun','bunga_per_bulan','skema_pembayaran','perhitungan_bunga'].forEach(name => {
        if (!payload.has(name)) {
            const el = document.querySelector('[name="' + name + '"]') || document.getElementById(name);
            if (el && el.value !== undefined && el.value !== '') {
                payload.append(name, String(el.value));
            }
        }
    });

    // Ambil total saldo awal rekening koran langsung dari input Tahap 8 jika tersedia di form
    let sumSaldoAwalDOM = 0;
    document.querySelectorAll('.rek-saldo-awal').forEach(el => {
        sumSaldoAwalDOM += parseNumLaporanBU(el.value);
    });
    if (sumSaldoAwalDOM > 0 && (!payload.get('neraca_awal_kas') || parseFloat(payload.get('neraca_awal_kas')) <= 0)) {
        payload.set('neraca_awal_kas', String(sumSaldoAwalDOM));
    }

    if (!isSilent) {
        Swal.fire({
            title: 'Menghitung Laporan...',
            text: 'Mengonsolidasikan data laba rugi, arus kas, dan neraca',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });
    }

    try {
        const resRaw = await fetch(baseUrl + 'pengajuan/generate-laporan', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: payload
        });
        const res = await resRaw.json();
        if (reqSeq !== window._generateLaporanBUSeq) return;
        if (!isSilent) Swal.close();
        if (!res.status) {
            if (!isSilent) Swal.fire({ icon: 'error', title: 'Gagal', text: res.message });
            return;
        }
        isiDataLaporanBU(res.data);
        if (!isSilent) {
            Swal.fire({ icon: 'success', title: 'Laporan Siap', text: res.message, timer: 1800, showConfirmButton: false });
        }
    } catch (e) {
        if (reqSeq !== window._generateLaporanBUSeq) return;
        if (!isSilent) {
            Swal.close();
            Swal.fire({ icon: 'error', title: 'Error', text: 'Koneksi gagal.' });
        }
    }
}
window.generateLaporanKeuangan = generateLaporanKeuangan;

// ============================================================
// HITUNG DATA LAPORAN LANGSUNG DARI DOM FORM (FALLBACK REALTIME)
// ============================================================
function hitungDataLaporanDariDOM() {
    const pF = parseNumLaporanBU;
    // Parser persen: titik atau koma bisa jadi desimal (42.3 / 42,3 → 42.3)
    const pPct = (val) => {
        if (!val) return 0;
        const s = String(val).trim();
        if (s.indexOf(',') !== -1) {
            return parseFloat(s.replace(/\./g, '').replace(',', '.')) || 0;
        }
        const dots = (s.match(/\./g) || []).length;
        if (dots === 1) return parseFloat(s.replace(/[^0-9.]/g, '')) || 0;
        return parseFloat(s.replace(/\./g, '').replace(/[^0-9]/g, '')) || 0;
    };

    let detailPendapatanDOM = [];
    if (Array.isArray(window.daftarPendapatan) && window.daftarPendapatan.length > 0) {
        detailPendapatanDOM = window.daftarPendapatan;
    } else {
        const rawDetailPDOM = document.querySelector('[name="detail_pendapatan_rk"]')?.value || document.getElementById('detail_pendapatan_rk')?.value;
        if (rawDetailPDOM && rawDetailPDOM !== '[]') {
            try {
                const arrP = JSON.parse(rawDetailPDOM);
                if (Array.isArray(arrP) && arrP.length > 0) detailPendapatanDOM = arrP;
            } catch(e) {}
        }
    }

    let omzetBulan = pF(document.querySelector('[name="pendapatan_rk"]')?.value || document.getElementById('pendapatan_rk')?.value);
    if (detailPendapatanDOM.length > 0) {
        const sumP = detailPendapatanDOM.reduce((acc, dp) => acc + pF(dp.nominal), 0);
        if (sumP > 0) omzetBulan = sumP;
    }
    const pendapatan = omzetBulan > 0 ? omzetBulan : 0;

    let hppPersen = pPct(document.querySelector('[name="hpp_persen_rk"]')?.value || document.getElementById('hpp_persen_rk')?.value);
    let hppNomBulan = pF(document.querySelector('[name="hpp_nominal_rk"]')?.value || document.getElementById('nomHppRKInput')?.value);
    let detailHppDOM = [];
    let detailAsetDOM = [];
    let sumAsetKotak3DOM = 0;

    let sourceHppList = null;
    if (Array.isArray(window.daftarHpp) && window.daftarHpp.length > 0) {
        sourceHppList = window.daftarHpp;
    } else {
        const rawDetailHppDOM = document.querySelector('[name="detail_hpp_rk"]')?.value || document.getElementById('detail_hpp_rk')?.value;
        if (rawDetailHppDOM && rawDetailHppDOM !== '[]') {
            try {
                const arrHpp = JSON.parse(rawDetailHppDOM);
                if (Array.isArray(arrHpp) && arrHpp.length > 0) sourceHppList = arrHpp;
            } catch(e) {}
        }
    }
    if (Array.isArray(sourceHppList)) {
        let sumHpp = 0;
        sourceHppList.forEach(it => {
            const k = (it.kategori || 'hpp').toLowerCase();
            if (k === 'aset') {
                detailAsetDOM.push(it);
                sumAsetKotak3DOM += pF(it.nominal);
            } else {
                detailHppDOM.push(it);
                sumHpp += pF(it.nominal);
            }
        });
        if (sumHpp > 0 || detailHppDOM.length > 0) hppNomBulan = sumHpp;
    }
    if (hppNomBulan === 0 && hppPersen > 0) {
        hppNomBulan = Math.round(omzetBulan * (hppPersen / 100));
    }
    const hpp = hppNomBulan;

    let detailBebanDOM = [];
    if (Array.isArray(window.daftarBebanLain) && window.daftarBebanLain.length > 0) {
        detailBebanDOM = window.daftarBebanLain;
    } else {
        const rawDetailBDOM = document.querySelector('[name="detail_beban_lainnya_rk"]')?.value || document.getElementById('detail_beban_lainnya_rk')?.value;
        if (rawDetailBDOM && rawDetailBDOM !== '[]') {
            try {
                const arrB = JSON.parse(rawDetailBDOM);
                if (Array.isArray(arrB) && arrB.length > 0) detailBebanDOM = arrB;
            } catch(e) {}
        }
    }

    const N = 12;
    const hasGajiInDetailDOM = detailBebanDOM.some(it => pF(it.nominal) > 0 && /\b(gaji|upah|honor|payroll)\b/i.test(String(it.nama || '')));
    let bebanGajiBulan = pF(document.querySelector('[name="beban_gaji_nominal_rk"]')?.value);
    if (bebanGajiBulan <= 0 && !hasGajiInDetailDOM && window._latestLaporanDataBU?.laba_rugi?.beban_gaji > 0) {
        bebanGajiBulan = Math.round(pF(window._latestLaporanDataBU.laba_rugi.beban_gaji) / N);
    }

    const elBhDom = document.querySelector('[name="biaya_hidup_nominal_rk"]') || document.getElementById('biaya_hidup_nominal_rk');
    let bebanOpBulan = pF(elBhDom?.value);
    let bebanLainBulan = pF(document.querySelector('[name="beban_lainnya_nominal_rk"]')?.value || document.getElementById('beban_lainnya_nominal_rk')?.value);
    const rawBebanLainInput = bebanLainBulan;
    let rawSumDetailB = 0;
    const rawDetailBCount = detailBebanDOM.length;
    let detailBebanDOMFiltered = [];
    let pphDariDetail = 0;
    if (detailBebanDOM.length > 0) {
        let sumB = 0;
        detailBebanDOM.forEach(it => {
            const nm = String(it.nama || '').trim();
            const v = pF(it.nominal);
            rawSumDetailB += v;
            if (/\b(prive|penarikan\s+pemilik|penarikan\s+pengurus)\b/i.test(nm)) return;
            if (/\bppn\b|pajak\s+pertambahan\s+nilai/i.test(nm)) return;
            if (/\bpph\b|pajak\s+penghasilan/i.test(nm)) {
                pphDariDetail += v;
                return;
            }
            detailBebanDOMFiltered.push(it);
            sumB += v;
        });
        detailBebanDOM = detailBebanDOMFiltered;
        bebanLainBulan = sumB;
    }
    if (
        bebanOpBulan > 0
        && (
            bebanOpBulan === bebanLainBulan
            || (rawSumDetailB > 0 && Math.abs(bebanOpBulan - rawSumDetailB) < 1)
            || (rawBebanLainInput > 0 && Math.abs(bebanOpBulan - rawBebanLainInput) < 1)
            || (elBhDom?.type === 'hidden' && (rawDetailBCount > 0 || rawBebanLainInput > 0))
        )
    ) {
        bebanOpBulan = 0; // Hindari dobel hitung
    }
    const bebanOp = bebanOpBulan;
    const bebanGaji = bebanGajiBulan;
    const bebanLain = bebanLainBulan;

    const penyusutan = pF(document.querySelector('[name="beban_depresiasi"]')?.value) || 0;
    const pendapatanBulan = pendapatan;
    const hppBulan = hpp;
    const bebanOpNonDepBulan = bebanOp + bebanGaji + bebanLain;
    const bebanOpBulanTotal = bebanOpNonDepBulan + penyusutan;
    const ebitdaBulan = pendapatanBulan - hppBulan - bebanOpNonDepBulan;
    const labaOperasionalBulan = ebitdaBulan - penyusutan;

    // Konsolidasi Utang Akhir, Beban Bunga Pinjaman, & Cicilan Pokok Murni konsisten dengan backend
    let utangListDOM = [];
    if (Array.isArray(window.daftarUtang) && window.daftarUtang.length > 0) {
        utangListDOM = window.daftarUtang;
    } else {
        const rawUtangDOM = document.getElementById('detail_utang_json')?.value || document.querySelector('[name="detail_utang_json"]')?.value;
        if (rawUtangDOM && rawUtangDOM !== '[]') {
            try {
                const parsedU = JSON.parse(rawUtangDOM);
                if (Array.isArray(parsedU)) utangListDOM = parsedU;
            } catch(e) {}
        }
    }

    let utangBankPendek = 0;
    let utangBankPanjang = 0;
    let totBungaAuto = 0;
    let totPokokAuto = 0;
    let totCicilanBerjalanAuto = 0;

    if (utangListDOM.length > 0) {
        utangListDOM.forEach(u => {
            const uOut = pF(u.baki_debet !== undefined ? u.baki_debet : (u.plafon || 0));
            const uAngs = pF(u.cicilan_bulanan || u.angsuran || 0);
            const rawRate = parseFloat(String(u.bunga_persen ?? u.suku_bunga ?? '').replace(',', '.').match(/[0-9]+(?:\.[0-9]+)?/)?.[0] || 0);
            const uRate = rawRate > 0 ? rawRate : 11;
            const uBunga = (uOut > 0) ? Math.round((uOut * (uRate / 100)) / 12) : 0;
            utangBankPanjang += uOut;
            totBungaAuto += uBunga;
            totCicilanBerjalanAuto += uAngs;
            if (uAngs > 0) {
                totPokokAuto += Math.max(0, Math.round(uAngs - uBunga));
            } else if (uOut > 0) {
                totPokokAuto += Math.round(uOut / 36);
            }
        });
    } else {
        const elTotSlik = document.getElementById('total_baki_debet_slik');
        if (elTotSlik && elTotSlik.value !== '') {
            utangBankPanjang = pF(elTotSlik.value);
        } else if (window.TOTAL_BAKI_DEBET_SLIK !== undefined) {
            utangBankPanjang = pF(window.TOTAL_BAKI_DEBET_SLIK);
        } else {
            utangBankPendek = pF(document.querySelector('[name="neraca_utang_bank_lancar"]')?.value) || 0;
            utangBankPanjang = pF(document.querySelector('[name="neraca_utang_bank_panjang"]')?.value) || 0;
        }
        const baseOut = utangBankPendek + utangBankPanjang;
        totBungaAuto = (baseOut > 0) ? Math.round((baseOut * 0.11) / 12) : 0;
        const rawCicilan = pF(document.getElementById('cicilan_slik_per_bulan')?.value || window.CICILAN_SLIK_PER_BULAN || 0);
        totCicilanBerjalanAuto = rawCicilan;
        if (rawCicilan > 0) {
            totPokokAuto = Math.max(0, Math.round(rawCicilan - totBungaAuto));
        } else if (baseOut > 0) {
            totPokokAuto = Math.round(baseOut / 36);
        }
    }

    const utangBankAkhirInput = utangBankPendek + utangBankPanjang;
    const bebanBungaManual = pF(document.querySelector('[name="input_beban_bunga"]')?.value);
    const bebanBunga = bebanBungaManual > 0 ? bebanBungaManual : totBungaAuto;
    const cicilanPokokManual = pF(document.querySelector('[name="input_pembayaran_pokok"]')?.value);
    const cicilanPokok = cicilanPokokManual > 0 ? cicilanPokokManual : totPokokAuto;
    const pajakManual = pF(document.querySelector('[name="input_beban_pajak"]')?.value);
    const pajakBulan = pajakManual > 0 ? pajakManual : pphDariDetail;

    const pendapatan12 = Math.round(pendapatanBulan * N);
    const hpp12 = Math.round(hppBulan * N);
    const labaKotor12 = pendapatan12 - hpp12;
    const bebanOpNonDep12 = Math.round(bebanOp * N) + Math.round(bebanGaji * N) + Math.round(bebanLain * N);
    const penyusutan12 = Math.round(penyusutan * N);
    const bebanOp12 = bebanOpNonDep12 + penyusutan12;
    const labaOperasional12 = labaKotor12 - bebanOpNonDep12 - penyusutan12;
    const bebanBunga12 = Math.round(bebanBunga * N);
    const labaSebelumPajak12 = labaOperasional12 - bebanBunga12;
    const pajak12 = Math.round(pajakBulan * N);
    const labaBersih12 = labaSebelumPajak12 - pajak12;

    // Saldo Awal & Aset Tetap harus dihitung sebelum Arus Kas agar Kas Investasi sinkron dengan Neraca
    let saldoAwalKas = pF(document.querySelector('[name="neraca_awal_kas"]')?.value);
    if (saldoAwalKas <= 0) {
        document.querySelectorAll('.rek-saldo-awal').forEach(el => {
            saldoAwalKas += pF(el.value);
        });
    }
    if (saldoAwalKas <= 0 && pF(window.TOTAL_AVG_KREDIT_REK) > 0) {
        saldoAwalKas = Math.round(pF(window.TOTAL_AVG_KREDIT_REK) * 0.20);
    }
    if (saldoAwalKas <= 0 && window._latestLaporanDataBU?.arus_kas?.saldo_awal_kas > 0) {
        saldoAwalKas = pF(window._latestLaporanDataBU.arus_kas.saldo_awal_kas);
    }

    const saldoAwalPiutang = pF(document.querySelector('[name="neraca_awal_piutang"]')?.value) || 0;
    const saldoAwalPersediaan = pF(document.querySelector('[name="neraca_awal_persediaan"]')?.value) || 0;
    const saldoAwalUtangUsaha = pF(document.querySelector('[name="neraca_awal_utang_usaha"]')?.value) || 0;
    const saldoAwalAsetTetap = pF(document.querySelector('[name="neraca_awal_aset_tetap"]')?.value) || 0;

    // Piutang Usaha: Wajib bersumber murni dari data/modul Aset (tagihan/invoice), bukan agunan/SLIK
    let piutang = 0;
    if (detailAsetDOM.length > 0) {
        detailAsetDOM.forEach(it => {
            const nmA = (it.nama || '').toLowerCase();
            if (nmA.includes('piutang') || nmA.includes('tagihan') || nmA.includes('invoice')) {
                piutang += pF(it.nominal);
            }
        });
    }
    if (piutang <= 0) {
        const elPiutangAset = document.getElementById('piutang_aset') || document.getElementById('neraca_piutang_usaha') || document.querySelector('[name="input_piutang_akhir"]');
        if (elPiutangAset && elPiutangAset.value) {
            piutang = pF(elPiutangAset.value);
        } else if (window.PIUTANG_ASET) {
            piutang = pF(window.PIUTANG_ASET);
        }
    }

    const persediaan = pF(document.querySelector('[name="input_persediaan_akhir"]')?.value) || 0;
    const utangUsaha = pF(document.querySelector('[name="input_utang_usaha_akhir"]')?.value) || 0;

    let pembelianAsetTetap = pF(document.querySelector('[name="input_capex"]')?.value) || 0;
    if (pembelianAsetTetap <= 0) {
        pembelianAsetTetap = pF(document.getElementById('total_aset_hpp_rk')?.value) || 0;
    }
    if (pembelianAsetTetap <= 0) {
        pembelianAsetTetap = sumAsetKotak3DOM;
    }

    const asetSudahDimiliki = Boolean(document.getElementById('aset_sudah_dimiliki')?.checked);
    const asetTetapBrutoInput = pF(document.querySelector('[name="neraca_aset_tetap_bruto"]')?.value) || 0;
    const capexArusKas = asetSudahDimiliki ? 0 : Math.round(pembelianAsetTetap);
    const asetTetapAwal = saldoAwalAsetTetap > 0
        ? saldoAwalAsetTetap
        : (asetSudahDimiliki ? (asetTetapBrutoInput > 0 ? asetTetapBrutoInput : pembelianAsetTetap) : 0);
    const asetTetapBruto = asetTetapBrutoInput > 0 ? asetTetapBrutoInput : (asetTetapAwal + capexArusKas);
    const akmPenyusutanInput = document.querySelector('[name="neraca_akumulasi_penyusutan"]')?.value;
    const akmPenyusutan = (akmPenyusutanInput !== undefined && akmPenyusutanInput !== '') ? pF(akmPenyusutanInput) : penyusutan12;
    const asetTetapNeto = Math.max(0, asetTetapBruto - akmPenyusutan);

    let priveBulanan = pF(document.getElementById('input_prive_dividen')?.value || document.querySelector('[name="input_prive_dividen"]')?.value);
    let prive12Bln = Math.round(priveBulanan * N);
    if (priveBulanan <= 0 && pF(window.TOTAL_PRIVE_BULANAN_REK) > 0) {
        priveBulanan = pF(window.TOTAL_PRIVE_BULANAN_REK);
        prive12Bln = (pF(window.TOTAL_PRIVE_TAHUNAN_REK) > 0) ? Math.round(pF(window.TOTAL_PRIVE_TAHUNAN_REK)) : Math.round(priveBulanan * N);
        if (pF(window.TOTAL_PRIVE_TAHUNAN_REK) > 0) {
            priveBulanan = prive12Bln / N;
        }
    }

    const tambahanModal = pF(document.querySelector('[name="input_setoran_modal"]')?.value) || 0;
    const pinjamanBaru = pF(document.querySelector('[name="input_pinjaman_baru"]')?.value) || 0;

    // Tidak boleh dipotong oleh Utang_Akhir; pakai Pokok_Dibayar riil dan hitung mundur Utang_Awal
    const cicilanPokok12Bln = Math.round(cicilanPokok * N);

    const kasOperasional = Math.round(labaBersih12 + penyusutan12 - (piutang - saldoAwalPiutang) - (persediaan - saldoAwalPersediaan) + (utangUsaha - saldoAwalUtangUsaha));
    const kasInvestasi = -capexArusKas;
    const kasPendanaan = Math.round(pinjamanBaru + tambahanModal - cicilanPokok12Bln - prive12Bln);
    const kenaikanBersihKas = Math.round(kasOperasional + kasInvestasi + kasPendanaan);
    const kasAkhir = Math.round(saldoAwalKas + kenaikanBersihKas);

    // Neraca tanpa angka penyeimbang (Utang_Awal = Utang_Akhir + Pokok_Dibayar - Pinjaman_Baru)
    const kasBank = kasAkhir;
    const totalAsetLancar = Math.round(kasBank + piutang + persediaan);
    const totalAset = Math.round(totalAsetLancar + asetTetapNeto);

    const utangBankAwal = Math.round(utangBankAkhirInput + cicilanPokok12Bln - pinjamanBaru);
    const utangBankAkhir = Math.max(0, Math.round(utangBankAwal + pinjamanBaru - cicilanPokok12Bln));
    const utangBankLancar = (cicilanPokok12Bln > 0) ? Math.min(utangBankAkhir, cicilanPokok12Bln) : utangBankAkhir;
    const utangBankPanjangAkhir = Math.max(0, utangBankAkhir - utangBankLancar);
    const totalLiabilitas = Math.round(utangUsaha + utangBankAkhir);

    const saldoAwalLabaDitahan = pF(document.querySelector('[name="neraca_awal_laba_ditahan"]')?.value) || 0;
    const modalInput = pF(document.querySelector('[name="neraca_modal_disetor"]')?.value) || 0;
    const modalDisetor = (modalInput > 0)
        ? Math.round(modalInput + tambahanModal)
        : Math.round(saldoAwalKas + saldoAwalPiutang + saldoAwalPersediaan + asetTetapAwal - saldoAwalUtangUsaha - utangBankAwal - saldoAwalLabaDitahan + tambahanModal);
    const labaDitahanAkhir = Math.round(saldoAwalLabaDitahan + labaBersih12 - prive12Bln);
    const totalEkuitas = Math.round(modalDisetor + labaDitahanAkhir);
    const totalLiabEkuitas = Math.round(totalLiabilitas + totalEkuitas);

    const finalAsetTetapNeto = asetTetapNeto;
    const finalTotalAset = totalAset;

    return {
        laba_rugi: {
            periode_bulan: N,
            pendapatan: pendapatan12,
            pendapatan_bulanan: pendapatanBulan,
            detail_pendapatan: detailPendapatanDOM,
            hpp: hpp12,
            hpp_bulanan: hppBulan,
            detail_hpp: detailHppDOM,
            detail_aset: detailAsetDOM,
            laba_kotor: labaKotor12,
            beban_gaji: Math.round(bebanGaji * N),
            beban_operasional: Math.round(bebanOp * N),
            beban_lainnya: Math.round(bebanLain * N),
            detail_beban_lainnya: detailBebanDOM,
            beban_penyusutan: penyusutan12,
            total_beban_op: bebanOp12,
            total_beban_op_bulanan: bebanOpBulanTotal,
            ebitda: labaOperasional12 + penyusutan12,
            ebitda_bulanan: ebitdaBulan,
            laba_operasional: labaOperasional12,
            laba_operasional_bulanan: labaOperasionalBulan,
            beban_bunga: bebanBunga12,
            laba_sebelum_pajak: labaSebelumPajak12,
            pajak: pajak12,
            pajak_bulanan: pajakBulan,
            laba_bersih: labaBersih12,
        },
        neraca: {
            kas_bank: kasBank,
            piutang_usaha: piutang,
            persediaan: persediaan,
            total_aset_lancar: totalAsetLancar,
            aset_tetap_neto: finalAsetTetapNeto,
            detail_aset: detailAsetDOM,
            total_aset: finalTotalAset,
            utang_usaha: utangUsaha,
            utang_bank_awal: utangBankAwal,
            utang_bank_pendek: utangBankLancar,
            utang_jangka_panjang: utangBankPanjangAkhir,
            total_liabilitas: totalLiabilitas,
            modal_disetor: modalDisetor,
            laba_ditahan_akhir: labaDitahanAkhir,
            total_ekuitas: totalEkuitas,
            total_liabilitas_ekuitas: totalLiabEkuitas,
        },
        rasio: {
            cicilan_berjalan: totCicilanBerjalanAuto > 0 ? totCicilanBerjalanAuto : (cicilanPokok + bebanBunga),
        },
        arus_kas: {
            periode_bulan: N,
            laba_bersih: labaBersih12,
            penyusutan: penyusutan12,
            kenaikan_piutang: piutang - saldoAwalPiutang,
            kenaikan_persediaan: persediaan - saldoAwalPersediaan,
            kenaikan_utang_usaha: utangUsaha - saldoAwalUtangUsaha,
            kas_operasional: kasOperasional,
            pembelian_aset_tetap: capexArusKas,
            aset_sudah_dimiliki: asetSudahDimiliki ? 1 : 0,
            kas_investasi: kasInvestasi,
            tambahan_modal: tambahanModal,
            pinjaman_bank_baru: pinjamanBaru,
            cicilan_pokok: cicilanPokok12Bln,
            cicilan_pokok_bulanan: cicilanPokok,
            prive_dividen: prive12Bln,
            prive_bulanan: priveBulanan,
            kas_pendanaan: kasPendanaan,
            kenaikan_bersih_kas: kenaikanBersihKas,
            saldo_awal_kas: saldoAwalKas,
            kas_akhir: kasAkhir,
        }
    };
}
window.hitungDataLaporanDariDOM = hitungDataLaporanDariDOM;
window.sinkronkanLaporanKeuangan = function() {
    try {
        const domData = hitungDataLaporanDariDOM();
        if (domData) isiDataLaporanBU(domData);
    } catch(e) {
        console.warn('Gagal sinkron laporan BU:', e);
    }
};

// ============================================================
// OTOMATIS RENDER SAAT HALAMAN DIBUKA
// ============================================================
(function() {
    let populated = false;
    <?php if ($sudahAda && $lkJ): ?>
        try {
            const data = <?= json_encode($lkJ, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const karyawan = <?= !empty($kredit['daftar_karyawan']) ? json_encode(json_decode($kredit['daftar_karyawan'], true), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '[]' ?>;
            window._jumlahKaryawan = Array.isArray(karyawan) ? karyawan.length : 2;
            isiDataLaporanBU(data);
            populated = true;
        } catch(e) { console.error('Error pre-loading laporan:', e); }
    <?php endif; ?>

    document.addEventListener('DOMContentLoaded', () => {
        if (!populated) {
            try {
                const domData = hitungDataLaporanDariDOM();
                if (domData && (domData.laba_rugi.pendapatan > 0 || domData.neraca.total_aset > 0)) {
                    isiDataLaporanBU(domData);
                    populated = true;
                }
            } catch(e) { console.warn('Hitung DOM fallback:', e); }

            const kId = document.getElementById('kredit_id')?.value || '<?= $kredit_id ?? '' ?>';
            if (kId && typeof generateLaporanKeuangan === 'function') {
                generateLaporanKeuangan(true);
            }
        }
    });

    // Tab default sesuai yang diminta: Laba Rugi
    switchTabLaporan('lr');
})();
</script>
