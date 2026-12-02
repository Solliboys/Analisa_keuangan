<?php

namespace Tests\Unit;

use App\Models\KreditRekeningModel;
use App\Services\GeminiAiService;
use App\Services\LaporanKeuanganService;
use PHPUnit\Framework\TestCase;

final class LaporanPrivePengurusTest extends TestCase
{
    private LaporanKeuanganService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanKeuanganService();
    }

    /**
     * Helper hitung rasio & kapasitas bayar bulanan menggunakan output rasio standar dari LaporanKeuanganService
     */
    private function hitungRasioBulanan(array $hasil, float $plafon, float $bungaTahun, int $tenorBulan, float $cicilanSlik = 0.0): array
    {
        $lr = $hasil['laba_rugi'];
        $ak = $hasil['arus_kas'];
        $nr = $hasil['neraca'];
        $rs = $hasil['rasio'] ?? [];

        $ebitdaBulanan = (float)($lr['ebitda_bulanan'] ?? $lr['laba_operasional_bulanan']);
        $pajakBulanan  = (float)($lr['pajak_bulanan'] ?? 0);
        $priveBulanan  = (float)($ak['prive_bulanan'] ?? 0);
        $surplus       = isset($rs['surplus_tersedia'])
            ? (float)$rs['surplus_tersedia']
            : ($ebitdaBulanan - $pajakBulanan - $priveBulanan);

        $r = $bungaTahun / 12 / 100;
        $angsuranRaw = isset($rs['angsuran_baru']) && (float)$rs['angsuran_baru'] > 0
            ? (float)$rs['angsuran_baru']
            : (($r === 0.0) ? ($plafon / $tenorBulan) : ($plafon * $r / (1 - pow(1 + $r, -$tenorBulan))));
        $totalAngsuran = $angsuranRaw + $cicilanSlik;

        $sisaKas     = $surplus - $totalAngsuran;
        $dscr        = $totalAngsuran > 0 ? round($surplus / $totalAngsuran, 2) : 0.0;
        $ekuitas     = (float)$nr['total_ekuitas'];
        $utang       = (float)$nr['total_liabilitas'];
        $derProForma = $ekuitas > 0 ? round(($utang + $plafon) / $ekuitas, 2) : null;

        if ($dscr >= 1.30) {
            $status = 'sehat / memadai';
        } elseif ($dscr >= 1.00) {
            $status = 'belum memenuhi minimum 1,30x';
        } else {
            $status = 'tidak mampu menutup angsuran';
        }

        return [
            'laba_operasional' => (float)$lr['laba_operasional_bulanan'],
            'prive'            => -$priveBulanan,
            'surplus'          => round($surplus),
            'angsuran'         => (int)round($angsuranRaw),
            'sisa_kas'         => (int)round($sisaKas),
            'dscr'             => $dscr,
            'der_pro_forma'    => $derProForma,
            'status'           => $status,
        ];
    }

    private function baseSimulasiInput(float $priveBulanan = 0.0, float $priveTahunanMutasi = 0.0): array
    {
        return [
            'pendapatan'              => 350000000,
            'hpp'                     => 229350000,
            'beban_gaji'              => 36000000,
            'detail_beban_lainnya_rk' => json_encode([
                ['nama' => 'Logistik', 'nominal' => 12500000],
                ['nama' => 'Pajak', 'nominal' => 5200000],
                ['nama' => 'Listrik & Air', 'nominal' => 3200000],
                ['nama' => 'Internet', 'nominal' => 1100000],
                ['nama' => 'Admin', 'nominal' => 150000],
            ]),
            'input_prive_dividen'     => $priveBulanan,
            'prive_tahunan_mutasi'    => $priveTahunanMutasi,
            'input_capex'             => 26000000,
            'aset_sudah_dimiliki'     => true,
            'neraca_awal_kas'         => 180000000,
            'plafon_pengajuan'        => 500000000,
            'suku_bunga'              => 12,
            'tenor'                   => 12,
        ];
    }

    /**
     * a) Prive = 35 jt/bulan dari mutasi rekening koran -> DSCR 0,62x, kas akhir 510 jt, Neraca seimbang
     */
    public function testPrive35JutaDariMutasiRekeningKoran(): void
    {
        $txs = [];
        for ($i = 1; $i <= 12; $i++) {
            $txs[] = [
                'tanggal'    => '2026-' . sprintf('%02d', $i) . '-10',
                'keterangan' => 'PENJUALAN TUNAI',
                'kredit'     => 350000000,
                'debit'      => 0,
                'saldo'      => 545000000,
            ];
            $txs[] = [
                'tanggal'    => '2026-' . sprintf('%02d', $i) . '-15',
                'keterangan' => 'PENARIKAN PRIVE PENGURUS',
                'kredit'     => 0,
                'debit'      => 35000000,
                'saldo'      => 510000000,
            ];
        }

        $parsed = GeminiAiService::klasifikasiDanRekonsiliasiRekening([
            'jumlah_bulan' => 12,
            'saldo_awal'   => 180000000,
            'saldo_akhir'  => 510000000,
            'transaksi'    => $txs,
        ]);

        $this->assertEquals(35000000, $parsed['prive_bulanan']);
        $this->assertEquals(420000000, $parsed['prive_tahunan']);
        $this->assertEquals(12 * $parsed['prive_bulanan'], $parsed['prive_tahunan']);

        $agg = KreditRekeningModel::hitungAgregatRekening([[
            'nomor_rekening'      => '1234567890',
            'jumlah_bulan'        => 12,
            'total_mutasi_kredit' => 4200000000,
            'total_mutasi_debit'  => 420000000,
            'saldo_awal'          => 180000000,
            'saldo_akhir'         => 510000000,
            'transaksi_json'      => json_encode($parsed['transaksi']),
        ]]);

        $this->assertEquals(35000000, $agg['total_prive_bulanan']);
        $this->assertEquals(420000000, $agg['total_prive_tahunan']);
        $this->assertEquals(12 * $agg['total_prive_bulanan'], $agg['total_prive_tahunan']);

        $hasil = $this->service->hitungLaporan(
            $this->baseSimulasiInput($agg['total_prive_bulanan'], $agg['total_prive_tahunan']),
            'badan_usaha'
        );

        // Arus Kas
        $this->assertEquals(420000000, $hasil['arus_kas']['prive_dividen']);
        $this->assertEquals(-420000000, $hasil['arus_kas']['kas_pendanaan']);
        $this->assertEquals(330000000, $hasil['arus_kas']['kenaikan_bersih_kas']);
        $this->assertEquals(510000000, $hasil['arus_kas']['kas_akhir']);
        $this->assertEquals($parsed['saldo_akhir'], $hasil['arus_kas']['kas_akhir']);

        // Neraca & cek silang saldo akhir rekening koran
        $this->assertEquals(510000000, $hasil['neraca']['kas_bank']);
        $this->assertEquals(536000000, $hasil['neraca']['total_aset']);
        $this->assertEquals(330000000, $hasil['neraca']['laba_ditahan_akhir']);
        $this->assertEquals(536000000, $hasil['neraca']['total_ekuitas']);
        $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
        $this->assertEquals('Seimbang', $hasil['neraca']['status_neraca']);

        // Rasio & Kapasitas Bayar
        $rasio = $this->hitungRasioBulanan($hasil, 500000000, 12, 12, 0);
        $this->assertEquals(62500000, $rasio['laba_operasional']);
        $this->assertEquals(-35000000, $rasio['prive']);
        $this->assertEquals(27500000, $rasio['surplus']);
        $this->assertEquals(44424394, $rasio['angsuran']);
        $this->assertEquals(-16924394, $rasio['sisa_kas']);
        $this->assertEquals(0.62, $rasio['dscr']);
        $this->assertEquals(0.93, $rasio['der_pro_forma']);
        $this->assertEquals('tidak mampu menutup angsuran', $rasio['status']);
    }

    /**
     * b) Prive = 0 -> DSCR 1,41x, status memadai
     */
    public function testPriveNolDscrMemadai(): void
    {
        $hasil = $this->service->hitungLaporan($this->baseSimulasiInput(0, 0), 'badan_usaha');
        $rasio = $this->hitungRasioBulanan($hasil, 500000000, 12, 12, 0);

        $this->assertEquals(62500000, $rasio['surplus']);
        $this->assertEquals(1.41, $rasio['dscr']);
        $this->assertEquals('sehat / memadai', $rasio['status']);
        $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
        $this->assertEquals($hasil['arus_kas']['kas_akhir'], $hasil['neraca']['kas_bank']);
    }

    /**
     * c) Prive = 4,5 jt/bulan -> DSCR >= 1,30x
     */
    public function testPriveEmpatSetengahJutaDscrMemenuhiMinimum(): void
    {
        $hasil = $this->service->hitungLaporan($this->baseSimulasiInput(4500000, 54000000), 'badan_usaha');
        $rasio = $this->hitungRasioBulanan($hasil, 500000000, 12, 12, 0);

        $this->assertEquals(58000000, $rasio['surplus']);
        $this->assertGreaterThanOrEqual(1.30, $rasio['dscr']);
        $this->assertEquals('sehat / memadai', $rasio['status']);
        $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
    }

    /**
     * d) Tidak ada transaksi prive -> tidak error, prive = 0
     */
    public function testTidakAdaTransaksiPriveTidakError(): void
    {
        $parsed = GeminiAiService::klasifikasiDanRekonsiliasiRekening([
            'jumlah_bulan' => 12,
            'saldo_awal'   => 180000000,
            'saldo_akhir'  => 930000000,
            'transaksi'    => [
                ['tanggal' => '2026-01-10', 'keterangan' => 'PENJUALAN TUNAI', 'kredit' => 350000000, 'debit' => 0, 'saldo' => 530000000],
            ],
        ]);

        $this->assertEquals(0, $parsed['prive_bulanan']);
        $this->assertEquals(0, $parsed['prive_tahunan']);

        $agg = KreditRekeningModel::hitungAgregatRekening([[
            'nomor_rekening' => '1234567890',
            'jumlah_bulan'   => 12,
            'transaksi_json' => json_encode($parsed['transaksi']),
        ]]);
        $this->assertEquals(0, $agg['total_prive_bulanan']);
        $this->assertEquals(0, $agg['total_prive_tahunan']);
    }

    /**
     * e) Neraca selalu seimbang dan kas akhir == saldo bank
     */
    public function testNeracaSeimbangDanKasAkhirSamaDenganSaldoBank(): void
    {
        foreach ([0, 4500000, 35000000] as $priveBln) {
            $hasil = $this->service->hitungLaporan($this->baseSimulasiInput($priveBln, $priveBln * 12), 'badan_usaha');
            $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
            $this->assertEquals('Seimbang', $hasil['neraca']['status_neraca']);
            $this->assertEquals($hasil['arus_kas']['kas_akhir'], $hasil['neraca']['kas_bank']);
        }
    }

    /**
     * f) 12 transaksi "PENARIKAN PRIVE PENGURUS" (termasuk format string ribuan) seluruhnya dijumlahkan = 420 jt
     */
    public function testDuaBelasTransaksiPriveDijumlahkanSemua(): void
    {
        $txs = [];
        for ($i = 1; $i <= 12; $i++) {
            $txs[] = [
                'tanggal'    => '2026-' . sprintf('%02d', $i) . '-15',
                'keterangan' => 'PENARIKAN PRIVE PENGURUS',
                'kredit'     => 0,
                'debit'      => ($i % 2 === 0) ? '35.000.000' : 35000000,
                'kategori'   => 'prive',
            ];
        }

        $agg = KreditRekeningModel::hitungAgregatRekening([[
            'nomor_rekening' => '9876543210',
            'jumlah_bulan'   => 12,
            'transaksi_json' => json_encode($txs),
        ]]);

        $this->assertEquals(420000000, $agg['total_prive_tahunan']);
        $this->assertEquals(35000000, $agg['total_prive_bulanan']);
    }
}
