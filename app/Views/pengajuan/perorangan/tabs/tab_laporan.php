<?php
/**
 * Tab 10: Laporan Analisis Keuangan Debitur Perorangan
 * Aturan Perhitungan & Tampilan:
 * 1. Otomatis membedakan Perorangan Tidak Punya Usaha (Gaji/Tanpa HPP) vs Punya Usaha (Wiraswasta/Ada HPP).
 * 2. Olahan arus kas bulanan: Sumber Pendapatan - (Biaya Rutin + HPP jika usaha + Angsuran Utang Berjalan) = Surplus Bulanan.
 * 3. Harta Bersih hanya menghitung aset eligible bebas jaminan (tidak memasukkan nilai agunan/jaminan).
 * 4. Fokus murni analisa keuangan & kelayakan (tanpa simulasi dana pencairan/disbursement).
 */

// =============================================================================
// 1. DATA KREDIT & FASILITAS BARU YANG DIAJUKAN
// =============================================================================
$namaDebiturDisplay = !empty($kredit['nama_debitur']) ? esc($kredit['nama_debitur']) : 'Calon Debitur Perorangan';
$noAppDisplay       = !empty($kredit['nomor_aplikasi']) ? esc($kredit['nomor_aplikasi']) : 'NC-2024-AK8921';
$tahunPeriode       = date('Y');

$plafonBaru         = (float)($kredit['plafon_pengajuan'] ?? 50000000);
$tenorBulanBaru     = (int)($kredit['tenor_bulan'] ?? 12);
if ($tenorBulanBaru <= 0) $tenorBulanBaru = 12;
$bungaTahunPersenAwal = (float)($kredit['bunga_per_tahun'] ?? 0);
$bungaBulanPersen   = ($bungaTahunPersenAwal > 0)
    ? round($bungaTahunPersenAwal / 12, 2)
    : (float)($kredit['bunga_per_bulan'] ?? 1.25);
$rateBulanExact     = ($bungaTahunPersenAwal > 0)
    ? (($bungaTahunPersenAwal / 12) / 100)
    : ($bungaBulanPersen / 100);
$metodeBungaBaru    = strtoupper($kredit['perhitungan_bunga'] ?? 'ANUITAS');
$skemaKreditBaru    = strtolower(($kredit['skema_pembayaran'] ?? '') . ' ' . ($kredit['skema_kredit'] ?? 'installment'));
if (strpos($skemaKreditBaru, 'balloon') !== false) {
    $estimasiAngsuranBaru = ($plafonBaru > 0) ? round($plafonBaru * $rateBulanExact) : 0;
} elseif ($metodeBungaBaru === 'ANUITAS' && $plafonBaru > 0 && $tenorBulanBaru > 0) {
    $estimasiAngsuranBaru = ($rateBulanExact > 0)
        ? round($plafonBaru * ($rateBulanExact / (1 - pow(1 + $rateBulanExact, -$tenorBulanBaru))))
        : round($plafonBaru / $tenorBulanBaru);
} else {
    $angsuranPokokBaru  = ($plafonBaru > 0) ? ($plafonBaru / $tenorBulanBaru) : 0;
    $angsuranBungaBaru  = ($plafonBaru > 0) ? ($plafonBaru * $rateBulanExact) : 0;
    $estimasiAngsuranBaru = round($angsuranPokokBaru + $angsuranBungaBaru);
}

// =============================================================================
// 2. DATA SLIK OJK (Baki Debet & Angsuran Berjalan)
// =============================================================================
$totalOutstandingSlik = 0;
$totalCicilanSlik     = 0;
$rekapSlikFasilitas   = [];
$worstKolektibilitas  = 'Kol 1 (Lancar)';

if (!empty($slik) && is_array($slik)) {
    foreach ($slik as $s) {
        $out  = (float)($s['outstanding'] ?? ($s['baki_debet'] ?? 0));
        $angs = (float)($s['angsuran'] ?? ($s['angsuran_bulanan'] ?? 0));
        $kol  = trim($s['kelancaran'] ?? ($s['kolektibilitas'] ?? 'Kol 1'));
        if ($angs <= 0 && $out > 0) {
            $angs = round(($out / 36) + ($out * 0.0125));
        }
        $totalOutstandingSlik += $out;
        $totalCicilanSlik     += $angs;

        if (!empty($kol) && strpos(strtolower($kol), 'kol 1') === false && strpos(strtolower($kol), 'lancar') === false) {
            $worstKolektibilitas = $kol;
        }

        $rekapSlikFasilitas[] = [
            'bank'        => !empty($s['bank_lembaga']) ? $s['bank_lembaga'] : 'Lembaga Keuangan',
            'jenis'       => !empty($s['jenis_fasilitas']) ? $s['jenis_fasilitas'] : 'Fasilitas Kredit',
            'plafon'      => (float)($s['plafon'] ?? 0),
            'outstanding' => $out,
            'angsuran'    => $angs,
            'kol'         => $kol ?: 'Kol 1',
        ];
    }
}
// Jika tidak ada fasilitas SLIK berjalan, kewajiban SLIK = 0 (jangan tarik angsuran kredit baru)

// =============================================================================
// 3. DETEKSI HPP OPSIONAL & KOMPONEN PEMASUKAN/HPP DARI TAB 9
// =============================================================================
$adaPendapatanLainChecked = !empty($keuangan['ada_bukti_pendapatan_lain_rk']) || (!empty($keuangan['pendapatan_lain_rk']) && (float)$keuangan['pendapatan_lain_rk'] > 0);

// Data Rincian HPP & Belanja Aset Dinamis dari Kotak 2B & Kotak 3 Data Keuangan
$rawDetailHpp = $keuangan['detail_hpp_rk'] ?? '';
$listDetailHpp = [];
$listAsetKotak3 = [];
$totalHppAwal = 0;
$totalAsetKotak3Awal = 0;
if (!empty($rawDetailHpp) && $rawDetailHpp !== '[]') {
    $decHpp = json_decode($rawDetailHpp, true);
    if (is_array($decHpp)) {
        foreach ($decHpp as $item) {
            $kat = strtolower($item['kategori'] ?? 'hpp');
            $nom = (float)($item['nominal'] ?? 0);
            if ($kat === 'aset') {
                $listAsetKotak3[] = [
                    'nama'    => $item['nama'] ?? 'Aset / Inventaris',
                    'nominal' => $nom,
                    'status'  => 'bebas'
                ];
                $totalAsetKotak3Awal += $nom;
            } else {
                $listDetailHpp[] = [
                    'nama'     => $item['nama'] ?? 'Biaya HPP / Modal Kulakan',
                    'nominal'  => $nom,
                    'kategori' => 'hpp'
                ];
                $totalHppAwal += $nom;
            }
        }
    }
}
if ($totalHppAwal <= 0 && !empty($keuangan['hpp_nominal_rk'])) {
    $totalHppAwal = (float)$keuangan['hpp_nominal_rk'];
    if ($totalHppAwal > 0 && empty($listDetailHpp)) {
        $listDetailHpp = [['nama' => 'Biaya Modal / Kulakan (HPP)', 'nominal' => $totalHppAwal, 'kategori' => 'hpp']];
    }
}

$kategoriDebiturAwal = ($totalHppAwal > 0) ? 'usaha' : 'gaji';

// Pemasukan awal
$rawDetailPendapatan = $keuangan['detail_pendapatan_rk'] ?? '';
$listDetailPendapatan = [];
if (!empty($rawDetailPendapatan)) {
    $decP = json_decode($rawDetailPendapatan, true);
    if (is_array($decP) && count($decP) > 0) {
        $listDetailPendapatan = $decP;
    }
}
$totalPemasukanPokokAwal = 0;
if (!empty($listDetailPendapatan)) {
    foreach ($listDetailPendapatan as $p) {
        $totalPemasukanPokokAwal += (float)($p['nominal'] ?? 0);
    }
} else {
    $totalPemasukanPokokAwal = (float)($keuangan['pendapatan_rk'] ?? 0);
    $listDetailPendapatan = [['nama' => ($kategoriDebiturAwal === 'usaha' ? 'Omzet / Pendapatan' : 'Penghasilan / Gaji Pokok'), 'nominal' => $totalPemasukanPokokAwal]];
}
$nomPendapatanLainAwal = $adaPendapatanLainChecked ? (float)($keuangan['pendapatan_lain_rk'] ?? 0) : 0;
$totalPemasukanAwal     = $totalPemasukanPokokAwal + $nomPendapatanLainAwal;

// 3. Beban awal dari Kotak 2A
$rawDetailBeban = $keuangan['detail_beban_lainnya_rk'] ?? '';
$listDetailBeban = [];
if (!empty($rawDetailBeban) && $rawDetailBeban !== '[]') {
    $decB = json_decode($rawDetailBeban, true);
    if (is_array($decB) && count($decB) > 0) {
        $listDetailBeban = $decB;
    }
}
$totalBebanAwal = 0;
if (!empty($listDetailBeban)) {
    foreach ($listDetailBeban as $b) {
        $totalBebanAwal += (float)($b['nominal'] ?? 0);
    }
} else {
    $totalBebanAwal = (float)($keuangan['beban_lainnya_nominal_rk'] ?? ($keuangan['biaya_hidup_nominal_rk'] ?? 0));
    $listDetailBeban = [['nama' => 'Pengeluaran Rutin & Kebutuhan Rumah Tangga', 'nominal' => $totalBebanAwal]];
}
// =============================================================================
// 4. DAFTAR HARTA / ASET DARI DATA KEUANGAN (TIDAK BOLEH DARI NILAI AGUNAN)
// =============================================================================
$rawDetailHarta = $keuangan['detail_harta_json'] ?? '';
$listDetailHarta = [];
if (!empty($rawDetailHarta) && $rawDetailHarta !== '[]') {
    $decH = json_decode($rawDetailHarta, true);
    if (is_array($decH)) {
        if (isset($decH['daftar_harta']) && is_array($decH['daftar_harta'])) {
            $listDetailHarta = $decH['daftar_harta'];
        } elseif (isset($decH[0]['nama'])) {
            $listDetailHarta = $decH;
        }
    }
}

// Prioritas utama: jika ada aset dari Kotak 3 (Belanja / Pembelian Aset)
if (!empty($listAsetKotak3)) {
    $listDetailHarta = $listAsetKotak3;
} else {
    // Filter listDetailHarta agar hanya mengambil yang nominal > 0
    $listDetailHarta = array_values(array_filter($listDetailHarta, function($item) {
        return (float)($item['nominal'] ?? 0) > 0;
    }));
}

// Tambahkan saldo tabungan jika > 0 dan belum ada di list
$tabunganDb = (float)($keuangan['harta_tabungan'] ?? 0);
if ($tabunganDb > 0 && empty($listDetailHarta)) {
    $listDetailHarta[] = ['nama' => 'Tabungan Bank / Kas', 'nominal' => $tabunganDb, 'status' => 'bebas'];
}

$totalHartaBrutoAwal = 0;
$asetTerikatAwal     = 0;
foreach ($listDetailHarta as $h) {
    $nomH = (float)($h['nominal'] ?? 0);
    $totalHartaBrutoAwal += $nomH;
    if (($h['status'] ?? 'bebas') === 'terikat') {
        $asetTerikatAwal += $nomH;
    }
}
$totalHartaEligibleAwal = max(0, $totalHartaBrutoAwal - $asetTerikatAwal);

// =============================================================================
// 5. DAFTAR UTANG LUAR DARI DATA KEUANGAN & SLIK OJK
// =============================================================================
$listDetailUtang = [];
$rawDetailUtang = $keuangan['detail_utang_json'] ?? '';
if (!empty($rawDetailUtang) && $rawDetailUtang !== '[]') {
    $decU = json_decode($rawDetailUtang, true);
    if (is_array($decU) && count($decU) > 0) {
        $listDetailUtang = $decU;
    }
}
if (empty($listDetailUtang) && !empty($rawDetailHarta)) {
    $decH = json_decode($rawDetailHarta, true);
    if (is_array($decH) && isset($decH['daftar_utang']) && is_array($decH['daftar_utang'])) {
        $listDetailUtang = $decH['daftar_utang'];
    }
}
if (empty($listDetailUtang)) {
    $utangDagangDb = (float)($keuangan['neraca_utang_usaha'] ?? 0);
    if ($utangDagangDb > 0) {
        $listDetailUtang = [
            ['nama' => 'Utang Dagang / Supplier', 'nominal' => $utangDagangDb, 'angsuran' => 0]
        ];
    }
}

$subtotalUtangDinamisAwal = 0;
$subtotalAngsuranDinamisAwal = 0;
$hasSlikInUtangAwal = false;
foreach ($listDetailUtang as $u) {
    if (!empty($u['is_slik'])) {
        $hasSlikInUtangAwal = true;
    }
    $subtotalUtangDinamisAwal    += (float)($u['baki_debet'] ?? ($u['plafon'] ?? ($u['nominal'] ?? 0)));
    $subtotalAngsuranDinamisAwal += (float)($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
}

$totalUtangLuarAwal        = $hasSlikInUtangAwal ? $subtotalUtangDinamisAwal : ($subtotalUtangDinamisAwal + $totalOutstandingSlik);
$totalAngsuranBerjalanAwal  = $hasSlikInUtangAwal ? $subtotalAngsuranDinamisAwal : ($subtotalAngsuranDinamisAwal + $totalCicilanSlik);
$totalAngsuranGabunganAwal  = $totalAngsuranBerjalanAwal + $estimasiAngsuranBaru;

$totalPengeluaranAwal = $totalBebanAwal + $totalHppAwal + $totalAngsuranBerjalanAwal;
$surplusBulananAwal = $totalPemasukanAwal - $totalPengeluaranAwal;

// =============================================================================
// 6. KEKAYAAN BERSIH & RASIO KEUANGAN
// =============================================================================
$kekayaanBersihAwal = $totalHartaEligibleAwal - $totalUtangLuarAwal;
// DSCR = Surplus Bersih / Angsuran Baru yang Diajukan (Standar OJK & Perbankan: Min 1.30x)
$dscrAwal = ($estimasiAngsuranBaru > 0) ? round($surplusBulananAwal / $estimasiAngsuranBaru, 2) : 0;
$dsrAwal  = ($totalPemasukanAwal > 0) ? round(($totalAngsuranGabunganAwal / $totalPemasukanAwal) * 100, 1) : 0;
$darAwal  = ($totalHartaEligibleAwal > 0) ? round(($totalUtangLuarAwal / $totalHartaEligibleAwal) * 100, 1) : 0;
$derAwal  = ($kekayaanBersihAwal > 0) ? round($totalUtangLuarAwal / $kekayaanBersihAwal, 2) : 0;
?>

<div id="tab-laporan" class="tab-panel bg-white rounded-2xl sm:rounded-3xl border border-slate-200 p-3.5 sm:p-8 shadow-xs space-y-5 sm:space-y-7">
    
    <!-- =========================================================================
         HEADER SECTION & AKSI SINKRONISASI
    ========================================================================== -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3.5 sm:gap-4 pb-4 sm:pb-5 border-b border-slate-200">
        <div class="flex items-start sm:items-center gap-3 min-w-0">
            <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-bold flex items-center justify-center text-xs shadow-xs shrink-0">
                10
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h3 class="text-xs sm:text-sm font-bold text-slate-900 tracking-wider uppercase leading-snug">LAPORAN ANALISIS KEUANGAN DEBITUR PERORANGAN</h3>
                    <span id="badgeKategoriAktif" class="px-2.5 py-0.5 rounded-md text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200 whitespace-nowrap">
                        <?= $kategoriDebiturAwal === 'usaha' ? 'Format Usaha (Wiraswasta)' : 'Format Penghasilan Tetap (Gaji)' ?>
                    </span>
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Olahan sumber pendapatan dikurangi biaya bulanan &amp; angsuran berjalan yang terhubung otomatis dengan Tab 9</p>
            </div>
        </div>
        
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto shrink-0">
            <button type="button" onclick="sinkronkanLaporanKeuangan()" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-xl transition cursor-pointer whitespace-nowrap" title="Perbarui data langsung dari Tab 9">
                <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                <span>Sinkron Data</span>
            </button>
            <button type="button" onclick="bukaModalPreviewLaporan()" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-2xs transition cursor-pointer whitespace-nowrap">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <span>Unduh / Cetak Laporan</span>
            </button>
        </div>
    </div>

    <!-- =========================================================================
         TOP EXECUTIVE SUMMARY: 4 KARTU METRIK UTAMA
    ========================================================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <!-- 1. Total Pemasukan Bulanan -->
        <div class="p-3.5 sm:p-4 bg-white rounded-xl border border-slate-200 flex flex-col justify-between min-w-0">
            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider" id="label_kpi_pemasukan">
                <?= $kategoriDebiturAwal === 'usaha' ? 'TOTAL OMZET & PEMASUKAN' : 'TOTAL GAJI & PENGHASILAN' ?>
            </span>
            <span id="metric_lap_pemasukan" class="text-base sm:text-lg font-bold text-slate-900 tracking-tight tabular-nums block mt-1">
                Rp <?= number_format($totalPemasukanAwal, 0, ',', '.') ?>
            </span>
            <span class="text-[11px] text-slate-500 font-normal mt-1 block" id="sub_kpi_pemasukan">
                <?= $kategoriDebiturAwal === 'usaha' ? 'Omzet pokok + pendapatan sampingan' : 'Gaji pokok + tunjangan tetap' ?>
            </span>
        </div>

        <!-- 2. Total Pengeluaran / Biaya Bulanan -->
        <div class="p-4 bg-white rounded-xl border border-slate-200 flex flex-col justify-between">
            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider" id="label_kpi_beban">
                <?= $kategoriDebiturAwal === 'usaha' ? 'TOTAL BIAYA & ANGSURAN' : 'TOTAL BIAYA HIDUP & CICILAN' ?>
            </span>
            <span id="metric_lap_beban" class="text-base sm:text-lg font-bold text-rose-700 tracking-tight tabular-nums block mt-1">
                Rp <?= number_format($totalPengeluaranAwal, 0, ',', '.') ?>
            </span>
            <span class="text-[11px] text-slate-500 font-normal mt-1 block" id="sub_kpi_beban">
                <?= $kategoriDebiturAwal === 'usaha' ? 'Beban usaha, HPP &amp; cicilan berjalan' : 'Biaya hidup rutin &amp; cicilan berjalan' ?>
            </span>
        </div>

        <!-- 3. Sisa Penghasilan / Surplus Bulanan -->
        <div class="p-4 bg-slate-50 rounded-xl border border-slate-300 flex flex-col justify-between">
            <span class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">SURPLUS BULANAN (BERSIH)</span>
            <span id="metric_lap_surplus" class="text-base sm:text-lg font-bold text-emerald-700 tracking-tight tabular-nums block mt-1">
                Rp <?= number_format($surplusBulananAwal, 0, ',', '.') ?>
            </span>
            <span class="text-[11px] text-slate-500 font-normal mt-1 block">Kapasitas bayar angsuran baru</span>
        </div>

        <!-- 4. Kekayaan Bersih / Harta Bersih -->
        <div class="p-4 bg-white rounded-xl border border-slate-200 flex flex-col justify-between">
            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">KEKAYAAN BERSIH (NET WORTH)</span>
            <span id="metric_lap_net_worth" class="text-base sm:text-lg font-bold text-slate-900 tracking-tight tabular-nums block mt-1">
                Rp <?= number_format($kekayaanBersihAwal, 0, ',', '.') ?>
            </span>
            <span class="text-[11px] text-slate-500 font-normal mt-1 block">Harta eligible dikurangi seluruh utang</span>
        </div>
    </div>

    <!-- =========================================================================
         BAGIAN 1: LAPORAN PENDAPATAN & BIAYA BULANAN (SINKRON PENUH DARI TAB 9)
    ========================================================================== -->
    <div class="p-3.5 sm:p-6 bg-white rounded-2xl border border-slate-200 space-y-4 sm:space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-3 border-b border-slate-200">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                    1
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wide leading-snug" id="title_bagian_1">
                        <?= $kategoriDebiturAwal === 'usaha' ? 'LAPORAN PENDAPATAN & BIAYA USAHA (WIRASWASTA)' : 'LAPORAN PENGHASILAN & BIAYA HIDUP (BERPENGHASILAN TETAP)' ?>
                    </h4>
                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">Olahan sumber pendapatan bulanan dikurangi biaya hidup/operasional dan angsuran berjalan</p>
                </div>
            </div>
            <span class="self-start sm:self-auto px-2.5 py-1 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 whitespace-nowrap shrink-0">
                Sumber: Tab 9 &amp; SLIK
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
            <!-- Kolom Pemasukan -->
            <div class="space-y-2.5 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-800 uppercase tracking-wider min-w-0" id="label_col_pemasukan">
                        <?= $kategoriDebiturAwal === 'usaha' ? 'Rincian Penjualan / Omzet' : 'Rincian Penghasilan / Gaji' ?>
                    </span>
                    <span class="text-xs font-bold text-slate-900 tabular-nums whitespace-nowrap shrink-0" id="lap_badge_tot_pemasukan">Rp <?= number_format($totalPemasukanAwal, 0, ',', '.') ?></span>
                </div>
                <div class="border border-slate-200 rounded-xl overflow-x-auto bg-white">
                    <table class="w-full min-w-[300px] text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px] tracking-wider">
                                <th class="py-2.5 px-2.5 sm:px-3">Komponen Pendapatan</th>
                                <th class="py-2.5 px-2.5 sm:px-3 text-right whitespace-nowrap">Nominal (Rp/Bulan)</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_lap_pemasukan" class="divide-y divide-slate-100">
                            <!-- Diisi dinamis oleh sinkronkanLaporanKeuangan() -->
                            <?php foreach ($listDetailPendapatan as $p): ?>
                                <tr>
                                    <td class="py-2.5 px-2.5 sm:px-3 font-medium text-slate-800"><?= esc($p['nama'] ?: 'Pendapatan Pokok') ?></td>
                                    <td class="py-2.5 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">Rp <?= number_format((float)($p['nominal'] ?? 0), 0, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($nomPendapatanLainAwal > 0): ?>
                            <tr>
                                <td class="py-2.5 px-2.5 sm:px-3 font-medium text-slate-800">Pendapatan Sampingan / Lainnya</td>
                                <td class="py-2.5 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">Rp <?= number_format($nomPendapatanLainAwal, 0, ',', '.') ?></td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100/80 font-bold border-t border-slate-300 text-slate-900">
                                <td class="py-2.5 px-2.5 sm:px-3">TOTAL PEMASUKAN</td>
                                <td class="py-2.5 px-2.5 sm:px-3 text-right text-slate-900 font-bold text-sm tabular-nums whitespace-nowrap" id="lap_tfoot_tot_pemasukan">Rp <?= number_format($totalPemasukanAwal, 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Kolom Pengeluaran / Biaya Bulanan -->
            <div class="space-y-2.5 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-800 uppercase tracking-wider min-w-0" id="label_col_beban">
                        <?= $kategoriDebiturAwal === 'usaha' ? 'Rincian Beban Usaha, HPP & Cicilan' : 'Rincian Biaya Hidup & Cicilan' ?>
                    </span>
                    <span class="text-xs font-bold text-rose-700 tabular-nums whitespace-nowrap shrink-0" id="lap_badge_tot_beban">Rp <?= number_format($totalPengeluaranAwal, 0, ',', '.') ?></span>
                </div>
                <div class="border border-slate-200 rounded-xl overflow-x-auto bg-white">
                    <table class="w-full min-w-[300px] text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px] tracking-wider">
                                <th class="py-2.5 px-2.5 sm:px-3">Komponen Biaya / Pengeluaran</th>
                                <th class="py-2.5 px-2.5 sm:px-3 text-right whitespace-nowrap">Nominal (Rp/Bulan)</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_lap_beban" class="divide-y divide-slate-100">
                            <!-- Diisi dinamis oleh sinkronkanLaporanKeuangan() -->
                            <?php foreach ($listDetailBeban as $b): ?>
                                <tr>
                                    <td class="py-2.5 px-3 font-medium text-slate-800"><?= esc($b['nama'] ?: 'Pengeluaran Rutin') ?></td>
                                    <td class="py-2.5 px-3 text-right font-semibold text-slate-900 tabular-nums">Rp <?= number_format((float)($b['nominal'] ?? 0), 0, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!empty($listDetailHpp)): ?>
                                <tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600 border-t border-b border-slate-200">
                                    <td colspan="2" class="py-1.5 px-3 tracking-wider">Biaya Modal / Kulakan (HPP)</td>
                                </tr>
                                <?php foreach ($listDetailHpp as $hpp): ?>
                                    <tr>
                                        <td class="py-2 px-3 font-medium text-slate-700 pl-5"><?= esc($hpp['nama'] ?: 'HPP / Kulakan') ?></td>
                                        <td class="py-2 px-3 text-right font-semibold text-slate-900 tabular-nums">Rp <?= number_format((float)($hpp['nominal'] ?? 0), 0, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($totalAngsuranBerjalanAwal > 0): ?>
                                <tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600 border-t border-b border-slate-200">
                                    <td colspan="2" class="py-1.5 px-3 tracking-wider">Angsuran Utang Berjalan (SLIK &amp; Luar)</td>
                                </tr>
                                <?php foreach ($listDetailUtang as $u): ?>
                                    <?php $cNom = (float)($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0)); ?>
                                    <?php if ($cNom > 0): ?>
                                        <tr>
                                            <td class="py-2 px-3 font-medium text-slate-700 pl-5">Cicilan <?= esc($u['nama'] ?: 'Pinjaman') ?></td>
                                            <td class="py-2 px-3 text-right font-semibold text-slate-900 tabular-nums">Rp <?= number_format($cNom, 0, ',', '.') ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if (!$hasSlikInUtangAwal && !empty($rekapSlikFasilitas)): ?>
                                    <?php foreach ($rekapSlikFasilitas as $s): ?>
                                        <?php if ((float)($s['angsuran'] ?? 0) > 0): ?>
                                            <tr>
                                                <td class="py-2 px-3 font-medium text-slate-700 pl-5">Cicilan <?= esc($s['bank']) ?> - <?= esc($s['jenis']) ?></td>
                                                <td class="py-2 px-3 text-right font-semibold text-slate-900 tabular-nums">Rp <?= number_format((float)$s['angsuran'], 0, ',', '.') ?></td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100/80 font-bold border-t border-slate-300 text-slate-900">
                                <td class="py-2.5 px-2.5 sm:px-3">TOTAL PENGELUARAN</td>
                                <td class="py-2.5 px-2.5 sm:px-3 text-right text-rose-700 font-bold text-sm tabular-nums whitespace-nowrap" id="lap_tfoot_tot_beban">Rp <?= number_format($totalPengeluaranAwal, 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Bar Surplus / Sisa Penghasilan Bersih Bulanan -->
        <div class="p-3.5 sm:p-4 bg-slate-50 border border-slate-300 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-3">
            <div class="min-w-0">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">SISA PENGHASILAN BERSIH / SURPLUS BULANAN</div>
                <div class="text-xs font-semibold text-slate-800 leading-snug">Total Pemasukan dikurangi Biaya Bulanan, HPP (jika usaha) &amp; Angsuran Utang Berjalan</div>
            </div>
            <div class="text-left sm:text-right shrink-0">
                <span id="lap_surplus_nominal" class="text-lg sm:text-xl font-bold text-emerald-700 tracking-tight tabular-nums whitespace-nowrap">
                    Rp <?= number_format($surplusBulananAwal, 0, ',', '.') ?>
                </span>
                <span class="text-[11px] text-slate-500 block">per bulan</span>
            </div>
        </div>
    </div>

    <!-- =========================================================================
         BAGIAN 2: DAFTAR HARTA (ASET) - BEBAS JAMINAN vs TERIKAT JAMINAN
    ========================================================================== -->
    <div class="p-3.5 sm:p-6 bg-white rounded-2xl border border-slate-200 space-y-4 sm:space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 pb-3 border-b border-slate-200">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                    2
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wide leading-snug">DAFTAR HARTA / ASET PEMOHON</h4>
                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">Daftar harta dari Data Keuangan (Agunan jaminan pihak ketiga tidak dimasukkan)</p>
                </div>
            </div>
            <div class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-[10px] text-slate-600 font-medium max-w-full sm:max-w-md">
                <strong>Aturan Harta Bersih:</strong> Aset yang berstatus terikat jaminan otomatis dikecualikan dari Harta Eligible.
            </div>
        </div>

        <div class="border border-slate-200 rounded-xl overflow-x-auto bg-white">
            <table class="w-full min-w-[460px] text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px] tracking-wider">
                        <th class="py-2.5 sm:py-3 px-2.5 sm:px-4 w-10 sm:w-12 text-center">No</th>
                        <th class="py-2.5 sm:py-3 px-2.5 sm:px-4">Nama Harta / Aset</th>
                        <th class="py-2.5 sm:py-3 px-2.5 sm:px-4 text-center whitespace-nowrap">Status Kepemilikan</th>
                        <th class="py-2.5 sm:py-3 px-2.5 sm:px-4 text-right whitespace-nowrap">Nilai Pasar / Aset (Rp)</th>
                    </tr>
                </thead>
                <tbody id="tbody_lap_harta" class="divide-y divide-slate-100">
                    <!-- Diisi dinamis oleh sinkronkanLaporanKeuangan() -->
                    <?php if (empty($listDetailHarta)): ?>
                        <tr id="row_lap_harta_empty">
                            <td colspan="4" class="py-4 px-4 text-center text-slate-400 italic text-xs">
                                Belum ada rincian aset. Tambahkan aset pada Kotak 3 (Aset) di Tab Data Keuangan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $noH = 1; foreach ($listDetailHarta as $h): ?>
                            <?php 
                                $isTerikat = (($h['status'] ?? 'bebas') === 'terikat');
                                $nomH = (float)($h['nominal'] ?? 0);
                            ?>
                            <tr class="<?= $isTerikat ? 'bg-slate-50/70 text-slate-500' : '' ?>">
                                <td class="py-2.5 px-4 text-center font-semibold text-slate-500"><?= $noH++ ?></td>
                                <td class="py-2.5 px-4 font-medium text-slate-800">
                                    <?= esc($h['nama'] ?: 'Aset') ?>
                                    <?php if ($isTerikat): ?>
                                        <span class="ml-1.5 px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-200 text-slate-700">Dijaminkan / Terikat</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 px-4 text-center font-semibold">
                                    <?php if ($isTerikat): ?>
                                        <span class="text-slate-500">Terikat Jaminan</span>
                                    <?php else: ?>
                                        <span class="text-slate-800">Bebas Jaminan (Eligible)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 px-4 text-right font-semibold tabular-nums <?= $isTerikat ? 'text-slate-500' : 'text-slate-900' ?>">
                                    Rp <?= number_format($nomH, 0, ',', '.') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Rekapitulasi Posisi Harta -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 bg-slate-50 rounded-xl border border-slate-200 text-xs">
            <div>
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Total Harta Bruto:</span>
                <span id="lap_tot_harta_bruto" class="text-xs sm:text-sm font-bold text-slate-900 tabular-nums">Rp <?= number_format($totalHartaBrutoAwal, 0, ',', '.') ?></span>
            </div>
            <div>
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">(-) Aset Terikat Jaminan:</span>
                <span id="lap_tot_aset_terikat" class="text-xs sm:text-sm font-bold text-slate-600 tabular-nums">(Rp <?= number_format($asetTerikatAwal, 0, ',', '.') ?>)</span>
            </div>
            <div class="sm:text-right">
                <span class="text-[10px] font-bold text-slate-600 uppercase tracking-wider block">= TOTAL HARTA BERSIH ELIGIBLE:</span>
                <span id="lap_tot_harta_eligible" class="text-sm sm:text-base font-bold text-slate-900 tabular-nums">Rp <?= number_format($totalHartaEligibleAwal, 0, ',', '.') ?></span>
            </div>
        </div>
    </div>

    <!-- =========================================================================
         BAGIAN 3: DAFTAR UTANG LUAR & TAMBAHAN UTANG BARU
    ========================================================================== -->
    <div class="p-3.5 sm:p-6 bg-white rounded-2xl border border-slate-200 space-y-4 sm:space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-3 border-b border-slate-200">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                    3
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wide leading-snug">DAFTAR UTANG BERJALAN &amp; TAMBAHAN KREDIT BARU</h4>
                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">Kewajiban utang berjalan (Data Keuangan + SLIK OJK) dan estimasi angsuran fasilitas baru yang diajukan</p>
                </div>
            </div>
            <span class="self-start sm:self-auto px-2.5 py-1 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 whitespace-nowrap shrink-0">
                Integrasi SLIK OJK
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">
            <!-- A. Tabel Utang Luar Berjalan -->
            <div class="space-y-2.5 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-800 uppercase tracking-wider min-w-0">A. Utang Berjalan (Tab 9 &amp; SLIK)</span>
                    <span id="lap_badge_tot_utang_luar" class="text-xs font-bold text-slate-900 tabular-nums whitespace-nowrap shrink-0">Rp <?= number_format($totalUtangLuarAwal, 0, ',', '.') ?></span>
                </div>
                <div class="border border-slate-200 rounded-xl overflow-x-auto bg-white">
                    <table class="w-full min-w-[400px] text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px] tracking-wider">
                                <th class="py-2.5 px-2.5 sm:px-3">Nama Kreditur / Fasilitas</th>
                                <th class="py-2.5 px-2.5 sm:px-3 text-right whitespace-nowrap">Baki Debet (Pokok)</th>
                                <th class="py-2.5 px-2.5 sm:px-3 text-right whitespace-nowrap">Angsuran/Bln</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_lap_utang_luar" class="divide-y divide-slate-100">
                            <!-- Diisi dinamis oleh sinkronkanLaporanKeuangan() -->
                            <?php foreach ($listDetailUtang as $u): ?>
                                <?php
                                    $uPokok = (float)($u['baki_debet'] ?? ($u['plafon'] ?? ($u['nominal'] ?? 0)));
                                    $uAngs  = (float)($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
                                ?>
                                <tr>
                                    <td class="py-2 px-2.5 sm:px-3 font-medium text-slate-800"><?= esc($u['nama'] ?: 'Utang Lainnya') ?></td>
                                    <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-slate-800 tabular-nums whitespace-nowrap">Rp <?= number_format($uPokok, 0, ',', '.') ?></td>
                                    <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-rose-700 tabular-nums whitespace-nowrap">Rp <?= number_format($uAngs, 0, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$hasSlikInUtangAwal && !empty($rekapSlikFasilitas)): ?>
                                <?php foreach ($rekapSlikFasilitas as $s): ?>
                                    <tr class="bg-slate-50/50">
                                        <td class="py-2 px-2.5 sm:px-3 font-medium text-slate-700">
                                            <?= esc($s['bank']) ?> - <?= esc($s['jenis']) ?>
                                            <span class="block text-[9px] text-slate-400 font-mono"><?= esc($s['kol']) ?></span>
                                        </td>
                                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-slate-800 tabular-nums whitespace-nowrap">Rp <?= number_format((float)($s['outstanding'] ?? 0), 0, ',', '.') ?></td>
                                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-rose-700 tabular-nums whitespace-nowrap">Rp <?= number_format((float)($s['angsuran'] ?? 0), 0, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100/80 font-bold border-t border-slate-300 text-slate-900">
                                <td class="py-2.5 px-2.5 sm:px-3">SUBTOTAL UTANG BERJALAN</td>
                                <td class="py-2.5 px-2.5 sm:px-3 text-right text-slate-900 font-bold tabular-nums whitespace-nowrap" id="lap_tfoot_sub_utang_luar">Rp <?= number_format($totalUtangLuarAwal, 0, ',', '.') ?></td>
                                <td class="py-2.5 px-2.5 sm:px-3 text-right text-rose-700 font-bold text-xs tabular-nums whitespace-nowrap" id="lap_tfoot_sub_angs_luar">Rp <?= number_format($totalAngsuranBerjalanAwal, 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- B. Kartu Fasilitas Kredit Baru yang Diajukan -->
            <div class="space-y-3 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-800 uppercase tracking-wider min-w-0">B. Permohonan Kredit Baru</span>
                    <span class="text-[11px] font-semibold text-slate-500 whitespace-nowrap shrink-0">Parameter Tab 1</span>
                </div>
                <div class="p-3.5 sm:p-4 bg-white rounded-xl border border-slate-200 space-y-3 sm:space-y-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-1.5 border-b border-slate-100 pb-3">
                        <span class="text-xs font-semibold text-slate-600">Plafon Pinjaman Diajukan:</span>
                        <span id="lap_baru_plafon" class="text-sm font-bold text-slate-900 tabular-nums whitespace-nowrap">Rp <?= number_format($plafonBaru, 0, ',', '.') ?></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5 sm:gap-3 text-xs">
                        <div class="p-2.5 bg-slate-50 rounded-lg border border-slate-200 min-w-0">
                            <span class="text-[10px] text-slate-500 font-bold uppercase block mb-0.5">Jangka Waktu:</span>
                            <span id="lap_baru_tenor" class="font-bold text-slate-900 whitespace-nowrap"><?= $tenorBulanBaru ?> Bulan</span>
                        </div>
                        <div class="p-2.5 bg-slate-50 rounded-lg border border-slate-200 min-w-0">
                            <span class="text-[10px] text-slate-500 font-bold uppercase block mb-0.5">Suku Bunga:</span>
                            <span id="lap_baru_bunga" class="font-bold text-slate-900 whitespace-nowrap"><?= $bungaBulanPersen ?>% / Bulan</span>
                        </div>
                    </div>
                    <div class="p-3 bg-slate-100 border border-slate-200 rounded-lg flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-2">
                        <div class="min-w-0">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-600 block">Estimasi Angsuran Baru:</span>
                            <span class="text-[11px] text-slate-500">Pokok + Bunga per bulan</span>
                        </div>
                        <span id="lap_baru_angs_nom" class="text-sm sm:text-base font-bold text-slate-900 tabular-nums whitespace-nowrap shrink-0">Rp <?= number_format($estimasiAngsuranBaru, 0, ',', '.') ?></span>
                    </div>
                </div>

                <!-- Total Kewajiban Angsuran Gabungan -->
                <div class="p-3.5 sm:p-4 bg-slate-50 border border-slate-300 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">TOTAL KEWAJIBAN ANGSURAN GABUNGAN</div>
                        <div class="text-xs font-medium text-slate-600 leading-snug">Angsuran Berjalan + Angsuran Kredit Baru</div>
                    </div>
                    <div class="text-left sm:text-right shrink-0">
                        <span id="lap_tot_angs_gabungan" class="text-base sm:text-lg font-bold text-slate-900 tracking-tight tabular-nums whitespace-nowrap">
                            Rp <?= number_format($totalAngsuranGabunganAwal, 0, ',', '.') ?>
                        </span>
                        <span class="text-[10px] text-slate-500 block">per bulan</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- =========================================================================
         BAGIAN 4: REKAPITULASI KEKAYAAN BERSIH & RASIO-RASIO KEUANGAN RELEVAN
    ========================================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
        <!-- Kalkulasi Kekayaan Bersih (Harta Bersih) -->
        <div class="p-3.5 sm:p-6 bg-white rounded-2xl border border-slate-200 flex flex-col justify-between min-w-0">
            <div class="space-y-4">
                <div class="flex items-start sm:items-center gap-2.5 pb-3 border-b border-slate-200">
                    <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                        4
                    </div>
                    <div class="min-w-0">
                        <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wide leading-snug">POSISI KEKAYAAN BERSIH (NET WORTH)</h4>
                        <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">Total Harta Bersih Eligible dikurangi Total Seluruh Utang Berjalan</p>
                    </div>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div class="flex flex-wrap justify-between items-center gap-2 p-3 bg-slate-50/70 border border-slate-200 rounded-xl">
                        <span class="font-medium text-slate-700 min-w-0">Total Harta Bersih Eligible (Aset Bebas):</span>
                        <span id="rekap_lap_harta_eligible" class="font-bold text-slate-900 text-sm tabular-nums whitespace-nowrap shrink-0">Rp <?= number_format($totalHartaEligibleAwal, 0, ',', '.') ?></span>
                    </div>
                    <div class="flex flex-wrap justify-between items-center gap-2 p-3 bg-slate-50/70 border border-slate-200 rounded-xl">
                        <span class="font-medium text-slate-700 min-w-0">(-) Total Seluruh Utang Berjalan:</span>
                        <span id="rekap_lap_utang_luar" class="font-bold text-rose-700 text-sm tabular-nums whitespace-nowrap shrink-0">(Rp <?= number_format($totalUtangLuarAwal, 0, ',', '.') ?>)</span>
                    </div>
                </div>
            </div>

            <!-- Highlight Kekayaan Bersih -->
            <div class="mt-4 sm:mt-6 p-3.5 sm:p-4 bg-slate-50 border border-slate-300 rounded-xl">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">TOTAL POSISI KEKAYAAN BERSIH (NET WORTH)</div>
                <div class="mt-1 flex flex-wrap justify-between items-baseline gap-2">
                    <span class="text-xs text-slate-700 font-semibold">Kekayaan Bersih:</span>
                    <span id="rekap_lap_net_worth_bold" class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight tabular-nums whitespace-nowrap">
                        Rp <?= number_format($kekayaanBersihAwal, 0, ',', '.') ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Rasio-Rasio Keuangan Relevan -->
        <div class="p-3.5 sm:p-6 bg-white rounded-2xl border border-slate-200 flex flex-col justify-between min-w-0">
            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-200">
                    <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                            %
                        </div>
                        <div class="min-w-0">
                            <h4 class="text-xs sm:text-sm font-bold text-slate-900 uppercase tracking-wide leading-snug">RASIO-RASIO KEUANGAN RELEVAN</h4>
                            <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">Indikator kemampuan bayar &amp; kesehatan finansial pemohon</p>
                        </div>
                    </div>
                    <span class="self-start sm:self-auto px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 whitespace-nowrap shrink-0">Analisa Kelayakan</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 sm:gap-3 text-xs">
                    <!-- DSCR -->
                    <div class="p-3 bg-slate-50/70 border border-slate-200 rounded-xl space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase block">DSCR (Coverage Ratio)</span>
                        <div class="flex items-baseline justify-between">
                            <span id="rasio_lap_dscr" class="text-base font-bold text-emerald-700 tabular-nums"><?= $dscrAwal ?>x</span>
                            <span class="text-[10px] text-slate-500 font-semibold">Min 1.30x</span>
                        </div>
                        <span class="text-[9px] text-slate-400 block">Surplus Bersih &divide; Angsuran Baru</span>
                    </div>

                    <!-- DSR / DBR -->
                    <div class="p-3 bg-slate-50/70 border border-slate-200 rounded-xl space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase block">DSR / DBR (Debt Service)</span>
                        <div class="flex items-baseline justify-between">
                            <span id="rasio_lap_dsr" class="text-base font-bold text-slate-900 tabular-nums"><?= $dsrAwal ?>%</span>
                            <span class="text-[10px] text-slate-500 font-semibold">Maks 35-40%</span>
                        </div>
                        <span class="text-[9px] text-slate-400 block">Angsuran Gabungan / Pemasukan</span>
                    </div>

                    <!-- DAR -->
                    <div class="p-3 bg-slate-50/70 border border-slate-200 rounded-xl space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase block">DAR (Debt to Asset)</span>
                        <div class="flex items-baseline justify-between">
                            <span id="rasio_lap_dar" class="text-base font-bold text-slate-900 tabular-nums"><?= $darAwal ?>%</span>
                            <span class="text-[10px] text-slate-500 font-semibold">Maks 50%</span>
                        </div>
                        <span class="text-[9px] text-slate-400 block">Total Utang / Harta Eligible</span>
                    </div>

                    <!-- DER -->
                    <div class="p-3 bg-slate-50/70 border border-slate-200 rounded-xl space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase block">DER (Debt to Equity)</span>
                        <div class="flex items-baseline justify-between">
                            <span id="rasio_lap_der" class="text-base font-bold text-slate-900 tabular-nums"><?= $derAwal ?>x</span>
                            <span class="text-[10px] text-slate-500 font-semibold">Wajar</span>
                        </div>
                        <span class="text-[9px] text-slate-400 block">Utang / Kekayaan Bersih</span>
                    </div>
                </div>
            </div>

            <div id="boxStatusKelayakanRasio" class="mt-4 p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl flex items-center gap-2 text-xs text-emerald-800 font-medium">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span id="labelStatusKelayakanRasio">Rasio keuangan debitur dalam batas wajar dan memiliki kapasitas pembayaran yang memadai.</span>
            </div>
        </div>
    </div>

</div>

<!-- html2pdf.js dimuat lazy saat tombol Unduh PDF diklik agar tidak memblokir perpindahan halaman -->

<!-- =============================================================================
     MODAL PREVIEW & CETAK LEMBAR A4 RESMI LAPORAN PERORANGAN
============================================================================== -->
<div id="modalPreviewLaporanKeuangan" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 overflow-y-auto">
    <div class="bg-slate-100 rounded-3xl shadow-2xl border border-slate-300 max-w-4xl w-full max-h-[96vh] flex flex-col overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-150">
        
        <!-- Modal Toolbar Header -->
        <div class="px-3.5 sm:px-5 py-3 sm:py-3.5 bg-white border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-4 shrink-0 shadow-2xs no-print">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <button type="button" onclick="tutupModalPreviewLaporan()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 rounded-xl transition border border-slate-200 cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    <span>Kembali</span>
                </button>
                <div class="flex items-center gap-2 min-w-0">
                    <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <span class="text-xs font-bold text-slate-800 truncate" id="doc_preview_filename">Laporan_Keuangan_Perorangan.pdf</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto shrink-0">
                <span class="text-xs text-slate-400 font-mono hidden sm:inline">A4 Portrait (210 × 297mm)</span>
                
                <!-- Tombol Cetak (Print) -->
                <button type="button" id="btnCetakModal" onclick="cetakDokumenA4()" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold rounded-xl border border-blue-200 transition shadow-2xs cursor-pointer active:scale-95 whitespace-nowrap">
                    <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    <span>Cetak (Print)</span>
                </button>

                <!-- Tombol Unduh PDF -->
                <button type="button" id="btnUnduhPdfModal" onclick="unduhDokumenPdfLangsung()" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition shadow-xs cursor-pointer active:scale-95 whitespace-nowrap">
                    <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    <span id="labelUnduhModal">Unduh PDF</span>
                </button>
            </div>
        </div>

        <!-- Sheet Kertas A4 White Document Preview -->
        <div class="flex-1 min-h-0 overflow-y-auto p-2.5 sm:p-8 bg-slate-200/70" id="printSheetContainer">
            <div id="printSheetLaporan" class="bg-white w-full max-w-[760px] mx-auto mb-2 p-4 sm:p-8 shadow-xl border border-slate-200 text-slate-800 space-y-3.5 text-[11px] leading-tight rounded-sm">
                
                <!-- Header Dokumen Cetak -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 text-[11px] text-slate-500 font-semibold border-b-2 border-slate-800 pb-2 mb-1">
                    <div class="flex items-center gap-1.5">
                        <span class="tracking-wider uppercase font-bold text-slate-800 text-[11px]" id="doc_header_entity">
                            ANALISA KEUANGAN DEBITUR PERORANGAN (<?= $kategoriDebiturAwal === 'usaha' ? 'WIRASWASTA' : 'BERPENGHASILAN TETAP' ?>)
                        </span>
                    </div>
                    <span class="font-mono text-slate-600 text-[11px]">NO APLIKASI: <?= $noAppDisplay ?></span>
                </div>

                <!-- Judul Laporan -->
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight leading-snug" id="doc_title_category">
                        <?= $kategoriDebiturAwal === 'usaha' ? 'LAPORAN KEUANGAN USAHA (WIRASWASTA)' : 'LAPORAN PENGHASILAN & BIAYA HIDUP' ?>
                    </h1>
                    <p class="text-[11px] text-slate-500 mt-0.5">Nama Debitur: <strong class="text-slate-800"><?= $namaDebiturDisplay ?></strong> &bull; Periode Evaluasi: <?= $tahunPeriode ?></p>
                </div>

                <!-- 1. DATA PENDAPATAN & BIAYA (RINCIAN OLAHAN ARUS KAS BULANAN) -->
                <div class="space-y-1 print-section-box">
                    <div class="flex items-center justify-between bg-slate-100 px-2.5 py-1.5 text-slate-800 font-bold text-[11px] uppercase border border-slate-300">
                        <span id="doc_title_sec1"><?= $kategoriDebiturAwal === 'usaha' ? '1. LAPORAN PENDAPATAN & BIAYA USAHA' : '1. LAPORAN PENGHASILAN & BIAYA HIDUP' ?></span>
                        <span class="text-[10px] text-slate-600 font-semibold">(IDR / Bulan)</span>
                    </div>
                    <table class="w-full text-left text-[11px] border border-slate-300 border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-[10px] uppercase font-bold text-slate-600 border-b border-slate-200">
                                <th class="py-1.5 px-2.5 font-bold">Uraian Sumber Pendapatan &amp; Pengeluaran</th>
                                <th class="py-1.5 px-2.5 text-right font-bold">Nominal (Rp/Bln)</th>
                            </tr>
                        </thead>
                        <tbody id="doc_tbody_arus_kas" class="divide-y divide-slate-200">
                            <!-- Diisi dinamis oleh sinkronkanLaporanKeuangan() -->
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="py-1.5 px-2.5 font-semibold text-slate-700" id="doc_label_pemasukan">
                                    <?= $kategoriDebiturAwal === 'usaha' ? 'Total Penjualan / Omzet (Pokok + Sampingan)' : 'Total Penghasilan / Gaji (Pokok + Tambahan)' ?>
                                </td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-slate-900 tabular-nums" id="doc_pemasukan">Rp <?= number_format($totalPemasukanAwal, 0, ',', '.') ?></td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2.5 font-semibold text-slate-700" id="doc_label_beban">
                                    <?= $kategoriDebiturAwal === 'usaha' ? '(-) Total HPP, Biaya Operasional & Cicilan' : '(-) Total Biaya Hidup & Cicilan Berjalan' ?>
                                </td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-rose-700 tabular-nums" id="doc_beban">(Rp <?= number_format($totalPengeluaranAwal, 0, ',', '.') ?>)</td>
                            </tr>
                            <tr class="bg-slate-50 font-bold text-slate-900 border-t border-slate-300">
                                <td class="py-1.5 px-2.5 uppercase">= Sisa Penghasilan Bersih / Surplus Bulanan</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700 text-xs tabular-nums" id="doc_surplus">Rp <?= number_format($surplusBulananAwal, 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- 2. DATA HARTA / ASET ELIGIBLE -->
                <div class="space-y-1 print-section-box">
                    <div class="flex items-center justify-between bg-slate-100 px-2.5 py-1.5 text-slate-800 font-bold text-[11px] uppercase border border-slate-300">
                        <span>2. DAFTAR HARTA / ASET PEMOHON (BEBAS JAMINAN)</span>
                        <span class="text-[10px] text-slate-600 font-semibold">Bebas Jaminan</span>
                    </div>
                    <table class="w-full text-left text-[11px] border border-slate-300 border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-[10px] uppercase font-bold text-slate-600 border-b border-slate-200">
                                <th class="py-1.5 px-2.5 font-bold">Aset / Harta</th>
                                <th class="py-1.5 px-2.5 text-center font-bold">Status</th>
                                <th class="py-1.5 px-2.5 text-right font-bold">Nilai (IDR)</th>
                            </tr>
                        </thead>
                        <tbody id="doc_tbody_harta" class="divide-y divide-slate-200">
                            <!-- Diisi dinamis -->
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-50 font-bold text-slate-900 border-t border-slate-300">
                                <td class="py-1.5 px-2.5" colspan="2">TOTAL HARTA BERSIH ELIGIBLE</td>
                                <td class="py-1.5 px-2.5 text-right text-slate-900 font-bold tabular-nums" id="doc_tot_harta_eligible">Rp <?= number_format($totalHartaEligibleAwal, 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- 3. DATA UTANG BERJALAN & TAMBAHAN KREDIT BARU -->
                <div class="space-y-1 print-section-box">
                    <div class="flex items-center justify-between bg-slate-100 px-2.5 py-1.5 text-slate-800 font-bold text-[11px] uppercase border border-slate-300">
                        <span>3. UTANG BERJALAN &amp; FASILITAS KREDIT BARU</span>
                        <span class="text-[10px] text-slate-600 font-semibold">Kewajiban Riil</span>
                    </div>
                    <table class="w-full text-left text-[11px] border border-slate-300 border-collapse">
                        <tbody class="divide-y divide-slate-200">
                            <tr>
                                <td class="py-1.5 px-2.5 font-medium text-slate-700">Total Utang Berjalan (Tab 9 + SLIK)</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-slate-900 tabular-nums" id="doc_utang_luar">Rp <?= number_format($totalUtangLuarAwal, 0, ',', '.') ?></td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2.5 font-medium text-slate-700">Total Angsuran Utang Berjalan per Bulan</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-rose-700 tabular-nums" id="doc_angs_berjalan">Rp <?= number_format($totalAngsuranBerjalanAwal, 0, ',', '.') ?>/bln</td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2.5 font-medium text-slate-700">Tambahan Plafon Kredit Baru yang Diajukan</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-slate-900 tabular-nums" id="doc_plafon_baru">Rp <?= number_format($plafonBaru, 0, ',', '.') ?></td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2.5 font-medium text-slate-700">Estimasi Angsuran Fasilitas Kredit Baru per Bulan</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-slate-900 tabular-nums" id="doc_angs_baru">Rp <?= number_format($estimasiAngsuranBaru, 0, ',', '.') ?>/bln</td>
                            </tr>
                            <tr class="bg-slate-50 font-bold border-t border-slate-300">
                                <td class="py-1.5 px-2.5 uppercase text-slate-900">TOTAL KEWAJIBAN ANGSURAN GABUNGAN / BULAN</td>
                                <td class="py-1.5 px-2.5 text-right text-slate-900 font-bold text-xs tabular-nums" id="doc_tot_angs_gabungan">Rp <?= number_format($totalAngsuranGabunganAwal, 0, ',', '.') ?>/bln</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 4. KEKAYAAN BERSIH & RASIO KEUANGAN -->
                <div class="space-y-1 print-section-box">
                    <div class="flex items-center justify-between bg-slate-100 px-2.5 py-1.5 text-slate-800 font-bold text-[11px] uppercase border border-slate-300">
                        <span>4. REKAPITULASI KEKAYAAN BERSIH &amp; RASIO KEUANGAN</span>
                        <span class="text-[10px] text-slate-600 font-semibold">Hasil Analisa</span>
                    </div>
                    <table class="w-full text-left text-[11px] border border-slate-300 border-collapse">
                        <tbody class="divide-y divide-slate-200">
                            <tr class="bg-slate-50 font-bold">
                                <td class="py-1.5 px-2.5 text-slate-900 font-bold">KEKAYAAN BERSIH (HARTA ELIGIBLE - UTANG BERJALAN)</td>
                                <td class="py-1.5 px-2.5 text-right text-slate-900 font-bold text-xs tabular-nums" id="doc_kekayaan_bersih">Rp <?= number_format($kekayaanBersihAwal, 0, ',', '.') ?></td>
                            </tr>
                            <tr class="text-[10px] bg-white">
                                <td class="py-1.5 px-2.5 text-slate-700">
                                    DSCR: <strong class="text-slate-900" id="doc_dscr"><?= $dscrAwal ?>x</strong> (Min 1.30x) &bull; 
                                    DSR: <strong class="text-slate-900" id="doc_dsr"><?= $dsrAwal ?>%</strong> (Maks 40%)
                                </td>
                                <td class="py-1.5 px-2.5 text-right text-slate-700">
                                    DAR: <strong class="text-slate-900" id="doc_dar"><?= $darAwal ?>%</strong> &bull; 
                                    DER: <strong class="text-slate-900" id="doc_der"><?= $derAwal ?>x</strong>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer Tanda Tangan Cetak -->
                <div class="pt-3 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-6 sm:gap-0 text-center text-[11px] text-slate-600 print-section-box">
                    <div class="space-y-7">
                        <span>Disusun oleh (Account Officer):</span>
                        <span class="font-bold text-slate-800 block underline">( ............................................ )</span>
                    </div>
                    <div class="space-y-7">
                        <span>Disetujui oleh (Komite Kredit):</span>
                        <span class="font-bold text-slate-800 block underline">( ............................................ )</span>
                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<style>
/* CSS Print Native Browser */
@page {
    size: A4 portrait;
    margin: 6mm 8mm 6mm 8mm;
}
@media print {
    body * {
        visibility: hidden !important;
    }
    #modalPreviewLaporanKeuangan,
    #modalPreviewLaporanKeuangan #printSheetLaporan,
    #modalPreviewLaporanKeuangan #printSheetLaporan * {
        visibility: visible !important;
    }
    #modalPreviewLaporanKeuangan {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        width: 100vw !important;
        height: auto !important;
        background: white !important;
        padding: 0 !important;
        margin: 0 !important;
        z-index: 99999 !important;
        overflow: visible !important;
    }
    #modalPreviewLaporanKeuangan .no-print,
    #modalPreviewLaporanKeuangan > div > div:first-child {
        display: none !important;
    }
    #modalPreviewLaporanKeuangan > div {
        max-width: 100% !important;
        width: 100% !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    #modalPreviewLaporanKeuangan #printSheetContainer {
        display: block !important;
        overflow: visible !important;
        height: auto !important;
        padding: 0 !important;
        background: transparent !important;
    }
    #modalPreviewLaporanKeuangan #printSheetLaporan {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 2mm 4mm !important;
        box-shadow: none !important;
        border: none !important;
    }
    .print-section-box {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }
}
</style>

<!-- =============================================================================
     LOGIKA JAVASCRIPT: SWITCH KATEGORI & SINKRONISASI 100% DENGAN TAB 9
============================================================================== -->
<script>
let activeKategoriDebitur = '<?= $kategoriDebiturAwal ?>';

// Format Angka ke Rupiah String (mendukung nilai negatif dengan rapi)
function fNomLap(num) {
    const val = Math.round(Number(num) || 0);
    if (val < 0) {
        return '- Rp ' + Math.abs(val).toLocaleString('id-ID');
    }
    return 'Rp ' + val.toLocaleString('id-ID');
}

// Parse Rupiah String / Float DB String ke Numeric secara presisi (anti bug desimal .00 -> 100x & ribuan bertitik)
function pNomLap(val) {
    if (val === null || val === undefined) return 0;
    if (typeof val === 'number') return isNaN(val) ? 0 : Math.round(val);
    let s = String(val).trim();
    if (s === '' || s === '-') return 0;

    const isNeg = s.startsWith('-');
    s = s.replace(/[^0-9.,-]/g, '');

    // 1. Format rupiah dengan koma sen desimal di akhir: misal "250.000.000,00" atau "500.000,50" -> buang sen
    if (/,\d{1,2}$/.test(s)) {
        s = s.split(',')[0];
    }

    // 2. Format float MySQL database murni: misal "250000000.00" atau "125000.5" atau "0.00"
    // HANYA jika ada tepat 1 titik DAN setelah titik HANYA 1 atau 2 digit (sen/desimal database: \.\d{1,2}$)
    // PENTING: Jika setelah titik ada 3 digit (cth "500.000", "250.000", "1.000"), itu adalah format RIBUAN Indonesia, BUKAN desimal!
    if (/^-?\d+\.\d{1,2}$/.test(s)) {
        return Math.round(parseFloat(s)) || 0;
    }

    // 3. Format Rupiah Indonesia (titik sebagai pemisah ribuan): "500.000", "250.000", "400.000.000"
    const clean = s.replace(/[^0-9]/g, '');
    const parsed = clean ? parseInt(clean, 10) : 0;
    return isNeg ? -parsed : parsed;
}

// Ganti Kategori Debitur (Punya Usaha vs Punya Gaji)
function gantiKategoriDebitur(kategori) {
    activeKategoriDebitur = kategori;
    const btnUsaha = document.getElementById('btnKategoriUsaha');
    const btnGaji = document.getElementById('btnKategoriGaji');
    const badge = document.getElementById('badgeKategoriAktif');

    const labelKpiPemasukan = document.getElementById('label_kpi_pemasukan');
    const subKpiPemasukan = document.getElementById('sub_kpi_pemasukan');
    const labelKpiBeban = document.getElementById('label_kpi_beban');
    const subKpiBeban = document.getElementById('sub_kpi_beban');
    const titleSec1 = document.getElementById('title_bagian_1');
    const labelColPemasukan = document.getElementById('label_col_pemasukan');
    const labelColBeban = document.getElementById('label_col_beban');

    const docHeaderEntity = document.getElementById('doc_header_entity');
    const docTitleCategory = document.getElementById('doc_title_category');
    const docTitleSec1 = document.getElementById('doc_title_sec1');
    const docLabelPemasukan = document.getElementById('doc_label_pemasukan');
    const docLabelBeban = document.getElementById('doc_label_beban');
    const docFilename = document.getElementById('doc_preview_filename');

    if (kategori === 'usaha') {
        if (badge) {
            badge.innerText = 'Format Usaha (Wiraswasta)';
            badge.className = 'px-2.5 py-0.5 rounded-md text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200';
        }

        if (labelKpiPemasukan) labelKpiPemasukan.innerText = 'TOTAL OMZET & PEMASUKAN';
        if (subKpiPemasukan) subKpiPemasukan.innerText = 'Omzet pokok + pendapatan sampingan';
        if (labelKpiBeban) labelKpiBeban.innerText = 'TOTAL BIAYA & ANGSURAN';
        if (subKpiBeban) subKpiBeban.innerText = 'Beban usaha, HPP & cicilan berjalan';
        if (titleSec1) titleSec1.innerText = 'LAPORAN PENDAPATAN & BIAYA USAHA (WIRASWASTA)';
        if (labelColPemasukan) labelColPemasukan.innerText = 'Rincian Penjualan / Omzet';
        if (labelColBeban) labelColBeban.innerText = 'Rincian Beban Usaha, HPP & Cicilan';

        if (docHeaderEntity) docHeaderEntity.innerText = 'ANALISA KEUANGAN DEBITUR PERORANGAN (WIRASWASTA)';
        if (docTitleCategory) docTitleCategory.innerText = 'LAPORAN KEUANGAN USAHA (WIRASWASTA)';
        if (docTitleSec1) docTitleSec1.innerText = '1. LAPORAN PENDAPATAN & BIAYA USAHA';
        if (docLabelPemasukan) docLabelPemasukan.innerText = 'Total Penjualan / Omzet (Pokok + Sampingan)';
        if (docLabelBeban) docLabelBeban.innerText = '(-) Total HPP, Biaya Operasional & Cicilan';
        if (docFilename) docFilename.innerText = 'Laporan_Keuangan_Usaha.pdf';
    } else {
        if (badge) {
            badge.innerText = 'Format Penghasilan Tetap (Gaji)';
            badge.className = 'px-2.5 py-0.5 rounded-md text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200';
        }

        if (labelKpiPemasukan) labelKpiPemasukan.innerText = 'TOTAL GAJI & PENGHASILAN';
        if (subKpiPemasukan) subKpiPemasukan.innerText = 'Gaji pokok + tunjangan tetap';
        if (labelKpiBeban) labelKpiBeban.innerText = 'TOTAL BIAYA HIDUP & CICILAN';
        if (subKpiBeban) subKpiBeban.innerText = 'Biaya hidup rutin & cicilan berjalan (Tanpa HPP)';
        if (titleSec1) titleSec1.innerText = 'LAPORAN PENGHASILAN & BIAYA HIDUP (BERPENGHASILAN TETAP)';
        if (labelColPemasukan) labelColPemasukan.innerText = 'Rincian Penghasilan / Gaji';
        if (labelColBeban) labelColBeban.innerText = 'Rincian Biaya Hidup & Cicilan';

        if (docHeaderEntity) docHeaderEntity.innerText = 'ANALISA KEUANGAN DEBITUR PERORANGAN (BERPENGHASILAN TETAP)';
        if (docTitleCategory) docTitleCategory.innerText = 'LAPORAN PENGHASILAN & BIAYA HIDUP';
        if (docTitleSec1) docTitleSec1.innerText = '1. LAPORAN PENGHASILAN & BIAYA HIDUP';
        if (docLabelPemasukan) docLabelPemasukan.innerText = 'Total Penghasilan / Gaji (Pokok + Tambahan)';
        if (docLabelBeban) docLabelBeban.innerText = '(-) Total Biaya Hidup & Cicilan Berjalan';
        if (docFilename) docFilename.innerText = 'Laporan_Keuangan_Gaji.pdf';
    }
}
window.gantiKategoriDebitur = gantiKategoriDebitur;

// Sinkronisasi Seluruh Data dari Tab 9 ke Tab Laporan Secara Real-Time
function sinkronkanLaporanKeuangan() {
    // 1. Ambil Pemasukan dari Tab 9 (Kotak 1)
    let totPemasukanPokok = 0;
    let listPendapatan = [];
    if (Array.isArray(window.daftarPendapatan)) {
        listPendapatan = window.daftarPendapatan;
        listPendapatan.forEach(item => {
            totPemasukanPokok += pNomLap(item.nominal);
        });
    } else {
        totPemasukanPokok = pNomLap(document.getElementById('pendapatan_rk')?.value) || 0;
        listPendapatan = [{ nama: (activeKategoriDebitur === 'usaha' ? 'Omzet Penjualan' : 'Gaji Pokok'), nominal: totPemasukanPokok }];
    }

    const elAdaLain = document.getElementById('ada_bukti_pendapatan_lain_rk');
    const isCheckedAdaLain = Boolean(elAdaLain && (elAdaLain.checked || elAdaLain.value === '1'));
    const nomLain = isCheckedAdaLain ? (pNomLap(document.getElementById('pendapatan_lain_rk')?.value) || 0) : 0;
    const totalPemasukan = totPemasukanPokok + nomLain;

    // 2. Ambil Pengeluaran Biasa / Beban Rutin dari Tab 9 (Kotak 2A)
    let listBeban = [];
    let totBeban = 0;
    if (Array.isArray(window.daftarBebanLain)) {
        listBeban = window.daftarBebanLain;
        listBeban.forEach(item => {
            totBeban += pNomLap(item.nominal);
        });
    } else {
        totBeban = pNomLap(document.getElementById('beban_lainnya_nominal_rk')?.value) || (pNomLap(document.getElementById('biaya_hidup_nominal_rk')?.value) || 0);
        if (totBeban > 0) {
            listBeban = [{ nama: 'Pengeluaran Rutin & Kebutuhan Rumah Tangga', nominal: totBeban }];
        }
    }

    // 3. Ambil Rincian HPP Opsional (Kotak 2B) & Rincian Aset (Kotak 3) dari daftarHpp Tab 9
    let sourceHpp = [];
    if (Array.isArray(window.daftarHpp)) {
        sourceHpp = window.daftarHpp;
    } else if (typeof daftarHpp !== 'undefined' && Array.isArray(daftarHpp)) {
        sourceHpp = daftarHpp;
    } else {
        const rawHpp = document.getElementById('detail_hpp_rk')?.value;
        if (rawHpp && rawHpp !== '[]') {
            try {
                const parsed = JSON.parse(rawHpp);
                if (Array.isArray(parsed)) sourceHpp = parsed;
            } catch(e) {}
        }
    }

    let listHpp = [];
    let listAsetKotak3 = [];
    let totHpp = 0;
    let totAsetKotak3 = 0;

    if (Array.isArray(sourceHpp)) {
        sourceHpp.forEach(item => {
            const nom = pNomLap(item.nominal);
            const kat = (item.kategori || 'hpp').toLowerCase();
            if (kat === 'aset') {
                if (item.nama || nom > 0) {
                    listAsetKotak3.push({
                        nama: item.nama || 'Aset / Inventaris',
                        nominal: nom,
                        status: item.status || 'bebas'
                    });
                    totAsetKotak3 += nom;
                }
            } else {
                if (item.nama || nom > 0) {
                    listHpp.push({
                        nama: item.nama || 'Biaya HPP / Modal Kulakan',
                        nominal: nom,
                        kategori: 'hpp'
                    });
                    totHpp += nom;
                }
            }
        });
    }

    // Fallback HPP dari input nominal jika belum ada rincian item namun nilai HPP > 0
    if (totHpp === 0 && listHpp.length === 0) {
        const inputNomHpp = pNomLap(document.getElementById('nomHppRKInput')?.value || 0);
        if (inputNomHpp > 0) {
            totHpp = inputNomHpp;
            listHpp.push({
                nama: 'Biaya Modal / Kulakan (HPP)',
                nominal: totHpp,
                kategori: 'hpp'
            });
        }
    }

    // 4. Ambil Daftar Utang Luar dari Tab 9 (Daftar Hutang Dinamis) + SLIK OJK
    let listUtang = [];
    if (Array.isArray(window.daftarUtang)) {
        listUtang = window.daftarUtang;
    } else {
        listUtang = <?= json_encode($listDetailUtang) ?>;
    }

    let subUtangDinamis = 0;
    let subAngsDinamis = 0;
    let hasSlikInUtang = false;
    listUtang.forEach(item => {
        if (item.is_slik) hasSlikInUtang = true;
        subUtangDinamis += pNomLap(item.baki_debet !== undefined ? item.baki_debet : (item.plafon || item.nominal || 0));
        subAngsDinamis += pNomLap(item.cicilan_bulanan || item.angsuran || 0);
    });

    const outSlik = window.OUTSTANDING_SLIK_DEFAULT || <?= $totalOutstandingSlik ?>;
    const angsSlik = window.ANGSURAN_SLIK_DEFAULT || <?= $totalCicilanSlik ?>;

    const totUtangLuar = hasSlikInUtang ? subUtangDinamis : (subUtangDinamis + outSlik);
    const totAngsBerjalan = hasSlikInUtang ? subAngsDinamis : (subAngsDinamis + angsSlik);

    // Total Pengeluaran = Beban Rutin + HPP + Cicilan Bulanan Hutang Berjalan (100% Sinkron Tab 9)
    const totalPengeluaran = totBeban + totHpp + totAngsBerjalan;

    // Auto-deteksi tampilan laporan sesuai ada tidaknya HPP di Tab 9
    const targetKategori = (totHpp > 0) ? 'usaha' : 'gaji';
    if (activeKategoriDebitur !== targetKategori) {
        gantiKategoriDebitur(targetKategori);
    }

    // 5. Sisa Penghasilan (Surplus Bulanan / Net Cashflow)
    const surplus = totalPemasukan - totalPengeluaran;

    // 6. Ambil Daftar Harta (Aset) Dinamis dari Kotak 3 Data Keuangan
    let listHarta = [];
    if (listAsetKotak3.length > 0) {
        listHarta = listAsetKotak3;
    } else if (Array.isArray(window.daftarHarta)) {
        listHarta = window.daftarHarta.filter(item => pNomLap(item.nominal) > 0);
    }

    let totHartaBruto = 0;
    let asetTerikat = 0;
    listHarta.forEach(item => {
        const nom = pNomLap(item.nominal);
        totHartaBruto += nom;
        if (item.status === 'terikat') {
            asetTerikat += nom;
        }
    });
    const totHartaEligible = Math.max(0, totHartaBruto - asetTerikat);

    // 7. Fasilitas Kredit Baru yang Diajukan (Sinkron 100% dengan Metode Bunga & Skema Pembayaran Tab 1)
    const plafonBaru = pNomLap(document.getElementById('plafon_pengajuan')?.value) || <?= $plafonBaru ?>;
    const tenorBaru = parseInt(document.getElementById('tenor_bulan')?.value, 10) || <?= $tenorBulanBaru ?>;
    const bungaTahunInputVal = parseFloat(document.getElementById('bunga_per_tahun')?.value || 0);
    const bungaBaru = bungaTahunInputVal > 0
        ? Math.round((bungaTahunInputVal / 12) * 100) / 100
        : (parseFloat(document.getElementById('bunga_per_bulan')?.value) || <?= $bungaBulanPersen ?>);
    const metodeBungaLap = (document.getElementById('perhitungan_bunga')?.value || '<?= $metodeBungaBaru ?>').toUpperCase();
    const skemaKreditLap = (
        (document.getElementById('skema_pembayaran')?.value || '') + ' ' +
        (document.getElementById('skema_kredit')?.value || '<?= $skemaKreditBaru ?>')
    ).toLowerCase();
    const rateBulanLap = bungaTahunInputVal > 0 ? ((bungaTahunInputVal / 12) / 100) : (bungaBaru / 100);
    let estimasiAngsBaru = 0;
    const angsDipilihTab1 = pNomLap(document.getElementById('angsuran_dipilih')?.value || 0);
    if (angsDipilihTab1 > 0) {
        estimasiAngsBaru = angsDipilihTab1;
    } else if (plafonBaru > 0 && tenorBaru > 0) {
        if (skemaKreditLap.includes('balloon')) {
            estimasiAngsBaru = Math.round(plafonBaru * rateBulanLap);
        } else if (metodeBungaLap === 'ANUITAS') {
            estimasiAngsBaru = rateBulanLap > 0
                ? Math.round(plafonBaru * (rateBulanLap / (1 - Math.pow(1 + rateBulanLap, -tenorBaru))))
                : Math.round(plafonBaru / tenorBaru);
        } else {
            estimasiAngsBaru = Math.round((plafonBaru / tenorBaru) + (plafonBaru * rateBulanLap));
        }
    }
    const totAngsGabungan = totAngsBerjalan + estimasiAngsBaru;

    // 8. Kekayaan Bersih (Harta Bersih)
    const kekayaanBersih = totHartaEligible - totUtangLuar;

    // 9. Rasio-Rasio Keuangan
    // DSCR = Surplus Bersih / Angsuran Baru yang Diajukan (Standar OJK & Perbankan: Min 1.30x)
    const dscr = (estimasiAngsBaru > 0) ? (surplus / estimasiAngsBaru).toFixed(2) : '0.00';
    const dsr  = (totalPemasukan > 0) ? (((totAngsBerjalan + estimasiAngsBaru) / totalPemasukan) * 100).toFixed(1) : '0.0';
    const dar  = (totHartaEligible > 0) ? ((totUtangLuar / totHartaEligible) * 100).toFixed(1) : '0.0';
    const der  = (kekayaanBersih > 0) ? (totUtangLuar / kekayaanBersih).toFixed(2) : '0.00';

    // 10. Update UI Metrics Tab Laporan (100% Cocok Dengan Tab 9)
    if (document.getElementById('metric_lap_pemasukan')) document.getElementById('metric_lap_pemasukan').innerText = fNomLap(totalPemasukan);
    if (document.getElementById('metric_lap_beban')) document.getElementById('metric_lap_beban').innerText = fNomLap(totalPengeluaran);
    if (document.getElementById('metric_lap_surplus')) document.getElementById('metric_lap_surplus').innerText = fNomLap(surplus);
    if (document.getElementById('metric_lap_net_worth')) document.getElementById('metric_lap_net_worth').innerText = fNomLap(kekayaanBersih);

    if (document.getElementById('lap_badge_tot_pemasukan')) document.getElementById('lap_badge_tot_pemasukan').innerText = fNomLap(totalPemasukan);
    if (document.getElementById('lap_tfoot_tot_pemasukan')) document.getElementById('lap_tfoot_tot_pemasukan').innerText = fNomLap(totalPemasukan);
    if (document.getElementById('lap_badge_tot_beban')) document.getElementById('lap_badge_tot_beban').innerText = fNomLap(totalPengeluaran);
    if (document.getElementById('lap_tfoot_tot_beban')) document.getElementById('lap_tfoot_tot_beban').innerText = fNomLap(totalPengeluaran);
    if (document.getElementById('lap_surplus_nominal')) document.getElementById('lap_surplus_nominal').innerText = fNomLap(surplus);

    const rekapSlik = <?= json_encode($rekapSlikFasilitas) ?>;

    // Update Tabel Pemasukan Tab Laporan
    const tbodyPemasukan = document.getElementById('tbody_lap_pemasukan');
    if (tbodyPemasukan) {
        let htmP = '';
        listPendapatan.forEach(item => {
            const nom = pNomLap(item.nominal);
            if (item.nama || nom > 0) {
                htmP += `
                    <tr>
                        <td class="py-2.5 px-2.5 sm:px-3 font-medium text-slate-800">${escapeHtmlLap(item.nama || 'Pendapatan')}</td>
                        <td class="py-2.5 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">${fNomLap(nom)}</td>
                    </tr>
                `;
            }
        });
        if (nomLain > 0) {
            htmP += `
                <tr>
                    <td class="py-2.5 px-2.5 sm:px-3 font-medium text-slate-800">Pendapatan Sampingan / Lainnya</td>
                    <td class="py-2.5 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">${fNomLap(nomLain)}</td>
                </tr>
            `;
        }
        if (!htmP) {
            htmP = `<tr><td class="py-2.5 px-3 text-slate-400 italic text-center" colspan="2">Belum ada data pemasukan</td></tr>`;
        }
        tbodyPemasukan.innerHTML = htmP;
    }

    // Update Tabel Beban, HPP (jika usaha) & Angsuran Utang Berjalan Tab Laporan
    const tbodyBeban = document.getElementById('tbody_lap_beban');
    if (tbodyBeban) {
        let htmB = '';
        listBeban.forEach(item => {
            const nom = pNomLap(item.nominal);
            if (item.nama || nom > 0) {
                htmB += `
                    <tr>
                        <td class="py-2.5 px-2.5 sm:px-3 font-medium text-slate-800">${escapeHtmlLap(item.nama || 'Pengeluaran')}</td>
                        <td class="py-2.5 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">${fNomLap(nom)}</td>
                    </tr>
                `;
            }
        });

        if (listHpp.length > 0) {
            htmB += `
                <tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600 border-t border-b border-slate-200">
                    <td colspan="2" class="py-1.5 px-2.5 sm:px-3 tracking-wider">Biaya Modal / Kulakan (HPP)</td>
                </tr>
            `;
            listHpp.forEach(item => {
                const nom = pNomLap(item.nominal);
                if (item.nama || nom > 0) {
                    htmB += `
                        <tr>
                            <td class="py-2 px-2.5 sm:px-3 font-medium text-slate-700 pl-4 sm:pl-5">${escapeHtmlLap(item.nama || 'Biaya HPP')}</td>
                            <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">${fNomLap(nom)}</td>
                        </tr>
                    `;
                }
            });
        }

        let hasCicilan = false;
        let htmCicilan = `
            <tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600 border-t border-b border-slate-200">
                <td colspan="2" class="py-1.5 px-3 tracking-wider">Angsuran Utang Berjalan (SLIK &amp; Luar)</td>
            </tr>
        `;
        if (listUtang.length > 0) {
            listUtang.forEach(item => {
                const cicilan = pNomLap(item.cicilan_bulanan || item.angsuran || 0);
                if (cicilan > 0) {
                    hasCicilan = true;
                    htmCicilan += `
                        <tr>
                            <td class="py-2 px-3 font-medium text-slate-700 pl-5">Cicilan ${escapeHtmlLap(item.nama || 'Pinjaman Bank')}</td>
                            <td class="py-2 px-3 text-right font-semibold text-slate-900 tabular-nums">${fNomLap(cicilan)}</td>
                        </tr>
                    `;
                }
            });
        }
        if (!hasSlikInUtang && Array.isArray(rekapSlik)) {
            rekapSlik.forEach(s => {
                const cicSlik = pNomLap(s.angsuran || 0);
                if (cicSlik > 0) {
                    hasCicilan = true;
                    htmCicilan += `
                        <tr>
                            <td class="py-2 px-3 font-medium text-slate-700 pl-5">Cicilan ${escapeHtmlLap(s.bank || 'Lembaga')} - ${escapeHtmlLap(s.jenis || 'Kredit')}</td>
                            <td class="py-2 px-3 text-right font-semibold text-slate-900 tabular-nums">${fNomLap(cicSlik)}</td>
                        </tr>
                    `;
                }
            });
        }
        if (hasCicilan) {
            htmB += htmCicilan;
        }

        if (!htmB) {
            htmB = `<tr><td class="py-2.5 px-3 text-slate-400 italic text-center" colspan="2">Belum ada rincian pengeluaran</td></tr>`;
        }
        tbodyBeban.innerHTML = htmB;
    }

    // Update Tabel Harta Tab Laporan (Dinamis dari Kotak 3 Belanja Aset)
    const tbodyHarta = document.getElementById('tbody_lap_harta');
    if (tbodyHarta) {
        let htmH = '';
        let noH = 1;
        if (listHarta.length === 0) {
            htmH = `
                <tr id="row_lap_harta_empty">
                    <td colspan="4" class="py-4 px-4 text-center text-slate-400 italic text-xs">
                        Belum ada rincian aset. Tambahkan aset pada Kotak 3 (Aset) di Tab Data Keuangan.
                    </td>
                </tr>
            `;
        } else {
            listHarta.forEach(item => {
                const nom = pNomLap(item.nominal);
                const isTerikat = (item.status === 'terikat');
                htmH += `
                    <tr class="${isTerikat ? 'bg-slate-50/70 text-slate-500' : ''}">
                        <td class="py-2.5 px-2.5 sm:px-4 text-center font-semibold text-slate-500">${noH++}</td>
                        <td class="py-2.5 px-2.5 sm:px-4 font-medium text-slate-800">
                            ${escapeHtmlLap(item.nama || 'Aset')}
                            ${isTerikat ? '<span class="ml-1.5 px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-200 text-slate-700 whitespace-nowrap">Dijaminkan / Terikat</span>' : ''}
                        </td>
                        <td class="py-2.5 px-2.5 sm:px-4 text-center font-semibold whitespace-nowrap">
                            ${isTerikat ? '<span class="text-slate-500">Terikat Jaminan</span>' : '<span class="text-slate-800">Bebas Jaminan (Eligible)</span>'}
                        </td>
                        <td class="py-2.5 px-2.5 sm:px-4 text-right font-semibold tabular-nums whitespace-nowrap ${isTerikat ? 'text-slate-500' : 'text-slate-900'}">
                            ${fNomLap(nom)}
                        </td>
                    </tr>
                `;
            });
        }
        tbodyHarta.innerHTML = htmH;
    }

    if (document.getElementById('lap_tot_harta_bruto')) document.getElementById('lap_tot_harta_bruto').innerText = fNomLap(totHartaBruto);
    if (document.getElementById('lap_tot_aset_terikat')) document.getElementById('lap_tot_aset_terikat').innerText = `(${fNomLap(asetTerikat)})`;
    if (document.getElementById('lap_tot_harta_eligible')) document.getElementById('lap_tot_harta_eligible').innerText = fNomLap(totHartaEligible);

    // Update Tabel Utang Luar Tab Laporan (Gunakan Baki Debet sebagai sisa pokok utang)
    const tbodyUtang = document.getElementById('tbody_lap_utang_luar');
    if (tbodyUtang) {
        let htmU = '';
        listUtang.forEach(item => {
            const nom = pNomLap(item.baki_debet !== undefined ? item.baki_debet : (item.plafon || item.nominal || 0));
            const angs = pNomLap(item.cicilan_bulanan || item.angsuran || 0);
            if (item.nama || nom > 0 || angs > 0) {
                htmU += `
                    <tr>
                        <td class="py-2 px-2.5 sm:px-3 font-medium text-slate-800">${escapeHtmlLap(item.nama || 'Utang Lainnya')}</td>
                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-slate-800 tabular-nums whitespace-nowrap">${fNomLap(nom)}</td>
                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-rose-700 tabular-nums whitespace-nowrap">${fNomLap(angs)}</td>
                    </tr>
                `;
            }
        });

        if (!hasSlikInUtang && Array.isArray(rekapSlik)) {
            rekapSlik.forEach(s => {
                htmU += `
                    <tr class="bg-slate-50/50">
                        <td class="py-2 px-2.5 sm:px-3 font-medium text-slate-700">
                            ${escapeHtmlLap(s.bank || 'Lembaga')} - ${escapeHtmlLap(s.jenis || 'Kredit')}
                            <span class="block text-[9px] text-slate-400 font-mono">${escapeHtmlLap(s.kol || 'Kol 1')}</span>
                        </td>
                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-slate-800 tabular-nums whitespace-nowrap">${fNomLap(s.outstanding || 0)}</td>
                        <td class="py-2 px-2.5 sm:px-3 text-right font-semibold text-rose-700 tabular-nums whitespace-nowrap">${fNomLap(s.angsuran || 0)}</td>
                    </tr>
                `;
            });
        }
        if (!htmU) {
            htmU = `<tr><td class="py-2.5 px-3 text-slate-400 italic text-center" colspan="3">Tidak ada kewajiban utang berjalan</td></tr>`;
        }
        tbodyUtang.innerHTML = htmU;
    }

    if (document.getElementById('lap_badge_tot_utang_luar')) document.getElementById('lap_badge_tot_utang_luar').innerText = fNomLap(totUtangLuar);
    if (document.getElementById('lap_tfoot_sub_utang_luar')) document.getElementById('lap_tfoot_sub_utang_luar').innerText = fNomLap(totUtangLuar);
    if (document.getElementById('lap_tfoot_sub_angs_luar')) document.getElementById('lap_tfoot_sub_angs_luar').innerText = fNomLap(totAngsBerjalan);

    // Update Fasilitas Baru
    if (document.getElementById('lap_baru_plafon')) document.getElementById('lap_baru_plafon').innerText = fNomLap(plafonBaru);
    if (document.getElementById('lap_baru_tenor')) document.getElementById('lap_baru_tenor').innerText = `${tenorBaru} Bulan`;
    if (document.getElementById('lap_baru_bunga')) document.getElementById('lap_baru_bunga').innerText = `${bungaBaru}% / Bulan`;
    if (document.getElementById('lap_baru_angs_nom')) document.getElementById('lap_baru_angs_nom').innerText = fNomLap(estimasiAngsBaru);
    if (document.getElementById('lap_tot_angs_gabungan')) document.getElementById('lap_tot_angs_gabungan').innerText = fNomLap(totAngsGabungan);

    // Update Rekapitulasi Kekayaan Bersih & Rasio
    if (document.getElementById('rekap_lap_harta_eligible')) document.getElementById('rekap_lap_harta_eligible').innerText = fNomLap(totHartaEligible);
    if (document.getElementById('rekap_lap_utang_luar')) document.getElementById('rekap_lap_utang_luar').innerText = `(${fNomLap(totUtangLuar)})`;
    if (document.getElementById('rekap_lap_net_worth_bold')) document.getElementById('rekap_lap_net_worth_bold').innerText = fNomLap(kekayaanBersih);

    if (document.getElementById('rasio_lap_dscr')) {
        const elDscr = document.getElementById('rasio_lap_dscr');
        elDscr.innerText = `${dscr}x`;
        elDscr.className = (parseFloat(dscr) >= 1.30) ? 'text-base font-bold text-emerald-700 tabular-nums' : 'text-base font-bold text-rose-700 tabular-nums';
    }
    if (document.getElementById('rasio_lap_dsr')) document.getElementById('rasio_lap_dsr').innerText = `${dsr}%`;
    if (document.getElementById('rasio_lap_dar')) document.getElementById('rasio_lap_dar').innerText = `${dar}%`;
    if (document.getElementById('rasio_lap_der')) document.getElementById('rasio_lap_der').innerText = `${der}x`;

    const labelStatus = document.getElementById('labelStatusKelayakanRasio');
    const boxStatus = document.getElementById('boxStatusKelayakanRasio');
    if (labelStatus && boxStatus) {
        if (parseFloat(dscr) >= 1.30 && parseFloat(dsr) <= 40) {
            boxStatus.className = 'mt-4 p-3 bg-emerald-50/60 border border-emerald-200 rounded-xl flex items-center gap-2 text-xs text-emerald-800 font-medium';
            labelStatus.innerText = 'Rasio keuangan debitur sangat sehat (DSCR >= 1.30x) dan memiliki kapasitas pembayaran yang memadai.';
        } else if (parseFloat(dscr) >= 1.0) {
            boxStatus.className = 'mt-4 p-3 bg-amber-50/60 border border-amber-200 rounded-xl flex items-center gap-2 text-xs text-amber-800 font-medium';
            labelStatus.innerText = 'Perhatian: Kapasitas angsuran debitur ketat (DSCR mendekati 1.00x). Pertimbangkan penyesuaian plafon atau tenor.';
        } else {
            boxStatus.className = 'mt-4 p-3 bg-rose-50/60 border border-rose-200 rounded-xl flex items-center gap-2 text-xs text-rose-800 font-medium';
            labelStatus.innerText = 'Peringatan Risiko: Total angsuran melebihi kapasitas surplus bulanan (DSCR < 1.00x).';
        }
    }

    // 10. Update Print Sheet Modal Preview (Sama Persis + Rincian Item Pemasukan, Biaya & Cicilan Berjalan)
    const docTbodyAk = document.getElementById('doc_tbody_arus_kas');
    if (docTbodyAk) {
        let htmAk = `<tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600"><td colspan="2" class="py-1 px-2.5">A. Sumber Pendapatan Bulanan</td></tr>`;
        let adaP = false;
        listPendapatan.forEach(item => {
            const nom = pNomLap(item.nominal);
            if (item.nama || nom > 0) {
                adaP = true;
                htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">${escapeHtmlLap(item.nama || 'Pendapatan')}</td><td class="py-1 px-2.5 text-right font-medium text-slate-900 tabular-nums">${fNomLap(nom)}</td></tr>`;
            }
        });
        if (nomLain > 0) {
            adaP = true;
            htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">Pendapatan Sampingan / Lainnya</td><td class="py-1 px-2.5 text-right font-medium text-slate-900 tabular-nums">${fNomLap(nomLain)}</td></tr>`;
        }
        if (!adaP) {
            htmAk += `<tr><td colspan="2" class="py-1 px-2.5 pl-5 text-slate-400 italic">Belum ada data pemasukan</td></tr>`;
        }

        htmAk += `<tr class="bg-slate-50 font-bold text-[10px] uppercase text-slate-600"><td colspan="2" class="py-1 px-2.5">B. Biaya Bulanan &amp; Angsuran Berjalan</td></tr>`;
        let adaB = false;
        listBeban.forEach(item => {
            const nom = pNomLap(item.nominal);
            if (item.nama || nom > 0) {
                adaB = true;
                htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">${escapeHtmlLap(item.nama || 'Pengeluaran Rutin')}</td><td class="py-1 px-2.5 text-right font-medium text-rose-700 tabular-nums">(${fNomLap(nom)})</td></tr>`;
            }
        });
        listHpp.forEach(item => {
            const nom = pNomLap(item.nominal);
            if (item.nama || nom > 0) {
                adaB = true;
                htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">HPP: ${escapeHtmlLap(item.nama || 'Modal Kulakan')}</td><td class="py-1 px-2.5 text-right font-medium text-rose-700 tabular-nums">(${fNomLap(nom)})</td></tr>`;
            }
        });
        listUtang.forEach(item => {
            const cic = pNomLap(item.cicilan_bulanan || item.angsuran || 0);
            if (cic > 0) {
                adaB = true;
                htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">Angsuran Berjalan: ${escapeHtmlLap(item.nama || 'Pinjaman')}</td><td class="py-1 px-2.5 text-right font-medium text-rose-700 tabular-nums">(${fNomLap(cic)})</td></tr>`;
            }
        });
        if (!hasSlikInUtang && Array.isArray(rekapSlik)) {
            rekapSlik.forEach(s => {
                const cicSlik = pNomLap(s.angsuran || 0);
                if (cicSlik > 0) {
                    adaB = true;
                    htmAk += `<tr><td class="py-1 px-2.5 pl-5 text-slate-700">Angsuran Berjalan: ${escapeHtmlLap(s.bank || 'Lembaga')} - ${escapeHtmlLap(s.jenis || 'Kredit')}</td><td class="py-1 px-2.5 text-right font-medium text-rose-700 tabular-nums">(${fNomLap(cicSlik)})</td></tr>`;
                }
            });
        }
        if (!adaB) {
            htmAk += `<tr><td colspan="2" class="py-1 px-2.5 pl-5 text-slate-400 italic">Tidak ada biaya/angsuran berjalan</td></tr>`;
        }
        docTbodyAk.innerHTML = htmAk;
    }

    if (document.getElementById('doc_pemasukan')) document.getElementById('doc_pemasukan').innerText = fNomLap(totalPemasukan);
    if (document.getElementById('doc_beban')) document.getElementById('doc_beban').innerText = `(${fNomLap(totalPengeluaran)})`;
    if (document.getElementById('doc_surplus')) document.getElementById('doc_surplus').innerText = fNomLap(surplus);

    const docTbodyH = document.getElementById('doc_tbody_harta');
    if (docTbodyH) {
        let docHtmH = '';
        if (listHarta.length === 0) {
            docHtmH = `<tr><td colspan="3" class="py-2 px-3 text-center text-slate-400 italic">Belum ada rincian aset</td></tr>`;
        } else {
            listHarta.forEach(item => {
                const nom = pNomLap(item.nominal);
                const isTerikat = (item.status === 'terikat');
                docHtmH += `
                    <tr class="${isTerikat ? 'bg-slate-50 text-slate-400' : ''}">
                        <td class="py-1.5 px-3 font-medium text-slate-800">
                            ${escapeHtmlLap(item.nama || 'Aset')}
                            ${isTerikat ? '<span class="text-[9px] text-slate-500 ml-1">(Terikat)</span>' : ''}
                        </td>
                        <td class="py-1.5 px-3 text-center font-semibold ${isTerikat ? 'text-slate-500' : 'text-slate-800'}">
                            ${isTerikat ? 'Terikat' : 'Bebas'}
                        </td>
                        <td class="py-1.5 px-3 text-right font-semibold text-slate-900 tabular-nums">${fNomLap(nom)}</td>
                    </tr>
                `;
            });
        }
        docTbodyH.innerHTML = docHtmH;
    }
    if (document.getElementById('doc_tot_harta_eligible')) document.getElementById('doc_tot_harta_eligible').innerText = fNomLap(totHartaEligible);

    if (document.getElementById('doc_utang_luar')) document.getElementById('doc_utang_luar').innerText = fNomLap(totUtangLuar);
    if (document.getElementById('doc_angs_berjalan')) document.getElementById('doc_angs_berjalan').innerText = `${fNomLap(totAngsBerjalan)}/bln`;
    if (document.getElementById('doc_plafon_baru')) document.getElementById('doc_plafon_baru').innerText = fNomLap(plafonBaru);
    if (document.getElementById('doc_angs_baru')) document.getElementById('doc_angs_baru').innerText = `${fNomLap(estimasiAngsBaru)}/bln`;
    if (document.getElementById('doc_tot_angs_gabungan')) document.getElementById('doc_tot_angs_gabungan').innerText = `${fNomLap(totAngsGabungan)}/bln`;

    if (document.getElementById('doc_kekayaan_bersih')) document.getElementById('doc_kekayaan_bersih').innerText = fNomLap(kekayaanBersih);
    if (document.getElementById('doc_dscr')) document.getElementById('doc_dscr').innerText = `${dscr}x`;
    if (document.getElementById('doc_dsr')) document.getElementById('doc_dsr').innerText = `${dsr}%`;
    if (document.getElementById('doc_dar')) document.getElementById('doc_dar').innerText = `${dar}%`;
    if (document.getElementById('doc_der')) document.getElementById('doc_der').innerText = `${der}x`;
}
window.sinkronkanLaporanKeuangan = sinkronkanLaporanKeuangan;

// Helper Escape HTML
function escapeHtmlLap(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Buka Modal Preview Lembar A4
function bukaModalPreviewLaporan() {
    sinkronkanLaporanKeuangan();
    const modal = document.getElementById('modalPreviewLaporanKeuangan');
    if (modal) {
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }
}
window.bukaModalPreviewLaporan = bukaModalPreviewLaporan;

// Tutup Modal Preview
function tutupModalPreviewLaporan() {
    const modal = document.getElementById('modalPreviewLaporanKeuangan');
    if (modal) {
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }
}
window.tutupModalPreviewLaporan = tutupModalPreviewLaporan;

// Cetak Lembar A4
function cetakDokumenA4() {
    window.print();
}
window.cetakDokumenA4 = cetakDokumenA4;

// Unduh File PDF Langsung ke Komputer
let html2pdfLoaderPromise = null;
function loadHtml2PdfLazy() {
    if (typeof html2pdf !== 'undefined') return Promise.resolve();
    if (html2pdfLoaderPromise) return html2pdfLoaderPromise;
    html2pdfLoaderPromise = new Promise(function(resolve, reject) {
        const s = document.createElement('script');
        s.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
        s.async = true;
        const timer = setTimeout(function() { reject(new Error('html2pdf timeout')); }, 5000);
        s.onload = function() { clearTimeout(timer); resolve(); };
        s.onerror = function() { clearTimeout(timer); reject(new Error('html2pdf load failed')); };
        document.head.appendChild(s);
    });
    return html2pdfLoaderPromise;
}

function unduhDokumenPdfLangsung() {
    const sheet = document.getElementById('printSheetLaporan');
    if (!sheet) return;

    const btn = document.getElementById('btnUnduhPdfModal');
    const label = document.getElementById('labelUnduhModal');
    const oldText = label ? label.innerText : 'Unduh PDF';

    if (label) label.innerText = 'Membuat PDF...';
    if (btn) btn.disabled = true;

    const pdfName = (activeKategoriDebitur === 'usaha') ? 'Laporan_Keuangan_Usaha.pdf' : 'Laporan_Keuangan_Gaji.pdf';

    loadHtml2PdfLazy().then(function() {
        if (typeof html2pdf === 'undefined') {
            throw new Error('html2pdf unavailable');
        }
        const container = document.getElementById('printSheetContainer');
        const prevScrollTop = container ? container.scrollTop : 0;
        if (container) container.scrollTop = 0;

        const opt = {
            margin:       [4, 6, 4, 6],
            filename:     pdfName,
            image:        { type: 'jpeg', quality: 0.98 },
            html2canvas:  { 
                scale: 2, 
                useCORS: true, 
                allowTaint: true,
                logging: false,
                scrollX: 0,
                scrollY: 0
            },
            jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' },
            pagebreak:    { mode: ['avoid-all', 'css', 'legacy'] }
        };

        return html2pdf().set(opt).from(sheet).save().then(function() {
            if (container) container.scrollTop = prevScrollTop;
            if (label) label.innerText = oldText;
            if (btn) btn.disabled = false;
        });
    }).catch(function(err) {
        console.warn('html2pdf dialihkan ke print dialog:', err);
        const container = document.getElementById('printSheetContainer');
        if (container) container.scrollTop = 0;
        if (label) label.innerText = oldText;
        if (btn) btn.disabled = false;
        window.print();
    });
}
window.unduhDokumenPdfLangsung = unduhDokumenPdfLangsung;

// Hook sinkronisasi awal saat dokumen siap
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        sinkronkanLaporanKeuangan();
    }, 350);
});
</script>
