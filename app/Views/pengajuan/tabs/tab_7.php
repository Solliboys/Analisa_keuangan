<?php
$renderFilePreview = function($filePath) use ($kredit_id) {
    if (empty($filePath)) {
        return '<span class="text-[11px] text-slate-400 italic">Belum ada file bukti yang diunggah</span>';
    }
    $url = base_url('pengajuan/stream-berkas?file=' . rawurlencode((string)$filePath) . (!empty($kredit_id) ? ('&kredit_id=' . (int)$kredit_id) : ''));
    $safeUrl = esc($url, 'attr');
    $nama = basename($filePath);
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
    if ($isImg) {
        return '
        <div class="flex items-center gap-2.5 mt-1 p-1 bg-white border border-slate-200 rounded-xl shadow-2xs">
            <a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" class="block shrink-0 group relative overflow-hidden rounded-lg">
                <img src="' . $safeUrl . '" class="w-11 h-11 object-cover rounded-lg border border-slate-200 group-hover:scale-105 transition" alt="Foto Bukti">
                <span class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white text-[9px] font-bold transition">🔍 Lihat</span>
            </a>
            <div class="min-w-0 flex-1 pr-1">
                <a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-blue-600 hover:underline block truncate" title="' . esc($nama) . '">
                    ' . esc($nama) . '
                </a>
                <span class="text-[10px] text-emerald-600 font-semibold flex items-center gap-1">
                    <span>✅ Foto Bukti Terunggah</span>
                </span>
            </div>
        </div>';
    } else {
        return '
        <div class="flex items-center gap-2 mt-1 p-1 bg-white border border-slate-200 rounded-xl shadow-2xs">
            <div class="w-9 h-9 rounded-lg bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center font-extrabold text-[11px] shrink-0">
                DOC
            </div>
            <div class="min-w-0 flex-1 pr-1">
                <a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-blue-600 hover:underline block truncate" title="' . esc($nama) . '">
                    ' . esc($nama) . '
                </a>
                <span class="text-[10px] text-slate-500 font-medium block">Dokumen Terunggah</span>
            </div>
        </div>';
    }
};
?>
<div id="tab-7" class="tab-panel bg-white rounded-3xl border border-slate-200/90 p-4 sm:p-6 lg:p-8 shadow-xs">
                <!-- Section Header -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 sm:pb-5 border-b border-slate-100 mb-5 sm:mb-6 gap-3 sm:gap-4">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xs shadow-xs shrink-0">
                <?= (!empty($view_folder) && $view_folder === 'badan_usaha') ? '6' : '7' ?>
            </div>
                        <div class="min-w-0">
                            <h3 class="text-xs sm:text-sm font-bold text-slate-800 tracking-wider uppercase">VERIFIKASI LATAR BELAKANG & LEGAL CHECK</h3>
                            <p class="text-[11px] text-slate-500">Pemeriksaan profil reputasi debitur pada kanal publik, peradilan, dan daftar hitam kepatuhan</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 w-full sm:w-auto self-start sm:self-auto">
                        <button type="button" id="btnAiWebcheck" onclick="jalankanAiWebcheck()" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-md hover:shadow-lg cursor-pointer">
                            <svg class="w-4 h-4 text-amber-300 animate-pulse shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                            <span>Cek Rekam Jejak Otomatis</span>
                        </button>
                    </div>
                </div>

                <!-- Box Loading Otomatis dengan Animated Progress Bar saat AI Scan Dijalankan -->
                <div id="tab7_loading_box" class="hidden mb-6 p-5 bg-blue-50/80 border border-blue-200/90 rounded-2xl space-y-3.5 animate-in fade-in duration-200">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-8 h-8 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                                <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h4 id="webcheckProgressTitle" class="text-xs sm:text-sm font-bold text-slate-900 truncate">Menghubungkan ke Direktori Putusan MA &amp; SIPP...</h4>
                                <p id="tab7_loading_subjek" class="text-[11px] text-slate-500 truncate">Melacak perkara perdata, pidana, kepailitan/PKPU, dan jejak media online</p>
                            </div>
                        </div>
                        <span id="webcheckProgressPercent" class="text-xs font-black font-mono text-blue-700 bg-white px-2.5 py-1 rounded-lg border border-blue-200 shrink-0">15%</span>
                    </div>
                    <!-- Horizontal Progress Bar Linear -->
                    <div class="w-full bg-blue-200/70 rounded-full h-2 overflow-hidden">
                        <div id="webcheckProgressBar" class="bg-blue-600 h-2 rounded-full transition-all duration-300" style="width: 15%"></div>
                    </div>
                </div>

                <!-- Panel Ringkasan Hasil AI & Referensi Berita (Fokus di Bagian Atas) -->
                <div id="tab7_summary_box" class="hidden mb-5 p-4 sm:p-5 bg-white rounded-2xl border border-slate-200/90 space-y-3.5 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
                        <div>
                            <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                Hasil Deteksi Risiko Hukum &amp; Reputasi (AI):
                            </div>
                            <p id="tab7_ringkasan_risiko" class="text-xs sm:text-sm font-bold text-slate-800 leading-snug mt-0.5"></p>
                        </div>
                        <div id="tab7_badge_risiko" class="self-start sm:self-auto px-3 py-1 rounded-full text-xs font-extrabold shrink-0 bg-emerald-50 text-emerald-700 border border-emerald-200">
                            LOW RISK
                        </div>
                    </div>

                    <!-- Profil Subjek -->
                    <div id="tab7_profil_box" class="hidden p-3 bg-slate-50 border border-slate-200/80 rounded-xl text-xs">
                        <span class="font-bold text-slate-700">Profil Teridentifikasi: </span>
                        <span id="tab7_profil_teks" class="text-slate-600 leading-relaxed"></span>
                    </div>

                    <!-- 2 Kartu Status: Individu/Pengurus vs Perusahaan/Usaha (Minimalis Modern) -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <!-- Kartu 1: Individu / Pengurus -->
                        <div id="tab7_card_individu" class="p-3 bg-slate-50/60 rounded-xl border border-slate-200 space-y-1.5 min-w-0 overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-1.5 min-w-0">
                                <span class="text-xs font-bold text-slate-800 truncate min-w-0 flex-1">
                                    <span class="text-slate-500 font-normal">Subjek: </span>
                                    <span id="tab7_nama_individu" class="text-blue-700 font-bold truncate">-</span>
                                </span>
                                <span id="tab7_badge_individu" class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 shrink-0">AMAN</span>
                            </div>
                            <p id="tab7_status_individu" class="text-[11px] text-slate-600 leading-relaxed line-clamp-3 break-words"></p>
                            <div id="tab7_links_individu" class="pt-1 flex flex-wrap items-center gap-1.5"></div>
                        </div>

                        <!-- Kartu 2: Perusahaan / Tempat Usaha -->
                        <div id="tab7_card_perusahaan" class="p-3 bg-slate-50/60 rounded-xl border border-slate-200 space-y-1.5 min-w-0 overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-1.5 min-w-0">
                                <span class="text-xs font-bold text-slate-800 truncate min-w-0 flex-1">
                                    <span class="text-slate-500 font-normal">Usaha: </span>
                                    <span id="tab7_nama_perusahaan" class="text-indigo-700 font-bold truncate">-</span>
                                </span>
                                <span id="tab7_badge_perusahaan" class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 shrink-0">AMAN</span>
                            </div>
                            <p id="tab7_status_perusahaan" class="text-[11px] text-slate-600 leading-relaxed line-clamp-3 break-words"></p>
                            <div id="tab7_links_perusahaan" class="pt-1 flex flex-wrap items-center gap-1.5"></div>
                        </div>
                    </div>
                </div>

                <!-- Area Bukti & Berita Media Online Compact (Tepat di Bawah Ringkasan AI, Sebelum 5 Form) -->
                <div id="tab7_area_berita" class="hidden mb-6 p-3.5 sm:p-5 bg-slate-50/60 rounded-2xl border border-slate-200/90 space-y-3 shadow-2xs overflow-hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 border-b border-slate-200/70">
                        <div class="min-w-0">
                            <h4 class="text-xs sm:text-sm font-bold text-slate-900">
                                Referensi Berita Media Online &amp; Putusan MA
                            </h4>
                            <p class="text-[11px] text-slate-500 mt-0.5">Ringkasan temuan berita relevan dan tautan resmi Direktori Putusan MA</p>
                        </div>
                        <span id="tab7_count_berita" class="self-start sm:self-auto text-[10px] text-blue-700 bg-blue-50 border border-blue-200 px-2.5 py-0.5 rounded-full font-bold shrink-0">
                            Terverifikasi
                        </span>
                    </div>

                    <!-- Link Direktori Putusan MA & Pencarian Hukum -->
                    <div id="tab7_bottom_ma_links" class="grid grid-cols-1 lg:grid-cols-2 gap-2.5"></div>

                    <!-- Daftar Artikel Berita Compact (Grid 2 Kolom, Maks 4 Awal) -->
                    <div id="tab7_list_berita" class="grid grid-cols-1 md:grid-cols-2 gap-2.5 pt-1"></div>
                    <div id="tab7_toggle_berita_wrap" class="hidden pt-1 text-center"></div>
                </div>

                <!-- Subheader Pemisah Form Pengusulan (5 Aspek) -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 mb-4 border-b border-slate-100">
                    <div class="min-w-0">
                        <h4 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Formulir Verifikasi &amp; Dokumentasi (5 Aspek)</h4>
                        <p class="text-[11px] text-slate-500 mt-0.5">Lengkapi narasi pemeriksaan dan unggah dokumen bukti pendukung pada 5 aspek di bawah</p>
                    </div>
                    <span class="self-start sm:self-auto px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 shrink-0">Wajib Diisi Pengusul</span>
                </div>

                <div class="space-y-4">
                    <!-- 1. SIPP -->
                    <div class="p-4 sm:p-5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold text-slate-800">1. Penelusuran Perkara Pengadilan (SIPP & Putusan MA)</span>
                                <span class="text-[11px] text-slate-400 block sm:inline sm:ml-2">PN / PA / PTUN / Pengadilan Niaga / Mahkamah Agung</span>
                            </div>
                            <div class="flex items-center gap-2 self-end sm:self-auto">
                                <!-- Dropdown Bantuan Narasi -->
                                <div class="relative inline-block text-left dropdown-narasi-container">
                                    <button type="button" onclick="toggleDropdownNarasi('menu_narasi_sipp')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white hover:bg-slate-100 text-blue-700 text-[11px] font-bold rounded-lg border border-slate-200 transition shadow-2xs cursor-pointer">
                                        <span>ℹ️ Bantuan Narasi</span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                    </button>
                                <div id="menu_narasi_sipp" class="dropdown-narasi-menu hidden absolute right-0 z-30 mt-1 w-64 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 text-xs text-slate-700">
                                    <div class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider border-b border-slate-100">Pilih Contoh Narasi SIPP:</div>
                                    <button type="button" onclick="terapkanNarasi('sipp_keterangan', 'sipp', 'positif'); toggleDropdownNarasi('menu_narasi_sipp')" class="w-full text-left px-3 py-2 hover:bg-emerald-50 text-emerald-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> 🟢 Contoh Positif (Nihil Perkara)
                                    </button>
                                    <button type="button" onclick="terapkanNarasi('sipp_keterangan', 'sipp', 'netral'); toggleDropdownNarasi('menu_narasi_sipp')" class="w-full text-left px-3 py-2 hover:bg-amber-50 text-amber-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> 🟡 Contoh Netral (Perkara Tuntas)
                                    </button>
                                    <button type="button" onclick="terapkanNarasi('sipp_keterangan', 'sipp', 'negatif'); toggleDropdownNarasi('menu_narasi_sipp')" class="w-full text-left px-3 py-2 hover:bg-rose-50 text-rose-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span> 🔴 Contoh Negatif (Ada Perkara Aktif)
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <textarea id="sipp_keterangan" name="sipp_keterangan" rows="3" 
                                  placeholder="Tuliskan hasil penelusuran perkara pengadilan..." 
                                  class="w-full text-xs font-medium text-slate-800 border border-slate-200 rounded-xl p-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs leading-relaxed"><?= esc($webcheck['sipp_keterangan'] ?? 'Tidak ditemukan perkara perdata, pidana, atau kepailitan aktif atas nama calon debitur.') ?></textarea>
                        <!-- Bukti Link Direktori Putusan MA (Otomatis muncul setelah 1-Klik Scan) -->
                        <div id="tab7_bukti_ma_box" class="hidden p-3 bg-white rounded-xl border border-blue-200/80 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[11px] font-bold text-slate-700 flex items-center gap-1.5">
                                    <span>⚖️ Tautan Bukti Pencarian Direktori Putusan Mahkamah Agung RI (Orang & Perusahaan):</span>
                                </div>
                                <div id="tab7_bukti_ma_restore_wrap" class="hidden flex items-center gap-1.5"></div>
                            </div>
                            <div id="tab7_bukti_ma_list" class="flex flex-wrap gap-2"></div>
                        </div>
                        <!-- Upload Bukti SIPP -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1 border-t border-slate-200/60">
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-blue-50 text-blue-700 text-[11px] font-bold rounded-lg border border-blue-200 transition shadow-2xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                    <span>Upload Bukti SIPP (PDF/Gambar)</span>
                                    <input type="file" accept="image/*,application/pdf" onchange="uploadBuktiWebcheck(this, 'sipp_file')" class="hidden">
                                </label>
                                <input type="hidden" name="sipp_file" id="sipp_file" value="<?= esc($webcheck['sipp_file'] ?? '') ?>">
                            </div>
                            <div id="preview_sipp_file" class="text-xs text-slate-500 min-w-0 max-w-full">
                                <?= $renderFilePreview($webcheck['sipp_file'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Internet / Media -->
                    <div class="p-4 sm:p-5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold text-slate-800">2. Pencarian Media Online & Jejak Digital</span>
                                <span class="text-[11px] text-slate-400 block sm:inline sm:ml-2">Google / Media Berita / Media Sosial</span>
                            </div>
                            <!-- Dropdown Bantuan Narasi -->
                            <div class="flex items-center gap-2 self-end sm:self-auto">
                                <div class="relative inline-block text-left dropdown-narasi-container">
                                    <button type="button" onclick="toggleDropdownNarasi('menu_narasi_internet')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white hover:bg-slate-100 text-blue-700 text-[11px] font-bold rounded-lg border border-slate-200 transition shadow-2xs cursor-pointer">
                                        <span>ℹ️ Bantuan Narasi</span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                    </button>
                                    <div id="menu_narasi_internet" class="dropdown-narasi-menu hidden absolute right-0 z-30 mt-1 w-64 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 text-xs text-slate-700">
                                        <div class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider border-b border-slate-100">Pilih Contoh Narasi Media:</div>
                                        <button type="button" onclick="terapkanNarasi('internet_keterangan', 'internet', 'positif'); toggleDropdownNarasi('menu_narasi_internet')" class="w-full text-left px-3 py-2 hover:bg-emerald-50 text-emerald-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> 🟢 Contoh Positif (Bebas Berita Negatif)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('internet_keterangan', 'internet', 'netral'); toggleDropdownNarasi('menu_narasi_internet')" class="w-full text-left px-3 py-2 hover:bg-amber-50 text-amber-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> 🟡 Contoh Netral (Eksposur Minim/Wajar)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('internet_keterangan', 'internet', 'negatif'); toggleDropdownNarasi('menu_narasi_internet')" class="w-full text-left px-3 py-2 hover:bg-rose-50 text-rose-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span> 🔴 Contoh Negatif (Keluhan Publik)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <textarea id="internet_keterangan" name="internet_keterangan" rows="3" 
                                  placeholder="Tuliskan hasil penelusuran media online..." 
                                  class="w-full text-xs font-medium text-slate-800 border border-slate-200 rounded-xl p-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs leading-relaxed"><?= esc($webcheck['internet_keterangan'] ?? 'Hasil penelusuran nama debitur dan usaha bersih dari pemberitaan negatif.') ?></textarea>
                        <!-- Upload Bukti Media Online -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1 border-t border-slate-200/60">
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-blue-50 text-blue-700 text-[11px] font-bold rounded-lg border border-blue-200 transition shadow-2xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                    <span>Upload Screenshot / Kliping Media</span>
                                    <input type="file" accept="image/*,application/pdf" onchange="uploadBuktiWebcheck(this, 'internet_file')" class="hidden">
                                </label>
                                <input type="hidden" name="internet_file" id="internet_file" value="<?= esc($webcheck['internet_file'] ?? '') ?>">
                            </div>
                            <div id="preview_internet_file" class="text-xs text-slate-500 min-w-0 max-w-full">
                                <?= $renderFilePreview($webcheck['internet_file'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                    <!-- 3. DTTOT / Watchlist -->
                    <div class="p-4 sm:p-5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold text-slate-800">3. Daftar Terduga Teroris & DTTOT PPATK</span>
                                <span class="text-[11px] text-slate-400 block sm:inline sm:ml-2">Kepatuhan Anti Pencucian Uang (APU-PPT)</span>
                            </div>
                            <!-- Dropdown Bantuan Narasi -->
                            <div class="flex items-center gap-2 self-end sm:self-auto">
                                <div class="relative inline-block text-left dropdown-narasi-container">
                                    <button type="button" onclick="toggleDropdownNarasi('menu_narasi_watchlist')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white hover:bg-slate-100 text-blue-700 text-[11px] font-bold rounded-lg border border-slate-200 transition shadow-2xs cursor-pointer">
                                        <span>ℹ️ Bantuan Narasi</span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                    </button>
                                    <div id="menu_narasi_watchlist" class="dropdown-narasi-menu hidden absolute right-0 z-30 mt-1 w-64 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 text-xs text-slate-700">
                                        <div class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider border-b border-slate-100">Pilih Contoh Narasi DTTOT:</div>
                                        <button type="button" onclick="terapkanNarasi('watchlist_keterangan', 'watchlist', 'positif'); toggleDropdownNarasi('menu_narasi_watchlist')" class="w-full text-left px-3 py-2 hover:bg-emerald-50 text-emerald-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> 🟢 Contoh Positif (Bebas DTTOT)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('watchlist_keterangan', 'watchlist', 'netral'); toggleDropdownNarasi('menu_narasi_watchlist')" class="w-full text-left px-3 py-2 hover:bg-amber-50 text-amber-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> 🟡 Contoh Netral (Kemiripan Nama Terverifikasi)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('watchlist_keterangan', 'watchlist', 'negatif'); toggleDropdownNarasi('menu_narasi_watchlist')" class="w-full text-left px-3 py-2 hover:bg-rose-50 text-rose-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span> 🔴 Contoh Negatif (Perlu EDD)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <textarea id="watchlist_keterangan" name="watchlist_keterangan" rows="2" 
                                  placeholder="Tuliskan hasil verifikasi daftar hitam PPATK..." 
                                  class="w-full text-xs font-medium text-slate-800 border border-slate-200 rounded-xl p-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs leading-relaxed"><?= esc($webcheck['watchlist_keterangan'] ?? 'Nama debitur TIDAK tercantum dalam daftar DTTOT / Proliferasi Senjata PPATK.') ?></textarea>
                        <!-- Upload Bukti DTTOT -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1 border-t border-slate-200/60">
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-blue-50 text-blue-700 text-[11px] font-bold rounded-lg border border-blue-200 transition shadow-2xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                    <span>Upload Bukti Cek APU-PPT / DTTOT</span>
                                    <input type="file" accept="image/*,application/pdf" onchange="uploadBuktiWebcheck(this, 'watchlist_file')" class="hidden">
                                </label>
                                <input type="hidden" name="watchlist_file" id="watchlist_file" value="<?= esc($webcheck['watchlist_file'] ?? '') ?>">
                            </div>
                            <div id="preview_watchlist_file" class="text-xs text-slate-500 min-w-0 max-w-full">
                                <?= $renderFilePreview($webcheck['watchlist_file'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Lelang KPKNL -->
                    <div class="p-4 sm:p-5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold text-slate-800">4. Status Objek Lelang KPKNL</span>
                                <span class="text-[11px] text-slate-400 block sm:inline sm:ml-2">Penelusuran Agunan pada lelang.go.id</span>
                            </div>
                            <!-- Dropdown Bantuan Narasi -->
                            <div class="flex items-center gap-2 self-end sm:self-auto">
                                <div class="relative inline-block text-left dropdown-narasi-container">
                                    <button type="button" onclick="toggleDropdownNarasi('menu_narasi_lelang')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white hover:bg-slate-100 text-blue-700 text-[11px] font-bold rounded-lg border border-slate-200 transition shadow-2xs cursor-pointer">
                                        <span>ℹ️ Bantuan Narasi</span>
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                    </button>
                                    <div id="menu_narasi_lelang" class="dropdown-narasi-menu hidden absolute right-0 z-30 mt-1 w-64 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 text-xs text-slate-700">
                                        <div class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider border-b border-slate-100">Pilih Contoh Narasi Lelang:</div>
                                        <button type="button" onclick="terapkanNarasi('lelang_keterangan', 'lelang', 'positif'); toggleDropdownNarasi('menu_narasi_lelang')" class="w-full text-left px-3 py-2 hover:bg-emerald-50 text-emerald-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> 🟢 Contoh Positif (Agunan Bersih Lelang)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('lelang_keterangan', 'lelang', 'netral'); toggleDropdownNarasi('menu_narasi_lelang')" class="w-full text-left px-3 py-2 hover:bg-amber-50 text-amber-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> 🟡 Contoh Netral (Tidak Ada Permohonan)
                                        </button>
                                        <button type="button" onclick="terapkanNarasi('lelang_keterangan', 'lelang', 'negatif'); toggleDropdownNarasi('menu_narasi_lelang')" class="w-full text-left px-3 py-2 hover:bg-rose-50 text-rose-800 font-semibold flex items-center gap-2 cursor-pointer">
                                            <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span> 🔴 Contoh Negatif (Terindikasi Sita Eksekusi)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <textarea id="lelang_keterangan" name="lelang_keterangan" rows="2" 
                                  placeholder="Tuliskan hasil verifikasi portal lelang..." 
                                  class="w-full text-xs font-medium text-slate-800 border border-slate-200 rounded-xl p-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs leading-relaxed"><?= esc($webcheck['lelang_keterangan'] ?? 'Objek agunan tidak sedang dalam proses eksekusi atau pengumuman lelang KPKNL.') ?></textarea>
                        <!-- Upload Bukti Lelang -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1 border-t border-slate-200/60">
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-blue-50 text-blue-700 text-[11px] font-bold rounded-lg border border-blue-200 transition shadow-2xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                    <span>Upload Bukti Cek lelang.go.id</span>
                                    <input type="file" accept="image/*,application/pdf" onchange="uploadBuktiWebcheck(this, 'lelang_file')" class="hidden">
                                </label>
                                <input type="hidden" name="lelang_file" id="lelang_file" value="<?= esc($webcheck['lelang_file'] ?? '') ?>">
                            </div>
                            <div id="preview_lelang_file" class="text-xs text-slate-500 min-w-0 max-w-full">
                                <?= $renderFilePreview($webcheck['lelang_file'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Lingkungan & Karakter -->
                    <div class="p-4 sm:p-5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold text-slate-800">5. Kroscek Lingkungan Sekitar & Reputasi</span>
                                <span class="text-[11px] text-slate-400 block sm:inline sm:ml-2">Konfirmasi Lingkungan Domisili & Mitra Usaha</span>
                            </div>
                            <!-- Dropdown Bantuan Narasi -->
                            <div class="relative inline-block text-left dropdown-narasi-container self-end sm:self-auto">
                                <button type="button" onclick="toggleDropdownNarasi('menu_narasi_negatif')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-white hover:bg-slate-100 text-blue-700 text-[11px] font-bold rounded-lg border border-slate-200 transition shadow-2xs cursor-pointer">
                                    <span>ℹ️ Bantuan Narasi</span>
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                </button>
                                <div id="menu_narasi_negatif" class="dropdown-narasi-menu hidden absolute right-0 z-30 mt-1 w-64 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 text-xs text-slate-700">
                                    <div class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider border-b border-slate-100">Pilih Contoh Narasi Lingkungan:</div>
                                    <button type="button" onclick="terapkanNarasi('negatif_keterangan', 'lingkungan', 'positif'); toggleDropdownNarasi('menu_narasi_negatif')" class="w-full text-left px-3 py-2 hover:bg-emerald-50 text-emerald-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> 🟢 Contoh Positif (Reputasi Terpuji)
                                    </button>
                                    <button type="button" onclick="terapkanNarasi('negatif_keterangan', 'lingkungan', 'netral'); toggleDropdownNarasi('menu_narasi_negatif')" class="w-full text-left px-3 py-2 hover:bg-amber-50 text-amber-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> 🟡 Contoh Netral (Hubungan Wajar)
                                    </button>
                                    <button type="button" onclick="terapkanNarasi('negatif_keterangan', 'lingkungan', 'negatif'); toggleDropdownNarasi('menu_narasi_negatif')" class="w-full text-left px-3 py-2 hover:bg-rose-50 text-rose-800 font-semibold flex items-center gap-2 cursor-pointer">
                                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span> 🔴 Contoh Negatif (Keluhan Warga)
                                    </button>
                                </div>
                            </div>
                        </div>
                        <textarea id="negatif_keterangan" name="negatif_keterangan" rows="2" 
                                  placeholder="Tuliskan hasil kroscek lingkungan sekitar..." 
                                  class="w-full text-xs font-medium text-slate-800 border border-slate-200 rounded-xl p-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 focus:border-blue-500 transition shadow-2xs leading-relaxed"><?= esc($webcheck['negatif_keterangan'] ?? 'Informasi dari lingkungan sekitar menunjukkan reputasi yang baik dan tidak ada konflik.') ?></textarea>
                        <!-- Upload Bukti Lingkungan -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1 border-t border-slate-200/60">
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-blue-50 text-blue-700 text-[11px] font-bold rounded-lg border border-blue-200 transition shadow-2xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                    <span>Upload Foto / Dokumen Cek Lingkungan</span>
                                    <input type="file" accept="image/*,application/pdf" onchange="uploadBuktiWebcheck(this, 'negatif_file')" class="hidden">
                                </label>
                                <input type="hidden" name="negatif_file" id="negatif_file" value="<?= esc($webcheck['negatif_file'] ?? '') ?>">
                            </div>
                            <div id="preview_negatif_file" class="text-xs text-slate-500 min-w-0 max-w-full">
                                <?= $renderFilePreview($webcheck['negatif_file'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
