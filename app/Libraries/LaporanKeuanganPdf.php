<?php

namespace App\Libraries;

class LaporanKeuanganPdf
{
    protected string $buffer = '';
    protected array $offsets = [];
    protected array $pageContent = [];
    protected int $currentPage = 0;

    protected array $kredit = [];
    protected array $hasil = [];
    protected string $target = 'semua';
    protected array $extra = [];

    public function __construct(array $kredit = [], array $hasil = [], string $target = 'semua', array $extra = [])
    {
        $this->buffer = "%PDF-1.4\n";
        $this->kredit = $kredit;
        $this->hasil  = $hasil;
        $this->target = $target;
        $this->extra  = $extra;
    }

    public function generate(): string
    {
        $target = $this->target;

        if ($target === 'semua') {
            $totalPages = 3;
            // Lembar 1: Ringkasan Pengajuan, SLIK, Rekening, Agunan & Web Check
            $this->renderPageCover($totalPages);
            // Lembar 2: Laba Rugi dulu, terus Neraca dulu
            $this->renderPageLabaRugiNeraca(2, $totalPages);
            // Lembar 3: Hasil akhirnya baru Arus Kas, Analisa Rasio & Pengesahan
            $this->renderPageArusKasRasio(3, $totalPages);
        } elseif ($target === 'lr') {
            $totalPages = 1;
            $this->renderPageLabaRugiOnly(1, $totalPages);
        } elseif ($target === 'nr') {
            $totalPages = 1;
            $this->renderPageNeracaRasio(1, $totalPages);
        } elseif ($target === 'ak') {
            $totalPages = 1;
            $this->renderPageArusKasOnly(1, $totalPages);
        } else {
            $totalPages = 3;
            $this->renderPageCover($totalPages);
            $this->renderPageLabaRugiNeraca(2, $totalPages);
            $this->renderPageArusKasRasio(3, $totalPages);
        }

        return $this->buildPdfString();
    }

    protected function addPage(): void
    {
        $this->currentPage++;
        $this->pageContent[$this->currentPage] = '';
    }

    protected function rect(float $x, float $y, float $w, float $h, int $r, int $g, int $b, bool $fill = true): void
    {
        $k  = 2.83465;
        $px = $x * $k;
        $py = (297 - $y - $h) * $k;
        $pw = $w * $k;
        $ph = $h * $k;
        $rf = round($r / 255, 3);
        $gf = round($g / 255, 3);
        $bf = round($b / 255, 3);
        $op = $fill ? 'f' : 's';
        $this->pageContent[$this->currentPage] .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re %s\n", $rf, $gf, $bf, $px, $py, $pw, $ph, $op);
    }

    protected function line(float $x1, float $y1, float $x2, float $y2, int $r = 203, int $g = 213, int $b = 225, float $w = 0.5): void
    {
        $k   = 2.83465;
        $px1 = $x1 * $k;
        $py1 = (297 - $y1) * $k;
        $px2 = $x2 * $k;
        $py2 = (297 - $y2) * $k;
        $rf  = round($r / 255, 3);
        $gf  = round($g / 255, 3);
        $bf  = round($b / 255, 3);
        $this->pageContent[$this->currentPage] .= sprintf("%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S\n", $rf, $gf, $bf, $w, $px1, $py1, $px2, $py2);
    }

    protected function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, int $r = 15, int $g = 23, int $b = 42, string $align = 'L', float $w = 0): void
    {
        $k    = 2.83465;
        $px   = $x * $k;
        $py   = (297 - $y) * $k;
        $font = $bold ? '/F2' : '/F1';
        $rf   = round($r / 255, 3);
        $gf   = round($g / 255, 3);
        $bf   = round($b / 255, 3);

        $clean = preg_replace('/[^\x20-\x7E]/', '', $text);
        $s     = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);

        if ($align === 'R' && $w > 0) {
            $charW    = $bold ? ($size * 0.55) : ($size * 0.50);
            $estWidth = strlen($clean) * $charW;
            $px       = ($x + $w) * $k - $estWidth;
        }

        $this->pageContent[$this->currentPage] .= sprintf("BT %s %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET\n", $font, $size, $rf, $gf, $bf, $px, $py, $s);
    }

    protected function rp(mixed $val): string
    {
        if ($val === null || $val === '') return 'Rp 0';
        return 'Rp ' . number_format((float)$val, 0, ',', '.');
    }

    protected function rpParen(mixed $val): string
    {
        if ($val === null || $val === '') return '(Rp 0)';
        return '(Rp ' . number_format(abs((float)$val), 0, ',', '.') . ')';
    }

    protected function renderHeaderAndTitle(string $sub = 'Badan Usaha, Periode 1 Tahun'): float
    {
        $this->text(15, 18, 'LAPORAN LENGKAP ANALISA KREDIT & KEUANGAN', 15, true, 15, 23, 42);
        $this->text(15, 23.5, $sub, 9.0, false, 71, 85, 105);

        return 27;
    }

    protected function renderFooter(int $page, int $totalPages): void
    {
        $this->line(15, 282, 195, 282, 226, 232, 240, 0.5);
        $this->text(15, 287, 'Laporan Lengkap Sistem Analisa Keuangan & Kredit (Dokumen Rahasia & Resmi)', 8.0, false, 100, 116, 139);
        $footerRight = 'Halaman ' . $page . ' dari ' . $totalPages . ' - Sistem OTW Kredit';
        $this->text(115, 287, $footerRight, 8.0, false, 100, 116, 139, 'R', 80);
    }

    /**
     * LEMBAR 1: RINGKASAN PROFIL DEBITUR, FASILITAS, SLIK, REKENING, AGUNAN & WEB CHECK
     */
    protected function renderPageCover(int $totalPages): void
    {
        $this->addPage();
        $y = $this->renderHeaderAndTitle('Ringkasan Eksekutif, Verifikasi & Analisa Agunan');

        $k = $this->kredit;
        $namaDebitur = !empty($k['nama_debitur']) ? $k['nama_debitur'] : (!empty($k['nama_usaha']) ? $k['nama_usaha'] : '-');
        $jenisDebitur = !empty($k['jenis_debitur']) ? $k['jenis_debitur'] : 'Badan Usaha';
        $npwp = !empty($k['npwp_usaha']) ? $k['npwp_usaha'] : (!empty($k['npwp_pribadi']) ? $k['npwp_pribadi'] : '-');
        $bidangUsaha = !empty($k['bidang_usaha']) ? $k['bidang_usaha'] : (!empty($k['jenis_usaha']) ? $k['jenis_usaha'] : '-');
        $alamat = !empty($k['alamat_usaha']) ? $k['alamat_usaha'] : (!empty($k['alamat_domisili']) ? $k['alamat_domisili'] : '-');

        $plafon = (float)($k['plafon_pengajuan'] ?? 0);
        $tenor  = (int)($k['tenor_bulan'] ?? 12);
        $bunga  = (float)($k['bunga_per_tahun'] ?? 12);
        $tujuan = !empty($k['tujuan_pembiayaan']) ? $k['tujuan_pembiayaan'] : '-';

        // 1. Profil & Fasilitas Box
        $y += 2;
        $this->rect(15, $y, 180, 6, 29, 78, 216);
        $this->text(18, $y + 4.3, 'I. DATA PEMOHON & PINJAMAN YANG DIAJUKAN', 9.0, true, 255, 255, 255);
        $y += 8;

        $box1H = 26;
        $this->rect(15, $y, 180, $box1H, 248, 250, 252);
        $this->line(15, $y, 195, $y, 226, 232, 240);
        $this->line(15, $y + $box1H, 195, $y + $box1H, 226, 232, 240);
        $this->line(15, $y, 15, $y + $box1H, 226, 232, 240);
        $this->line(195, $y, 195, $y + $box1H, 226, 232, 240);

        // Kiri: Profil
        $this->text(18, $y + 5, 'Nama Pemohon', 8.2, false, 100, 116, 139);
        $this->text(48, $y + 5, ': ' . substr($namaDebitur, 0, 32), 8.5, true, 15, 23, 42);

        $this->text(18, $y + 11, 'Bentuk Badan', 8.2, false, 100, 116, 139);
        $this->text(48, $y + 11, ': ' . $jenisDebitur . ' (' . $bidangUsaha . ')', 8.2, false, 15, 23, 42);

        $this->text(18, $y + 17, 'NPWP Usaha', 8.2, false, 100, 116, 139);
        $this->text(48, $y + 17, ': ' . $npwp, 8.2, false, 15, 23, 42);

        $this->text(18, $y + 23, 'Alamat', 8.2, false, 100, 116, 139);
        $this->text(48, $y + 23, ': ' . substr($alamat, 0, 38), 8.2, false, 15, 23, 42);

        // Kanan: Fasilitas
        $this->line(105, $y + 2, 105, $y + $box1H - 2, 226, 232, 240, 0.5);

        $this->text(108, $y + 5, 'Pinjaman Diajukan', 8.2, false, 100, 116, 139);
        $this->text(142, $y + 5, ': ' . $this->rp($plafon), 9.0, true, 29, 78, 216);

        $this->text(108, $y + 11, 'Jangka Waktu', 8.2, false, 100, 116, 139);
        $this->text(142, $y + 11, ': ' . $tenor . ' Bulan (' . $bunga . '% p.a)', 8.2, false, 15, 23, 42);

        $this->text(108, $y + 17, 'Tujuan Kredit', 8.2, false, 100, 116, 139);
        $this->text(142, $y + 17, ': ' . substr($tujuan, 0, 26), 8.2, false, 15, 23, 42);

        $this->text(108, $y + 23, 'Jaminan Kredit', 8.2, false, 100, 116, 139);
        $this->text(142, $y + 23, ': ' . substr($k['jenis_jaminan'] ?? 'BPKB Kendaraan Roda 2', 0, 26), 8.2, true, 29, 78, 216);

        $y += $box1H + 4;

        // 2. SLIK OJK Table (gabungkan fallback dari detail_utang_json bila dataSlik kosong)
        $slik = $this->extra['dataSlik'] ?? [];
        if (empty($slik) && !empty($this->extra['dataKeuangan']['detail_utang_json'])) {
            $decUtang = json_decode((string)$this->extra['dataKeuangan']['detail_utang_json'], true);
            if (is_array($decUtang)) {
                foreach ($decUtang as $u) {
                    $uOut = (float)preg_replace('/[^0-9]/', '', (string)($u['baki_debet'] ?? ($u['plafon'] ?? 0)));
                    $uPlaf = (float)preg_replace('/[^0-9]/', '', (string)($u['plafon'] ?? $uOut));
                    if ($uOut > 0 || $uPlaf > 0) {
                        $slik[] = [
                            'bank_lembaga' => $u['nama'] ?? 'Pinjaman Bank',
                            'plafon'       => $uPlaf,
                            'outstanding'  => $uOut,
                            'kelancaran'   => '1',
                            'keterangan'   => !empty($u['is_slik']) ? 'SLIK OJK' : 'Pinjaman Berjalan',
                        ];
                    }
                }
            }
        }
        $this->rect(15, $y, 180, 6, 29, 78, 216);
        $this->text(18, $y + 4.3, 'II. CATATAN PINJAMAN DI BANK LAIN (SLIK OJK)', 9.0, true, 255, 255, 255);
        $y += 7.5;

        // Header Table
        $this->rect(15, $y, 180, 5, 241, 245, 249);
        $this->text(18, $y + 3.6, 'Nama Bank / Lembaga', 8.0, true, 71, 85, 105);
        $this->text(70, $y + 3.6, 'Plafon Pinjaman', 8.0, true, 71, 85, 105, 'R', 30);
        $this->text(105, $y + 3.6, 'Sisa Utang', 8.0, true, 71, 85, 105, 'R', 30);
        $this->text(140, $y + 3.6, 'Kelancaran Bayar', 8.0, true, 71, 85, 105);
        $this->text(165, $y + 3.6, 'Keterangan', 8.0, true, 71, 85, 105);
        $y += 5.2;

        $parseKol = static function ($raw): array {
            $rawStr = trim((string)$raw);
            $upper  = strtoupper($rawStr);
            if ($upper === 'DPK' || strpos($upper, 'DALAM PERHATIAN') !== false || strpos($rawStr, '2') !== false) return [2, 'DPK'];
            if (strpos($upper, 'KURANG') !== false || strpos($rawStr, '3') !== false) return [3, 'Kurang Lancar'];
            if (strpos($upper, 'DIRAGUKAN') !== false || strpos($rawStr, '4') !== false) return [4, 'Diragukan'];
            if (strpos($upper, 'MACET') !== false || strpos($rawStr, '5') !== false) return [5, 'Macet'];
            return [1, 'Lancar'];
        };

        $totBaki = 0;
        $maxKol  = 1;
        $maxKolLabel = 'Lancar';
        foreach ($slik as $sAll) {
            $totBaki += (float)($sAll['outstanding'] ?? 0);
            [$kAll, $kAllLbl] = $parseKol($sAll['kelancaran'] ?? '1');
            if ($kAll > $maxKol) {
                $maxKol = $kAll;
                $maxKolLabel = $kAllLbl;
            }
        }
        if (!empty($slik)) {
            foreach (array_slice($slik, 0, 3) as $s) {
                $baki = (float)($s['outstanding'] ?? 0);
                $plf  = (float)($s['plafon'] ?? 0);
                [$kol, $kolLabel] = $parseKol($s['kelancaran'] ?? '1');

                $this->text(18, $y + 3.5, substr($s['bank_lembaga'] ?? 'Bank Lain', 0, 24), 8.2, false);
                $this->text(70, $y + 3.5, $this->rp($plf), 8.2, false, 15, 23, 42, 'R', 30);
                $this->text(105, $y + 3.5, $this->rp($baki), 8.2, false, 15, 23, 42, 'R', 30);
                $kolColor = ($kol <= 2) ? [22, 101, 52] : [185, 28, 28];
                $this->text(140, $y + 3.5, 'Kol ' . $kol . ' (' . $kolLabel . ')', 8.2, true, $kolColor[0], $kolColor[1], $kolColor[2]);
                $this->text(165, $y + 3.5, substr($s['keterangan'] ?? 'Terverifikasi', 0, 16), 8.0, false, 100, 116, 139);
                $y += 4.8;
            }
        } else {
            $this->text(18, $y + 3.5, 'Tidak ada pinjaman bank lain tercatat pada SLIK OJK (Status Bersih)', 8.0, false, 100, 116, 139);
            $y += 4.8;
        }

        // Subtotal SLIK
        $this->rect(15, $y, 180, 5, 219, 234, 254);
        $this->text(18, $y + 3.6, count($slik) > 3 ? ('Total Sisa Utang Bank (' . count($slik) . ' Fasilitas)') : 'Total Sisa Utang Bank Lain', 8.2, true, 30, 64, 175);
        $this->text(105, $y + 3.6, $this->rp($totBaki), 8.5, true, 30, 64, 175, 'R', 30);
        $this->text(140, $y + 3.6, !empty($slik) ? ('Terburuk: Kol ' . $maxKol . ' (' . $maxKolLabel . ')') : 'Bersih', 8.2, true, 30, 64, 175);
        $y += 7.5;

        // 3. Rekening Koran & Mutasi Bank (Tahap 6)
        $rek = $this->extra['dataRekening'] ?? [];
        $this->rect(15, $y, 180, 6, 29, 78, 216);
        $this->text(18, $y + 4.3, 'III. REKAP MUTASI REKENING KORAN BANK', 9.0, true, 255, 255, 255);
        $y += 7.5;

        $this->rect(15, $y, 180, 5, 241, 245, 249);
        $this->text(18, $y + 3.6, 'Nama Bank', 8.0, true, 71, 85, 105);
        $this->text(65, $y + 3.6, 'Nomor Rekening', 8.0, true, 71, 85, 105);
        $this->text(110, $y + 3.6, 'Total Uang Masuk', 8.0, true, 71, 85, 105, 'R', 35);
        $this->text(150, $y + 3.6, 'Rata-rata/Bulan', 8.0, true, 71, 85, 105, 'R', 35);
        $y += 5.2;

        $totMutasiKredit = 0;
        $totRataKredit   = 0;
        if (!empty($rek)) {
            foreach ($rek as $rAll) {
                $mkAll = (float)($rAll['total_mutasi_kredit'] ?? 0);
                $rkAll = (float)($rAll['rata_rata_kredit'] ?? ($mkAll / max(1, (int)($rAll['jumlah_bulan'] ?? 3))));
                $totMutasiKredit += $mkAll;
                $totRataKredit   += $rkAll;
            }
            foreach (array_slice($rek, 0, 2) as $r) {
                $mk = (float)($r['total_mutasi_kredit'] ?? 0);
                $rk = (float)($r['rata_rata_kredit'] ?? ($mk / max(1, (int)($r['jumlah_bulan'] ?? 3))));

                $this->text(18, $y + 3.5, substr(!empty($r['nama_bank']) ? $r['nama_bank'] : '-', 0, 20), 8.2, false);
                $this->text(65, $y + 3.5, substr(!empty($r['nomor_rekening']) ? $r['nomor_rekening'] : '-', 0, 18), 8.2, false);
                $this->text(110, $y + 3.5, $this->rp($mk), 8.2, false, 15, 23, 42, 'R', 35);
                $this->text(150, $y + 3.5, $this->rp($rk), 8.2, true, 15, 23, 42, 'R', 35);
                $y += 4.8;
            }
        } else {
            $lrPendapatan = (float)($this->hasil['laba_rugi']['pendapatan'] ?? 0);
            $totMutasiKredit = $lrPendapatan;
            $totRataKredit   = round($lrPendapatan / 12, 0);
            $this->text(18, $y + 3.5, 'Rekapitulasi mutasi kas masuk mengikuti omzet usaha Data Keuangan', 8.0, false, 100, 116, 139);
            $y += 4.8;
        }

        $this->rect(15, $y, 180, 5, 219, 234, 254);
        $this->text(18, $y + 3.6, count($rek) > 2 ? ('Total Uang Masuk (' . count($rek) . ' Rekening)') : 'Total Uang Masuk (Mutasi Penjualan)', 8.2, true, 30, 64, 175);
        $this->text(110, $y + 3.6, $this->rp($totMutasiKredit), 8.5, true, 30, 64, 175, 'R', 35);
        $this->text(150, $y + 3.6, $this->rp($totRataKredit), 8.5, true, 30, 64, 175, 'R', 35);
        $y += 7.5;

        // 4. Agunan & Coverage Ratio (Tahap 7)
        $agn = $this->extra['dataAgunan'] ?? [];
        $this->rect(15, $y, 180, 6, 29, 78, 216);
        $this->text(18, $y + 4.3, 'IV. JAMINAN (AGUNAN) & NILAI PERLINDUNGAN', 9.0, true, 255, 255, 255);
        $y += 7.5;

        $this->rect(15, $y, 180, 5, 241, 245, 249);
        $this->text(18, $y + 3.6, 'Jenis Jaminan', 8.0, true, 71, 85, 105);
        $this->text(65, $y + 3.6, 'Bukti Kepemilikan', 8.0, true, 71, 85, 105);
        $this->text(110, $y + 3.6, 'Taksiran Pasar', 8.0, true, 71, 85, 105, 'R', 35);
        $this->text(150, $y + 3.6, 'Taksiran Cepat', 8.0, true, 71, 85, 105, 'R', 35);
        $y += 5.2;

        $totMv = 0;
        $totLv = 0;
        if (!empty($agn)) {
            foreach ($agn as $aAll) {
                $mvAll = (float)($aAll['nilai_pasar_mv'] ?? 0);
                $lvAll = (float)($aAll['nilai_likuidasi_lv'] ?? ($mvAll * 0.7));
                $totMv += $mvAll;
                $totLv += $lvAll;
            }
            foreach (array_slice($agn, 0, 2) as $a) {
                $mv = (float)($a['nilai_pasar_mv'] ?? 0);
                $lv = (float)($a['nilai_likuidasi_lv'] ?? ($mv * 0.7));

                $this->text(18, $y + 3.5, substr(!empty($a['jenis_agunan']) ? $a['jenis_agunan'] : '-', 0, 20), 8.2, false);
                $this->text(65, $y + 3.5, substr(!empty($a['nomor_sertifikat']) ? $a['nomor_sertifikat'] : '-', 0, 18), 8.2, false);
                $this->text(110, $y + 3.5, $this->rp($mv), 8.2, false, 15, 23, 42, 'R', 35);
                $this->text(150, $y + 3.5, $this->rp($lv), 8.2, false, 15, 23, 42, 'R', 35);
                $y += 4.8;
            }
        } else {
            $this->text(18, $y + 3.5, 'Tanpa agunan kebendaan terdaftar / Clean Loan', 8.0, false, 100, 116, 139);
            $y += 4.8;
        }

        $coverage = ($plafon > 0 && $totMv > 0) ? round(($totMv / $plafon) * 100, 1) : 0;
        $this->rect(15, $y, 180, 5, 219, 234, 254);
        $this->text(18, $y + 3.6, (count($agn) > 2 ? ('Total ' . count($agn) . ' Agunan ') : 'Total Nilai Jaminan ') . '(Perlindungan: ' . $coverage . '%)', 8.2, true, 30, 64, 175);
        $this->text(110, $y + 3.6, $this->rp($totMv), 8.5, true, 30, 64, 175, 'R', 35);
        $this->text(150, $y + 3.6, $this->rp($totLv), 8.5, true, 30, 64, 175, 'R', 35);
        $y += 7.5;

        // 5. Web Check & Legalitas (Tahap 6)
        $wb = $this->extra['dataWebcheck'] ?? [];
        $this->rect(15, $y, 180, 6, 29, 78, 216);
        $this->text(18, $y + 4.3, 'V. CEK KEABSAHAN DOKUMEN & LEGALITAS USAHA (WEB CHECK)', 9.0, true, 255, 255, 255);
        $y += 7.5;

        $wbSipp = trim((string)($wb['sipp_keterangan'] ?? ''));
        $wbInet = trim((string)($wb['internet_keterangan'] ?? ''));
        $wbWatch = trim((string)($wb['watchlist_keterangan'] ?? ($wb['negatif_keterangan'] ?? '')));
        $wbAll = strtolower($wbSipp . ' ' . $wbInet . ' ' . $wbWatch);
        $hasWbRisk = ($wbAll !== '' && preg_match('/\b(pailit|pkpu|terdakwa|tersangka|pidana|perkara aktif|blacklist|daftar hitam|fraud|temuan negatif)\b/i', $wbAll) && !preg_match('/tidak\s+ditemukan|bebas\s+dari|nihil/i', $wbAll));
        $wbFill = empty($wb) ? [248, 250, 252] : ($hasWbRisk ? [254, 242, 242] : [240, 253, 244]);
        $wbBdr  = empty($wb) ? [203, 213, 225] : ($hasWbRisk ? [254, 202, 202] : [187, 247, 208]);
        $wbTxt  = empty($wb) ? [71, 85, 105]   : ($hasWbRisk ? [153, 27, 27]   : [22, 101, 52]);

        $wbH = 15;
        $this->rect(15, $y, 180, $wbH, $wbFill[0], $wbFill[1], $wbFill[2]);
        $this->line(15, $y, 195, $y, $wbBdr[0], $wbBdr[1], $wbBdr[2]);
        $this->line(15, $y + $wbH, 195, $y + $wbH, $wbBdr[0], $wbBdr[1], $wbBdr[2]);
        $this->line(15, $y, 15, $y + $wbH, $wbBdr[0], $wbBdr[1], $wbBdr[2]);
        $this->line(195, $y, 195, $y + $wbH, $wbBdr[0], $wbBdr[1], $wbBdr[2]);

        if (!empty($wb)) {
            $sippLine  = 'Mahkamah Agung (MA) & SIPP : ' . substr($wbSipp !== '' ? $wbSipp : 'Belum diisi', 0, 58);
            $inetLine  = 'Cek Internet & Media Online  : ' . substr($wbInet !== '' ? $wbInet : 'Belum diisi', 0, 58);
            $watchLine = 'Daftar Hitam & Watchlist      : ' . substr($wbWatch !== '' ? $wbWatch : 'Belum diisi', 0, 58);
            $this->text(18, $y + 4.8, $sippLine, 8.0, false, $wbTxt[0], $wbTxt[1], $wbTxt[2]);
            $this->text(18, $y + 9.5, $inetLine, 8.0, false, $wbTxt[0], $wbTxt[1], $wbTxt[2]);
            $this->text(18, $y + 13.8, $watchLine, 8.0, true, $wbTxt[0], $wbTxt[1], $wbTxt[2]);
        } else {
            $this->text(18, $y + 8.5, 'Data hasil penelusuran Web Check & Legal Check belum diisi pada pengajuan ini.', 8.2, false, $wbTxt[0], $wbTxt[1], $wbTxt[2]);
        }

        $this->renderFooter(1, $totalPages);
    }

    /**
     * LEMBAR 2: LAPORAN LABA RUGI & NERACA KEUANGAN
     * Urutan: Laba Rugi dulu, terus Neraca dulu
     */
    protected function renderPageLabaRugiNeraca(int $page, int $totalPages): void
    {
        $this->addPage();
        $y = $this->renderHeaderAndTitle('Laporan Finansial Komprehensif: Data Keuangan & Neraca');

        $lr = $this->hasil['laba_rugi'] ?? [];
        $nr = $this->hasil['neraca'] ?? [];

        // VI. DATA KEUANGAN
        $y += 1.5;
        $this->rect(15, $y, 180, 6.0, 29, 78, 216);
        $this->text(18, $y + 4.2, 'VI. LAPORAN DATA KEUANGAN (RINGKASAN & SUMBER DATA)', 9.0, true, 255, 255, 255);
        $y += 7.0;

        // Subtitle Rumus
        $this->text(18, $y + 3.0, 'Rumus: Pendapatan - Beban = Laba (Rugi) Bersih', 7.5, false, 71, 85, 105);
        $y += 4.5;

        $bebanOpGabungan = (float)($lr['beban_operasional'] ?? 0) + (float)($lr['beban_lainnya'] ?? 0) + (float)($lr['beban_gaji'] ?? 0);
        $lrRows = [
            ['desc' => 'Pendapatan Usaha', 'sub' => '', 'val' => $this->rp($lr['pendapatan'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Harga Pokok Penjualan (HPP)', 'sub' => '', 'val' => $this->rpParen($lr['hpp'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Laba Kotor (Gross Profit)', 'sub' => '', 'val' => $this->rp($lr['laba_kotor'] ?? 0), 'type' => 'highlight'],
            ['desc' => 'Beban Operasional & Administrasi', 'sub' => '', 'val' => $this->rpParen($bebanOpGabungan), 'type' => 'normal'],
        ];

        if (!empty($lr['beban_penyusutan']) && (float)$lr['beban_penyusutan'] > 0) {
            $lrRows[] = ['desc' => 'Penyusutan Alat & Mesin Usaha', 'sub' => '', 'val' => $this->rpParen($lr['beban_penyusutan']), 'type' => 'normal'];
        }

        $lrRows[] = ['desc' => 'Laba Operasional (Operating Profit)', 'sub' => '', 'val' => $this->rp($lr['laba_operasional'] ?? 0), 'type' => 'highlight'];

        if (!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0) {
            $lrRows[] = ['desc' => 'Biaya Bunga Pinjaman Bank', 'sub' => '', 'val' => $this->rpParen($lr['beban_bunga'] ?? 0), 'type' => 'normal'];
        }

        if ((!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0) || (!empty($lr['pajak']) && (float)$lr['pajak'] > 0)) {
            $lrRows[] = ['desc' => 'Laba Sebelum Pajak', 'sub' => '', 'val' => $this->rp($lr['laba_sebelum_pajak'] ?? (($lr['laba_operasional'] ?? 0) - ($lr['beban_bunga'] ?? 0))), 'type' => 'normal'];
        }

        if (!empty($lr['pajak']) && (float)$lr['pajak'] > 0) {
            $lrRows[] = ['desc' => 'Pajak Penghasilan (PPh)', 'sub' => '', 'val' => $this->rpParen($lr['pajak']), 'type' => 'normal'];
        }

        $lrRows[] = ['desc' => 'LABA BERSIH (NET PROFIT)', 'sub' => '', 'val' => $this->rp($lr['laba_bersih'] ?? 0), 'type' => 'total'];

        foreach ($lrRows as $r) {
            $rowH = 4.8;
            if ($r['type'] === 'highlight') {
                $this->rect(15, $y, 180, $rowH, 241, 245, 249);
            } elseif ($r['type'] === 'total') {
                $this->rect(15, $y, 180, $rowH + 0.5, 219, 234, 254);
            }
            $bold = ($r['type'] !== 'normal');
            $tcR  = ($r['type'] === 'total') ? 30 : 15;
            $tcG  = ($r['type'] === 'total') ? 64 : 23;
            $tcB  = ($r['type'] === 'total') ? 175 : 42;

            $this->text(18, $y + 3.5, $r['desc'], 8.2, $bold, $tcR, $tcG, $tcB);
            if (!empty($r['sub'])) {
                $this->text(82, $y + 3.5, '-> ' . $r['sub'], 7.2, false, 100, 116, 139);
            }
            $this->text(125, $y + 3.5, $r['val'], 8.5, $bold, $tcR, $tcG, $tcB, 'R', 67);
            $y += ($r['type'] === 'total') ? ($rowH + 1.2) : $rowH;
        }

        // VII. NERACA KEUANGAN
        $y += 4.0;
        $this->rect(15, $y, 180, 6.0, 29, 78, 216);
        $this->text(18, $y + 4.2, 'VII. NERACA KEUANGAN (POSISI HARTA, UTANG & EKUITAS)', 9.0, true, 255, 255, 255);
        $y += 7.0;

        // Subtitle Rumus
        $this->text(18, $y + 3.0, 'Rumus: Aset = Liabilitas + Ekuitas | Ekuitas = Aset - Liabilitas', 7.5, false, 71, 85, 105);
        $y += 4.5;

        // Two Column Layout
        $col1X = 15;  $colW = 87;
        $col2X = 108;

        // Header Kolom
        $this->text($col1X, $y + 3.2, 'AKTIVA / ASET', 8.5, true, 29, 78, 216);
        $this->text($col2X, $y + 3.2, 'PASIVA / LIABILITAS & EKUITAS', 8.5, true, 29, 78, 216);
        $y += 5.0;

        // Left rows (Aktiva)
        $leftY = $y;
        $this->text($col1X, $leftY + 3.0, 'Aset Lancar', 7.8, true, 71, 85, 105);
        $leftY += 4.0;
        $asetLancar = [
            ['desc' => 'Kas & Setara Kas', 'sub' => '', 'val' => $this->rp($nr['kas_bank'] ?? 0), 'type' => 'normal'],
        ];
        if (!empty($nr['piutang_usaha']) && (float)$nr['piutang_usaha'] > 0) {
            $asetLancar[] = ['desc' => 'Piutang Usaha', 'sub' => '', 'val' => $this->rp($nr['piutang_usaha']), 'type' => 'normal'];
        }
        if (!empty($nr['persediaan']) && (float)$nr['persediaan'] > 0) {
            $asetLancar[] = ['desc' => 'Persediaan Barang', 'sub' => '', 'val' => $this->rp($nr['persediaan']), 'type' => 'normal'];
        }
        $asetLancar[] = ['desc' => 'Total Aset Lancar', 'sub' => '', 'val' => $this->rp($nr['total_aset_lancar'] ?? 0), 'type' => 'highlight'];
        foreach ($asetLancar as $r) {
            $hasSub = !empty($r['sub']);
            $h = $hasSub ? 6.5 : 4.8;
            if ($r['type'] === 'highlight') $this->rect($col1X, $leftY, $colW, $h, 241, 245, 249);
            $this->text($col1X + 2, $leftY + 3.2, $r['desc'], 7.8, $r['type'] !== 'normal');
            if ($hasSub) {
                $this->text($col1X + 2, $leftY + 5.8, '-> ' . $r['sub'], 6.5, false, 100, 116, 139);
            }
            $this->text($col1X + 45, $leftY + ($hasSub ? 4.0 : 3.2), $r['val'], 8.0, $r['type'] !== 'normal', 15, 23, 42, 'R', 40);
            $leftY += $h;
        }

        if (!empty($nr['aset_tetap_neto']) && (float)$nr['aset_tetap_neto'] > 0) {
            $leftY += 1.5;
            $this->text($col1X, $leftY + 3.0, 'Aset Tetap', 7.8, true, 71, 85, 105);
            $leftY += 4.0;
            $asetTetap = [
                ['desc' => 'Aset Tetap Neto', 'val' => $this->rp($nr['aset_tetap_neto'] ?? 0), 'type' => 'highlight'],
            ];
            foreach ($asetTetap as $r) {
                $h = 4.8;
                if ($r['type'] === 'highlight') $this->rect($col1X, $leftY, $colW, $h, 241, 245, 249);
                $this->text($col1X + 2, $leftY + 3.2, $r['desc'], 7.8, $r['type'] !== 'normal');
                $this->text($col1X + 45, $leftY + 3.2, $r['val'], 8.0, $r['type'] !== 'normal', 15, 23, 42, 'R', 40);
                $leftY += $h;
            }
        }

        // Right rows (Pasiva)
        $rightY = $y;
        $utangBank = (float)($nr['utang_bank_pendek'] ?? 0) + (float)($nr['utang_jangka_panjang'] ?? 0);
        $this->text($col2X, $rightY + 3.0, 'Utang (Liabilitas)', 7.8, true, 71, 85, 105);
        $rightY += 4.0;
        $utangSupplier = (float)($nr['utang_usaha'] ?? 0);
        $liab = [];
        if ($utangSupplier > 0) {
            $liab[] = ['desc' => 'Utang Supplier', 'sub' => '', 'val' => $this->rp($utangSupplier), 'type' => 'normal'];
        }
        if ($utangBank > 0) {
            $liab[] = ['desc' => 'Utang Bank', 'sub' => '', 'val' => $this->rp($utangBank), 'type' => 'normal'];
        }
        $liab[] = ['desc' => 'TOTAL UTANG (LIABILITAS)', 'sub' => '', 'val' => $this->rp($nr['total_liabilitas'] ?? 0), 'type' => 'highlight'];

        foreach ($liab as $r) {
            $hasSub = !empty($r['sub']);
            $h = $hasSub ? 6.5 : 4.8;
            if ($r['type'] === 'highlight') $this->rect($col2X, $rightY, $colW, $h, 241, 245, 249);
            $this->text($col2X + 2, $rightY + 3.2, $r['desc'], 7.8, $r['type'] !== 'normal');
            if ($hasSub) {
                $this->text($col2X + 2, $rightY + 5.8, '-> ' . $r['sub'], 6.5, false, 100, 116, 139);
            }
            $this->text($col2X + 45, $rightY + ($hasSub ? 4.0 : 3.2), $r['val'], 8.0, $r['type'] !== 'normal', 15, 23, 42, 'R', 40);
            $rightY += $h;
        }

        $rightY += 1.5;
        $this->text($col2X, $rightY + 3.0, 'Modal (Ekuitas)', 7.8, true, 71, 85, 105);
        $rightY += 4.0;
        $ekuitas = [];
        if (isset($nr['modal_disetor']) && (float)$nr['modal_disetor'] != 0) {
            $ekuitas[] = ['desc' => 'Modal Disetor', 'val' => $this->rp($nr['modal_disetor'] ?? 0), 'type' => 'normal'];
        }
        $ekuitas[] = ['desc' => 'Laba Ditahan', 'val' => $this->rp($nr['laba_ditahan_akhir'] ?? 0), 'type' => 'normal'];
        $ekuitas[] = ['desc' => 'TOTAL MODAL (EKUITAS)', 'val' => $this->rp($nr['total_ekuitas'] ?? 0), 'type' => 'highlight'];

        foreach ($ekuitas as $r) {
            $h = 4.8;
            if ($r['type'] === 'highlight') $this->rect($col2X, $rightY, $colW, $h, 241, 245, 249);
            $this->text($col2X + 2, $rightY + 3.2, $r['desc'], 7.8, $r['type'] !== 'normal');
            $this->text($col2X + 45, $rightY + 3.2, $r['val'], 8.0, $r['type'] !== 'normal', 15, 23, 42, 'R', 40);
            $rightY += $h;
        }

        // Total Banners (Solid Blue)
        $maxY = max($leftY, $rightY) + 3.0;
        $bannerH = 7.5;
        $this->rect($col1X, $maxY, $colW, $bannerH, 29, 78, 216);
        $this->text($col1X + 3, $maxY + 4.8, 'TOTAL ASET', 9.0, true, 255, 255, 255);
        $this->text($col1X + 40, $maxY + 4.8, $this->rp($nr['total_aset'] ?? 0), 9.2, true, 255, 255, 255, 'R', 44);

        $this->rect($col2X, $maxY, $colW, $bannerH, 29, 78, 216);
        $this->text($col2X + 3, $maxY + 4.8, 'TOTAL UTANG + MODAL', 8.5, true, 255, 255, 255);
        $this->text($col2X + 45, $maxY + 4.8, $this->rp($nr['total_liabilitas_ekuitas'] ?? 0), 9.2, true, 255, 255, 255, 'R', 39);

        $this->renderFooter($page, $totalPages);
    }

    /**
     * LEMBAR 3: ARUS KAS (HASIL AKHIR), ANALISA RASIO & PENGESAHAN
     */
    protected function renderPageArusKasRasio(int $page, int $totalPages): void
    {
        $this->addPage();
        $y = $this->renderHeaderAndTitle('Laporan Arus Kas (Hasil Akhir), Analisa Rasio & Pengesahan');

        $ak = $this->hasil['arus_kas'] ?? [];
        $lr = $this->hasil['laba_rugi'] ?? [];
        $nr = $this->hasil['neraca'] ?? [];

        // VIII. ARUS KAS (HASIL AKHIR)
        $y += 1.5;
        $this->rect(15, $y, 180, 6.0, 29, 78, 216);
        $this->text(18, $y + 4.2, 'VIII. LAPORAN ARUS KAS (HASIL AKHIR ALIRAN KAS USAHA)', 9.0, true, 255, 255, 255);
        $y += 7.0;

        // Subtitle Rumus
        $this->text(18, $y + 3.0, 'Rumus: Kenaikan Kas = Kas Operasi + Kas Investasi + Kas Pendanaan | Kas Akhir = Kas Awal + Kas Operasi + Kas Investasi + Kas Pendanaan', 7.0, false, 71, 85, 105);
        $y += 4.5;

        $akSections = [
            [
                'header' => 'AKTIVITAS OPERASIONAL',
                'rows' => [
                    ['desc' => 'Kas Bersih Operasi Usaha', 'sub' => '', 'val' => $this->rp($ak['kas_operasional'] ?? 0), 'type' => 'highlight'],
                ]
            ],
        ];

        if (!empty($ak['pembelian_aset_tetap']) && (float)$ak['pembelian_aset_tetap'] > 0) {
            $akSections[] = [
                'header' => 'AKTIVITAS INVESTASI',
                'rows' => [
                    ['desc' => 'Pembelian Aset Tetap (Investasi)', 'sub' => '', 'val' => $this->rpParen(abs($ak['kas_investasi'] ?? $ak['pembelian_aset_tetap'])), 'type' => 'highlight'],
                ]
            ];
        }

        $akSections[] = [
            'header' => 'AKTIVITAS PENDANAAN',
            'rows' => [
                ['desc' => 'Pembayaran Pokok Utang Bank', 'sub' => '', 'val' => $this->rpParen($ak['cicilan_pokok'] ?? 0), 'type' => 'normal'],
                ['desc' => 'Kas Bersih Aktivitas Pendanaan', 'sub' => '', 'val' => $this->rp($ak['kas_pendanaan'] ?? 0), 'type' => 'highlight'],
            ]
        ];

        $akSections[] = [
            'header' => 'REKONSILIASI SALDO KAS (HASIL AKHIR)',
            'rows' => [
                ['desc' => 'Kenaikan (Penurunan) Kas Bersih', 'sub' => '', 'val' => $this->rp($ak['kenaikan_bersih_kas'] ?? 0), 'type' => 'normal'],
                ['desc' => 'Saldo Kas Awal Periode', 'sub' => '', 'val' => $this->rp($ak['saldo_awal_kas'] ?? 0), 'type' => 'normal'],
                ['desc' => 'SALDO KAS AKHIR PERIODE', 'sub' => '', 'val' => $this->rp($ak['kas_akhir'] ?? 0), 'type' => 'total'],
            ]
        ];

        foreach ($akSections as $sec) {
            $this->text(18, $y + 3.5, $sec['header'], 7.8, true, 29, 78, 216);
            $y += 4.5;

            foreach ($sec['rows'] as $r) {
                $rowH = 4.8;
                if ($r['type'] === 'highlight') {
                    $this->rect(15, $y, 180, $rowH, 241, 245, 249);
                } elseif ($r['type'] === 'total') {
                    $this->rect(15, $y, 180, $rowH + 0.5, 219, 234, 254);
                }
                $bold = ($r['type'] !== 'normal');
                $tcR  = ($r['type'] === 'total') ? 30 : 15;
                $tcG  = ($r['type'] === 'total') ? 64 : 23;
                $tcB  = ($r['type'] === 'total') ? 175 : 42;

                $this->text(18, $y + 3.5, $r['desc'], 8.2, $bold, $tcR, $tcG, $tcB);
                if (!empty($r['sub'])) {
                    $this->text(82, $y + 3.5, '-> ' . $r['sub'], 7.2, false, 100, 116, 139);
                }
                $this->text(125, $y + 3.5, $r['val'], 8.5, $bold, $tcR, $tcG, $tcB, 'R', 67);
                $y += ($r['type'] === 'total') ? ($rowH + 1.2) : $rowH;
            }
        }

        $y += 3.0;

        // IX. RASIO KEUANGAN UTAMA & KAPASITAS BAYAR (DSCR, DSR, CR Pro Forma, DER Pro Forma)
        $this->rect(15, $y, 180, 6.0, 29, 78, 216);
        $this->text(18, $y + 4.2, 'IX. ANALISA RASIO KEUANGAN & KAPASITAS BAYAR (PRO FORMA)', 8.8, true, 255, 255, 255);
        $y += 7.2;

        $rs = $this->hasil['rasio'] ?? [];
        $plafonPdf = (float)($rs['plafon_pengajuan'] ?? ($this->kredit['plafon_pengajuan'] ?? 0));
        $tenorPdf  = (int)($rs['tenor_bulan'] ?? ($this->kredit['tenor_bulan'] ?? 12));
        if ($tenorPdf <= 0) $tenorPdf = 12;

        $pendapatan  = (float)($lr['pendapatan'] ?? 0);
        $pendapatanBlnPdf = (float)($lr['pendapatan_bulanan'] ?? ($pendapatan > 0 ? $pendapatan / 12.0 : 0));
        $labaBersih  = (float)($lr['laba_bersih'] ?? 0);
        $npm         = ($pendapatan > 0) ? round(($labaBersih / $pendapatan) * 100, 2) : 0;

        $asetLancarVal  = (float)($nr['total_aset_lancar'] ?? 0);
        $utangLancarVal = (float)($nr['utang_usaha'] ?? 0) + (float)($nr['utang_bank_pendek'] ?? 0);
        $totLiabVal     = (float)($nr['total_liabilitas'] ?? 0);
        $totEkuitasVal  = (float)($nr['total_ekuitas'] ?? 0);

        $porsiLancarBaruPdf = ($plafonPdf > 0) ? (($tenorPdf > 12) ? ($plafonPdf * (12.0 / $tenorPdf)) : $plafonPdf) : 0.0;
        $cr = isset($rs['current_ratio']) && $rs['current_ratio'] !== null
            ? (float)$rs['current_ratio']
            : (($utangLancarVal + $porsiLancarBaruPdf) > 0
                ? round(($asetLancarVal + $plafonPdf) / ($utangLancarVal + $porsiLancarBaruPdf), 2)
                : 0.0);
        $der = isset($rs['der_pro_forma']) && $rs['der_pro_forma'] !== null
            ? (float)$rs['der_pro_forma']
            : ($totEkuitasVal > 0 ? round(($totLiabVal + $plafonPdf) / $totEkuitasVal, 2) : 0.0);

        $surplusBlnPdf = (float)($rs['surplus_tersedia'] ?? 0);
        $totAngsPdf    = (float)($rs['total_angsuran'] ?? 0);
        $dscrPdf       = isset($rs['dscr']) ? (float)$rs['dscr'] : ($totAngsPdf > 0 ? round($surplusBlnPdf / $totAngsPdf, 2) : 0.0);
        $dsrPdf        = isset($rs['dsr']) ? (float)$rs['dsr'] : ($pendapatanBlnPdf > 0 ? round(($totAngsPdf / $pendapatanBlnPdf) * 100, 2) : 0.0);

        if ($surplusBlnPdf != 0 || $totAngsPdf > 0) {
            $this->rect(15, $y, 180, 5.2, 239, 246, 255);
            $this->text(18, $y + 3.6, 'Surplus (EBITDA - PPh - Prive): ' . $this->rp(round($surplusBlnPdf)) . '/bln   |   Total Angsuran (Berjalan + Baru): ' . $this->rp(round($totAngsPdf)) . '/bln', 7.6, true, 30, 64, 175);
            $y += 6.2;
        }

        $cardW = 42.75;
        $cardH = 16.5;

        // Card 1: DSCR
        $this->rect(15, $y, $cardW, $cardH, 248, 250, 252);
        $this->line(15, $y, 15 + $cardW, $y, 226, 232, 240);
        $this->line(15, $y + $cardH, 15 + $cardW, $y + $cardH, 226, 232, 240);
        $this->line(15, $y, 15, $y + $cardH, 226, 232, 240);
        $this->line(15 + $cardW, $y, 15 + $cardW, $y + $cardH, 226, 232, 240);
        $this->text(17.5, $y + 4.3, 'DSCR (Coverage)', 7.6, true, 100, 116, 139);
        $this->text(17.5, $y + 11.0, number_format($dscrPdf, 2, ',', '.') . 'x', 12.0, true, $dscrPdf >= 1.3 ? 22 : 185, $dscrPdf >= 1.3 ? 101 : 28, $dscrPdf >= 1.3 ? 52 : 28);
        $this->text(17.5, $y + 14.5, 'Min Aman: >= 1.30x', 6.8, false, 71, 85, 105);

        // Card 2: DSR
        $cX2 = 15 + $cardW + 3;
        $this->rect($cX2, $y, $cardW, $cardH, 248, 250, 252);
        $this->line($cX2, $y, $cX2 + $cardW, $y, 226, 232, 240);
        $this->line($cX2, $y + $cardH, $cX2 + $cardW, $y + $cardH, 226, 232, 240);
        $this->line($cX2, $y, $cX2, $y + $cardH, 226, 232, 240);
        $this->line($cX2 + $cardW, $y, $cX2 + $cardW, $y + $cardH, 226, 232, 240);
        $this->text($cX2 + 2.5, $y + 4.3, 'DSR (Debt Service)', 7.6, true, 100, 116, 139);
        $this->text($cX2 + 2.5, $y + 11.0, number_format($dsrPdf, 2, ',', '.') . '%', 12.0, true, 29, 78, 216);
        $this->text($cX2 + 2.5, $y + 14.5, 'Maks: 35-40% (NPM ' . $npm . '%)', 6.8, false, 71, 85, 105);

        // Card 3: Current Ratio (x)
        $cX3 = $cX2 + $cardW + 3;
        $this->rect($cX3, $y, $cardW, $cardH, 248, 250, 252);
        $this->line($cX3, $y, $cX3 + $cardW, $y, 226, 232, 240);
        $this->line($cX3, $y + $cardH, $cX3 + $cardW, $y + $cardH, 226, 232, 240);
        $this->line($cX3, $y, $cX3, $y + $cardH, 226, 232, 240);
        $this->line($cX3 + $cardW, $y, $cX3 + $cardW, $y + $cardH, 226, 232, 240);
        $this->text($cX3 + 2.5, $y + 4.3, 'Current Ratio (Pro Forma)', 7.6, true, 100, 116, 139);
        $this->text($cX3 + 2.5, $y + 11.0, number_format($cr, 2, ',', '.') . 'x', 12.0, true, 22, 101, 52);
        $this->text($cX3 + 2.5, $y + 14.5, 'Likuiditas Lancar: >= 1.20x', 6.8, false, 22, 101, 52);

        // Card 4: DER Pro Forma
        $cX4 = $cX3 + $cardW + 3;
        $this->rect($cX4, $y, $cardW, $cardH, 248, 250, 252);
        $this->line($cX4, $y, $cX4 + $cardW, $y, 226, 232, 240);
        $this->line($cX4, $y + $cardH, $cX4 + $cardW, $y + $cardH, 226, 232, 240);
        $this->line($cX4, $y, $cX4, $y + $cardH, 226, 232, 240);
        $this->line($cX4 + $cardW, $y, $cX4 + $cardW, $y + $cardH, 226, 232, 240);
        $this->text($cX4 + 2.5, $y + 4.3, 'DER Pro Forma', 7.6, true, 100, 116, 139);
        $this->text($cX4 + 2.5, $y + 11.0, number_format($der, 2, ',', '.') . 'x', 12.0, true, 29, 78, 216);
        $this->text($cX4 + 2.5, $y + 14.5, 'Batas Solvabilitas: <= 3.00x', 6.8, false, 22, 101, 52);

        $y += $cardH + 4;

        // X. LEMBAR PERSETUJUAN & PENGESAHAN
        $this->rect(15, $y, 180, 6.0, 29, 78, 216);
        $this->text(18, $y + 4.2, 'X. LEMBAR PENGESAHAN & PERSETUJUAN KOMITE', 8.8, true, 255, 255, 255);
        $y += 7.5;

        $ttdW = 58;
        $ttdH = 28;

        // TTD 1: Account Officer
        $this->rect(15, $y, $ttdW, $ttdH, 255, 255, 255);
        $this->line(15, $y, 15 + $ttdW, $y, 226, 232, 240);
        $this->line(15, $y + $ttdH, 15 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->line(15, $y, 15, $y + $ttdH, 226, 232, 240);
        $this->line(15 + $ttdW, $y, 15 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->text(18, $y + 4.5, 'Diusulkan Oleh:', 7.8, false, 100, 116, 139);
        $this->text(18, $y + 8.5, 'Account Officer (AO)', 8.2, true, 15, 23, 42);
        $this->line(18, $y + 22, 15 + $ttdW - 3, $y + 22, 203, 213, 225, 0.5);
        $this->text(18, $y + 25.5, 'Nama & Tanda Tangan', 7.2, false, 148, 163, 184);

        // TTD 2: Reviewer / Risk Analyst
        $tX2 = 15 + $ttdW + 3;
        $this->rect($tX2, $y, $ttdW, $ttdH, 255, 255, 255);
        $this->line($tX2, $y, $tX2 + $ttdW, $y, 226, 232, 240);
        $this->line($tX2, $y + $ttdH, $tX2 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->line($tX2, $y, $tX2, $y + $ttdH, 226, 232, 240);
        $this->line($tX2 + $ttdW, $y, $tX2 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->text($tX2 + 3, $y + 4.5, 'Direview Oleh:', 7.8, false, 100, 116, 139);
        $this->text($tX2 + 3, $y + 8.5, 'Credit Risk Analyst', 8.2, true, 15, 23, 42);
        $this->line($tX2 + 3, $y + 22, $tX2 + $ttdW - 3, $y + 22, 203, 213, 225, 0.5);
        $this->text($tX2 + 3, $y + 25.5, 'Nama & Tanda Tangan', 7.2, false, 148, 163, 184);

        // TTD 3: Komite Kredit
        $tX3 = $tX2 + $ttdW + 3;
        $this->rect($tX3, $y, $ttdW, $ttdH, 255, 255, 255);
        $this->line($tX3, $y, $tX3 + $ttdW, $y, 226, 232, 240);
        $this->line($tX3, $y + $ttdH, $tX3 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->line($tX3, $y, $tX3, $y + $ttdH, 226, 232, 240);
        $this->line($tX3 + $ttdW, $y, $tX3 + $ttdW, $y + $ttdH, 226, 232, 240);
        $this->text($tX3 + 3, $y + 4.5, 'Disetujui Oleh:', 7.8, false, 100, 116, 139);
        $this->text($tX3 + 3, $y + 8.5, 'Komite Kredit (Pemutus)', 8.2, true, 15, 23, 42);
        $this->line($tX3 + 3, $y + 22, $tX3 + $ttdW - 3, $y + 22, 203, 213, 225, 0.5);
        $this->text($tX3 + 3, $y + 25.5, 'Nama & Tanda Tangan', 7.2, false, 148, 163, 184);

        $this->renderFooter($page, $totalPages);
    }

    /**
     * RENDER NERACA KHUSUS JIKA TARGET HANYA 'nr'
     */
    protected function renderPageNeracaRasio(int $page, int $totalPages): void
    {
        $this->renderPageLabaRugiNeraca($page, $totalPages);
    }

    protected function renderPageLabaRugiOnly(int $page, int $totalPages): void
    {
        $this->addPage();
        $y = $this->renderHeaderAndTitle('Laporan Data Keuangan');

        $lr = $this->hasil['laba_rugi'] ?? [];
        $karyawanList = !empty($this->kredit['daftar_karyawan']) ? json_decode($this->kredit['daftar_karyawan'], true) : [];
        $karyawanJml  = is_array($karyawanList) && count($karyawanList) > 0 ? count($karyawanList) : 2;

        $y += 4;
        $this->rect(15, $y, 180, 7.0, 29, 78, 216);
        $this->text(18, $y + 5.0, 'LAPORAN DATA KEUANGAN KOMPREHENSIF', 10.0, true, 255, 255, 255);
        $y += 9.0;

        $bebanOpGabunganOnly = (float)($lr['beban_operasional'] ?? 0) + (float)($lr['beban_lainnya'] ?? 0);
        $lrRows = [
            ['desc' => 'Pendapatan Usaha', 'val' => $this->rp($lr['pendapatan'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Harga Pokok Penjualan (HPP)', 'val' => $this->rpParen($lr['hpp'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Laba Kotor (Gross Profit)', 'val' => $this->rp($lr['laba_kotor'] ?? 0), 'type' => 'highlight'],
            ['desc' => 'Beban Gaji Karyawan (' . $karyawanJml . ' orang)', 'val' => $this->rpParen($lr['beban_gaji'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Beban Operasional, Sewa & Utilitas', 'val' => $this->rpParen($bebanOpGabunganOnly), 'type' => 'normal'],
            ['desc' => 'Penyusutan / Depresiasi Aset', 'val' => $this->rpParen($lr['beban_penyusutan'] ?? 0), 'type' => 'normal'],
            ['desc' => 'Laba Operasional (Operating Profit)', 'val' => $this->rp($lr['laba_operasional'] ?? 0), 'type' => 'highlight'],
        ];

        if (!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0) {
            $lrRows[] = ['desc' => 'Beban Bunga Pinjaman Bank', 'val' => $this->rpParen($lr['beban_bunga'] ?? 0), 'type' => 'normal'];
        }
        if ((!empty($lr['beban_bunga']) && (float)$lr['beban_bunga'] > 0) || (!empty($lr['pajak']) && (float)$lr['pajak'] > 0)) {
            $lrRows[] = ['desc' => 'Laba Sebelum Pajak', 'val' => $this->rp($lr['laba_sebelum_pajak'] ?? (($lr['laba_operasional'] ?? 0) - ($lr['beban_bunga'] ?? 0))), 'type' => 'normal'];
        }
        if (!empty($lr['pajak']) && (float)$lr['pajak'] > 0) {
            $lrRows[] = ['desc' => 'Pajak Penghasilan (PPh)', 'val' => $this->rpParen($lr['pajak']), 'type' => 'normal'];
        }

        $lrRows[] = ['desc' => 'LABA BERSIH (NET PROFIT)', 'val' => $this->rp($lr['laba_bersih'] ?? 0), 'type' => 'total'];

        foreach ($lrRows as $r) {
            $rowH = 7.0;
            if ($r['type'] === 'highlight') {
                $this->rect(15, $y, 180, $rowH, 241, 245, 249);
            } elseif ($r['type'] === 'total') {
                $this->rect(15, $y, 180, $rowH + 1.0, 219, 234, 254);
            }
            $bold = ($r['type'] !== 'normal');
            $tcR  = ($r['type'] === 'total') ? 30 : 15;
            $tcG  = ($r['type'] === 'total') ? 64 : 23;
            $tcB  = ($r['type'] === 'total') ? 175 : 42;

            $this->text(18, $y + 5.0, $r['desc'], 9.5, $bold, $tcR, $tcG, $tcB);
            $this->text(125, $y + 5.0, $r['val'], 9.5, $bold, $tcR, $tcG, $tcB, 'R', 67);
            $y += ($r['type'] === 'total') ? ($rowH + 2.0) : $rowH;
        }

        $this->renderFooter($page, $totalPages);
    }

    protected function renderPageArusKasOnly(int $page, int $totalPages): void
    {
        $this->addPage();
        $y = $this->renderHeaderAndTitle('Laporan Arus Kas');

        $ak = $this->hasil['arus_kas'] ?? [];

        $y += 4;
        $this->rect(15, $y, 180, 7.0, 29, 78, 216);
        $this->text(18, $y + 5.0, 'LAPORAN ARUS KAS (CASH FLOW)', 10.0, true, 255, 255, 255);
        $y += 9.0;

        $akSections = [
            [
                'header' => 'AKTIVITAS OPERASIONAL',
                'rows' => [
                    ['desc' => 'Laba Bersih Usaha', 'val' => $this->rp($ak['laba_bersih'] ?? 0), 'type' => 'normal'],
                    ['desc' => 'Kas Bersih Operasi', 'val' => $this->rp($ak['kas_operasional'] ?? 0), 'type' => 'highlight'],
                ]
            ],
        ];

        $akSections[] = [
            'header' => 'AKTIVITAS PENDANAAN',
            'rows' => [
                ['desc' => 'Pembayaran Pokok Bank', 'val' => $this->rpParen($ak['cicilan_pokok'] ?? 0), 'type' => 'normal'],
                ['desc' => 'Kas Bersih Pendanaan', 'val' => $this->rp($ak['kas_pendanaan'] ?? 0), 'type' => 'highlight'],
            ]
        ];

        $akSections[] = [
            'header' => 'REKONSILIASI KAS',
            'rows' => [
                ['desc' => 'Kenaikan Kas Bersih', 'val' => $this->rp($ak['kenaikan_bersih_kas'] ?? 0), 'type' => 'normal'],
                ['desc' => 'Saldo Kas Awal', 'val' => $this->rp($ak['saldo_awal_kas'] ?? 0), 'type' => 'normal'],
                ['desc' => 'SALDO KAS AKHIR', 'val' => $this->rp($ak['kas_akhir'] ?? 0), 'type' => 'total'],
            ]
        ];

        foreach ($akSections as $sec) {
            $this->text(18, $y + 4.2, $sec['header'], 8.5, true, 29, 78, 216);
            $y += 5.5;

            foreach ($sec['rows'] as $r) {
                $rowH = 5.2;
                if ($r['type'] === 'highlight') {
                    $this->rect(15, $y, 180, $rowH, 241, 245, 249);
                } elseif ($r['type'] === 'total') {
                    $this->rect(15, $y, 180, $rowH + 0.8, 219, 234, 254);
                }
                $bold = ($r['type'] !== 'normal');
                $tcR  = ($r['type'] === 'total') ? 30 : 15;
                $tcG  = ($r['type'] === 'total') ? 64 : 23;
                $tcB  = ($r['type'] === 'total') ? 175 : 42;

                $this->text(18, $y + 3.8, $r['desc'], 9.0, $bold, $tcR, $tcG, $tcB);
                $this->text(125, $y + 3.8, $r['val'], 9.0, $bold, $tcR, $tcG, $tcB, 'R', 67);
                $y += ($r['type'] === 'total') ? ($rowH + 1.5) : $rowH;
            }
        }

        $this->renderFooter($page, $totalPages);
    }

    protected function buildPdfString(): string
    {
        $out = $this->buffer;
        $n   = 2;
        $pageObjIds    = [];
        $contentObjIds = [];
        $numPages      = count($this->pageContent);

        for ($i = 1; $i <= $numPages; $i++) {
            $n++; $pageObjIds[$i] = $n;
            $n++; $contentObjIds[$i] = $n;
        }

        $offsets = [];
        $offsets[1] = strlen($out);
        $out .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        $kidsStr = '';
        foreach ($pageObjIds as $pid) $kidsStr .= "$pid 0 R ";
        $offsets[2] = strlen($out);
        $out .= "2 0 obj\n<< /Type /Pages /Kids [$kidsStr] /Count $numPages >>\nendobj\n";

        $n++; $f1Id = $n;
        $offsets[$f1Id] = strlen($out);
        $out .= "$f1Id 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";

        $n++; $f2Id = $n;
        $offsets[$f2Id] = strlen($out);
        $out .= "$f2Id 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";

        for ($i = 1; $i <= $numPages; $i++) {
            $pid = $pageObjIds[$i];
            $cid = $contentObjIds[$i];

            $offsets[$pid] = strlen($out);
            $out .= "$pid 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Contents $cid 0 R /Resources << /Font << /F1 $f1Id 0 R /F2 $f2Id 0 R >> >> >>\nendobj\n";

            $stream = $this->pageContent[$i];
            $len    = strlen($stream);
            $offsets[$cid] = strlen($out);
            $out .= "$cid 0 obj\n<< /Length $len >>\nstream\n" . $stream . "endstream\nendobj\n";
        }

        $xrefOffset = strlen($out);
        $totalObjs  = $n;
        $out .= "xref\n0 " . ($totalObjs + 1) . "\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $totalObjs; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $out .= "trailer\n<< /Size " . ($totalObjs + 1) . " /Root 1 0 R >>\nstartxref\n$xrefOffset\n%%EOF";

        return $out;
    }
}
