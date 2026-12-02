<div id="tab-9" class="tab-panel bg-white rounded-2xl sm:rounded-3xl border border-slate-200/90 p-3.5 sm:p-8 shadow-xs">
    <!-- Section Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 pb-4 sm:pb-5 border-b border-slate-100 mb-5 sm:mb-6">
        <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0">
            <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xs shadow-xs shrink-0">
                9
            </div>
            <div class="min-w-0">
                <h3 class="text-xs sm:text-sm font-bold text-slate-800 tracking-wider uppercase leading-snug">ANALISA DATA KEUANGAN &amp; BEBAN USAHA (BADAN USAHA / PERUSAHAAN)</h3>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Perhitungan data keuangan operasional dari mutasi rekening koran perusahaan, beban usaha operasional, dan belanja aset</p>
            </div>
        </div>
        <div class="flex items-center gap-2 self-start sm:self-auto shrink-0">
            <span class="px-2.5 py-1 rounded-md text-[11px] font-bold text-blue-700 bg-blue-50 border border-blue-200 shadow-2xs whitespace-nowrap">
                Badan Usaha / PT / CV / UD
            </span>
        </div>
    </div>

    <?php
        // Cek akumulasi mutasi rekening koran memakai agregator resmi agar multi-PDF per rekening tidak dobel hitung
        $aggRekBU = \App\Models\KreditRekeningModel::hitungAgregatRekening($rekening ?? []);
        $totRekKreditBU = (float)($aggRekBU['total_avg_kredit_kotor'] ?? 0);
        $totRekDebitBU  = (float)($aggRekBU['total_avg_debit'] ?? 0);
        $totPriveBulananRekBU = (float)($aggRekBU['total_prive_bulanan'] ?? 0);
        $totPriveTahunanRekBU = (float)($aggRekBU['total_prive_tahunan'] ?? 0);
        $autoOmzetRekBU = ($totRekKreditBU > 0) ? $totRekKreditBU : 0;

        // Nominal awal murni dari database (default 0 / kosongan jika belum diisi)
        $nomPendapatanBU = (float)($keuangan['pendapatan_rk'] ?? 0);
        if ($nomPendapatanBU <= 0 && $autoOmzetRekBU > 0) {
            $nomPendapatanBU = $autoOmzetRekBU;
        }

        $persenHppBU = (float)($keuangan['hpp_persen_rk'] ?? 0);
        $nomHppAwalBU = (float)($keuangan['hpp_nominal_rk'] ?? 0);

        // 1. Data Rincian Pendapatan Dinamis (Default Kosongan)
        $rawDetailPendapatanBU = $keuangan['detail_pendapatan_rk'] ?? '';
        $listDetailPendapatanBU = [];
        if (!empty($rawDetailPendapatanBU) && $rawDetailPendapatanBU !== '[]') {
            $decP = json_decode($rawDetailPendapatanBU, true);
            if (is_array($decP) && count($decP) > 0) {
                $listDetailPendapatanBU = $decP;
            }
        }
        if (empty($listDetailPendapatanBU) && $nomPendapatanBU > 0) {
            $listDetailPendapatanBU = [
                ['nama' => '', 'nominal' => $nomPendapatanBU]
            ];
        }

        // 2. Data Rincian HPP & Belanja Aset Dinamis (Default Kosongan)
        $rawDetailHppBU = $keuangan['detail_hpp_rk'] ?? '';
        $listDetailHppBU = [];
        if (!empty($rawDetailHppBU) && $rawDetailHppBU !== '[]') {
            $decHpp = json_decode($rawDetailHppBU, true);
            if (is_array($decHpp) && count($decHpp) > 0) {
                $listDetailHppBU = $decHpp;
            }
        }
        if (empty($listDetailHppBU) && $nomHppAwalBU > 0) {
            $listDetailHppBU = [
                ['nama' => '', 'kategori' => 'hpp', 'nominal' => $nomHppAwalBU]
            ];
        }

        // 3. Data Rincian Pengeluaran Biasa Dinamis (Default Kosongan)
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
                    ['nama' => 'Beban Operasional Pokok', 'nominal' => $nomBebanOperasional],
                    ['nama' => 'Beban Usaha Lainnya', 'nominal' => $nomBebanLama]
                ];
            } elseif ($nomBebanOperasional > 0) {
                $listDetailBeban = [
                    ['nama' => 'Beban Operasional Pokok', 'nominal' => $nomBebanOperasional]
                ];
            } elseif ($nomBebanLama > 0) {
                $listDetailBeban = [
                    ['nama' => 'Beban Usaha & Operasional', 'nominal' => $nomBebanLama]
                ];
            }
        }

        // 4. Komponen SLIK & Fasilitas Kredit Berjalan (Rumus Resmi Komite Kredit)
        // Poin 1: Untuk Badan Usaha, fasilitas atas nama pengurus dikecualikan dari U0, C, B & daftar utang
        $subjekKetMap = [];
        $rawDaftarSlikSub = $kredit['daftar_permohonan_slik'] ?? '';
        if (!empty($rawDaftarSlikSub)) {
            $decSubList = json_decode($rawDaftarSlikSub, true);
            if (is_array($decSubList)) {
                foreach ($decSubList as $iSub => $subItem) {
                    $sIdxKey = (int)($subItem['index'] ?? $iSub);
                    $subjekKetMap[$sIdxKey] = strtolower(trim((string)($subItem['keterkaitan'] ?? '')));
                }
            }
        }
        $totalOutstandingSlik = 0;
        $totalCicilanSlik = 0;
        $listSlikAutoUtang = [];
        if (!empty($slik) && is_array($slik)) {
            foreach ($slik as $s) {
                $sIdxRow = isset($s['subjek_index']) && $s['subjek_index'] !== '' ? (int)$s['subjek_index'] : null;
                if ($sIdxRow !== null) {
                    $ketRow = $subjekKetMap[$sIdxRow] ?? '';
                    $isNonEntity = ($ketRow !== '' && preg_match('/pasangan|penjamin|pengurus|direk|komisaris|pemegang\s+saham|pemilik\s+agunan|suami|istri/i', $ketRow) && !preg_match('/pemohon|badan usaha|perusahaan|\bpt\b|\bcv\b/i', $ketRow));
                    if ($isNonEntity || ($sIdxRow > 0 && $ketRow === '')) {
                        continue;
                    }
                }
                $out = (float)($s['outstanding'] ?? ($s['baki_debet'] ?? 0));
                $pl  = (float)($s['plafon'] ?? 0);
                $pAcuan = $pl > 0 ? $pl : $out;
                $angs = (float)($s['angsuran'] ?? ($s['angsuran_bulanan'] ?? 0));
                
                $jwBln = 12;
                if (preg_match('/([0-9]+)/', (string)($s['jangka_waktu'] ?? ''), $jwm)) {
                    $jwBln = (int)$jwm[1];
                }
                if ($jwBln <= 0) $jwBln = 12;

                $bPct = 11;
                if (preg_match('/([0-9]+([.,][0-9]+)?)/', (string)($s['suku_bunga'] ?? ''), $bm)) {
                    $parsedRate = (float)str_replace(',', '.', $bm[1]);
                    if ($parsedRate > 0) $bPct = $parsedRate;
                }

                // Rumus resmi komite kredit dipakai hanya sebagai fallback bila angsuran SLIK dari DB belum terisi
                if ($angs <= 0 && $pAcuan > 0) {
                    $angs = (int)round(($pAcuan + ($pAcuan * ($bPct / 100) * ($jwBln / 12))) / $jwBln);
                }

                $totalOutstandingSlik += $out;
                $totalCicilanSlik += $angs;

                if ($pAcuan > 0 || $out > 0) {
                    $listSlikAutoUtang[] = [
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

        // 5. Data Daftar Hutang Dinamis: gabungkan SLIK OJK aktif (non-pengurus) + utang manual tersimpan
        $rawDetailUtang = $keuangan['detail_utang_json'] ?? '';
        $listUtangManual = [];
        if (!empty($rawDetailUtang) && $rawDetailUtang !== '[]') {
            $decU = json_decode($rawDetailUtang, true);
            if (is_array($decU) && count($decU) > 0) {
                foreach ($decU as $uItem) {
                    if (empty($uItem['is_slik'])) {
                        $listUtangManual[] = $uItem;
                    }
                }
            }
        }
        $listDetailUtang = array_merge($listSlikAutoUtang, $listUtangManual);

        // Auto-sync HPP dari Mutasi Debit Rekening Koran bila belum ada item HPP yang terisi (> 0)
        $totalBebanAwalBU = 0;
        foreach ($listDetailBeban as $b) {
            $totalBebanAwalBU += (float)($b['nominal'] ?? 0);
        }
        $totalCicilanUtangAwalBU = 0;
        foreach ($listDetailUtang as $u) {
            $totalCicilanUtangAwalBU += (float)($u['cicilan_bulanan'] ?? ($u['angsuran'] ?? 0));
        }
        $hasHppItemPositifBU = false;
        foreach ($listDetailHppBU as $itH) {
            if (strtolower((string)($itH['kategori'] ?? 'hpp')) !== 'aset' && (float)($itH['nominal'] ?? 0) > 0) {
                $hasHppItemPositifBU = true;
                break;
            }
        }
        if (!$hasHppItemPositifBU && $nomHppAwalBU <= 0 && $totRekDebitBU > 0) {
            $autoHppRekBU = max(0, $totRekDebitBU - $totalBebanAwalBU - $totalCicilanUtangAwalBU);
            if ($autoHppRekBU > 0) {
                $nomHppAwalBU = $autoHppRekBU;
                $persenHppBU = ($nomPendapatanBU > 0) ? round(($nomHppAwalBU / $nomPendapatanBU) * 100, 1) : 0;
                array_unshift($listDetailHppBU, [
                    'nama'       => 'Estimasi HPP (Mutasi Debit Rekening Koran)',
                    'kategori'   => 'hpp',
                    'nominal'    => $nomHppAwalBU,
                    '_syncedRek' => true,
                ]);
            }
        }

        // Ekstraksi nilai Piutang & Total Pembelian Aset dari Kotak 3
        $piutangAsetBU = 0;
        $totalAsetAwalBU = 0;
        if (!empty($listDetailHppBU)) {
            foreach ($listDetailHppBU as $it) {
                if (strtolower((string)($it['kategori'] ?? 'hpp')) === 'aset') {
                    $nomIt = (float)($it['nominal'] ?? 0);
                    $totalAsetAwalBU += $nomIt;
                    $nmAset = strtolower($it['nama'] ?? '');
                    if (strpos($nmAset, 'piutang') !== false || strpos($nmAset, 'tagihan') !== false || strpos($nmAset, 'invoice') !== false) {
                        $piutangAsetBU += $nomIt;
                    }
                }
            }
        }
        if ($piutangAsetBU <= 0 && !empty($keuangan['neraca_piutang_usaha'])) {
            $piutangAsetBU = (float)$keuangan['neraca_piutang_usaha'];
        }

        // Estimasi Angsuran Kredit Baru yang Diajukan
        $plafonBaru = (float)($kredit['plafon_pengajuan'] ?? 100000000);
        $tenorBulanBaru = (int)($kredit['tenor_bulan'] ?? 12);
        if ($tenorBulanBaru <= 0) $tenorBulanBaru = 12;
        $bungaTahunPersenBU = (float)($kredit['bunga_per_tahun'] ?? 0);
        $bungaBulanPersen = ($bungaTahunPersenBU > 0) ? ($bungaTahunPersenBU / 12) : (float)($kredit['bunga_per_bulan'] ?? 1.25);
        $metodeBungaBU = strtoupper($kredit['perhitungan_bunga'] ?? 'ANUITAS');
        $skemaBayarBU = strtolower(($kredit['skema_pembayaran'] ?? '') . ' ' . ($kredit['skema_kredit'] ?? ''));
        $rateBlnBU = $bungaBulanPersen / 100;
        if (strpos($skemaBayarBU, 'balloon') !== false) {
            $estimasiAngsuranBaru = ($plafonBaru > 0) ? ($plafonBaru * $rateBlnBU) : 0;
        } elseif ($metodeBungaBU === 'ANUITAS' && $plafonBaru > 0 && $tenorBulanBaru > 0) {
            $estimasiAngsuranBaru = ($rateBlnBU > 0)
                ? ($plafonBaru * ($rateBlnBU / (1 - pow(1 + $rateBlnBU, -$tenorBulanBaru))))
                : ($plafonBaru / $tenorBulanBaru);
        } else {
            $angsuranPokokBaru = ($plafonBaru > 0) ? ($plafonBaru / $tenorBulanBaru) : 0;
            $angsuranBungaBaru = ($plafonBaru > 0) ? ($plafonBaru * $rateBlnBU) : 0;
            $estimasiAngsuranBaru = $angsuranPokokBaru + $angsuranBungaBaru;
        }
    ?>

    <!-- Layout 3 Kotak Data Keuangan Badan Usaha (1: Pendapatan [Biru], 2: Pengeluaran [Merah], 3: Aset [Hijau]) -->
    <div class="space-y-4 sm:space-y-6">
        
        <!-- ======================================================== -->
        <!-- KOTAK 1: PENDAPATAN / OMSET USAHA (AKSEN BIRU DIKIT)     -->
        <!-- ======================================================== -->
        <div class="p-3.5 sm:p-6 bg-blue-50/25 rounded-2xl border border-blue-200/90 shadow-2xs hover:border-blue-300 transition">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 mb-3.5 sm:mb-4 border-b border-blue-100 gap-2.5">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center font-black text-xs shadow-xs shrink-0">
                        1
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-xs text-slate-800 uppercase tracking-wider flex flex-wrap items-center gap-1.5">
                            <span>PENDAPATAN / OMSET USAHA BULANAN</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-blue-100 text-blue-700 rounded-full whitespace-nowrap">Pemasukan</span>
                        </h3>
                        <span class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">Rincian sumber pendapatan operasional perusahaan yang dinamis</span>
                    </div>
                </div>
                <button type="button" onclick="tambahPendapatan('', 0);" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-bold text-blue-700 bg-white hover:bg-blue-50 border border-blue-300 rounded-xl shadow-2xs transition cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>Tambah Pendapatan</span>
                </button>
            </div>

            <!-- Container List Rincian Pendapatan Dinamis -->
            <div id="containerPendapatanDinamis" class="space-y-2 mb-3">
                <!-- Diisi oleh renderListPendapatan() -->
            </div>

            <!-- Bar Ringkasan Total Pendapatan Bulanan -->
            <div class="p-3 bg-white border border-blue-200/90 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3 text-xs shadow-2xs">
                <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Total Pendapatan / Omset Bulanan:</span>
                <span id="nomTotalPendapatanDinamis" class="text-sm font-black text-blue-700 whitespace-nowrap shrink-0">Rp <?= number_format($nomPendapatanBU, 0, ',', '.') ?></span>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- KOTAK 2: PENGELUARAN USAHA (MERAH)                      -->
        <!-- ======================================================== -->
        <div class="p-3.5 sm:p-6 bg-rose-50/20 rounded-2xl border border-rose-200/90 shadow-2xs hover:border-rose-300 transition">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 mb-3.5 sm:mb-4 border-b border-rose-100 gap-2">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-rose-600 text-white flex items-center justify-center font-black text-xs shadow-xs shrink-0">
                        2
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-xs text-slate-800 uppercase tracking-wider flex flex-wrap items-center gap-1.5">
                            <span>PENGELUARAN USAHA</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-rose-100 text-rose-700 rounded-full whitespace-nowrap">Pengeluaran</span>
                        </h3>
                        <span class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">Rincian pengeluaran operasional rutin dan modal bahan/kulakan (HPP) yang dinamis</span>
                    </div>
                </div>
            </div>

            <div class="space-y-4 sm:space-y-5">
                <!-- Sub-Bagian 2A: Pengeluaran (Beban Operasional & Administrasi) - DI ATAS -->
                <div class="p-3 sm:p-4 bg-white/80 rounded-xl border border-rose-100 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 mb-3">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-start sm:items-center gap-1.5 leading-snug">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0 mt-1 sm:mt-0"></span>
                                <span>A. Pengeluaran (Beban Operasional &amp; Administrasi)</span>
                            </h4>
                            <p class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">Gaji karyawan tetap, sewa kantor/gudang, listrik &amp; utilitas, logistik, operasional rutin, dll</p>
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

                <!-- Sub-Bagian 2B: Pengeluaran HPP (Bahan Baku / Modal Kulakan) - DI BAWAH -->
                <div class="p-3 sm:p-4 bg-white/80 rounded-xl border border-rose-100 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 mb-3">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-start sm:items-center gap-1.5 leading-snug">
                                <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0 mt-1 sm:mt-0"></span>
                                <span>B. Pengeluaran HPP (Bahan Baku / Modal Kulakan)</span>
                            </h4>
                            <p class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">Biaya pokok barang dagang, pembelian stok bahan, atau modal produksi</p>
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
                            <span id="nomTotalHppDinamis" class="font-bold text-rose-700 text-xs sm:text-sm whitespace-nowrap">Rp <?= number_format($nomHppAwalBU, 0, ',', '.') ?></span>
                            <span id="badgePersenHpp" class="text-[11px] text-slate-500 font-medium whitespace-nowrap">(<?= esc($persenHppBU) ?>% dari Omzet)</span>
                        </div>
                    </div>

                    <!-- Laba Kotor Usaha (Gross Profit): Tepat di bawah Subtotal HPP -->
                    <div class="p-3 bg-blue-50/70 border border-blue-200/80 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 text-xs shadow-2xs mt-2.5">
                        <div class="min-w-0">
                            <span class="font-bold text-blue-900 text-[11px] uppercase tracking-wider block">Laba Kotor Usaha (Gross Profit):</span>
                            <span class="text-[10px] text-blue-600 font-medium block mt-0.5 leading-snug">* Total Pendapatan / Omset dikurangi Subtotal HPP</span>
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
                                <span>C. Pengeluaran Cicilan Bulanan (Daftar Hutang / Pinjaman Berjalan)</span>
                            </h4>
                            <p class="text-[10px] text-slate-400 mt-0.5 leading-relaxed">Cicilan pinjaman berjalan perusahaan/badan usaha di bank/lembaga lain: [Plafon + (Plafon &times; Bunga &times; Tenor)] &divide; (Tenor &times; 12 Bulan)</p>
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
                        <span class="text-[10px] text-slate-400 font-medium block mt-0.5 leading-snug">* Akumulasi Subtotal Beban Pengeluaran + Subtotal HPP + Subtotal Cicilan Bulanan Hutang</span>
                    </div>
                    <span id="nomTotalPengeluaranBU" class="text-sm font-bold text-rose-700 whitespace-nowrap shrink-0">Rp 0</span>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- KOTAK 3: BELANJA / PEMBELIAN ASET USAHA (AKSEN HIJAU)    -->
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
                        <span class="text-[11px] text-slate-400 font-medium block mt-0.5 leading-snug">Rincian pembelian aset tetap, mesin produksi, kendaraan, atau peralatan kantor</span>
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

            <?php
                $detailHartaArrBU = !empty($keuangan['detail_harta_json']) ? json_decode($keuangan['detail_harta_json'], true) : [];
                $asetSudahDimilikiBU = !empty($keuangan['aset_sudah_dimiliki']) || !empty($detailHartaArrBU['aset_sudah_dimiliki']);
                $priveBulananBU = (float)($keuangan['input_prive_dividen'] ?? 0);
            ?>
            <div class="mt-3 pt-3 border-t border-emerald-100 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                <label class="flex items-start gap-2.5 p-2.5 bg-white border border-emerald-200/80 rounded-xl cursor-pointer">
                    <input type="checkbox" name="aset_sudah_dimiliki" id="aset_sudah_dimiliki" value="1" <?= $asetSudahDimilikiBU ? 'checked' : '' ?> onchange="if(typeof window.sinkronkanLaporanKeuangan==='function') window.sinkronkanLaporanKeuangan();" class="mt-0.5 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                    <span class="min-w-0">
                        <span class="font-bold text-slate-700 block">Aset sudah dimiliki sebelum periode</span>
                        <span class="text-[10px] text-slate-400 block">Jika dicentang, nilai aset masuk ke Modal Disetor dan tidak mengurangi Arus Kas Investasi</span>
                    </span>
                </label>
                <div class="p-2.5 bg-white border border-slate-200 rounded-xl">
                    <label for="input_prive_dividen" class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">Prive / Penarikan Pemilik Bulanan (Rp)</label>
                    <input type="text" name="input_prive_dividen" id="input_prive_dividen" value="<?= $priveBulananBU > 0 ? number_format($priveBulananBU, 0, ',', '.') : '0' ?>" oninput="if(typeof formatRupiahInput==='function') formatRupiahInput(this); if(typeof window.sinkronkanLaporanKeuangan==='function') window.sinkronkanLaporanKeuangan();" class="w-full text-xs font-bold text-slate-800 border border-slate-200 rounded-lg px-2.5 py-1.5 bg-slate-50 focus:bg-white focus:border-blue-500 focus:outline-none">
                    <span class="text-[10px] text-slate-400 block mt-0.5">Terpisah dari beban operasional; mengurangi Kas Pendanaan &amp; Laba Ditahan</span>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- BANNER TOTAL: LABA OPERASIONAL USAHA (EBITDA)            -->
        <!-- ======================================================== -->
        <div class="p-4 sm:p-5 bg-blue-700 bg-gradient-to-r from-blue-700 to-indigo-700 text-white rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-4 shadow-sm" style="background-color: #1d4ed8 !important; background-image: linear-gradient(135deg, #1d4ed8, #2563eb) !important; color: #ffffff !important;">
            <div class="flex items-start sm:items-center gap-3 min-w-0">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-blue-100">Laba Operasional Usaha (EBITDA)</div>
                    <div class="text-xs sm:text-sm font-bold text-white leading-snug sm:truncate">Pendapatan dikurangi HPP, Beban &amp; Cicilan Utang Berjalan</div>
                </div>
            </div>
            <div class="text-left sm:text-right pl-12 sm:pl-0 shrink-0">
                <span id="nettRK" class="text-lg sm:text-xl font-black text-white tracking-tight whitespace-nowrap block" style="color: #ffffff !important;">Rp 0</span>
            </div>
        </div>

        <!-- Hidden inputs untuk database dan kompatibilitas sistem -->
        <input type="hidden" name="pendapatan_rk" id="pendapatan_rk" value="<?= esc($nomPendapatanBU) ?>">
        <input type="hidden" name="detail_pendapatan_rk" id="detail_pendapatan_rk" value="<?= esc(!empty($listDetailPendapatanBU) ? json_encode($listDetailPendapatanBU) : '[]') ?>">
        <input type="hidden" name="hpp_persen_rk" id="hpp_persen_rk" value="<?= esc($persenHppBU) ?>">
        <input type="hidden" name="hpp_nominal_rk" id="nomHppRKInput" value="<?= esc($nomHppAwalBU) ?>">
        <input type="hidden" name="detail_hpp_rk" id="detail_hpp_rk" value="<?= esc(!empty($listDetailHppBU) ? json_encode($listDetailHppBU) : '[]') ?>">
        <input type="hidden" name="total_aset_hpp_rk" id="total_aset_hpp_rk" value="<?= esc($totalAsetAwalBU) ?>">
        <input type="hidden" name="biaya_hidup_nominal_rk" id="biaya_hidup_nominal_rk" value="<?= esc($nomBebanOperasional) ?>">
        <input type="hidden" name="biaya_hidup_persen_rk" id="biaya_hidup_persen_rk" value="<?= esc($keuangan['biaya_hidup_persen_rk'] ?? 0) ?>">
        <input type="hidden" name="beban_lainnya_nominal_rk" id="beban_lainnya_nominal_rk" value="<?= esc($keuangan['beban_lainnya_nominal_rk'] ?? 0) ?>">
        <input type="hidden" name="detail_beban_lainnya_rk" id="detail_beban_lainnya_rk" value="<?= esc(!empty($listDetailBeban) ? json_encode($listDetailBeban) : '[]') ?>">
        <input type="hidden" name="beban_lainnya_persen_rk" id="beban_lainnya_persen_rk" value="<?= esc($keuangan['beban_lainnya_persen_rk'] ?? 0) ?>">
        <input type="hidden" name="detail_utang_json" id="detail_utang_json" value="<?= esc(!empty($listDetailUtang) ? json_encode($listDetailUtang) : '[]') ?>">
        <input type="hidden" name="dsc_rasio_rk" id="dsc_rasio_rk" value="0">
        <input type="hidden" name="rasio_dsc_dscr" id="rasio_dsc_dscr" value="0">
        <input type="hidden" name="piutang_aset" id="piutang_aset" value="<?= esc($piutangAsetBU) ?>">
        <input type="hidden" name="neraca_piutang_usaha" id="neraca_piutang_usaha" value="<?= esc($piutangAsetBU) ?>">
        <input type="hidden" name="total_baki_debet_slik" id="total_baki_debet_slik" value="<?= esc($totalOutstandingSlik) ?>">
        <input type="hidden" name="cicilan_slik_per_bulan" id="cicilan_slik_per_bulan" value="<?= esc($totalCicilanSlik) ?>">

        <span id="nomHppRK" class="hidden">Rp 0</span>
        <span id="nomBiayaHidupRK" class="hidden">Rp 0</span>
        <input type="hidden" name="ada_bukti_pendapatan_lain_rk" id="ada_bukti_pendapatan_lain_rk" value="0">
        <input type="hidden" name="pendapatan_lain_rk" id="pendapatan_lain_rk" value="0">
        <input type="hidden" name="bukti_pendapatan_lain_rk" id="bukti_pendapatan_lain_rk" value="">
        <input type="hidden" name="keterangan_pendapatan_lain_rk" id="keterangan_pendapatan_lain_rk" value="">
        <span id="labelTotalPendapatanLain" class="hidden">Rp 0</span>
        <span id="totalCashflowBersih" class="hidden">Rp 0</span>
    </div>

    <script>
    window.TOTAL_BAKI_DEBET_SLIK = <?= (float)$totalOutstandingSlik ?>;
    window.OUTSTANDING_SLIK_DEFAULT = <?= (float)$totalOutstandingSlik ?>;
    window.CICILAN_SLIK_PER_BULAN = <?= (float)$totalCicilanSlik ?>;
    window.ANGSURAN_SLIK_DEFAULT = <?= (float)$totalCicilanSlik ?>;
    window.PIUTANG_ASET = <?= (float)$piutangAsetBU ?>;
    window.ESTIMASI_ANGSURAN_BARU = <?= (float)$estimasiAngsuranBaru ?>;
    window.TOTAL_AVG_KREDIT_REK = <?= (float)$totRekKreditBU ?>;
    window.TOTAL_AVG_DEBIT_REK = <?= (float)$totRekDebitBU ?>;
    window.TOTAL_PRIVE_BULANAN_REK = <?= (float)$totPriveBulananRekBU ?>;
    window.TOTAL_PRIVE_TAHUNAN_REK = <?= (float)$totPriveTahunanRekBU ?>;
    window.daftarHpp = <?= !empty($listDetailHppBU) ? json_encode($listDetailHppBU, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '[]' ?>;
    window.daftarUtang = <?= !empty($listDetailUtang) ? json_encode($listDetailUtang, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '[]' ?>;
    if (typeof initDaftarUtang === 'function') {
        initDaftarUtang();
    }
    </script>
</div>
