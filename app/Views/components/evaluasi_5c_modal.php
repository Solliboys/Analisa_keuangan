<?php
/**
 * Shared Modal & Script Component: Detail 5C AI & Refresh Analisa AI
 * Dipakai bersama oleh form_review.php (Reviewer) dan form_keputusan_ceo.php (CEO).
 */
$eval5c  = $eval_5c ?? [];
$pillars = is_array($eval5c['pillars'] ?? null) ? $eval5c['pillars'] : [];
$jsDataDetail5C = [];
foreach ($pillars as $k => $p) {
    $jsDataDetail5C[$k] = [
        'code'        => (string)($p['code'] ?? ''),
        'bobot'       => (int)($p['bobot'] ?? 0),
        'title'       => (string)($p['title'] ?? ''),
        'sub'         => (string)($p['sub'] ?? ''),
        'skor'        => (int)($p['score'] ?? 0) . ' / 100',
        'status'      => (string)($p['status'] ?? ''),
        'statusClass' => (string)($p['badge'] ?? ''),
        'iconBg'      => (string)($p['iconBg'] ?? 'bg-blue-600 text-white'),
        'metrics'     => is_array($p['metrics'] ?? null) ? $p['metrics'] : [],
        'narasi'      => (string)($p['narasi'] ?? ''),
        'mitigasi'    => is_array($p['mitigasi'] ?? null) ? $p['mitigasi'] : [],
    ];
}
?>
<!-- Modal Pop-up Hasil Evaluasi AI Per Pilar 5C -->
<div id="modalDetail5C" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-2 sm:p-5 transition-all">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col overflow-hidden border border-slate-200 animate-in fade-in zoom-in-95 duration-150">
        <!-- Modal Header -->
        <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <span id="modal5CIconBadge" class="w-9 h-9 rounded-xl flex items-center justify-center font-extrabold text-xs shadow-xs shrink-0 bg-blue-600 text-white">
                    C1
                </span>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 id="modal5CTitle" class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">
                            Hasil Analisis AI: Pilar Character
                        </h3>
                        <span id="modal5CBadgeStatus" class="px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 bg-emerald-100 text-emerald-800 border-emerald-300">
                            Baik
                        </span>
                    </div>
                    <p id="modal5CSubTitle" class="text-[11px] text-slate-500 truncate mt-0.5"></p>
                </div>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <div class="text-right">
                    <span class="text-[9px] uppercase font-bold text-slate-400 block">Skor (<span id="modal5CBobotVal">25%</span>)</span>
                    <span id="modal5CSkorVal" class="text-xs sm:text-sm font-black text-blue-700">0/100</span>
                </div>
                <button type="button" onclick="tutupModalDetail5C()"
                        class="p-2 rounded-xl hover:bg-slate-200 text-slate-400 hover:text-slate-700 transition cursor-pointer" title="Tutup Modal">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>

        <!-- Modal Body (Scrollable) -->
        <div class="p-4 sm:p-5 overflow-y-auto space-y-4 max-h-[75vh]">
            <div>
                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                    <span>Parameter &amp; Fakta Data Pengajuan:</span>
                </span>
                <div id="modal5CDataGrid" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3.5 bg-slate-50 rounded-xl border border-slate-200/80 text-xs"></div>
            </div>

            <div>
                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    <span>Uraian Hasil Analisis Prompt 5C:</span>
                </span>
                <div class="p-3.5 bg-blue-50/50 rounded-xl border border-blue-200/70 text-xs text-slate-700 leading-relaxed" id="modal5CNarasi"></div>
            </div>

            <div>
                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    <span>Poin Mitigasi Risiko untuk Komite Kredit:</span>
                </span>
                <div id="modal5CMitigasi" class="p-3.5 bg-amber-50/50 rounded-xl border border-amber-200/70 space-y-2 text-xs text-amber-950"></div>
            </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-4 sm:px-5 py-3 border-t border-slate-200 bg-slate-50 flex items-center justify-between gap-2">
            <span class="text-[11px] text-slate-400">
                Terikat dengan Pedoman &amp; Bobot 5C Superadmin
            </span>
            <button type="button" onclick="tutupModalDetail5C()"
                    class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-lg transition cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<script>
    const dataDetail5C = <?= json_encode($jsDataDetail5C, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function esc5CText(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function bukaModalDetail5C(pilar) {
        const data = dataDetail5C[pilar];
        if (!data) return;

        const modal = document.getElementById('modalDetail5C');
        if (!modal) return;

        const iconBadge = document.getElementById('modal5CIconBadge');
        if (iconBadge) {
            iconBadge.innerText = data.code;
            iconBadge.className = `w-9 h-9 rounded-xl flex items-center justify-center font-extrabold text-xs shadow-xs shrink-0 ${data.iconBg}`;
        }

        const titleEl = document.getElementById('modal5CTitle');
        if (titleEl) titleEl.innerText = data.title;

        const subTitleEl = document.getElementById('modal5CSubTitle');
        if (subTitleEl) subTitleEl.innerText = data.sub;

        const badgeStatus = document.getElementById('modal5CBadgeStatus');
        if (badgeStatus) {
            badgeStatus.innerText = data.status;
            badgeStatus.className = `px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 ${data.statusClass}`;
        }

        const bobotVal = document.getElementById('modal5CBobotVal');
        if (bobotVal) bobotVal.innerText = (data.bobot || 0) + '%';

        const skorVal = document.getElementById('modal5CSkorVal');
        if (skorVal) skorVal.innerText = data.skor;

        const gridEl = document.getElementById('modal5CDataGrid');
        if (gridEl) {
            gridEl.innerHTML = (data.metrics || []).map(item => `
                <div class="p-2.5 bg-white rounded-lg border border-slate-200/70">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block">${esc5CText(item.label)}</span>
                    <span class="text-xs font-bold text-slate-800 block mt-0.5 break-words">${esc5CText(item.value)}</span>
                </div>
            `).join('');
        }

        const narasiEl = document.getElementById('modal5CNarasi');
        if (narasiEl) narasiEl.innerText = data.narasi || '-';

        const mitigasiEl = document.getElementById('modal5CMitigasi');
        if (mitigasiEl) {
            mitigasiEl.innerHTML = (data.mitigasi || []).map(item => `
                <div class="flex items-start gap-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-600 mt-1.5 shrink-0"></span>
                    <span class="leading-relaxed">${esc5CText(item)}</span>
                </div>
            `).join('');
        }

        modal.classList.remove('hidden');
        modal.style.display = 'flex';
        document.body.classList.add('overflow-hidden');
    }
    window.bukaModalDetail5C = bukaModalDetail5C;

    function tutupModalDetail5C() {
        const modal = document.getElementById('modalDetail5C');
        if (modal) {
            modal.classList.add('hidden');
            modal.style.display = 'none';
            document.body.classList.remove('overflow-hidden');
        }
    }
    window.tutupModalDetail5C = tutupModalDetail5C;

    function refreshEvaluasiAi5C(kreditId) {
        if (!kreditId) return;
        Swal.fire({
            title: 'Memperbarui Analisa 5C...',
            text: 'Menyelaraskan seluruh skor dan catatan sesuai prompt 5C Superadmin...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        fetch('<?= base_url('reviewer/refresh-ai') ?>/' + kreditId, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Analisa 5C Diperbarui',
                    text: data.message || 'Berhasil disinkronkan.',
                    timer: 1300,
                    showConfirmButton: false
                }).then(() => window.location.reload());
            } else {
                Swal.fire('Gagal', data.message || 'Gagal memperbarui analisa AI 5C.', 'error');
            }
        })
        .catch(() => {
            Swal.fire('Error', 'Gagal terhubung ke server.', 'error');
        });
    }
    window.refreshEvaluasiAi5C = refreshEvaluasiAi5C;
</script>
