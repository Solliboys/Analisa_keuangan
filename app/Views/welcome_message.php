<?php
    $namaWeb     = !empty($pengaturan_sistem['nama_aplikasi']) ? $pengaturan_sistem['nama_aplikasi'] : 'Credit Engine AI';
    $namaLembaga = !empty($pengaturan_sistem['nama_lembaga']) ? $pengaturan_sistem['nama_lembaga'] : 'Lembaga Pembiayaan';
    $logoWeb     = !empty($pengaturan_sistem['logo_aplikasi']) ? $pengaturan_sistem['logo_aplikasi'] : (is_file(FCPATH . 'img/logo-oap.png') ? 'img/logo-oap.png?v=2' : '');
    $sloganWeb   = !empty($pengaturan_sistem['slogan_aplikasi']) ? $pengaturan_sistem['slogan_aplikasi'] : 'Autonomous Credit Underwriting AI';
    $emailWeb    = !empty($pengaturan_sistem['email_lembaga']) ? $pengaturan_sistem['email_lembaga'] : 'info@otwkredit.id';
    $teleponWeb  = !empty($pengaturan_sistem['telepon_lembaga']) ? $pengaturan_sistem['telepon_lembaga'] : '(021) 5088-2900';
    $alamatWeb   = !empty($pengaturan_sistem['alamat_lembaga']) ? $pengaturan_sistem['alamat_lembaga'] : 'Financial Center, Jakarta Selatan';
    $modelAi     = !empty($pengaturan_ai['model_ai']) ? $pengaturan_ai['model_ai'] : 'Gemini AI';

    // Filter sanitasi bebas kata CAM dan BPR secara mutlak
    $namaWebBersih     = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $namaWeb));
    if (empty($namaWebBersih)) { $namaWebBersih = 'Credit Engine AI'; }

    $namaLembagaBersih = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $namaLembaga));
    if (empty($namaLembagaBersih)) { $namaLembagaBersih = 'Lembaga Pembiayaan'; }

    $sloganWebBersih   = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $sloganWeb));
    if (empty($sloganWebBersih)) { $sloganWebBersih = 'Autonomous Underwriting System'; }

    $alamatBersih      = trim(preg_replace('/\b(BPR|CAM)\b/i', '', $alamatWeb));
    $alamatBersih      = trim(preg_replace('/\s+/', ' ', $alamatBersih));
    if (empty($alamatBersih)) { $alamatBersih = 'Financial Center, Jakarta Selatan'; }

    $statKreditCount   = !empty($total_kredit) && $total_kredit > 0 ? number_format($total_kredit, 0, ',', '.') . '+' : '61.000+';
    $statPlafonTotal   = !empty($total_plafon) && $total_plafon > 0 ? 'Rp ' . number_format($total_plafon / 1000000000, 1, ',', '.') . ' Miliar' : 'Rp 48.5 Miliar';

    // WhatsApp Redirect Link Generator
    $teleponClean = preg_replace('/[^0-9]/', '', $teleponWeb);
    if (str_starts_with($teleponClean, '0')) {
        $waNumber = '62' . substr($teleponClean, 1);
    } elseif (str_starts_with($teleponClean, '62')) {
        $waNumber = $teleponClean;
    } else {
        $waNumber = '62' . $teleponClean;
    }
    $waPesan = urlencode('Halo ' . $namaLembagaBersih . ', saya ingin konsultasi mengenai sistem analisis kelayakan kredit.');
    $waUrl   = 'https://wa.me/' . $waNumber . '?text=' . $waPesan;

    if (!function_exists('landingSvgIcon')) {
        /** Render inline SVG icon agar tidak pernah tampil teks ligature Material Symbols saat refresh/offline. */
        function landingSvgIcon(string $name, string $class = 'w-4 h-4'): string
        {
            $paths = [
                'auto_awesome'   => '<path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/>',
                'arrow_forward'  => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
                'menu'           => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
                'close'          => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
                'bolt'           => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
                'play_circle'    => '<circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/>',
                'hub'            => '<circle cx="12" cy="12" r="2.5"/><circle cx="19" cy="5" r="2"/><circle cx="5" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="m13.8 10.2 3.7-3.7"/><path d="M10.2 10.2 6.5 6.5"/><path d="m10.2 13.8-3.7 3.7"/><path d="m13.8 13.8 3.7 3.7"/>',
                'verified'       => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m9 12 2 2 4-4"/>',
                'picture_as_pdf' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
                'check'          => '<path d="M20 6 9 17l-5-5"/>',
                'check_circle'   => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
                'expand_more'    => '<path d="m6 9 6 6 6-6"/>',
                'chat'           => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
                'verified_user'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
                'lock'           => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
                'speed'          => '<path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
                'mail'           => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
                'call'           => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
            ];
            $inner = $paths[$name] ?? $paths['check_circle'];
            return '<svg class="inline-block shrink-0 ' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">' . $inner . '</svg>';
        }
    }
?>
<!DOCTYPE html>
<html class="scroll-smooth overflow-x-hidden w-full max-w-full" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <meta content="web_standard" name="shell-type"/>
    <title><?= esc($namaWebBersih) ?> - Autonomous Underwriting AI &amp; Evaluasi 5C</title>
    <meta name="description" content="Platform Credit Engine dan Analisis Kelayakan Kredit modern berbasis AI 5C terintegrasi SLIK OJK untuk <?= esc($namaLembagaBersih) ?> dan Lembaga Keuangan.">

    <!-- Local Self-Hosted Fonts (Bebas CDN External Flash) -->
    <link rel="stylesheet" href="<?= base_url('fonts/plus-jakarta-sans/plus-jakarta-sans.css') ?>">
    <link rel="shortcut icon" type="image/png" href="<?= !empty($logoWeb) ? base_url($logoWeb) : base_url('favicon.ico') ?>">

    <!-- TAILWIND LOKAL & ASSETS EKSTERNAL (Tersinkron & Terpisah Bersih) -->
    <link rel="stylesheet" href="<?= base_url('css/tailwind.min.css?v=' . (@filemtime(FCPATH . 'css/tailwind.min.css') ?: 1)) ?>">
    <script src="<?= base_url('js/landing.js?v=' . (@filemtime(FCPATH . 'js/landing.js') ?: 1)) ?>"></script>
    <link rel="stylesheet" href="<?= base_url('css/landing.css?v=' . (@filemtime(FCPATH . 'css/landing.css') ?: 1)) ?>">
</head>
<body class="bg-[#fafcff] text-slate-900 antialiased overflow-x-hidden w-full max-w-full selection:bg-brand-500/10 selection:text-brand-600">

<!-- Ambient Light Mesh Background -->
<div class="pointer-events-none fixed inset-0 z-0 overflow-hidden">
    <!-- Soft top center illumination -->
    <div class="absolute -top-32 left-1/2 -translate-x-1/2 w-[1200px] h-[550px] bg-gradient-to-b from-blue-100/50 via-sky-50/30 to-transparent rounded-[100%] blur-3xl animate-pulse-glow"></div>
    <!-- Bottom-left intense cyan/vibrant blue atmospheric glow -->
    <div class="absolute top-[480px] -left-36 w-[580px] h-[580px] bg-gradient-to-tr from-cyan-400/35 via-blue-500/25 to-transparent rounded-full blur-[130px]"></div>
    <!-- Bottom-right soft purple / violet atmospheric glow -->
    <div class="absolute top-[520px] -right-36 w-[600px] h-[600px] bg-gradient-to-tl from-indigo-400/25 via-purple-300/25 to-transparent rounded-full blur-[140px]"></div>
    <!-- Mid-canvas ambient fill -->
    <div class="absolute top-[1600px] -left-48 w-[500px] h-[500px] bg-blue-50/60 rounded-full blur-[140px]"></div>
</div>

<!-- STICKY HEADER -->
<header class="fixed top-0 inset-x-0 z-50 bg-white/85 backdrop-blur-md border-b border-slate-100 transition-all">
    <div class="max-w-7xl mx-auto h-16 sm:h-20 px-3.5 sm:px-8 flex items-center justify-between">
        <!-- Logo & Dynamic Brand Identity -->
        <div class="flex items-center gap-2 sm:gap-3 shrink min-w-0 pr-1 sm:pr-0 select-none">
            <?php if (!empty($logoWeb)): ?>
                <img src="<?= base_url($logoWeb) ?>" alt="<?= esc($namaWebBersih) ?>" class="h-8 sm:h-10 w-auto max-w-[120px] sm:max-w-[150px] object-contain rounded-lg sm:rounded-xl shadow-2xs shrink-0">
            <?php else: ?>
                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-2xl bg-gradient-to-tr from-blue-600 to-sky-400 flex items-center justify-center text-white shadow-md shadow-blue-500/20 shrink-0">
                    <?= landingSvgIcon('auto_awesome', 'w-[18px] h-[18px] sm:w-[22px] sm:h-[22px]') ?>
                </div>
            <?php endif; ?>
            <div class="flex flex-col text-left min-w-0">
                <span class="text-xs sm:text-[17px] font-extrabold tracking-tight text-slate-900 leading-tight truncate max-w-[150px] sm:max-w-none"><?= esc($namaWebBersih) ?><span class="text-blue-600">.</span></span>
                <span class="hidden sm:block text-[9px] sm:text-[11px] font-semibold tracking-wider text-slate-400 uppercase truncate max-w-[160px] sm:max-w-none"><?= esc($sloganWebBersih) ?></span>
            </div>
        </div>

        <!-- Center Navigation Desktop (Tanpa Kotak Abu-abu) -->
        <nav class="hidden md:flex items-center gap-6 lg:gap-8">
            <a class="text-sm font-semibold text-slate-600 hover:text-blue-600 transition-colors" href="#fitur">Fitur &amp; Keunggulan</a>
            <a class="text-sm font-semibold text-slate-600 hover:text-blue-600 transition-colors" href="#alur-kerja">Alur Kerja</a>
            <a class="text-sm font-semibold text-slate-600 hover:text-blue-600 transition-colors" href="#faq">FAQ</a>
            <a class="text-sm font-semibold text-slate-600 hover:text-blue-600 transition-colors" href="#kontak">Kontak</a>
        </nav>

        <!-- Right Header Actions (Login & Mobile Hamburger) -->
        <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
            <a class="inline-flex items-center gap-1 px-3 py-1.5 sm:px-5 sm:py-2.5 rounded-full bg-white hover:bg-blue-50 text-blue-600 hover:text-blue-700 border border-blue-200/90 font-bold text-xs sm:text-sm transition-all duration-200 shadow-xs hover:shadow-sm shrink-0" href="<?= base_url('auth') ?>">
                <span>Login</span>
                <?= landingSvgIcon('arrow_forward', 'w-3.5 h-3.5 sm:w-4 sm:h-4') ?>
            </a>
            <!-- Mobile Navigation Toggle Button -->
            <button type="button" onclick="toggleMobileMenu()" class="md:hidden p-1.5 sm:p-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer shrink-0" aria-label="Toggle Mobile Menu">
                <span id="mobileMenuIconOpen"><?= landingSvgIcon('menu', 'w-6 h-6') ?></span>
                <span id="mobileMenuIconClose" class="hidden"><?= landingSvgIcon('close', 'w-6 h-6') ?></span>
            </button>
        </div>
    </div>

    <!-- Mobile Navigation Drawer -->
    <div id="mobileMenu" class="hidden md:hidden bg-white/95 backdrop-blur-xl border-b border-slate-200 px-4 py-3 shadow-xl transition-all">
        <nav class="flex flex-col space-y-1">
            <a class="px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition-colors" href="#fitur" onclick="toggleMobileMenu(false)">Fitur &amp; Keunggulan</a>
            <a class="px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition-colors" href="#alur-kerja" onclick="toggleMobileMenu(false)">Alur Kerja</a>
            <a class="px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition-colors" href="#faq" onclick="toggleMobileMenu(false)">FAQ</a>
            <a class="px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition-colors" href="#kontak" onclick="toggleMobileMenu(false)">Kontak</a>
            <div class="pt-2 mt-1 border-t border-slate-100">
                <a class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-bold text-xs shadow-xs" href="<?= base_url('auth') ?>">
                    <span>Masuk ke Akun (Login)</span>
                    <?= landingSvgIcon('arrow_forward', 'w-4 h-4') ?>
                </a>
            </div>
        </nav>
    </div>
</header>

<main class="relative z-10 pt-16 sm:pt-32 overflow-x-hidden w-full max-w-full">
    <!-- HERO SECTION WITH INSPIRATION GRAPHICS & FLOATING METRIC CARDS -->
    <section class="max-w-7xl mx-auto px-4 sm:px-8 pt-2 sm:pt-6 pb-10 sm:pb-20 text-center flex flex-col items-center relative overflow-hidden w-full">
        <!-- Top Pill Tag -->
        <div class="inline-flex items-center justify-center gap-1.5 px-3 py-1 sm:px-4 sm:py-1.5 rounded-full bg-blue-50/80 border border-blue-200/80 text-blue-700 shadow-2xs mb-2.5 sm:mb-6 cursor-default mx-auto max-w-full">
            <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full bg-blue-600 animate-pulse shrink-0"></span>
            <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-center">Engine AI 5C &bull; Autonomous Underwriting</span>
        </div>

        <!-- Main Headline -->
        <h1 class="text-xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-slate-900 max-w-3xl leading-snug sm:leading-tight mb-2 sm:mb-4 text-center mx-auto px-1">
            Ubah Analisis Kredit Manual Menjadi <span class="bg-gradient-to-r from-blue-600 via-sky-500 to-indigo-600 bg-clip-text text-transparent">Presisi &amp; Otomatis</span>
        </h1>

        <!-- Subheadline (Ringkas & Padat) -->
        <p class="text-xs sm:text-base text-slate-500 max-w-xl leading-relaxed mb-4 sm:mb-6 px-1 sm:px-0 text-center mx-auto">
            Scoring 5C instan dan analisis SLIK OJK real-time untuk keputusan kredit yang cepat dan presisi.
        </p>

        <!-- CTA Buttons -->
        <div class="relative z-20 flex flex-col sm:flex-row items-center justify-center gap-2 sm:gap-3.5 mb-5 sm:mb-8 w-full sm:w-auto px-4 sm:px-0 max-w-xs sm:max-w-none mx-auto">
            <a class="w-full sm:w-auto px-5 sm:px-7 py-2.5 sm:py-3.5 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs sm:text-base transition-all duration-200 shadow-md shadow-blue-500/25 hover:shadow-blue-500/40 flex items-center justify-center gap-2 group cursor-pointer text-center" href="<?= base_url('simulasi') ?>">
                <span>Uji Coba Simulasi</span>
                <?= landingSvgIcon('bolt', 'w-4 h-4 sm:w-[18px] sm:h-[18px] group-hover:translate-x-1 transition-transform') ?>
            </a>
            <a class="w-full sm:w-auto px-5 sm:px-6 py-2 sm:py-3 rounded-full bg-white text-slate-700 hover:text-blue-600 border border-slate-200/90 hover:border-slate-300 font-semibold text-xs sm:text-base transition-all shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer text-center" href="#alur-kerja">
                <?= landingSvgIcon('play_circle', 'w-[18px] h-[18px] sm:w-5 sm:h-5 text-slate-400') ?>
                <span>Alur Kerja</span>
            </a>
        </div>

        <!-- HERO VISUAL COMPOSITION: RESPONSIVE & NON-OVERLAPPING -->
        <div class="relative w-full max-w-6xl mt-2 min-h-0 sm:min-h-[480px] lg:min-h-[580px] flex items-center justify-center mx-auto">
            <!-- SVG CURVED CONNECTING LINES (Desktop Only) -->
            <svg class="absolute inset-0 w-full h-full pointer-events-none hidden xl:block z-10" fill="none" viewbox="0 0 1152 580" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <lineargradient gradientunits="userSpaceOnUse" id="curveGradLeftTop" x1="576" x2="160" y1="20" y2="70">
                        <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.5"></stop>
                        <stop offset="100%" stop-color="#93c5fd" stop-opacity="0.15"></stop>
                    </lineargradient>
                    <lineargradient gradientunits="userSpaceOnUse" id="curveGradLeftBottom" x1="576" x2="180" y1="20" y2="380">
                        <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.6"></stop>
                        <stop offset="100%" stop-color="#38bdf8" stop-opacity="0.2"></stop>
                    </lineargradient>
                    <lineargradient gradientunits="userSpaceOnUse" id="curveGradRightTop" x1="576" x2="990" y1="20" y2="75">
                        <stop offset="0%" stop-color="#6366f1" stop-opacity="0.6"></stop>
                        <stop offset="100%" stop-color="#c084fc" stop-opacity="0.15"></stop>
                    </lineargradient>
                    <lineargradient gradientunits="userSpaceOnUse" id="curveGradRightBottom" x1="576" x2="970" y1="20" y2="380">
                        <stop offset="0%" stop-color="#6366f1" stop-opacity="0.5"></stop>
                        <stop offset="100%" stop-color="#818cf8" stop-opacity="0.2"></stop>
                    </lineargradient>
                </defs>
                <path d="M 576 25 C 480 25, 290 40, 190 75" stroke="url(#curveGradLeftTop)" stroke-dasharray="3 3" stroke-width="1.8"></path>
                <path d="M 576 25 C 440 50, 240 180, 180 380" stroke="url(#curveGradLeftBottom)" stroke-linecap="round" stroke-width="2"></path>
                <path d="M 576 25 C 670 25, 860 40, 960 75" stroke="url(#curveGradRightTop)" stroke-dasharray="3 3" stroke-width="1.8"></path>
                <path d="M 576 25 C 710 50, 910 180, 970 380" stroke="url(#curveGradRightBottom)" stroke-linecap="round" stroke-width="2"></path>
                <circle cx="190" cy="75" fill="#3b82f6" r="3.5"></circle>
                <circle cx="180" cy="380" fill="#38bdf8" r="3.5"></circle>
                <circle cx="960" cy="75" fill="#a855f7" r="3.5"></circle>
                <circle cx="970" cy="380" fill="#6366f1" r="3.5"></circle>
            </svg>

            <!-- AMBIENT BACKDROPS -->
            <div class="absolute inset-0 overflow-hidden pointer-events-none -z-10">
                <div class="absolute -left-12 bottom-4 w-72 h-72 bg-gradient-to-tr from-cyan-400/40 via-sky-400/30 to-transparent rounded-full blur-3xl"></div>
                <div class="absolute -right-12 bottom-4 w-72 h-72 bg-gradient-to-tl from-purple-400/35 via-indigo-400/25 to-transparent rounded-full blur-3xl"></div>
            </div>

            <!-- FLOATING CARD 1: TOP LEFT -->
            <div class="absolute -top-6 left-0 xl:-left-8 z-30 animate-float-slow hidden lg:flex">
                <div class="glass-card rounded-2xl px-4 py-3 flex items-center gap-3.5 shadow-lg border border-slate-200/90 transition-all hover:scale-105">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-amber-400 via-rose-500 to-indigo-600 flex items-center justify-center text-white shadow-sm shrink-0">
                        <?= landingSvgIcon('hub', 'w-5 h-5') ?>
                    </div>
                    <div class="text-left">
                        <div class="text-[11px] font-semibold text-slate-500 leading-tight">Total Fasilitas Teranalisis</div>
                        <div class="text-base font-extrabold text-slate-900 tracking-tight"><?= esc($statKreditCount) ?> <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded-full">100% SLIK</span></div>
                    </div>
                </div>
            </div>

            <!-- FLOATING CARD 2: TOP RIGHT -->
            <div class="absolute -top-6 right-0 xl:-right-8 z-30 animate-float-medium hidden lg:flex">
                <div class="glass-card rounded-2xl px-4 py-3 flex items-center gap-3.5 shadow-lg border border-slate-200/90 transition-all hover:scale-105">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-purple-500 to-pink-500 flex items-center justify-center text-white shadow-sm shrink-0">
                        <?= landingSvgIcon('verified', 'w-5 h-5') ?>
                    </div>
                    <div class="text-left">
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-extrabold text-slate-900">Komite Approval</span>
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        </div>
                        <div class="text-[11px] text-slate-500">Four-Eyes Principle</div>
                        <div class="flex items-center gap-1 mt-1">
                            <span class="h-1.5 w-8 bg-blue-500 rounded-full"></span>
                            <span class="h-1.5 w-4 bg-indigo-300 rounded-full"></span>
                            <span class="text-[9px] font-bold text-slate-400">Reviewer &amp; CEO</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- FLOATING CARD 3: BOTTOM LEFT -->
            <div class="absolute bottom-4 left-0 xl:-left-12 z-30 animate-float-medium hidden xl:block">
                <div class="glass-card rounded-2xl p-4 w-56 text-left transition-all hover:scale-105">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold text-slate-800">Total Plafon Terkalkulasi</span>
                        <span class="text-[10px] font-semibold text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full">Agregat</span>
                    </div>
                    <div class="h-16 flex items-end justify-between gap-2 px-1">
                        <div class="w-3.5 bg-purple-200 rounded-t-md h-[45%]"></div>
                        <div class="w-3.5 bg-purple-300 rounded-t-md h-[70%]"></div>
                        <div class="w-3.5 bg-purple-200 rounded-t-md h-[55%]"></div>
                        <div class="w-3.5 bg-gradient-to-t from-blue-600 to-sky-400 rounded-t-md h-[90%] shadow-sm"></div>
                        <div class="w-3.5 bg-purple-200 rounded-t-md h-[60%]"></div>
                        <div class="w-3.5 bg-purple-300 rounded-t-md h-[80%]"></div>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-[11px] font-bold mt-2">
                        <span class="text-slate-400">Volume Plafon</span>
                        <span class="text-emerald-600 flex items-center gap-0.5"><?= esc($statPlafonTotal) ?></span>
                    </div>
                </div>
            </div>

            <!-- FLOATING CARD 4: BOTTOM RIGHT -->
            <div class="absolute bottom-4 right-0 xl:-right-12 z-30 animate-float-slow hidden xl:block">
                <div class="glass-card rounded-2xl p-4 w-56 text-left relative transition-all hover:scale-105">
                    <div class="absolute -top-3.5 -right-2 bg-white border border-slate-200/80 rounded-xl px-2.5 py-1 shadow-md flex items-center gap-1.5">
                        <div class="text-[9px] text-slate-400 font-bold uppercase">Akurasi Scoring</div>
                        <div class="text-xs font-black text-blue-600">99.4%</div>
                    </div>
                    <div class="text-xs font-bold text-slate-800 mb-2">Profil Risiko Portofolio</div>
                    <div class="flex items-center gap-2.5">
                        <div class="relative w-12 h-12 shrink-0">
                            <svg class="w-full h-full transform -rotate-90" viewbox="0 0 36 36">
                                <circle cx="18" cy="18" fill="none" r="14" stroke="#e2e8f0" stroke-width="4"></circle>
                                <circle cx="18" cy="18" fill="none" r="14" stroke="#2563eb" stroke-dasharray="88 100" stroke-dashoffset="0" stroke-width="4"></circle>
                                <circle cx="18" cy="18" fill="none" r="14" stroke="#c084fc" stroke-dasharray="12 100" stroke-dashoffset="-88" stroke-width="4"></circle>
                            </svg>
                            <div class="absolute inset-0 flex items-center justify-center">
                                <span class="text-[9px] font-extrabold text-slate-800">Kol 1</span>
                            </div>
                        </div>
                        <div class="space-y-0.5">
                            <div class="flex items-center gap-1.5 text-[10px] font-semibold text-slate-600">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span> 94% Lancar
                            </div>
                            <div class="flex items-center gap-1.5 text-[10px] font-semibold text-slate-600">
                                <span class="w-1.5 h-1.5 rounded-full bg-purple-400"></span> NPL &lt; 0.8%
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MAIN CENTER CARD: DATA ANALYTICS & SCORING TREND -->
            <div class="w-full max-w-xl sm:max-w-2xl bg-white/95 backdrop-blur-xl rounded-2xl sm:rounded-3xl border border-slate-200/90 p-3.5 sm:p-8 shadow-card relative z-20 text-left mx-auto">
                <!-- Header of Mockup Card -->
                <div class="flex items-center justify-between pb-2.5 sm:pb-4 border-b border-slate-100 gap-2">
                    <div>
                        <div class="text-[9px] sm:text-[11px] font-bold text-blue-600 uppercase tracking-wider">AI Credit Engine Dashboard</div>
                        <h3 class="text-xs sm:text-xl font-extrabold text-slate-900 leading-tight">Data Analytics &amp; Scoring 5C Trend</h3>
                    </div>
                    <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full bg-emerald-50 text-emerald-700 text-[9px] sm:text-xs font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span> Live
                        </span>
                        <span class="px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-lg bg-slate-100 text-slate-700 text-[10px] sm:text-xs font-bold border border-slate-200 hidden sm:inline-block">
                            Simulasi Debitur 5C
                        </span>
                    </div>
                </div>

                <!-- Multi-line Smooth Wave Chart SVG with Tooltip -->
                <div class="relative mt-3 sm:mt-5 pt-1 sm:pt-2">
                    <!-- Axis Labels -->
                    <div class="absolute left-0 top-0 bottom-5 sm:bottom-6 flex flex-col justify-between text-[8px] sm:text-[10px] font-semibold text-slate-400 pr-1 sm:pr-2">
                        <span>100</span>
                        <span>75</span>
                        <span>50</span>
                        <span>25</span>
                        <span>0</span>
                    </div>
                    <!-- Wave Lines Area -->
                    <div class="ml-4 sm:ml-7 relative h-28 sm:h-52">
                        <div class="absolute inset-0 flex flex-col justify-between pointer-events-none">
                            <div class="border-b border-slate-100 w-full"></div>
                            <div class="border-b border-slate-100 w-full"></div>
                            <div class="border-b border-slate-100 w-full"></div>
                            <div class="border-b border-slate-100 w-full"></div>
                            <div class="border-b border-slate-100 w-full"></div>
                        </div>
                        <svg class="w-full h-full overflow-visible" preserveaspectratio="none" viewbox="0 0 500 200">
                            <defs>
                                <lineargradient id="areaGradientPrimary" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.25"></stop>
                                    <stop offset="100%" stop-color="#3b82f6" stop-opacity="0.0"></stop>
                                </lineargradient>
                                <lineargradient id="waveStroke1" x1="0" x2="1" y1="0" y2="0">
                                    <stop offset="0%" stop-color="#38bdf8"></stop>
                                    <stop offset="50%" stop-color="#2563eb"></stop>
                                    <stop offset="100%" stop-color="#6366f1"></stop>
                                </lineargradient>
                            </defs>
                            <path d="M 0 170 C 40 160, 70 140, 110 130 C 150 120, 180 80, 220 90 C 260 100, 280 40, 320 35 C 360 30, 400 90, 440 70 C 470 55, 490 50, 500 45 L 500 200 L 0 200 Z" fill="url(#areaGradientPrimary)"></path>
                            <path d="M 0 170 C 40 160, 70 140, 110 130 C 150 120, 180 80, 220 90 C 260 100, 280 40, 320 35 C 360 30, 400 90, 440 70 C 470 55, 490 50, 500 45" fill="none" stroke="url(#waveStroke1)" stroke-linecap="round" stroke-width="3.5"></path>
                            <path d="M 0 185 C 50 180, 90 165, 130 155 C 170 145, 200 130, 240 140 C 280 150, 310 115, 350 110 C 390 105, 420 145, 460 125 C 480 115, 495 105, 500 100" fill="none" stroke="#38bdf8" stroke-linecap="round" stroke-opacity="0.8" stroke-width="2.5"></path>
                            <circle cx="320" cy="35" fill="#ffffff" r="5.5" stroke="#2563eb" stroke-width="3"></circle>
                        </svg>

                        <!-- Floating Tooltip Pill -->
                        <div class="absolute left-[64%] top-1 -translate-x-1/2 -translate-y-full mb-1">
                            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 text-white px-2.5 sm:px-3 py-1 rounded-lg sm:rounded-xl shadow-lg flex items-center gap-1 sm:gap-1.5 text-[9px] sm:text-xs font-bold whitespace-nowrap">
                                <span>Score: 88.0 (Grade A)</span>
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                            </div>
                            <div class="w-2.5 h-2.5 bg-indigo-600 transform rotate-45 mx-auto -mt-1 rounded-xs"></div>
                        </div>
                    </div>
                </div>

                <!-- Quick Micro Stats Grid inside card -->
                <div class="mt-2.5 sm:mt-4 pt-2.5 sm:pt-4 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-4 gap-1.5 sm:gap-3 text-left">
                    <div class="bg-slate-50 p-1.5 sm:p-2.5 rounded-lg sm:rounded-xl border border-slate-100">
                        <span class="text-[8px] sm:text-[10px] text-slate-400 uppercase font-bold block truncate">Plafon Diajukan</span>
                        <span class="text-[11px] sm:text-sm font-extrabold text-slate-900 block truncate">Rp 250 Juta</span>
                    </div>
                    <div class="bg-slate-50 p-1.5 sm:p-2.5 rounded-lg sm:rounded-xl border border-slate-100">
                        <span class="text-[8px] sm:text-[10px] text-slate-400 uppercase font-bold block truncate">SLIK OJK</span>
                        <span class="text-[11px] sm:text-sm font-extrabold text-emerald-600 block truncate">Kol 1 (Lancar)</span>
                    </div>
                    <div class="bg-slate-50 p-1.5 sm:p-2.5 rounded-lg sm:rounded-xl border border-slate-100">
                        <span class="text-[8px] sm:text-[10px] text-slate-400 uppercase font-bold block truncate">Rasio DSCR</span>
                        <span class="text-[11px] sm:text-sm font-extrabold text-blue-600 block truncate">1.62x Sehat</span>
                    </div>
                    <div class="bg-slate-50 p-1.5 sm:p-2.5 rounded-lg sm:rounded-xl border border-slate-100">
                        <span class="text-[8px] sm:text-[10px] text-slate-400 uppercase font-bold block truncate">Rekomendasi</span>
                        <span class="text-[11px] sm:text-sm font-extrabold text-emerald-600 block truncate">Disetujui Penuh</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile Floating Highlights Carousel -->
        <div class="w-full max-w-xl sm:max-w-2xl mt-3 sm:mt-4 grid grid-cols-2 gap-2.5 sm:gap-3 xl:hidden mx-auto">
            <div class="glass-card rounded-xl sm:rounded-2xl p-2.5 sm:p-3 text-left">
                <div class="text-[9px] sm:text-[10px] text-slate-400 font-bold uppercase truncate">Total Fasilitas</div>
                <div class="text-xs sm:text-sm font-extrabold text-slate-900 mt-0.5 truncate"><?= esc($statKreditCount) ?></div>
            </div>
            <div class="glass-card rounded-xl sm:rounded-2xl p-2.5 sm:p-3 text-left">
                <div class="text-[9px] sm:text-[10px] text-slate-400 font-bold uppercase truncate">Portofolio Sehat</div>
                <div class="text-xs sm:text-sm font-extrabold text-emerald-600 mt-0.5 truncate">94% Lancar</div>
            </div>
        </div>

        <!-- Bottom Micro Metrics Strip -->
        <div class="w-full max-w-4xl mt-8 sm:mt-12 pt-5 sm:pt-6 border-t border-slate-200/70 grid grid-cols-2 sm:grid-cols-4 gap-2.5 sm:gap-4 text-center">
            <div class="p-1 sm:p-2">
                <div class="text-[10px] sm:text-xs text-slate-400 font-semibold uppercase truncate">Waktu Analisis</div>
                <div class="text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">&lt; 10 Detik</div>
            </div>
            <div class="p-1 sm:p-2">
                <div class="text-[10px] sm:text-xs text-slate-400 font-semibold uppercase truncate">DSCR Otomatis</div>
                <div class="text-base sm:text-lg font-extrabold text-blue-600 mt-0.5">1.62x Sehat</div>
            </div>
            <div class="p-1 sm:p-2">
                <div class="text-[10px] sm:text-xs text-slate-400 font-semibold uppercase truncate">Coverage Agunan</div>
                <div class="text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">150% Tercover</div>
            </div>
            <div class="p-1 sm:p-2">
                <div class="text-[10px] sm:text-xs text-slate-400 font-semibold uppercase truncate">Kepatuhan</div>
                <div class="text-base sm:text-lg font-extrabold text-emerald-600 mt-0.5">Standar OJK</div>
            </div>
        </div>
    </section>

    <!-- SECTION: FITUR & KEUNGGULAN (UNIFIED) -->
    <section class="max-w-7xl mx-auto px-4 sm:px-8 py-10 sm:py-16 relative scroll-mt-20 sm:scroll-mt-24" id="fitur">
        <div class="text-center max-w-2xl mx-auto mb-8 sm:mb-12">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold uppercase tracking-wider mb-2.5 sm:mb-3">
                <span>Fitur &amp; Keunggulan</span>
            </div>
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight">
                Evaluasi 5C Presisi: <span class="bg-gradient-to-r from-blue-600 via-sky-500 to-indigo-600 bg-clip-text text-transparent">Manual vs Engine AI</span>
            </h2>
            <p class="text-slate-500 text-xs sm:text-sm mt-2 sm:mt-2.5 leading-relaxed">
                Analisis risiko komprehensif dalam hitungan detik. Tingkatkan efisiensi analisa kredit hingga 95% dengan audit trail kepatuhan lengkap.
            </p>
        </div>
        <!-- Bento Cards Grid (3 Kolom Utama Sesuai Sistem Aktual) -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
            <!-- Card 1: SLIK OJK & Verifikasi Yuridis -->
            <div class="bg-white/80 backdrop-blur border border-slate-200/90 rounded-2xl sm:rounded-3xl p-4 sm:p-6 flex flex-col justify-between shadow-card hover:shadow-xl hover:border-blue-300 transition-all">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-blue-600 mb-1.5">Pilar 01 • Character &amp; Legal</div>
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mb-1.5">Verifikasi SLIK OJK &amp; Cek Hukum MA</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Cek riwayat baki debet, status kolektibilitas, dan perkara hukum debitur.
                    </p>
                </div>
                <div class="bg-slate-50 rounded-xl sm:rounded-2xl p-3.5 sm:p-4 border border-slate-200/80 shadow-sm flex flex-col gap-2.5 sm:gap-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Status Kolektibilitas</span>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-600 text-[11px] font-bold">Kol 1 (Lancar)</span>
                    </div>
                    <div class="space-y-1.5 sm:space-y-2">
                        <div class="flex items-center justify-between text-xs py-1 border-b border-slate-200">
                            <span class="text-slate-500">Baki Debet Aktif</span>
                            <span class="font-semibold text-slate-800">Rp 120.000.000</span>
                        </div>
                        <div class="flex items-center justify-between text-xs py-1">
                            <span class="text-slate-500">Cek Sengketa MA/SIPP</span>
                            <span class="font-bold text-emerald-600">Bersih (0 Perkara)</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Financial Ratio & Rekening Koran -->
            <div class="bg-white/80 backdrop-blur border border-slate-200/90 rounded-2xl sm:rounded-3xl p-4 sm:p-6 flex flex-col justify-between shadow-card hover:shadow-xl hover:border-blue-300 transition-all">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-blue-600 mb-1.5">Pilar 02 • Capacity &amp; Cashflow</div>
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mb-1.5">Analisis Rekening Koran &amp; DSCR</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Kalkulasi otomatis rasio DSCR, DSR, dan mutasi kas debitur.
                    </p>
                </div>
                <div class="bg-slate-50 rounded-xl sm:rounded-2xl p-3.5 sm:p-4 border border-slate-200/80 shadow-sm flex flex-col gap-2.5 sm:gap-3">
                    <div class="flex justify-between items-center text-xs">
                        <span class="text-slate-500 font-medium">DSCR Target Threshold</span>
                        <span class="font-extrabold text-blue-600">1.62x (Sehat &gt; 1.3x)</span>
                    </div>
                    <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden">
                        <div class="bg-blue-500 h-full rounded-full w-[82%]"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-1 text-center">
                        <div class="bg-white p-2 rounded-lg border border-slate-100">
                            <span class="text-[9px] sm:text-[10px] text-slate-400 block uppercase font-bold">Saldo Rata-rata</span>
                            <span class="text-xs sm:text-sm font-extrabold text-slate-800">Rp 48.5 Jt/bln</span>
                        </div>
                        <div class="bg-white p-2 rounded-lg border border-slate-100">
                            <span class="text-[9px] sm:text-[10px] text-slate-400 block uppercase font-bold">Arus Kas Riil</span>
                            <span class="text-xs sm:text-sm font-extrabold text-emerald-600">Surplus Aktif</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 3: Agunan & Ekspor Laporan Komite -->
            <div class="bg-white/80 backdrop-blur border border-slate-200/90 rounded-2xl sm:rounded-3xl p-4 sm:p-6 flex flex-col justify-between shadow-card hover:shadow-xl hover:border-blue-300 transition-all">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-blue-600 mb-1.5">Pilar 03 • Collateral &amp; Output</div>
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mb-1.5">Taksasi Agunan &amp; Laporan PDF</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Penilaian likuidasi agunan, LTV, dan cetak laporan PDF komite.
                    </p>
                </div>
                <div class="bg-slate-50 rounded-xl sm:rounded-2xl p-3.5 sm:p-4 border border-slate-200/80 shadow-sm flex flex-col gap-2.5 sm:gap-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Rasio Coverage Agunan</span>
                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-600 text-[11px] font-bold">150.0% (LTV 66.7%)</span>
                    </div>
                    <div class="flex items-center gap-2.5 sm:gap-3 pt-1 border-t border-slate-200">
                        <div class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                            <?= landingSvgIcon('picture_as_pdf', 'w-[18px] h-[18px] sm:w-5 sm:h-5') ?>
                        </div>
                        <div class="text-left">
                            <span class="text-xs font-bold text-slate-800 block">Laporan Analisis Kredit</span>
                            <span class="text-[10px] sm:text-[11px] text-slate-400">Siap Cetak &amp; Disahkan Komite</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bagian Komparasi Terintegrasi: Manual vs Engine AI -->
        <div class="mt-6 sm:mt-10 bg-gradient-to-b from-slate-50 to-white border border-slate-200/90 rounded-2xl sm:rounded-3xl p-4 sm:p-8 lg:p-10 shadow-card scroll-mt-20 sm:scroll-mt-24" id="komparasi">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-center">
                <!-- Left Copy -->
                <div class="lg:col-span-5 space-y-3 sm:space-y-4 text-left">
                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-100/70 text-blue-700 text-xs font-bold uppercase tracking-wider">
                        <span>Standar Komparasi</span>
                    </div>
                    <h3 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-slate-900 tracking-tight leading-tight">
                        Mengapa Beralih ke <span class="text-blue-600">Engine AI</span>?
                    </h3>
                    <p class="text-slate-500 text-xs sm:text-sm leading-relaxed">
                        Tinggalkan analisa manual berhari-hari. Dapatkan efisiensi 95% dengan audit trail kepatuhan lengkap.
                    </p>
                    <div class="pt-1">
                        <a class="inline-flex items-center justify-center w-full sm:w-auto gap-2 px-6 py-2.5 sm:py-3 rounded-full bg-slate-950 text-white font-bold text-xs sm:text-sm hover:bg-blue-600 transition-colors shadow-sm cursor-pointer" href="<?= base_url('auth') ?>">
                            <span>Daftar Akses</span>
                            <?= landingSvgIcon('arrow_forward', 'w-4 h-4') ?>
                        </a>
                    </div>
                </div>
                <!-- Right Table Comparison -->
                <div class="lg:col-span-7 bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 shadow-sm overflow-x-auto">
                    <div class="grid grid-cols-12 bg-slate-50/80 p-2.5 sm:p-4 border-b border-slate-200 font-bold text-[10px] sm:text-xs text-slate-600 w-full min-w-0">
                        <div class="col-span-6 uppercase">Parameter</div>
                        <div class="col-span-3 text-center text-slate-400 uppercase">Manual</div>
                        <div class="col-span-3 text-center text-blue-600 uppercase font-extrabold">Engine AI</div>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <!-- Row 1 -->
                        <div class="grid grid-cols-12 p-2.5 sm:p-4 items-center w-full min-w-0">
                            <div class="col-span-6 font-semibold text-slate-800 pr-1">Durasi Analisis</div>
                            <div class="col-span-3 text-center text-[10px] sm:text-xs text-slate-400">3 - 5 Hari</div>
                            <div class="col-span-3 text-center font-extrabold text-blue-600 text-[10px] sm:text-xs bg-blue-50/80 py-1 px-1 rounded-full">&lt; 10 Menit</div>
                        </div>
                        <!-- Row 2 -->
                        <div class="grid grid-cols-12 p-2.5 sm:p-4 items-center w-full min-w-0">
                            <div class="col-span-6 font-semibold text-slate-800 pr-1">Scoring 5C Otomatis</div>
                            <div class="col-span-3 flex justify-center text-slate-300">
                                <?= landingSvgIcon('close', 'w-4 h-4 sm:w-[18px] sm:h-[18px]') ?>
                            </div>
                            <div class="col-span-3 flex justify-center text-blue-600">
                                <div class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-blue-500 text-white flex items-center justify-center">
                                    <?= landingSvgIcon('check', 'w-3 h-3 sm:w-3.5 sm:h-3.5') ?>
                                </div>
                            </div>
                        </div>
                        <!-- Row 3 -->
                        <div class="grid grid-cols-12 p-2.5 sm:p-4 items-center w-full min-w-0">
                            <div class="col-span-6 font-semibold text-slate-800 pr-1">Integrasi SLIK OJK</div>
                            <div class="col-span-3 flex justify-center text-slate-300">
                                <?= landingSvgIcon('close', 'w-4 h-4 sm:w-[18px] sm:h-[18px]') ?>
                            </div>
                            <div class="col-span-3 flex justify-center text-blue-600">
                                <div class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-blue-500 text-white flex items-center justify-center">
                                    <?= landingSvgIcon('check', 'w-3 h-3 sm:w-3.5 sm:h-3.5') ?>
                                </div>
                            </div>
                        </div>
                        <!-- Row 4 -->
                        <div class="grid grid-cols-12 p-2.5 sm:p-4 items-center w-full min-w-0">
                            <div class="col-span-6 font-semibold text-slate-800 pr-1">Laporan PDF 1-Klik</div>
                            <div class="col-span-3 flex justify-center text-slate-300">
                                <?= landingSvgIcon('close', 'w-4 h-4 sm:w-[18px] sm:h-[18px]') ?>
                            </div>
                            <div class="col-span-3 flex justify-center text-blue-600">
                                <div class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-blue-500 text-white flex items-center justify-center">
                                    <?= landingSvgIcon('check', 'w-3 h-3 sm:w-3.5 sm:h-3.5') ?>
                                </div>
                            </div>
                        </div>
                        <!-- Row 5 -->
                        <div class="grid grid-cols-12 p-2.5 sm:p-4 items-center w-full min-w-0">
                            <div class="col-span-6 font-semibold text-slate-800 pr-1">Persetujuan Komite 4-Eyes</div>
                            <div class="col-span-3 flex justify-center text-slate-400 text-[10px] sm:text-xs">Manual Email</div>
                            <div class="col-span-3 flex justify-center text-blue-600">
                                <div class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-blue-500 text-white flex items-center justify-center">
                                    <?= landingSvgIcon('check', 'w-3 h-3 sm:w-3.5 sm:h-3.5') ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECTION: 4-STEP PROCESS (SESUAI ALUR KERJA SISTEM AKTUAL) -->
    <section class="max-w-7xl mx-auto px-4 sm:px-8 py-10 sm:py-16 scroll-mt-20 sm:scroll-mt-24" id="alur-kerja">
        <div class="text-center max-w-2xl mx-auto mb-8 sm:mb-12">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold uppercase tracking-wider mb-2.5 sm:mb-3">
                <span>Alur Kerja</span>
            </div>
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight">
                Alur Analisis 4 Tahap
            </h2>
            <p class="text-slate-500 text-xs sm:text-sm mt-2">
                Dari input data hingga keputusan akhir komite.
            </p>
        </div>
        <!-- Step Cards Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            <!-- Step 01 -->
            <div class="bg-white border border-slate-200/80 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-card hover:shadow-xl transition-all flex flex-col justify-between">
                <div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-slate-100 flex items-center justify-center font-extrabold text-base sm:text-lg text-slate-900 mb-3 sm:mb-5">
                        01
                    </div>
                    <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Perorangan &amp; Usaha</div>
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1.5">Input Berkas &amp; Agunan</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Input data pemohon, profil usaha, keuangan, dan jaminan.
                    </p>
                </div>
                <div class="pt-3 border-t border-slate-100 flex items-center gap-2 text-xs font-semibold text-blue-600">
                    <?= landingSvgIcon('check_circle', 'w-4 h-4') ?>
                    <span>Pengusul Kredit</span>
                </div>
            </div>
            <!-- Step 02 -->
            <div class="bg-white border border-slate-200/80 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-card hover:shadow-xl transition-all flex flex-col justify-between">
                <div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-slate-100 flex items-center justify-center font-extrabold text-base sm:text-lg text-slate-900 mb-3 sm:mb-5">
                        02
                    </div>
                    <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Pemeriksaan iDeb</div>
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1.5">Verifikasi SLIK OJK</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Verifikasi fasilitas aktif dan riwayat kolektibilitas debitur.
                    </p>
                </div>
                <div class="pt-3 border-t border-slate-100 flex items-center gap-2 text-xs font-semibold text-blue-600">
                    <?= landingSvgIcon('check_circle', 'w-4 h-4') ?>
                    <span>iDeb SLIK OJK</span>
                </div>
            </div>
            <!-- Step 03 -->
            <div class="bg-gradient-to-b from-blue-50/50 to-white border-2 border-blue-500/80 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-card hover:shadow-lg transition-all flex flex-col justify-between relative overflow-hidden">
                <div class="absolute -top-6 -right-6 w-20 h-20 bg-blue-200/40 rounded-full blur-xl"></div>
                <div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-blue-600 text-white flex items-center justify-center font-extrabold text-base sm:text-lg shadow-md shadow-blue-500/30 mb-3 sm:mb-5">
                        03
                    </div>
                    <div class="text-[10px] font-extrabold text-blue-600 uppercase tracking-wider mb-1">AI 5C Core Engine</div>
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1.5">Scoring &amp; Review Independen</h3>
                    <p class="text-xs text-slate-600 leading-relaxed mb-4">
                        Scoring otomatis prinsip 5C dan penetapan grade kelayakan.
                    </p>
                </div>
                <div class="pt-3 border-t border-blue-100 flex items-center gap-2 text-xs font-bold text-blue-700">
                    <?= landingSvgIcon('verified', 'w-4 h-4') ?>
                    <span>Senior Reviewer AI</span>
                </div>
            </div>
            <!-- Step 04 -->
            <div class="bg-white border border-slate-200/80 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-card hover:shadow-xl transition-all flex flex-col justify-between">
                <div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-slate-100 flex items-center justify-center font-extrabold text-base sm:text-lg text-slate-900 mb-3 sm:mb-5">
                        04
                    </div>
                    <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Sidang Komite Kredit</div>
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1.5">Keputusan CEO &amp; Laporan</h3>
                    <p class="text-xs text-slate-500 leading-relaxed mb-4">
                        Persetujuan akhir komite kredit dan penerbitan laporan resmi.
                    </p>
                </div>
                <div class="pt-3 border-t border-slate-100 flex items-center gap-2 text-xs font-semibold text-blue-600">
                    <?= landingSvgIcon('check_circle', 'w-4 h-4') ?>
                    <span>Laporan Resmi &amp; PDF</span>
                </div>
            </div>
        </div>
    </section>

    <!-- SECTION: CURATED QUESTIONS (FAQ) -->
    <section class="max-w-4xl mx-auto px-4 sm:px-8 py-10 sm:py-16 scroll-mt-20 sm:scroll-mt-24" id="faq">
        <div class="text-center mb-6 sm:mb-10">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold uppercase tracking-wider mb-2.5">
                <span>FAQ</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Pertanyaan yang Sering Diajukan</h2>
        </div>
        <div class="space-y-2.5 sm:space-y-3">
            <details class="group bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 p-4 sm:p-5 cursor-pointer">
                <summary class="flex items-center justify-between font-bold text-slate-800 text-sm sm:text-base gap-2">
                    <span>Bagaimana verifikasi data SLIK OJK berjalan di <?= esc($namaWebBersih) ?>?</span>
                    <?= landingSvgIcon('expand_more', 'w-5 h-5 text-slate-400 group-open:rotate-180 transition-transform') ?>
                </summary>
                <p class="text-xs sm:text-sm text-slate-500 leading-relaxed mt-2.5 pt-2.5 border-t border-slate-100">
                    Sistem langsung memetakan baki debet aktif, angsuran perbankan lain, dan riwayat kolektibilitas debitur untuk mitigasi risiko.
                </p>
            </details>
            <details class="group bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 p-4 sm:p-5 cursor-pointer">
                <summary class="flex items-center justify-between font-bold text-slate-800 text-sm sm:text-base gap-2">
                    <span>Apakah format dokumen laporan sesuai standar audit?</span>
                    <?= landingSvgIcon('expand_more', 'w-5 h-5 text-slate-400 group-open:rotate-180 transition-transform') ?>
                </summary>
                <p class="text-xs sm:text-sm text-slate-500 leading-relaxed mt-2.5 pt-2.5 border-t border-slate-100">
                    Ya, mencakup analisis 5C, rasio DSCR/LTV, mitigasi risiko, dan lembar persetujuan berjenjang komite (four-eyes principle).
                </p>
            </details>
            <details class="group bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 p-4 sm:p-5 cursor-pointer">
                <summary class="flex items-center justify-between font-bold text-slate-800 text-sm sm:text-base gap-2">
                    <span>Apakah data calon debitur dijamin kerahasiaannya?</span>
                    <?= landingSvgIcon('expand_more', 'w-5 h-5 text-slate-400 group-open:rotate-180 transition-transform') ?>
                </summary>
                <p class="text-xs sm:text-sm text-slate-500 leading-relaxed mt-2.5 pt-2.5 border-t border-slate-100">
                    Seluruh data diamankan dengan enkripsi standar perbankan AES-256 dan protokol TLS 1.3 sesuai regulasi perlindungan data.
                </p>
            </details>
        </div>
    </section>

    <!-- SECTION: HIGH-CONVERSION CTA BANNER -->
    <section class="max-w-7xl mx-auto px-4 sm:px-8 py-8 sm:py-14">
        <div class="relative bg-gradient-to-tr from-blue-700 via-blue-600 to-indigo-600 rounded-2xl sm:rounded-3xl p-6 sm:p-10 lg:p-14 text-center text-white overflow-hidden shadow-float">
            <div class="absolute -top-24 left-1/2 -translate-x-1/2 w-[600px] h-[300px] bg-white/15 rounded-full blur-3xl pointer-events-none"></div>
            <div class="relative z-10 max-w-2xl mx-auto space-y-3 sm:space-y-5">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 backdrop-blur-md text-[11px] sm:text-xs font-bold uppercase tracking-wider text-blue-100 border border-white/20">
                    <?= landingSvgIcon('bolt', 'w-3.5 h-3.5 sm:w-4 sm:h-4') ?>
                    <span>Mulai Sekarang</span>
                </div>
                <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight leading-tight">
                    Siap Mempercepat Analisis Kredit?
                </h2>
                <p class="text-blue-100 text-xs sm:text-sm max-w-md mx-auto leading-relaxed">
                    Modernisasi evaluasi 5C dan penerbitan laporan kelayakan kredit institusi Anda.
                </p>
                <div class="pt-1 flex flex-col sm:flex-row items-center justify-center gap-2.5 sm:gap-4">
                    <a class="w-full sm:w-auto px-6 sm:px-8 py-3 rounded-full bg-white text-slate-950 hover:bg-slate-100 font-extrabold text-xs sm:text-sm transition-all shadow-md hover:scale-105 cursor-pointer text-center" href="<?= base_url('simulasi') ?>">
                        Uji Coba Simulasi
                    </a>
                    <a class="w-full sm:w-auto px-6 sm:px-7 py-3 rounded-full bg-white/10 hover:bg-white/20 text-white font-semibold text-xs sm:text-sm transition-colors border border-white/20 cursor-pointer text-center inline-flex items-center justify-center gap-1.5" href="<?= esc($waUrl) ?>" target="_blank" rel="noopener noreferrer">
                        <?= landingSvgIcon('chat', 'w-4 h-4') ?>
                        <span>Hubungi Kami</span>
                    </a>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-3 sm:gap-6 pt-2 text-[10px] sm:text-xs font-semibold text-blue-100/90">
                    <span class="flex items-center gap-1"><?= landingSvgIcon('verified_user', 'w-3.5 h-3.5') ?> Standar OJK</span>
                    <span class="flex items-center gap-1"><?= landingSvgIcon('lock', 'w-3.5 h-3.5') ?> AES-256</span>
                    <span class="flex items-center gap-1"><?= landingSvgIcon('speed', 'w-3.5 h-3.5') ?> Hemat 95% Waktu</span>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- FOOTER (DINAMIS DARI PENGATURAN SISTEM) -->
<footer class="relative z-10 bg-slate-50 border-t border-slate-200/80 mt-8 sm:mt-12 scroll-mt-20 sm:scroll-mt-24" id="kontak">
    <div class="max-w-7xl mx-auto px-4 sm:px-8 py-10 sm:py-16">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-8 sm:gap-10">
            <!-- Brand Info Dinamis -->
            <div class="lg:col-span-5 space-y-3 sm:space-y-4">
                <div class="flex items-center gap-2.5 sm:gap-3">
                    <?php if (!empty($logoWeb)): ?>
                        <img src="<?= base_url($logoWeb) ?>" alt="Logo" class="h-8 sm:h-10 w-auto max-w-[130px] sm:max-w-[150px] object-contain rounded-xl">
                    <?php else: ?>
                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-blue-600 flex items-center justify-center text-white">
                            <?= landingSvgIcon('auto_awesome', 'w-[18px] h-[18px] sm:w-5 sm:h-5') ?>
                        </div>
                    <?php endif; ?>
                    <span class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight"><?= esc($namaWebBersih) ?><span class="text-blue-600">.</span></span>
                </div>
                <p class="text-xs sm:text-sm text-slate-500 leading-relaxed max-w-sm">
                    Platform analisis kelayakan kredit dan scoring 5C terstandar untuk <?= esc($namaLembagaBersih) ?>.
                </p>
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 pt-1">
                    <?= landingSvgIcon('verified', 'w-4 h-4 text-blue-600') ?>
                    <span>Standar Kepatuhan OJK</span>
                </div>
            </div>

            <!-- Links Modul -->
            <div class="lg:col-span-2 space-y-2.5 sm:space-y-3">
                <h4 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Modul Engine</h4>
                <ul class="space-y-1.5 sm:space-y-2 text-xs sm:text-sm text-slate-500">
                    <li><a class="hover:text-blue-600 transition-colors" href="#fitur">SLIK OJK Intelligence</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="#fitur">Scoring 5C Matrix</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="<?= base_url('simulasi') ?>">Sandbox Simulasi</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="#alur-kerja">Laporan Analisis PDF</a></li>
                </ul>
            </div>

            <!-- Links Navigasi -->
            <div class="lg:col-span-2 space-y-2.5 sm:space-y-3">
                <h4 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Navigasi</h4>
                <ul class="space-y-1.5 sm:space-y-2 text-xs sm:text-sm text-slate-500">
                    <li><a class="hover:text-blue-600 transition-colors" href="#fitur">Fitur &amp; Keunggulan</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="#alur-kerja">Alur Analisis</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="<?= base_url('simulasi') ?>">Sandbox Kalkulasi</a></li>
                    <li><a class="hover:text-blue-600 transition-colors" href="#faq">FAQ</a></li>
                </ul>
            </div>

            <!-- Kantor & Kontak Resmi -->
            <div class="lg:col-span-3 space-y-2.5 sm:space-y-3">
                <h4 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Kantor &amp; Kontak Resmi</h4>
                <div class="text-xs font-bold text-slate-800">
                    <?= esc($namaLembagaBersih) ?>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">
                    <?= esc($alamatBersih) ?>
                </p>
                <div class="space-y-1.5 sm:space-y-2 pt-1 text-xs">
                    <div class="flex items-center gap-2 text-slate-600">
                        <?= landingSvgIcon('mail', 'w-[15px] h-[15px] sm:w-4 sm:h-4 text-blue-600') ?>
                        <a href="mailto:<?= esc($emailWeb) ?>" class="hover:text-blue-600 transition-colors font-medium truncate"><?= esc($emailWeb) ?></a>
                    </div>
                    <div class="flex items-center gap-2 text-slate-600">
                        <?= landingSvgIcon('call', 'w-[15px] h-[15px] sm:w-4 sm:h-4 text-blue-600') ?>
                        <a href="<?= esc($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="font-medium hover:text-blue-600 transition-colors inline-flex items-center gap-1.5" title="Hubungi via WhatsApp">
                            <span><?= esc($teleponWeb) ?></span>
                            <span class="text-[10px] text-emerald-600 font-bold bg-emerald-50 px-1.5 py-0.5 rounded-full border border-emerald-200">WA</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <!-- Footer Bottom -->
        <div class="mt-8 sm:mt-12 pt-5 sm:pt-6 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-4 text-xs text-slate-400 text-center sm:text-left">
            <div>© <?= date('Y') ?> <?= esc($namaWebBersih) ?> • <?= esc($namaLembagaBersih) ?>. Seluruh hak cipta dilindungi.</div>
            <div class="flex flex-wrap items-center justify-center sm:justify-end gap-3 sm:gap-6">
                <a class="hover:text-slate-700 transition-colors" href="#">Syarat &amp; Ketentuan</a>
                <a class="hover:text-slate-700 transition-colors" href="#">Kebijakan Privasi</a>
                <a class="hover:text-slate-700 transition-colors" href="#">Keamanan Sistem</a>
            </div>
        </div>
    </div>
</footer>

</body>
</html>