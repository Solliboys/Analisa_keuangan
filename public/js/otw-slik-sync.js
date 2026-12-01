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

    global.OtwSlikSync = {
        escapeHtml: escapeHtml,
        resolveBaseUrl: resolveBaseUrl,
        buildHeaders: buildHeaders,
        broadcastPing: broadcastPing,
        subscribePing: subscribePing,
        confirmDeletePengajuan: confirmDeletePengajuan
    };
})(window);
