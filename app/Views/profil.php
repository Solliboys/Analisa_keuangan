<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Profil Pengguna') ?></title>
    <script src="<?= base_url('libs/tailwind/tailwind.min.js') ?>"></script>
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    <link rel="shortcut icon" type="image/png" href="<?= base_url('img/logo-oap.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('css/otw-portal.css?v=' . (@filemtime(FCPATH . 'css/otw-portal.css') ?: 1)) ?>">
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen flex flex-col">

<?php
    if (!isset($pengaturan_sistem)) {
        $pengaturan_sistem = \Config\Database::connect()->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
    }
    $namaWeb = !empty($pengaturan_sistem['nama_aplikasi']) ? $pengaturan_sistem['nama_aplikasi'] : 'OTW Approved';
    $logoWeb = !empty($pengaturan_sistem['logo_aplikasi']) ? $pengaturan_sistem['logo_aplikasi'] : 'img/logo-oap.png?v=2';
    $roleStr = strtolower(trim((string) ($user['jabatan'] ?? $jabatan ?? session()->get('jabatan') ?? '')));
    $isCeo   = isset($is_ceo) ? (bool) $is_ceo : ($roleStr !== '' && (strpos($roleStr, 'ceo') !== false || strpos($roleStr, 'direk') !== false));
?>
    <!-- Top Navigation Bar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="w-full px-3 sm:px-6 lg:px-8">
            <div class="flex justify-between min-h-16 py-2.5 items-center gap-2">
                <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                    <a href="<?= base_url('dashboard') ?>" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-bold text-slate-700 hover:text-blue-700 bg-slate-100 hover:bg-blue-50 border border-slate-200 rounded-xl transition shrink-0" title="Kembali ke Dashboard">
                        <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                        <span>Kembali</span>
                    </a>
                </div>

                <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    <a href="<?= base_url('auth/logout') ?>" class="px-2.5 sm:px-3.5 py-2 text-[11px] sm:text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition">
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-4xl w-full mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-8 flex-1 min-w-0">

        <!-- Flash Alert -->
        <?php if (session()->getFlashdata('success')): ?>
            <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between shadow-2xs">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span><?= session()->getFlashdata('success') ?></span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 font-bold text-sm">&times;</button>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            
            <!-- Left Card: User Identity & Avatar -->
            <div class="md:col-span-1 bg-white rounded-3xl border border-slate-200/90 p-6 shadow-xs flex flex-col items-center text-center">
                <?php
                    $fotoUrl = !empty($user['foto']) ? base_url($user['foto']) : 'https://ui-avatars.com/api/?name=' . urlencode($user['nama_lengkap'] ?? $nama_lengkap ?? 'AO') . '&background=2563eb&color=fff&bold=true';
                ?>
                <div class="relative mb-4 group cursor-pointer" onclick="document.getElementById('inputFotoProfil').click()" title="Klik untuk ganti foto">
                    <img id="previewAvatarImg" 
                         src="<?= $fotoUrl ?>" 
                         onerror="this.onerror=null; this.src='https://ui-avatars.com/api/?name=<?= urlencode($user['nama_lengkap'] ?? $nama_lengkap ?? 'AO') ?>&background=2563eb&color=fff&bold=true';" 
                         alt="Foto Profil" 
                         class="w-24 h-24 rounded-full object-cover border-4 border-white shadow-md ring-2 ring-blue-500/30">
                    <div class="absolute inset-0 rounded-full bg-slate-900/40 opacity-0 group-hover:opacity-100 flex items-center justify-center transition">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    </div>
                    <span class="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-emerald-500 border-2 border-white" title="Aktif"></span>
                </div>

                <h2 class="text-base font-extrabold text-slate-900 leading-tight"><?= esc($user['nama_lengkap'] ?? $nama_lengkap) ?></h2>
                <p class="text-xs text-slate-400 mt-0.5">@<?= esc($user['username'] ?? 'user') ?></p>
                
                <span class="inline-flex items-center gap-1.5 px-3 py-1 mt-3 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    <?= esc($user['jabatan'] ?? $jabatan ?? 'Petugas Pengusul') ?>
                </span>

                <div class="w-full border-t border-slate-100 mt-6 pt-5 text-left text-xs space-y-3">
                    <?php if (!empty($user['email'])): ?>
                        <div>
                            <span class="text-slate-400 font-medium block">Alamat Email</span>
                            <span class="font-semibold text-slate-700 mt-0.5 block truncate"><?= esc($user['email']) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($user['nomor_hp'])): ?>
                        <div>
                            <span class="text-slate-400 font-medium block">Nomor HP / WhatsApp</span>
                            <span class="font-semibold text-slate-700 mt-0.5 block"><?= esc($user['nomor_hp']) ?></span>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span class="text-slate-400 font-medium block">Status Akun</span>
                        <span class="font-bold text-emerald-600 flex items-center gap-1.5 mt-0.5">
                            <svg class="w-3.5 h-3.5 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>
                            Terverifikasi & Aktif
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-medium block">Terdaftar Sejak</span>
                        <span class="font-semibold text-slate-700 mt-0.5 block">
                            <?= !empty($user['created_at']) ? date('d M Y, H:i', strtotime($user['created_at'])) : date('d M Y') ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Right Card: Form Edit Profil -->
            <div class="md:col-span-2 bg-white rounded-3xl border border-slate-200/90 p-6 sm:p-8 shadow-xs">
                <div class="pb-4 border-b border-slate-100 mb-6">
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Perbarui Informasi Akun</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Ubah nama lengkap, username, email, nomor HP, foto profil, atau kata sandi Anda.</p>
                </div>

                <form action="<?= base_url('profil/update') ?>" method="POST" enctype="multipart/form-data" class="space-y-5">
                    <?= csrf_field() ?>

                    <!-- Upload Foto Profil -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                            Unggah Foto Profil Baru
                        </label>
                        <div class="p-3 bg-slate-50/70 rounded-2xl border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <input type="file" name="foto_file" id="inputFotoProfil" accept="image/png, image/jpeg, image/jpg, image/webp"
                                   onchange="previewFoto(this)"
                                   class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer transition">
                        </div>
                        <span class="text-[11px] text-slate-400 mt-1 block">Format: JPG, PNG, atau WEBP (Maksimal 2MB). <b>Otomatis dikompresi & dioptimasi sistem</b> agar ringan.</span>
                    </div>

                    <!-- Nama Lengkap & Username -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                                Nama Lengkap
                            </label>
                            <input type="text" name="nama_lengkap" value="<?= esc($user['nama_lengkap'] ?? $nama_lengkap) ?>" required
                                   class="w-full text-xs font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                                Username
                            </label>
                            <input type="text" name="username" value="<?= esc($user['username'] ?? '') ?>" required
                                   class="w-full text-xs font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                        </div>
                    </div>

                    <!-- Email & Nomor HP -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                                Alamat Email
                            </label>
                            <input type="email" name="email" value="<?= esc($user['email'] ?? '') ?>" placeholder="contoh: nama@email.com"
                                   class="w-full text-xs font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                                Nomor HP / WhatsApp
                            </label>
                            <input type="tel" name="nomor_hp" value="<?= esc($user['nomor_hp'] ?? '') ?>" placeholder="contoh: 081234567890"
                                   class="w-full text-xs font-semibold text-slate-800 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs">
                        </div>
                    </div>

                    <!-- Jabatan (Read-Only) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
                            Jabatan / Role Akses
                        </label>
                        <input type="text" value="<?= esc($user['jabatan'] ?? $jabatan ?? 'Petugas Pengusul') ?>" disabled
                               class="w-full text-xs font-semibold text-slate-500 border border-slate-200 rounded-xl px-3.5 py-2.5 bg-slate-100 cursor-not-allowed">
                        <span class="text-[11px] text-slate-400 mt-1 block">Role ditetapkan dan diverifikasi oleh Super Administrator.</span>
                    </div>

                    <?php if ($isCeo): ?>
                    <!-- Tanda Tangan Digital (Khusus CEO / Direksi) -->
                    <div class="p-4 sm:p-5 bg-slate-50/90 rounded-2xl border border-slate-200">
                        <div class="flex items-center justify-between gap-3 pb-3 border-b border-slate-200/80">
                            <label class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2">
                                <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                <span>Tanda Tangan Digital</span>
                            </label>
                            
                            <!-- Toggle Status Ringkas -->
                            <div class="flex items-center gap-2">
                                <span id="labelTtdStatus" class="text-xs font-bold <?= !empty($user['is_ttd_aktif']) ? 'text-emerald-700' : 'text-slate-500' ?>">
                                    <?= !empty($user['is_ttd_aktif']) ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                                <label class="relative inline-flex items-center cursor-pointer select-none">
                                    <input type="checkbox" name="is_ttd_aktif" value="1" id="toggleIsTtdAktif" <?= !empty($user['is_ttd_aktif']) ? 'checked' : '' ?> onchange="updateTtdStatusLabel(this)" class="sr-only peer">
                                    <div class="w-10 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                                </label>
                            </div>
                        </div>

                        <!-- Konten: Preview & Input File Ringkas -->
                        <div class="pt-3 flex flex-col sm:flex-row items-center gap-3.5">
                            <?php $hasTtdImg = !empty($user['ttd_digital']) && file_exists(FCPATH . $user['ttd_digital']); ?>
                            <div class="w-full sm:w-36 h-20 bg-white rounded-xl border border-slate-200 flex flex-col items-center justify-center p-2 shrink-0 relative">
                                <img id="previewTtdImg" 
                                     src="<?= $hasTtdImg ? base_url($user['ttd_digital']) : '' ?>" 
                                     alt="Preview TTD" 
                                     class="<?= $hasTtdImg ? '' : 'hidden' ?> max-h-12 max-w-full object-contain">
                                <div id="noTtdPlaceholder" class="<?= $hasTtdImg ? 'hidden' : '' ?> text-slate-400 text-center text-[10px]">
                                    Belum ada TTD
                                </div>
                                <?php if ($hasTtdImg): ?>
                                    <label class="mt-1 flex items-center gap-1 text-[10px] text-rose-600 hover:text-rose-800 cursor-pointer">
                                        <input type="checkbox" name="hapus_ttd" value="1" onchange="toggleHapusTtd(this)" class="rounded text-rose-600 w-3 h-3">
                                        <span>Hapus</span>
                                    </label>
                                <?php endif; ?>
                            </div>

                            <div class="w-full flex-1 min-w-0 space-y-1">
                                <input type="file" name="ttd_file" id="inputTtdFile" accept="image/png, image/jpeg, image/jpg, image/webp"
                                       onchange="previewTtd(this)"
                                       class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer transition">
                                <p class="text-[11px] text-slate-500 leading-tight">
                                    PNG transparan. Bila nonaktif, kolom tanda tangan di surat menyisakan ruang tanda tangan manual.
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Divider Password -->
                    <div class="pt-3 border-t border-slate-100">
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-1">Ganti Kata Sandi (Opsional)</h4>
                        <p class="text-[11px] text-slate-400 mb-4">Kosongkan jika Anda tidak ingin mengubah kata sandi.</p>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kata Sandi Baru</label>
                            <div class="relative">
                                <input type="password" name="password" id="passwordInput" placeholder="Minimal 6 karakter"
                                       class="w-full text-xs font-semibold text-slate-800 border border-slate-200 rounded-xl pl-3.5 pr-10 py-2.5 bg-slate-50/50 hover:bg-white focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition shadow-2xs outline-none">
                                <button type="button"
                                        onclick="toggleProfilePassword()"
                                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 focus:outline-none cursor-pointer transition"
                                        title="Lihat/Sembunyikan Kata Sandi"
                                        aria-label="Toggle password visibility">
                                    <svg id="eyeIconProfile" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-2.5 border-t border-slate-100">
                        <a href="<?= base_url('dashboard') ?>" class="px-4 py-2.5 text-center text-xs font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-xl transition">
                            Batal
                        </a>
                        <button type="submit" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow transition flex items-center justify-center gap-2 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function previewFoto(input) {
                if (input.files && input.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const preview = document.getElementById('previewAvatarImg');
                        if (preview) {
                            preview.src = e.target.result;
                        }
                    }
                    reader.readAsDataURL(input.files[0]);
                }
            }

            <?php if ($isCeo): ?>
            function previewTtd(input) {
                if (input.files && input.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const preview = document.getElementById('previewTtdImg');
                        const placeholder = document.getElementById('noTtdPlaceholder');
                        if (preview) {
                            preview.src = e.target.result;
                            preview.classList.remove('hidden');
                            preview.classList.remove('opacity-30');
                        }
                        if (placeholder) {
                            placeholder.classList.add('hidden');
                        }
                        // Otomatis aktifkan toggle status saat upload TTD baru
                        const toggle = document.getElementById('toggleIsTtdAktif');
                        if (toggle && !toggle.checked) {
                            toggle.checked = true;
                            updateTtdStatusLabel(toggle);
                        }
                    }
                    reader.readAsDataURL(input.files[0]);
                }
            }

            function updateTtdStatusLabel(toggle) {
                const label = document.getElementById('labelTtdStatus');
                if (label) {
                    label.innerText = toggle.checked ? 'Aktif' : 'Nonaktif';
                    label.className = toggle.checked ? 'text-xs font-bold text-emerald-700' : 'text-xs font-bold text-slate-500';
                }
            }

            function toggleHapusTtd(checkbox) {
                const preview = document.getElementById('previewTtdImg');
                const toggle = document.getElementById('toggleIsTtdAktif');
                if (checkbox.checked) {
                    if (preview) preview.classList.add('opacity-30');
                    if (toggle) {
                        toggle.checked = false;
                        updateTtdStatusLabel(toggle);
                    }
                } else {
                    if (preview) preview.classList.remove('opacity-30');
                }
            }
            <?php endif; ?>

            function toggleProfilePassword() {
                const input = document.getElementById('passwordInput');
                const eyeIcon = document.getElementById('eyeIconProfile');
                if (!input || !eyeIcon) return;
                if (input.type === 'password') {
                    input.type = 'text';
                    eyeIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>`;
                } else {
                    input.type = 'password';
                    eyeIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>`;
                }
            }
        </script>

    </main>

    <footer class="bg-white border-t border-slate-200 py-4 mt-auto">
        <div class="w-full px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-500">
            &copy; <?= date('Y') ?> <?= esc($namaWeb) ?>. Keamanan data pengguna terenkripsi.
        </div>
    </footer>

</body>
</html>
