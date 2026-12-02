<?php

namespace App\Services;

/**
 * LaporanKeuanganService — Kalkulasi Estimasi Laporan Keuangan
 *
 * Mendukung dua tipe pemohon:
 *   'badan_usaha'            → Laba Rugi + Arus Kas + Neraca
 *   'karyawan' / 'perorangan'→ Laba Rugi sederhana (Penghasilan - Pengeluaran - Cicilan = Surplus) + Arus Kas
 */
class LaporanKeuanganService
{
    /**
     * Hitung Estimasi Laporan Keuangan
     *
     * @param array  $input        Data input (dari form + DB)
     * @param string $tipePemohon  'badan_usaha' | 'karyawan' | 'perorangan'
     * @return array
     */
    public function hitungLaporan(array $input, string $tipePemohon = 'badan_usaha'): array
    {
        $tipe = strtolower(trim($tipePemohon));
        $isBadanUsaha = ($tipe === 'badan_usaha' || stripos($tipe, 'badan') !== false || stripos($tipe, 'pt') !== false || stripos($tipe, 'cv') !== false);
        $normTipe = $isBadanUsaha ? 'badan_usaha' : 'karyawan';

        if (!$isBadanUsaha) {
            return $this->hitungLaporanPerorangan($input);
        }

        return $this->hitungLaporanBadanUsaha($input);
    }

    /**
     * Hitung Laporan untuk Pemohon Badan Usaha
     */
    private function hitungLaporanBadanUsaha(array $input): array
    {
        // 1. LABA RUGI
        // Detail Pendapatan Dinamis (Kotak 1 Tab 9)
        $detailPendapatanList = [];
        if (!empty($input['detail_pendapatan_rk'])) {
            $parsedPend = is_array($input['detail_pendapatan_rk']) ? $input['detail_pendapatan_rk'] : json_decode($input['detail_pendapatan_rk'], true);
            if (is_array($parsedPend)) {
                $detailPendapatanList = $parsedPend;
            }
        }

        $pendapatan = $this->cleanNumber($input['pendapatan'] ?? $input['pendapatan_rk'] ?? 0);
        if (array_key_exists('detail_pendapatan_rk', $input) && $input['detail_pendapatan_rk'] !== '' && $input['detail_pendapatan_rk'] !== null) {
            $sumPend = 0;
            foreach ($detailPendapatanList as $dp) {
                $sumPend += $this->cleanNumber($dp['nominal'] ?? 0);
            }
            if ($sumPend > 0 || !empty($detailPendapatanList)) {
                $pendapatan = $sumPend;
            }
        }

        // Detail HPP & Belanja Aset Dinamis (Kotak 2B & Kotak 3 Tab 9)
        $detailHppList = [];
        $detailAsetList = [];
        if (!empty($input['detail_hpp_rk'])) {
            $parsedHpp = is_array($input['detail_hpp_rk']) ? $input['detail_hpp_rk'] : json_decode($input['detail_hpp_rk'], true);
            if (is_array($parsedHpp)) {
                foreach ($parsedHpp as $itemHpp) {
                    $kat = strtolower($itemHpp['kategori'] ?? 'hpp');
                    if ($kat === 'aset') {
                        $detailAsetList[] = $itemHpp;
                    } else {
                        $detailHppList[] = $itemHpp;
                    }
                }
            }
        }

        // HPP
        $hppNom = isset($input['hpp']) && $input['hpp'] !== ''
            ? $this->cleanNumber($input['hpp'])
            : $this->cleanNumber($input['hpp_nominal_rk'] ?? 0);

        if (array_key_exists('detail_hpp_rk', $input) && $input['detail_hpp_rk'] !== '' && $input['detail_hpp_rk'] !== null) {
            $sumHpp = 0;
            foreach ($detailHppList as $ih) {
                $sumHpp += $this->cleanNumber($ih['nominal'] ?? 0);
            }
            if ($sumHpp > 0 || !empty($detailHppList)) {
                $hppNom = $sumHpp;
            }
        }

        if ($hppNom > 0 && $pendapatan > 0) {
            $hppPct = round(($hppNom / $pendapatan) * 100, 2);
        } else {
            $hppPct = (float)($input['hpp_persen'] ?? $input['hpp_persen_rk'] ?? 0);
            if ($hppNom == 0 && $pendapatan > 0 && $hppPct > 0) {
                $hppNom = round($pendapatan * ($hppPct / 100), 2);
            }
        }
        $labaKotor = $pendapatan - $hppNom;

        // Beban Operasional Pokok Usaha
        $bebanOperasional = $this->cleanNumber($input['beban_operasional'] ?? $input['biaya_hidup_nominal_rk'] ?? 0);
        $bebanSewa = $this->cleanNumber($input['beban_sewa'] ?? 0);
        if ($bebanSewa > 0 && $bebanOperasional == 0) {
            $bebanOperasional = $bebanSewa;
        }

        // Rincian Beban Usaha & Administrasi Lainnya (Dinamis dari Tab 9)
        $detailBebanList = [];
        if (!empty($input['detail_beban_lainnya_rk'])) {
            $rawDetail = is_array($input['detail_beban_lainnya_rk'])
                ? $input['detail_beban_lainnya_rk']
                : json_decode($input['detail_beban_lainnya_rk'], true);
            if (is_array($rawDetail)) {
                $detailBebanList = $rawDetail;
            }
        }

        $bebanLainnya = $this->cleanNumber($input['beban_lainnya'] ?? $input['beban_lainnya_nominal_rk'] ?? 0);
        if (array_key_exists('detail_beban_lainnya_rk', $input) && $input['detail_beban_lainnya_rk'] !== '' && $input['detail_beban_lainnya_rk'] !== null) {
            $sumDetail = 0;
            foreach ($detailBebanList as $item) {
                $sumDetail += $this->cleanNumber($item['nominal'] ?? 0);
            }
            if ($sumDetail > 0 || !empty($detailBebanList)) {
                $bebanLainnya = $sumDetail;
            }
        }
        // Jika bebanOperasional sama persis dengan bebanLainnya (hasil sinkronisasi form hidden), hindari dobel hitung
        if ($bebanOperasional > 0 && $bebanOperasional == $bebanLainnya) {
            $bebanOperasional = 0;
        }

        // Beban Gaji Karyawan (jika ada daftar_karyawan atau beban_gaji terpisah)
        $bebanGaji = $this->cleanNumber($input['beban_gaji'] ?? 0);
        if ($bebanGaji == 0 && !empty($input['daftar_karyawan'])) {
            $karyawanList = is_array($input['daftar_karyawan'])
                ? $input['daftar_karyawan']
                : json_decode($input['daftar_karyawan'], true);
            if (is_array($karyawanList)) {
                foreach ($karyawanList as $k) {
                    $bebanGaji += $this->cleanNumber($k['gaji'] ?? $k['nominal_gaji'] ?? 0);
                }
            }
        }

        // Penyusutan Aset Tetap
        $penyusutanTahunan = isset($input['beban_depresiasi']) && $input['beban_depresiasi'] !== ''
            ? $this->cleanNumber($input['beban_depresiasi'])
            : (isset($input['beban_penyusutan']) && $input['beban_penyusutan'] !== ''
                ? $this->cleanNumber($input['beban_penyusutan'])
                : 0);

        // Poin 2: Basis Laporan Badan Usaha = 12 bulan (N = 12); Tab Rasio tetap memakai nilai bulanan
        $N = 12;
        $pendapatanBulanan     = $pendapatan;
        $hppBulanan            = $hppNom;
        $bebanGajiBulanan      = $bebanGaji;
        $bebanOpBulanan        = $bebanOperasional;
        $bebanLainBulanan      = $bebanLainnya;
        $penyusutanBulanan     = $penyusutanTahunan;
        $totalBebanOpBulanan   = $bebanGajiBulanan + $bebanOpBulanan + $bebanLainBulanan + $penyusutanBulanan;
        $labaOperasionalBulanan = $pendapatanBulanan - $hppBulanan - $totalBebanOpBulanan;
        $bebanBungaBulanan     = $this->cleanNumber($input['input_beban_bunga'] ?? $input['beban_bunga'] ?? 0);
        $pajakBulanan          = isset($input['input_beban_pajak']) && $input['input_beban_pajak'] !== ''
            ? $this->cleanNumber($input['input_beban_pajak'])
            : (isset($input['pajak']) && $input['pajak'] !== '' ? $this->cleanNumber($input['pajak']) : 0);

        $pendapatan        = round($pendapatanBulanan * $N);
        $hppNom            = round($hppBulanan * $N);
        $labaKotor         = round(($pendapatanBulanan - $hppBulanan) * $N);
        $bebanGaji         = round($bebanGajiBulanan * $N);
        $bebanOperasional  = round($bebanOpBulanan * $N);
        $bebanLainnya      = round($bebanLainBulanan * $N);
        $penyusutanTahunan = round($penyusutanBulanan * $N);
        $totalBebanOp      = round($totalBebanOpBulanan * $N);
        $labaOperasional   = round(($pendapatanBulanan - $hppBulanan - $totalBebanOpBulanan) * $N);
        $pendapatanLain    = 0;
        $bebanBunga        = round($bebanBungaBulanan * $N);
        $labaSebelumPjk    = round(($pendapatanBulanan - $hppBulanan - $totalBebanOpBulanan - $bebanBungaBulanan) * $N);
        $pajakNom          = round($pajakBulanan * $N);
        $labaBersih        = round(($pendapatanBulanan - $hppBulanan - $totalBebanOpBulanan - $bebanBungaBulanan - $pajakBulanan) * $N);

        $labaRugi = [
            'periode_bulan'            => $N,
            'pendapatan'               => $pendapatan,
            'pendapatan_bulanan'       => $pendapatanBulanan,
            'detail_pendapatan'        => $detailPendapatanList,
            'hpp'                      => $hppNom,
            'hpp_bulanan'              => $hppBulanan,
            'detail_hpp'               => $detailHppList,
            'detail_aset'              => $detailAsetList,
            'hpp_persen'               => $hppPct,
            'laba_kotor'               => $labaKotor,
            'beban_gaji'               => $bebanGaji,
            'beban_sewa'               => $bebanSewa,
            'beban_operasional'        => $bebanOperasional,
            'beban_lainnya'            => $bebanLainnya,
            'detail_beban_lainnya'     => $detailBebanList,
            'beban_penyusutan'         => $penyusutanTahunan,
            'total_beban_op'           => $totalBebanOp,
            'total_beban_op_bulanan'   => $totalBebanOpBulanan,
            'laba_operasional'         => $labaOperasional,
            'laba_operasional_bulanan' => $labaOperasionalBulanan,
            'pendapatan_lain'          => 0,
            'beban_bunga'              => $bebanBunga,
            'beban_bunga_bulanan'      => $bebanBungaBulanan,
            'laba_sebelum_pajak'       => $labaSebelumPjk,
            'pajak'                    => $pajakNom,
            'laba_bersih'              => $labaBersih,
        ];

        // 2. ASUMSI & SALDO AWAL
        $dso = max(1, (int)($input['neraca_hari_piutang_dso'] ?? $input['asumsi_dso'] ?? 30));
        $dio = max(1, (int)($input['neraca_hari_stok_dio'] ?? $input['asumsi_dio'] ?? 45));
        $dpo = max(1, (int)($input['neraca_hari_utang_dpo'] ?? $input['asumsi_dpo'] ?? 30));

        $saldoAwalKas        = $this->cleanNumber($input['neraca_awal_kas'] ?? $input['saldo_awal_kas'] ?? 0);
        $saldoAwalPiutang    = $this->cleanNumber($input['neraca_awal_piutang'] ?? $input['saldo_awal_piutang'] ?? 0);
        $saldoAwalPersediaan = $this->cleanNumber($input['neraca_awal_persediaan'] ?? $input['saldo_awal_persediaan'] ?? 0);
        $saldoAwalUtangUsaha = $this->cleanNumber($input['neraca_awal_utang_usaha'] ?? $input['saldo_awal_utang_usaha'] ?? 0);
        $saldoAwalAsetTetap  = $this->cleanNumber($input['neraca_awal_aset_tetap'] ?? $input['saldo_awal_aset_tetap'] ?? 0);
        $saldoAwalUtangBank  = $this->cleanNumber($input['neraca_awal_utang_bank'] ?? $input['saldo_awal_utang_bank'] ?? 0);
        $saldoAwalModal      = $this->cleanNumber($input['neraca_awal_modal_disetor'] ?? $input['saldo_awal_modal'] ?? ($input['modal_disetor'] ?? 0));
        $saldoAwalLabaDitahan= $this->cleanNumber($input['neraca_awal_laba_ditahan'] ?? $input['laba_ditahan_awal'] ?? 0);

        // Piutang Akhir (Murni input riil pengguna — jika tidak diinput maka Rp 0)
        $piutangInput = isset($input['input_piutang_akhir']) && $input['input_piutang_akhir'] !== ''
            ? $input['input_piutang_akhir']
            : (isset($input['piutang_usaha']) && $input['piutang_usaha'] !== '' ? $input['piutang_usaha'] : null);
        $piutangAkhir = ($piutangInput !== null)
            ? $this->cleanNumber($piutangInput)
            : 0;
        $piutangSumber = 'input';

        // Persediaan Akhir (Murni input riil pengguna — jika tidak diinput maka Rp 0)
        $persediaanInput = isset($input['input_persediaan_akhir']) && $input['input_persediaan_akhir'] !== ''
            ? $input['input_persediaan_akhir']
            : (isset($input['persediaan']) && $input['persediaan'] !== '' ? $input['persediaan'] : null);
        $persediaanAkhir = ($persediaanInput !== null)
            ? $this->cleanNumber($persediaanInput)
            : 0;
        $persediaanSumber = 'input';

        // Utang Usaha Akhir (Murni input riil pengguna — jika tidak diinput maka Rp 0)
        $utangUsahaInput = isset($input['input_utang_usaha_akhir']) && $input['input_utang_usaha_akhir'] !== ''
            ? $input['input_utang_usaha_akhir']
            : (isset($input['utang_usaha']) && $input['utang_usaha'] !== '' ? $input['utang_usaha'] : null);
        $utangUsahaAkhir = ($utangUsahaInput !== null)
            ? $this->cleanNumber($utangUsahaInput)
            : 0;
        $utangUsahaSumber = 'input';

        // Pembelian & Nilai Aset Tetap (Neraca)
        $hargaPerolehanAset = $this->cleanNumber($input['neraca_aset_tetap_bruto'] ?? $input['harga_perolehan_aset_tetap'] ?? $input['harga_perolehan'] ?? 0);
        $umurEkonomis       = max(1, (int)($input['input_capex_umur_ekonomis'] ?? $input['umur_ekonomis_tahun'] ?? 5));
        $pembelianAsetTetap = $this->cleanNumber($input['input_capex'] ?? $input['pembelian_aset_tetap'] ?? 0);
        if ($pembelianAsetTetap <= 0 && !empty($input['total_aset_hpp_rk'])) {
            $pembelianAsetTetap = $this->cleanNumber($input['total_aset_hpp_rk']);
        }
        if ($pembelianAsetTetap <= 0 && !empty($detailAsetList)) {
            $sumAset = 0;
            foreach ($detailAsetList as $da) {
                $sumAset += $this->cleanNumber($da['nominal'] ?? 0);
            }
            if ($sumAset > 0) {
                $pembelianAsetTetap = $sumAset;
            }
        }

        // Total Aset Tetap Bruto Akhir
        if ($hargaPerolehanAset > 0) {
            $hargaPerolehanAkhir = $hargaPerolehanAset;
        } else {
            $hargaPerolehanAkhir = $saldoAwalAsetTetap + $pembelianAsetTetap;
        }

        // Akumulasi Penyusutan (0 jika tidak ada penyusutan tahunan atau input manual)
        $akumulasiPenyusutan = isset($input['neraca_akumulasi_penyusutan']) && $input['neraca_akumulasi_penyusutan'] !== ''
            ? $this->cleanNumber($input['neraca_akumulasi_penyusutan'])
            : (isset($input['akumulasi_penyusutan']) && $input['akumulasi_penyusutan'] !== ''
                ? $this->cleanNumber($input['akumulasi_penyusutan'])
                : $penyusutanTahunan);

        $asetTetapNeto = max(0, $hargaPerolehanAkhir - $akumulasiPenyusutan);

        // Poin 4 & 5: Flag Aset sudah dimiliki (F, default false) dan Prive bulanan (V, default 0)
        $detailHartaArr = !empty($input['detail_harta_json'])
            ? (is_array($input['detail_harta_json']) ? $input['detail_harta_json'] : json_decode((string)$input['detail_harta_json'], true))
            : [];
        $asetSudahDimiliki = !empty($input['aset_sudah_dimiliki']) || !empty($detailHartaArr['aset_sudah_dimiliki']);

        // 3. ARUS KAS (12 BULAN)
        $kenaikanPiutang    = $piutangAkhir - $saldoAwalPiutang;
        $kenaikanPersediaan = $persediaanAkhir - $saldoAwalPersediaan;
        $kenaikanUtangUsaha = $utangUsahaAkhir - $saldoAwalUtangUsaha;

        $kasOperasi = round($labaBersih + $penyusutanTahunan - $kenaikanPiutang - $kenaikanPersediaan + $kenaikanUtangUsaha);

        // Poin 4: Arus kas investasi = F ? 0 : -A
        $nilaiCapexArusKas = $asetSudahDimiliki ? 0 : $asetTetapNeto;
        $kasInvestasi      = $asetSudahDimiliki ? 0 : -round($asetTetapNeto);

        $tambahanModal = $this->cleanNumber($input['input_setoran_modal'] ?? 0);
        $pinjamanBaru  = $this->cleanNumber($input['input_pinjaman_baru'] ?? 0);
        $pokokBulanan  = $this->cleanNumber($input['input_pembayaran_pokok'] ?? $input['cicilan_pokok'] ?? 0);
        $priveBulanan  = $this->cleanNumber($input['input_prive_dividen'] ?? $input['prive_dividen'] ?? 0);

        // Utang PT awal periode (U0) dari SLIK aktif (non-pengurus) + daftar utang PT
        $utangBankAwalU0 = $this->cleanNumber($input['neraca_utang_bank_panjang'] ?? $input['utang_jangka_panjang'] ?? 0)
                         + $this->cleanNumber($input['neraca_utang_bank_lancar'] ?? $input['utang_bank_pendek'] ?? 0);

        // Pembayaran pokok setahun tidak boleh melebihi pokok utang awal U0 (mencegah selisih Neraca saat utang lunas <= 12 bln atau pembulatan bulanan)
        $cicilanPokok12Bln = ($utangBankAwalU0 > 0)
            ? min($utangBankAwalU0, round($pokokBulanan * $N))
            : round($pokokBulanan * $N);
        $prive12Bln        = (isset($input['prive_tahunan_mutasi']) && (float)$input['prive_tahunan_mutasi'] > 0)
            ? round((float)$input['prive_tahunan_mutasi'])
            : round($priveBulanan * $N);

        // Poin 5: Kas pendanaan = -cicilanPokok12Bln - prive_tahunan
        $kasPendanaan = round($tambahanModal + $pinjamanBaru - $cicilanPokok12Bln - $prive12Bln);

        $kenaikanBersihKas = round($kasOperasi + $kasInvestasi + $kasPendanaan);
        $kasAkhirArusKas   = round($saldoAwalKas + $kenaikanBersihKas);

        $arusKas = [
            'periode_bulan'        => $N,
            'laba_bersih'          => $labaBersih,
            'penyusutan'           => $penyusutanTahunan,
            'kenaikan_piutang'     => $kenaikanPiutang,
            'kenaikan_persediaan'  => $kenaikanPersediaan,
            'kenaikan_utang_usaha' => $kenaikanUtangUsaha,
            'kas_operasional'      => $kasOperasi,
            'pembelian_aset_tetap' => $nilaiCapexArusKas,
            'aset_sudah_dimiliki'  => $asetSudahDimiliki ? 1 : 0,
            'kas_investasi'        => $kasInvestasi,
            'tambahan_modal'       => $tambahanModal,
            'pinjaman_bank_baru'   => $pinjamanBaru,
            'cicilan_pokok'        => $cicilanPokok12Bln,
            'cicilan_pokok_bulanan'=> $pokokBulanan,
            'prive_dividen'        => $prive12Bln,
            'prive_bulanan'        => $priveBulanan,
            'kas_pendanaan'        => $kasPendanaan,
            'saldo_awal_kas'       => $saldoAwalKas,
            'kenaikan_bersih_kas'  => $kenaikanBersihKas,
            'kas_akhir'            => $kasAkhirArusKas,
        ];

        // 4. NERACA TANPA ANGKA PENYEIMBANG (Poin 3 & Poin 6)
        $kasBankNeraca   = $kasAkhirArusKas;
        $asetLancarLain  = $this->cleanNumber($input['aset_lancar_lain'] ?? 0);
        $totalAsetLancar = round($kasBankNeraca + $piutangAkhir + $persediaanAkhir + $asetLancarLain);
        $totalAset       = round($totalAsetLancar + $asetTetapNeto);

        // Poin 3: Utang akhir = max(0, U0 - cicilanPokok12Bln)
        $totalUtangBank = max(0, round($utangBankAwalU0 - $cicilanPokok12Bln));

        // Poin 6: Utang lancar = porsi jatuh tempo <= 12 bln dari SISA utang akhir (agar utang_bank_pendek + panjang === totalUtangBank)
        $utangBankLancar = min($totalUtangBank, round($pokokBulanan * $N));
        $utangBankPjg    = max(0, $totalUtangBank - $utangBankLancar);
        $totalLiabilitas = round($utangUsahaAkhir + $totalUtangBank);

        // Poin 3: Modal disetor = K0 + (F ? A : 0) - U0 (atau nilai input manual jika explicitly diisi)
        $modalInputManual = $this->cleanNumber($input['neraca_modal_disetor'] ?? $input['modal_disetor'] ?? 0);
        $modalDisetor = ($modalInputManual > 0)
            ? $modalInputManual
            : round($saldoAwalKas + ($asetSudahDimiliki ? $asetTetapNeto : 0) - $utangBankAwalU0);

        // Poin 3 & 5: Laba ditahan = Laba bersih - prive_tahunan
        $labaDitahanAkhir = round($saldoAwalLabaDitahan + $labaBersih - $prive12Bln);
        $totalEkuitas     = round($modalDisetor + $labaDitahanAkhir);
        $totalLiabEkuitas = round($totalLiabilitas + $totalEkuitas);

        // Poin 3: Selisih neraca dihitung langsung tanpa angka penyeimbang paksa
        $selisihNeraca = round($totalAset - $totalLiabEkuitas);
        $statusNeraca  = ($selisihNeraca == 0) ? 'Seimbang' : 'Tidak Seimbang';
        $selisihKas    = round($kasBankNeraca - $kasAkhirArusKas, 2);
        $statusKas     = (abs($selisihKas) < 1.0) ? 'Cocok' : 'Selisih';

        // Poin 6: Current Ratio = Aset lancar / Utang lancar (null bila Utang lancar = 0)
        $utangLancarTotal = $utangUsahaAkhir + $utangBankLancar;
        $marginLabaBersih = $pendapatan > 0 ? round(($labaBersih / $pendapatan) * 100, 2) : 0;
        $currentRatio     = $utangLancarTotal > 0 ? round(($totalAsetLancar / $utangLancarTotal) * 100, 2) : null;
        $debtToEquity     = $totalEkuitas > 0 ? round($totalLiabilitas / $totalEkuitas, 2) : null;

        $neraca = [
            'kas_bank'                   => $kasBankNeraca,
            'piutang_usaha'              => $piutangAkhir,
            'piutang_sumber'             => $piutangSumber,
            'persediaan'                 => $persediaanAkhir,
            'persediaan_sumber'          => $persediaanSumber,
            'aset_lancar_lain'           => $asetLancarLain,
            'total_aset_lancar'          => $totalAsetLancar,
            'harga_perolehan_aset_tetap' => $hargaPerolehanAkhir,
            'akumulasi_penyusutan'       => $akumulasiPenyusutan,
            'umur_ekonomis_tahun'        => $umurEkonomis,
            'penyusutan_tahunan'         => $penyusutanTahunan,
            'aset_tetap_neto'            => $asetTetapNeto,
            'detail_aset'                => $detailAsetList,
            'total_aset'                 => $totalAset,
            'utang_usaha'                => $utangUsahaAkhir,
            'utang_usaha_sumber'         => $utangUsahaSumber,
            'utang_bank_pendek'          => $utangBankLancar,
            'utang_jangka_panjang'       => $utangBankPjg,
            'total_liabilitas'           => $totalLiabilitas,
            'modal_disetor'              => $modalDisetor,
            'laba_ditahan_awal'          => $saldoAwalLabaDitahan,
            'laba_bersih_periode'        => $labaBersih,
            'prive_dividen'              => $prive12Bln,
            'laba_ditahan_akhir'         => $labaDitahanAkhir,
            'total_ekuitas'              => $totalEkuitas,
            'total_liabilitas_ekuitas'   => $totalLiabEkuitas,
            'status_neraca'              => $statusNeraca,
            'selisih_neraca'             => $selisihNeraca,
            'status_kas'                 => $statusKas,
            'selisih_kas'                => $selisihKas,
            'margin_laba_bersih'         => $marginLabaBersih,
            'current_ratio'              => $currentRatio,
            'debt_to_equity'             => $debtToEquity,
        ];

        return [
            'tipe_pemohon' => 'badan_usaha',
            'laba_rugi'    => $labaRugi,
            'arus_kas'     => $arusKas,
            'neraca'       => $neraca,
            'asumsi'       => [
                'dso'                    => $dso,
                'dio'                    => $dio,
                'dpo'                    => $dpo,
                'saldo_awal_piutang'     => $saldoAwalPiutang,
                'saldo_awal_persediaan'  => $saldoAwalPersediaan,
                'saldo_awal_utang_usaha' => $saldoAwalUtangUsaha,
                'saldo_awal_aset_tetap'  => $saldoAwalAsetTetap,
                'saldo_awal_kas'         => $saldoAwalKas,
            ],
            'validasi' => [
                'status_neraca'  => $statusNeraca,
                'selisih_neraca' => $selisihNeraca,
                'status_kas'     => $statusKas,
                'selisih_kas'    => $selisihKas,
                'is_seimbang'    => (abs($selisihNeraca) < 1.0 && abs($selisihKas) < 1.0),
            ],
        ];
    }

    /**
     * Hitung Laporan untuk Pemohon Perorangan / Karyawan
     * Laba Rugi: Total Penghasilan - Pengeluaran - Cicilan = Surplus
     * Arus Kas: Penghasilan Masuk, Pengeluaran Keluar, Arus Kas Bersih
     * Tanpa Neraca
     */
    private function hitungLaporanPerorangan(array $input): array
    {
        // Rincian pendapatan dinamis (Gaji pokok, bonus, lembur, dll)
        $detailPendapatan = [];
        $totalPendapatanDinamis = 0;
        if (!empty($input['detail_pendapatan_rk'])) {
            $rawDetailP = is_array($input['detail_pendapatan_rk'])
                ? $input['detail_pendapatan_rk']
                : json_decode($input['detail_pendapatan_rk'], true);
            if (is_array($rawDetailP)) {
                $detailPendapatan = $rawDetailP;
                foreach ($rawDetailP as $dp) {
                    $totalPendapatanDinamis += $this->cleanNumber($dp['nominal'] ?? 0);
                }
            }
        }

        // Penghasilan utama (gaji pokok, tunjangan, bonus)
        if ($totalPendapatanDinamis > 0) {
            $penghasilanUtama = $totalPendapatanDinamis;
        } else {
            $penghasilanUtama = $this->cleanNumber($input['penghasilan_utama'] ?? $input['pendapatan'] ?? $input['pendapatan_rk'] ?? $input['pendapatan_iv'] ?? 0);
        }

        // Pendapatan lain-lain (hanya dipakai di tipe perorangan/karyawan, misal usaha sampingan)
        $pendapatanLain   = $this->cleanNumber($input['pendapatan_lain'] ?? $input['pendapatan_lain_rk'] ?? 0);
        $totalPenghasilan = $penghasilanUtama + $pendapatanLain;

        // HPP (jika perorangan wiraswasta menginput rincian HPP di Tab 9)
        $hppNom = $this->cleanNumber($input['hpp'] ?? $input['hpp_nominal_rk'] ?? 0);
        if (!empty($input['detail_hpp_rk'])) {
            $parsedHppPr = is_array($input['detail_hpp_rk']) ? $input['detail_hpp_rk'] : json_decode($input['detail_hpp_rk'], true);
            if (is_array($parsedHppPr)) {
                $sumHppPr = 0;
                foreach ($parsedHppPr as $ih) {
                    if (strtolower($ih['kategori'] ?? 'hpp') !== 'aset') {
                        $sumHppPr += $this->cleanNumber($ih['nominal'] ?? 0);
                    }
                }
                if ($sumHppPr > 0) {
                    $hppNom = $sumHppPr;
                }
            }
        }
        $labaKotor = $totalPenghasilan - $hppNom;

        // Pengeluaran kebutuhan hidup / rumah tangga
        $pengeluaranHidup = $this->cleanNumber($input['input_pengeluaran_hidup'] ?? $input['pengeluaran_rumah_tangga'] ?? $input['beban_operasional'] ?? $input['biaya_hidup_nominal_rk'] ?? $input['biaya_hidup_nominal_iv'] ?? 0);

        // Beban lainnya bebas (rincian dinamis: asuransi, biaya tak terduga, dll)
        $bebanLainnya = $this->cleanNumber($input['beban_lainnya'] ?? $input['beban_lainnya_nominal_rk'] ?? 0);
        $detailBeban = [];
        if (!empty($input['detail_beban_lainnya_rk'])) {
            $rawDetailB = is_array($input['detail_beban_lainnya_rk'])
                ? $input['detail_beban_lainnya_rk']
                : json_decode($input['detail_beban_lainnya_rk'], true);
            if (is_array($rawDetailB)) {
                $detailBeban = $rawDetailB;
                $sumDetailB = 0;
                foreach ($rawDetailB as $db) {
                    $sumDetailB += $this->cleanNumber($db['nominal'] ?? 0);
                }
                if ($sumDetailB > 0) {
                    $bebanLainnya = $sumDetailB;
                }
            }
        }
        // Hindari dobel hitung jika biaya_hidup_nominal_rk (hidden) tersinkron identik dengan beban_lainnya_nominal_rk
        if ($pengeluaranHidup > 0 && $bebanLainnya > 0 && $pengeluaranHidup == $bebanLainnya) {
            $pengeluaranHidup = 0;
        }

        // Cicilan berjalan / pinjaman
        $cicilanBerjalan  = $this->cleanNumber($input['cicilan_berjalan'] ?? $input['cicilan_pokok'] ?? $input['beban_bunga'] ?? 0);

        // Pajak jika ada
        $pajakNom = isset($input['pajak']) && $input['pajak'] !== '' ? $this->cleanNumber($input['pajak']) : 0;

        // Total pengeluaran rutin (termasuk HPP bila wiraswasta)
        $totalPengeluaran = $pengeluaranHidup + $bebanLainnya;

        // Surplus / Laba Bersih
        $surplus = $labaKotor - $totalPengeluaran - $cicilanBerjalan - $pajakNom;

        $labaRugi = [
            'pendapatan'         => $penghasilanUtama,
            'pendapatan_lain'    => $pendapatanLain,
            'total_penghasilan'  => $totalPenghasilan,
            'detail_pendapatan'  => $detailPendapatan,
            'hpp'                => $hppNom,
            'laba_kotor'         => $labaKotor,
            'beban_operasional'  => $pengeluaranHidup,
            'beban_gaji'         => 0,
            'beban_lainnya'      => $bebanLainnya,
            'detail_beban'       => $detailBeban,
            'total_pengeluaran'  => $totalPengeluaran + $hppNom,
            'beban_penyusutan'   => 0,
            'beban_bunga'        => $cicilanBerjalan,
            'laba_operasional'   => $labaKotor - $totalPengeluaran,
            'laba_sebelum_pajak' => $labaKotor - $totalPengeluaran - $cicilanBerjalan,
            'pajak'              => $pajakNom,
            'laba_bersih'        => $surplus,
        ];

        // ARUS KAS
        $saldoAwalKas = $this->cleanNumber($input['saldo_awal_kas'] ?? $input['input_kas_tabungan_awal'] ?? 0);
        $prive        = $this->cleanNumber($input['prive_dividen'] ?? $input['input_prive_dividen'] ?? 0);

        $arusMasuk  = $totalPenghasilan;
        $arusKeluar = $hppNom + $totalPengeluaran + $cicilanBerjalan + $pajakNom + $prive;
        $kasBersih  = $arusMasuk - $arusKeluar;
        $kasAkhir   = $saldoAwalKas + $kasBersih;

        $arusKas = [
            'laba_bersih'          => $surplus,
            'penyusutan'           => 0,
            'kenaikan_piutang'     => 0,
            'kenaikan_persediaan'  => 0,
            'kenaikan_utang_usaha' => 0,
            'kas_operasional'      => $surplus,
            'pembelian_aset_tetap' => 0,
            'kas_investasi'        => 0,
            'tambahan_modal'       => 0,
            'pinjaman_bank_baru'   => 0,
            'cicilan_pokok'        => $cicilanBerjalan,
            'prive_dividen'        => $prive,
            'kas_pendanaan'        => -$prive,
            'saldo_awal_kas'       => $saldoAwalKas,
            'kenaikan_bersih_kas'  => $kasBersih,
            'kas_akhir'            => $kasAkhir,
        ];

        // 3. NERACA HARTA & UTANG PERORANGAN (USAHA & PRIBADI)
        $hartaKasUsaha     = $this->cleanNumber($input['harta_kas_usaha'] ?? ($input['keu_harta_kas_usaha'] ?? ($input['input_harta_kas_usaha'] ?? 0)));
        $hartaPiutangUsaha = $this->cleanNumber($input['harta_piutang_usaha'] ?? ($input['keu_harta_piutang_usaha'] ?? ($input['input_harta_piutang_usaha'] ?? 0)));
        $hartaStokUsaha    = $this->cleanNumber($input['harta_stok_usaha'] ?? ($input['keu_harta_stok_usaha'] ?? ($input['input_harta_stok_usaha'] ?? 0)));
        $hartaAlatUsaha    = $this->cleanNumber($input['harta_alat_usaha'] ?? ($input['keu_harta_alat_usaha'] ?? ($input['input_harta_alat_usaha'] ?? 0)));
        $subtotalAsetUsaha = $hartaKasUsaha + $hartaPiutangUsaha + $hartaStokUsaha + $hartaAlatUsaha;

        $hartaTabungan     = $this->cleanNumber($input['harta_tabungan'] ?? ($input['keu_harta_tabungan'] ?? ($input['input_harta_tabungan'] ?? ($input['input_harta_gaji_tabungan'] ?? 0))));
        $hartaDeposito     = $this->cleanNumber($input['harta_deposito'] ?? ($input['keu_harta_deposito'] ?? ($input['input_harta_deposito'] ?? ($input['input_harta_gaji_deposito'] ?? 0))));
        $statusDeposito    = trim($input['status_deposito'] ?? ($input['keu_status_deposito'] ?? ($input['status_gaji_deposito'] ?? 'bebas')));

        $hartaTanah        = $this->cleanNumber($input['harta_tanah'] ?? ($input['keu_harta_tanah'] ?? ($input['input_harta_tanah'] ?? ($input['input_harta_gaji_tanah'] ?? 0))));
        $statusTanah       = trim($input['status_tanah'] ?? ($input['keu_status_tanah'] ?? ($input['status_gaji_tanah'] ?? 'bebas')));

        $hartaBangunan     = $this->cleanNumber($input['harta_bangunan'] ?? ($input['keu_harta_bangunan'] ?? ($input['input_harta_bangunan'] ?? ($input['input_harta_gaji_bangunan'] ?? 0))));
        $statusBangunan    = trim($input['status_bangunan'] ?? ($input['keu_status_bangunan'] ?? ($input['status_gaji_bangunan'] ?? 'bebas')));

        $hartaKendaraan    = $this->cleanNumber($input['harta_kendaraan'] ?? ($input['keu_harta_kendaraan'] ?? ($input['input_harta_kendaraan'] ?? ($input['input_harta_gaji_kendaraan'] ?? 0))));
        $statusKendaraan   = trim($input['status_kendaraan'] ?? ($input['keu_status_kendaraan'] ?? ($input['status_gaji_kendaraan'] ?? 'bebas')));

        $subtotalAsetPribadiBruto = $hartaTabungan + $hartaDeposito + $hartaTanah + $hartaBangunan + $hartaKendaraan;
        $totalHartaBruto          = $subtotalAsetUsaha + $subtotalAsetPribadiBruto;

        // Filter: Dikecualikan jika berstatus jaminan / belum pasti
        $asetTerikat = 0;
        if ($statusDeposito === 'terikat')  $asetTerikat += $hartaDeposito;
        if ($statusTanah !== 'bebas')       $asetTerikat += $hartaTanah;
        if ($statusBangunan !== 'bebas')    $asetTerikat += $hartaBangunan;
        if ($statusKendaraan !== 'bebas')   $asetTerikat += $hartaKendaraan;

        $totalHartaEligible = max(0, $totalHartaBruto - $asetTerikat);
        $totalUtangRiil     = $this->cleanNumber($input['total_utang_riil'] ?? 0);
        $kekayaanBersih     = $totalHartaEligible - $totalUtangRiil;

        $neracaPerorangan = [
            'aset_usaha' => [
                'kas'        => $hartaKasUsaha,
                'piutang'    => $hartaPiutangUsaha,
                'persediaan' => $hartaStokUsaha,
                'peralatan'  => $hartaAlatUsaha,
                'subtotal'   => $subtotalAsetUsaha,
            ],
            'aset_pribadi' => [
                'tabungan'          => $hartaTabungan,
                'deposito'          => $hartaDeposito,
                'status_deposito'   => $statusDeposito,
                'tanah'             => $hartaTanah,
                'status_tanah'      => $statusTanah,
                'bangunan'          => $hartaBangunan,
                'status_bangunan'   => $statusBangunan,
                'kendaraan'         => $hartaKendaraan,
                'status_kendaraan'  => $statusKendaraan,
                'subtotal_bruto'    => $subtotalAsetPribadiBruto,
                'aset_terikat'      => $asetTerikat,
                'subtotal_eligible' => max(0, $subtotalAsetPribadiBruto - $asetTerikat),
            ],
            'total_harta_bruto'    => $totalHartaBruto,
            'aset_terikat_jaminan' => $asetTerikat,
            'total_harta_eligible' => $totalHartaEligible,
            'total_utang_riil'     => $totalUtangRiil,
            'total_angsuran'       => $this->cleanNumber($input['total_angsuran_bulanan'] ?? $cicilanBerjalan),
            'kekayaan_bersih'      => $kekayaanBersih,
        ];

        $rasioPerorangan = [
            'dsr'              => (float)($input['rasio_dsr'] ?? 0),
            'dar'              => (float)($input['rasio_dar'] ?? 0),
            'der'              => (float)($input['rasio_der'] ?? 0),
            'ltv'              => (float)($input['rasio_ltv'] ?? 0),
            'liquidity_buffer' => (float)($input['rasio_liquidity_buffer'] ?? 0),
        ];

        return [
            'tipe_pemohon'   => 'karyawan',
            'laba_rugi'      => $labaRugi,
            'arus_kas'       => $arusKas,
            'neraca'         => $neracaPerorangan,
            'analisis_rasio' => $rasioPerorangan,
            'asumsi'         => [],
            'validasi'       => [
                'status_neraca'  => ($totalHartaEligible >= $totalUtangRiil) ? 'Solven (Positif)' : 'Perhatian (Defisit)',
                'selisih_neraca' => $kekayaanBersih,
                'status_kas'     => 'Cocok',
                'selisih_kas'    => 0,
                'is_seimbang'    => true,
            ],
        ];
    }

    /**
     * Helper pembersih format angka Rupiah / float string
     */
    public function cleanNumber($val): float
    {
        if ($val === null || $val === '') return 0.0;
        if (is_numeric($val)) return (float)$val;
        $str = preg_replace('/[^\d\.,\-]/', '', (string)$val);
        if (strpos($str, ',') !== false && strpos($str, '.') !== false) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (strpos($str, '.') !== false) {
            $parts = explode('.', $str);
            if (count($parts) > 2) {
                $str = str_replace('.', '', $str);
            }
        } elseif (strpos($str, ',') !== false) {
            $str = str_replace(',', '.', $str);
        }
        return (float)$str;
    }
}
