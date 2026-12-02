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
        $hasExplicitBebanOp = isset($input['beban_operasional']) && $input['beban_operasional'] !== '';
        $bebanOperasional = $hasExplicitBebanOp
            ? $this->cleanNumber($input['beban_operasional'])
            : $this->cleanNumber($input['biaya_hidup_nominal_rk'] ?? 0);
        $bebanSewa = $this->cleanNumber($input['beban_sewa'] ?? 0);
        if ($bebanSewa > 0 && $bebanOperasional == 0) {
            $bebanOperasional = $bebanSewa;
        }

        // Rincian Beban Usaha & Administrasi Lainnya (Dinamis dari Tab 9)
        // Catatan Akuntansi: Prive BUKAN beban, PPN bukan beban (titipan), yang beban adalah PPh.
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
        $rawBebanLainInput = $bebanLainnya;
        $rawSumDetail = 0.0;
        $pphDariDetail = 0.0;
        $hasRawDetailItems = false;
        $hasGajiInDetail = false;
        $detailBebanOperasionalFiltered = [];
        if (array_key_exists('detail_beban_lainnya_rk', $input) && $input['detail_beban_lainnya_rk'] !== '' && $input['detail_beban_lainnya_rk'] !== null) {
            $sumDetail = 0;
            $hasRawDetailItems = !empty($detailBebanList);
            foreach ($detailBebanList as $item) {
                $namaItem = trim((string)($item['nama'] ?? ''));
                $nomItem  = $this->cleanNumber($item['nominal'] ?? 0);
                $rawSumDetail += $nomItem;
                // Exclude Prive & PPN from expenses
                if (preg_match('/\b(prive|penarikan\s+pemilik|penarikan\s+pengurus)\b/i', $namaItem)) {
                    continue;
                }
                if (preg_match('/\bppn\b|pajak\s+pertambahan\s+nilai/i', $namaItem)) {
                    continue;
                }
                // Separate explicit PPh into income tax
                if (preg_match('/\bpph\b|pajak\s+penghasilan/i', $namaItem)) {
                    $pphDariDetail += $nomItem;
                    continue;
                }
                if ($nomItem > 0 && preg_match('/\b(gaji|upah|honor|payroll)\b/i', $namaItem)) {
                    $hasGajiInDetail = true;
                }
                $detailBebanOperasionalFiltered[] = $item;
                $sumDetail += $nomItem;
            }
            $detailBebanList = $detailBebanOperasionalFiltered;
            if ($sumDetail > 0 || !empty($detailBebanList) || $pphDariDetail > 0 || $hasRawDetailItems) {
                $bebanLainnya = $sumDetail;
            }
        }
        // Hindari dobel hitung pada Badan Usaha:
        // 1) Jika bebanOperasional hanya berasal dari hidden mirror biaya_hidup_nominal_rk sedangkan rincian beban dinamis sudah ada, nol-kan mirror lama tersebut.
        // 2) Atau jika nilainya sama dengan bebanLainnya / rawSumDetail / rawBebanLainInput.
        if (
            $bebanOperasional > 0
            && (
                (!$hasExplicitBebanOp && ($hasRawDetailItems || $rawBebanLainInput > 0))
                || $bebanOperasional == $bebanLainnya
                || ($rawSumDetail > 0 && $bebanOperasional == $rawSumDetail)
                || ($rawBebanLainInput > 0 && $bebanOperasional == $rawBebanLainInput)
            )
        ) {
            $bebanOperasional = 0;
        }

        // Beban Gaji Karyawan:
        // Jangan tarik ulang dari daftar_karyawan (Tab 2) apabila rincian beban operasional di Tab Keuangan sudah memuat item Gaji/Upah!
        $bebanGaji = $this->cleanNumber($input['beban_gaji'] ?? 0);
        if ($bebanGaji == 0 && !$hasGajiInDetail && !empty($input['daftar_karyawan'])) {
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

        // Basis Laporan Badan Usaha = 12 bulan (N = 12 default; dapat dioverride jika input sudah tahunan via periode_bulan = 1)
        $N = (isset($input['periode_bulan']) && (int)$input['periode_bulan'] > 0) ? (int)$input['periode_bulan'] : 12;
        $pendapatanBulanan      = $pendapatan;
        $hppBulanan             = $hppNom;
        $bebanGajiBulanan       = $bebanGaji;
        $bebanOpBulanan         = $bebanOperasional;
        $bebanLainBulanan       = $bebanLainnya;
        $penyusutanBulanan      = $penyusutanTahunan;
        $bebanOpNonDepBulanan   = $bebanGajiBulanan + $bebanOpBulanan + $bebanLainBulanan;
        $totalBebanOpBulanan    = $bebanOpNonDepBulanan + $penyusutanBulanan;
        $ebitdaBulananRaw       = $pendapatanBulanan - $hppBulanan - $bebanOpNonDepBulanan;
        $labaOperasionalBulanan = $ebitdaBulananRaw - $penyusutanBulanan;
        $bebanBungaBulanan      = $this->cleanNumber($input['input_beban_bunga'] ?? $input['beban_bunga'] ?? 0);
        $pajakManual            = isset($input['input_beban_pajak']) && $input['input_beban_pajak'] !== ''
            ? $this->cleanNumber($input['input_beban_pajak'])
            : (isset($input['pajak_penghasilan']) && $input['pajak_penghasilan'] !== ''
                ? $this->cleanNumber($input['pajak_penghasilan'])
                : (isset($input['pajak']) && $input['pajak'] !== '' ? $this->cleanNumber($input['pajak']) : 0));
        $pajakBulanan           = $pajakManual > 0 ? $pajakManual : $pphDariDetail;

        $pendapatan        = round($pendapatanBulanan * $N);
        $hppNom            = round($hppBulanan * $N);
        $labaKotor         = $pendapatan - $hppNom;
        $bebanGaji         = round($bebanGajiBulanan * $N);
        $bebanOperasional  = round($bebanOpBulanan * $N);
        $bebanLainnya      = round($bebanLainBulanan * $N);
        $bebanOpNonDep     = $bebanGaji + $bebanOperasional + $bebanLainnya;
        $penyusutanTahunan = round($penyusutanBulanan * $N);
        $totalBebanOp      = $bebanOpNonDep + $penyusutanTahunan;
        $ebitda            = $labaKotor - $bebanOpNonDep;
        $labaOperasional   = $labaKotor - $bebanOpNonDep - $penyusutanTahunan;
        $pendapatanLain    = 0;
        $bebanBunga        = round($bebanBungaBulanan * $N);
        $labaSebelumPjk    = $labaOperasional - $bebanBunga;
        $pajakNom          = round($pajakBulanan * $N);
        $labaBersih        = $labaSebelumPjk - $pajakNom;

        // Untuk periode_bulan != 12 (misal 1 = input sudah tahunan), bulanan = / 12
        $faktorBulan       = ($N === 1) ? 12 : $N;
        $ebitdaBulanan     = ($N === 1) ? ($ebitda / 12.0) : $ebitdaBulananRaw;
        $pajakBulananDisp  = ($N === 1) ? ($pajakNom / 12.0) : $pajakBulanan;
        $pendapatanBulan12 = ($N === 1) ? ($pendapatan / 12.0) : $pendapatanBulanan;
        $labaOpBulan12     = ($N === 1) ? ($labaOperasional / 12.0) : $labaOperasionalBulanan;

        $labaRugi = [
            'periode_bulan'            => $N,
            'pendapatan'               => $pendapatan,
            'pendapatan_bulanan'       => $pendapatanBulan12,
            'detail_pendapatan'        => $detailPendapatanList,
            'hpp'                      => $hppNom,
            'hpp_bulanan'              => ($N === 1) ? ($hppNom / 12.0) : $hppBulanan,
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
            'total_beban_op_bulanan'   => ($N === 1) ? ($totalBebanOp / 12.0) : $totalBebanOpBulanan,
            'ebitda'                   => $ebitda,
            'ebitda_bulanan'           => $ebitdaBulanan,
            'laba_operasional'         => $labaOperasional,
            'laba_operasional_bulanan' => $labaOpBulan12,
            'pendapatan_lain'          => 0,
            'beban_bunga'              => $bebanBunga,
            'beban_bunga_bulanan'      => ($N === 1) ? ($bebanBunga / 12.0) : $bebanBungaBulanan,
            'laba_sebelum_pajak'       => $labaSebelumPjk,
            'pajak'                    => $pajakNom,
            'pajak_bulanan'            => $pajakBulananDisp,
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

        // Poin 4 & 5: Flag Aset sudah dimiliki (F, default false) dan Prive
        $detailHartaArr = !empty($input['detail_harta_json'])
            ? (is_array($input['detail_harta_json']) ? $input['detail_harta_json'] : json_decode((string)$input['detail_harta_json'], true))
            : [];
        $asetSudahDimiliki = !empty($input['aset_sudah_dimiliki']) || !empty($detailHartaArr['aset_sudah_dimiliki']);

        // Aset Tetap Awal vs Capex Periode Berjalan (Capex tidak pernah mengubah Modal_Disetor)
        $nilaiCapexArusKas = $asetSudahDimiliki ? 0.0 : round($pembelianAsetTetap);
        $asetTetapAwal     = ($saldoAwalAsetTetap > 0)
            ? $saldoAwalAsetTetap
            : ($asetSudahDimiliki ? ($hargaPerolehanAset > 0 ? $hargaPerolehanAset : $pembelianAsetTetap) : 0.0);

        // Total Aset Tetap Bruto Akhir
        if ($hargaPerolehanAset > 0) {
            $hargaPerolehanAkhir = $hargaPerolehanAset;
        } else {
            $hargaPerolehanAkhir = $asetTetapAwal + $nilaiCapexArusKas;
        }

        // Akumulasi Penyusutan (0 jika tidak ada penyusutan tahunan atau input manual)
        $akumulasiPenyusutan = isset($input['neraca_akumulasi_penyusutan']) && $input['neraca_akumulasi_penyusutan'] !== ''
            ? $this->cleanNumber($input['neraca_akumulasi_penyusutan'])
            : (isset($input['akumulasi_penyusutan']) && $input['akumulasi_penyusutan'] !== ''
                ? $this->cleanNumber($input['akumulasi_penyusutan'])
                : $penyusutanTahunan);

        $asetTetapNeto = max(0, $hargaPerolehanAkhir - $akumulasiPenyusutan);

        // 3. ARUS KAS (12 BULAN)
        $kenaikanPiutang    = $piutangAkhir - $saldoAwalPiutang;
        $kenaikanPersediaan = $persediaanAkhir - $saldoAwalPersediaan;
        $kenaikanUtangUsaha = $utangUsahaAkhir - $saldoAwalUtangUsaha;

        // Laba_Bersih adalah SATU variabel yang dipakai oleh Arus Kas dan Neraca
        $kasOperasi   = round($labaBersih + $penyusutanTahunan - $kenaikanPiutang - $kenaikanPersediaan + $kenaikanUtangUsaha);
        $kasInvestasi = -$nilaiCapexArusKas; // Kas_Investasi = - Capex

        $tambahanModal = $this->cleanNumber($input['input_setoran_modal'] ?? ($input['setoran_modal'] ?? 0));
        $pinjamanBaru  = $this->cleanNumber($input['input_pinjaman_baru'] ?? ($input['pinjaman_baru'] ?? 0));
        $pokokBulanan  = $this->cleanNumber($input['input_pembayaran_pokok'] ?? $input['cicilan_pokok'] ?? 0);
        $priveBulanan  = $this->cleanNumber($input['input_prive_dividen'] ?? $input['prive_dividen'] ?? 0);

        $cicilanPokok12Bln = round($pokokBulanan * $N);
        $priveTahunanInput = isset($input['prive_tahunan_mutasi']) && (float)$input['prive_tahunan_mutasi'] > 0
            ? (float)$input['prive_tahunan_mutasi']
            : (isset($input['prive_tahunan']) && (float)$input['prive_tahunan'] > 0 ? (float)$input['prive_tahunan'] : 0.0);

        if ($priveTahunanInput > 0) {
            $prive12Bln = round($priveTahunanInput);
            if ($priveBulanan <= 0) {
                $priveBulanan = $prive12Bln / 12.0;
            }
        } else {
            $prive12Bln = round($priveBulanan * $N);
            if ($N === 1 && $prive12Bln > 0) {
                $priveBulanan = $prive12Bln / 12.0;
            }
        }
        $priveBulananExact = ($N === 1) ? ($prive12Bln / 12.0) : ($priveTahunanInput > 0 ? ($prive12Bln / 12.0) : $priveBulanan);

        // Kas_Pendanaan = Pinjaman_Baru + Setoran_Modal - Pokok_Dibayar - Prive
        $kasPendanaan = round($pinjamanBaru + $tambahanModal - $cicilanPokok12Bln - $prive12Bln);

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
            'prive_bulanan'        => $priveBulananExact,
            'kas_pendanaan'        => $kasPendanaan,
            'saldo_awal_kas'       => $saldoAwalKas,
            'kenaikan_bersih_kas'  => $kenaikanBersihKas,
            'kas_akhir'            => $kasAkhirArusKas,
        ];

        // 4. NERACA TANPA ANGKA PENYEIMBANG (DILARANG memakai plug)
        $kasBankNeraca   = $kasAkhirArusKas;
        $asetLancarLain  = $this->cleanNumber($input['aset_lancar_lain'] ?? 0);
        $totalAsetLancar = round($kasBankNeraca + $piutangAkhir + $persediaanAkhir + $asetLancarLain);
        $totalAset       = round($totalAsetLancar + $asetTetapNeto);

        // Utang_Awal & Utang_Akhir:
        // Jika input SLIK / form memberi Utang_Akhir, hitung mundur Utang_Awal = Utang_Akhir + Pokok_Dibayar - Pinjaman_Baru.
        // Jika pemanggil secara eksplisit hanya memberi Utang_Awal (neraca_awal_utang_bank > 0), hitung maju Utang_Akhir.
        $hasUtangAkhirInput = (isset($input['utang_akhir']) && $input['utang_akhir'] !== '')
            || (isset($input['utang_bank_akhir']) && $input['utang_bank_akhir'] !== '')
            || (isset($input['neraca_utang_bank_panjang']) && $input['neraca_utang_bank_panjang'] !== '')
            || (isset($input['neraca_utang_bank_lancar']) && $input['neraca_utang_bank_lancar'] !== '')
            || (isset($input['utang_jangka_panjang']) && $input['utang_jangka_panjang'] !== '')
            || (isset($input['utang_bank_pendek']) && $input['utang_bank_pendek'] !== '')
            || (isset($input['total_baki_debet_slik']) && $input['total_baki_debet_slik'] !== '');

        $utangBankAkhirInput = isset($input['utang_akhir']) && $input['utang_akhir'] !== ''
            ? $this->cleanNumber($input['utang_akhir'])
            : (isset($input['utang_bank_akhir']) && $input['utang_bank_akhir'] !== ''
                ? $this->cleanNumber($input['utang_bank_akhir'])
                : ($this->cleanNumber($input['neraca_utang_bank_panjang'] ?? $input['utang_jangka_panjang'] ?? 0)
                   + $this->cleanNumber($input['neraca_utang_bank_lancar'] ?? $input['utang_bank_pendek'] ?? 0)));
        if ($utangBankAkhirInput == 0 && !empty($input['total_baki_debet_slik'])) {
            $utangBankAkhirInput = $this->cleanNumber($input['total_baki_debet_slik']);
        }

        $hasExplicitUtangAwal = (
            (isset($input['neraca_awal_utang_bank']) && $input['neraca_awal_utang_bank'] !== '' && $this->cleanNumber($input['neraca_awal_utang_bank']) > 0)
            || (isset($input['saldo_awal_utang_bank']) && $input['saldo_awal_utang_bank'] !== '' && $this->cleanNumber($input['saldo_awal_utang_bank']) > 0)
        );

        if ($hasExplicitUtangAwal && !$hasUtangAkhirInput) {
            $utangBankAwal  = round($saldoAwalUtangBank);
            $totalUtangBank = round($utangBankAwal + $pinjamanBaru - $cicilanPokok12Bln);
        } else {
            $utangBankAwal  = round($utangBankAkhirInput + $cicilanPokok12Bln - $pinjamanBaru);
            $totalUtangBank = round($utangBankAwal + $pinjamanBaru - $cicilanPokok12Bln);
        }
        $totalUtangBank = max(0, $totalUtangBank);

        // Porsi lancar utang bank = porsi jatuh tempo <= 12 bln dari sisa utang akhir
        $utangBankLancar = ($cicilanPokok12Bln > 0)
            ? min($totalUtangBank, $cicilanPokok12Bln)
            : $totalUtangBank;
        $utangBankPjg    = max(0, $totalUtangBank - $utangBankLancar);
        $totalLiabilitas = round($utangUsahaAkhir + $totalUtangBank);

        // Modal_Disetor = Kas_Awal + Aset_Tetap_Awal - Utang_Awal - Laba_Ditahan_Awal (+ Setoran_Modal)
        // Tidak pernah berubah karena pembelian aset (Capex) atau hal lain selain setoran modal.
        $modalInputManual = $this->cleanNumber($input['neraca_modal_disetor'] ?? $input['modal_disetor'] ?? 0);
        if ($modalInputManual > 0) {
            $modalDisetor = round($modalInputManual + $tambahanModal);
        } else {
            $modalDisetor = round(
                $saldoAwalKas
                + $saldoAwalPiutang
                + $saldoAwalPersediaan
                + $asetTetapAwal
                - $saldoAwalUtangUsaha
                - $utangBankAwal
                - $saldoAwalLabaDitahan
                + $tambahanModal
            );
        }

        // Laba_Ditahan_Akhir = Laba_Ditahan_Awal + Laba_Bersih - Prive
        $labaDitahanAkhir = round($saldoAwalLabaDitahan + $labaBersih - $prive12Bln);
        $totalEkuitas     = round($modalDisetor + $labaDitahanAkhir);
        $totalLiabEkuitas = round($totalLiabilitas + $totalEkuitas);

        // Selisih = Total_Aset - (Total_Liabilitas + Total_Ekuitas), harus 0 (tanpa plug)
        $selisihNeraca = round($totalAset - $totalLiabEkuitas);
        $statusNeraca  = ($selisihNeraca == 0) ? 'Seimbang' : 'Tidak Seimbang';
        $selisihKas    = round($kasBankNeraca - $kasAkhirArusKas, 2);
        $statusKas     = (abs($selisihKas) < 1.0) ? 'Cocok' : 'Selisih';

        // 5. RASIO & KAPASITAS BAYAR (PRO FORMA PINJAMAN BARU)
        $plafonBaru = $this->cleanNumber($input['plafon_pengajuan'] ?? $input['plafon'] ?? 0);
        $tenorBaru  = (int)($input['tenor_bulan'] ?? $input['tenor'] ?? 12);
        if ($tenorBaru <= 0) {
            $tenorBaru = 12;
        }
        $bungaTahunBaru = isset($input['bunga_per_tahun']) && $input['bunga_per_tahun'] !== ''
            ? (float)str_replace(',', '.', (string)$input['bunga_per_tahun'])
            : (isset($input['suku_bunga']) && $input['suku_bunga'] !== ''
                ? (float)str_replace(',', '.', (string)$input['suku_bunga'])
                : (isset($input['bunga_per_bulan']) && $input['bunga_per_bulan'] !== ''
                    ? ((float)str_replace(',', '.', (string)$input['bunga_per_bulan']) * 12.0)
                    : 0.0));
        $skemaBaru   = strtolower(trim((string)($input['skema_pembayaran'] ?? $input['skema_kredit'] ?? '')));
        $metodeBaru  = strtoupper(trim((string)($input['perhitungan_bunga'] ?? 'ANUITAS')));
        $rateBulanan = ($bungaTahunBaru / 12.0) / 100.0;

        // Angsuran_Baru = P * r / (1 - (1 + r)^-n), TIDAK dibulatkan sebelum pembagian DSCR/DSR
        $angsuranBaru = 0.0;
        if ($plafonBaru > 0 && $tenorBaru > 0) {
            if (strpos($skemaBaru, 'balloon') !== false) {
                $angsuranBaru = $plafonBaru * $rateBulanan;
            } elseif ($metodeBaru === 'FLAT') {
                $angsuranBaru = ($plafonBaru / $tenorBaru) + ($plafonBaru * $rateBulanan);
            } elseif ($rateBulanan == 0.0) {
                $angsuranBaru = $plafonBaru / $tenorBaru;
            } else {
                $angsuranBaru = $plafonBaru * $rateBulanan / (1.0 - pow(1.0 + $rateBulanan, -$tenorBaru));
            }
        }

        $cicilanBerjalanInput = $this->cleanNumber($input['cicilan_slik_per_bulan'] ?? $input['cicilan_berjalan'] ?? 0);
        $cicilanBerjalan      = ($cicilanBerjalanInput > 0)
            ? $cicilanBerjalanInput
            : ($pokokBulanan + $bebanBungaBulanan);

        $totalAngsuran = $angsuranBaru + $cicilanBerjalan;
        $surplusDscr   = $ebitdaBulanan - $pajakBulananDisp - $priveBulananExact;
        $sisaKasAkhir  = $surplusDscr - $totalAngsuran;

        $dscrVal = ($totalAngsuran > 0) ? round($surplusDscr / $totalAngsuran, 2) : 0.0;
        $dsrVal  = ($pendapatanBulan12 > 0) ? round(($totalAngsuran / $pendapatanBulan12) * 100.0, 2) : 0.0;

        // Current Ratio Pro Forma dalam satuan "x" (bukan "%")
        $utangLancarDasar    = $utangUsahaAkhir + $utangBankLancar;
        $porsiLancarPinjBaru = ($plafonBaru > 0) ? (($tenorBaru > 12) ? ($plafonBaru * (12.0 / $tenorBaru)) : $plafonBaru) : 0.0;
        $asetLancarProForma  = $totalAsetLancar + $plafonBaru;
        $utangLancarProForma = $utangLancarDasar + $porsiLancarPinjBaru;

        $marginLabaBersih = $pendapatan > 0 ? round(($labaBersih / $pendapatan) * 100, 2) : 0;
        $currentRatio     = $utangLancarProForma > 0 ? round($asetLancarProForma / $utangLancarProForma, 2) : null;
        $derHistoris      = $totalEkuitas > 0 ? round($totalLiabilitas / $totalEkuitas, 2) : null;
        $derProForma      = $totalEkuitas > 0 ? round(($totalLiabilitas + $plafonBaru) / $totalEkuitas, 2) : null;

        $neraca = [
            'kas_bank'                   => $kasBankNeraca,
            'piutang_usaha'              => $piutangAkhir,
            'piutang_sumber'             => $piutangSumber,
            'persediaan'                 => $persediaanAkhir,
            'persediaan_sumber'          => $persediaanSumber,
            'aset_lancar_lain'           => $asetLancarLain,
            'total_aset_lancar'          => $totalAsetLancar,
            'aset_tetap_awal'            => $asetTetapAwal,
            'harga_perolehan_aset_tetap' => $hargaPerolehanAkhir,
            'akumulasi_penyusutan'       => $akumulasiPenyusutan,
            'umur_ekonomis_tahun'        => $umurEkonomis,
            'penyusutan_tahunan'         => $penyusutanTahunan,
            'aset_tetap_neto'            => $asetTetapNeto,
            'detail_aset'                => $detailAsetList,
            'total_aset'                 => $totalAset,
            'utang_usaha'                => $utangUsahaAkhir,
            'utang_usaha_sumber'         => $utangUsahaSumber,
            'utang_bank_awal'            => $utangBankAwal,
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
            'debt_to_equity'             => $derProForma,
            'debt_to_equity_historis'    => $derHistoris,
        ];

        $rasio = [
            'plafon_pengajuan'         => $plafonBaru,
            'bunga_per_tahun'          => $bungaTahunBaru,
            'tenor_bulan'              => $tenorBaru,
            'angsuran_baru'            => $angsuranBaru,
            'cicilan_berjalan'         => $cicilanBerjalan,
            'total_angsuran'           => $totalAngsuran,
            'ebitda_bulanan'           => $ebitdaBulanan,
            'pajak_bulanan'            => $pajakBulananDisp,
            'prive_bulanan'            => $priveBulananExact,
            'surplus_tersedia'         => $surplusDscr,
            'sisa_kas_akhir'           => $sisaKasAkhir,
            'dscr'                     => $dscrVal,
            'dsr'                      => $dsrVal,
            'current_ratio'            => $currentRatio,
            'aset_lancar_pro_forma'    => $asetLancarProForma,
            'utang_lancar_pro_forma'   => $utangLancarProForma,
            'der_pro_forma'            => $derProForma,
            'der_historis'             => $derHistoris,
        ];

        return [
            'tipe_pemohon' => 'badan_usaha',
            'laba_rugi'    => $labaRugi,
            'arus_kas'     => $arusKas,
            'neraca'       => $neraca,
            'rasio'        => $rasio,
            'asumsi'       => [
                'dso'                    => $dso,
                'dio'                    => $dio,
                'dpo'                    => $dpo,
                'saldo_awal_piutang'     => $saldoAwalPiutang,
                'saldo_awal_persediaan'  => $saldoAwalPersediaan,
                'saldo_awal_utang_usaha' => $saldoAwalUtangUsaha,
                'saldo_awal_aset_tetap'  => $asetTetapAwal,
                'saldo_awal_utang_bank'  => $utangBankAwal,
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
