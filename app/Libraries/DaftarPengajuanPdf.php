<?php

namespace App\Libraries;

/**
 * Generator PDF murni PHP (A4 Landscape) untuk Rekapitulasi Daftar Pengajuan Kredit (CAM).
 * Mendukung multi-halaman otomatis, ringkasan KPI, info filter aktif, dan pemisahan peran Draft.
 */
class DaftarPengajuanPdf
{
    protected string $buffer = '';
    protected array $pageContent = [];
    protected int $currentPage = 0;

    protected array $rows = [];
    protected array $meta = [];

    protected float $pageW = 297.0;
    protected float $pageH = 210.0;
    protected float $marginL = 12.0;
    protected float $contentW = 273.0;
    protected float $bottomLimit = 188.0;

    /** @var array<int, array{key: string, label: string, width: float, align: string}> */
    protected array $columns = [
        ['key' => 'no',       'label' => 'NO',                   'width' => 10.0, 'align' => 'C'],
        ['key' => 'tanggal',  'label' => 'TANGGAL BUAT',         'width' => 22.0, 'align' => 'L'],
        ['key' => 'aplikasi', 'label' => 'NO. APLIKASI',         'width' => 36.0, 'align' => 'L'],
        ['key' => 'debitur',  'label' => 'NAMA DEBITUR & USAHA', 'width' => 55.0, 'align' => 'L'],
        ['key' => 'tipe',     'label' => 'TIPE DEBITUR',         'width' => 24.0, 'align' => 'L'],
        ['key' => 'plafon',   'label' => 'PLAFON PINJAMAN',      'width' => 34.0, 'align' => 'R'],
        ['key' => 'skema',    'label' => 'SKEMA & TENOR',        'width' => 34.0, 'align' => 'L'],
        ['key' => 'jaminan',  'label' => 'JAMINAN',              'width' => 28.0, 'align' => 'L'],
        ['key' => 'status',   'label' => 'STATUS',               'width' => 30.0, 'align' => 'C'],
    ];

    public function __construct(array $rows = [], array $meta = [])
    {
        $this->buffer = "%PDF-1.4\n";
        $this->rows   = array_values($rows);
        $this->meta   = $meta;
    }

    public function generate(): string
    {
        $this->addPage();
        $y = $this->renderFirstPageHeader();
        $y = $this->renderTableHeader($y);

        if (empty($this->rows)) {
            $this->rect($this->marginL, $y, $this->contentW, 18, 248, 250, 252, true);
            $this->rect($this->marginL, $y, $this->contentW, 18, 226, 232, 240, false);
            $this->text(
                $this->marginL,
                $y + 10.5,
                'Tidak ada data pengajuan kredit yang sesuai dengan filter atau rentang waktu yang dipilih.',
                9.5,
                false,
                100,
                116,
                139,
                'C',
                $this->contentW
            );
            $this->renderFooters();
            return $this->buildPdfString();
        }

        $rowH = 11.2;
        $totalPlafon = 0.0;

        foreach ($this->rows as $idx => $row) {
            if ($y + $rowH > $this->bottomLimit) {
                $this->addPage();
                $y = $this->renderContinuationHeader();
                $y = $this->renderTableHeader($y);
            }

            $totalPlafon += (float)($row['plafon_pengajuan'] ?? 0);
            $this->renderTableRow($idx + 1, $row, $y, $rowH, ($idx % 2 === 1));
            $y += $rowH;
        }

        // Total row
        if ($y + 10 > $this->bottomLimit) {
            $this->addPage();
            $y = $this->renderContinuationHeader();
        }

        $this->rect($this->marginL, $y + 1, $this->contentW, 9.5, 239, 246, 255, true);
        $this->line($this->marginL, $y + 1, $this->marginL + $this->contentW, $y + 1, 147, 197, 253, 0.7);
        $this->line($this->marginL, $y + 10.5, $this->marginL + $this->contentW, $y + 10.5, 147, 197, 253, 0.7);

        $this->text($this->marginL + 4, $y + 6.9, 'TOTAL AKUMULASI (' . count($this->rows) . ' PENGAJUAN)', 8.5, true, 30, 58, 138);
        $this->text($this->marginL + 147, $y + 6.9, $this->rp($totalPlafon), 9.0, true, 30, 64, 175, 'R', 32.0);

        $this->renderFooters();
        return $this->buildPdfString();
    }

    protected function addPage(): void
    {
        $this->currentPage++;
        $this->pageContent[$this->currentPage] = '';
    }

    protected function renderFirstPageHeader(): float
    {
        $namaApp      = $this->cleanText((string)($this->meta['nama_aplikasi'] ?? 'OTW Kredit'));
        $namaLembaga  = $this->cleanText((string)($this->meta['nama_lembaga'] ?? 'Lembaga Pembiayaan'));
        $dicetakOleh  = $this->cleanText((string)($this->meta['dicetak_oleh'] ?? '-'));
        $jabatanLabel = $this->cleanText((string)($this->meta['jabatan_label'] ?? '-'));
        $printedAt    = $this->cleanText((string)($this->meta['printed_at'] ?? date('d M Y H:i')));
        $hideDraft    = !empty($this->meta['hide_draft_role']);

        // Banner header
        $this->rect($this->marginL, 10, $this->contentW, 20, 15, 23, 42, true);
        $this->rect($this->marginL, 10, 4, 20, 37, 99, 235, true);

        $this->text($this->marginL + 8, 17.5, 'LAPORAN REKAPITULASI PENGAJUAN KREDIT (CAM)', 12.5, true, 255, 255, 255);
        $this->text($this->marginL + 8, 24.0, $namaApp . ' - ' . $namaLembaga, 8.5, false, 191, 219, 254);

        $this->text($this->marginL + 165, 17.0, 'Dicetak Oleh: ' . $this->truncateText($dicetakOleh . ' (' . $jabatanLabel . ')', 100, 8.0), 8.0, true, 255, 255, 255, 'R', 102);
        $this->text($this->marginL + 165, 23.5, 'Waktu Cetak: ' . $printedAt, 7.8, false, 203, 213, 225, 'R', 102);

        // Bar filter aktif
        $rentangLabel = $this->cleanText((string)($this->meta['rentang_label'] ?? 'Semua Rentang Waktu'));
        $tipeLabel    = $this->cleanText((string)($this->meta['tipe_label'] ?? 'Semua Tipe Debitur'));
        $searchQuery  = trim($this->cleanText((string)($this->meta['search_query'] ?? '')));

        $this->rect($this->marginL, 32, $this->contentW, 8.5, 248, 250, 252, true);
        $this->rect($this->marginL, 32, $this->contentW, 8.5, 226, 232, 240, false);

        $filterText = 'Rentang Waktu: ' . $rentangLabel . '   |   Tipe Debitur: ' . $tipeLabel;
        if ($searchQuery !== '') {
            $filterText .= '   |   Kata Kunci: "' . $searchQuery . '"';
        }
        $this->text($this->marginL + 3.5, 37.5, $this->truncateText($filterText, $this->contentW - 7, 7.8), 7.8, true, 51, 65, 85);

        // Hitung statistik KPI untuk data terfilter
        $totalCount    = count($this->rows);
        $totalPlafon   = 0.0;
        $approvedCount = 0;
        $processCount  = 0;

        foreach ($this->rows as $r) {
            $totalPlafon += (float)($r['plafon_pengajuan'] ?? 0);
            $stKey = (string)($r['status_key'] ?? 'draft');
            if (in_array($stKey, ['disetujui', 'bersyarat'], true)) {
                $approvedCount++;
            }
            if ($hideDraft) {
                if (in_array($stKey, ['diajukan', 'menunggu_ceo', 'revisi'], true)) {
                    $processCount++;
                }
            } else {
                if (in_array($stKey, ['draft', 'diajukan', 'menunggu_ceo', 'revisi'], true)) {
                    $processCount++;
                }
            }
        }

        $cards = [
            [
                'title' => 'TOTAL APLIKASI',
                'val'   => number_format($totalCount, 0, ',', '.'),
                'sub'   => 'Data sesuai filter aktif',
                'rgb'   => [15, 23, 42],
                'bg'    => [255, 255, 255],
            ],
            [
                'title' => 'TOTAL PLAFON DIAJUKAN',
                'val'   => $this->rp($totalPlafon),
                'sub'   => 'Akumulasi plafon terfilter',
                'rgb'   => [29, 78, 216],
                'bg'    => [239, 246, 255],
            ],
            [
                'title' => 'DISETUJUI KOMITE',
                'val'   => number_format($approvedCount, 0, ',', '.'),
                'sub'   => 'Disetujui & Bersyarat',
                'rgb'   => [4, 120, 87],
                'bg'    => [236, 253, 245],
            ],
            [
                'title' => $hideDraft ? 'DALAM ANALISA / PROSES' : 'DRAFT / DALAM ANALISA',
                'val'   => number_format($processCount, 0, ',', '.'),
                'sub'   => $hideDraft ? 'Diajukan, menunggu CEO, atau revisi' : 'Menunggu finalisasi & review',
                'rgb'   => [180, 83, 9],
                'bg'    => [255, 251, 235],
            ],
        ];

        $gap   = 4.0;
        $cardW = ($this->contentW - ($gap * 3)) / 4;
        $cardY = 43.0;
        $cardH = 15.0;

        foreach ($cards as $i => $c) {
            $cx = $this->marginL + ($i * ($cardW + $gap));
            $this->rect($cx, $cardY, $cardW, $cardH, $c['bg'][0], $c['bg'][1], $c['bg'][2], true);
            $this->rect($cx, $cardY, $cardW, $cardH, 203, 213, 225, false);
            $this->text($cx + 3.5, $cardY + 4.8, $c['title'], 6.8, true, $c['rgb'][0], $c['rgb'][1], $c['rgb'][2]);
            $this->text($cx + 3.5, $cardY + 10.2, $this->truncateText($c['val'], $cardW - 7, 10.5, true), 10.5, true, $c['rgb'][0], $c['rgb'][1], $c['rgb'][2]);
            $this->text($cx + 3.5, $cardY + 13.7, $this->truncateText($c['sub'], $cardW - 7, 6.5), 6.5, false, 100, 116, 139);
        }

        return 61.0;
    }

    protected function renderContinuationHeader(): float
    {
        $rentangLabel = $this->cleanText((string)($this->meta['rentang_label'] ?? 'Semua Rentang Waktu'));
        $this->text($this->marginL, 14.5, 'LAPORAN REKAPITULASI PENGAJUAN KREDIT (LANJUTAN)', 10.0, true, 15, 23, 42);
        $this->text($this->marginL + 150, 14.5, 'Filter: ' . $this->truncateText($rentangLabel, 120, 7.8), 7.8, false, 100, 116, 139, 'R', 123);
        $this->line($this->marginL, 17.5, $this->marginL + $this->contentW, 17.5, 203, 213, 225, 0.5);
        return 20.5;
    }

    protected function renderTableHeader(float $y): float
    {
        $h = 8.2;
        $this->rect($this->marginL, $y, $this->contentW, $h, 30, 41, 59, true);

        $x = $this->marginL;
        foreach ($this->columns as $col) {
            $w     = $col['width'];
            $align = $col['align'];
            $tx    = ($align === 'L') ? ($x + 2.0) : $x;
            $tw    = ($align === 'L') ? ($w - 4.0) : (($align === 'R') ? ($w - 2.0) : $w);
            $this->text($tx, $y + 5.3, $col['label'], 7.0, true, 255, 255, 255, $align, $tw);
            $x += $w;
        }

        return $y + $h;
    }

    protected function renderTableRow(int $no, array $row, float $y, float $h, bool $striped): void
    {
        if ($striped) {
            $this->rect($this->marginL, $y, $this->contentW, $h, 248, 250, 252, true);
        } else {
            $this->rect($this->marginL, $y, $this->contentW, $h, 255, 255, 255, true);
        }
        $this->line($this->marginL, $y + $h, $this->marginL + $this->contentW, $y + $h, 226, 232, 240, 0.35);

        $x = $this->marginL;

        // 1. NO
        $w = $this->columns[0]['width'];
        $this->text($x, $y + 6.4, (string)$no, 8.0, true, 71, 85, 105, 'C', $w);
        $x += $w;

        // 2. TANGGAL BUAT
        $w = $this->columns[1]['width'];
        $tglDisp = $this->cleanText((string)($row['tanggal_display'] ?? '-'));
        $this->text($x + 2.0, $y + 6.4, $this->truncateText($tglDisp, $w - 3.5, 7.6), 7.6, false, 51, 65, 85);
        $x += $w;

        // 3. NO. APLIKASI
        $w = $this->columns[2]['width'];
        $noApp = $this->cleanText((string)($row['nomor_aplikasi'] ?? '-'));
        $tipeApp = $this->cleanText((string)($row['tipe_aplikasi'] ?? 'Fasilitas Baru'));
        $this->text($x + 2.0, $y + 4.7, $this->truncateText($noApp, $w - 3.5, 7.6, true), 7.6, true, 15, 23, 42);
        $this->text($x + 2.0, $y + 8.9, $this->truncateText($tipeApp, $w - 3.5, 6.8), 6.8, false, 100, 116, 139);
        $x += $w;

        // 4. NAMA DEBITUR & USAHA
        $w = $this->columns[3]['width'];
        $deb   = $this->cleanText((string)($row['nama_debitur'] ?: '-'));
        $usaha = $this->cleanText((string)($row['nama_usaha'] ?: ($row['jenis_debitur'] ?? 'Individu')));
        $this->text($x + 2.0, $y + 4.7, $this->truncateText($deb, $w - 3.5, 7.8, true), 7.8, true, 15, 23, 42);
        $this->text($x + 2.0, $y + 8.9, $this->truncateText($usaha, $w - 3.5, 6.9), 6.9, false, 100, 116, 139);
        $x += $w;

        // 5. TIPE DEBITUR
        $w = $this->columns[4]['width'];
        $tipeKey = (string)($row['tipe_debitur_key'] ?? 'perorangan');
        $isBadan = ($tipeKey === 'badan_usaha');
        $this->text(
            $x + 2.0,
            $y + 6.4,
            $isBadan ? 'Badan Usaha' : 'Perorangan',
            7.4,
            true,
            $isBadan ? 67 : 29,
            $isBadan ? 56 : 78,
            $isBadan ? 202 : 216
        );
        $x += $w;

        // 6. PLAFON PINJAMAN
        $w = $this->columns[5]['width'];
        $plafonStr = $this->rp($row['plafon_pengajuan'] ?? 0);
        $this->text($x, $y + 6.4, $this->truncateText($plafonStr, $w - 3.0, 7.8, true), 7.8, true, 29, 78, 216, 'R', $w - 2.0);
        $x += $w;

        // 7. SKEMA & TENOR
        $w = $this->columns[6]['width'];
        $skema = $this->cleanText((string)($row['skema_pembayaran'] ?? 'Balloon'));
        $tenor = (int)($row['tenor_bulan'] ?? 12) . ' Bln (' . (float)($row['bunga_per_bulan'] ?? 0) . '%/bln)';
        $this->text($x + 2.0, $y + 4.7, $this->truncateText($skema, $w - 3.5, 7.5, true), 7.5, true, 30, 41, 59);
        $this->text($x + 2.0, $y + 8.9, $this->truncateText($tenor, $w - 3.5, 6.8), 6.8, false, 100, 116, 139);
        $x += $w;

        // 8. JAMINAN
        $w = $this->columns[7]['width'];
        $jam = $this->cleanText((string)($row['jenis_jaminan'] ?? 'On Hand'));
        $this->text($x + 2.0, $y + 6.4, $this->truncateText($jam, $w - 3.5, 7.3), 7.3, false, 51, 65, 85);
        $x += $w;

        // 9. STATUS
        $w = $this->columns[8]['width'];
        $stKey   = (string)($row['status_key'] ?? 'draft');
        $stLabel = $this->cleanText((string)($row['status_label'] ?? 'Draft'));
        [$sr, $sg, $sb, $br, $bg, $bb] = $this->statusColors($stKey);

        $pillW = $w - 4.0;
        $this->rect($x + 2.0, $y + 2.7, $pillW, 5.8, $br, $bg, $bb, true);
        $this->text($x + 2.0, $y + 6.7, $this->truncateText($stLabel, $pillW - 2.0, 7.1, true), 7.1, true, $sr, $sg, $sb, 'C', $pillW);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}
     */
    protected function statusColors(string $key): array
    {
        return match ($key) {
            'disetujui'    => [4, 120, 87, 236, 253, 245],
            'bersyarat'    => [146, 64, 14, 254, 243, 199],
            'ditolak'      => [190, 18, 60, 255, 228, 230],
            'revisi'       => [126, 34, 206, 243, 232, 255],
            'menunggu_ceo' => [67, 56, 202, 224, 231, 255],
            'diajukan'     => [29, 78, 216, 219, 234, 254],
            default        => [71, 85, 105, 241, 245, 249],
        };
    }

    protected function renderFooters(): void
    {
        $totalPages = count($this->pageContent);
        $namaApp    = $this->cleanText((string)($this->meta['nama_aplikasi'] ?? 'OTW Kredit'));

        for ($p = 1; $p <= $totalPages; $p++) {
            $this->currentPage = $p;
            $this->line($this->marginL, 194.5, $this->marginL + $this->contentW, 194.5, 226, 232, 240, 0.5);
            $this->text(
                $this->marginL,
                199.5,
                $namaApp . ' - Rekapitulasi Pengajuan Kredit (Dokumen Internal)',
                7.5,
                false,
                100,
                116,
                139
            );
            $this->text(
                $this->marginL + 190,
                199.5,
                'Halaman ' . $p . ' dari ' . $totalPages,
                7.5,
                true,
                100,
                116,
                139,
                'R',
                $this->contentW - 190
            );
        }
    }

    protected function rect(float $x, float $y, float $w, float $h, int $r, int $g, int $b, bool $fill = true): void
    {
        $k  = 2.83465;
        $px = $x * $k;
        $py = ($this->pageH - $y - $h) * $k;
        $pw = $w * $k;
        $ph = $h * $k;
        $rf = round($r / 255, 3);
        $gf = round($g / 255, 3);
        $bf = round($b / 255, 3);
        $op = $fill ? 'f' : 's';
        if ($fill) {
            $this->pageContent[$this->currentPage] .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re %s\n", $rf, $gf, $bf, $px, $py, $pw, $ph, $op);
        } else {
            $this->pageContent[$this->currentPage] .= sprintf("%.3f %.3f %.3f RG 0.50 w %.2f %.2f %.2f %.2f re %s\n", $rf, $gf, $bf, $px, $py, $pw, $ph, $op);
        }
    }

    protected function line(float $x1, float $y1, float $x2, float $y2, int $r = 203, int $g = 213, int $b = 225, float $w = 0.5): void
    {
        $k   = 2.83465;
        $px1 = $x1 * $k;
        $py1 = ($this->pageH - $y1) * $k;
        $px2 = $x2 * $k;
        $py2 = ($this->pageH - $y2) * $k;
        $rf  = round($r / 255, 3);
        $gf  = round($g / 255, 3);
        $bf  = round($b / 255, 3);
        $this->pageContent[$this->currentPage] .= sprintf("%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S\n", $rf, $gf, $bf, $w, $px1, $py1, $px2, $py2);
    }

    protected function text(
        float $x,
        float $y,
        string $text,
        float $size = 9.0,
        bool $bold = false,
        int $r = 15,
        int $g = 23,
        int $b = 42,
        string $align = 'L',
        float $w = 0.0
    ): void {
        $k    = 2.83465;
        $px   = $x * $k;
        $py   = ($this->pageH - $y) * $k;
        $font = $bold ? '/F2' : '/F1';
        $rf   = round($r / 255, 3);
        $gf   = round($g / 255, 3);
        $bf   = round($b / 255, 3);

        $clean    = $this->cleanText($text);
        $s        = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
        $estPtW   = $this->estimateTextWidthMm($clean, $size, $bold) * $k;

        if ($align === 'R' && $w > 0) {
            $px = ($x + $w) * $k - $estPtW;
        } elseif ($align === 'C' && $w > 0) {
            $px = $x * $k + (($w * $k - $estPtW) / 2);
            if ($px < $x * $k) {
                $px = $x * $k;
            }
        }

        $this->pageContent[$this->currentPage] .= sprintf("BT %s %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET\n", $font, $size, $rf, $gf, $bf, $px, $py, $s);
    }

    protected function cleanText(string $text): string
    {
        $replaced = strtr($text, [
            "\r\n" => ' ',
            "\n"   => ' ',
            "\r"   => ' ',
            "\t"   => ' ',
            '–'    => '-',
            '—'    => '-',
            '−'    => '-',
            '•'    => '-',
            '“'    => '"',
            '”'    => '"',
            '‘'    => "'",
            '’'    => "'",
            "\xC2\xA0" => ' ',
        ]);
        $ascii = preg_replace('/[^\x20-\x7E]/', '', $replaced) ?? '';
        return trim(preg_replace('/\s+/', ' ', $ascii) ?? $ascii);
    }

    protected function estimateTextWidthMm(string $text, float $fontSizePt, bool $bold = false): float
    {
        $factor = $bold ? 0.54 : 0.49;
        return strlen($text) * $fontSizePt * $factor * 0.352778;
    }

    protected function truncateText(string $text, float $maxWidthMm, float $fontSizePt, bool $bold = false): string
    {
        $clean = $this->cleanText($text);
        if ($this->estimateTextWidthMm($clean, $fontSizePt, $bold) <= $maxWidthMm) {
            return $clean;
        }
        $len = strlen($clean);
        while ($len > 3 && $this->estimateTextWidthMm(substr($clean, 0, $len) . '...', $fontSizePt, $bold) > $maxWidthMm) {
            $len--;
        }
        return $len > 0 ? substr($clean, 0, $len) . '...' : '';
    }

    protected function rp(mixed $val): string
    {
        if ($val === null || $val === '') {
            return 'Rp 0';
        }
        return 'Rp ' . number_format((float)$val, 0, ',', '.');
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
        foreach ($pageObjIds as $pid) {
            $kidsStr .= "$pid 0 R ";
        }
        $offsets[2] = strlen($out);
        $out .= "2 0 obj\n<< /Type /Pages /Kids [$kidsStr] /Count $numPages >>\nendobj\n";

        $n++; $f1Id = $n;
        $offsets[$f1Id] = strlen($out);
        $out .= "$f1Id 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";

        $n++; $f2Id = $n;
        $offsets[$f2Id] = strlen($out);
        $out .= "$f2Id 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";

        $wPt = round($this->pageW * 2.83465, 2);
        $hPt = round($this->pageH * 2.83465, 2);

        for ($i = 1; $i <= $numPages; $i++) {
            $pid = $pageObjIds[$i];
            $cid = $contentObjIds[$i];

            $offsets[$pid] = strlen($out);
            $out .= "$pid 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $wPt $hPt] /Contents $cid 0 R /Resources << /Font << /F1 $f1Id 0 R /F2 $f2Id 0 R >> >> >>\nendobj\n";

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
