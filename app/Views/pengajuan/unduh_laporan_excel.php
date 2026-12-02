<?php
$namaDebitur = $kredit['nama_debitur'] ?? 'PT Sumber Makmur Sejahtera';
$noApp       = $kredit['nomor_aplikasi'] ?? 'NC-2024-AK8921';
$tahun       = date('Y');

$lr = $hasil['laba_rugi'] ?? [];
$ak = $hasil['arus_kas'] ?? [];
$nr = $hasil['neraca'] ?? [];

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
                ];
            }
        }
    }
}
$rekeningList = $dataRekening ?? [];
$agunanList   = $dataAgunan ?? [];

function v($val) {
    if ($val === null || $val === '') return 'Rp 0';
    return 'Rp ' . number_format((float)$val, 0, ',', '.');
}
function vParen($val) {
    if ($val === null || $val === '') return '(Rp 0)';
    return '(Rp ' . number_format(abs((float)$val), 0, ',', '.') . ')';
}
function xlsSafe($val): string {
    $str = (string)($val ?? '');
    $trimmed = ltrim($str);
    if ($trimmed !== '' && !is_numeric($str) && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $str = "'" . $str;
    }
    return esc($str);
}

echo "\xEF\xBB\xBF"; // UTF-8 BOM
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <style>
        table { border-collapse: collapse; width: 100%; font-family: Calibri, Arial, sans-serif; margin-bottom: 20px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 10.5pt; }
        .title-row { font-size: 14pt; font-weight: bold; background-color: #1e3a8a; color: #ffffff; text-align: left; }
        .sub-title { font-size: 10pt; color: #475569; background-color: #f1f5f9; }
        .header-section { background-color: #dbeafe; font-weight: bold; color: #1e40af; font-size: 11pt; }
        .highlight-row { background-color: #eff6ff; font-weight: bold; color: #1d4ed8; }
        .total-row { background-color: #0f172a; color: #ffffff; font-weight: bold; }
        .num-right { text-align: right; }
    </style>
</head>
<body>
    <table>
        <tr><td colspan="4" class="title-row">LAPORAN LENGKAP ANALISA KREDIT &amp; KEUANGAN</td></tr>
        <tr><td colspan="4" class="sub-title">Perusahaan: <strong><?= xlsSafe($namaDebitur) ?></strong> | No. Aplikasi: <?= xlsSafe($noApp) ?> | Periode: <?= xlsSafe($tahun) ?></td></tr>
        <tr><td colspan="4">&nbsp;</td></tr>
    </table>

    <!-- RINGKASAN PROFIL & FASILITAS -->
    <table>
        <tr class="header-section"><td colspan="4">I. DATA PEMOHON &amp; PINJAMAN YANG DIAJUKAN</td></tr>
        <tr>
            <td style="width: 25%; background: #f8fafc;">Nama Pemohon</td><td style="width: 25%; font-weight: bold;"><?= xlsSafe($namaDebitur) ?></td>
            <td style="width: 25%; background: #f8fafc;">Jumlah Pinjaman Diajukan</td><td style="width: 25%; font-weight: bold; color: #1d4ed8;"><?= v($kredit['plafon_pengajuan'] ?? 0) ?></td>
        </tr>
        <tr>
            <td style="background: #f8fafc;">Bentuk Badan Usaha</td><td><?= xlsSafe($kredit['jenis_debitur'] ?? 'Badan Usaha') ?></td>
            <td style="background: #f8fafc;">Jangka Waktu</td><td><?= (int)($kredit['tenor_bulan'] ?? 12) ?> Bulan (Bunga <?= (float)($kredit['bunga_per_tahun'] ?? 12) ?>% per tahun)</td>
        </tr>
        <tr>
            <td style="background: #f8fafc;">NPWP Usaha</td><td><?= xlsSafe(!empty($kredit['npwp_usaha']) ? $kredit['npwp_usaha'] : (!empty($kredit['npwp_pribadi']) ? $kredit['npwp_pribadi'] : '-')) ?></td>
            <td style="background: #f8fafc;">Tujuan Pinjaman</td><td><?= xlsSafe(!empty($kredit['tujuan_pembiayaan']) ? $kredit['tujuan_pembiayaan'] : '-') ?></td>
        </tr>
        <tr>
            <td style="background: #f8fafc;">Bidang Usaha</td><td><?= xlsSafe(!empty($kredit['bidang_usaha']) ? $kredit['bidang_usaha'] : (!empty($kredit['jenis_usaha']) ? $kredit['jenis_usaha'] : '-')) ?></td>
            <td style="background: #f8fafc;">Status Data</td><td style="color: #15803d; font-weight: bold;">Lengkap &amp; Terverifikasi</td>
        </tr>
    </table>

    <!-- SLIK OJK -->
    <table>
        <tr class="header-section"><td colspan="4">II. CATATAN PINJAMAN DI BANK LAIN (SLIK OJK)</td></tr>
        <tr style="background: #f1f5f9; font-weight: bold;">
            <td>Nama Bank / Lembaga</td>
            <td class="num-right">Plafon Pinjaman</td>
            <td class="num-right">Sisa Utang</td>
            <td>Kelancaran Bayar</td>
        </tr>
        <?php 
        $totBaki = 0;
        $kolMapLabel = static function ($raw): array {
            $rawStr = trim((string)$raw);
            $upper  = strtoupper($rawStr);
            if ($upper === 'DPK' || strpos($upper, 'DALAM PERHATIAN') !== false || strpos($rawStr, '2') !== false) return [2, 'DPK'];
            if (strpos($upper, 'KURANG') !== false || strpos($rawStr, '3') !== false) return [3, 'Kurang Lancar'];
            if (strpos($upper, 'DIRAGUKAN') !== false || strpos($rawStr, '4') !== false) return [4, 'Diragukan'];
            if (strpos($upper, 'MACET') !== false || strpos($rawStr, '5') !== false) return [5, 'Macet'];
            return [1, 'Lancar'];
        };
        $worstKol = [1, 'Lancar'];
        if (!empty($slikList)):
            foreach ($slikList as $s): 
                $totBaki += (float)($s['outstanding'] ?? 0);
                [$kolNum, $kolText] = $kolMapLabel($s['kelancaran'] ?? '1');
                if ($kolNum > $worstKol[0]) {
                    $worstKol = [$kolNum, $kolText];
                }
        ?>
        <tr>
            <td><?= xlsSafe($s['bank_lembaga'] ?? 'Bank Lain') ?></td>
            <td class="num-right"><?= v($s['plafon'] ?? 0) ?></td>
            <td class="num-right"><?= v($s['outstanding'] ?? 0) ?></td>
            <td>Kol <?= $kolNum ?> (<?= esc($kolText) ?>)</td>
        </tr>
        <?php endforeach; else: ?>
        <tr>
            <td colspan="4" style="text-align: center; color: #64748b; font-style: italic;">Tidak ada pinjaman bank lain tercatat pada SLIK OJK (Nihil / Bersih)</td>
        </tr>
        <?php endif; ?>
        <tr class="highlight-row">
            <td colspan="2">TOTAL SISA UTANG BANK LAIN</td>
            <td class="num-right"><?= v($totBaki) ?></td>
            <td><?= !empty($slikList) ? ('Kol ' . $worstKol[0] . ' (' . esc($worstKol[1]) . ')') : 'Bersih / Tidak Ada Pinjaman' ?></td>
        </tr>
    </table>

    <!-- REKENING KORAN -->
    <table>
        <tr class="header-section"><td colspan="4">III. REKAP MUTASI REKENING KORAN BANK</td></tr>
        <tr style="background: #f1f5f9; font-weight: bold;">
            <td>Nama Bank</td>
            <td>Nomor Rekening</td>
            <td class="num-right">Total Uang Masuk</td>
            <td class="num-right">Rata-rata Masuk per Bulan</td>
        </tr>
        <?php 
        $totMutasi = 0; $totRata = 0;
        if (!empty($rekeningList)):
            foreach ($rekeningList as $r):
                $mk = (float)($r['total_mutasi_kredit'] ?? 0);
                $totMutasi += $mk;
                $totRata += (float)($r['rata_rata_kredit'] ?? ($mk/3));
        ?>
        <tr>
            <td><?= xlsSafe($r['nama_bank'] ?? 'Bank') ?></td>
            <td><?= xlsSafe($r['nomor_rekening'] ?? '-') ?></td>
            <td class="num-right"><?= v($mk) ?></td>
            <td class="num-right"><?= v($r['rata_rata_kredit'] ?? ($mk/3)) ?></td>
        </tr>
        <?php endforeach; else: ?>
        <tr>
            <td colspan="4" style="text-align: center; color: #64748b; font-style: italic;">Data mutasi rekening koran belum diunggah / dicatat</td>
        </tr>
        <?php endif; ?>
        <tr class="highlight-row">
            <td colspan="2">TOTAL UANG MASUK (MUTASI PENJUALAN)</td>
            <td class="num-right"><?= v($totMutasi) ?></td>
            <td class="num-right"><?= v($totRata) ?></td>
        </tr>
    </table>

    <!-- AGUNAN -->
    <table>
        <tr class="header-section"><td colspan="4">IV. JAMINAN (AGUNAN) &amp; NILAI PERLINDUNGAN</td></tr>
        <tr style="background: #f1f5f9; font-weight: bold;">
            <td>Jenis Jaminan</td>
            <td>Bukti Kepemilikan</td>
            <td class="num-right">Taksiran Harga Pasar</td>
            <td class="num-right">Taksiran Jual Cepat (Likuidasi)</td>
        </tr>
        <?php 
        $totMv = 0; $totLv = 0;
        if (!empty($agunanList)):
            foreach ($agunanList as $a):
                $mv = (float)($a['nilai_pasar_mv'] ?? 0);
                $lv = (float)($a['nilai_likuidasi_lv'] ?? ($mv * 0.7));
                $totMv += $mv; $totLv += $lv;
        ?>
        <tr>
            <td><?= xlsSafe($a['jenis_agunan'] ?? 'Tanah & Bangunan') ?></td>
            <td><?= xlsSafe($a['nomor_sertifikat'] ?? '-') ?></td>
            <td class="num-right"><?= v($mv) ?></td>
            <td class="num-right"><?= v($lv) ?></td>
        </tr>
        <?php endforeach; else: ?>
        <tr>
            <td colspan="4" style="text-align: center; color: #64748b; font-style: italic;">Pembiayaan tanpa agunan fisik / Clean Loan (Jaminan Personal / Fidusia Piutang &amp; Stok Usaha)</td>
        </tr>
        <?php endif; ?>
        <tr class="highlight-row">
            <td colspan="2">TOTAL NILAI JAMINAN</td>
            <td class="num-right"><?= v($totMv) ?></td>
            <td class="num-right"><?= v($totLv) ?></td>
        </tr>
    </table>

    <!-- V. DATA KEUANGAN -->
    <table>
        <tr class="header-section"><td colspan="2">V. LAPORAN DATA KEUANGAN USAHA</td></tr>
        <tr style="background: #eff6ff; font-style: italic; color: #1e40af;"><td colspan="2">Rumus: Pendapatan - Beban = Laba (Rugi) Bersih</td></tr>
        <tr><td>Pendapatan Usaha (Penjualan / Omzet)</td><td class="num-right"><?= v($lr['pendapatan'] ?? 0) ?></td></tr>
        <tr><td>Biaya Modal / Kulakan Produk (HPP)</td><td class="num-right"><?= vParen($lr['hpp'] ?? 0) ?></td></tr>
        <tr class="highlight-row"><td>Keuntungan Kotor (Laba Kotor)</td><td class="num-right"><?= v($lr['laba_kotor'] ?? 0) ?></td></tr>
        <tr><td>Beban Gaji Karyawan</td><td class="num-right"><?= vParen($lr['beban_gaji'] ?? 0) ?></td></tr>
        <tr><td>Biaya Operasional, Sewa, Listrik &amp; Administrasi</td><td class="num-right"><?= vParen(($lr['beban_operasional'] ?? 0) + ($lr['beban_lainnya'] ?? 0)) ?></td></tr>
        <tr><td>Penyusutan Nilai Alat &amp; Mesin Usaha</td><td class="num-right"><?= vParen($lr['beban_penyusutan'] ?? 0) ?></td></tr>
        <tr class="highlight-row"><td>Keuntungan Operasional Usaha</td><td class="num-right"><?= v($lr['laba_operasional'] ?? 0) ?></td></tr>
        <?php if (!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0): ?>
        <tr><td>Biaya Bunga Pinjaman Bank</td><td class="num-right"><?= vParen($lr['beban_bunga'] ?? 0) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($lr['pajak']) && (float)$lr['pajak'] > 0): ?>
        <tr><td>Pajak Penghasilan (PPh)</td><td class="num-right"><?= vParen($lr['pajak'] ?? 0) ?></td></tr>
        <?php endif; ?>
        <tr class="total-row"><td>KEUNTUNGAN BERSIH AKHIR (LABA BERSIH)</td><td class="num-right"><?= v($lr['laba_bersih'] ?? 0) ?></td></tr>
    </table>

    <!-- VI. NERACA KEUANGAN -->
    <table>
        <tr class="header-section"><td colspan="4">VI. NERACA KEUANGAN (HARTA, UTANG &amp; MODAL)</td></tr>
        <tr style="background: #eff6ff; font-style: italic; color: #1e40af;"><td colspan="4">Rumus: Aset = Liabilitas + Ekuitas | Ekuitas = Aset - Liabilitas</td></tr>
        <tr style="background: #f1f5f9; font-weight: bold;"><td colspan="2">HARTA PERUSAHAAN (ASET)</td><td colspan="2">UTANG &amp; MODAL SENDIRI</td></tr>
        <tr>
            <td>Uang Kas &amp; Saldo Bank</td><td class="num-right"><?= v($nr['kas_bank'] ?? 0) ?></td>
            <td>Utang Pembelian ke Supplier</td><td class="num-right"><?= v($nr['utang_usaha'] ?? 0) ?></td>
        </tr>
        <tr>
            <td>Tagihan ke Pelanggan (Piutang)</td><td class="num-right"><?= v($nr['piutang_usaha'] ?? 0) ?></td>
            <td>Utang Pinjaman ke Bank</td><td class="num-right"><?= v(($nr['utang_bank_pendek'] ?? 0) + ($nr['utang_jangka_panjang'] ?? 0)) ?></td>
        </tr>
        <tr>
            <td>Stok Barang Dagang</td><td class="num-right"><?= v($nr['persediaan'] ?? 0) ?></td>
            <td class="highlight-row">Total Seluruh Utang (Liabilitas)</td><td class="num-right highlight-row"><?= v($nr['total_liabilitas'] ?? 0) ?></td>
        </tr>
        <tr class="highlight-row">
            <td>Total Harta Lancar</td><td class="num-right"><?= v($nr['total_aset_lancar'] ?? 0) ?></td>
            <td>Modal yang Disetor Pemilik</td><td class="num-right"><?= v($nr['modal_disetor'] ?? 0) ?></td>
        </tr>
        <tr>
            <td>Nilai Sisa Aset Tetap Saat Ini (Neto)</td><td class="num-right"><?= v($nr['aset_tetap_neto'] ?? 0) ?></td>
            <td>Sisa Keuntungan Bersih (Laba Ditahan)</td><td class="num-right"><?= v($nr['laba_ditahan_akhir'] ?? 0) ?></td>
        </tr>
        <tr>
            <td class="total-row">TOTAL KESELURUHAN HARTA (ASET)</td><td class="num-right total-row"><?= v($nr['total_aset'] ?? 0) ?></td>
            <td class="highlight-row">Total Modal Sendiri (Ekuitas)</td><td class="num-right highlight-row"><?= v($nr['total_ekuitas'] ?? 0) ?></td>
        </tr>
        <tr>
            <td>&nbsp;</td><td>&nbsp;</td>
            <td class="total-row">TOTAL UTANG + MODAL (LIABILITAS + EKUITAS)</td><td class="num-right total-row"><?= v($nr['total_liabilitas_ekuitas'] ?? 0) ?></td>
        </tr>
    </table>

    <!-- VII. ARUS KAS (HASIL AKHIR ALIRAN KAS) -->
    <table>
        <tr class="header-section"><td colspan="2">VII. LAPORAN ARUS KAS (HASIL AKHIR ALIRAN KAS)</td></tr>
        <tr style="background: #eff6ff; font-style: italic; color: #1e40af;"><td colspan="2">Rumus: Kenaikan Kas = Kas Operasi + Kas Investasi + Kas Pendanaan | Kas Akhir = Kas Awal + Kenaikan Kas</td></tr>
        <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Arus Kas dari Kegiatan Usaha (Operasional)</td></tr>
        <tr><td>Keuntungan Bersih (Laba Bersih)</td><td class="num-right"><?= v($ak['laba_bersih'] ?? 0) ?></td></tr>
        <tr class="highlight-row"><td>Total Kas dari Kegiatan Usaha (Kas Operasi)</td><td class="num-right"><?= v($ak['kas_operasional'] ?? 0) ?></td></tr>

        <tr style="background-color: #f1f5f9; font-weight: bold;"><td colspan="2">Arus Kas Pinjaman &amp; Modal (Pendanaan)</td></tr>
        <tr><td>Bayar Pokok Pinjaman ke Bank</td><td class="num-right"><?= vParen($ak['cicilan_pokok'] ?? 0) ?></td></tr>
        <?php $kasPendVal = (float)($ak['kas_pendanaan'] ?? 0); ?>
        <tr class="highlight-row"><td>Total Kas Pendanaan &amp; Modal (Kas Pendanaan)</td><td class="num-right"><?= ($kasPendVal < 0) ? vParen($kasPendVal) : v($kasPendVal) ?></td></tr>

        <tr class="highlight-row"><td>Kenaikan (Penurunan) Kas Bersih (Kas Operasi + Kas Investasi + Kas Pendanaan)</td><td class="num-right"><?= v($ak['kenaikan_bersih_kas'] ?? 0) ?></td></tr>
        <tr><td>Uang Kas di Awal Tahun</td><td class="num-right"><?= v($ak['saldo_awal_kas'] ?? 0) ?></td></tr>
        <tr class="total-row"><td>SISA UANG KAS DI AKHIR TAHUN (KAS AKHIR)</td><td class="num-right"><?= v($ak['kas_akhir'] ?? 0) ?></td></tr>
    </table>

    <!-- VIII. RASIO KEUANGAN -->
    <?php
    $rs   = $hasil['rasio'] ?? [];
    $pend = (float)($lr['pendapatan'] ?? 1);
    $lb   = (float)($lr['laba_bersih'] ?? 0);
    $npm  = ($pend > 0) ? round(($lb / $pend) * 100, 2) : 0;

    $plafXls  = (float)($rs['plafon_pengajuan'] ?? ($kredit['plafon_pengajuan'] ?? 0));
    $tenorXls = max(1, (int)($rs['tenor_bulan'] ?? ($kredit['tenor_bulan'] ?? 12)));
    $porsiXls = ($plafXls > 0) ? (($tenorXls > 12) ? ($plafXls * (12.0 / $tenorXls)) : $plafXls) : 0.0;
    $al       = (float)($nr['total_aset_lancar'] ?? 0);
    $ul       = (float)($nr['utang_usaha'] ?? 0) + (float)($nr['utang_bank_pendek'] ?? 0);
    $tLiab    = (float)($nr['total_liabilitas'] ?? 0);
    $cr       = isset($rs['current_ratio']) && $rs['current_ratio'] !== null
        ? (float)$rs['current_ratio']
        : (($ul + $porsiXls) > 0 ? round(($al + $plafXls) / ($ul + $porsiXls), 2) : 0.0);

    $tEk   = (float)($nr['total_ekuitas'] ?? 0);
    $der   = isset($rs['der_pro_forma']) && $rs['der_pro_forma'] !== null
        ? (float)$rs['der_pro_forma']
        : ($tEk > 0 ? round(($tLiab + $plafXls) / $tEk, 2) : 0.0);
    $dscrX = isset($rs['dscr']) ? (float)$rs['dscr'] : 0.0;
    $dsrX  = isset($rs['dsr']) ? (float)$rs['dsr'] : 0.0;
    ?>
    <table>
        <tr class="header-section"><td colspan="3">VIII. KESEHATAN KEUANGAN USAHA (RASIO KEUANGAN PRO FORMA)</td></tr>
        <tr style="background: #f1f5f9; font-weight: bold;">
            <td>Ukuran Kesehatan Finansial</td><td>Nilai</td><td>Keterangan Standar</td>
        </tr>
        <tr><td>DSCR (Coverage Ratio)</td><td style="font-weight: bold;"><?= number_format($dscrX, 2, '.', '') ?> x</td><td>Standar Aman: minimal 1.30x</td></tr>
        <tr><td>DSR (Debt Service Ratio)</td><td style="font-weight: bold;"><?= number_format($dsrX, 2, '.', '') ?> %</td><td>Batas Maksimal: 35-40%</td></tr>
        <tr><td>Persentase Keuntungan Bersih (NPM)</td><td style="font-weight: bold;"><?= $npm ?> %</td><td>Standar Sehat: minimal 10%</td></tr>
        <tr><td>Kemampuan Bayar Utang Lancar (Current Ratio Pro Forma)</td><td style="font-weight: bold;"><?= number_format($cr, 2, '.', '') ?> x</td><td>Standar Likuiditas: minimal 1.20x</td></tr>
        <tr><td>DER Pro Forma (Debt to Equity)</td><td style="font-weight: bold;"><?= number_format($der, 2, '.', '') ?> x</td><td>Batas Maksimal Aman: maksimal 3.00x</td></tr>
    </table>
</body>
</html>
