<div id="tab-9" class="tab-panel bg-white rounded-2xl sm:rounded-3xl border border-slate-200/90 p-3.5 sm:p-8 shadow-xs">
    <!-- Section Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 pb-4 sm:pb-5 border-b border-slate-100 mb-5 sm:mb-6">
        <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0">
            <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xs shadow-xs shrink-0">
                9
            </div>
            <div class="min-w-0">
                <h3 class="text-xs sm:text-sm font-bold text-slate-800 tracking-wider uppercase leading-snug">ANALISA DATA KEUANGAN &amp; PENGHASILAN (PERORANGAN / WIRASWASTA)</h3>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Perhitungan data keuangan operasional dari mutasi rekening, penghasilan bulanan, pengeluaran rutin, dan belanja aset</p>
            </div>
        </div>
        <div class="flex items-center gap-2 self-start sm:self-auto shrink-0">
            <span class="px-2.5 py-1 rounded-md text-[11px] font-bold text-blue-700 bg-blue-50 border border-blue-200 shadow-2xs whitespace-nowrap">
                Perorangan / Karyawan / Wiraswasta
            </span>
        </div>
    </div>

    <?php
        // Deteksi profil Karyawan vs Wiraswasta dan agregasi rekening terklasifikasi (anti double-count multi-PDF)
        $isKaryawanTab9 = \App\Models\KreditRekeningModel::isPeroranganKaryawan($kredit ?? [], $daftar_usaha ?? []);
        $aggRekPR = \App\Models\KreditRekeningModel::hitungAgregatRekening($rekening ?? []);
        $totRekKreditPR      = (float)($aggRekPR['total_avg_kredit_kotor'] ?? 0);
        $totRekPendDiakuiPR  = (float)($aggRekPR['total_avg_pendapatan_diakui'] ?? 0);
        $totRekDebitPR       = (float)($aggRekPR['total_avg_debit'] ?? 0);
        $totRekBukanPendPR   = (float)($aggRekPR['total_bukan_pendapatan'] ?? 0);
        $totRekPerluVerifPR  = (float)($aggRekPR['total_perlu_verifikasi'] ?? 0);

        // Deteksi transaksi gaji/payroll dari mutasi terklasifikasi untuk crosscheck mode Karyawan
        $gajiPayrollDeteksiPR = 0;
        if (!empty($rekening) && is_array($rekening)) {
            $gajiSumByAcc = [];
            foreach ($rekening as $rkIdx => $rk) {
                $txArr = !empty($rk['transaksi_json']) ? json_decode((string)$rk['transaksi_json'], true) : [];
                if (!is_array($txArr)) continue;
                $blnRk = max(1, (int)($rk['jumlah_bulan'] ?? 1));
                $norekNorm = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string)($rk['nomor_rekening'] ?? ''))));
                $accKey = $norekNorm !== '' ? ('acc_' . $norekNorm) : ('row_' . $rkIdx);
                if (!isset($gajiSumByAcc[$accKey])) {
                    $gajiSumByAcc[$accKey] = ['total' => 0.0, 'bulan' => 0];
                }
                $gajiSumByAcc[$accKey]['bulan'] += $blnRk;
                foreach ($txArr as $txRow) {
                    $tk = (float)($txRow['kredit'] ?? 0);
                    if ($tk <= 0 || (($txRow['kategori'] ?? '') !== 'pendapatan')) continue;
                    $ketL = strtolower((string)($txRow['keterangan'] ?? ''));
                    if (strpos($ketL, 'gaji') !== false || strpos($ketL, 'payroll') !== false || strpos($ketL, 'salary') !== false || strpos($ketL, 'tunjangan') !== false) {
                        $gajiSumByAcc[$accKey]['total'] += $tk;
                    }
                }
            }
            foreach ($gajiSumByAcc as $gAcc) {
                if ($gAcc['total'] > 0) {
                    $gajiPayrollDeteksiPR += round($gAcc['total'] / max(1, (int)$gAcc['bulan']));
                }
            }
        }

        // Baik Karyawan maupun Wiraswasta menarik Pendapatan Diakui / Bln (hanya mutasi terverifikasi, bukan mutasi kredit kotor)
        $autoOmzetRekPR = ($totRekPendDiakuiPR > 0) ? $totRekPendDiakuiPR : 0;

        // Nominal awal dari database, otomatis terisi dari Pendapatan Diakui / Bln bila belum diisi manual
        $nomPendapatanPR = (float)($keuangan['pendapatan_rk'] ?? 0);
        if ($nomPendapatanPR <= 0 && $autoOmzetRekPR > 0) {
            $nomPendapatanPR = $autoOmzetRekPR;
        }

        $persenHppPR = (float)($keuangan['hpp_persen_rk'] ?? 0);
        $nomHppAwalPR = (float)($keuangan['hpp_nominal_rk'] ?? 0);

        // 1. Data Rincian Pendapatan Dinamis
        $rawDetailPendapatanPR = $keuangan['detail_pendapatan_rk'] ?? '';
        $listDetailPendapatanPR = [];
        if (!empty($rawDetailPendapatanPR) && $rawDetailPendapatanPR !== '[]') {
            $decP = json_decode($rawDetailPendapatanPR, true);
            if (is_array($decP) && count($decP) > 0) {
                $listDetailPendapatanPR = $decP;
            }
        }
        $hasManualOrFilledPendPR = false;
        foreach ($listDetailPendapatanPR as $dpCheck) {
            if ((float)($dpCheck['nominal'] ?? 0) > 0 || !empty($dpCheck['_manualEdited'])) {
                $hasManualOrFilledPendPR = true;
                break;
            }
        }
        if ((empty($listDetailPendapatanPR) || !$hasManualOrFilledPendPR) && $nomPendapatanPR > 0) {
            $defaultNamaPendPR = $isKaryawanTab9
                ? 'Gaji / Penghasilan Terverifikasi (Rekening Koran)'
                : 'Pendapatan Usaha Terverifikasi (Rekening Koran)';
            $listDetailPendapatanPR = [
                ['nama' => $defaultNamaPendPR, 'nominal' => $nomPendapatanPR, '_syncedRek' => true]
            ];
        }

        // 2. Data Rincian HPP & Belanja Aset Dinamis (Default Kosongan)
        $rawDetailHppPR = $keuangan['detail_hpp_rk'] ?? '';
        $listDetailHppPR = [];
        if (!empty($rawDetailHppPR) && $rawDetailHppPR !== '[]') {
            $decHpp = json_decode($rawDetailHppPR, true);
            if (is_array($decHpp) && count($decHpp) > 0) {
                $listDetailHppPR = $decHpp;
            }
        }
        if (empty($listDetailHppPR) && $nomHppAwalPR > 0) {
            $listDetailHppPR = [
                ['nama' => '', 'kategori' => 'hpp', 'nominal' => $nomHppAwalPR]
            ];
        }

        // 3. Data Rincian Pengeluaran Dinamis (Default Kosongan)
        $nomBebanOperasional = (float)($keuangan['biaya_hidup_nominal_rk'] ?? 0);
        $rawDetailBeban = $keuangan['detail_beban_lainnya_rk'] ?? '';
        $listDetailBeban = [];
        if (!empty($rawDetailBeban) && $rawDetailBeban !== '[]') {
            $decBeban = json_decode($rawDetailBeban, true);
            if (is_array($decBeban) && count($decBeban) > 0) {
                $listDetailBeban = $decBeban;
            }
        }
        if (empty($listDetailBeban)) {
            $nomBebanLama = (float)($keuangan['beban_lainnya_nominal_rk'] ?? 0);
            if ($nomBebanOperasional > 0 && $nomBebanLama > 0) {
                $listDetailBeban = [
                    ['nama' => 'Beban Kebutuhan Hidup', 'nominal' => $nomBebanOperasional],
                    ['nama' => 'Pengeluaran Rutin Lainnya', 'nominal' => $nomBebanLama]
                ];
            } elseif ($nomBebanOperasional > 0) {
                $listDetailBeban = [
                    ['nama' => 'Beban Kebutuhan Hidup', 'nominal' => $nomBebanOperasional]
                ];
            } elseif ($nomBebanLama > 0) {
                $listDetailBeban = [
                    ['nama' => 'Pengeluaran Rutin', 'nominal' => $nomBebanLama]
                ];
            }
        }

        // Komponen SLIK & Fasilitas Kredit untuk Kompatibilitas Laporan (Rumus Resmi Komite Kredit)
        $totalOutstandingSlik = 0;
        $totalCicilanSlik = 0;
        $listSlikAutoUtangPR = [];
        if (!empty($slik) && is_array($slik)) {
            foreach ($slik as $s) {
                $out = (float)($s['outstanding'] ?? ($s['baki_debet'] ?? 0));
                $pl  = (float)($s['plafon'] ?? 0);
                $pAcuan = $pl > 0 ? $pl : $out;
                $angs = (float)($s['angsuran'] ?? ($s['angsuran_bulanan'] ?? 0));

                $jwBln = 12;
                if (preg_match('/([0-9]+)/', (string)($s['jangka_waktu'] ?? ''), $jwm)) {
                    $jwBln = (int)$jwm[1];
                }
                if ($jwBln <= 0) $jwBln = 12;

                $bPct = 10;
                if (preg_match('/([0-9]+([.,][0-9]+)?)/', (string)($s['suku_bunga'] ?? ''), $bm)) {
                    $bPct = (float)str_replace(',', '.', $bm[1]);
                }
                if ($bPct <= 0) $bPct = 10;

                // Rumus resmi komite kredit: angsuran_per_bulan = (plafon + (plafon * (bunga_persen / 100) * (tenor_bulan / 12))) / tenor_bulan
                if ($pAcuan > 0) {
                    $angs = (int)round(($pAcuan + ($pAcuan * ($bPct / 100) * ($jwBln / 12))) / $jwBln);
                }

                $totalOutstandingSlik += $out;
                $totalCicilanSlik += $angs;

                if ($pAcuan > 0 || $out > 0) {
                    $listSlikAutoUtangPR[] = [
                        'nama'            => !empty($s['bank_lembaga']) ? "{$s['bank_lembaga']} ({$s['jenis_fasilitas']})" : 'Pinjaman Bank',
                        'plafon'          => $pAcuan,
                        'baki_debet'      => $out,
                        'bunga_persen'    => $bPct,
                        'tenor_tahun'     => round($jwBln / 12, 1),
                        'tenor_bulan'     => $jwBln,
                        'cicilan_bulanan' => $angs,
                        'is_slik'         => 1
                    ];
                }
            }
        }
        // Jika tidak ada fasilitas SLIK berjalan, kewajiban SLIK = 0 (jangan tarik angsuran kredit baru)

        $plafonBaru = (float)($kredit['plafon_pengajuan'] ?? 50000000);
        $tenorBulanBaru = (int)($kredit['tenor_bulan'] ?? 12);
        if ($tenorBulanBaru <= 0) $tenorBulanBaru = 12;
        $bungaTahunPersenPR = (float)($kredit['bunga_per_tahun'] ?? 0);
        $bungaBulanPersen = ($bungaTahunPersenPR > 0) ? ($bungaTahunPersenPR / 12) : (float)($kredit['bunga_per_bulan'] ?? 1.25);
        $metodeBungaPR = strtoupper($kredit['perhitungan_bunga'] ?? 'ANUITAS');
        $skemaBayarPR = strtolower(($kredit['skema_pembayaran'] ?? '') . ' ' . ($kredit['skema_kredit'] ?? ''));
        $rateBlnPR = $bungaBulanPersen / 100;
        if (strpos($skemaBayarPR, 'balloon') !== false) {
            $estimasiAngsuranBaru = ($plafonBaru > 0) ? round($plafonBaru * $rateBlnPR) : 0;
        } elseif ($metodeBungaPR === 'ANUITAS' && $plafonBaru > 0 && $tenorBulanBaru > 0) {
            $estimasiAngsuranBaru = ($rateBlnPR > 0)
                ? round($plafonBaru * ($rateBlnPR / (1 - pow(1 + $rateBlnPR, -$tenorBulanBaru))))
                : round($plafonBaru / $tenorBulanBaru);
        } else {
            $angsuranPokokBaru = ($plafonBaru > 0) ? ($plafonBaru / $tenorBulanBaru) : 0;
            $angsuranBungaBaru = ($plafonBaru > 0) ? ($plafonBaru * $rateBlnPR) : 0;
            $estimasiAngsuranBaru = round($angsuranPokokBaru + $angsuranBungaBaru);
        }

        // Data Harta & Utang untuk fallback kompatibilitas laporan
        $rawDetailHarta = $keuangan['detail_harta_json'] ?? '';
        $listDetailHarta = [];
        $listDetailUtang = [];
        if (!empty($rawDetailHarta)) {
            $decH = json_decode($rawDetailHarta, true);
            if (is_array($decH)) {
                if (isset($decH['daftar_harta']) && is_array($decH['daftar_harta'])) {
                    $listDetailHarta = $decH['daftar_harta'];
                } elseif (isset($decH[0]['nama'])) {
                    $listDetailHarta = $decH;
                }
                if (isset($decH['daftar_utang']) && is_array($decH['daftar_utang'])) {
                    $listDetailUtang = $decH['daftar_utang'];
                }
            }
        }
        if (empty($listDetailUtang) && !empty($listSlikAutoUtangPR)) {
            $listDetailUtang = $listSlikAutoUtangPR;
        }

        // Hitung total beban awal untuk informasi ringkasan (HPP bersifat opsional, tidak auto-terisi dari mutasi debit kecuali sinkron manual)
        $totalBebanAwalPR = 0;
        foreach ($listDetailBeban as $b) {
            $totalBebanAwalPR += (float)($b['nominal'] ?? 0);
        }
        $totalCicilanUtangAwalPR = 0;
        foreach ($listDetailUtang as $u) {
            $totalCicilanUtangAwalPR += (float)($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
        }

        // Prioritas Aset: Ekstrak aset dari Kotak 3 ($listDetailHppPR kategori 'aset')
        $listAsetKotak3PR = [];
        $piutangAsetPR = 0;
        if (!empty($listDetailHppPR)) {
            foreach ($listDetailHppPR as $it) {
                if (($it['kategori'] ?? '') === 'aset') {
                    $nmAset = strtolower($it['nama'] ?? '');
                    $nomAset = (float)($it['nominal'] ?? 0);
                    $listAsetKotak3PR[] = [
                        'nama'    => $it['nama'] ?? 'Aset / Inventaris',
                        'nominal' => $nomAset,
                        'status'  => 'bebas'
                    ];
                    if (strpos($nmAset, 'piutang') !== false || strpos($nmAset, 'tagihan') !== false || strpos($nmAset, 'invoice') !== false) {
                        $piutangAsetPR += $nomAset;
                    }
                }
            }
        }
        if (!empty($listAsetKotak3PR)) {
            $listDetailHarta = $listAsetKotak3PR;
        } else {
            $listDetailHarta = array_values(array_filter($listDetailHarta, function($item) {
                return (float)($item['nominal'] ?? 0) > 0;
            }));
            foreach ($listDetailHarta as $it) {
                $nmAset = strtolower($it['nama'] ?? '');
                if (strpos($nmAset, 'piutang') !== false || strpos($nmAset, 'tagihan') !== false || strpos($nmAset, 'invoice') !== false) {
                    $piutangAsetPR += (float)($it['nominal'] ?? 0);
                }
            }
        }
        if ($piutangAsetPR <= 0 && !empty($keuangan['neraca_piutang_usaha'])) {
            $piutangAsetPR = (float)$keuangan['neraca_piutang_usaha'];
        }
    ?>

    <!-- Layout 3 Kotak Data Keuangan Perorangan Terpadu (1: Pendapatan [Biru], 2: Pengeluaran + HPP Opsional [Merah], 3: Aset [Hijau]) -->
    <div class="space-y-4 sm:space-y-6">
        
        <!-- ======================================================== -->
        <!-- KOTAK 1: PENDAPATAN / PENGHASILAN BULANAN (AKSEN BIRU)   -->
        <!-- ======================================================== -->
        <div class="p-3.5 sm:p-6 bg-blue-50/25 rounded-2xl border border-blue-200/90 shadow-2xs hover:border-blue-300 transition">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 mb-3.5 sm:mb-4 border-b border-blue-100 gap-2.5">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-black text-xs shadow-xs shrink-0">
                        1
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-xs text-slate-800 uppercase tracking-wider flex flex-wrap items-center gap-1.5">
                            <span>PENDAPATAN / PENGHASILAN BULANAN</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-blue-100 text-blue-700 rounded-full whitespace-nowrap">Pemasukan</span>
                        </h3>
                        <span id="subtextKotak1PR" class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">
                            Rincian sumber penghasilan bulanan: gaji pokok, tunjangan, omzet penjualan usaha, atau pendapatan lainnya
                        </span>
                    </div>
                </div>
                <button type="button" onclick="tambahPendapatan('', 0);" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-bold text-blue-700 bg-white hover:bg-blue-50 border border-blue-300 rounded-xl shadow-2xs transition cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>Tambah Pendapatan</span>
                </button>
            </div>

            <!-- Info Mode Penghasilan Perorangan (Karyawan vs Wiraswasta Terklasifikasi) -->
            <div id="bannerSumberPendapatanPR" class="mb-3 p-3 rounded-xl border text-xs <?= $isKaryawanTab9 ? 'bg-indigo-50/70 border-indigo-200' : 'bg-blue-50/70 border-blue-200' ?>">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span id="badgeModePenghasilanPR" class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider <?= $isKaryawanTab9 ? 'bg-indigo-100 text-indigo-800' : 'bg-blue-100 text-blue-800' ?>">
                            <?= $isKaryawanTab9 ? 'Mode Karyawan (Slip Gaji + Crosscheck Rekening)' : 'Mode Wiraswasta (Pendapatan Terverifikasi Rekening Koran)' ?>
                        </span>
                        <p id="descSumberPendapatanPR" class="text-[11px] text-slate-600 mt-1 leading-snug">
                            <?= $isKaryawanTab9
                                ? 'Otomatis terisi dari Pendapatan Diakui / Bln (gaji/payroll &amp; mutasi terverifikasi). Mutasi non-pendapatan &amp; perlu verifikasi dikecualikan; rincian Gaji Pokok + Tunjangan dapat disesuaikan.'
                                : 'Otomatis terisi dari Pendapatan Diakui / Bln pada Rekening Koran (eksklusi transfer sendiri, pinjaman &amp; transaksi Perlu Verifikasi).' ?>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <button type="button" id="btnVerifRekTab9PR" onclick="goToTab(8)" class="<?= $totRekPerluVerifPR > 0 ? '' : 'hidden' ?> px-2.5 py-1 bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-300 rounded-lg text-[11px] font-bold transition cursor-pointer shadow-2xs">
                            Cek Mutasi Verifikasi (<span id="nomPerluVerifBannerPR">Rp <?= number_format($totRekPerluVerifPR, 0, ',', '.') ?></span>)
                        </button>
                    </div>
                </div>
                <div id="crosscheckGajiPR" class="<?= ($isKaryawanTab9 && $gajiPayrollDeteksiPR > 0) ? '' : 'hidden' ?> mt-2 pt-2 border-t border-indigo-200/60 text-[11px] text-indigo-900 font-medium">
                    Crosscheck Payroll Rekening Koran: terdeteksi mutasi gaji rata-rata <strong id="nomPayrollTerdeteksiPR">Rp <?= number_format($gajiPayrollDeteksiPR, 0, ',', '.') ?></strong>/bln.
                </div>
            </div>

            <!-- Container List Rincian Pendapatan Dinamis -->
            <div id="containerPendapatanDinamis" class="space-y-2 mb-3">
                <!-- Diisi oleh renderListPendapatan() -->
            </div>

            <!-- Bar Ringkasan Total Pendapatan Bulanan -->
            <div class="p-3 bg-white border border-blue-200/90 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 text-xs shadow-2xs">
                <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Total Pendapatan / Penghasilan Bulanan:</span>
                <span id="nomTotalPendapatanDinamis" class="text-sm font-black text-blue-700 whitespace-nowrap shrink-0">Rp <?= number_format($nomPendapatanPR, 0, ',', '.') ?></span>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- KOTAK 2: PENGELUARAN (MERAH)                             -->
        <!-- ======================================================== -->
        <div class="p-3.5 sm:p-6 bg-rose-50/20 rounded-2xl border border-rose-200/90 shadow-2xs hover:border-rose-300 transition">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 mb-3.5 sm:mb-4 border-b border-rose-100 gap-2">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-rose-600 text-white flex items-center justify-center font-black text-xs shadow-xs shrink-0">
                        2
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-xs text-slate-800 uppercase tracking-wider flex flex-wrap items-center gap-1.5">
                            <span>PENGELUARAN</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-rose-100 text-rose-700 rounded-full whitespace-nowrap">Arus Keluar</span>
                        </h3>
                        <span id="subtextKotak2PR" class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">
                            Rincian pengeluaran kebutuhan hidup/operasional rutin, modal kulakan/HPP (opsional), dan cicilan hutang berjalan
                        </span>
                    </div>
                </div>
            </div>

            <div class="space-y-4 sm:space-y-5">
                <!-- Sub-Bagian 2A: Pengeluaran (Beban Kebutuhan Hidup & Operasional) - DI ATAS -->
                <div class="p-3 sm:p-4 bg-white/80 rounded-xl border border-rose-100 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 mb-3">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-start sm:items-center gap-1.5 leading-snug">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0 mt-1 sm:mt-0"></span>
                                <span id="titleSub2APengeluaranPR">A. Pengeluaran (Biaya Hidup &amp; Operasional)</span>
                            </h4>
                            <p id="subtextSub2APengeluaranPR" class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">
                                Kebutuhan rumah tangga, makan, sekolah, listrik/air, operasional usaha, transportasi, dll
                            </p>
                        </div>
                        <button type="button" onclick="tambahBebanLain('', 0);" class="w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:py-1 text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg shadow-2xs transition cursor-pointer shrink-0">
                            <svg class="w-3.5 h-3.5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            <span>Tambah Pengeluaran</span>
                        </button>
                    </div>

                    <!-- Container List Beban Dinamis -->
                    <div id="containerBebanLain" class="space-y-2 mb-2.5">
                        <!-- Diisi oleh renderListBebanLain() -->
                    </div>

                    <!-- Subtotal Pengeluaran -->
                    <div class="p-2.5 bg-rose-50/60 border border-rose-200/70 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-2 text-xs">
                        <span class="font-bold text-slate-600 text-[11px] uppercase tracking-wider">Subtotal Pengeluaran:</span>
                        <span id="nomBebanLainRK" class="font-bold text-rose-700 text-xs sm:text-sm whitespace-nowrap shrink-0">Rp 0</span>
                    </div>
                </div>

                <!-- Sub-Bagian 2B: Pengeluaran HPP (Bahan Baku / Modal Kulakan) - Opsional -->
                <div id="sectionHppPerorangan" class="p-3 sm:p-4 bg-white/80 rounded-xl border border-rose-100 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 mb-3">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex flex-wrap items-center gap-1.5 leading-snug">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                                <span>B. Pengeluaran HPP (Bahan Baku / Modal Kulakan)</span>
                                <span class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 rounded-full normal-case tracking-normal whitespace-nowrap">Opsional</span>
                            </h4>
                            <p class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">Opsional — isi jika memiliki biaya pokok barang dagang/bahan baku; kosongkan jika berpenghasilan tetap</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 w-full sm:w-auto shrink-0">
                            <button type="button" onclick="tambahHppOnly('', 0);" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:py-1 text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg shadow-2xs transition cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                <span>Tambah HPP</span>
                            </button>
                        </div>
                    </div>

                    <!-- Container List HPP Dinamis -->
                    <div id="containerHppOnlyDinamis" class="space-y-2 mb-2.5">
                        <!-- Diisi oleh renderListHpp() -->
                    </div>

                    <!-- Subtotal HPP -->
                    <div class="p-2.5 bg-rose-50/60 border border-rose-200/70 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-2 text-xs">
                        <span class="font-bold text-slate-600 text-[11px] uppercase tracking-wider">Subtotal HPP (Bahan/Kulakan):</span>
                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <span id="nomTotalHppDinamis" class="font-bold text-rose-700 text-xs sm:text-sm whitespace-nowrap">Rp <?= number_format($nomHppAwalPR, 0, ',', '.') ?></span>
                            <span id="badgePersenHpp" class="text-[11px] text-slate-500 font-medium whitespace-nowrap">(<?= esc($persenHppPR) ?>% dari Omzet)</span>
                        </div>
                    </div>

                    <!-- Laba Kotor Usaha (Gross Profit): Tepat di bawah Subtotal HPP -->
                    <div class="p-3 bg-blue-50/70 border border-blue-200/80 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 text-xs shadow-2xs mt-2.5">
                        <div class="min-w-0">
                            <span class="font-bold text-blue-900 text-[11px] uppercase tracking-wider block">Laba Kotor Usaha (Gross Profit):</span>
                            <span class="text-[10px] text-blue-600 font-medium block mt-0.5 leading-snug">* Total Pendapatan / Penghasilan dikurangi Subtotal HPP</span>
                        </div>
                        <span id="grossRK" class="text-sm font-bold text-blue-700 whitespace-nowrap shrink-0">Rp 0</span>
                    </div>
                </div>

                <!-- Sub-Bagian 2C: Pengeluaran Cicilan Bulanan (Daftar Hutang / Pinjaman Berjalan) -->
                <div class="p-3 sm:p-4 bg-white/80 rounded-xl border border-rose-100 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 mb-3">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-start sm:items-center gap-1.5 leading-snug">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0 mt-1 sm:mt-0"></span>
                                <span id="headingCicilanUtangPR">C. Pengeluaran Cicilan Bulanan (Daftar Hutang / Pinjaman Berjalan)</span>
                            </h4>
                            <p class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">Cicilan pinjaman berjalan di bank/lembaga lain: [Plafon + (Plafon &times; Bunga &times; Tenor)] &divide; (Tenor &times; 12 Bulan)</p>
                        </div>
                        <button type="button" onclick="tambahUtang('', 0, 12, 1);" class="w-full sm:w-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:py-1 text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg shadow-2xs transition cursor-pointer shrink-0">
                            <svg class="w-3.5 h-3.5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            <span>Tambah Hutang</span>
                        </button>
                    </div>

                    <!-- Container List Utang Dinamis -->
                    <div id="containerUtangDinamis" class="space-y-2 mb-2.5">
                        <!-- Diisi oleh renderListUtang() -->
                    </div>

                    <!-- Subtotal Cicilan Bulanan Hutang -->
                    <div class="p-2.5 bg-rose-50/60 border border-rose-200/70 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-2 text-xs">
                        <span class="font-bold text-slate-600 text-[11px] uppercase tracking-wider">Subtotal Cicilan Bulanan Hutang:</span>
                        <span id="nomTotalCicilanUtangDinamis" class="font-bold text-rose-700 text-xs sm:text-sm whitespace-nowrap shrink-0">Rp 0</span>
                    </div>
                </div>

                <!-- Ringkasan Terpisah: Total Seluruh Pengeluaran -->
                <div class="p-3 sm:p-3.5 bg-white border border-rose-200/90 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 text-xs shadow-2xs">
                    <div class="min-w-0">
                        <span class="font-bold text-slate-700 text-[11px] uppercase tracking-wider block">Total Seluruh Pengeluaran:</span>
                        <span id="subtextTotalPengeluaranPR" class="text-[10px] text-slate-400 font-medium block mt-0.5 leading-snug">
                            * Akumulasi Subtotal Pengeluaran + Subtotal HPP (jika ada) + Subtotal Cicilan Bulanan Hutang
                        </span>
                    </div>
                    <span id="nomTotalPengeluaranBU" class="text-sm font-bold text-rose-700 whitespace-nowrap shrink-0">Rp 0</span>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- KOTAK 3: BELANJA / PEMBELIAN ASET (AKSEN HIJAU)          -->
        <!-- ======================================================== -->
        <div class="p-3.5 sm:p-6 bg-emerald-50/20 rounded-2xl border border-emerald-200/90 shadow-2xs hover:border-emerald-300 transition">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 mb-3.5 sm:mb-4 border-b border-emerald-100 gap-2.5">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center font-black text-xs shadow-xs shrink-0">
                        3
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-xs text-slate-800 uppercase tracking-wider flex items-center gap-2">
                            <span>ASET</span>
                        </h3>
                        <span class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">Rincian pembelian aset usaha, kendaraan, inventaris kantor/rumah, atau barang modal</span>
                    </div>
                </div>
                <button type="button" onclick="tambahAsetOnly('', 0);" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-bold text-emerald-700 bg-white hover:bg-emerald-50 border border-emerald-300 rounded-xl shadow-2xs transition cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>Tambah Aset</span>
                </button>
            </div>

            <!-- Container List Aset Dinamis -->
            <div id="containerAsetOnlyDinamis" class="space-y-2 mb-3">
                <!-- Diisi oleh renderListHpp() -->
            </div>

            <!-- Bar Ringkasan Total Aset Kotak 3 -->
            <div class="p-3 bg-white border border-emerald-200/90 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 text-xs shadow-2xs">
                <div class="min-w-0">
                    <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px] block">Total Pembelian Aset:</span>
                    <p class="text-[10px] text-slate-400 mt-0.5 leading-snug">* Pembelian aset dicatat sebagai belanja modal (Capex) dan tidak memotong Laba Kotor</p>
                </div>
                <span id="nomTotalAsetDinamis" class="text-sm font-bold text-emerald-700 whitespace-nowrap shrink-0">Rp 0</span>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- BANNER TOTAL: SISA PENGHASILAN BERSIH (SURPLUS / CASHFLOW)-->
        <!-- ======================================================== -->
        <div class="p-4 sm:p-5 bg-blue-700 bg-gradient-to-r from-blue-700 to-indigo-700 text-white rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-4 shadow-sm" style="background-color: #1d4ed8 !important; background-image: linear-gradient(135deg, #1d4ed8, #2563eb) !important; color: #ffffff !important;">
            <div class="flex items-start sm:items-center gap-3 min-w-0">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-blue-100">Sisa Penghasilan Bersih (Surplus / Net Cashflow)</div>
                    <div id="subtextBannerSurplusPR" class="text-xs sm:text-sm font-bold text-white leading-snug sm:truncate">
                        Pendapatan dikurangi Pengeluaran, HPP (opsional) &amp; Cicilan Utang Berjalan
                    </div>
                </div>
            </div>
            <div class="text-left sm:text-right pl-12 sm:pl-0 shrink-0">
                <span id="nettRK" class="text-lg sm:text-xl font-black text-white tracking-tight whitespace-nowrap block" style="color: #ffffff !important;">Rp 0</span>
            </div>
        </div>

        <!-- Hidden inputs untuk database dan kompatibilitas sistem -->
        <input type="hidden" name="pendapatan_rk" id="pendapatan_rk" value="<?= esc($nomPendapatanPR) ?>">
        <input type="hidden" name="detail_pendapatan_rk" id="detail_pendapatan_rk" value="<?= esc(!empty($listDetailPendapatanPR) ? json_encode($listDetailPendapatanPR) : '[]') ?>">
        <input type="hidden" name="hpp_persen_rk" id="hpp_persen_rk" value="<?= esc($persenHppPR) ?>">
        <input type="hidden" name="hpp_nominal_rk" id="nomHppRKInput" value="<?= esc($nomHppAwalPR) ?>">
        <input type="hidden" name="detail_hpp_rk" id="detail_hpp_rk" value="<?= esc(!empty($listDetailHppPR) ? json_encode($listDetailHppPR) : '[]') ?>">
        <input type="hidden" name="total_aset_hpp_rk" id="total_aset_hpp_rk" value="0">
        <input type="hidden" name="biaya_hidup_nominal_rk" id="biaya_hidup_nominal_rk" value="<?= esc($nomBebanOperasional) ?>">
        <input type="hidden" name="biaya_hidup_persen_rk" id="biaya_hidup_persen_rk" value="<?= esc($keuangan['biaya_hidup_persen_rk'] ?? 0) ?>">
        <input type="hidden" name="beban_lainnya_nominal_rk" id="beban_lainnya_nominal_rk" value="<?= esc($keuangan['beban_lainnya_nominal_rk'] ?? 0) ?>">
        <input type="hidden" name="detail_beban_lainnya_rk" id="detail_beban_lainnya_rk" value="<?= esc(!empty($listDetailBeban) ? json_encode($listDetailBeban) : '[]') ?>">
        <input type="hidden" name="beban_lainnya_persen_rk" id="beban_lainnya_persen_rk" value="<?= esc($keuangan['beban_lainnya_persen_rk'] ?? 0) ?>">
        <input type="hidden" name="detail_harta_json" id="detail_harta_json" value="<?= esc(!empty($rawDetailHarta) ? $rawDetailHarta : json_encode(['daftar_harta' => $listDetailHarta, 'daftar_utang' => $listDetailUtang])) ?>">
        <input type="hidden" name="detail_utang_json" id="detail_utang_json" value="<?= esc(!empty($listDetailUtang) ? json_encode($listDetailUtang) : '[]') ?>">
        <input type="hidden" name="dsc_rasio_rk" id="dsc_rasio_rk" value="0">
        <input type="hidden" name="rasio_dsc_dscr" id="rasio_dsc_dscr" value="0">
        <input type="hidden" name="piutang_aset" id="piutang_aset" value="<?= esc($piutangAsetPR) ?>">
        <input type="hidden" name="neraca_piutang_usaha" id="neraca_piutang_usaha" value="<?= esc($piutangAsetPR) ?>">
        <input type="hidden" name="total_baki_debet_slik" id="total_baki_debet_slik" value="<?= esc($totalOutstandingSlik) ?>">
        <input type="hidden" name="cicilan_slik_per_bulan" id="cicilan_slik_per_bulan" value="<?= esc($totalCicilanSlik) ?>">

        <span id="nomHppRK" class="hidden">Rp 0</span>
        <span id="nomBiayaHidupRK" class="hidden">Rp 0</span>
        <input type="hidden" name="ada_bukti_pendapatan_lain_rk" id="ada_bukti_pendapatan_lain_rk" value="<?= (int)($keuangan['ada_bukti_pendapatan_lain_rk'] ?? 0) ?>">
        <input type="hidden" name="pendapatan_lain_rk" id="pendapatan_lain_rk" value="<?= esc($keuangan['pendapatan_lain_rk'] ?? 0) ?>">
        <input type="hidden" name="bukti_pendapatan_lain_rk" id="bukti_pendapatan_lain_rk" value="">
        <input type="hidden" name="keterangan_pendapatan_lain_rk" id="keterangan_pendapatan_lain_rk" value="">
        <span id="labelTotalPendapatanLain" class="hidden">Rp 0</span>
        <span id="totalCashflowBersih" class="hidden">Rp 0</span>
        <span id="nomTotalPengeluaranPR" class="hidden">Rp 0</span>
        <span id="nomTotalPenghasilanPR" class="hidden">Rp 0</span>
        <span id="nomSurplusPR" class="hidden">Rp 0</span>
    </div>

    <script>
    window.TOTAL_BAKI_DEBET_SLIK = <?= (float)$totalOutstandingSlik ?>;
    window.OUTSTANDING_SLIK_DEFAULT = <?= (float)$totalOutstandingSlik ?>;
    window.CICILAN_SLIK_PER_BULAN = <?= (float)$totalCicilanSlik ?>;
    window.ANGSURAN_SLIK_DEFAULT = <?= (float)$totalCicilanSlik ?>;
    window.PIUTANG_ASET = <?= (float)$piutangAsetPR ?>;
    window.ESTIMASI_ANGSURAN_BARU = <?= (float)$estimasiAngsuranBaru ?>;
    window.TOTAL_AVG_KREDIT_REK = <?= (float)$totRekKreditPR ?>;
    window.TOTAL_AVG_PENDAPATAN_DIAKUI_REK = <?= (float)$totRekPendDiakuiPR ?>;
    window.TOTAL_AVG_DEBIT_REK = <?= (float)$totRekDebitPR ?>;
    window.TOTAL_BUKAN_PENDAPATAN_REK = <?= (float)$totRekBukanPendPR ?>;
    window.TOTAL_PERLU_VERIFIKASI_REK = <?= (float)$totRekPerluVerifPR ?>;
    window.IS_KARYAWAN_PERORANGAN = <?= $isKaryawanTab9 ? 'true' : 'false' ?>;
    window.GAJI_PAYROLL_TERDETEKSI = <?= (float)$gajiPayrollDeteksiPR ?>;
    window.daftarHpp = <?= !empty($listDetailHppPR) ? json_encode($listDetailHppPR) : '[]' ?>;
    window.daftarHarta = <?= !empty($listDetailHarta) ? json_encode($listDetailHarta) : '[]' ?>;
    window.daftarUtang = <?= !empty($listDetailUtang) ? json_encode($listDetailUtang) : '[]' ?>;
    if (typeof initDaftarUtang === 'function') {
        initDaftarUtang();
    }
    </script>
</div>
