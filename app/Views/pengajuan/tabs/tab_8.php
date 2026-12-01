<?php
$isBuTab8 = (!empty($view_folder) && $view_folder === 'badan_usaha');
?>
<div id="tab-8" class="tab-panel bg-white rounded-3xl border border-slate-200/90 p-6 sm:p-8 shadow-xs">
    <!-- Section Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-slate-100 mb-6">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xs shadow-xs">
                <?= (!empty($view_folder) && $view_folder === 'badan_usaha') ? '7' : '8' ?>
            </div>
            <div>
                <h3 class="text-xs sm:text-sm font-bold text-slate-800 tracking-wider uppercase">REKAPITULASI MUTASI REKENING KORAN</h3>
                <p class="text-[11px] text-slate-500">Pencatatan arus kas masuk (kredit) dan keluar (debit) untuk pembuktian mutasi rekening bank riil</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <!-- Hidden Direct File Input untuk upload langsung tanpa modal pop-up -->
            <input type="file" id="inputOcrRekeningDirect" accept=".pdf,image/png,image/jpeg,image/jpg,image/webp" class="hidden" onchange="handleOcrDirectUpload(this)">
            
            <button type="button" onclick="document.getElementById('inputOcrRekeningDirect').click()" id="btnUploadRekeningDirect" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-700 hover:bg-blue-800 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer" title="Unggah PDF e-Statement atau foto rekening koran untuk ekstraksi otomatis">
                <svg class="w-4 h-4 text-blue-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                <span>Upload Rekening Koran (PDF / Foto)</span>
            </button>
        </div>
    </div>

    <!-- Inline Loading / Progress Bar saat Ekstraksi AI Berjalan (Tanpa Modal Popup) -->
    <div id="ocrInlineProgressContainer" class="hidden mb-6 p-4 rounded-2xl bg-blue-50/70 border border-blue-200 transition animate-in fade-in">
        <div class="flex items-center justify-between mb-2.5">
            <div class="flex items-center gap-2.5">
                <div class="w-7 h-7 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                </div>
                <div>
                    <span class="text-xs font-bold text-slate-800 block" id="ocrInlineTitle">Membaca berkas rekening koran...</span>
                    <span class="text-[11px] text-slate-500 block" id="ocrInlineSub">AI sedang menganalisis mutasi transaksi, saldo, dan informasi rekening...</span>
                </div>
            </div>
            <span class="text-xs font-black text-blue-700 font-mono" id="ocrInlinePercent">0%</span>
        </div>
        <div class="w-full bg-blue-200/60 rounded-full h-2.5 overflow-hidden">
            <div id="ocrInlineProgressBar" class="bg-blue-600 h-2.5 rounded-full transition-all duration-300" style="width: 10%"></div>
        </div>
    </div>

    <!-- Tabel Data Rekening Koran (Read-Only Hasil Import AI) -->
    <div class="overflow-x-auto rounded-2xl border border-slate-200/90 shadow-2xs bg-white">
        <table class="w-full text-left border-collapse min-w-[980px]">
            <thead>
                <tr class="bg-slate-50/90 border-b border-slate-200 text-[10px] font-bold text-slate-600 uppercase tracking-wider">
                    <th class="py-3 px-3 text-center w-10">No</th>
                    <th class="py-3 px-3">Nama Bank</th>
                    <th class="py-3 px-3">Periode Mutasi</th>
                    <th class="py-3 px-3">No. Rekening</th>
                    <th class="py-3 px-3">Atas Nama</th>
                    <th class="py-3 px-3 text-right">Saldo Awal</th>
                    <th class="py-3 px-3 text-right text-blue-700">Mutasi Kredit</th>
                    <th class="py-3 px-3 text-right">Mutasi Debit</th>
                    <th class="py-3 px-3 text-center">Bln</th>
                    <th class="py-3 px-3 text-right text-blue-700 bg-blue-50/40"><?= $isBuTab8 ? 'Rata² Kredit / Bln' : 'Pendapatan Diakui / Bln' ?></th>
                    <th class="py-3 px-3 text-center w-52">Aksi</th>
                </tr>
            </thead>
            <tbody id="containerRekening" class="divide-y divide-slate-100 text-xs">
                <?php if (empty($rekening)): ?>
                    <tr id="emptyRowRekening">
                        <td colspan="11" class="py-10 px-4 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center gap-2">
                                <svg class="w-8 h-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <p class="text-xs font-medium text-slate-500">Belum ada data rekening koran yang diunggah.</p>
                                <p class="text-[11px] text-slate-400">Klik tombol <strong class="text-blue-700">Upload Rekening Koran</strong> di atas untuk memproses berkas mutasi bank langsung.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rekening as $idx => $r): ?>
                        <?php
                            $saVal = (float)($r['saldo_awal'] ?? 0);
                            $krVal = (float)($r['total_mutasi_kredit'] ?? 0);
                            $dbVal = (float)($r['total_mutasi_debit'] ?? 0);
                            $blnVal = max(1, (int)($r['jumlah_bulan'] ?? 1));
                            $avgVal = (float)($r['rata_rata_kredit'] ?? round($krVal / $blnVal));
                            $saldoAkhirVal = (float)($r['saldo_akhir'] ?? ($saVal + $krVal - $dbVal));
                            $rawJson = $r['transaksi_json'] ?? ($r['raw_json'] ?? '[]');
                            $hasClassifiedRow = isset($r['pendapatan_diakui']) && $r['pendapatan_diakui'] !== '' && $r['pendapatan_diakui'] !== null;
                            $pendDiakuiVal = $hasClassifiedRow ? (float)$r['pendapatan_diakui'] : $krVal;
                            $bukanPendVal  = (float)($r['bukan_pendapatan'] ?? 0);
                            $perluVerifVal = (float)($r['perlu_verifikasi'] ?? 0);
                            $avgDiakuiVal  = round($pendDiakuiVal / $blnVal);
                            $rekIdVal = $r['rekening_id'] ?? ($r['id'] ?? '');

                            // 1. Coba ambil dari file_rekening baris
                            $rowFileRekening = !empty($r['file_rekening']) ? $r['file_rekening'] : ($kredit['berkas_rekening_koran'] ?? '');

                            // 2. Jika kosong, telusuri dokumen terunggah di Tab 5 khusus berkas Rekening Koran / Mutasi
                            if (empty($rowFileRekening) && !empty($dokumen) && is_array($dokumen)) {
                                foreach ($dokumen as $doc) {
                                    $kat = strtolower($doc['kategori_dokumen'] ?? '');
                                    $namaF = strtolower($doc['nama_file_asli'] ?? '');
                                    $pathF = $doc['path_file'] ?? ($doc['file_path'] ?? '');
                                    if (!empty($pathF) && (strpos($kat, 'rekening') !== false || strpos($namaF, 'rekening') !== false || strpos($namaF, 'mutasi') !== false || strpos($namaF, 'koran') !== false)) {
                                        $rowFileRekening = $pathF;
                                        break;
                                    }
                                }
                            }

                            $streamQs = http_build_query(array_filter([
                                'file'        => $rowFileRekening,
                                'kredit_id'   => $kredit['kredit_id'] ?? '',
                                'rekening_id' => $rekIdVal,
                            ], static fn($v) => $v !== '' && $v !== null));
                            if (!empty($rowFileRekening) && strpos($rowFileRekening, 'http') === 0) {
                                $rowFileUrl = $rowFileRekening;
                            } else {
                                $rowFileUrl = base_url('pengajuan/stream-berkas?' . $streamQs);
                            }
                        ?>
                        <tr class="rekening-item hover:bg-slate-50/80 transition" data-rek-index="<?= $idx ?>" data-rek-id="<?= esc($rekIdVal) ?>">
                            <td class="py-3 px-3 text-center font-bold text-slate-400 rek-no"><?= $idx + 1 ?></td>
                            <td class="py-3 px-3 font-bold text-slate-800 whitespace-nowrap">
                                <?= esc(!empty($r['nama_bank']) ? $r['nama_bank'] : '-') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][nama_bank]" value="<?= esc($r['nama_bank'] ?? '') ?>" class="rek-bank">
                            </td>
                            <td class="py-3 px-3 font-medium text-slate-700 whitespace-nowrap">
                                <?= esc(!empty($r['periode']) ? $r['periode'] : '-') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][periode]" value="<?= esc($r['periode'] ?? '') ?>" class="rek-periode">
                            </td>
                            <td class="py-3 px-3 font-mono text-slate-700 whitespace-nowrap">
                                <?= esc(!empty($r['nomor_rekening']) ? $r['nomor_rekening'] : '-') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][nomor_rekening]" value="<?= esc($r['nomor_rekening'] ?? '') ?>" class="rek-norek">
                            </td>
                            <td class="py-3 px-3 font-semibold text-slate-800">
                                <?= esc(!empty($r['atas_nama']) ? $r['atas_nama'] : '-') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][atas_nama]" value="<?= esc($r['atas_nama'] ?? '') ?>" class="rek-nama">
                            </td>
                            <td class="py-3 px-3 text-right font-bold text-emerald-700 whitespace-nowrap">
                                Rp <?= number_format($saVal, 0, ',', '.') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][saldo_awal]" value="<?= number_format($saVal, 0, ',', '.') ?>" class="rek-saldo-awal">
                            </td>
                            <td class="py-3 px-3 text-right font-bold text-blue-700 whitespace-nowrap">
                                Rp <?= number_format($krVal, 0, ',', '.') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][total_mutasi_kredit]" value="<?= number_format($krVal, 0, ',', '.') ?>" class="rek-kredit">
                            </td>
                            <td class="py-3 px-3 text-right font-semibold text-slate-700 whitespace-nowrap">
                                Rp <?= number_format($dbVal, 0, ',', '.') ?>
                                <input type="hidden" name="rekening[<?= $idx ?>][total_mutasi_debit]" value="<?= number_format($dbVal, 0, ',', '.') ?>" class="rek-debit">
                            </td>
                            <td class="py-3 px-3 text-center font-semibold text-slate-700 whitespace-nowrap">
                                <?= $blnVal ?> Bln
                                <input type="hidden" name="rekening[<?= $idx ?>][jumlah_bulan]" value="<?= $blnVal ?>" class="rek-bulan">
                                <input type="hidden" name="rekening[<?= $idx ?>][saldo_akhir]" value="<?= number_format($saldoAkhirVal, 0, ',', '.') ?>" class="rek-saldo-akhir">
                                <input type="hidden" name="rekening[<?= $idx ?>][pendapatan_diakui]" value="<?= (int)round($pendDiakuiVal) ?>" class="rek-pendapatan-diakui" data-classified="<?= $hasClassifiedRow ? '1' : '0' ?>">
                                <input type="hidden" name="rekening[<?= $idx ?>][bukan_pendapatan]" value="<?= (int)round($bukanPendVal) ?>" class="rek-bukan-pendapatan">
                                <input type="hidden" name="rekening[<?= $idx ?>][perlu_verifikasi]" value="<?= (int)round($perluVerifVal) ?>" class="rek-perlu-verifikasi">
                                <input type="hidden" name="rekening[<?= $idx ?>][transaksi_json]" value="<?= esc(is_string($rawJson) ? $rawJson : json_encode($rawJson)) ?>" class="rek-transaksi-json">
                            </td>
                            <td class="py-3 px-3 text-right font-extrabold text-blue-800 bg-blue-50/30 whitespace-nowrap rek-avg-kredit">
                                <div class="rek-avg-val">Rp <?= number_format($isBuTab8 ? $avgVal : $avgDiakuiVal, 0, ',', '.') ?></div>
                                <?php if (!$isBuTab8): ?>
                                    <div class="rek-klasifikasi-badge mt-0.5 text-[10px] font-semibold">
                                        <?php if ($perluVerifVal > 0): ?>
                                            <span class="inline-block px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-200">Perlu Cek: Rp <?= number_format($perluVerifVal, 0, ',', '.') ?></span>
                                        <?php elseif ($bukanPendVal > 0): ?>
                                            <span class="text-slate-400 font-medium">Kotor: Rp <?= number_format($avgVal, 0, ',', '.') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="rek-group-badge mt-0.5 text-[10px]"></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <input type="hidden" name="rekening[<?= $idx ?>][file_rekening]" value="<?= esc($rowFileRekening) ?>" class="rek-file-path">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <!-- Tombol 1: Lihat PDF Asli -->
                                    <button type="button" onclick="bukaModalPdfRekening(this)" data-file-url="<?= esc($rowFileUrl) ?>" data-bank="<?= esc($r['nama_bank'] ?? '') ?>" data-norek="<?= esc($r['nomor_rekening'] ?? '') ?>" data-nama="<?= esc($r['atas_nama'] ?? '') ?>" data-rek-id="<?= esc($rekIdVal) ?>" title="Lihat berkas asli Rekening Koran (PDF / Gambar)" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-rose-400 hover:bg-rose-50 text-rose-600 rounded-lg text-[11px] font-bold transition cursor-pointer shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                        <span>Lihat PDF</span>
                                    </button>
                                    <!-- Tombol 2: Detail Analisa Mutasi Format Spreadsheet Gambar 2 -->
                                    <button type="button" onclick="bukaModalDetailEkstraksiRekening(this)" data-file-url="<?= esc($rowFileUrl) ?>" data-rek-id="<?= esc($rekIdVal) ?>" title="Lihat Rincian & Analisa Mutasi Bulanan Rekening Koran" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-blue-500 hover:bg-blue-50 text-blue-600 rounded-lg text-[11px] font-bold transition cursor-pointer shadow-2xs">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                        <span>Detail</span>
                                    </button>
                                    <!-- Tombol Hapus -->
                                    <button type="button" onclick="hapusBarisRekening(this)" title="Hapus data rekening ini" class="inline-flex items-center justify-center w-7 h-7 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!$isBuTab8): ?>
    <!-- Ringkasan Klasifikasi & Pengelompokan Multi-Rekening (Khusus Perorangan) -->
    <div id="panelKlasifikasiRekeningPR" class="mt-4 p-4 rounded-2xl border border-blue-200/80 bg-blue-50/40 <?= empty($rekening) ? 'hidden' : '' ?>">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 mb-3 border-b border-blue-100">
            <div>
                <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Klasifikasi Mutasi Kredit &amp; Pengelompokan Rekening</h4>
                <p id="prRekMultiStatus" class="text-[11px] text-slate-500 mt-0.5">Hanya transaksi berstatus Pendapatan yang diakui ke Tahap 9. Mutasi tidak jelas masuk Perlu Verifikasi (Rp 0).</p>
            </div>
            <button type="button" id="btnBukaVerifikasiPR" onclick="bukaModalVerifikasiPertamaPR()" class="hidden px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold rounded-xl shadow-2xs transition cursor-pointer shrink-0">
                Verifikasi Mutasi (<span id="prRekCountBtnVerif">0</span>)
            </button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
            <div class="p-3 bg-white rounded-xl border border-blue-200 shadow-2xs">
                <span class="text-[10px] font-bold text-blue-600 uppercase block">Pendapatan Diakui / Bln</span>
                <span id="prRekAvgPendapatanDiakui" class="text-sm font-black text-blue-800 mt-0.5 block">Rp 0</span>
                <span class="text-[10px] text-slate-400">Dasar omzet usaha Tahap 9</span>
            </div>
            <div class="p-3 bg-white rounded-xl border border-slate-200 shadow-2xs">
                <span class="text-[10px] font-bold text-slate-500 uppercase block">Bukan Pendapatan</span>
                <span id="prRekTotalBukanPendapatan" class="text-sm font-black text-slate-700 mt-0.5 block">Rp 0</span>
                <span class="text-[10px] text-slate-400">Transfer sendiri, pinjaman, modal, refund</span>
            </div>
            <div class="p-3 bg-white rounded-xl border border-amber-200 shadow-2xs">
                <span class="text-[10px] font-bold text-amber-700 uppercase block">Perlu Verifikasi (Rp 0 Diakui)</span>
                <span id="prRekTotalPerluVerifikasi" class="text-sm font-black text-amber-700 mt-0.5 block">Rp 0</span>
                <span id="prRekCountPerluVerifikasi" class="text-[10px] text-amber-600">0 mutasi menunggu konfirmasi</span>
            </div>
        </div>
        <div id="prRekDuplicateWarn" class="hidden mt-2.5 p-2.5 bg-amber-100/80 border border-amber-300 rounded-xl text-[11px] text-amber-900 font-medium"></div>
    </div>
    <?php endif; ?>

    <!-- Hidden counters untuk kompatibilitas kalkulasi JS -->
    <span id="totalAvgKreditGabungan" class="hidden">Rp 0</span>
    <span id="totalAvgDebitGabungan" class="hidden">Rp 0</span>
    <span id="estimasiHppGabungan" class="hidden">0%</span>
</div>

<!-- =======================================================
     MODAL 1: VIEWER BERKAS ASLI PDF REKENING KORAN
======================================================== -->
<div id="modalPdfRekening" onclick="if(event.target === this) tutupModalPdfRekening()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 hidden">
    <div class="bg-white rounded-3xl border border-slate-200 max-w-5xl w-full p-4 sm:p-6 shadow-2xl relative animate-in fade-in zoom-in-95 duration-200 h-[92vh] flex flex-col">
        <!-- Header Modal PDF -->
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-rose-600 text-white flex items-center justify-center shadow-md shadow-rose-100">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                </div>
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900" id="pdfRekTitle">Berkas Asli Rekening Koran</h3>
                    <p class="text-xs text-slate-500" id="pdfRekSubtitle">Pratinjau dokumen rekening koran resmi nasabah</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <input type="file" id="inputReuploadPdfRekening" accept=".pdf,application/pdf,image/jpeg,image/png,image/webp" class="hidden" onchange="handleReuploadPdfRekeningDariModal(this)">
                <button type="button" id="btnReuploadPdfRekening" onclick="document.getElementById('inputReuploadPdfRekening').click()" class="px-3 py-1.5 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer" title="Unggah &amp; tautkan ulang file PDF/Gambar rekening koran ke baris ini">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    <span>Unggah Ulang PDF</span>
                </button>
                <a id="btnBukaTabBaruPdf" href="#" target="_blank" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg transition inline-flex items-center gap-1.5" title="Buka berkas di tab baru browser">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    <span>Tab Baru ↗</span>
                </a>
                <button type="button" onclick="tutupModalPdfRekening()" class="w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Tutup pratinjau">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>

        <!-- Body Viewer: Cukup PDF saja yang ditampilkan -->
        <div class="flex-1 overflow-hidden py-1 relative bg-slate-100 rounded-2xl mt-3 flex items-center justify-center">
            <iframe id="iframePdfRekening" src="" class="w-full h-full rounded-xl border border-slate-200 bg-white shadow-inner"></iframe>
            <img id="imgPreviewRekening" src="" alt="Pratinjau Rekening Koran" class="max-w-full max-h-full object-contain rounded-xl border border-slate-200 bg-white hidden shadow-md">
        </div>
        
        <!-- Footer Modal PDF -->
        <div class="flex items-center justify-end pt-3 border-t border-slate-100 shrink-0 mt-2">
            <button type="button" onclick="tutupModalPdfRekening()" class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-bold rounded-xl transition cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- =======================================================
     MODAL 2: DETAIL REKAPITULASI & ANALISA MUTASI (FORMAT GAMBAR 2)
======================================================== -->
<div id="modalDetailEkstraksiRekening" onclick="if(event.target === this) tutupModalDetailEkstraksiRekening()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 hidden">
    <div class="bg-white rounded-3xl border border-slate-200 max-w-6xl w-full p-4 sm:p-6 shadow-2xl relative animate-in fade-in zoom-in-95 duration-200 max-h-[94vh] flex flex-col">
        <!-- Header -->
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-blue-600 text-white flex items-center justify-center shadow-md shadow-blue-100">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                </div>
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900" id="detRekTitle">Analisa Mutasi Rekening Koran (Format Rekapitulasi Perbankan)</h3>
                    <p class="text-xs text-slate-500" id="detRekSubtitle">Rekapitulasi mutasi bulanan, perputaran saldo mengendap, debit, kredit, dan bunga/pajak</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="exportMatrixRekeningKeExcel()" title="Download spreadsheet rekapitulasi mutasi dalam format Excel (.xls)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <span>Export Excel</span>
                </button>
                <button type="button" onclick="tutupModalDetailEkstraksiRekening()" class="w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center text-slate-400 hover:text-slate-600 transition cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>

        <!-- Body Scrollable -->
        <div class="flex-1 overflow-y-auto py-3 space-y-4 pr-1">
            <!-- Header Identitas Bank & Pemilik Ringkas -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs">
                <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Nama Bank</span>
                    <span class="font-extrabold text-blue-900 text-xs block mt-0.5 truncate" id="detRekNamaBank">-</span>
                </div>
                <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">No. Rekening</span>
                    <span class="font-mono font-bold text-slate-800 text-xs block mt-0.5 truncate" id="detRekNoRek">-</span>
                </div>
                <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Atas Nama</span>
                    <span class="font-bold text-slate-800 truncate block mt-0.5" id="detRekAtasNama">-</span>
                </div>
                <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Periode Mutasi</span>
                    <span class="font-bold text-slate-800 block mt-0.5 truncate" id="detRekPeriode">-</span>
                </div>
                <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Rata² Kredit / Bln</span>
                    <span class="font-extrabold text-slate-800 text-xs block mt-0.5" id="detRekAvgKredit">Rp 0</span>
                </div>
            </div>

            <!-- Kartu Metrik Ringkas -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs">
                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Saldo Awal</span>
                    <span class="font-black text-slate-800 block text-xs sm:text-sm mt-0.5" id="detRekSaldoAwal">Rp 0</span>
                </div>
                <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs">
                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Total Mutasi Kredit</span>
                    <span class="font-black text-slate-800 block text-xs sm:text-sm mt-0.5" id="detRekTotalKredit">Rp 0</span>
                </div>
                <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs">
                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Total Mutasi Debit</span>
                    <span class="font-black text-slate-800 block text-xs sm:text-sm mt-0.5" id="detRekTotalDebit">Rp 0</span>
                </div>
                <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs">
                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Saldo Akhir</span>
                    <span class="font-black text-slate-800 block text-xs sm:text-sm mt-0.5" id="detRekSaldoAkhir">Rp 0</span>
                </div>
            </div>

            <!-- Panel Verifikasi & Klasifikasi Mutasi Kredit (Khusus Perorangan) -->
            <div id="panelVerifikasiMutasiModal" class="hidden border border-amber-200 rounded-2xl bg-white shadow-sm overflow-hidden">
                <div class="px-4 py-2.5 bg-amber-50/90 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Klasifikasi &amp; Verifikasi Mutasi Kredit</span>
                        <span class="text-[11px] text-slate-500">Transaksi <strong>Perlu Verifikasi</strong> tidak otomatis dianggap pendapatan sebelum Anda konfirmasi.</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <button type="button" onclick="filterKlasifikasiModalRekening('all')" data-filter="all" class="btn-filter-tx px-2.5 py-1 rounded-lg font-bold bg-slate-800 text-white cursor-pointer">Semua</button>
                        <button type="button" onclick="filterKlasifikasiModalRekening('perlu_verifikasi')" data-filter="perlu_verifikasi" class="btn-filter-tx px-2.5 py-1 rounded-lg font-bold bg-amber-100 text-amber-800 border border-amber-300 cursor-pointer">Perlu Verifikasi (<span id="modCountVerif">0</span>)</button>
                        <button type="button" onclick="filterKlasifikasiModalRekening('pendapatan')" data-filter="pendapatan" class="btn-filter-tx px-2.5 py-1 rounded-lg font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 cursor-pointer">Pendapatan (<span id="modCountPend">0</span>)</button>
                        <button type="button" onclick="filterKlasifikasiModalRekening('bukan_pendapatan')" data-filter="bukan_pendapatan" class="btn-filter-tx px-2.5 py-1 rounded-lg font-bold bg-slate-100 text-slate-700 border border-slate-200 cursor-pointer">Bukan Pendapatan (<span id="modCountBukan">0</span>)</button>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 p-3 bg-slate-50/70 border-b border-slate-200 text-xs">
                    <div class="bg-white p-2 rounded-lg border border-emerald-200">
                        <span class="text-[10px] font-bold text-emerald-700 block uppercase">Pendapatan Diakui</span>
                        <span id="modSumPendapatan" class="font-extrabold text-emerald-800 text-xs">Rp 0</span>
                    </div>
                    <div class="bg-white p-2 rounded-lg border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-500 block uppercase">Bukan Pendapatan</span>
                        <span id="modSumBukan" class="font-bold text-slate-700 text-xs">Rp 0</span>
                    </div>
                    <div class="bg-white p-2 rounded-lg border border-amber-200">
                        <span class="text-[10px] font-bold text-amber-700 block uppercase">Perlu Verifikasi</span>
                        <span id="modSumVerif" class="font-extrabold text-amber-700 text-xs">Rp 0</span>
                    </div>
                    <div class="bg-white p-2 rounded-lg border border-slate-200">
                        <span class="text-[10px] font-bold text-slate-500 block uppercase">Cek Saldo Akhir</span>
                        <span id="modCekSaldo" class="font-bold text-emerald-700 text-xs">Cocok</span>
                    </div>
                </div>
                <div class="max-h-72 overflow-y-auto">
                    <table class="w-full text-[11px] text-left border-collapse min-w-[700px]">
                        <thead class="bg-slate-100 text-slate-600 uppercase font-bold sticky top-0 z-10">
                            <tr>
                                <th class="py-2 px-3 w-24">Tanggal</th>
                                <th class="py-2 px-3">Keterangan Mutasi &amp; Deteksi</th>
                                <th class="py-2 px-3 text-right w-32">Kredit</th>
                                <th class="py-2 px-3 w-44">Klasifikasi</th>
                                <th class="py-2 px-3 w-52">Catatan Verifikasi</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyKlasifikasiKreditModal" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <!-- =========================================================
                 TABEL SPREADSHEET REKAPITULASI MUTASI (FORMAT GAMBAR 2)
            ========================================================== -->
            <div class="border border-slate-300 rounded-2xl bg-white shadow-sm overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-100 border-b border-slate-300 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-slate-500 inline-block"></span>
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Matriks Rekapitulasi Mutasi Bulanan (Format Perbankan)</span>
                    </div>
                    <span class="text-[11px] font-semibold text-slate-500">Mata Uang: IDR (Rupiah)</span>
                </div>
                
                <div class="overflow-x-auto" id="containerSpreadsheetRekening">
                    <!-- Tabel Gambar 2 di-render secara dinamis di sini -->
                    <table class="w-full text-xs border-collapse border border-slate-300 min-w-[760px]" id="tableSpreadsheetGambar2">
                        <!-- Konten dinamis dari JS pengajuan-form.js -->
                    </table>
                </div>
            </div>

            <!-- Tabel Riwayat Mutasi Lengkap (Collapsible) -->
            <details class="border border-slate-200 rounded-2xl bg-slate-50/50 p-3 transition text-xs">
                <summary class="font-bold text-slate-700 cursor-pointer flex items-center justify-between hover:text-blue-600 transition list-none">
                    <div class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        <span>Lihat Riwayat Seluruh Transaksi yang Diekstrak (<span id="detRekCountTrans">0 transaksi</span>)</span>
                    </div>
                    <span class="text-blue-600 text-[11px] font-semibold underline">Buka / Tutup Log</span>
                </summary>
                <div class="mt-3 border border-slate-200 rounded-xl overflow-hidden bg-white shadow-2xs">
                    <div class="max-h-64 overflow-y-auto">
                        <table class="w-full text-[11px] text-left border-collapse">
                            <thead class="bg-slate-100 text-slate-600 uppercase font-bold sticky top-0">
                                <tr>
                                    <th class="py-2 px-3 w-10 text-center">No</th>
                                    <th class="py-2 px-3">Tanggal</th>
                                    <th class="py-2 px-3">Keterangan</th>
                                    <th class="py-2 px-3 text-right text-emerald-700">Kredit</th>
                                    <th class="py-2 px-3 text-right text-rose-700">Debit</th>
                                    <th class="py-2 px-3 text-right">Saldo</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDetailTransaksi" class="divide-y divide-slate-100">
                                <!-- Diisi dinamis via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
        </div>

        <!-- Footer -->
        <div class="flex items-center justify-end pt-3 border-t border-slate-100 shrink-0 gap-3">
            <button type="button" onclick="tutupModalDetailEkstraksiRekening()" class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-bold rounded-xl transition cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- Self-hosted PDF.js untuk ekstraksi cepat PDF Rekening Koran multi-halaman & terenkripsi di browser -->
<script src="<?= base_url('libs/pdfjs/pdf.min.js?v=3.11.174') ?>"></script>
<script>
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = '<?= base_url('libs/pdfjs/pdf.worker.min.js?v=3.11.174') ?>';
    }
</script>
