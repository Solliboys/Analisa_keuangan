<?php
/**
 * Shared Card Component: Evaluasi 5C AI (Terikat ke Prompt 5C Superadmin)
 * Dipakai bersama oleh form_review.php (Reviewer) dan form_keputusan_ceo.php (CEO).
 *
 * Variabel yang diharapkan:
 * - $eval_5c (array) dari GeminiAiService::buildViewModel5C()
 * - $kredit (array)
 * - $lihatAiBtnLabel (string, opsional)
 * - $lihatAiBtnTitle (string, opsional)
 */
$eval5c          = $eval_5c ?? [];
$skorAi          = (int)($eval5c['skor_ai'] ?? 0);
$rekomAi         = (string)($eval5c['rekom_ai'] ?? 'Pertimbangan Khusus');
$plafonAi        = (float)($eval5c['plafon_ai'] ?? 0);
$risikoAi        = (string)($eval5c['risiko_ai'] ?? '-');
$subLabKep       = (string)($eval5c['sub_label_keputusan'] ?? '');
$subLabPlaf      = (string)($eval5c['sub_label_plafon'] ?? '');
$sumberAi        = (string)($eval5c['sumber'] ?? 'Evaluasi 5C Sesuai Prompt Superadmin');
$pillars         = is_array($eval5c['pillars'] ?? null) ? $eval5c['pillars'] : [];
$lihatAiBtnLabel = $lihatAiBtnLabel ?? 'Lihat Detail AI';
$lihatAiBtnTitle = $lihatAiBtnTitle ?? 'Lihat Laporan Hasil Telaah AI';
$kreditIdVal     = (int)($kredit['kredit_id'] ?? 0);

$rekomDotClass = 'bg-blue-600';
$rekomTxtClass = 'text-blue-900';
if (stripos($rekomAi, 'tolak') !== false) {
    $rekomDotClass = 'bg-rose-600';
    $rekomTxtClass = 'text-rose-800';
} elseif (stripos($rekomAi, 'penurunan') !== false || stripos($rekomAi, 'khusus') !== false) {
    $rekomDotClass = 'bg-amber-500';
    $rekomTxtClass = 'text-amber-800';
} elseif (stripos($rekomAi, 'setuju') !== false) {
    $rekomDotClass = 'bg-emerald-600';
    $rekomTxtClass = 'text-emerald-800';
}
?>
<div class="w-full">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 sm:p-5 space-y-4">
        <!-- Header Card AI 5C -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold shadow-2xs shrink-0">
                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider">Evaluasi 5C AI</h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200 truncate max-w-[260px]" title="<?= esc($sumberAi) ?>">
                            <?= esc($sumberAi) ?>
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">Analisa kelayakan kredit terikat sesuai konfigurasi prompt 5C Superadmin.</p>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-2 flex-wrap shrink-0">
                <?php if ($kreditIdVal > 0): ?>
                <button type="button" id="btnRefreshAi5C" onclick="refreshEvaluasiAi5C(<?= $kreditIdVal ?>)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 hover:text-blue-700 border border-slate-200 hover:border-blue-300 text-xs font-semibold rounded-xl transition shadow-2xs cursor-pointer"
                        title="Hitung dan sinkronkan ulang skor 5C dengan prompt Superadmin &amp; data terbaru">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    <span>Perbarui Analisa AI</span>
                </button>
                <?php endif; ?>
                <button type="button" onclick="bukaModalLihatAI()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-xs font-bold rounded-xl transition shadow-xs cursor-pointer"
                        title="<?= esc($lihatAiBtnTitle) ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    <span><?= esc($lihatAiBtnLabel) ?></span>
                </button>
            </div>
        </div>

        <!-- Top Metric Bar: Skor Kelayakan AI, Rekomendasi Keputusan, Plafon Rekomendasi AI -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5 p-3.5 sm:p-4 bg-blue-50/50 rounded-xl border border-blue-100">
            <div class="text-center sm:text-left flex items-center justify-between sm:justify-start sm:gap-4 p-2.5 bg-white rounded-lg border border-blue-100">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400 block">Skor Kelayakan AI</span>
                    <div class="text-2xl font-extrabold <?= $skorAi >= 75 ? 'text-blue-700' : ($skorAi >= 60 ? 'text-amber-700' : 'text-rose-700') ?>">
                        <?= $skorAi ?><span class="text-xs text-slate-400 font-normal"> / 100</span>
                    </div>
                </div>
                <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold border <?= $skorAi >= 75 ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : ($skorAi >= 60 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-rose-100 text-rose-800 border-rose-300') ?>">
                    <?= $skorAi >= 75 ? 'Sangat Layak (Low Risk)' : ($skorAi >= 60 ? 'Cukup Layak (Medium Risk)' : 'Berisiko (High Risk)') ?>
                </span>
            </div>

            <div class="p-2.5 bg-white rounded-lg border border-blue-100 flex flex-col justify-center">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Rekomendasi Keputusan AI</span>
                <div class="text-sm font-extrabold <?= $rekomTxtClass ?> mt-0.5 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full <?= $rekomDotClass ?> shrink-0"></span>
                    <span><?= esc($rekomAi) ?></span>
                </div>
                <span class="text-[11px] text-slate-500 block"><?= esc($subLabKep) ?></span>
            </div>

            <div class="p-2.5 bg-white rounded-lg border border-blue-100 flex flex-col justify-center">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Rekomendasi Plafon AI</span>
                <div class="text-base font-extrabold text-blue-700 mt-0.5 tabular-nums">
                    Rp <?= number_format($plafonAi, 0, ',', '.') ?>
                </div>
                <span class="text-[11px] text-slate-500 block"><?= esc($subLabPlaf) ?></span>
            </div>
        </div>

        <!-- 5 PILAR 5C -->
        <div>
            <span class="text-xs font-bold text-slate-700 uppercase tracking-wider block mb-2.5">Evaluasi 5 Pilar 5C (Full Overview):</span>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <?php foreach ($pillars as $key => $p): ?>
                <div class="p-3.5 bg-slate-50/80 hover:bg-blue-50/40 transition rounded-xl border border-slate-200/80 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between gap-1.5 pb-1.5 border-b border-slate-200/60 mb-2">
                            <div class="flex items-center gap-1.5">
                                <span class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-[11px]"><?= esc($p['code']) ?></span>
                                <span class="text-[10px] font-semibold text-slate-400"><?= (int)$p['bobot'] ?>%</span>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $p['badge_card'] ?>"><?= esc($p['status']) ?></span>
                        </div>
                        <strong class="text-slate-900 block font-bold text-xs"><?= esc($p['name']) ?></strong>
                        <span class="text-[11px] text-slate-400 block mb-1"><?= esc($p['sub_card']) ?></span>
                        <p class="text-[11px] text-slate-600 leading-relaxed">
                            <?= esc($p['ringkasan']) ?>
                        </p>
                    </div>
                    <div class="mt-3 pt-2 border-t border-slate-200/50 flex items-center justify-between text-[11px]">
                        <div class="text-slate-500 font-semibold">
                            <span>Skor: </span>
                            <span class="text-blue-700 font-bold"><?= (int)$p['score'] ?>/100</span>
                        </div>
                        <button type="button" onclick="bukaModalDetail5C('<?= esc($key) ?>')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-[10px] font-bold transition shadow-2xs cursor-pointer <?= $p['btnTone'] ?>"
                                title="Lihat Detail Analisis AI <?= esc($p['name']) ?>">
                            <svg class="w-3 h-3 <?= $p['svgTone'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            <span>Detail</span>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Catatan Analisis Risiko & Mitigasi AI -->
        <div class="pt-3 border-t border-slate-100 text-xs">
            <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-1">Catatan Analisis Risiko &amp; Mitigasi 5C:</span>
            <p class="text-slate-600 text-[11px] leading-relaxed whitespace-pre-line">
                <?= esc($risikoAi) ?>
            </p>
        </div>
    </div>
</div>
