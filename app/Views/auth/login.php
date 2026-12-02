<?php
// Data pengaturan_sistem diambil dari controller Auth::getPengaturanSistem()
if (!isset($pengaturan_sistem)) {
    $pengaturan_sistem = [];
}

$rawNamaWeb   = !empty($pengaturan_sistem['nama_aplikasi']) ? trim($pengaturan_sistem['nama_aplikasi']) : '';
$brandName    = (empty($rawNamaWeb) || preg_match('/(credit\s*engine|cam|bpr)/i', $rawNamaWeb)) ? 'OTW Approved' : $rawNamaWeb;
$brandSlogan  = !empty($pengaturan_sistem['slogan_aplikasi']) ? trim($pengaturan_sistem['slogan_aplikasi']) : 'Platform Analisa & Persetujuan Pembiayaan';
$rawLembaga   = !empty($pengaturan_sistem['nama_lembaga']) ? trim($pengaturan_sistem['nama_lembaga']) : 'Lembaga Pembiayaan';
$brandLembaga = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $rawLembaga));
$brandLembaga = trim(preg_replace('/\bPT\.?\s*\/\s*/i', '', $brandLembaga));
$brandLembaga = trim(preg_replace('/\s+/', ' ', $brandLembaga), " \t\n\r\0\x0B/");
if (empty($brandLembaga)) {
    $brandLembaga = 'Lembaga Pembiayaan';
}

$brandLogo    = !empty($pengaturan_sistem['logo_aplikasi']) ? trim($pengaturan_sistem['logo_aplikasi']) : 'img/logo-oap.png?v=2';
$brandEmail   = !empty($pengaturan_sistem['email_lembaga']) ? trim($pengaturan_sistem['email_lembaga']) : 'info@otwapproved.id';
$brandTelepon = !empty($pengaturan_sistem['telepon_lembaga']) ? trim($pengaturan_sistem['telepon_lembaga']) : '(021) 5088-2900';

// Salam waktu dinamis (tanpa emoji)
$jam = (int) date('H');
if ($jam >= 4 && $jam < 11) {
    $salam = 'pagi';
} elseif ($jam >= 11 && $jam < 15) {
    $salam = 'siang';
} elseif ($jam >= 15 && $jam < 18) {
    $salam = 'sore';
} else {
    $salam = 'malam';
}
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — <?= esc($brandName) ?></title>
    <meta name="description" content="Masuk ke portal <?= esc($brandName) ?> — <?= esc($brandSlogan) ?>">

    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="shortcut icon" type="image/png" href="<?= !empty($brandLogo) ? base_url($brandLogo) : base_url('favicon.ico') ?>">
    <link rel="stylesheet" href="<?= asset_versioned_url('css/tailwind.min.css') ?>">
    <link rel="stylesheet" href="<?= base_url('libs/sweetalert2/sweetalert2.min.css') ?>">
    <script src="<?= base_url('libs/sweetalert2/sweetalert2.all.min.js') ?>"></script>

    <style>
        html { color-scheme: light; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #ffffff;
            color: #0f172a;
            -webkit-font-smoothing: antialiased;
        }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        .bg-grid-dark {
            background-image:
                linear-gradient(to right, rgba(148, 163, 184, 0.09) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(148, 163, 184, 0.09) 1px, transparent 1px);
            background-size: 40px 40px;
        }
        .auth-input {
            width: 100%;
            height: 40px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            padding: 0 12px;
            font-size: 13px;
            font-weight: 500;
            color: #0f172a;
            transition: border-color 120ms ease, box-shadow 120ms ease;
        }
        .auth-input::placeholder { color: #94a3b8; font-weight: 400; }
        .auth-input:hover { border-color: #94a3b8; }
        .auth-input:focus {
            outline: none;
            border-color: #1d4ed8;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.1);
        }
    </style>
</head>
<body class="min-h-screen bg-white text-slate-900 selection:bg-blue-100 selection:text-blue-900 overflow-x-hidden">

    <div class="min-h-screen flex flex-col lg:grid lg:grid-cols-12">

        <!-- LEFT COLUMN: LOGIN FORM -->
        <div class="flex-1 lg:col-span-7 flex flex-col justify-between px-4 sm:px-10 py-5 sm:py-8 bg-white">
            <!-- Top Bar -->
            <div class="flex items-center justify-between gap-3 max-w-xl w-full mx-auto">
                <div class="flex items-center gap-2 min-w-0 select-none">
                    <img src="<?= base_url($brandLogo) ?>" alt="<?= esc($brandName) ?>" class="h-7 w-7 object-contain shrink-0">
                    <span class="text-sm font-bold text-slate-950 tracking-tight truncate"><?= esc($brandName) ?></span>
                </div>
                <a href="<?= base_url('/') ?>" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-slate-200 text-xs font-medium text-slate-600 hover:text-blue-700 hover:border-blue-200 hover:bg-blue-50/50 transition shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    <span>Beranda</span>
                </a>
            </div>

            <!-- Centered Form Container -->
            <div class="w-full max-w-[400px] mx-auto my-8 sm:my-10">
                <div class="mb-6">
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-950 tracking-[-0.02em]">
                        Masuk ke Portal
                    </h1>
                    <p class="text-xs sm:text-[13px] text-slate-500 mt-1 leading-relaxed">
                        Selamat <span id="salamWaktu"><?= $salam ?></span>. Masukkan kredensial akun Anda untuk mengakses sistem analisa pembiayaan.
                    </p>
                </div>

                <!-- Flashdata Sukses -->
                <?php if (session()->getFlashdata('success')) : ?>
                    <div class="mb-4 px-3.5 py-2.5 bg-emerald-50 border border-emerald-200 rounded-md text-xs text-emerald-800 leading-relaxed">
                        <strong class="font-semibold text-emerald-900">Berhasil:</strong>
                        <?= esc((string) session()->getFlashdata('success')); ?>
                    </div>
                <?php endif; ?>

                <!-- Flashdata Error -->
                <?php if (session()->getFlashdata('error')) : ?>
                    <div class="mb-4 px-3.5 py-2.5 bg-rose-50 border border-rose-200 rounded-md text-xs text-rose-800 leading-relaxed">
                        <strong class="font-semibold text-rose-900">Gagal masuk:</strong>
                        <?= esc((string) session()->getFlashdata('error')); ?>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form id="loginForm" action="<?= base_url('auth/process') ?>" method="post" class="space-y-4">
                    <?= csrf_field() ?>

                    <div>
                        <label for="username" class="block text-xs font-medium text-slate-700 mb-1.5">
                            Username / ID Pegawai
                        </label>
                        <input
                            type="text"
                            name="username"
                            id="username"
                            value="<?= esc((string) (old('username') ?? '')) ?>"
                            class="auth-input"
                            placeholder="Masukkan username"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="password" class="block text-xs font-medium text-slate-700">
                                Kata Sandi
                            </label>
                            <button
                                type="button"
                                onclick="handleLupaSandi()"
                                class="text-xs font-medium text-blue-700 hover:text-blue-800 hover:underline cursor-pointer"
                            >
                                Lupa sandi?
                            </button>
                        </div>
                        <div class="relative">
                            <input
                                type="password"
                                name="password"
                                id="password"
                                class="auth-input pr-10"
                                placeholder="Masukkan kata sandi"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                onclick="togglePassword()"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-700 cursor-pointer"
                                title="Lihat/Sembunyikan Kata Sandi"
                                aria-label="Toggle password visibility"
                            >
                                <svg id="eye-icon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="pt-1">
                        <button
                            type="submit"
                            id="btnLogin"
                            class="w-full h-10 inline-flex items-center justify-center gap-2 bg-blue-700 hover:bg-blue-800 text-white text-xs sm:text-[13px] font-semibold rounded-md transition cursor-pointer"
                        >
                            <span id="btnText">Masuk ke Portal</span>
                            <svg id="btnArrow" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                            </svg>
                            <svg id="btnSpinner" class="hidden animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </button>
                    </div>
                </form>

                <!-- PANEL AKUN UJI COBA LENGKAP (11 AKUN OPERASIONAL) -->
                <div id="panelAkunSimulasi" class="mt-6 pt-5 border-t border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-1.5 mb-2.5">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="w-2 h-2 rounded-full bg-blue-600 animate-pulse shrink-0"></span>
                            <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Akun Simulasi (11 Akun)</span>
                        </div>
                        <span class="text-[11px] text-slate-500 font-medium">Klik untuk isi otomatis</span>
                    </div>

                    <!-- Role Switcher Tabs -->
                    <div class="grid grid-cols-3 gap-1 p-1 bg-slate-100 rounded-lg mb-2.5">
                        <button type="button" onclick="switchDemoTab('tab-reviewer', this)" class="demo-tab-btn w-full min-w-0 flex items-center justify-center px-1.5 sm:px-2 py-1.5 text-center text-[10px] sm:text-[11px] leading-tight font-bold rounded-md transition bg-white text-blue-700 shadow-xs cursor-pointer">
                            Reviewer (4)
                        </button>
                        <button type="button" onclick="switchDemoTab('tab-pengusul', this)" class="demo-tab-btn w-full min-w-0 flex items-center justify-center px-1.5 sm:px-2 py-1.5 text-center text-[10px] sm:text-[11px] leading-tight font-semibold rounded-md transition text-slate-600 hover:text-slate-900 cursor-pointer">
                            Pengusul (4)
                        </button>
                        <button type="button" onclick="switchDemoTab('tab-manajemen', this)" class="demo-tab-btn w-full min-w-0 flex items-center justify-center px-1.5 sm:px-2 py-1.5 text-center text-[10px] sm:text-[11px] leading-tight font-semibold rounded-md transition text-slate-600 hover:text-slate-900 cursor-pointer">
                            SLIK, CEO &amp; Admin
                        </button>
                    </div>

                    <!-- Tab 1: Reviewer (4 Akun) -->
                    <div id="tab-reviewer" class="demo-tab-content grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button type="button" onclick="quickFill('reviewer', 'reviewer123', 'Reviewer 1')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-blue-50/60 border border-slate-200 hover:border-blue-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded shrink-0">Reviewer 1</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-blue-600 truncate">reviewer</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Rian Hidayat, CRA</div>
                            <div class="text-[10px] text-slate-400 truncate">Senior Credit Reviewer</div>
                        </button>
                        <button type="button" onclick="quickFill('reviewer2', 'reviewer123', 'Reviewer 2')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-blue-50/60 border border-slate-200 hover:border-blue-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded shrink-0">Reviewer 2</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-blue-600 truncate">reviewer2</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Ratna Kusuma, CRP</div>
                            <div class="text-[10px] text-slate-400 truncate">Risk &amp; Compliance Reviewer</div>
                        </button>
                        <button type="button" onclick="quickFill('reviewer3', 'reviewer123', 'Reviewer 3')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-blue-50/60 border border-slate-200 hover:border-blue-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded shrink-0">Reviewer 3</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-blue-600 truncate">reviewer3</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Agus Setiawan, M.M.</div>
                            <div class="text-[10px] text-slate-400 truncate">Financial Analyst Reviewer</div>
                        </button>
                        <button type="button" onclick="quickFill('reviewer4', 'reviewer123', 'Reviewer 4')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-blue-50/60 border border-slate-200 hover:border-blue-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded shrink-0">Reviewer 4</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-blue-600 truncate">reviewer4</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Dewi Lestari, Ak.</div>
                            <div class="text-[10px] text-slate-400 truncate">Legal &amp; Agunan Reviewer</div>
                        </button>
                    </div>

                    <!-- Tab 2: Pengusul / AO (4 Akun) -->
                    <div id="tab-pengusul" class="demo-tab-content grid grid-cols-1 sm:grid-cols-2 gap-2 hidden">
                        <button type="button" onclick="quickFill('pengusul', 'pengusul123', 'Pengusul 1')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-emerald-50/60 border border-slate-200 hover:border-emerald-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded shrink-0">Pengusul 1</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-emerald-600 truncate">pengusul</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Budi Pratama, S.E.</div>
                            <div class="text-[10px] text-slate-400 truncate">Account Officer Komersil</div>
                        </button>
                        <button type="button" onclick="quickFill('pengusul2', 'pengusul123', 'Pengusul 2')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-emerald-50/60 border border-slate-200 hover:border-emerald-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded shrink-0">Pengusul 2</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-emerald-600 truncate">pengusul2</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Siti Rahmawati, S.E.</div>
                            <div class="text-[10px] text-slate-400 truncate">Account Officer Mikro/SME</div>
                        </button>
                        <button type="button" onclick="quickFill('pengusul3', 'pengusul123', 'Pengusul 3')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-emerald-50/60 border border-slate-200 hover:border-emerald-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded shrink-0">Pengusul 3</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-emerald-600 truncate">pengusul3</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Dedi Kurniawan, S.E.</div>
                            <div class="text-[10px] text-slate-400 truncate">Account Officer Konsumer</div>
                        </button>
                        <button type="button" onclick="quickFill('pengusul4', 'pengusul123', 'Pengusul 4')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-emerald-50/60 border border-slate-200 hover:border-emerald-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded shrink-0">Pengusul 4</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-emerald-600 truncate">pengusul4</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Maya Anggraini, S.M.</div>
                            <div class="text-[10px] text-slate-400 truncate">Account Officer Korporasi</div>
                        </button>
                    </div>

                    <!-- Tab 3: Manajemen (3 Akun) -->
                    <div id="tab-manajemen" class="demo-tab-content grid grid-cols-1 sm:grid-cols-3 gap-2 hidden">
                        <button type="button" onclick="quickFill('ceo', 'ceo123', 'CEO')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-purple-50/60 border border-slate-200 hover:border-purple-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded shrink-0">CEO</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-purple-600 truncate">ceo</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Dr. H. Hendra W.</div>
                            <div class="text-[10px] text-slate-400 truncate">Direktur Utama</div>
                        </button>
                        <button type="button" onclick="quickFill('slik', 'slik123', 'Petugas SLIK')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-cyan-50/60 border border-slate-200 hover:border-cyan-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-cyan-700 bg-cyan-50 px-1.5 py-0.5 rounded shrink-0">SLIK</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-cyan-600 truncate">slik</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Ahmad Fauzi</div>
                            <div class="text-[10px] text-slate-400 truncate">Verifikator SLIK</div>
                        </button>
                        <button type="button" onclick="quickFill('superadmin', 'admin123', 'Superadmin')" class="w-full min-w-0 overflow-hidden p-2.5 text-left bg-white hover:bg-rose-50/60 border border-slate-200 hover:border-rose-300 rounded-lg transition group cursor-pointer shadow-2xs">
                            <div class="flex items-center justify-between gap-1.5 min-w-0">
                                <span class="text-[10px] font-bold text-rose-700 bg-rose-50 px-1.5 py-0.5 rounded shrink-0">Admin</span>
                                <span class="text-[10px] font-mono text-slate-400 group-hover:text-rose-600 truncate">superadmin</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 truncate mt-1">Superadmin</div>
                            <div class="text-[10px] text-slate-400 truncate">Administrator</div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Bottom Copyright -->
            <div class="max-w-xl w-full mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-slate-400 pt-4 border-t border-slate-100">
                <span>&copy; <?= date('Y') ?> <?= esc($brandName) ?> &middot; <?= esc($brandLembaga) ?></span>
                <a href="<?= base_url('simulasi') ?>" class="text-slate-500 hover:text-blue-700 font-medium transition">Coba Simulasi Publik &rarr;</a>
            </div>
        </div>

        <!-- RIGHT COLUMN: ARCHITECTURAL BRAND RAIL (Desktop Only — Solid Corporate Blue) -->
        <aside class="hidden lg:flex lg:col-span-5 bg-blue-800 border-l border-blue-900 text-white relative overflow-hidden flex-col justify-between p-10 xl:p-12">
            <div class="absolute inset-0 bg-grid-dark pointer-events-none"></div>

            <div class="relative z-10 flex items-center justify-between gap-4 pb-5 border-b border-blue-700/60">
                <div class="flex items-center gap-3 min-w-0 select-none">
                    <div class="w-10 h-10 rounded-xl bg-white p-1.5 flex items-center justify-center shadow-sm ring-1 ring-white/20 shrink-0">
                        <img src="<?= base_url($brandLogo) ?>" alt="<?= esc($brandName) ?>" class="w-full h-full object-contain">
                    </div>
                    <div class="min-w-0 leading-tight">
                        <span class="block text-sm font-bold text-white tracking-tight truncate"><?= esc($brandName) ?></span>
                        <span class="block text-[11px] font-medium text-blue-200/85 truncate mt-0.5"><?= esc($brandSlogan) ?></span>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-md bg-blue-900/50 border border-blue-700/70 text-[11px] font-medium text-blue-100 shrink-0 truncate max-w-[180px]"><?= esc($brandLembaga) ?></span>
            </div>

            <div class="relative z-10 space-y-6 my-auto py-8">
                <div class="space-y-3">
                    <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-blue-900/60 border border-blue-700/70 text-[10px] font-semibold uppercase tracking-[0.14em] text-blue-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-300"></span>
                        <span>Portal Internal</span>
                    </div>
                    <h2 class="text-2xl font-bold text-white tracking-[-0.02em] leading-snug">
                        Satu alur kerja terpadu untuk persetujuan pembiayaan.
                    </h2>
                    <p class="text-[13px] text-blue-100/90 leading-relaxed">
                        <?= esc($brandName) ?> menyatukan pengajuan debitur, pengecekan SLIK, pembacaan rekening koran, dan keputusan komite dalam satu jejak audit yang transparan.
                    </p>
                </div>

                <!-- Minimalist Corporate Blue Workflow Ledger -->
                <div class="bg-blue-900/50 border border-blue-700/70 rounded-lg divide-y divide-blue-700/60 text-xs">
                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="text-[11px] font-semibold text-blue-300 tabular-nums">01</span>
                            <span class="font-semibold text-white">Pengusul</span>
                        </div>
                        <span class="text-[11px] text-blue-100/85 truncate">Input berkas, agunan &amp; mutasi</span>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="text-[11px] font-semibold text-blue-300 tabular-nums">02</span>
                            <span class="font-semibold text-white">Petugas SLIK</span>
                        </div>
                        <span class="text-[11px] text-blue-100/85 truncate">Verifikasi kolektibilitas &amp; KTP</span>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="text-[11px] font-semibold text-blue-300 tabular-nums">03</span>
                            <span class="font-semibold text-white">Reviewer</span>
                        </div>
                        <span class="text-[11px] text-blue-100/85 truncate">Analisa 5C, DSCR &amp; mitigasi</span>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="text-[11px] font-semibold text-white tabular-nums">04</span>
                            <span class="font-semibold text-white">Direktur / Komite</span>
                        </div>
                        <span class="text-[11px] text-blue-100/85 truncate">Keputusan final &amp; cetak A4</span>
                    </div>
                </div>
            </div>

            <div class="relative z-10 flex items-center justify-between text-[11px] text-blue-200/85 pt-4 border-t border-blue-700/60">
                <span><?= esc($brandEmail) ?></span>
                <span><?= esc($brandTelepon) ?></span>
            </div>
        </aside>

    </div>

    <script>
        // Sesuaikan salam waktu secara otomatis mengikuti jam lokal perangkat pengguna
        (function setSalamLokal() {
            const el = document.getElementById('salamWaktu');
            if (!el) return;
            const jam = new Date().getHours();
            let salam = 'malam';
            if (jam >= 4 && jam < 11) salam = 'pagi';
            else if (jam >= 11 && jam < 15) salam = 'siang';
            else if (jam >= 15 && jam < 18) salam = 'sore';
            el.textContent = salam;
        })();

        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>`;
            } else {
                passwordInput.type = 'password';
                eyeIcon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>`;
            }
        }

        function handleLupaSandi() {
            Swal.fire({
                title: 'Ajukan Reset Kata Sandi',
                html: `
                    <div class="text-left text-xs text-slate-600 space-y-3">
                        <p class="leading-relaxed">Masukkan <strong>Username</strong> dan <strong>Email terdaftar</strong> Anda. Permintaan akan dikirim ke Superadmin untuk direset ke sandi default dan dikembalikan kepada Anda.</p>
                        <div class="space-y-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Username</label>
                                <input id="reset_username" type="text" value="" autocomplete="off" placeholder="Contoh: pengusul" class="auth-input" style="background-color:#ffffff;color:#0f172a;">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Email Terdaftar</label>
                                <input id="reset_email" type="email" value="" autocomplete="off" placeholder="email@instansi.id" class="auth-input" style="background-color:#ffffff;color:#0f172a;">
                            </div>
                        </div>
                        <div class="text-[11px] text-slate-400 pt-1">
                            Kontak Admin IT: <a href="mailto:<?= esc($brandEmail) ?>" class="text-blue-700 hover:underline"><?= esc($brandEmail) ?></a> &middot; <?= esc($brandTelepon) ?>
                        </div>
                    </div>
                `,
                didOpen: () => {
                    const uEl = document.getElementById('reset_username');
                    const eEl = document.getElementById('reset_email');
                    if (uEl) {
                        uEl.value = '';
                        uEl.focus();
                    }
                    if (eEl) eEl.value = '';
                },
                showCancelButton: true,
                confirmButtonText: 'Kirim ke Superadmin',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#1D4ED8',
                cancelButtonColor: '#64748B',
                customClass: {
                    popup: 'rounded-lg',
                    confirmButton: 'rounded-md px-4 py-2 text-xs font-semibold',
                    cancelButton: 'rounded-md px-4 py-2 text-xs font-semibold'
                },
                preConfirm: () => {
                    const u = document.getElementById('reset_username')?.value?.trim() || '';
                    const e = document.getElementById('reset_email')?.value?.trim() || '';
                    if (!u || !e) {
                        Swal.showValidationMessage('Username dan Email terdaftar wajib diisi.');
                        return false;
                    }
                    const fd = new FormData();
                    fd.append('username', u);
                    fd.append('email', e);
                    return fetch('<?= base_url('auth/request-reset-password') ?>', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: fd
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (!res.status) {
                            Swal.showValidationMessage(res.message || 'Gagal mengirim permintaan.');
                            return false;
                        }
                        return res;
                    })
                    .catch(() => {
                        Swal.showValidationMessage('Koneksi gagal, silakan coba lagi.');
                        return false;
                    });
                }
            }).then(result => {
                if (result.isConfirmed && result.value) {
                    const loginUserInput = document.getElementById('username');
                    if (loginUserInput) loginUserInput.value = '';
                    Swal.fire({
                        icon: 'success',
                        title: 'Permintaan Terkirim',
                        text: result.value.message,
                        confirmButtonColor: '#1D4ED8'
                    });
                }
            });
        }

        function switchDemoTab(tabId, btn) {
            document.querySelectorAll('.demo-tab-content').forEach(el => el.classList.add('hidden'));
            const target = document.getElementById(tabId);
            if (target) target.classList.remove('hidden');

            document.querySelectorAll('.demo-tab-btn').forEach(b => {
                b.className = 'demo-tab-btn w-full min-w-0 flex items-center justify-center px-1.5 sm:px-2 py-1.5 text-center text-[10px] sm:text-[11px] leading-tight font-semibold rounded-md transition text-slate-600 hover:text-slate-900 cursor-pointer';
            });
            btn.className = 'demo-tab-btn w-full min-w-0 flex items-center justify-center px-1.5 sm:px-2 py-1.5 text-center text-[10px] sm:text-[11px] leading-tight font-bold rounded-md transition bg-white text-blue-700 shadow-xs cursor-pointer';
        }

        function quickFill(user, pass, label) {
            const u = document.getElementById('username');
            const p = document.getElementById('password');
            if (u && p) {
                u.value = user;
                p.value = pass;
                u.classList.add('ring-2', 'ring-blue-500');
                p.classList.add('ring-2', 'ring-blue-500');
                setTimeout(() => {
                    u.classList.remove('ring-2', 'ring-blue-500');
                    p.classList.remove('ring-2', 'ring-blue-500');
                }, 600);
            }
            const btn = document.getElementById('btnLogin');
            if (btn) btn.focus();
        }

        document.getElementById('loginForm').addEventListener('submit', function() {
            const btn = document.getElementById('btnLogin');
            const text = document.getElementById('btnText');
            const arrow = document.getElementById('btnArrow');
            const spinner = document.getElementById('btnSpinner');

            btn.style.pointerEvents = 'none';
            btn.classList.add('opacity-80');
            text.textContent = 'Memverifikasi...';
            if (arrow) arrow.classList.add('hidden');
            if (spinner) spinner.classList.remove('hidden');
        });

        <?php $inactiveAccount = session()->getFlashdata('inactive_account'); ?>
        <?php if (!empty($inactiveAccount) && is_array($inactiveAccount)) : ?>
        (function showInactiveAccountAlert() {
            const inactiveUser = <?= json_encode([
                'username'     => (string) ($inactiveAccount['username'] ?? ''),
                'nama_lengkap' => (string) ($inactiveAccount['nama_lengkap'] ?? ''),
                'email'        => (string) ($inactiveAccount['email'] ?? ''),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            if (!inactiveUser.username) return;

            const escText = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch]);

            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    icon: 'warning',
                    title: 'Akun Tidak Aktif',
                    html: `
                        <div class="text-left text-xs text-slate-600 space-y-3">
                            <p class="leading-relaxed">Akun <strong>@${escText(inactiveUser.username)}</strong> (${escText(inactiveUser.nama_lengkap)}) saat ini berstatus <strong>TIDAK AKTIF</strong> atau dinonaktifkan oleh Superadmin.</p>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Alasan / Catatan Aktivasi (Opsional)</label>
                                <input id="activate_reason" type="text" autocomplete="off" placeholder="Contoh: Mohon aktifkan kembali akun operasional saya" class="auth-input" style="background-color:#ffffff;color:#0f172a;">
                            </div>
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'Kirim ke Superadmin',
                    cancelButtonText: 'Tutup',
                    confirmButtonColor: '#1D4ED8',
                    cancelButtonColor: '#64748B',
                    preConfirm: () => {
                        const alasan = document.getElementById('activate_reason')?.value?.trim() || '';
                        const fd = new FormData();
                        fd.append('username', inactiveUser.username);
                        fd.append('email', inactiveUser.email || '');
                        fd.append('alasan', alasan);
                        return fetch('<?= base_url('auth/request-activation') ?>', {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            body: fd
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (!res.status) {
                                Swal.showValidationMessage(res.message || 'Gagal mengirim permintaan.');
                                return false;
                            }
                            return res;
                        })
                        .catch(() => {
                            Swal.showValidationMessage('Koneksi gagal, silakan coba lagi.');
                            return false;
                        });
                    }
                }).then(result => {
                    if (result.isConfirmed && result.value) {
                        const loginUserInput = document.getElementById('username');
                        if (loginUserInput) loginUserInput.value = '';
                        Swal.fire({
                            icon: 'success',
                            title: 'Permintaan Terkirim',
                            text: result.value.message,
                            confirmButtonColor: '#1D4ED8'
                        });
                    }
                });
            });
        })();
        <?php endif; ?>
    </script>
</body>
</html>
