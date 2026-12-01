<div id="tab-2" class="tab-panel space-y-6">
    <div class="bg-white rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
        
        <!-- Section Header B -->
        <div class="flex flex-wrap items-center justify-between gap-3 pb-5 border-b border-slate-100 mb-6">
            <div class="flex items-start sm:items-center gap-3 min-w-0">
                <div class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xs shadow-xs shrink-0">
                    2
                </div>
                <div class="min-w-0">
                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 tracking-wider uppercase">INFORMASI PRIBADI CALON DEBITUR</h3>
                    <p class="text-[11px] text-slate-500">Data identitas nasabah pemohon sesuai KTP dan verifikasi kependudukan</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-md text-[11px] font-semibold text-slate-500 bg-slate-100 border border-slate-200 shrink-0">
                Wajib Diisi
            </span>
        </div>

        <?php
        $valTempatLahir = $kredit['tempat_lahir'] ?? '';
        $valTanggalLahir = $kredit['tanggal_lahir'] ?? '';
        if (empty($valTempatLahir) && empty($valTanggalLahir) && !empty($kredit['tempat_tanggal_lahir'])) {
            $ttlParts = explode(',', $kredit['tempat_tanggal_lahir'], 2);
            $valTempatLahir = trim($ttlParts[0] ?? '');
            if (!empty($ttlParts[1])) {
                $parsedTime = strtotime(trim($ttlParts[1]));
                if ($parsedTime !== false) {
                    $valTanggalLahir = date('Y-m-d', $parsedTime);
                }
            }
        }

        // Deteksi jenis debitur
        $rawJd = $kredit['jenis_debitur'] ?? 'Individu';
        $isBadanUsaha = (stripos($rawJd, 'PT') !== false || stripos($rawJd, 'CV') !== false || stripos($rawJd, 'Badan') !== false);
        
        $valAlamatKtp = trim($kredit['alamat_ktp'] ?? '');
        $valAlamatDomisili = trim($kredit['alamat_domisili'] ?? '');
        $isDomisiliBeda = (!empty($valAlamatDomisili) && $valAlamatDomisili !== $valAlamatKtp);
        $isEditModeTab2 = !empty($kredit['kredit_id']) || !empty($kredit_id);
        $lockNamaTab2   = ($isEditModeTab2 && !empty($kredit['nama_debitur']));
        $lockTglLahir   = ($isEditModeTab2 && !empty($valTanggalLahir));
        ?>

        <!-- Grid Form Fields 2 Kolom Simetris -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <!-- Nama Lengkap Sesuai KTP -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center justify-between">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                        Nama Lengkap (Sesuai KTP) <span class="text-rose-500 font-extrabold">*</span>
                    </span>
                    <?php if ($lockNamaTab2): ?>
                    <span class="text-[10px] font-semibold text-slate-400 flex items-center gap-1 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">
                        <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        Terkunci
                    </span>
                    <?php endif; ?>
                </label>
                <input type="text" name="nama_debitur" id="nama_debitur_tab2" 
                       value="<?= esc($kredit['nama_debitur'] ?? '') ?>" 
                       placeholder="Nama lengkap tanpa gelar singkatan"
                       <?= $lockNamaTab2 ? 'readonly tabindex="-1"' : '' ?>
                       class="w-full text-sm font-semibold border border-slate-200 rounded-xl px-3.5 py-2.5 transition shadow-2xs <?= $lockNamaTab2 ? 'text-slate-600 bg-slate-100/90 cursor-not-allowed focus:outline-none' : 'text-slate-800 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100' ?>"
                       oninput="if(typeof syncNamaDebitur === 'function'){ syncNamaDebitur(this.value); } else { const e1=document.getElementById('nama_debitur'); if(e1) e1.value=this.value; }">
            </div>

            <!-- NIK KTP / NPWP Debitur -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    NIK KTP (16 Digit Angka) <span class="text-rose-500 font-extrabold">*</span>
                </label>
                <input type="text" name="npwp_pribadi" id="npwp_pribadi" 
                       value="<?= esc($kredit['npwp_pribadi'] ?? '') ?>" 
                       placeholder="Contoh: 3578012345670001 (16 digit angka)"
                       maxlength="16"
                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 16)"
                       class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
            </div>

            <!-- Tempat Lahir -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Tempat Lahir
                </label>
                <input type="text" name="tempat_lahir" id="tempat_lahir" 
                       value="<?= esc($valTempatLahir) ?>" 
                       placeholder="Contoh: Surabaya"
                       class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
            </div>

            <!-- Tanggal Lahir -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center justify-between">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        Tanggal Lahir
                    </span>
                    <?php if ($lockTglLahir): ?>
                    <span class="text-[10px] font-semibold text-slate-400 flex items-center gap-1 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">
                        <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        Terkunci
                    </span>
                    <?php endif; ?>
                </label>
                <input type="date" name="tanggal_lahir" id="tanggal_lahir" 
                       value="<?= esc($valTanggalLahir) ?>" 
                       <?= $lockTglLahir ? 'readonly tabindex="-1" onkeydown="return false"' : '' ?>
                       class="w-full text-sm font-semibold border border-slate-200 rounded-xl px-3.5 py-2.5 transition shadow-2xs <?= $lockTglLahir ? 'text-slate-600 bg-slate-100/90 cursor-not-allowed pointer-events-none focus:outline-none' : 'text-slate-800 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100' ?>">
            </div>

            <!-- Alamat KTP Lengkap -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Alamat KTP Lengkap <span class="text-rose-500 font-extrabold">*</span>
                </label>
                <textarea name="alamat_ktp" id="alamat_ktp" rows="2" 
                          placeholder="Jalan, RT/RW, Kelurahan, Kecamatan, Kota/Kab, Provinsi"
                          class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs"
                          oninput="syncAlamatKtpKeDomisili(this.value)"><?= esc($valAlamatKtp) ?></textarea>
            </div>

            <!-- Alamat Domisili Sekarang -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                        Alamat Domisili Sekarang
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold cursor-pointer select-none bg-blue-50/80 hover:bg-blue-100 text-blue-700 px-2 py-0.5 rounded-lg border border-blue-200 transition shadow-2xs">
                        <input type="checkbox" id="domisili_beda_ktp" onchange="toggleDomisiliBeda(this)" <?= $isDomisiliBeda ? 'checked' : '' ?> class="rounded border-blue-300 text-blue-600 focus:ring-blue-500 w-3.5 h-3.5 cursor-pointer">
                        <span>Alamat Berbeda</span>
                    </label>
                </div>
                <textarea name="alamat_domisili" id="alamat_domisili" rows="2" 
                          <?= !$isDomisiliBeda ? 'readonly' : '' ?>
                          placeholder="<?= !$isDomisiliBeda ? 'Sama dengan alamat KTP' : 'Jalan, RT/RW, Kelurahan, Kecamatan, Kota/Kab, Provinsi' ?>"
                          class="w-full text-sm font-semibold border rounded-xl px-3.5 py-2.5 transition shadow-2xs <?= !$isDomisiliBeda ? 'bg-slate-100 text-slate-500 cursor-not-allowed border-slate-200 select-none' : 'text-slate-800 border-slate-200 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100' ?>"><?= esc(!$isDomisiliBeda ? $valAlamatKtp : $valAlamatDomisili) ?></textarea>
                <p id="helper_alamat_domisili" class="text-[11px] mt-1.5 flex items-center gap-1 <?= $isDomisiliBeda ? 'text-blue-600' : 'text-slate-500' ?>">
                    <?php if ($isDomisiliBeda): ?>
                        <span class="inline-block w-1.5 h-1.5 rounded-full bg-blue-500"></span> Mode alamat berbeda aktif. Silakan isi alamat domisili sekarang.
                    <?php else: ?>
                        <span class="inline-block w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Sesuai KTP (Centang "Alamat Berbeda" jika tempat tinggal sekarang berbeda)
                    <?php endif; ?>
                </p>
            </div>

            <!-- Kepemilikan Rumah Domisili (Tampil untuk Perorangan & Badan Usaha) -->
            <div id="wrapper_kepemilikan_rumah">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    Kepemilikan Rumah Domisili
                </label>
                <select name="kepemilikan_domisili" id="kepemilikan_domisili" class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                    <?php $kd = $kredit['kepemilikan_domisili'] ?? 'Milik Sendiri'; ?>
                    <option value="Milik Sendiri" <?= $kd === 'Milik Sendiri' ? 'selected' : '' ?>>Milik Sendiri</option>
                    <option value="Milik Keluarga / Orang Tua" <?= $kd === 'Milik Keluarga / Orang Tua' ? 'selected' : '' ?>>Milik Keluarga / Orang Tua</option>
                    <option value="Sewa / Kontrak" <?= $kd === 'Sewa / Kontrak' ? 'selected' : '' ?>>Sewa / Kontrak</option>
                    <option value="Rumah Dinas" <?= $kd === 'Rumah Dinas' ? 'selected' : '' ?>>Rumah Dinas</option>
                </select>
                <input type="hidden" name="jenis_usaha" id="jenis_usaha" value="<?= esc($kredit['jenis_usaha'] ?? '') ?>">
            </div>

            <!-- Nomor HP / WhatsApp Aktif -->
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                    Nomor HP / WhatsApp Aktif <span class="text-rose-500 font-extrabold">*</span>
                </label>
                <input type="text" name="nomor_hp" id="nomor_hp" 
                       value="<?= esc($kredit['nomor_hp'] ?? '') ?>" 
                       placeholder="081234567xxx (Hanya angka)"
                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 15)"
                       class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
            </div>

            <!-- Kontak Darurat (3 Kolom Berdampingan: Nama, Nomor Telepon, Status Hubungan) -->
            <div class="md:col-span-2 pt-2 border-t border-slate-100">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <!-- 1. Nama Kontak Darurat -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            Nama Kontak Darurat
                        </label>
                        <input type="text" name="nama_kontak_darurat" id="nama_kontak_darurat" 
                               value="<?= esc($kredit['nama_kontak_darurat'] ?? ($kredit['nama_ibu_kandung'] ?? '')) ?>" 
                               placeholder="Nama lengkap kerabat darurat"
                               class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                    </div>

                    <!-- 2. Nomor Telepon Emergency -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                            Nomor Telepon Emergency
                        </label>
                        <input type="text" name="nomor_emergency" id="nomor_emergency" 
                               value="<?= esc($kredit['nomor_emergency'] ?? '') ?>" 
                               placeholder="081234567xxx (Hanya angka)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 15)"
                               class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                    </div>

                    <!-- 3. Status Hubungan -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                            Status Hubungan
                        </label>
                        <select name="hubungan_kontak_darurat" id="hubungan_kontak_darurat" class="w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs cursor-pointer">
                            <?php $hub = $kredit['hubungan_kontak_darurat'] ?? 'Ibu Kandung'; ?>
                            <option value="Ibu Kandung" <?= $hub === 'Ibu Kandung' ? 'selected' : '' ?>>Ibu Kandung</option>
                            <option value="Ayah Kandung" <?= $hub === 'Ayah Kandung' ? 'selected' : '' ?>>Ayah Kandung</option>
                            <option value="Suami / Istri" <?= in_array($hub, ['Suami / Istri', 'Pasangan']) ? 'selected' : '' ?>>Suami / Istri</option>
                            <option value="Saudara Kandung" <?= in_array($hub, ['Saudara Kandung', 'Saudara']) ? 'selected' : '' ?>>Saudara Kandung</option>
                            <option value="Anak" <?= $hub === 'Anak' ? 'selected' : '' ?>>Anak</option>
                            <option value="Keluarga / Kerabat" <?= in_array($hub, ['Keluarga / Kerabat', 'Kerabat']) ? 'selected' : '' ?>>Keluarga / Kerabat</option>
                            <option value="Teman / Rekan Kerja" <?= in_array($hub, ['Teman / Rekan Kerja', 'Rekan Kerja']) ? 'selected' : '' ?>>Teman / Rekan Kerja</option>
                            <option value="Lain-Lain" <?= in_array($hub, ['Lain-Lain', 'Lainnya']) ? 'selected' : '' ?>>Lain-Lain</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function tambahBarisUsaha() {
    const container = document.getElementById('containerUsaha');
    const tmpl = document.getElementById('templateBarisUsaha');
    if (!container || !tmpl) return;

    const items = container.querySelectorAll('.card-usaha-item');
    const nextIdx = items.length;
    const nextNum = nextIdx + 1;

    let html = tmpl.innerHTML
        .replace(/__INDEX__/g, nextIdx)
        .replace(/__NUM__/g, nextNum);

    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = html.trim();
    const newCard = tempDiv.firstElementChild;
    container.appendChild(newCard);

    // Update label sesuai jenis debitur yang sedang aktif
    const jdVal = document.getElementById('jenis_debitur')?.value || 'Individu';
    const isBadan = (jdVal.includes('PT') || jdVal.includes('CV') || jdVal.includes('Badan Usaha'));
    updateCardUsahaLabels(newCard, isBadan, nextNum);

    // Smooth focus / scroll ke card baru
    newCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const firstInput = newCard.querySelector('input');
    if (firstInput) firstInput.focus();
}

function hapusBarisUsaha(btn) {
    const card = btn.closest('.card-usaha-item');
    if (!card) return;

    const container = document.getElementById('containerUsaha');
    card.remove();

    if (!container) return;
    const items = container.querySelectorAll('.card-usaha-item');
    const jdVal = document.getElementById('jenis_debitur')?.value || 'Individu';
    const isBadan = (jdVal.includes('PT') || jdVal.includes('CV') || jdVal.includes('Badan Usaha'));

    items.forEach((item, idx) => {
        const num = idx + 1;
        item.setAttribute('data-index', idx);

        const numEl = item.querySelector('.usaha-num');
        if (numEl) numEl.innerText = num;
        const numTitle = item.querySelector('.usaha-num-title');
        if (numTitle) numTitle.innerText = num;

        // Update semua nama input
        const inputs = item.querySelectorAll('input, textarea, select');
        inputs.forEach(inp => {
            if (inp.name) {
                inp.name = inp.name.replace(/usaha\[\d+\]/, `usaha[${idx}]`);
            }
        });

        updateCardUsahaLabels(item, isBadan, num);
    });
}

function updateCardUsahaLabels(card, isBadan, num) {
    const prefixTitle = card.querySelector('.usaha-prefix-title');
    if (prefixTitle) {
        prefixTitle.innerText = isBadan ? 'Unit Usaha / Perusahaan #' : 'Pekerjaan / Usaha #';
    }

    const badgeEl = card.querySelector('.usaha-status-badge');
    if (badgeEl) {
        badgeEl.innerText = (num === 1) ? '(Utama)' : (isBadan ? '(Tambahan)' : '(Tambahan / Sampingan)');
    }

    const lblNamaUsaha = card.querySelector('.lbl-nama-usaha');
    const inpNamaUsaha = card.querySelector('.inp-nama-usaha');
    if (lblNamaUsaha && inpNamaUsaha) {
        if (isBadan) {
            lblNamaUsaha.innerText = 'Nama Perusahaan';
            inpNamaUsaha.placeholder = 'Contoh: PT Mandiri Sejahtera';
        } else {
            lblNamaUsaha.innerText = 'Nama Perusahaan / Tempat Bekerja / Usaha';
            inpNamaUsaha.placeholder = 'Contoh: PT Telkom / Dinas Pendidikan / Toko Berkah';
        }
    }

    const lblJabatan = card.querySelector('.lbl-jabatan');
    const inpJabatan = card.querySelector('.inp-jabatan');
    if (lblJabatan && inpJabatan) {
        if (isBadan) {
            lblJabatan.innerText = 'Jabatan Pemohon di Usaha';
            inpJabatan.placeholder = 'Direktur / Komisaris / General Manager';
        } else {
            lblJabatan.innerText = 'Jabatan / Posisi';
            inpJabatan.placeholder = 'Contoh: Manager / Staf / Admin / Direktur / Pemilik';
        }
    }

    const lblLamaUsaha = card.querySelector('.lbl-lama-usaha');
    const inpLamaUsaha = card.querySelector('.inp-lama-usaha');
    if (lblLamaUsaha) {
        lblLamaUsaha.innerText = isBadan ? 'Lama Usaha Berjalan' : 'Lama Bekerja / Masa Kerja';
        if (inpLamaUsaha && !isBadan) {
            inpLamaUsaha.placeholder = 'Contoh: 3 Tahun / 5 Tahun';
        }
    }

    const lblAlamatUsaha = card.querySelector('.lbl-alamat-usaha');
    const inpAlamatUsaha = card.querySelector('.inp-alamat-usaha');
    if (lblAlamatUsaha && inpAlamatUsaha) {
        if (isBadan) {
            lblAlamatUsaha.innerText = 'Alamat Lokasi Tempat Usaha / Kantor Operasional';
            inpAlamatUsaha.placeholder = 'Alamat kantor / pabrik / workshop operasional perusahaan';
        } else {
            lblAlamatUsaha.innerText = 'Alamat Kantor / Tempat Bekerja';
            inpAlamatUsaha.placeholder = 'Alamat tempat bekerja atau alamat kantor operasional';
        }
    }

    const lblNpwp = card.querySelector('.lbl-npwp-usaha');
    if (lblNpwp) {
        lblNpwp.innerText = isBadan ? 'NPWP Usaha / Badan' : 'NPWP Usaha / Perusahaan';
    }

    const lblNib = card.querySelector('.lbl-nib');
    if (lblNib) {
        lblNib.innerText = isBadan ? 'Nomor Induk Berusaha (NIB) / Izin' : 'NIB / Izin Usaha / SK Kerja';
    }
}

function updateSemuaCardUsaha(isBadan) {
    const btnText = document.getElementById('btn_text_tambah_usaha');
    if (btnText) {
        btnText.innerText = isBadan ? 'Tambah Unit Usaha / Perusahaan' : 'Tambah Pekerjaan / Usaha';
    }

    const container = document.getElementById('containerUsaha');
    if (!container) return;
    const items = container.querySelectorAll('.card-usaha-item');
    items.forEach((item, idx) => {
        updateCardUsahaLabels(item, isBadan, idx + 1);
    });
}

function ubahJenisDebitur(val) {
    if (!val) {
        val = document.getElementById('jenis_debitur')?.value || 'Individu';
    }
    const isBadan = (val.toLowerCase().includes('pt') || val.toLowerCase().includes('cv') || val.toLowerCase().includes('badan'));

    // 1. Field Kepemilikan Rumah Domisili selalu tampil di Tab 2
    const wrapRumah = document.getElementById('wrapper_kepemilikan_rumah');
    if (wrapRumah) {
        wrapRumah.classList.remove('hidden');
    }

    // 2. Update semua kartu usaha di Tab 3
    updateSemuaCardUsaha(isBadan);
}

// Fungsi sinkronisasi & toggle Alamat Domisili vs Alamat KTP
function syncAlamatKtpKeDomisili(val) {
    const chk = document.getElementById('domisili_beda_ktp');
    const dom = document.getElementById('alamat_domisili');
    if (!chk || !dom) return;
    if (!chk.checked) {
        dom.value = val;
    }
}

function toggleDomisiliBeda(chk) {
    const dom = document.getElementById('alamat_domisili');
    const ktp = document.getElementById('alamat_ktp');
    const helper = document.getElementById('helper_alamat_domisili');
    if (!dom) return;

    if (chk && chk.checked) {
        dom.removeAttribute('readonly');
        dom.className = "w-full text-sm font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs cursor-text";
        dom.placeholder = 'Jalan, RT/RW, Kelurahan, Kecamatan, Kota/Kab, Provinsi';
        if (helper) {
            helper.innerHTML = '<span class="inline-block w-1.5 h-1.5 rounded-full bg-blue-500"></span> Mode alamat berbeda aktif. Silakan isi alamat domisili sekarang.';
            helper.className = 'text-[11px] mt-1.5 flex items-center gap-1 text-blue-600 font-medium';
        }
        dom.focus();
    } else {
        dom.setAttribute('readonly', 'readonly');
        dom.className = "w-full text-sm font-semibold border rounded-xl px-3.5 py-2.5 transition shadow-2xs bg-slate-100 text-slate-500 cursor-not-allowed border-slate-200 select-none";
        dom.placeholder = 'Sama dengan alamat KTP';
        if (ktp) {
            dom.value = ktp.value;
        }
        if (helper) {
            helper.innerHTML = '<span class="inline-block w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Sesuai KTP (Centang "Alamat Berbeda" jika tempat tinggal sekarang berbeda)';
            helper.className = 'text-[11px] mt-1.5 flex items-center gap-1 text-slate-500 font-medium';
        }
    }
}

// Inisialisasi event listener dan status awal
document.addEventListener('DOMContentLoaded', () => {
    const jdVal = document.getElementById('jenis_debitur')?.value;
    if (jdVal) {
        ubahJenisDebitur(jdVal);
    }

    const ju = document.getElementById('jenis_usaha');
    const bu1 = document.querySelector('input[name="usaha[0][bidang_usaha]"]');
    if (ju && bu1) {
        ju.addEventListener('input', () => { bu1.value = ju.value; });
        bu1.addEventListener('input', () => { ju.value = bu1.value; });
    }

    // Pastikan status toggle alamat domisili sesuai
    const chkDom = document.getElementById('domisili_beda_ktp');
    if (chkDom) {
        toggleDomisiliBeda(chkDom);
    }
});
</script>