<?php

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use App\Services\LaporanKeuanganService;

final class LaporanKeuanganServiceTest extends CIUnitTestCase
{
    private LaporanKeuanganService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LaporanKeuanganService();
    }

    /**
     * Test 1: Kasus Seimbang — Sesuai spesifikasi Seed Badan Usaha (dalam juta Rp)
     * Pendapatan: 1.200.000.000, HPP: 700.000.000, Gaji (2 karyawan): 96.000.000,
     * Sewa/Utilitas/Pemasaran: 104.000.000, Penyusutan: 30.000.000, Bunga: 20.000.000, Pajak: 25.000.000
     * Kas awal: 150.000.000; Piutang: 80jt -> 120jt; Persediaan: 100jt -> 130jt;
     * Utang usaha: 60jt -> 90jt; Aset tetap awal: 300jt; Utang bank: 200jt -> 160jt;
     * Modal: 250jt; Laba ditahan awal: 120jt; Beli aset (CAPEX): 50jt; Cicilan pokok: 40jt; Prive: 75jt
     * Hasil: Laba bersih 225jt, Kas operasi 215jt, Kas akhir 200jt, Aset lancar 450jt,
     * Aset tetap neto 320jt, Total aset 770jt = Liabilitas 250jt + Ekuitas 520jt
     */
    public function testKasusSeimbangBadanUsaha(): void
    {
        $input = [
            'pendapatan'                 => 1200000000,
            'hpp'                        => 700000000,
            'daftar_karyawan'            => [
                ['nama' => 'Staff 1', 'gaji' => 48000000],
                ['nama' => 'Staff 2', 'gaji' => 48000000],
            ],
            'beban_operasional'          => 104000000,
            'beban_depresiasi'           => 30000000,
            'input_beban_bunga'          => 20000000,
            'input_beban_pajak'          => 25000000,
            // Aset Lancar
            'neraca_awal_kas'            => 150000000,
            'neraca_awal_piutang'        => 80000000,
            'input_piutang_akhir'        => 120000000,
            'neraca_awal_persediaan'     => 100000000,
            'input_persediaan_akhir'     => 130000000,
            'neraca_awal_utang_usaha'    => 60000000,
            'input_utang_usaha_akhir'    => 90000000,
            // Aset Tetap
            'neraca_awal_aset_tetap'     => 300000000,
            'input_capex'                => 50000000,
            'neraca_akumulasi_penyusutan'=> 30000000,
            // Liabilitas & Ekuitas
            'neraca_awal_utang_bank'     => 200000000,
            'input_pembayaran_pokok'     => 40000000,
            'neraca_modal_disetor'       => 250000000,
            'neraca_awal_laba_ditahan'   => 120000000,
            'input_prive_dividen'        => 75000000,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        // Laba Rugi
        $this->assertEquals(500000000, $hasil['laba_rugi']['laba_kotor']);
        $this->assertEquals(96000000, $hasil['laba_rugi']['beban_gaji']);
        $this->assertEquals(270000000, $hasil['laba_rugi']['laba_operasional']);
        $this->assertEquals(225000000, $hasil['laba_rugi']['laba_bersih']);

        // Arus Kas
        $this->assertEquals(215000000, $hasil['arus_kas']['kas_operasional']);
        $this->assertEquals(-50000000, $hasil['arus_kas']['kas_investasi']);
        $this->assertEquals(-115000000, $hasil['arus_kas']['kas_pendanaan']);
        $this->assertEquals(200000000, $hasil['arus_kas']['kas_akhir']);

        // Neraca
        $this->assertNotNull($hasil['neraca']);
        $this->assertEquals(200000000, $hasil['neraca']['kas_bank']);
        $this->assertEquals(450000000, $hasil['neraca']['total_aset_lancar']);
        $this->assertEquals(320000000, $hasil['neraca']['aset_tetap_neto']);
        $this->assertEquals(770000000, $hasil['neraca']['total_aset']);
        $this->assertEquals(250000000, $hasil['neraca']['total_liabilitas']);
        $this->assertEquals(520000000, $hasil['neraca']['total_ekuitas']);
        $this->assertEquals(770000000, $hasil['neraca']['total_liabilitas_ekuitas']);

        // Validasi
        $this->assertEquals('Seimbang', $hasil['validasi']['status_neraca']);
        $this->assertEquals('Cocok', $hasil['validasi']['status_kas']);
        $this->assertTrue($hasil['validasi']['is_seimbang']);
    }

    /**
     * Test 2: Kasus Selisih (Unbalanced Balance Sheet Terdeteksi)
     */
    public function testKasusSelisihBadanUsaha(): void
    {
        $input = [
            'pendapatan'                 => 100000000,
            'hpp'                        => 60000000,
            'beban_operasional'          => 20000000,
            'harga_perolehan_aset_tetap' => 100000000,
            'akumulasi_penyusutan'       => 0,
            'modal_disetor'              => 20000000,
            'saldo_awal_laba_ditahan'    => 0,
            'utang_usaha'                => 10000000,
            'saldo_awal_kas'             => 5000000,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        $this->assertEquals('Tidak Seimbang', $hasil['validasi']['status_neraca']);
        $this->assertNotEquals(0, $hasil['validasi']['selisih_neraca']);
        $this->assertFalse($hasil['validasi']['is_seimbang']);
    }

    /**
     * Test 3: Kasus Piutang Kosong Menggunakan Asumsi DSO
     */
    public function testEstimasiDsoKetikaPiutangKosong(): void
    {
        $input = [
            'pendapatan'                 => 365000000, // Rp 365jt agar perhitungan DSO 30 hari = Rp 30jt tepat
            'hpp'                        => 150000000,
            'asumsi_dso'                 => 30,
            // input_piutang_akhir sengaja dikosongkan
            'modal_disetor'              => 50000000,
            'saldo_awal_kas'             => 10000000,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        // Piutang harus dihitung = (30 / 365) * 365.000.000 = 30.000.000
        $this->assertEquals(30000000, $hasil['neraca']['piutang_usaha']);
        $this->assertEquals('estimasi', $hasil['neraca']['piutang_sumber']);
    }

    /**
     * Test 4: Perorangan Tanpa Neraca
     * Sesuai spesifikasi Seed:
     * Penghasilan utama 8,0jt, lain-lain 1,0jt, pengeluaran rumah tangga 4,5jt, cicilan 2,0jt, surplus 2,5jt
     */
    public function testPeroranganTanpaNeraca(): void
    {
        $input = [
            'penghasilan_utama'          => 8000000,
            'pendapatan_lain'            => 1000000,
            'pengeluaran_rumah_tangga'   => 4500000,
            'cicilan_berjalan'           => 2000000,
            'saldo_awal_kas'             => 5000000,
        ];

        $hasil = $this->service->hitungLaporan($input, 'karyawan');

        // Laba Rugi Perorangan
        $this->assertEquals(8000000, $hasil['laba_rugi']['pendapatan']);
        $this->assertEquals(1000000, $hasil['laba_rugi']['pendapatan_lain']);
        $this->assertEquals(9000000, $hasil['laba_rugi']['total_penghasilan']);
        $this->assertEquals(2500000, $hasil['laba_rugi']['laba_bersih']); // Surplus = 9jt - 4.5jt - 2jt = 2.5jt

        // Arus Kas
        $this->assertEquals(2500000, $hasil['arus_kas']['kas_operasional']);
        $this->assertEquals(2500000, $hasil['arus_kas']['kenaikan_bersih_kas']);
        $this->assertEquals(7500000, $hasil['arus_kas']['kas_akhir']); // 5jt + 2.5jt = 7.5jt

        // Tanpa Neraca
        $this->assertNull($hasil['neraca']);
        $this->assertEquals('Tidak Berlaku (Karyawan)', $hasil['validasi']['status_neraca']);
        $this->assertTrue($hasil['validasi']['is_seimbang']);
    }

    /**
     * Test 5: Perorangan / Karyawan dengan Pendapatan Dinamis (Gaji + Bonus + Lembur) & Beban Bebas
     * Contoh: Gaji Pokok 10jt, Bonus 2jt, Pendapatan Lain (Usaha Sampingan) 3jt -> Total Penghasilan 15jt
     * Biaya Hidup 6jt, Beban Bebas (Asuransi) 1jt, Cicilan 3jt -> Total Pengeluaran + Cicilan 10jt
     * Surplus = 15jt - 6jt - 1jt - 3jt = 5jt
     */
    public function testPeroranganPendapatanDinamisDanBebanBebas(): void
    {
        $input = [
            'detail_pendapatan_rk'       => json_encode([
                ['nama' => 'Gaji Pokok', 'nominal' => 10000000],
                ['nama' => 'Bonus',      'nominal' => 2000000],
            ]),
            'pendapatan_lain_rk'         => 3000000,
            'biaya_hidup_nominal_rk'     => 6000000,
            'detail_beban_lainnya_rk'    => json_encode([
                ['nama' => 'Premi Asuransi', 'nominal' => 1000000],
            ]),
            'cicilan_berjalan'           => 3000000,
            'saldo_awal_kas'             => 10000000,
        ];

        $hasil = $this->service->hitungLaporan($input, 'karyawan');

        // Total Penghasilan Pokok dari rincian = 12.000.000
        $this->assertEquals(12000000, $hasil['laba_rugi']['pendapatan']);
        // Pendapatan Lain-lain (Usaha Sampingan) = 3.000.000
        $this->assertEquals(3000000, $hasil['laba_rugi']['pendapatan_lain']);
        // Total Penghasilan = 15.000.000
        $this->assertEquals(15000000, $hasil['laba_rugi']['total_penghasilan']);
        // Beban Pokok = 6.000.000, Beban Lainnya = 1.000.000, Total Pengeluaran = 7.000.000
        $this->assertEquals(6000000, $hasil['laba_rugi']['beban_operasional']);
        $this->assertEquals(1000000, $hasil['laba_rugi']['beban_lainnya']);
        $this->assertEquals(7000000, $hasil['laba_rugi']['total_pengeluaran']);
        // Surplus = 15jt - 7jt - 3jt (cicilan) = 5.000.000
        $this->assertEquals(5000000, $hasil['laba_rugi']['laba_bersih']);

        // Arus Kas Akhir = Saldo Awal (10jt) + Surplus (5jt) = 15.000.000
        $this->assertEquals(15000000, $hasil['arus_kas']['kas_akhir']);
    }

    /**
     * Test 6: Verifikasi Data Contoh Lengkap 12 Bulan 2026 sesuai Rumus Baru 4 Tab & PDF SLIK
     * Omzet 4.200.000.000; HPP 3.158.000.004; Beban op 697.800.000; Bunga 219.996; Laba bersih 343.980.000;
     * Pokok dibayar 13.980.000; Prive 35.000.000; Kas awal 180.000.000; Kas akhir 475.000.000; Utang akhir 2.000.000.
     * Plafon baru 500.000.000, bunga 12%/thn, tenor 12 bln, cicilan berjalan 1.183.333/bln.
     */
    public function testDataContoh2026LengkapSesuaiRumusBaru(): void
    {
        $input = [
            'pendapatan'              => 350000000,
            'hpp'                     => 263166667,
            'beban_operasional'       => 58150000,
            'beban_depresiasi'        => 0,
            'input_beban_bunga'       => 18333,
            'input_beban_pajak'       => 0,
            'neraca_awal_kas'         => 180000000,
            'utang_akhir'             => 2000000,
            'input_pembayaran_pokok'  => 1165000,
            'cicilan_slik_per_bulan'  => 1183333,
            'prive_tahunan_mutasi'    => 35000000,
            'plafon_pengajuan'        => 500000000,
            'bunga_per_tahun'         => 12,
            'tenor_bulan'             => 12,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        // 1. Data Keuangan
        $lr = $hasil['laba_rugi'];
        $this->assertEquals(4200000000, $lr['pendapatan']);
        $this->assertEquals(3158000004, $lr['hpp']);
        $this->assertEquals(1041999996, $lr['laba_kotor']);
        $this->assertEquals(344199996, $lr['laba_operasional']);
        $this->assertEquals(219996, $lr['beban_bunga']);
        $this->assertEquals(343980000, $lr['laba_sebelum_pajak']);
        $this->assertEquals(343980000, $lr['laba_bersih']);

        // 2. Arus Kas (single Laba_Bersih variable)
        $ak = $hasil['arus_kas'];
        $this->assertSame($lr['laba_bersih'], $ak['laba_bersih']);
        $this->assertEquals(343980000, $ak['kas_operasional']);
        $this->assertEquals(0, $ak['kas_investasi']);
        $this->assertEquals(-48980000, $ak['kas_pendanaan']);
        $this->assertEquals(295000000, $ak['kenaikan_bersih_kas']);
        $this->assertEquals(475000000, $ak['kas_akhir']);

        // 3. Neraca (tanpa plug)
        $nr = $hasil['neraca'];
        $this->assertEquals(15980000, $nr['utang_bank_awal']);
        $this->assertEquals(2000000, $nr['total_liabilitas']);
        $this->assertEquals(164020000, $nr['modal_disetor']);
        $this->assertEquals(308980000, $nr['laba_ditahan_akhir']);
        $this->assertEquals(473000000, $nr['total_ekuitas']);
        $this->assertEquals(475000000, $nr['total_aset']);
        $this->assertEquals(475000000, $nr['total_liabilitas_ekuitas']);
        $this->assertEquals(0, $nr['selisih_neraca']);
        $this->assertEquals('Seimbang', $hasil['validasi']['status_neraca']);

        // 4. Rasio & Kapasitas Bayar
        $rs = $hasil['rasio'];
        $expectedAngsBaru = 500000000 * 0.01 / (1 - pow(1.01, -12));
        $this->assertEqualsWithDelta($expectedAngsBaru, $rs['angsuran_baru'], 0.001);
        $this->assertEquals(1183333, $rs['cicilan_berjalan']);
        $this->assertEqualsWithDelta($expectedAngsBaru + 1183333, $rs['total_angsuran'], 0.001);
        $this->assertEquals(0.56, $rs['dscr']);
        $this->assertEquals(13.03, $rs['dsr']);
        $this->assertEquals(1.94, $rs['current_ratio']);
        $this->assertEquals(1.06, $rs['der_pro_forma']);

        // 5. Sinkronisasi PDF dengan Bank Mitra (detail_utang_json) & Rasio Terbaru
        $kredit = [
            'nama_debitur'     => 'PT Contoh 2026',
            'plafon_pengajuan' => 500000000,
            'tenor_bulan'      => 12,
            'bunga_per_tahun'  => 12,
        ];
        $extra = [
            'dataSlik'     => [],
            'dataKeuangan' => [
                'detail_utang_json' => json_encode([
                    [
                        'nama'            => 'Bank Mitra (SLIK OJK)',
                        'plafon'          => 15980000,
                        'baki_debet'      => 2000000,
                        'bunga_persen'    => 11,
                        'tenor_bulan'     => 12,
                        'cicilan_bulanan' => 1183333,
                        'is_slik'         => 1,
                    ],
                ]),
            ],
        ];
        $pdfLib   = new \App\Libraries\LaporanKeuanganPdf($kredit, $hasil, 'semua', $extra);
        $pdfBytes = $pdfLib->generate();
        $this->assertStringContainsString('Bank Mitra', $pdfBytes);
        $this->assertStringContainsString('2.000.000', $pdfBytes);
        $this->assertStringNotContainsString('Tidak ada pinjaman bank lain', $pdfBytes);
        $this->assertStringContainsString('164.020.000', $pdfBytes);
        $this->assertStringContainsString('0,56x', $pdfBytes);
        $this->assertStringContainsString('1,94x', $pdfBytes);
        $this->assertStringContainsString('1,06x', $pdfBytes);
    }

    /**
     * Test 7: Prive & PPN bukan beban (hanya PPh yang beban pajak) + Capex tidak mengubah Modal Disetor
     */
    public function testPriveDanPpnBukanBebanSertaCapexTidakUbahModalDisetor(): void
    {
        $input = [
            'pendapatan'              => 350000000,
            'hpp'                     => 263166667,
            'detail_beban_lainnya_rk' => json_encode([
                ['nama' => 'Gaji & Operasional', 'nominal' => 58150000],
                ['nama' => 'PPN Keluaran', 'nominal' => 38500000],      // titipan, bukan beban
                ['nama' => 'Prive Direktur', 'nominal' => 5000000],     // bukan beban
                ['nama' => 'PPh Badan', 'nominal' => 1000000],          // PPh -> pajak penghasilan
            ]),
            'input_beban_bunga'       => 18333,
            'neraca_awal_kas'         => 180000000,
            'utang_akhir'             => 2000000,
            'input_pembayaran_pokok'  => 1165000,
            'cicilan_slik_per_bulan'  => 1183333,
            'prive_tahunan_mutasi'    => 35000000,
            'input_capex'             => 50000000,
            'aset_sudah_dimiliki'     => false,
            'plafon_pengajuan'        => 500000000,
            'bunga_per_tahun'         => 12,
            'tenor_bulan'             => 12,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        // PPN & Prive diabaikan dari Beban Operasional; PPh masuk pajak
        $this->assertEquals(697800000, $hasil['laba_rugi']['total_beban_op']);
        $this->assertEquals(344199996, $hasil['laba_rugi']['laba_operasional']);
        $this->assertEquals(12000000, $hasil['laba_rugi']['pajak']);
        $this->assertEquals(331980000, $hasil['laba_rugi']['laba_bersih']);

        // Capex masuk Arus Kas Investasi (-50jt) & Aset Tetap Neto (50jt), Modal_Disetor tetap 164.020.000
        $this->assertEquals(-50000000, $hasil['arus_kas']['kas_investasi']);
        $this->assertEquals(413000000, $hasil['arus_kas']['kas_akhir']);
        $this->assertEquals(50000000, $hasil['neraca']['aset_tetap_neto']);
        $this->assertEquals(463000000, $hasil['neraca']['total_aset']);
        $this->assertEquals(164020000, $hasil['neraca']['modal_disetor']);
        $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
        $this->assertEquals('Seimbang', $hasil['validasi']['status_neraca']);
    }

    /**
     * Test 8: Hidden biaya_hidup_nominal_rk (= total mentah Kotak 2A) tidak boleh dobel hitung setelah detail_beban_lainnya_rk difilter PPN/PPh/Prive
     */
    public function testHiddenBiayaHidupTidakDobelHitungSaatDetailBebanMengandungPajakAtauPrive(): void
    {
        $input = [
            'pendapatan'               => 350000000,
            'hpp'                      => 261891666,
            'biaya_hidup_nominal_rk'   => 58150000, // mirror mentah seluruh Kotak 2A dari JS form
            'beban_lainnya_nominal_rk' => 58150000,
            'detail_beban_lainnya_rk'  => json_encode([
                ['nama' => 'Gaji Karyawan', 'nominal' => 36000000],
                ['nama' => 'Belanja pajak (PPh/PPN)', 'nominal' => 5200000],
                ['nama' => 'Listrik dan air kantor/gudang', 'nominal' => 3200000],
                ['nama' => 'internet', 'nominal' => 1100000],
                ['nama' => 'Biaya administrasi bank', 'nominal' => 150000],
                ['nama' => 'Logistik & transportasi', 'nominal' => 12500000],
            ]),
            'input_beban_bunga'        => 374375,    // 4.492.500 / 12
            'neraca_awal_kas'          => 180000000,
            'utang_akhir'              => 48250000,
            'input_pembayaran_pokok'   => 2083959,   // 25.007.508 / 12
            'cicilan_slik_per_bulan'   => 2458334,
            'prive_tahunan_mutasi'     => 35000000,
            'input_capex'              => 121222,
            'aset_sudah_dimiliki'      => false,
        ];

        $hasil = $this->service->hitungLaporan($input, 'badan_usaha');

        $this->assertEquals(0, $hasil['laba_rugi']['beban_operasional']);
        $this->assertEquals(635400000, $hasil['laba_rugi']['beban_lainnya']);
        $this->assertEquals(635400000, $hasil['laba_rugi']['total_beban_op']);
        $this->assertEquals(421900008, $hasil['laba_rugi']['laba_operasional']);
        $this->assertEquals(417407508, $hasil['laba_rugi']['laba_bersih']);
        $this->assertGreaterThan(0, $hasil['arus_kas']['kas_akhir']);
        $this->assertEquals(0, $hasil['neraca']['selisih_neraca']);
    }
}
