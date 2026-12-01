/**
 * Shared SLIK & Pengajuan Cross-Tab Sync + Safe Delete Helper
 */
(function (global) {
    'use strict';

    const PING_KEY = 'otw_slik_sync_ping';
    const CHANNEL_NAME = 'otw_slik_sync';
    let sharedChannel = null;

    function getChannel() {
        if (sharedChannel !== null) return sharedChannel;
        try {
            if (typeof BroadcastChannel !== 'undefined') {
                sharedChannel = new BroadcastChannel(CHANNEL_NAME);
                return sharedChannel;
            }
        } catch (e) {
            // BroadcastChannel tidak didukung atau diblokir
        }
        sharedChannel = false;
        return false;
    }

    function escapeHtml(val) {
        return String(val === null || val === undefined ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function resolveBaseUrl(basePath) {
        const raw = String(basePath || '').trim();
        let pathOnly = raw;
        if (/^https?:\/\//i.test(raw)) {
            try {
                pathOnly = new URL(raw).pathname || '';
            } catch (e) {
                pathOnly = '';
            }
        }
        const cleanPath = pathOnly.replace(/\/+$/, '');
        if (global.location && global.location.origin) {
            return global.location.origin + (cleanPath === '/' ? '' : cleanPath);
        }
        return cleanPath === '/' ? '' : cleanPath;
    }

    function readMeta(name) {
        if (typeof document === 'undefined') return '';
        const el = document.querySelector('meta[name="' + name + '"]');
        return el ? (el.getAttribute('content') || '') : '';
    }

    function buildHeaders(extra) {
        const headers = Object.assign({ 'X-Requested-With': 'XMLHttpRequest' }, extra || {});
        const csrfToken = readMeta('csrf-token');
        const csrfHeader = readMeta('csrf-header-name') || 'X-CSRF-TOKEN';
        if (csrfToken && !headers[csrfHeader]) {
            headers[csrfHeader] = csrfToken;
        }
        return headers;
    }

    function broadcastPing(payload) {
        const msg = Object.assign({
            ts: Date.now(),
            nonce: Math.random()
        }, payload || {});

        try {
            localStorage.setItem(PING_KEY, JSON.stringify(msg));
        } catch (e) {
            // Abaikan jika localStorage tidak tersedia
        }

        const ch = getChannel();
        if (ch) {
            try {
                ch.postMessage(msg);
            } catch (e) {
                // Abaikan error BroadcastChannel
            }
        }
    }

    function subscribePing(handler) {
        if (typeof handler !== 'function') return;

        global.addEventListener('storage', function (e) {
            if (!e || e.key !== PING_KEY || !e.newValue) return;
            try {
                handler(JSON.parse(e.newValue));
            } catch (err) {
                handler({});
            }
        });

        const ch = getChannel();
        if (ch) {
            ch.addEventListener('message', function (e) {
                handler((e && e.data) || {});
            });
        }
    }

    async function confirmDeletePengajuan(opts) {
        const id = opts && opts.id;
        const nomor = opts && opts.nomor ? String(opts.nomor) : '';
        const baseUrl = resolveBaseUrl(opts && opts.basePath);
        const endpointPath = (opts && opts.endpointPath) ? String(opts.endpointPath) : ('/pengajuan/hapus/' + id);
        const url = baseUrl + (endpointPath.startsWith('/') ? endpointPath : '/' + endpointPath);
        const tr = opts && opts.trElement ? opts.trElement : null;
        const card = opts && opts.cardElement ? opts.cardElement : null;

        let confirmed = false;
        if (typeof global.Swal !== 'undefined') {
            const res = await global.Swal.fire({
                title: 'Hapus Berkas Pengajuan?',
                html: 'Apakah Anda yakin ingin menghapus berkas nomor <b>' + escapeHtml(nomor) + '</b>?<br><small class="text-slate-400">Data pengajuan beserta data SLIK terkait tidak dapat dipulihkan kembali.</small>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Hapus Sekarang',
                cancelButtonText: 'Batal'
            });
            confirmed = Boolean(res && res.isConfirmed);
        } else {
            confirmed = global.confirm('Hapus berkas nomor ' + nomor + '?');
        }

        if (!confirmed) return;

        if (tr) tr.style.opacity = '0.5';
        if (card) card.style.opacity = '0.5';

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: buildHeaders(),
                cache: 'no-store'
            });
            const data = await response.json().catch(function () { return {}; });

            if (response.ok && data && data.status === 'success') {
                broadcastPing({ kredit_id: String(id || ''), action: 'delete' });

                if (typeof opts.onSuccess === 'function') {
                    opts.onSuccess(data);
                }

                if (typeof global.Swal !== 'undefined') {
                    global.Swal.fire({
                        title: 'Berhasil Dihapus',
                        text: data.message || 'Berkas pengajuan berhasil dihapus.',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    });
                }
            } else {
                if (tr) tr.style.opacity = '1';
                if (card) card.style.opacity = '1';
                const errMsg = (data && data.message) || ('Gagal menghapus berkas (HTTP ' + response.status + ').');
                if (typeof global.Swal !== 'undefined') {
                    global.Swal.fire('Gagal!', errMsg, 'error');
                } else {
                    global.alert(errMsg);
                }
            }
        } catch (err) {
            if (tr) tr.style.opacity = '1';
            if (card) card.style.opacity = '1';
            if (typeof global.Swal !== 'undefined') {
                global.Swal.fire('Error!', 'Koneksi terputus atau terjadi kesalahan.', 'error');
            } else {
                global.alert('Koneksi terputus atau terjadi kesalahan.');
            }
        }
    }

    function fmtRupiah(num) {
        return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(parseFloat(num || 0)));
    }

    function initKomiteLiveSync(opts) {
        if (!opts) return null;
        const baseUrl = resolveBaseUrl(opts.basePath || '');
        const endpoint = opts.endpoint || '/dashboard/komite-live';
        const intervalMs = parseInt(opts.intervalMs || 4000, 10) || 4000;
        const canDelete = Boolean(opts.canDelete);
        const statIds = opts.statIds || {};
        const emptySubtitle = opts.emptySubtitle || 'Daftar berkas nasabah yang diinput staf pengusul akan otomatis muncul di sini.';

        let lastHash = '';
        let lastKnownCount = parseInt(opts.initialCount || 0, 10) || 0;
        let isFetching = false;
        let pendingPoll = false;
        let pendingForce = false;

        function setSyncStatus(mode) {
            const pill = document.getElementById('komiteSyncStatusPill');
            const dot = document.getElementById('komiteSyncStatusDot');
            const text = document.getElementById('komiteSyncStatusText');
            if (!pill || !dot || !text) return;

            if (mode === 'auth_error') {
                pill.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 whitespace-nowrap cursor-pointer';
                dot.className = 'w-1.5 h-1.5 rounded-full bg-amber-500';
                text.textContent = 'Sesi berubah — Muat ulang';
                pill.onclick = function () { global.location.reload(); };
                return;
            }

            pill.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap';
            dot.className = 'w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse';
            text.textContent = 'Sinkron Otomatis';
            pill.onclick = null;
        }

        function renderKomiteLive(stats, items) {
            const fmt = new Intl.NumberFormat('id-ID');
            const statMap = {};
            if (statIds.total) statMap[statIds.total] = stats.total_pengajuan || 0;
            if (statIds.menunggu) statMap[statIds.menunggu] = stats.total_menunggu || 0;
            if (statIds.disetujui) statMap[statIds.disetujui] = stats.total_disetujui || 0;
            if (statIds.bersyarat) statMap[statIds.bersyarat] = stats.total_bersyarat || 0;
            if (statIds.ditolak) statMap[statIds.ditolak] = stats.total_ditolak || 0;

            Object.keys(statMap).forEach(function (id) {
                const el = document.getElementById(id);
                if (el) el.textContent = fmt.format(statMap[id]);
            });

            if (typeof opts.onItemsUpdated === 'function') {
                opts.onItemsUpdated(Array.isArray(items) ? items : []);
            }

            const tbody = document.querySelector('#tabelPengajuan tbody');
            const mobileBox = document.getElementById('mobileCardsContainer');

            if (tbody) {
                if (!Array.isArray(items) || items.length === 0) {
                    tbody.innerHTML = `<tr id="emptyTableRow"><td colspan="8" class="text-center py-12 text-slate-400">
                        <p class="font-semibold text-slate-700 text-xs">Belum ada berkas pengajuan kredit yang masuk.</p>
                        <p class="text-[11px] text-slate-400 mt-1">${escapeHtml(emptySubtitle)}</p>
                    </td></tr>`;
                } else {
                    tbody.innerHTML = items.map(function (row) {
                        const kid = parseInt(row.kredit_id, 10);
                        const reviewHref = baseUrl + '/reviewer/review/' + kid;
                        const deleteBtn = canDelete
                            ? `<button type="button" data-nomor="${escapeHtml(row.nomor_aplikasi)}" onclick="hapusPengajuanCeo(${kid}, this.dataset.nomor)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-md transition cursor-pointer" title="Hapus Berkas Pengajuan"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg></button>`
                            : '';
                        return `<tr class="hover:bg-blue-50/30 transition-colors" id="row-kredit-${kid}" data-jenis-debitur="${escapeHtml(row.tipe_key)}" data-status="${escapeHtml(row.status_key)}">
                            <td class="py-3 px-4 text-[11px] text-slate-600 whitespace-nowrap">
                                <div class="font-semibold text-slate-800">${escapeHtml(row.created_at_date)}</div>
                                <div class="text-[10px] text-slate-400">${escapeHtml(row.created_at_time)}</div>
                            </td>
                            <td class="py-3 px-4 font-semibold text-slate-950 whitespace-nowrap">
                                ${escapeHtml(row.nomor_aplikasi)}
                                <span class="block text-[11px] font-normal text-slate-400">${escapeHtml(row.tipe_aplikasi)}</span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">${escapeHtml(row.nama_debitur)}</div>
                                <div class="text-[11px] text-slate-500">${escapeHtml(row.nama_usaha_sub)}</div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="font-semibold text-slate-900">${escapeHtml(row.nama_pengusul)}</div>
                                <div class="text-[10px] text-slate-400">Account Officer</div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-slate-700 font-medium">${escapeHtml(row.tipe_label)}</td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="font-semibold text-blue-700">${fmtRupiah(row.plafon_pengajuan)}</div>
                                <div class="text-[11px] text-slate-500">${parseInt(row.tenor_bulan || 12, 10)} bln &middot; ${escapeHtml(row.skema_pembayaran)}</div>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap" id="status-badge-container-${kid}">
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-semibold border ${escapeHtml(row.status_badge)}">
                                    <span class="w-1.5 h-1.5 rounded-full ${escapeHtml(row.status_dot)}"></span>
                                    <span>${escapeHtml(row.status_label)}</span>
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="${reviewHref}" class="px-2.5 py-1 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-[11px] font-semibold rounded-md transition shadow-xs flex items-center gap-1" title="Buka Form Review &amp; Keputusan">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                        <span>Review</span>
                                    </a>
                                    <button type="button" onclick="bukaModalHasilAI(${kid})" class="px-2.5 py-1 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200/80 text-[11px] font-semibold rounded-md transition cursor-pointer flex items-center gap-1 shadow-2xs" title="Lihat Laporan Evaluasi AI &amp; Scoring 5C">
                                        <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                        <span>Hasil AI</span>
                                    </button>
                                    ${deleteBtn}
                                </div>
                            </td>
                        </tr>`;
                    }).join('');
                }
            }

            if (mobileBox) {
                if (!Array.isArray(items) || items.length === 0) {
                    mobileBox.innerHTML = `<div class="p-6 text-center text-slate-400" id="mobileEmptyState">
                        <p class="font-semibold text-slate-700 text-xs">Belum ada berkas pengajuan kredit yang masuk.</p>
                        <p class="text-[11px] text-slate-400 mt-1">Daftar berkas nasabah yang diinput staf pengusul akan otomatis muncul di sini.</p>
                    </div>`;
                } else {
                    mobileBox.innerHTML = items.map(function (row) {
                        const kid = parseInt(row.kredit_id, 10);
                        const reviewHref = baseUrl + '/reviewer/review/' + kid;
                        const deleteBtn = canDelete
                            ? `<button type="button" data-nomor="${escapeHtml(row.nomor_aplikasi)}" onclick="hapusPengajuanCeo(${kid}, this.dataset.nomor)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-md border border-slate-200/70 transition cursor-pointer" title="Hapus Berkas Pengajuan"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg></button>`
                            : '';
                        return `<div class="p-4 space-y-3 hover:bg-blue-50/20 transition-colors" id="card-kredit-${kid}" data-jenis-debitur="${escapeHtml(row.tipe_key)}" data-status="${escapeHtml(row.status_key)}">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-xs font-bold text-slate-900">${escapeHtml(row.nomor_aplikasi)}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">${escapeHtml(row.tipe_aplikasi)} &middot; ${escapeHtml(row.created_at_date)}</div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold border ${escapeHtml(row.status_badge)} shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full ${escapeHtml(row.status_dot)}"></span>
                                    <span>${escapeHtml(row.status_label)}</span>
                                </span>
                            </div>
                            <div class="bg-slate-50/80 rounded-lg p-2.5 space-y-1.5 text-xs border border-slate-100">
                                <div class="flex justify-between items-baseline gap-2"><span class="text-slate-400 text-[11px]">Debitur</span><span class="font-semibold text-slate-800 text-right">${escapeHtml(row.nama_debitur)}</span></div>
                                <div class="flex justify-between items-baseline gap-2"><span class="text-slate-400 text-[11px]">Usaha / Tipe</span><span class="text-slate-600 text-right">${escapeHtml(row.nama_usaha_sub)} &middot; <span class="font-medium text-slate-700">${escapeHtml(row.tipe_label)}</span></span></div>
                                <div class="flex justify-between items-baseline gap-2 pt-1 border-t border-slate-200/60"><span class="text-slate-500 font-medium text-[11px]">Plafon</span><span class="font-bold text-blue-700">${fmtRupiah(row.plafon_pengajuan)}</span></div>
                                <div class="flex justify-between items-baseline gap-2"><span class="text-slate-400 text-[11px]">Tenor &amp; Skema</span><span class="text-slate-700 text-right">${parseInt(row.tenor_bulan || 12, 10)} bln &middot; ${escapeHtml(row.skema_pembayaran)}</span></div>
                                <div class="flex justify-between items-baseline gap-2"><span class="text-slate-400 text-[11px]">Pengusul</span><span class="font-medium text-slate-800 text-right">${escapeHtml(row.nama_pengusul)}</span></div>
                            </div>
                            <div class="flex items-center justify-end gap-2 pt-1">
                                <a href="${reviewHref}" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-xs font-semibold rounded-md transition shadow-xs flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                    <span>Review</span>
                                </a>
                                <button type="button" onclick="bukaModalHasilAI(${kid})" class="px-3 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 text-xs font-semibold rounded-md transition shadow-2xs flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                    <span>Hasil AI</span>
                                </button>
                                ${deleteBtn}
                            </div>
                        </div>`;
                    }).join('');
                }
            }

            if (typeof opts.renderPagination === 'function') {
                opts.renderPagination();
            } else if (typeof global.renderPagination === 'function') {
                global.renderPagination();
            }
        }

        async function poll(force = false, silent = false) {
            if (isFetching) {
                pendingPoll = true;
                if (force) pendingForce = true;
                return;
            }
            isFetching = true;
            try {
                const params = new URLSearchParams();
                if (!force && lastHash) params.set('v', lastHash);
                params.set('_t', String(Date.now()));
                const url = baseUrl + (endpoint.startsWith('/') ? endpoint : '/' + endpoint) + '?' + params.toString();

                const res = await fetch(url, {
                    method: 'GET',
                    headers: buildHeaders(),
                    cache: 'no-store'
                });
                if (res.status === 401 || res.status === 403) {
                    setSyncStatus('auth_error');
                    return;
                }
                if (!res.ok) return;
                setSyncStatus('live');

                const payload = await res.json();
                if (!payload || !payload.status) return;

                if (!payload.changed) {
                    if (payload.version_hash) lastHash = payload.version_hash;
                    return;
                }

                const wasInitialized = (lastHash !== '');
                const prevCount = lastKnownCount;
                const newItems = Array.isArray(payload.items) ? payload.items : [];
                lastHash = payload.version_hash || '';
                lastKnownCount = newItems.length;

                renderKomiteLive(payload.stats || {}, newItems);

                if (wasInitialized && !silent && typeof global.Swal !== 'undefined') {
                    let msg = 'Daftar pengajuan diperbarui otomatis';
                    if (newItems.length > prevCount) {
                        msg = 'Pengajuan baru masuk!';
                    } else if (newItems.length < prevCount) {
                        msg = 'Daftar pengajuan diperbarui';
                    }
                    global.Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'info',
                        title: msg,
                        showConfirmButton: false,
                        timer: 2500
                    });
                }
            } catch (e) {
                // Abaikan gangguan jaringan sementara saat polling background
            } finally {
                isFetching = false;
                if (pendingPoll) {
                    const nextForce = pendingForce;
                    pendingPoll = false;
                    pendingForce = false;
                    poll(nextForce, false);
                }
            }
        }

        poll(true, true);
        const timerId = global.setInterval(function () {
            if (typeof document === 'undefined' || document.visibilityState === 'visible') {
                poll(false, false);
            }
        }, intervalMs);

        if (typeof document !== 'undefined') {
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') poll(false, false);
            });
        }
        if (typeof global.addEventListener === 'function') {
            global.addEventListener('focus', function () { poll(false, false); });
        }
        subscribePing(function () {
            poll(true, false);
        });

        return { poll: poll, timerId: timerId };
    }

    global.OtwSlikSync = {
        escapeHtml: escapeHtml,
        resolveBaseUrl: resolveBaseUrl,
        buildHeaders: buildHeaders,
        broadcastPing: broadcastPing,
        subscribePing: subscribePing,
        confirmDeletePengajuan: confirmDeletePengajuan,
        initKomiteLiveSync: initKomiteLiveSync
    };
})(window);
