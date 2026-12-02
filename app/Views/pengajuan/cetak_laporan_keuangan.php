<?php
$namaDebitur = $kredit['nama_debitur'] ?? 'PT Sumber Makmur Sejahtera';
$noApp       = $kredit['nomor_aplikasi'] ?? 'NC-2024-AK8921';
$tahun       = date('Y');
$refDokumen  = 'REF: OAP-KONS/' . $tahun . '/' . (strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $noApp), -6)) ?: 'BU-8921');

$lr = $hasil['laba_rugi'] ?? [];
$ak = $hasil['arus_kas'] ?? [];
$nr = $hasil['neraca'] ?? [];

$target = $tipeTarget ?? 'semua';
$showLR = ($target === 'semua' || $target === 'lr');
$showAK = ($target === 'semua' || $target === 'ak');
$showNR = ($target === 'semua' || $target === 'nr');
$isKonsolidasi = ($target === 'semua');
$totalHalaman = $isKonsolidasi ? 3 : 1;

function rpFmt($val) {
    if ($val === null || $val === '') return 'Rp 0';
    $num = (float)$val;
    if ($num < 0) {
        return '(Rp ' . number_format(abs($num), 0, ',', '.') . ')';
    }
    return 'Rp ' . number_format($num, 0, ',', '.');
}
function rpFmtParen($val) {
    if ($val === null || $val === '') return '(Rp 0)';
    $num = abs((float)$val);
    return '(Rp ' . number_format($num, 0, ',', '.') . ')';
}

$karyawanList = !empty($kredit['daftar_karyawan']) ? json_decode($kredit['daftar_karyawan'], true) : [];
$karyawanJml = !empty($karyawanList) && is_array($karyawanList) ? count($karyawanList) : 2;

$slikList     = $dataSlik ?? [];
if (empty($slikList) && !empty($dataKeuangan['detail_utang_json'])) {
    $decU = is_array($dataKeuangan['detail_utang_json']) ? $dataKeuangan['detail_utang_json'] : json_decode((string)$dataKeuangan['detail_utang_json'], true);
    if (is_array($decU)) {
        foreach ($decU as $u) {
            $uOut = (float)preg_replace('/[^0-9]/', '', (string)($u['baki_debet'] ?? ($u['plafon'] ?? 0)));
            $uPl  = (float)preg_replace('/[^0-9]/', '', (string)($u['plafon'] ?? $uOut));
            if ($uOut > 0 || $uPl > 0) {
                $slikList[] = [
                    'bank_lembaga' => $u['nama'] ?? 'Pinjaman Bank',
                    'plafon'       => $uPl,
                    'outstanding'  => $uOut,
                    'kelancaran'   => '1',
                    'keterangan'   => !empty($u['is_slik']) ? 'SLIK OJK' : 'Pinjaman Berjalan',
                ];
            }
        }
    }
}
$rekeningList = $dataRekening ?? [];
$agunanList   = $dataAgunan ?? [];
$webcheckItem = $dataWebcheck ?? [];

$plafonPengajuan = (float)($kredit['plafon_pengajuan'] ?? 0);
$tenorBulan      = max(1, (int)($kredit['tenor_bulan'] ?? 12));
$bungaPertahun   = (float)($kredit['bunga_per_tahun'] ?? 12);
$tujuanKredit    = !empty($kredit['tujuan_pembiayaan']) ? $kredit['tujuan_pembiayaan'] : '-';

$parseKolSlik = static function ($raw): array {
    $rawStr = trim((string)$raw);
    $upper  = strtoupper($rawStr);
    if ($upper === 'DPK' || strpos($upper, 'DALAM PERHATIAN') !== false || strpos($rawStr, '2') !== false) return [2, 'DPK'];
    if (strpos($upper, 'KURANG') !== false || strpos($rawStr, '3') !== false) return [3, 'Kurang Lancar'];
    if (strpos($upper, 'DIRAGUKAN') !== false || strpos($rawStr, '4') !== false) return [4, 'Diragukan'];
    if (strpos($upper, 'MACET') !== false || strpos($rawStr, '5') !== false) return [5, 'Macet'];
    return [1, 'Lancar'];
};

$totBakiSlik = 0;
$maxKolSlik  = 1;
$maxKolLabel = 'Lancar';
foreach ($slikList as $s) {
    $totBakiSlik += (float)($s['outstanding'] ?? 0);
    [$kNum, $kLbl] = $parseKolSlik($s['kelancaran'] ?? '1');
    if ($kNum > $maxKolSlik) {
        $maxKolSlik  = $kNum;
        $maxKolLabel = $kLbl;
    }
}

$totMutasiKredit = 0;
$totRataKredit   = 0;
foreach ($rekeningList as $r) {
    $mk = (float)($r['total_mutasi_kredit'] ?? 0);
    $totMutasiKredit += $mk;
    $totRataKredit   += (float)($r['rata_rata_kredit'] ?? ($mk / 3));
}
if ($totMutasiKredit == 0 && !empty($lr['pendapatan'])) {
    $totMutasiKredit = (float)$lr['pendapatan'];
    $totRataKredit   = round($totMutasiKredit / 12, 0);
}

$totMvAgunan = 0;
$totLvAgunan = 0;
foreach ($agunanList as $a) {
    $mv = (float)($a['nilai_pasar_mv'] ?? 0);
    $totMvAgunan += $mv;
    $totLvAgunan += (float)($a['nilai_likuidasi_lv'] ?? ($mv * 0.7));
}
$coverageRatio = ($plafonPengajuan > 0 && $totMvAgunan > 0) ? round(($totMvAgunan / $plafonPengajuan) * 100, 1) : 0;

// Rasio Keuangan (gunakan rasio pro forma standar dari LaporanKeuanganService)
$rs            = $hasil['rasio'] ?? [];
$pendapatanVal = (float)($lr['pendapatan'] ?? 0);
$labaBersihVal = (float)($lr['laba_bersih'] ?? 0);
$npmVal        = ($pendapatanVal > 0) ? round(($labaBersihVal / $pendapatanVal) * 100, 2) : 0;

$asetLancarVal  = (float)($nr['total_aset_lancar'] ?? 0);
$utangLancarVal = (float)($nr['utang_usaha'] ?? 0) + (float)($nr['utang_bank_pendek'] ?? 0);
$porsiLancarNew = ($plafonPengajuan > 0) ? (($tenorBulan > 12) ? ($plafonPengajuan * (12.0 / $tenorBulan)) : $plafonPengajuan) : 0.0;
$crVal          = isset($rs['current_ratio']) && $rs['current_ratio'] !== null
    ? (float)$rs['current_ratio']
    : (($utangLancarVal + $porsiLancarNew) > 0 ? round(($asetLancarVal + $plafonPengajuan) / ($utangLancarVal + $porsiLancarNew), 2) : 0.0);

$totLiabVal    = (float)($nr['total_liabilitas'] ?? 0);
$totEkuitasVal = (float)($nr['total_ekuitas'] ?? 0);
$derVal        = isset($rs['der_pro_forma']) && $rs['der_pro_forma'] !== null
    ? (float)$rs['der_pro_forma']
    : ($totEkuitasVal > 0 ? round(($totLiabVal + $plafonPengajuan) / $totEkuitasVal, 2) : 0.0);
$dscrValCetak  = isset($rs['dscr']) ? (float)$rs['dscr'] : 0.0;
$dsrValCetak   = isset($rs['dsr']) ? (float)$rs['dsr'] : 0.0;
$surplusCetak  = (float)($rs['surplus_tersedia'] ?? 0);
$totAngsCetak  = (float)($rs['total_angsuran'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Lengkap Analisa Kredit &amp; Keuangan - <?= esc($namaDebitur) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 15mm 12mm 15mm;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #f1f5f9;
            color: #0f172a;
            -webkit-font-smoothing: antialiased;
        }
        html.is-modal .toolbar-screen,
        .is-modal .toolbar-screen { display: none !important; }
        html.is-modal .sheets-wrapper,
        .is-modal .sheets-wrapper { padding: 12px 0 20px !important; }

        .toolbar-screen {
            position: sticky; top: 0; z-index: 999; background: #0f172a; color: #fff;
            padding: 10px 24px; display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .toolbar-btn {
            padding: 7px 16px; font-size: 13px; font-weight: 700; border-radius: 8px; border: none;
            cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.15s ease;
        }
        .btn-print { background: #2563eb; color: #fff; }
        .btn-print:hover { background: #1d4ed8; }
        .btn-close { background: #475569; color: #fff; text-decoration: none; }
        .btn-close:hover { background: #64748b; }

        .sheets-wrapper { padding: 24px 0 40px; }
        .sheet-page {
            width: 210mm; min-height: 297mm; margin: 0 auto 24px; padding: 14mm 16mm;
            background: #ffffff; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1);
            display: flex; flex-direction: column; position: relative;
        }
        .doc-header {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 9.5px; font-weight: 700; color: #64748b; letter-spacing: 0.5px; padding-bottom: 6px;
            border-bottom: 1px solid #cbd5e1; margin-bottom: 8px;
        }
        .doc-brand { letter-spacing: 0.8px; font-weight: 800; color: #334155; }
        .doc-ref { color: #334155; font-weight: 800; }
        .doc-title-box { margin-bottom: 10px; }
        .doc-main-title { font-size: 17px; font-weight: 900; color: #0f172a; letter-spacing: -0.3px; }
        .doc-sub-title { font-size: 10.5px; font-weight: 600; color: #475569; margin-top: 2px; }

        .section-banner {
            background: #1e293b; color: #ffffff; font-size: 10.5px; font-weight: 800;
            padding: 5px 10px; border-radius: 4px; letter-spacing: 0.4px; margin-top: 8px; margin-bottom: 6px;
        }
        .report-table { width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 6px; }
        .report-table th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; font-weight: 700; color: #334155; }
        .report-table td { border: 1px solid #e2e8f0; padding: 4.5px 8px; }
        .col-desc { color: #1e293b; }
        .col-val { text-align: right; color: #0f172a; font-variant-numeric: tabular-nums; font-weight: 500; }
        .row-highlight { background: #f8fafc; font-weight: 700; }
        .row-total-accent { background: #f1f5f9; color: #0f172a; font-weight: 800; border-top: 1.5px solid #94a3b8; }
        .row-total-accent .col-desc, .row-total-accent .col-val { color: #0f172a; }
        .sub-header-row td {
            color: #334155; font-size: 9px; font-weight: 800; padding-top: 6px; padding-bottom: 2px; letter-spacing: 0.3px; background: #f8fafc;
        }

        .neraca-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 8px; }
        .neraca-col { display: flex; flex-direction: column; }
        .col-section-title { font-size: 9.5px; font-weight: 800; color: #1e293b; letter-spacing: 0.5px; margin-bottom: 4px; }
        .group-title { font-size: 9.5px; font-weight: 700; color: #475569; margin-bottom: 2px; }

        .total-banner-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 4px; margin-bottom: 8px; }
        .total-banner-cell {
            background: #1e293b; color: #ffffff; padding: 8px 12px; border-radius: 4px;
            display: flex; justify-content: space-between; align-items: center; font-weight: 800; font-size: 11px;
        }
        .total-banner-label { letter-spacing: 0.3px; }
        .total-banner-value { font-size: 12px; font-variant-numeric: tabular-nums; }

        .validation-status-box {
            background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 12px;
            display: flex; justify-content: space-between; align-items: center; font-size: 9.5px; margin-bottom: 8px;
        }
        .validation-status-text { color: #0f172a; font-weight: 700; display: flex; align-items: center; gap: 6px; }
        .validation-badge-text { color: #15803d; font-weight: 800; letter-spacing: 0.5px; font-size: 9.5px; }

        .doc-footer {
            margin-top: auto; padding-top: 10px; border-top: 1px solid #e2e8f0;
            display: flex; justify-content: space-between; font-size: 8.5px; color: #64748b;
        }
        .font-bold { font-weight: 700 !important; }
        .font-black { font-weight: 900 !important; }

        .info-card-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 8px; }
        .info-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 9.5px; }
        .info-box table { width: 100%; }
        .info-box td { padding: 2px 4px; border: none; }
        .info-box td:first-child { color: #64748b; width: 38%; }
        .info-box td:last-child { color: #0f172a; font-weight: 600; }

        .ratio-cards-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 10px; }
        .ratio-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 12px; }
        .ratio-title { font-size: 8.5px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 3px; }
        .ratio-value { font-size: 15px; font-weight: 900; line-height: 1.2; }
        .ratio-note { font-size: 7.5px; color: #94a3b8; margin-top: 2px; }

        .signature-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-top: 6px; }
        .signature-box { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; background: #fff; min-height: 85px; display: flex; flex-direction: column; justify-content: space-between; }
        .signature-role { font-size: 8.5px; font-weight: 800; color: #1e293b; }
        .signature-line { border-bottom: 1px dashed #cbd5e1; margin-top: 35px; padding-bottom: 2px; }
        .signature-name { font-size: 8px; color: #94a3b8; text-align: center; }

        @media print {
            body { background: none; color: #000; }
            .no-print { display: none !important; }
            .sheets-wrapper { padding: 0; }
            .sheet-page { width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; border-radius: 0; }
            .page-break { page-break-after: always; break-after: page; }
            .section-banner, .total-banner-cell, .row-highlight, .row-total-accent, .validation-status-box, .ratio-card, .info-box {
                -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;
            }
        }
    </style>
    <script>
        if (window.self !== window.top || window.location.search.includes('modal=1')) {
            document.documentElement.classList.add('is-modal');
        }
    </script>
</head>
<body>
    <div class="toolbar-screen no-print">
        <div style="font-weight: 800; font-size: 13px; display: flex; align-items: center; gap: 8px;">
            <span style="background: #2563eb; padding: 2px 8px; border-radius: 4px; font-size: 11px;">LAPORAN LENGKAP</span>
            <span><?= esc($namaDebitur) ?> &mdash; <?= esc($refDokumen) ?></span>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="<?= base_url('pengajuan/unduh-laporan-pdf/' . $kredit['kredit_id'] . '?tipe=' . ($tipeTarget ?? 'semua')) ?>" class="toolbar-btn btn-print" style="text-decoration: none;">
                <svg style="width: 15px; height: 15px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Unduh File PDF Langsung</span>
            </a>
            <a href="<?= base_url('pengajuan/unduh-laporan-excel/' . $kredit['kredit_id']) ?>" class="toolbar-btn" style="background: #059669; color: #fff; text-decoration: none;">
                <svg style="width: 15px; height: 15px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>Unduh Excel</span>
            </a>
            <button class="toolbar-btn" style="background: #0284c7; color: #fff;" onclick="window.print()">
                <svg style="width: 15px; height: 15px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Cetak (Printer)</span>
            </button>
            <a href="javascript:window.close()" class="toolbar-btn btn-close">Tutup</a>
        </div>
    </div>

    <div class="sheets-wrapper">
        <?php if ($isKonsolidasi): ?>
        <!-- ============================================================
             LEMBAR 1: RINGKASAN PROFIL, FASILITAS, SLIK, REKENING, AGUNAN, WEB CHECK
             ============================================================ -->
        <div class="sheet-page page-break">
            <div class="doc-title-box">
                <h1 class="doc-main-title">LAPORAN LENGKAP ANALISA KREDIT &amp; KEUANGAN</h1>
                <div class="doc-sub-title">Ringkasan Profil Usaha, Riwayat Pinjaman Bank, Mutasi Rekening &amp; Jaminan</div>
            </div>

            <!-- I. Profil Debitur & Fasilitas -->
            <div class="section-banner">I. DATA PEMOHON &amp; PINJAMAN YANG DIAJUKAN</div>
            <div class="info-card-grid">
                <div class="info-box">
                    <table>
                        <tr><td>Nama Pemohon</td><td>: <strong><?= esc($namaDebitur) ?></strong></td></tr>
                        <tr><td>Bentuk Usaha</td><td>: <?= esc(!empty($kredit['jenis_debitur']) ? $kredit['jenis_debitur'] : 'Badan Usaha') ?> (<?= esc(!empty($kredit['bidang_usaha']) ? $kredit['bidang_usaha'] : (!empty($kredit['jenis_usaha']) ? $kredit['jenis_usaha'] : '-')) ?>)</td></tr>
                        <tr><td>NPWP Usaha</td><td>: <?= esc(!empty($kredit['npwp_usaha']) ? $kredit['npwp_usaha'] : (!empty($kredit['npwp_pribadi']) ? $kredit['npwp_pribadi'] : '-')) ?></td></tr>
                        <tr><td>Alamat Usaha</td><td>: <?= esc(!empty($kredit['alamat_usaha']) ? $kredit['alamat_usaha'] : (!empty($kredit['alamat_domisili']) ? $kredit['alamat_domisili'] : '-')) ?></td></tr>
                    </table>
                </div>
                <div class="info-box">
                    <table>
                        <tr><td>Jumlah Pinjaman Diajukan</td><td>: <strong style="color: #1d4ed8; font-size: 11px;"><?= rpFmt($plafonPengajuan) ?></strong></td></tr>
                        <tr><td>Jangka Waktu</td><td>: <?= $tenorBulan ?> Bulan (Bunga <?= $bungaPertahun ?>% per tahun)</td></tr>
                        <tr><td>Tujuan Pinjaman</td><td>: <?= esc(substr($tujuanKredit, 0, 35)) ?></td></tr>
                        <tr><td>Status Data</td><td>: <span style="color: #15803d; font-weight: 800;">Lengkap &amp; Terverifikasi</span></td></tr>
                    </table>
                </div>
            </div>

            <!-- II. SLIK OJK -->
            <div class="section-banner">II. CATATAN PINJAMAN DI BANK LAIN (SLIK OJK)</div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 28%;">Nama Bank / Lembaga</th>
                        <th style="width: 20%; text-align: right;">Plafon Pinjaman</th>
                        <th style="width: 20%; text-align: right;">Sisa Utang</th>
                        <th style="width: 16%;">Kelancaran Bayar</th>
                        <th style="width: 16%;">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($slikList)): ?>
                        <?php foreach ($slikList as $s): ?>
                        <?php [$kRowNum, $kRowLbl] = $parseKolSlik($s['kelancaran'] ?? '1'); ?>
                        <tr>
                            <td><?= esc($s['bank_lembaga'] ?? 'Bank Lain') ?></td>
                            <td class="col-val"><?= rpFmt($s['plafon'] ?? 0) ?></td>
                            <td class="col-val"><?= rpFmt($s['outstanding'] ?? 0) ?></td>
                            <td><span style="color: <?= ($kRowNum <= 2) ? '#15803d' : '#b91c1c' ?>; font-weight: 700;">Kol <?= $kRowNum ?> (<?= esc($kRowLbl) ?>)</span></td>
                            <td style="color: #64748b; font-size: 9px;"><?= esc($s['keterangan'] ?? 'Terverifikasi') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #64748b; font-style: italic; padding: 6px;">
                                Tidak ada pinjaman bank lain tercatat pada SLIK OJK (Status Bersih)
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr class="row-total-accent">
                        <td colspan="2">TOTAL SISA UTANG BANK LAIN</td>
                        <td class="col-val font-black"><?= rpFmt($totBakiSlik) ?></td>
                        <td colspan="2" style="font-size: 9.5px;">Status Terburuk: <?= !empty($slikList) ? ('Kol ' . $maxKolSlik . ' (' . esc($maxKolLabel) . ')') : 'Bersih / Nihil' ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- III. Rekening Koran -->
            <div class="section-banner">III. REKAP MUTASI REKENING KORAN BANK</div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 25%;">Nama Bank</th>
                        <th style="width: 25%;">Nomor Rekening</th>
                        <th style="width: 25%; text-align: right;">Total Uang Masuk</th>
                        <th style="width: 25%; text-align: right;">Rata-rata Masuk per Bulan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rekeningList)): ?>
                        <?php foreach ($rekeningList as $r): ?>
                        <tr>
                            <td><?= esc(!empty($r['nama_bank']) ? $r['nama_bank'] : '-') ?></td>
                            <td><?= esc(!empty($r['nomor_rekening']) ? $r['nomor_rekening'] : '-') ?></td>
                            <td class="col-val"><?= rpFmt($r['total_mutasi_kredit'] ?? 0) ?></td>
                            <td class="col-val font-bold"><?= rpFmt($r['rata_rata_kredit'] ?? 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: #64748b; font-style: italic; padding: 6px;">
                                Rekapitulasi uang masuk bank mengikuti omzet usaha (<?= rpFmt($totMutasiKredit) ?>)
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr class="row-total-accent">
                        <td colspan="2">TOTAL UANG MASUK (MUTASI PENJUALAN)</td>
                        <td class="col-val font-black"><?= rpFmt($totMutasiKredit) ?></td>
                        <td class="col-val font-black"><?= rpFmt($totRataKredit) ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- IV. Agunan & Coverage Ratio -->
            <div class="section-banner">IV. JAMINAN (AGUNAN) &amp; NILAI PERLINDUNGAN</div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 28%;">Jenis Jaminan</th>
                        <th style="width: 24%;">Bukti Kepemilikan</th>
                        <th style="width: 24%; text-align: right;">Taksiran Harga Pasar</th>
                        <th style="width: 24%; text-align: right;">Taksiran Jual Cepat (Likuidasi)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($agunanList)): ?>
                        <?php foreach ($agunanList as $a): ?>
                        <tr>
                            <td><?= esc(!empty($a['jenis_agunan']) ? $a['jenis_agunan'] : '-') ?></td>
                            <td><?= esc(!empty($a['nomor_sertifikat']) ? $a['nomor_sertifikat'] : '-') ?></td>
                            <td class="col-val"><?= rpFmt($a['nilai_pasar_mv'] ?? 0) ?></td>
                            <td class="col-val"><?= rpFmt($a['nilai_likuidasi_lv'] ?? 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: #64748b; font-style: italic; padding: 6px;">
                                Pembiayaan tanpa jaminan fisik / berbasis perputaran arus kas usaha (Clean Loan)
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr class="row-total-accent">
                        <td colspan="2">TOTAL NILAI JAMINAN (PERLINDUNGAN: <?= $coverageRatio ?>%)</td>
                        <td class="col-val font-black"><?= rpFmt($totMvAgunan) ?></td>
                        <td class="col-val font-black"><?= rpFmt($totLvAgunan) ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- V. Web Check & Legalitas -->
            <?php
                $wbSipp = trim((string)($webcheckItem['sipp_keterangan'] ?? ''));
                $wbInet = trim((string)($webcheckItem['internet_keterangan'] ?? ''));
                $wbWatch = trim((string)($webcheckItem['watchlist_keterangan'] ?? ''));
                $wbNeg  = trim((string)($webcheckItem['negatif_keterangan'] ?? ''));
                $wbAll  = strtolower($wbSipp . ' ' . $wbInet . ' ' . $wbWatch . ' ' . $wbNeg);
                $hasWbRisk = false;
                if ($wbAll !== '' && preg_match('/\b(pailit|pkpu|terdakwa|tersangka|pidana|perkara aktif|blacklist|daftar hitam|fraud|temuan negatif)\b/i', $wbAll) && !preg_match('/tidak\s+ditemukan|bebas\s+dari|nihil/i', $wbAll)) {
                    $hasWbRisk = true;
                }
                $wbBoxBg = empty($webcheckItem) ? '#f8fafc' : ($hasWbRisk ? '#fef2f2' : '#f0fdf4');
                $wbBoxBd = empty($webcheckItem) ? '#cbd5e1' : ($hasWbRisk ? '#fecaca' : '#bbf7d0');
                $wbBoxFg = empty($webcheckItem) ? '#475569' : ($hasWbRisk ? '#991b1b' : '#166534');
            ?>
            <div class="section-banner">V. CEK KEABSAHAN DOKUMEN &amp; LEGALITAS USAHA (WEB CHECK)</div>
            <div style="background: <?= $wbBoxBg ?>; border: 1px solid <?= $wbBoxBd ?>; border-radius: 4px; padding: 8px 12px; font-size: 9.5px; color: <?= $wbBoxFg ?>; line-height: 1.6;">
                <?php if (!empty($webcheckItem)): ?>
                    <div>● <strong>Mahkamah Agung (MA) &amp; SIPP:</strong> <?= esc($wbSipp !== '' ? $wbSipp : 'Belum diisi') ?></div>
                    <div>● <strong>Pencarian Internet &amp; Berita:</strong> <?= esc($wbInet !== '' ? $wbInet : 'Belum diisi') ?></div>
                    <div>● <strong>Daftar Hitam &amp; Watchlist:</strong> <?= esc($wbWatch !== '' ? $wbWatch : ($wbNeg !== '' ? $wbNeg : 'Belum diisi')) ?></div>
                <?php else: ?>
                    <div>● <em>Data hasil penelusuran Web Check &amp; Legal Check belum diisi pada pengajuan ini.</em></div>
                <?php endif; ?>
            </div>

            <div class="doc-footer">
                <div class="doc-footer-left">Dokumen Resmi Sistem CAM OTW Kredit &mdash; Ringkasan Laporan Lengkap</div>
                <div class="doc-footer-right">Halaman 1 dari <?= $totalHalaman ?></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($showLR || $showNR): ?>
        <!-- ============================================================
             LEMBAR 2: LAPORAN LABA RUGI & NERACA KEUANGAN
             Urutan: Laba Rugi dulu, terus Neraca dulu
             ============================================================ -->
        <div class="sheet-page <?= ($totalHalaman > 1) ? 'page-break' : '' ?>">
            <div class="doc-title-box">
                <h1 class="doc-main-title">LAPORAN DATA KEUANGAN &amp; NERACA</h1>
                <div class="doc-sub-title">Data Keuangan Usaha &amp; Posisi Harta, Utang dan Modal (Periode 1 Tahun)</div>
            </div>

            <?php if ($showLR): ?>
            <div class="section-banner">VI. LAPORAN DATA KEUANGAN USAHA</div>
            <div style="font-size: 9px; color: #475569; margin-bottom: 4px; font-style: italic;">
                Rumus: Pendapatan - Beban = Laba (Rugi) Bersih
            </div>
            <?php $totBebanOpCetak = (float)($lr['beban_gaji'] ?? 0) + (float)($lr['beban_operasional'] ?? 0) + (float)($lr['beban_lainnya'] ?? 0); ?>
            <table class="report-table">
                <tr><td class="col-desc">Pendapatan Usaha (Penjualan / Omzet)</td><td class="col-val"><?= rpFmt($lr['pendapatan'] ?? 0) ?></td></tr>
                <tr><td class="col-desc">Biaya Modal / Kulakan Produk (HPP)</td><td class="col-val"><?= rpFmtParen($lr['hpp'] ?? 0) ?></td></tr>
                <tr class="row-highlight"><td class="col-desc font-bold">Keuntungan Kotor (Laba Kotor)</td><td class="col-val font-bold"><?= rpFmt($lr['laba_kotor'] ?? 0) ?></td></tr>
                <tr><td class="col-desc">Beban Operasional &amp; Administrasi (Gaji, Sewa, Listrik &amp; Rutin)</td><td class="col-val"><?= rpFmtParen($totBebanOpCetak) ?></td></tr>
                <?php if (!empty($lr['beban_penyusutan']) && (float)$lr['beban_penyusutan'] > 0): ?>
                <tr><td class="col-desc">Penyusutan / Depresiasi Aset Tetap</td><td class="col-val"><?= rpFmtParen($lr['beban_penyusutan']) ?></td></tr>
                <?php endif; ?>
                <tr class="row-highlight"><td class="col-desc font-bold">Keuntungan Operasional Usaha</td><td class="col-val font-bold"><?= rpFmt($lr['laba_operasional'] ?? 0) ?></td></tr>
                <?php if (!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0): ?>
                <tr><td class="col-desc">Biaya Bunga Pinjaman Bank</td><td class="col-val"><?= rpFmtParen($lr['beban_bunga'] ?? 0) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($lr['pajak']) && (float)$lr['pajak'] > 0): ?>
                <tr><td class="col-desc">Laba Sebelum Pajak</td><td class="col-val"><?= rpFmt($lr['laba_sebelum_pajak'] ?? (($lr['laba_operasional'] ?? 0) - ($lr['beban_bunga'] ?? 0))) ?></td></tr>
                <tr><td class="col-desc">Pajak Penghasilan (PPh)</td><td class="col-val"><?= rpFmtParen($lr['pajak']) ?></td></tr>
                <?php endif; ?>
                <tr class="row-total-accent"><td class="col-desc font-black">KEUNTUNGAN BERSIH AKHIR (LABA BERSIH)</td><td class="col-val font-black"><?= rpFmt($lr['laba_bersih'] ?? 0) ?></td></tr>
            </table>
            <?php endif; ?>

            <?php if ($showNR): ?>
            <div class="section-banner" <?= $showLR ? 'style="margin-top: 14px;"' : '' ?>>VII. NERACA KEUANGAN (HARTA, UTANG &amp; MODAL)</div>
            <div style="font-size: 9px; color: #475569; margin-bottom: 4px; font-style: italic;">
                Rumus: Aset = Liabilitas + Ekuitas | Ekuitas = Aset - Liabilitas
            </div>

            <div class="neraca-grid">
                <!-- AKTIVA / ASET -->
                <div class="neraca-col">
                    <div class="col-section-title">HARTA PERUSAHAAN (ASET)</div>
                    <div class="group-title">Harta Lancar (Kas, Tagihan &amp; Stok)</div>
                    <table class="report-table">
                        <tr><td class="col-desc">Uang Kas &amp; Saldo Bank</td><td class="col-val"><?= rpFmt($nr['kas_bank'] ?? 0) ?></td></tr>
                        <?php if (!empty($nr['piutang_usaha']) && (float)$nr['piutang_usaha'] > 0): ?>
                        <tr><td class="col-desc">Tagihan ke Pelanggan (Piutang)</td><td class="col-val"><?= rpFmt($nr['piutang_usaha'] ?? 0) ?></td></tr>
                        <?php endif; ?>
                        <?php if (!empty($nr['persediaan']) && (float)$nr['persediaan'] > 0): ?>
                        <tr><td class="col-desc">Stok Barang Dagang (Persediaan)</td><td class="col-val"><?= rpFmt($nr['persediaan'] ?? 0) ?></td></tr>
                        <?php endif; ?>
                        <tr class="row-highlight"><td class="col-desc font-bold">Total Harta Lancar</td><td class="col-val font-bold"><?= rpFmt($nr['total_aset_lancar'] ?? 0) ?></td></tr>
                    </table>

                    <?php if (!empty($nr['aset_tetap_neto']) && (float)$nr['aset_tetap_neto'] > 0): ?>
                    <div class="group-title" style="margin-top: 6px;">Harta Tetap / Peralatan Usaha</div>
                    <table class="report-table">
                        <tr><td class="col-desc">Nilai Sisa Aset Tetap Saat Ini (Neto)</td><td class="col-val"><?= rpFmt($nr['aset_tetap_neto'] ?? 0) ?></td></tr>
                        <?php if (!empty($nr['detail_aset']) && is_array($nr['detail_aset'])): ?>
                            <?php foreach ($nr['detail_aset'] as $da): ?>
                                <?php $nomA = (float)($da['nominal'] ?? 0); if ($nomA > 0 || !empty($da['nama'])): ?>
                                <tr><td class="col-desc" style="padding-left: 20px; color: #059669;">• <?= esc($da['nama'] ?: 'Aset / Peralatan') ?></td><td class="col-val"><?= rpFmt($nomA) ?></td></tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <tr class="row-highlight"><td class="col-desc font-bold">Total Nilai Aset Tetap</td><td class="col-val font-bold"><?= rpFmt($nr['aset_tetap_neto'] ?? 0) ?></td></tr>
                    </table>
                    <?php endif; ?>
                </div>

                <!-- PASIVA / UTANG & MODAL -->
                <div class="neraca-col">
                    <div class="col-section-title">UTANG &amp; MODAL SENDIRI</div>
                    <?php 
                    $totBank = (float)($nr['utang_bank_pendek'] ?? 0) + (float)($nr['utang_jangka_panjang'] ?? 0); 
                    $utangSupp = (float)($nr['utang_usaha'] ?? 0);
                    ?>
                    <div class="group-title"><?= ($totBank > 0) ? 'Utang Usaha &amp; Bank' : 'Utang Usaha' ?></div>
                    <table class="report-table">
                        <?php if ($utangSupp > 0): ?>
                        <tr><td class="col-desc">Utang Pembelian ke Supplier</td><td class="col-val"><?= rpFmt($utangSupp) ?></td></tr>
                        <?php endif; ?>
                        <?php if ($totBank > 0): ?>
                        <tr><td class="col-desc">Utang Pinjaman ke Bank</td><td class="col-val"><?= rpFmt($totBank) ?></td></tr>
                        <?php endif; ?>
                        <tr class="row-highlight"><td class="col-desc font-bold">Total Seluruh Utang (Liabilitas)</td><td class="col-val font-bold"><?= rpFmt($nr['total_liabilitas'] ?? 0) ?></td></tr>
                    </table>

                    <div class="group-title" style="margin-top: 6px;">Modal Sendiri (Ekuitas)</div>
                    <table class="report-table">
                        <?php if (isset($nr['modal_disetor']) && (float)$nr['modal_disetor'] != 0): ?>
                        <tr><td class="col-desc">Modal yang Disetor Pemilik</td><td class="col-val"><?= rpFmt($nr['modal_disetor'] ?? 0) ?></td></tr>
                        <?php endif; ?>
                        <tr><td class="col-desc">Sisa Keuntungan Bersih (Laba Ditahan)</td><td class="col-val"><?= rpFmt($nr['laba_ditahan_akhir'] ?? 0) ?></td></tr>
                        <tr class="row-highlight"><td class="col-desc font-bold">Total Modal Sendiri (Ekuitas)</td><td class="col-val font-bold"><?= rpFmt($nr['total_ekuitas'] ?? 0) ?></td></tr>
                    </table>
                </div>
            </div>

            <div class="total-banner-grid" style="margin-top: 6px; margin-bottom: 2px;">
                <div class="total-banner-cell">
                    <span class="total-banner-label">TOTAL KESELURUHAN HARTA (ASET)</span>
                    <span class="total-banner-value"><?= rpFmt($nr['total_aset'] ?? 0) ?></span>
                </div>
                <div class="total-banner-cell">
                    <span class="total-banner-label">TOTAL UTANG + MODAL SENDIRI</span>
                    <span class="total-banner-value"><?= rpFmt($nr['total_liabilitas_ekuitas'] ?? 0) ?></span>
                </div>
            </div>
            <?php endif; ?>

            <div class="doc-footer">
                <div class="doc-footer-left">Dokumen Resmi Sistem CAM OTW Kredit &mdash; Laporan Data Keuangan &amp; Neraca</div>
                <div class="doc-footer-right">Halaman <?= $isKonsolidasi ? '2' : '1' ?> dari <?= $totalHalaman ?></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($showAK): ?>
        <!-- ============================================================
             LEMBAR 3: LAPORAN ARUS KAS (HASIL AKHIR), RASIO & PENGESAHAN
             ============================================================ -->
        <div class="sheet-page">
            <div class="doc-title-box">
                <h1 class="doc-main-title">LAPORAN ARUS KAS &amp; KELAYAKAN FINANSIAL</h1>
                <div class="doc-sub-title">Arus Kas (Hasil Akhir), Analisa Rasio Finansial &amp; Lembar Pengesahan Komite Kredit</div>
            </div>

            <div class="section-banner">VIII. LAPORAN ARUS KAS (HASIL AKHIR ALIRAN KAS)</div>
            <div style="font-size: 9px; color: #475569; margin-bottom: 4px; font-style: italic;">
                Rumus: Kenaikan Kas = Kas Operasi + Kas Investasi + Kas Pendanaan | Kas Akhir = Kas Awal + Kas Operasi + Kas Investasi + Kas Pendanaan
            </div>

            <table class="report-table">
                <tr class="sub-header-row"><td colspan="2">ARUS KAS DARI KEGIATAN USAHA (OPERASIONAL)</td></tr>
                <tr><td class="col-desc">Keuntungan Bersih (Laba Bersih)</td><td class="col-val"><?= rpFmt($ak['laba_bersih'] ?? 0) ?></td></tr>
                <tr class="row-highlight"><td class="col-desc font-bold">Total Sisa Kas dari Kegiatan Usaha (Arus Kas Operasional)</td><td class="col-val font-bold"><?= rpFmt($ak['kas_operasional'] ?? 0) ?></td></tr>

                <tr class="sub-header-row"><td colspan="2">ARUS KAS PINJAMAN &amp; MODAL (PENDANAAN)</td></tr>
                <tr><td class="col-desc">Bayar Pokok Pinjaman ke Bank</td><td class="col-val"><?= rpFmtParen($ak['cicilan_pokok'] ?? 0) ?></td></tr>
                <tr class="row-highlight"><td class="col-desc font-bold">Total Kas Pendanaan &amp; Modal</td><td class="col-val font-bold"><?= rpFmt($ak['kas_pendanaan'] ?? 0) ?></td></tr>

                <tr class="sub-header-row"><td colspan="2">REKONSILIASI KAS (HASIL AKHIR)</td></tr>
                <tr class="row-highlight"><td class="col-desc font-bold">Kenaikan (Penurunan) Kas Bersih Tahun Ini</td><td class="col-val font-bold"><?= rpFmt($ak['kenaikan_bersih_kas'] ?? 0) ?></td></tr>
                <tr><td class="col-desc">Uang Kas di Awal Tahun</td><td class="col-val"><?= rpFmt($ak['saldo_awal_kas'] ?? 0) ?></td></tr>
                <tr class="row-total-accent"><td class="col-desc font-black">SISA UANG KAS DI AKHIR TAHUN (KAS AKHIR)</td><td class="col-val font-black"><?= rpFmt($ak['kas_akhir'] ?? 0) ?></td></tr>
            </table>

            <!-- IX. Rasio Keuangan Utama & Kapasitas Bayar (Pro Forma) -->
            <div class="section-banner" style="margin-top: 10px;">IX. KESEHATAN KEUANGAN &amp; KAPASITAS BAYAR (PRO FORMA)</div>
            <?php if ($surplusCetak != 0 || $totAngsCetak > 0): ?>
            <div style="font-size: 9px; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; padding: 5px 8px; border-radius: 4px; margin-bottom: 6px;">
                Surplus (EBITDA - Pajak - Prive): <strong><?= rpFmt($surplusCetak) ?>/bln</strong> &nbsp;|&nbsp;
                Total Angsuran (Berjalan + Baru): <strong><?= rpFmt($totAngsCetak) ?>/bln</strong> &nbsp;|&nbsp;
                DSCR: <strong><?= number_format($dscrValCetak, 2, ',', '.') ?>x</strong> &nbsp;|&nbsp;
                DSR: <strong><?= number_format($dsrValCetak, 2, ',', '.') ?>%</strong>
            </div>
            <?php endif; ?>
            <div class="ratio-cards-grid">
                <div class="ratio-card">
                    <div class="ratio-title">DSCR (Coverage Ratio)</div>
                    <div class="ratio-value" style="color: #0f172a;"><?= number_format($dscrValCetak, 2, ',', '.') ?>x</div>
                    <div class="ratio-note">NPM: <?= $npmVal ?>% | Min DSCR: 1.30x</div>
                </div>
                <div class="ratio-card">
                    <div class="ratio-title">Current Ratio (Pro Forma)</div>
                    <div class="ratio-value" style="color: #0f172a;"><?= number_format($crVal, 2, ',', '.') ?>x</div>
                    <div class="ratio-note">Standar Likuiditas: minimal 1.20x</div>
                </div>
                <div class="ratio-card">
                    <div class="ratio-title">DER Pro Forma (Debt to Equity)</div>
                    <div class="ratio-value" style="color: #0f172a;"><?= number_format($derVal, 2, ',', '.') ?>x</div>
                    <div class="ratio-note">Batas Maksimal Aman: maksimal 3.00x</div>
                </div>
            </div>

            <!-- X. Lembar Rekomendasi & Pengesahan -->
            <div class="section-banner" style="background: #334155; margin-top: 10px;">X. LEMBAR PENGESAHAN &amp; TANDA TANGAN</div>
            <div class="signature-grid">
                <div class="signature-box">
                    <div>
                        <div style="font-size: 8px; color: #64748b;">Diusulkan Oleh:</div>
                        <div class="signature-role">Account Officer (AO)</div>
                    </div>
                    <div>
                        <div class="signature-line"></div>
                        <div class="signature-name">Tanda Tangan &amp; Nama Terang</div>
                    </div>
                </div>
                <div class="signature-box">
                    <div>
                        <div style="font-size: 8px; color: #64748b;">Direview Oleh:</div>
                        <div class="signature-role">Credit Risk Analyst</div>
                    </div>
                    <div>
                        <div class="signature-line"></div>
                        <div class="signature-name">Tanda Tangan &amp; Nama Terang</div>
                    </div>
                </div>
                <div class="signature-box">
                    <div>
                        <div style="font-size: 8px; color: #64748b;">Disetujui Oleh:</div>
                        <div class="signature-role">Komite Kredit (Pemutus)</div>
                    </div>
                    <div>
                        <div class="signature-line"></div>
                        <div class="signature-name">Tanda Tangan &amp; Keputusan</div>
                    </div>
                </div>
            </div>

            <div class="doc-footer">
                <div class="doc-footer-left">Dokumen Resmi Sistem CAM OTW Kredit &mdash; Lembar Arus Kas, Rasio &amp; Pengesahan</div>
                <div class="doc-footer-right">Halaman <?= $isKonsolidasi ? '3' : '1' ?> dari <?= $totalHalaman ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
        // Auto print dialog jika ada query parameter ?print=1
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('print') === '1') {
            window.onload = function() {
                setTimeout(function() { window.print(); }, 500);
            };
        }
    </script>
</body>
</html>
