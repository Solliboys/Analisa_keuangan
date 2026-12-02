// ========================================================
// KOMPRESI GAMBAR CLIENT-SIDE (HTML5 Canvas)
// ========================================================
async function kompresBerkasJikaGambar(file, maxWidth = 1600, quality = 0.75) {
    if (!file) return null;
    const isImage = (file.type && file.type.startsWith('image/')) || /\.(jpe?g|png|webp|bmp)$/i.test(file.name);
    if (!isImage) return file; // Non-gambar (PDF, TXT) dikembalikan apa adanya

    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                let w = img.width;
                let h = img.height;
                if (w > maxWidth || h > maxWidth) {
                    if (w > h) {
                        h = Math.round((h * maxWidth) / w);
                        w = maxWidth;
                    } else {
                        w = Math.round((w * maxWidth) / h);
                        h = maxWidth;
                    }
                }
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob(function(blob) {
                    if (blob && blob.size < file.size) {
                        const newName = file.name.replace(/\.[^/.]+$/, ".jpg");
                        const compressedFile = new File([blob], newName, {
                            type: 'image/jpeg',
                            lastModified: Date.now()
                        });
                        resolve(compressedFile);
                    } else {
                        resolve(file);
                    }
                }, 'image/jpeg', quality);
            };
            img.onerror = function() { resolve(file); };
            img.src = e.target.result;
        };
        reader.onerror = function() { resolve(file); };
        reader.readAsDataURL(file);
    });
}
window.kompresBerkasJikaGambar = kompresBerkasJikaGambar;

if (typeof window.escapeHtmlText !== 'function') {
    window.escapeHtmlText = function(str) {
        if (str === null || str === undefined || str === '') return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };
}

function formatRupiahInput(angka) {
    if (!angka) return '0';
    let number_string = angka.toString().replace(/[^,\d]/g, '');
    let split = number_string.split(',');
    let sisa = split[0].length % 3;
    let rupiah = split[0].substr(0, sisa);
    let ribuan = split[0].substr(sisa).match(/\d{3}/gi);
    if (ribuan) {
        let separator = sisa ? '.' : '';
        rupiah += separator + ribuan.join('.');
    }
    return split[1] !== undefined ? rupiah + ',' + split[1] : rupiah;
}
window.formatRupiahInput = formatRupiahInput;

window.CAN_EDIT_SLIK = window.CAN_EDIT_SLIK ?? true;
window.PETUGAS_SLIK_AKTIF = window.PETUGAS_SLIK_AKTIF ?? 0;
window.slikDokumenUploaded = window.slikDokumenUploaded || {};
window.daftarPermohonanSlikArray = window.daftarPermohonanSlikArray || [];

function findSlikRowItem(idx) {
    const list = Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [];
    const target = parseInt(idx, 10);
    const byIndex = list.find(r => r && r.index !== undefined && r.index !== null && parseInt(r.index, 10) === target);
    if (byIndex) return byIndex;
    const hasAnyExplicitIndex = list.some(r => r && r.index !== undefined && r.index !== null);
    if (!hasAnyExplicitIndex && list[target]) {
        return list[target];
    }
    return null;
}
window.findSlikRowItem = findSlikRowItem;

/**
 * Dialog Pop-up Konfirmasi Kirim Pengajuan SLIK ke Petugas SLIK
 */
async function konfirmasiKirimPengajuanKePetugasSlik(idxTarget = null) {
    if (!Array.isArray(window.daftarPermohonanSlikArray) || window.daftarPermohonanSlikArray.length === 0) {
        const emptyMsg = 'Belum ada subjek permohonan SLIK. Silakan klik "+ Tambah SLIK" terlebih dahulu.';
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: 'Daftar SLIK Masih Kosong', text: emptyMsg });
        } else {
            alert(emptyMsg);
        }
        return;
    }
    const elNama1 = document.getElementById("nama_debitur");
    const elNama2 = document.getElementById("nama_debitur_tab2");
    const namaDebitur = (elNama1?.value || elNama2?.value || window.NAMA_DEBITUR_VAL || "Debitur").trim().toUpperCase();

    if (typeof Swal !== 'undefined') {
        const safeNamaDebitur = (typeof escapeHtmlText === 'function')
            ? escapeHtmlText(namaDebitur)
            : String(namaDebitur || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
        Swal.fire({
            title: 'Kirim Pengajuan SLIK ke Petugas SLIK?',
            html: '<div class="text-left text-xs text-slate-600 space-y-3 pt-1">' +
                  '  <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl text-blue-900 leading-relaxed">' +
                  '    Permohonan pengecekan riwayat fasilitas kredit debitur <b>' + safeNamaDebitur + '</b> akan dikirimkan langsung ke antrean kerja <b>Petugas Verifikator SLIK OJK</b>.' +
                  '  </div>' +
                  '  <div class="text-[11.5px] text-slate-600 leading-relaxed space-y-1.5 pl-1">' +
                  '    <p>• <b>Petugas SLIK</b> akan melakukan penarikan data iDeb resmi dan mengunggah berkas hasil verifikasi ke sistem.</p>' +
                  '    <p>• Sebagai Account Officer (Pengusul), Anda <b>dapat langsung melanjutkan pengisian formulir ke tahap berikutnya</b> tanpa terhambat.</p>' +
                  '  </div>' +
                  '</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#2563eb',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Kirim ke Petugas SLIK',
            cancelButtonText: 'Batal',
            reverseButtons: true
        }).then(async (result) => {
            if (result.isConfirmed) {
                await eksekusiKirimKePetugasSlik(idxTarget);
            }
        });
    } else {
        if (confirm(`Kirim permohonan pengecekan SLIK untuk ${namaDebitur} ke Petugas SLIK OJK?`)) {
            await eksekusiKirimKePetugasSlik(idxTarget);
        }
    }
}
window.konfirmasiKirimPengajuanKePetugasSlik = konfirmasiKirimPengajuanKePetugasSlik;

/**
 * Eksekusi AJAX pengiriman permohonan SLIK ke Petugas SLIK
 */
async function eksekusiKirimKePetugasSlik(idxTarget = null) {
    const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
    const baseUrl = ((typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '')).replace(/\/+$/, '');
    
    // Tampilkan loading modal
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Mengirim Pengajuan...',
            text: 'Meneruskan permohonan ke antrean Petugas SLIK OJK',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });
    }

    try {
        const formData = new FormData();
        formData.append('kredit_id', kid);
        formData.append('daftar_permohonan_slik', JSON.stringify(window.daftarPermohonanSlikArray || []));

        const res = await fetch(baseUrl + '/pengajuan/kirim-ke-petugas-slik', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });

        const data = await res.json();
        if (data.status) {
            if (data.daftar_permohonan_slik) {
                try {
                    window.daftarPermohonanSlikArray = JSON.parse(data.daftar_permohonan_slik);
                } catch(errParse){}
                const hiddenDaftar = document.getElementById('hidden_daftar_permohonan_slik');
                if (hiddenDaftar) hiddenDaftar.value = JSON.stringify(window.daftarPermohonanSlikArray || []);
            }

            // Update input status slik di form
            const nextStatusSlik = data.status_slik || 'Menunggu Pengecekan';
            const inpStatusSlik = document.getElementById('inputStatusSlik');
            if (inpStatusSlik) inpStatusSlik.value = nextStatusSlik;
            const hiddenStatusSlik = document.getElementById('hidden_status_slik');
            if (hiddenStatusSlik) hiddenStatusSlik.value = nextStatusSlik;

            // Update badge & tampilan banner alur SLIK
            if (typeof updateBannerAlurPetugasSlik === 'function') {
                updateBannerAlurPetugasSlik(nextStatusSlik, data.hasil_slik || 'Menunggu');
            }

            // Sinkronkan status baris dari hasil server agar baris yang sudah Telah Terbit tidak tertimpa Menunggu
            if (typeof syncDomBarisSlikDariArray === 'function') {
                syncDomBarisSlikDariArray();
            }
            markSlikSubjectsDirty(false);
            broadcastSlikSyncPing(kid);
            if (typeof pollLiveStatusSlik === 'function') {
                pollLiveStatusSlik(true, { suppressToast: true });
            }

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: 'Pengajuan SLIK Terkirim!',
                    text: data.message || 'Permohonan pemeriksaan SLIK berhasil masuk antrean Petugas SLIK OJK.',
                    confirmButtonColor: '#2563eb',
                    confirmButtonText: 'Lanjutkan Pengisian Form'
                });
            }
        } else {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Mengirim',
                    text: data.message || 'Terjadi kesalahan sistem.'
                });
            }
        }
    } catch (err) {
        console.error('Error kirim permohonan ke petugas slik:', err);
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'error',
                title: 'Gangguan Jaringan',
                text: 'Gagal menghubungi server untuk mengirim permohonan.'
            });
        }
    }
}
window.eksekusiKirimKePetugasSlik = eksekusiKirimKePetugasSlik;

function pesanPetugasSlikAktif() {
    konfirmasiKirimPengajuanKePetugasSlik();
}
window.pesanPetugasSlikAktif = pesanPetugasSlikAktif;

// ========================================================
// SINKRONISASI OTOMATIS DATA DEBITUR DARI TAB SEBELUMNYA
// ========================================================
function sinkronisasiDataDebiturKeSlik(isInit = false) {
    const isBu = Boolean(window.IS_BADAN_USAHA || document.getElementById("nama_usaha_bu") || document.getElementById("jenis_debitur_bu"));
    const elNama1 = document.getElementById("nama_debitur");
    const elNama2 = document.getElementById("nama_debitur_tab2");
    const elNamaBu = document.getElementById("nama_usaha_bu");
    let namaVal = isBu
        ? ((elNamaBu?.value || elNama1?.value || elNama2?.value || "").trim().toUpperCase())
        : ((elNama1?.value || elNama2?.value || "").trim().toUpperCase());

    let nikVal = "";
    if (isBu) {
        nikVal = (document.getElementById("npwp_usaha_bu")?.value || document.getElementById("nib_bu")?.value || "").trim();
    } else {
        nikVal = (document.getElementById("npwp_pribadi")?.value || "").trim();
    }

    const elJd = (isBu ? document.getElementById("jenis_debitur_bu") : null) || document.getElementById("jenis_debitur");
    const jdVal = (elJd?.value || (isBu ? "Badan Usaha" : "Individu")).toLowerCase();
    const entitas = (isBu || jdVal.includes("badan") || jdVal.includes("usaha") || jdVal.includes("pt") || jdVal.includes("cv")) ? "B" : "I";

    const row0 = findSlikRowItem(0);
    if (!row0 || !/pemohon|badan usaha/i.test(row0.keterkaitan || '')) {
        const hiddenNikOnly = document.getElementById("hidden_slik_nik");
        if (hiddenNikOnly && nikVal) hiddenNikOnly.value = nikVal;
        return;
    }

    // Pada pemuatan awal, jangan menimpa subjek yang sudah disimpan di DB dengan teks tab utama
    if (isInit && row0.nama && row0.nama !== 'Debitur Utama' && row0.no_id && row0.no_id !== '-') {
        return;
    }

    let updatedField = false;
    const cellNama = document.getElementById("cell-nama-0");
    if (cellNama && namaVal) {
        const nameSpan = cellNama.querySelector('span:first-child');
        if (nameSpan && nameSpan.textContent !== namaVal) {
            nameSpan.textContent = namaVal;
            updatedField = true;
        }
        if (row0.nama !== namaVal) {
            row0.nama = namaVal;
            updatedField = true;
        }
    }

    const cellNoid = document.getElementById("cell-noid-0");
    if (cellNoid && nikVal) {
        const noIdSpan = cellNoid.querySelector('span:first-child');
        if (noIdSpan) {
            if (noIdSpan.textContent !== nikVal) { noIdSpan.textContent = nikVal; updatedField = true; }
        } else if (cellNoid.textContent.trim() !== nikVal) {
            cellNoid.textContent = nikVal;
            updatedField = true;
        }
        if (row0.no_id !== nikVal) {
            row0.no_id = nikVal;
            updatedField = true;
        }
    }

    const cellReff = document.getElementById("cell-reff-0");
    const kid = document.getElementById("kredit_id")?.value || (window.KREDIT_ID_VAL || '1');
    const tahun = (window.TGL_TAHUN_VAL || String(new Date().getFullYear()));
    const baseReff = kid + "/BPR-SA/IDEB/" + tahun;
    const newReff = `${baseReff}|01|${entitas}|${nikVal || "-"}`;
    if (cellReff && (!isInit || !row0.no_reff || row0.no_reff === '-')) {
        if (cellReff.textContent.trim() !== newReff) {
            cellReff.textContent = newReff;
            cellReff.title = newReff;
            updatedField = true;
        }
        row0.no_reff = newReff;
    }

    if (!isInit && updatedField && typeof markSlikSubjectsDirty === 'function') {
        markSlikSubjectsDirty(true);
    }

    const hiddenDaftar = document.getElementById("hidden_daftar_permohonan_slik");
    if (hiddenDaftar) {
        hiddenDaftar.value = JSON.stringify(window.daftarPermohonanSlikArray || []);
    }

    const hiddenNik = document.getElementById("hidden_slik_nik");
    if (hiddenNik && nikVal) {
        hiddenNik.value = nikVal;
    }
}
window.sinkronisasiDataDebiturKeSlik = sinkronisasiDataDebiturKeSlik;

function pasangListenerSinkronisasiSlik() {
    sinkronisasiDataDebiturKeSlik(true);
    ["nama_debitur", "nama_debitur_tab2", "nama_usaha_bu", "npwp_pribadi", "npwp_usaha_bu", "nib_bu", "jenis_debitur", "jenis_debitur_bu"].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener("input", () => sinkronisasiDataDebiturKeSlik(false));
            el.addEventListener("change", () => sinkronisasiDataDebiturKeSlik(false));
        }
    });
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", pasangListenerSinkronisasiSlik);
} else {
    pasangListenerSinkronisasiSlik();
}
setTimeout(() => sinkronisasiDataDebiturKeSlik(true), 500);

let currentActiveSlikIndex = 0;
let permohonanCount = (Array.isArray(window.daftarPermohonanSlikArray) && window.daftarPermohonanSlikArray.length > 0)
    ? Math.max(...window.daftarPermohonanSlikArray.map(r => parseInt(r.index) || 0)) + 1
    : 0;

// Filter Pencarian Tabel SLIK
function filterTabelSlik(query) {
    const q = (query || '').toLowerCase().trim();
    const rows = document.querySelectorAll('#bodySlikIdeb tr.slik-row-item');
    rows.forEach(tr => {
        const text = tr.innerText.toLowerCase();
        tr.style.display = text.includes(q) ? '' : 'none';
    });
}
window.filterTabelSlik = filterTabelSlik;

// Download Berkas TXT di Browser
function downloadTxtContent(filename, text) {
    const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }, 200);
}
window.downloadTxtContent = downloadTxtContent;

// Toggle Checkbox Pilih Semua
function toggleSelectAllSlik(masterCheckbox) {
    const isChecked = masterCheckbox.checked;
    document.querySelectorAll('.slik-select-item').forEach(cb => {
        cb.checked = isChecked;
    });
}
window.toggleSelectAllSlik = toggleSelectAllSlik;

// Handler Checkbox "Nama Sama dengan Pemohon"
function toggleNamaSamaPemohon(checkbox) {
    const elNama = document.getElementById('inputSlikNama');
    const elNoId = document.getElementById('inputSlikNoId');
    const elKeterkaitan = document.getElementById('inputSlikKeterkaitan');
    const isBu = Boolean(window.IS_BADAN_USAHA || document.getElementById('nama_usaha_bu'));
    if (checkbox.checked) {
        const cellNamaRaw = document.getElementById('cell-nama-0')?.querySelector('span:first-child')?.textContent
            || document.getElementById('cell-nama-0')?.innerText
            || '';
        const namaPemohon = (isBu
            ? (document.getElementById('nama_usaha_bu')?.value || document.getElementById('nama_debitur')?.value || cellNamaRaw)
            : (document.getElementById('nama_debitur')?.value || document.getElementById('nama_debitur_tab2')?.value || cellNamaRaw)
        ).replace(/\s*\bPEMOHON\b\s*$/i, '').trim().toUpperCase();
        const cellNoIdRaw = (document.getElementById('cell-noid-0')?.innerText || '').replace(/^No\.\s*ID\s*\/\s*NIK:\s*/i, '');
        const noIdPemohon = (isBu
            ? (document.getElementById('npwp_usaha_bu')?.value || document.getElementById('nib_bu')?.value || cellNoIdRaw)
            : (document.getElementById('npwp_pribadi')?.value || cellNoIdRaw)
        ).trim();
        if (elNama && namaPemohon) elNama.value = namaPemohon;
        if (elNoId && noIdPemohon && noIdPemohon !== '-') elNoId.value = noIdPemohon;
        if (elKeterkaitan) elKeterkaitan.value = isBu ? 'Badan Usaha' : 'Pemohon';
    } else {
        if (elNama) elNama.value = '';
        if (elNoId) elNoId.value = '';
        if (elKeterkaitan) elKeterkaitan.value = '';
    }
}
window.toggleNamaSamaPemohon = toggleNamaSamaPemohon;

// Handler Upload File di Modal Tambah SLIK
function handleModalFileSlik(input, type) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const sizeKb = (file.size / 1024).toFixed(1) + ' KB';
        if (type === 'identitas') {
            const dropzone = document.getElementById('dropzoneIdentitas');
            if (dropzone) {
                dropzone.classList.remove('border-rose-500', 'bg-rose-50/50');
                dropzone.classList.add('border-emerald-400', 'bg-emerald-50/30');
            }
            const label = document.getElementById('labelFileIdentitas');
            const sub = document.getElementById('subFileIdentitas');
            if (label) {
                label.innerText = file.name;
                label.title = file.name;
                label.style.maxWidth = '100%';
                label.style.overflow = 'hidden';
                label.style.textOverflow = 'ellipsis';
                label.style.whiteSpace = 'nowrap';
            }
            if (sub) sub.innerText = sizeKb + ' • Siap diunggah';
        } else if (type === 'permohonan') {
            const dropzone = document.getElementById('dropzonePermohonan');
            if (dropzone) {
                dropzone.classList.remove('border-rose-500', 'bg-rose-50/50');
                dropzone.classList.add('border-emerald-400', 'bg-emerald-50/30');
            }
            const label = document.getElementById('labelFilePermohonan');
            const sub = document.getElementById('subFilePermohonan');
            if (label) {
                label.innerText = file.name;
                label.title = file.name;
                label.style.maxWidth = '100%';
                label.style.overflow = 'hidden';
                label.style.textOverflow = 'ellipsis';
                label.style.whiteSpace = 'nowrap';
            }
            if (sub) sub.innerText = sizeKb + ' • Siap diunggah';
        }
    }
}
window.handleModalFileSlik = handleModalFileSlik;

// Modal Tambah Permohonan SLIK
function bukaModalTambahPermohonanSlik(isEdit = false) {
    const modal = document.getElementById('modalTambahPermohonanSlik');
    if (modal) {
        if (!isEdit) {
            window.slikEditingIdx = null;
        }

        const dropId = document.getElementById('dropzoneIdentitas');
        const dropPerm = document.getElementById('dropzonePermohonan');
        if (dropId) {
            dropId.classList.remove('border-rose-500', 'bg-rose-50/50', 'border-emerald-400', 'bg-emerald-50/30');
            dropId.classList.add('border-slate-200');
        }
        if (dropPerm) {
            dropPerm.classList.remove('border-rose-500', 'bg-rose-50/50', 'border-emerald-400', 'bg-emerald-50/30');
            dropPerm.classList.add('border-slate-200');
        }

        const elNama = document.getElementById('inputSlikNama');
        const elNoId = document.getElementById('inputSlikNoId');
        const elCheck = document.getElementById('checkNamaSamaPemohon');
        const elKeterkaitan = document.getElementById('inputSlikKeterkaitan');
        const labelId = document.getElementById('labelFileIdentitas');
        const subId = document.getElementById('subFileIdentitas');
        const labelPerm = document.getElementById('labelFilePermohonan');
        const subPerm = document.getElementById('subFilePermohonan');

        if (elNama) elNama.value = '';
        if (elNoId) elNoId.value = '';
        if (elCheck) elCheck.checked = false;
        if (elKeterkaitan) elKeterkaitan.value = '';
        if (labelId) labelId.innerText = 'Drag and drop a file here or click';
        if (subId) subId.innerText = 'Format PDF / Gambar';
        if (labelPerm) labelPerm.innerText = 'Drag and drop a file here or click';
        if (subPerm) subPerm.innerText = 'Format PDF / TXT';

        const inpId = document.getElementById('inputSlikFileIdentitas');
        const inpPerm = document.getElementById('inputSlikFilePermohonan');
        if (inpId) inpId.value = '';
        if (inpPerm) inpPerm.value = '';

        modal.classList.remove('hidden');
    }
}
window.bukaModalTambahPermohonanSlik = bukaModalTambahPermohonanSlik;

function tutupModalTambahPermohonanSlik(skipFlush = false) {
    window.slikEditingIdx = null;
    const modal = document.getElementById('modalTambahPermohonanSlik');
    if (modal) modal.classList.add('hidden');
    if (!skipFlush && typeof flushPendingLiveSlikUpdate === 'function') {
        flushPendingLiveSlikUpdate();
    }
}
window.tutupModalTambahPermohonanSlik = tutupModalTambahPermohonanSlik;

// ========================================================
// SIMPAN PERMOHONAN SLIK (Auto-Upload & Auto-Save ke DB)
// ========================================================
async function simpanTambahPermohonanSlik() {
    const nama = (document.getElementById('inputSlikNama')?.value || '').trim().toUpperCase();
    let noId = (document.getElementById('inputSlikNoId')?.value || '').trim().replace(/\D/g, '');
    const keterkaitan = document.getElementById('inputSlikKeterkaitan')?.value || '';
    const entitas = (keterkaitan.toLowerCase().includes('badan') || keterkaitan.toLowerCase().includes('perusahaan') || keterkaitan.toLowerCase().includes('pt')) ? 'B' : 'I';

    if (!nama) {
        if (typeof showToast === 'function') showToast('Harap isi Nama subjek permohonan SLIK.', 'error');
        else alert('Harap isi Nama subjek permohonan SLIK.');
        return;
    }
    if (!noId) {
        if (typeof showToast === 'function') showToast('Harap isi Nomor Identitas (NIK/NPWP).', 'error');
        else alert('Harap isi Nomor Identitas (NIK/NPWP).');
        return;
    }
    if (!keterkaitan) {
        if (typeof showToast === 'function') showToast('Harap pilih Keterkaitan subjek.', 'error');
        else alert('Harap pilih Keterkaitan subjek.');
        return;
    }

    // Validasi Wajib Upload Berkas: Identitas & Permohonan
    const inpFileId = document.getElementById('inputSlikFileIdentitas');
    const inpFilePerm = document.getElementById('inputSlikFilePermohonan');
    const fileId = inpFileId?.files?.[0] || null;
    const filePerm = inpFilePerm?.files?.[0] || null;

    const dropId = document.getElementById('dropzoneIdentitas');
    const dropPerm = document.getElementById('dropzonePermohonan');

    const isEdit = (window.slikEditingIdx !== undefined && window.slikEditingIdx !== null);
    let editIdx = null;
    let existing = null;
    let dokData = null;

    if (isEdit) {
        editIdx = parseInt(window.slikEditingIdx);
        existing = (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === editIdx);
        dokData = (window.slikDokumenUploaded && window.slikDokumenUploaded[editIdx]) ? window.slikDokumenUploaded[editIdx] : null;
    }

    const hasId = Boolean(fileId || (dokData && dokData.identitas) || (existing && existing.file_identitas));
    const hasPerm = Boolean(filePerm || (dokData && dokData.permohonan) || (existing && existing.file_permohonan));

    if (!hasId || !hasPerm) {
        if (!hasId && dropId) {
            dropId.classList.remove('border-slate-200');
            dropId.classList.add('border-rose-500', 'bg-rose-50/50');
        }
        if (!hasPerm && dropPerm) {
            dropPerm.classList.remove('border-slate-200');
            dropPerm.classList.add('border-rose-500', 'bg-rose-50/50');
        }

        let pesan = 'Upload Identitas dan Upload Permohonan wajib diisi!';
        if (!hasId && hasPerm) {
            pesan = 'Upload Identitas (KTP/NPWP) wajib diisi!';
        } else if (hasId && !hasPerm) {
            pesan = 'Upload Permohonan (Surat Permohonan SLIK) wajib diisi!';
        }

        if (typeof showToast === 'function') showToast(pesan, 'error');
        else alert(pesan);
        return;
    }

    // ---- EDIT MODE: update existing entry ----
    if (isEdit) {
        window.slikEditingIdx = null;
        _pendingLiveSlikPayload = null;
        markSlikSubjectsDirty(true);

        // Upload new files if any
        const inpFileIdE = document.getElementById('inputSlikFileIdentitas');
        const inpFilePermE = document.getElementById('inputSlikFilePermohonan');
        const fileIdE = inpFileIdE?.files?.[0] || null;
        const filePermE = inpFilePermE?.files?.[0] || null;
        let uploadedDocsE = { identitas: null, permohonan: null };

        if (fileIdE || filePermE) {
            const fData = new FormData();
            const compFileIdE = fileIdE ? await kompresBerkasJikaGambar(fileIdE) : null;
            const compFilePermE = filePermE ? await kompresBerkasJikaGambar(filePermE) : null;
            const kidE = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
            if (kidE) fData.append('kredit_id', kidE);
            if (compFileIdE) fData.append('file_identitas', compFileIdE);
            if (compFilePermE) fData.append('file_permohonan', compFilePermE);
            const baseUrlE = (typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '');
            try {
                const resE = await fetch(baseUrlE + '/pengajuan/upload-dokumen-slik', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fData
                });
                const resDataE = await resE.json();
                if (resDataE.status && resDataE.files) {
                    if (resDataE.files.identitas) uploadedDocsE.identitas = resDataE.files.identitas;
                    if (resDataE.files.permohonan) uploadedDocsE.permohonan = resDataE.files.permohonan;
                }
            } catch(e2) { console.warn('Upload edit slik gagal:', e2); }
        }

        // Update in array
        if (existing) {
            existing.nama = nama;
            existing.no_id = noId;
            existing.keterkaitan = keterkaitan;
            if (uploadedDocsE.identitas) existing.file_identitas = uploadedDocsE.identitas;
            if (uploadedDocsE.permohonan) existing.file_permohonan = uploadedDocsE.permohonan;
        }

        // Update slikDokumenUploaded
        if (!window.slikDokumenUploaded) window.slikDokumenUploaded = {};
        if (!window.slikDokumenUploaded[editIdx]) window.slikDokumenUploaded[editIdx] = { nama: nama };
        else window.slikDokumenUploaded[editIdx].nama = nama;
        if (uploadedDocsE.identitas) window.slikDokumenUploaded[editIdx].identitas = uploadedDocsE.identitas;
        if (uploadedDocsE.permohonan) window.slikDokumenUploaded[editIdx].permohonan = uploadedDocsE.permohonan;

        // Update DOM cells secara aman (anti-XSS)
        const namaCell = document.getElementById('cell-nama-' + editIdx);
        const noIdCell = document.getElementById('cell-noid-' + editIdx);
        if (namaCell) {
            namaCell.innerHTML = '';
            const wrapDiv = document.createElement('div');
            wrapDiv.className = 'flex items-center gap-1';
            const spNama = document.createElement('span');
            spNama.textContent = nama;
            const spKet = document.createElement('span');
            spKet.className = 'text-[9px] font-bold px-1 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/60 uppercase';
            spKet.textContent = keterkaitan;
            wrapDiv.appendChild(spNama);
            wrapDiv.appendChild(spKet);
            namaCell.appendChild(wrapDiv);
        }
        if (noIdCell) noIdCell.textContent = noId;

        // Update hidden input & save
        const hiddenInputE = document.getElementById('hidden_daftar_permohonan_slik');
        if (hiddenInputE) hiddenInputE.value = JSON.stringify(window.daftarPermohonanSlikArray);
        markSlikSubjectsDirty(true);

        tutupModalTambahPermohonanSlik(true);

        if (typeof simpanForm === 'function') await simpanForm(false, false);
        broadcastSlikSyncPing(document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || ''));
        if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Data permohonan SLIK berhasil diperbarui!', showConfirmButton: false, timer: 2000 });
        }
        return;
    }
    // ---- END EDIT MODE ----

    const btnSimpan = document.querySelector('#modalTambahPermohonanSlik button[onclick="simpanTambahPermohonanSlik()"]');
    const originalText = btnSimpan ? btnSimpan.innerHTML : 'Simpan';
    if (btnSimpan) {
        btnSimpan.disabled = true;
        btnSimpan.innerHTML = '<span class="inline-block animate-spin mr-1">&#9696;</span> Menyimpan...';
    }

    // Tandai perubahan lokal sebelum tutup modal & upload async agar polling live tidak menimpa
    _pendingLiveSlikPayload = null;
    markSlikSubjectsDirty(true);
    tutupModalTambahPermohonanSlik(true);

    let uploadedDocs = { identitas: null, permohonan: null };

    // Pastikan draft kredit_id sudah terbentuk sebelum upload dokumen & menyusun no_reff
    let activeKid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
    if (!activeKid && typeof simpanForm === 'function') {
        await simpanForm(false, false);
        activeKid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
        if (activeKid) {
            window.KREDIT_ID_VAL = activeKid;
        }
    }

    // Upload files ke backend agar tersimpan permanen di server (dengan kompresi)
    if (fileId || filePerm) {
        const formData = new FormData();
        const compFileId = fileId ? await kompresBerkasJikaGambar(fileId) : null;
        const compFilePerm = filePerm ? await kompresBerkasJikaGambar(filePerm) : null;
        const kidAdd = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || activeKid || '');
        if (kidAdd) formData.append('kredit_id', kidAdd);
        if (compFileId) formData.append('file_identitas', compFileId);
        if (compFilePerm) formData.append('file_permohonan', compFilePerm);

        const baseUrl = (typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '');
        try {
            const res = await fetch(baseUrl + '/pengajuan/upload-dokumen-slik', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            });
            const resData = await res.json();
            if (resData.status && resData.files) {
                if (resData.files.identitas) uploadedDocs.identitas = resData.files.identitas;
                if (resData.files.permohonan) uploadedDocs.permohonan = resData.files.permohonan;
            }
        } catch (e) {
            console.warn('Upload berkas slik gagal:', e);
            if (fileId) {
                uploadedDocs.identitas = {
                    name: fileId.name,
                    size: (fileId.size / 1024).toFixed(1) + ' KB',
                    url: URL.createObjectURL(fileId)
                };
            }
            if (filePerm) {
                uploadedDocs.permohonan = {
                    name: filePerm.name,
                    size: (filePerm.size / 1024).toFixed(1) + ' KB',
                    url: URL.createObjectURL(filePerm)
                };
            }
        }
    }

    permohonanCount++;
    const existingMaxIdx = (Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [])
        .reduce((mx, r) => Math.max(mx, Number.isFinite(parseInt(r?.index, 10)) ? parseInt(r.index, 10) : -1), -1);
    const newIdx = Math.max(permohonanCount - 1, existingMaxIdx + 1);

    const kodeUrut = String(permohonanCount).padStart(2, '0');
    const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || activeKid || '1');
    if (kid && kid !== '1') {
        window.KREDIT_ID_VAL = kid;
    }
    const tahun = (window.TGL_TAHUN_VAL || String(new Date().getFullYear()));
    const noReff = `${kid}/BPR-SA/IDEB/${tahun}|${kodeUrut}|${entitas}|${noId}`;

    const bulanList = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const d = new Date();
    const tglSekarang = `${d.getDate()} ${bulanList[d.getMonth()]} ${d.getFullYear()}`;
    const pengusulNama = window.USER_NAMA_VAL || document.getElementById('cell-pengusul-0')?.innerText.trim() || 'Staff Pengusul Kredit';

    const rowData = {
        index: newIdx,
        nama: nama,
        no_id: noId,
        keterkaitan: keterkaitan,
        no_reff: noReff,
        tanggal: tglSekarang,
        status: 'Belum Terbit',
        hasil: 'Menunggu',
        pengusul: pengusulNama,
        file_identitas: uploadedDocs.identitas,
        file_permohonan: uploadedDocs.permohonan
    };

    window.daftarPermohonanSlikArray.push(rowData);
    window.slikDokumenUploaded[newIdx] = {
        nama: nama,
        identitas: uploadedDocs.identitas,
        permohonan: uploadedDocs.permohonan
    };

    // Update hidden input agar masuk form submission
    const hiddenInput = document.getElementById('hidden_daftar_permohonan_slik');
    if (hiddenInput) {
        hiddenInput.value = JSON.stringify(window.daftarPermohonanSlikArray);
    }
    markSlikSubjectsDirty(true);

    renderTabelPermohonanSlik(window.daftarPermohonanSlikArray);

    tutupModalTambahPermohonanSlik(true);

    if (btnSimpan) {
        btnSimpan.disabled = false;
        btnSimpan.innerHTML = originalText;
    }

    // Auto Simpan ke Database
    let saveResult = true;
    if (typeof simpanForm === 'function') {
        saveResult = await simpanForm(false, false);
    }
    const savedKid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || kid);
    if (saveResult !== false) {
        broadcastSlikSyncPing(savedKid);
    }

    const isPetugasSlikWajib = (window.PETUGAS_SLIK_AKTIF === 1 && !window.CAN_EDIT_SLIK);

    if (isPetugasSlikWajib) {
        // Ketika fitur slik harus petugas slik yang upload, langsung munculkan pop-up kirim pengajuan ke petugas slik
        setTimeout(() => {
            konfirmasiKirimPengajuanKePetugasSlik(newIdx);
        }, 350);
    } else {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: `Permohonan SLIK (${nama}) berhasil disimpan!`,
                showConfirmButton: false,
                timer: 2000
            });
        }
    }
}
window.simpanTambahPermohonanSlik = simpanTambahPermohonanSlik;

// ========================================================
// SPLIT BUTTON DROPDOWN — PROSES / EDIT DATA UPLOAD
// ========================================================

var _slikDropdownEl = null;
var _slikDropdownIdx = null;

function _closeSlikDropdown() {
    if (_slikDropdownEl && _slikDropdownEl.parentNode) {
        _slikDropdownEl.parentNode.removeChild(_slikDropdownEl);
    }
    _slikDropdownEl = null;
    _slikDropdownIdx = null;
}

function tutupDropdownProsesSlik(idx) {
    _closeSlikDropdown();
}
window.tutupDropdownProsesSlik = tutupDropdownProsesSlik;

function toggleDropdownProsesSlik(e, idx) {
    if (e) {
        if (e.stopPropagation) e.stopPropagation();
        if (e.preventDefault) e.preventDefault();
    }

    // Jika sudah terbuka untuk idx yang sama, tutup
    if (_slikDropdownIdx === idx && _slikDropdownEl) {
        _closeSlikDropdown();
        return;
    }

    _closeSlikDropdown();

    var btn = (e && (e.currentTarget || e.target)) ? (e.currentTarget || e.target).closest('button') : null;
    if (!btn) {
        btn = document.querySelector('[data-proses-idx="' + idx + '"]');
    }
    var rect = btn ? btn.getBoundingClientRect() : { bottom: 200, left: 200 };

    var dd = document.createElement('div');
    dd.id = 'slikBodyDropdown';
    dd.style.cssText = [
        'position:fixed',
        'top:' + (rect.bottom + 4) + 'px',
        'left:' + rect.left + 'px',
        'z-index:999999',
        'background:#ffffff',
        'border:1px solid #cbd5e1',
        'border-radius:10px',
        'box-shadow:0 12px 30px rgba(0,0,0,0.2)',
        'min-width:200px',
        'overflow:hidden',
        'display:block'
    ].join(';');

    var isPetugasAktif = (parseInt(window.PETUGAS_SLIK_AKTIF, 10) === 1);
    var isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().indexOf('slik') !== -1);
    var bolehUploadHasil = (!isPetugasAktif || isPetugasRole);

    if (bolehUploadHasil) {
        var btnProses = document.createElement('button');
        btnProses.type = 'button';
        btnProses.style.cssText = 'display:flex;align-items:center;gap:10px;width:100%;text-align:left;padding:11px 14px;font-size:12px;font-weight:600;color:#1e293b;background:#ffffff;border:none;cursor:pointer;border-bottom:1px solid #f1f5f9;';
        btnProses.innerHTML = '<svg width="15" height="15" fill="none" stroke="#2563eb" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg><span>Proses (Upload Hasil)</span>';
        btnProses.onmouseenter = function() { this.style.background = '#eff6ff'; };
        btnProses.onmouseleave = function() { this.style.background = '#ffffff'; };
        btnProses.onclick = function(ev) {
            if (ev && ev.stopPropagation) ev.stopPropagation();
            _closeSlikDropdown();
            bukaModalUploadHasilSlik(idx);
        };
        dd.appendChild(btnProses);
    }

    var btnEdit = document.createElement('button');
    btnEdit.type = 'button';
    btnEdit.style.cssText = 'display:flex;align-items:center;gap:10px;width:100%;text-align:left;padding:11px 14px;font-size:12px;font-weight:600;color:#1e293b;background:#ffffff;border:none;cursor:pointer;';
    btnEdit.innerHTML = '<svg width="15" height="15" fill="none" stroke="#d97706" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg><span>Edit Data Upload</span>';
    btnEdit.onmouseenter = function() { this.style.background = '#fffbeb'; };
    btnEdit.onmouseleave = function() { this.style.background = '#ffffff'; };
    btnEdit.onclick = function(ev) {
        if (ev && ev.stopPropagation) ev.stopPropagation();
        _closeSlikDropdown();
        bukaModalEditPermohonanSlik(idx);
    };

    dd.appendChild(btnEdit);
    document.body.appendChild(dd);
    _slikDropdownEl = dd;
    _slikDropdownIdx = idx;
}
window.toggleDropdownProsesSlik = toggleDropdownProsesSlik;

// Tutup dropdown jika klik di luar dropdown dan bukan di tombol Proses
document.addEventListener('click', function(e) {
    if (!_slikDropdownEl) return;
    var target = e.target;
    if (target.closest && (target.closest('#slikBodyDropdown') || target.closest('[onclick*="toggleDropdownProsesSlik"]') || target.closest('[data-proses-idx]'))) {
        return;
    }
    _closeSlikDropdown();
});

window.addEventListener('scroll', function() { _closeSlikDropdown(); }, true);
window.addEventListener('resize', function() { _closeSlikDropdown(); });

function bukaModalEditPermohonanSlik(idx) {
    var existing = null;
    for (var i = 0; i < window.daftarPermohonanSlikArray.length; i++) {
        if (parseInt(window.daftarPermohonanSlikArray[i].index) === parseInt(idx)) {
            existing = window.daftarPermohonanSlikArray[i];
            break;
        }
    }
    if (!existing) {
        alert('Data permohonan tidak ditemukan.');
        return;
    }

    window.slikEditingIdx = idx;
    bukaModalTambahPermohonanSlik(true);

    var elNama = document.getElementById('inputSlikNama');
    var elNoId = document.getElementById('inputSlikNoId');
    var elKeterkaitan = document.getElementById('inputSlikKeterkaitan');
    if (elNama) elNama.value = existing.nama || '';
    if (elNoId) elNoId.value = existing.no_id || '';
    if (elKeterkaitan) elKeterkaitan.value = existing.keterkaitan || '';

    var dokData = (window.slikDokumenUploaded && window.slikDokumenUploaded[idx]) ? window.slikDokumenUploaded[idx] : null;
    var fileId = (dokData && dokData.identitas) ? dokData.identitas : (existing.file_identitas || null);
    var filePerm = (dokData && dokData.permohonan) ? dokData.permohonan : (existing.file_permohonan || null);

    var dropId = document.getElementById('dropzoneIdentitas');
    var dropPerm = document.getElementById('dropzonePermohonan');

    if (fileId) {
        if (dropId) {
            dropId.classList.remove('border-slate-200', 'border-rose-500', 'bg-rose-50/50');
            dropId.classList.add('border-emerald-400', 'bg-emerald-50/30');
        }
        var lblId = document.getElementById('labelFileIdentitas');
        var subId = document.getElementById('subFileIdentitas');
        if (lblId) {
            lblId.innerText = fileId.name || 'File sudah ada';
            lblId.title = lblId.innerText;
            lblId.style.maxWidth = '100%';
            lblId.style.overflow = 'hidden';
            lblId.style.textOverflow = 'ellipsis';
            lblId.style.whiteSpace = 'nowrap';
        }
        if (subId) subId.innerText = (fileId.size || '') + ' • File ada di server';
    }
    if (filePerm) {
        if (dropPerm) {
            dropPerm.classList.remove('border-slate-200', 'border-rose-500', 'bg-rose-50/50');
            dropPerm.classList.add('border-emerald-400', 'bg-emerald-50/30');
        }
        var lblPerm = document.getElementById('labelFilePermohonan');
        var subPerm = document.getElementById('subFilePermohonan');
        if (lblPerm) {
            lblPerm.innerText = filePerm.name || 'File sudah ada';
            lblPerm.title = lblPerm.innerText;
            lblPerm.style.maxWidth = '100%';
            lblPerm.style.overflow = 'hidden';
            lblPerm.style.textOverflow = 'ellipsis';
            lblPerm.style.whiteSpace = 'nowrap';
        }
        if (subPerm) subPerm.innerText = (filePerm.size || '') + ' • File ada di server';
    }
}
window.bukaModalEditPermohonanSlik = bukaModalEditPermohonanSlik;


// Hapus Baris Permohonan SLIK & Auto Simpan
let _isDeletingSlikRow = false;
async function hapusBarisPermohonanSlik(idx) {
    if (_isDeletingSlikRow) return;
    if (!confirm('Apakah Anda yakin ingin menghapus permohonan SLIK ini?')) {
        return;
    }

    _isDeletingSlikRow = true;
    try {
        const targetIdx = parseInt(idx, 10);
        const removedRow = (typeof findSlikRowItem === 'function')
            ? findSlikRowItem(targetIdx)
            : (Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [])
                .find((r, i) => parseInt(r && r.index !== undefined && r.index !== null ? r.index : i, 10) === targetIdx);
        const removedName = String(removedRow?.nama || '').trim().toLowerCase();
        _pendingLiveSlikPayload = null;

        window.daftarPermohonanSlikArray = (Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [])
            .filter((r, i) => parseInt(r && r.index !== undefined && r.index !== null ? r.index : i, 10) !== targetIdx);
        if (window.slikDokumenUploaded) {
            delete window.slikDokumenUploaded[idx];
            delete window.slikDokumenUploaded[String(targetIdx)];
        }

        if (Array.isArray(window.slikFasilitasArray) && window.slikFasilitasArray.length > 0) {
            const beforeLen = window.slikFasilitasArray.length;
            window.slikFasilitasArray = window.slikFasilitasArray.filter(fac => {
                if (fac && fac.subjek_index !== undefined && fac.subjek_index !== null && String(fac.subjek_index).trim() !== '') {
                    return parseInt(fac.subjek_index, 10) !== targetIdx;
                }
                if (window.daftarPermohonanSlikArray.length === 0) {
                    return false;
                }
                if (removedName !== '') {
                    return String(fac?.nama_debitur || '').trim().toLowerCase() !== removedName;
                }
                return true;
            });
            if (beforeLen !== window.slikFasilitasArray.length) {
                window._slikExplicitClear = (window.slikFasilitasArray.length === 0);
                if (typeof hitungMetrikRingkasanSlik === 'function') {
                    hitungMetrikRingkasanSlik(window.slikFasilitasArray, true);
                }
                if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
                    sinkronkanHiddenFasilitasSlik();
                }
            }
        }

        const hiddenInput = document.getElementById('hidden_daftar_permohonan_slik');
        if (hiddenInput) {
            hiddenInput.value = JSON.stringify(window.daftarPermohonanSlikArray);
        }
        markSlikSubjectsDirty(true);
        renderTabelPermohonanSlik(window.daftarPermohonanSlikArray);

        // Auto Simpan ke Database
        let saveOk = true;
        if (typeof simpanForm === 'function') {
            const resSave = await simpanForm(false, false);
            saveOk = (resSave !== false);
        }
        window._slikExplicitClear = false;
        if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
            sinkronkanHiddenFasilitasSlik();
        }
        const kidDel = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
        if (saveOk && kidDel) {
            broadcastSlikSyncPing(kidDel, 'delete');
        }

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: saveOk ? 'info' : 'error',
                title: saveOk ? 'Permohonan SLIK dihapus & perubahan tersimpan' : 'Gagal menyimpan penghapusan SLIK ke server',
                showConfirmButton: false,
                timer: 2000
            });
        }
    } finally {
        _isDeletingSlikRow = false;
    }
}
window.hapusBarisPermohonanSlik = hapusBarisPermohonanSlik;

// ========================================================
// MODAL LIHAT DOKUMEN PENGAJUAN SLIK
// ========================================================
window.activePreviewDocIdx = null;

function bukaModalLihatDokumenSlik(idx) {
    const modal = document.getElementById('modalLihatDokumenSlik');
    if (!modal) return;

    window.activePreviewDocIdx = idx;
    const data = (window.slikDokumenUploaded && window.slikDokumenUploaded[idx]) ? window.slikDokumenUploaded[idx] : null;
    const subTitle = document.getElementById('modalLihatDokumenSub');
    if (subTitle) {
        subTitle.textContent = data ? `Subjek: ${data.nama || 'Debitur / Pihak Terkait'}` : 'Berkas identitas dan permohonan';
    }

    // Identitas
    const namaId = document.getElementById('lihatDocNamaIdentitas');
    const btnId = document.getElementById('lihatDocBtnIdentitas');
    if (data && data.identitas) {
        if (namaId) namaId.textContent = `${data.identitas.name} (${data.identitas.size})`;
        if (btnId) {
            btnId.innerHTML = `<button type="button" onclick="previewFilePengajuanSlik('identitas')" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-md transition shadow-2xs inline-flex items-center gap-1 cursor-pointer">
                <span>Buka</span> &rarr;
            </button>`;
        }
    } else {
        if (namaId) namaId.textContent = 'Belum ada dokumen identitas yang diunggah';
        if (btnId) btnId.innerHTML = `<span class="text-xs text-slate-400 italic">Tidak ada berkas</span>`;
    }

    // Permohonan
    const namaPerm = document.getElementById('lihatDocNamaPermohonan');
    const btnPerm = document.getElementById('lihatDocBtnPermohonan');
    if (data && data.permohonan) {
        if (namaPerm) namaPerm.textContent = `${data.permohonan.name} (${data.permohonan.size})`;
        if (btnPerm) {
            btnPerm.innerHTML = `<button type="button" onclick="previewFilePengajuanSlik('permohonan')" class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-md transition shadow-2xs inline-flex items-center gap-1 cursor-pointer">
                <span>Buka</span> &rarr;
            </button>`;
        }
    } else {
        if (namaPerm) namaPerm.textContent = 'Belum ada dokumen permohonan yang diunggah';
        if (btnPerm) btnPerm.innerHTML = `<span class="text-xs text-slate-400 italic">Tidak ada berkas</span>`;
    }

    modal.classList.remove('hidden');
    modal.style.display = 'flex';
}
window.bukaModalLihatDokumenSlik = bukaModalLihatDokumenSlik;

function tutupModalLihatDokumenSlik() {
    const modal = document.getElementById('modalLihatDokumenSlik');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
    }
}
window.tutupModalLihatDokumenSlik = tutupModalLihatDokumenSlik;

// Pratinjau Dokumen SLIK di dalam Popup (Tanpa Pindah URL)
function previewFilePengajuanSlik(docType) {
    const activeIdx = window.activePreviewDocIdx;
    const data = (window.slikDokumenUploaded && window.slikDokumenUploaded[activeIdx]) ? window.slikDokumenUploaded[activeIdx] : null;
    if (!data || !data[docType]) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: 'Berkas Tidak Ditemukan',
                text: 'Dokumen belum diunggah untuk subjek ini.',
                confirmButtonColor: '#2563eb'
            });
        } else {
            alert('Berkas tidak ditemukan.');
        }
        return;
    }

    const doc = data[docType];
    const previewModal = document.getElementById('modalPreviewDocSlik');
    const previewTitle = document.getElementById('previewDocTitle');
    const previewSub = document.getElementById('previewDocSub');
    const previewDownloadBtn = document.getElementById('previewDocDownloadBtn');
    const container = document.getElementById('previewDocContainer');

    if (!previewModal || !container) return;

    const labelTipe = docType === 'identitas' ? 'Pratinjau Dokumen Identitas (KTP/NPWP)' : 'Pratinjau Dokumen Permohonan SLIK';
    if (previewTitle) previewTitle.textContent = labelTipe;
    if (previewSub) previewSub.textContent = `${doc.name || ''} ${doc.size ? '(' + doc.size + ')' : ''}`;

    const cleanBase = (window.BASE_URL || '').replace(/\/+$/, '');
    const docUrl = String(doc.url || '').trim();
    let fullUrl = docUrl.startsWith('http://') || docUrl.startsWith('https://') || docUrl.startsWith('blob:')
        ? docUrl
        : (cleanBase + '/' + docUrl.replace(/^\/+/, ''));
    if (/^(javascript:|data:text\/html|data:image\/svg)/i.test(fullUrl)) {
        fullUrl = '#';
    }

    if (previewDownloadBtn) {
        previewDownloadBtn.href = fullUrl;
        previewDownloadBtn.classList.remove('hidden');
        previewDownloadBtn.classList.add('inline-flex');
    }

    let hintUrl = '';
    try {
        const uObj = new URL(fullUrl, window.location.origin);
        hintUrl = uObj.searchParams.get('file') || uObj.pathname || '';
    } catch (e) {
        hintUrl = fullUrl.split('?')[0];
    }
    const ext = ((doc.name || hintUrl).split('.').pop() || '').toLowerCase().split('?')[0];

    container.innerHTML = '';
    if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].includes(ext)) {
        const wrap = document.createElement('div');
        wrap.className = 'p-2 flex items-center justify-center w-full';
        const img = document.createElement('img');
        img.src = fullUrl;
        img.alt = doc.name || 'Dokumen';
        img.className = 'max-h-[70vh] max-w-full object-contain rounded-lg shadow-sm';
        img.onerror = function() {
            wrap.innerHTML = '';
            const errDiv = document.createElement('div');
            errDiv.className = 'text-center p-6 text-slate-500 text-xs';
            const p1 = document.createElement('p');
            p1.className = 'font-semibold mb-1 text-slate-700';
            p1.textContent = 'Gagal memuat gambar';
            const p2 = document.createElement('p');
            p2.className = 'text-slate-400 mb-3';
            p2.textContent = 'Berkas tidak dapat ditampilkan langsung.';
            const a = document.createElement('a');
            a.href = fullUrl;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-semibold hover:bg-blue-700 inline-block';
            a.textContent = 'Buka di Tab Baru ↗';
            errDiv.appendChild(p1);
            errDiv.appendChild(p2);
            errDiv.appendChild(a);
            wrap.appendChild(errDiv);
        };
        wrap.appendChild(img);
        container.appendChild(wrap);
    } else if (['txt', 'csv', 'log'].includes(ext) && doc.file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const pre = document.createElement('pre');
            pre.className = 'w-full h-[70vh] p-4 bg-slate-900 text-slate-100 rounded-lg text-xs overflow-auto font-mono whitespace-pre-wrap leading-relaxed';
            pre.textContent = e.target.result || '';
            container.innerHTML = '';
            container.appendChild(pre);
        };
        reader.readAsText(doc.file);
    } else {
        const iframe = document.createElement('iframe');
        iframe.src = fullUrl;
        iframe.className = 'w-full h-[70vh] border border-slate-200 rounded-lg shadow-inner';
        container.appendChild(iframe);
    }

    previewModal.classList.remove('hidden');
    previewModal.style.display = 'flex';
}
window.previewFilePengajuanSlik = previewFilePengajuanSlik;

function tutupPreviewDocSlik() {
    const modal = document.getElementById('modalPreviewDocSlik');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
        const container = document.getElementById('previewDocContainer');
        if (container) container.innerHTML = '';
    }
}
window.tutupPreviewDocSlik = tutupPreviewDocSlik;

// Event listener ESC untuk menutup modal preview dokumen SLIK
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modalPreview = document.getElementById('modalPreviewDocSlik');
        if (modalPreview && !modalPreview.classList.contains('hidden')) {
            tutupPreviewDocSlik();
        }
    }
});

// ========================================================
// FUNGSI EXPORT TXT PERMOHONAN SLIK
// ========================================================
function exportTxtPermohonanSlik() {
    if (typeof sinkronisasiDataDebiturKeSlik === 'function') {
        sinkronisasiDataDebiturKeSlik();
    }

    let checkedItems = Array.from(document.querySelectorAll('.slik-select-item:checked'));
    if (checkedItems.length === 0) {
        const allItems = Array.from(document.querySelectorAll('.slik-select-item'));
        if (allItems.length > 0) {
            checkedItems = allItems;
        } else {
            alert('Tidak ada data permohonan SLIK yang dapat diekspor.');
            return;
        }
    }

    let fileContent = '';
    checkedItems.forEach(cb => {
        const idx = cb.getAttribute('data-index');
        const cellReff = document.getElementById('cell-reff-' + idx);
        if (cellReff && cellReff.innerText.trim()) {
            fileContent += cellReff.innerText.trim() + '\r\n';
        }
    });

    if (!fileContent.trim()) {
        const cellReff0 = document.getElementById('cell-reff-0');
        if (cellReff0 && cellReff0.innerText.trim()) {
            fileContent = cellReff0.innerText.trim() + '\r\n';
        } else {
            alert('Data No Reff SLIK kosong.');
            return;
        }
    }

    const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '1');
    const filename = `Permohonan_SLIK_Kredit_${kid}.txt`;
    downloadTxtContent(filename, fileContent);

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `Berkas TXT (${checkedItems.length} permohonan) berhasil didownload!`,
            showConfirmButton: false,
            timer: 2500
        });
    }
}
window.exportTxtPermohonanSlik = exportTxtPermohonanSlik;

// ========================================================
// MODAL UPLOAD HASIL SLIK (Mode Fleksibel / Petugas SLIK)
// ========================================================
function syncDomBarisSlikDariArray() {
    const list = Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [];
    const esc = (typeof window.escapeHtmlText === 'function') ? window.escapeHtmlText : (s => String(s ?? ''));

    list.forEach(item => {
        const idx = item.index;
        if (idx === undefined || idx === null) return;

        const st = String(item.status || 'Menunggu Pengecekan');
        const stLower = st.toLowerCase();
        const isTerbit = (stLower === 'telah terbit' || stLower === 'terbit');

        const badgeCell = document.getElementById('status-badge-cell-' + idx);
        if (badgeCell) {
            if (isTerbit) {
                badgeCell.innerHTML = '<span class="inline-block bg-[#00a859] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">Telah Terbit</span>';
            } else if (stLower.includes('menunggu')) {
                badgeCell.innerHTML = `<span class="inline-block bg-blue-600 text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(st)}</span>`;
            } else {
                badgeCell.innerHTML = `<span class="inline-block bg-[#f59e0b] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(st)}</span>`;
            }
        }

        const hasilCell = document.getElementById('hasil-badge-cell-' + idx);
        if (hasilCell) {
            const hasil = String(item.hasil || 'Menunggu');
            let colorClass = 'border-slate-300 text-slate-500 bg-slate-50/50';
            if (hasil.toLowerCase() === 'lancar') {
                colorClass = 'border-[#00a859] text-[#00a859] bg-emerald-50/30';
            } else if (['dpk', 'kurang lancar', 'diragukan', 'macet'].includes(hasil.toLowerCase())) {
                colorClass = 'border-amber-500 text-amber-600 bg-amber-50/30';
            }
            hasilCell.innerHTML = `<span class="inline-block px-2.5 py-0.5 rounded-full border ${colorClass} text-[10px] font-bold">${esc(hasil)}</span>`;
        }

        const btnProsesRow = document.getElementById('btnProsesSlikRow-' + idx);
        if (btnProsesRow && isTerbit) {
            btnProsesRow.classList.add('hidden');
        }
    });
}
window.syncDomBarisSlikDariArray = syncDomBarisSlikDariArray;

function handleFileSelected(input, type) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const sizeKb = (file.size / 1024).toFixed(1) + ' KB';
        if (type === 'txt') {
            const label = document.getElementById('labelFileNameTxt');
            const sub = document.getElementById('labelFileSubTxt');
            if (label) {
                label.innerText = file.name;
                label.title = file.name;
                label.style.maxWidth = '100%';
                label.style.overflow = 'hidden';
                label.style.textOverflow = 'ellipsis';
                label.style.whiteSpace = 'nowrap';
            }
            if (sub) sub.innerText = sizeKb + ' • Siap diunggah';
        } else if (type === 'pdf') {
            const label = document.getElementById('labelFileNamePdf');
            const sub = document.getElementById('labelFileSubPdf');
            if (label) {
                label.innerText = file.name;
                label.title = file.name;
                label.style.maxWidth = '100%';
                label.style.overflow = 'hidden';
                label.style.textOverflow = 'ellipsis';
                label.style.whiteSpace = 'nowrap';
            }
            if (sub) sub.innerText = sizeKb + ' • Siap diunggah';
        }
    }
}
window.handleFileSelected = handleFileSelected;

function bukaModalUploadHasilSlik(idx) {
    const isPetugasAktif = (parseInt(window.PETUGAS_SLIK_AKTIF, 10) === 1);
    const isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().includes('slik'));
    if (isPetugasAktif && !isPetugasRole) {
        pesanPetugasSlikAktif();
        return;
    }

    currentActiveSlikIndex = idx;
    const modal = document.getElementById('modalUploadHasilSlik');
    if (!modal) return;

    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(idx)
        : (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === parseInt(idx));

    const selectHasil = document.getElementById('modalHasilSlikSelect');
    if (selectHasil) {
        if (rowItem && rowItem.hasil && rowItem.hasil !== 'Menunggu') {
            selectHasil.value = rowItem.hasil;
        } else {
            selectHasil.selectedIndex = 0;
        }
    }

    const labelTxt = document.getElementById('labelFileNameTxt');
    const labelPdf = document.getElementById('labelFileNamePdf');
    const subTxt = document.getElementById('labelFileSubTxt');
    const subPdf = document.getElementById('labelFileSubPdf');

    if (labelTxt) {
        labelTxt.innerText = (rowItem && rowItem.berkas_txt) ? rowItem.berkas_txt.split('/').pop() : 'Pilih atau lepas file .TXT';
        labelTxt.title = labelTxt.innerText;
    }
    if (subTxt) {
        subTxt.innerText = (rowItem && rowItem.berkas_txt) ? 'File ada di server • Klik untuk ganti' : 'Format .TXT';
    }

    if (labelPdf) {
        labelPdf.innerText = (rowItem && rowItem.berkas_pdf) ? rowItem.berkas_pdf.split('/').pop() : 'Pilih atau lepas file .PDF';
        labelPdf.title = labelPdf.innerText;
    }
    if (subPdf) {
        subPdf.innerText = (rowItem && rowItem.berkas_pdf) ? 'File ada di server • Klik untuk ganti' : 'Format .PDF';
    }

    // Reset file input agar bersih
    const inpTxt = document.getElementById('inputTxtFile') || document.getElementById('inputHasilTxt');
    const inpPdf = document.getElementById('inputPdfFile') || document.getElementById('inputHasilPdf');
    if (inpTxt) inpTxt.value = '';
    if (inpPdf) inpPdf.value = '';

    modal.classList.remove('hidden');
    modal.style.display = 'flex';
}
window.bukaModalUploadHasilSlik = bukaModalUploadHasilSlik;

function tutupModalUploadHasilSlik() {
    const modal = document.getElementById('modalUploadHasilSlik');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
    }
    if (typeof flushPendingLiveSlikUpdate === 'function') {
        flushPendingLiveSlikUpdate();
    }
}
window.tutupModalUploadHasilSlik = tutupModalUploadHasilSlik;

// Submit Upload Hasil SLIK
async function submitFormUploadHasilSlik(e) {
    if (e) {
        try { e.preventDefault(); } catch(err){}
    }

    const selectHasil = document.getElementById('modalHasilSlikSelect');
    const inputTxt = document.getElementById('inputTxtFile') || document.getElementById('inputHasilTxt');
    const inputPdf = document.getElementById('inputPdfFile') || document.getElementById('inputHasilPdf');

    const hasilVal = selectHasil ? selectHasil.value : 'Lancar';
    const fileTxt = inputTxt?.files?.[0];
    const filePdf = inputPdf?.files?.[0];

    const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
    const baseUrl = ((typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '')).replace(/\/+$/, '');

    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(currentActiveSlikIndex)
        : (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === parseInt(currentActiveSlikIndex));

    if (Array.isArray(window.daftarPermohonanSlikArray) && window.daftarPermohonanSlikArray.length > 0 && !rowItem) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'Subjek Tidak Ditemukan', text: 'Indeks subjek tidak cocok dengan daftar permohonan. Silakan refresh halaman lalu coba lagi.' });
        } else {
            alert('Subjek tidak ditemukan. Silakan refresh halaman.');
        }
        return;
    }

    tutupModalUploadHasilSlik();

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: 'Menyimpan hasil SLIK...',
            showConfirmButton: false,
            timer: 2000
        });
    }

    try {
        const formData = new FormData();
        formData.append('hasil_slik', hasilVal);
        formData.append('active_index', currentActiveSlikIndex);
        if (kid) formData.append('kredit_id', kid);
        if (filePdf) formData.append('file_pdf', filePdf);
        if (fileTxt) formData.append('file_txt', fileTxt);
        formData.append('daftar_permohonan_slik', JSON.stringify(window.daftarPermohonanSlikArray || []));

        const res = await fetch(baseUrl + '/pengajuan/upload-hasil-slik', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });
        const data = await res.json();

        if (!data.status) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan Hasil SLIK',
                    text: data.message || 'Terjadi kesalahan saat menyimpan hasil SLIK.'
                });
            } else {
                alert(data.message || 'Gagal menyimpan hasil SLIK.');
            }
            return;
        }

        if (data.daftar_permohonan_slik) {
            try {
                window.daftarPermohonanSlikArray = JSON.parse(data.daftar_permohonan_slik);
            } catch(errParse){}
        } else if (rowItem) {
            rowItem.status = 'Telah Terbit';
            rowItem.hasil = hasilVal;
            if (data.pdf_path) rowItem.berkas_pdf = data.pdf_path;
            if (data.txt_path) rowItem.berkas_txt = data.txt_path;
        }

        const hiddenInput = document.getElementById('hidden_daftar_permohonan_slik');
        if (hiddenInput) {
            hiddenInput.value = JSON.stringify(window.daftarPermohonanSlikArray || []);
        }

        const hiddenStatus = document.getElementById('hidden_status_slik');
        if (hiddenStatus && data.status_slik) hiddenStatus.value = data.status_slik;
        const inpStatusSlik = document.getElementById('inputStatusSlik');
        if (inpStatusSlik && data.status_slik) inpStatusSlik.value = data.status_slik;
        const hiddenHasil = document.getElementById('hidden_hasil_slik');
        if (hiddenHasil && data.hasil_slik) hiddenHasil.value = data.hasil_slik;

        if (data.pdf_path) {
            const hiddenPdf = document.getElementById('hidden_berkas_slik_pdf');
            if (hiddenPdf) hiddenPdf.value = data.pdf_path;
            window.BERKAS_SLIK_PDF_VAL = data.pdf_path;
        }
        if (data.txt_path) {
            const hiddenTxt = document.getElementById('hidden_berkas_slik_txt');
            if (hiddenTxt) hiddenTxt.value = data.txt_path;
            window.BERKAS_SLIK_TXT_VAL = data.txt_path;
        }

        // Sinkronkan DOM seluruh baris & badge status header dari data server
        if (typeof renderTabelPermohonanSlik === 'function') {
            renderTabelPermohonanSlik(window.daftarPermohonanSlikArray || []);
        } else {
            syncDomBarisSlikDariArray();
        }
        if (typeof updateBannerAlurPetugasSlik === 'function') {
            updateBannerAlurPetugasSlik(data.status_slik || '', data.hasil_slik || hasilVal);
        }

        const headerBadge = document.getElementById('headerStatusSlikBadge');
        if (headerBadge && data.status_slik) {
            if (data.status_slik === 'Terbit' || data.status_slik === 'Telah Terbit') {
                headerBadge.innerHTML = '<span class="px-2.5 sm:px-3 py-0.5 sm:py-1 rounded-full text-[11px] sm:text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-300 ring-1 ring-emerald-200/50 inline-flex items-center gap-1.5 shadow-2xs whitespace-nowrap"><svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>SLIK Terbit</span>';
            } else {
                headerBadge.innerHTML = '<span class="px-2.5 sm:px-3 py-0.5 sm:py-1 rounded-full text-[11px] sm:text-xs font-bold bg-amber-50 text-amber-700 border border-amber-300 ring-1 ring-amber-200/50 inline-flex items-center gap-1.5 shadow-2xs whitespace-nowrap"><span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse shrink-0"></span>Menunggu Verifikasi</span>';
            }
        }

        const subjectFacilities = Array.isArray(data.facilities) ? data.facilities : [];
        const aggregateFacilities = Array.isArray(data.all_facilities) ? data.all_facilities : subjectFacilities;
        window.slikFasilitasArray = aggregateFacilities;
        window.slikModalFasilitasArray = subjectFacilities;
        if (typeof renderTabelFasilitasSlik === 'function') {
            renderTabelFasilitasSlik(subjectFacilities);
        }
        if (typeof hitungMetrikRingkasanSlik === 'function') {
            hitungMetrikRingkasanSlik(aggregateFacilities, true);
        }
        if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
            sinkronkanHiddenFasilitasSlik();
        }

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Hasil SLIK berhasil disimpan & diterbitkan!',
                showConfirmButton: false,
                timer: 2200
            });
        }

        // Pada form pengajuan pengusul (mode fleksibel), simpan sinkronisasi form induk
        const isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().includes('slik'));
        if (!isPetugasRole && typeof simpanForm === 'function') {
            if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
                sinkronkanHiddenFasilitasSlik();
            }
            await simpanForm(false, false);
        }
        broadcastSlikSyncPing(kid);
        if (typeof pollLiveStatusSlik === 'function') {
            pollLiveStatusSlik(true, { suppressToast: true });
        }
    } catch (err) {
        console.error('Error saat menyimpan hasil SLIK:', err);
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'error',
                title: 'Gangguan Jaringan',
                text: 'Gagal menyimpan hasil SLIK ke server.'
            });
        }
    }
}
window.submitFormUploadHasilSlik = submitFormUploadHasilSlik;

// ========================================================
// MODAL RINGKASAN SLIK & EXPORT
// ========================================================
function formatRupiahDisplay(num) {
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(num || 0));
}

function filterFasilitasSlikBySubject(list, idx) {
    const arr = Array.isArray(list) ? list : [];
    const subjects = Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [];
    if (subjects.length <= 1 || idx === null || idx === undefined || idx === '') {
        return arr;
    }
    const targetIdx = parseInt(idx, 10);
    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(targetIdx)
        : subjects.find(r => parseInt(r.index, 10) === targetIdx);
    const targetNama = String(rowItem?.nama || '').trim().toLowerCase();
    return arr.filter(r => {
        if (r && r.subjek_index !== undefined && r.subjek_index !== null && String(r.subjek_index).trim() !== '') {
            return parseInt(r.subjek_index, 10) === targetIdx;
        }
        if (targetNama !== '') {
            return String(r?.nama_debitur || '').trim().toLowerCase() === targetNama;
        }
        return false;
    });
}
window.filterFasilitasSlikBySubject = filterFasilitasSlikBySubject;

function sinkronkanAgregatFasilitasSlik(allFacilities) {
    const agg = Array.isArray(allFacilities) ? allFacilities : (window.slikFasilitasArray || []);
    window.slikFasilitasArray = agg;
    let totalBakiDebet = 0;
    let totalAngsuran = 0;
    agg.forEach(r => {
        const p = parseFloat(r.plafon || 0);
        const b = parseFloat(r.outstanding || 0);
        const pAcuan = p > 0 ? p : b;
        let a = parseFloat(r.angsuran || 0);
        if (a <= 0 && pAcuan > 0 && typeof hitungAngsuranPinjamanResmi === 'function') {
            a = hitungAngsuranPinjamanResmi(pAcuan, r.suku_bunga, r.jangka_waktu);
            r.angsuran = a;
        }
        totalBakiDebet += b;
        totalAngsuran += a;
    });
    window.TOTAL_BAKI_DEBET_SLIK = totalBakiDebet;
    window.OUTSTANDING_SLIK_DEFAULT = totalBakiDebet;
    window.TOTAL_ANGSURAN_SLIK = totalAngsuran;
    window.ANGSURAN_SLIK_DEFAULT = totalAngsuran;
    window.CICILAN_SLIK_PER_BULAN = totalAngsuran;
    if (typeof sinkronkanFasilitasSlikKeDaftarUtangTab9 === 'function') {
        sinkronkanFasilitasSlikKeDaftarUtangTab9();
    }
    if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
        sinkronkanHiddenFasilitasSlik();
    }
}
window.sinkronkanAgregatFasilitasSlik = sinkronkanAgregatFasilitasSlik;

function bukaModalRingkasanSlik(idx) {
    currentActiveSlikIndex = idx;
    const modal = document.getElementById('modalRingkasanSlik');
    if (!modal) return;

    modal.classList.remove('hidden');
    modal.style.display = 'flex';

    // 1. Tampilkan identitas subjek aktif di banner atas
    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(idx)
        : (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === parseInt(idx));

    const debNama = document.getElementById('ringkasanDebiturNama');
    const debKeterkaitan = document.getElementById('ringkasanDebiturKeterkaitan');
    const debNoId = document.getElementById('ringkasanDebiturNoId');
    const debNoReff = document.getElementById('ringkasanDebiturNoReff');
    const debBadge = document.getElementById('ringkasanDebiturHasilBadge');

    if (rowItem) {
        if (debNama) debNama.textContent = rowItem.nama || window.NAMA_DEBITUR_VAL || 'Debitur';
        if (debKeterkaitan) {
            debKeterkaitan.textContent = rowItem.is_utama ? 'PEMOHON' : (rowItem.keterkaitan || 'PENJAMIN');
        }
        if (debNoId) debNoId.textContent = rowItem.no_id || window.NO_ID_VAL || '-';
        if (debNoReff) debNoReff.textContent = rowItem.no_reff || '-';
        if (debBadge) {
            debBadge.textContent = rowItem.hasil || 'Menunggu';
            if ((rowItem.hasil || '').toLowerCase() === 'lancar') {
                debBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300';
            } else {
                debBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300';
            }
        }
    }

    // 2. Pratinjau fasilitas milik subjek aktif di modal tanpa menghapus data agregat Tab 9
    const isMultiSubjek = Array.isArray(window.daftarPermohonanSlikArray) && window.daftarPermohonanSlikArray.length > 1;
    const modalPreload = isMultiSubjek
        ? filterFasilitasSlikBySubject(window.slikFasilitasArray, idx)
        : (window.slikFasilitasArray || []);
    window.slikModalFasilitasArray = modalPreload;
    if (modalPreload.length > 0) {
        tampilkanTabelRingkasanSlik();
        renderTabelFasilitasSlik(modalPreload);
        hitungMetrikRingkasanSlik(modalPreload, !isMultiSubjek);
    } else {
        renderTabelFasilitasSlik([]);
        hitungMetrikRingkasanSlik([], false);
    }

    // 3. Otomatis muat atau ambil dari hasil SLIK yang diunggah
    muatRingkasanSlikDariServer(idx);
}
window.bukaModalRingkasanSlik = bukaModalRingkasanSlik;

function tampilkanStateRingkasanSlik(html) {
    const wrapTabel = document.getElementById('wrapTabelFasilitasSlik');
    const stateBox = document.getElementById('stateRingkasanSlik');
    const tbody = document.getElementById('bodyRincianFasilitasSlik');
    if (wrapTabel && stateBox) {
        wrapTabel.classList.add('hidden');
        stateBox.innerHTML = html;
        stateBox.classList.remove('hidden');
    } else if (tbody) {
        tbody.innerHTML = `<tr><td colspan="14" class="py-10 px-4 text-center bg-white">${html}</td></tr>`;
    }
}

function tampilkanTabelRingkasanSlik() {
    const wrapTabel = document.getElementById('wrapTabelFasilitasSlik');
    const stateBox = document.getElementById('stateRingkasanSlik');
    if (stateBox) {
        stateBox.classList.add('hidden');
        stateBox.innerHTML = '';
    }
    if (wrapTabel) {
        wrapTabel.classList.remove('hidden');
    }
}

async function muatRingkasanSlikDariServer(idx, forceReparse = false) {
    const loadingEl = document.getElementById('loadingRingkasanSlik');
    if (loadingEl) {
        loadingEl.classList.remove('hidden');
        loadingEl.classList.add('flex');
    }

    if (forceReparse) {
        window.slikModalFasilitasArray = [];
    }

    const activeModalList = Array.isArray(window.slikModalFasilitasArray) ? window.slikModalFasilitasArray : [];
    if (activeModalList.length === 0) {
        tampilkanStateRingkasanSlik(`
            <div class="flex items-center justify-center gap-2 text-xs text-blue-600 font-semibold py-4">
                <svg class="w-4 h-4 animate-spin text-blue-600" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                <span>Memuat &amp; membaca rincian data SLIK dari berkas...</span>
            </div>
        `);
    } else {
        tampilkanTabelRingkasanSlik();
    }

    const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
    const baseUrl = ((typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '')).replace(/\/+$/, '');

    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(idx)
        : (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === parseInt(idx));
    const isSingleOrLegacy = !rowItem || (Array.isArray(window.daftarPermohonanSlikArray) && window.daftarPermohonanSlikArray.length <= 1);

    let pdfPath = (rowItem && rowItem.berkas_pdf) ? rowItem.berkas_pdf : (isSingleOrLegacy ? (document.getElementById('hidden_berkas_slik_pdf')?.value || '') : '');
    let txtPath = (rowItem && rowItem.berkas_txt) ? rowItem.berkas_txt : (isSingleOrLegacy ? (document.getElementById('hidden_berkas_slik_txt')?.value || '') : '');

    const isPetugasAktif = (parseInt(window.PETUGAS_SLIK_AKTIF, 10) === 1);
    const isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().includes('slik'));
    const bolehUploadHasil = (!isPetugasAktif || isPetugasRole);

    try {
        const formData = new FormData();
        if (kid) formData.append('kredit_id', kid);
        formData.append('active_index', idx);
        if (pdfPath) formData.append('pdf_path', pdfPath);
        if (txtPath) formData.append('txt_path', txtPath);
        if (forceReparse) formData.append('force_reparse', '1');

        const res = await fetch(baseUrl + '/pengajuan/ambil-ringkasan-slik', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });
        const data = await res.json();

        if (loadingEl) {
            loadingEl.classList.add('hidden');
            loadingEl.classList.remove('flex');
        }

        if (Array.isArray(data.all_facilities)) {
            sinkronkanAgregatFasilitasSlik(data.all_facilities);
        }

        if (data.status && Array.isArray(data.facilities) && data.facilities.length > 0) {
            window.slikModalFasilitasArray = data.facilities;
            if (!Array.isArray(data.all_facilities) && isSingleOrLegacy) {
                sinkronkanAgregatFasilitasSlik(data.facilities);
            }
            tampilkanTabelRingkasanSlik();
            renderTabelFasilitasSlik(data.facilities);
            hitungMetrikRingkasanSlik(data.facilities, false);
        } else if (data.status && data.is_clean) {
            window.slikModalFasilitasArray = [];
            if (!Array.isArray(data.all_facilities) && isSingleOrLegacy) {
                sinkronkanAgregatFasilitasSlik([]);
            }
            hitungMetrikRingkasanSlik([], false);
            tampilkanStateRingkasanSlik(`
                <div class="flex flex-col items-center justify-center gap-2 max-w-md mx-auto">
                    <div class="w-10 h-10 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"></path></svg>
                    </div>
                    <span class="text-emerald-700 font-bold text-sm">SLIK Bersih — Tidak Ada Fasilitas Kredit Aktif</span>
                    <span class="text-slate-500 font-normal text-xs leading-relaxed text-center">${data.message || 'Berkas hasil SLIK telah terunggah dan tidak ditemukan pinjaman berjalan.'}</span>
                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                        ${data.pdf_path ? `<button type="button" onclick="bukaModalPdfSlik(${idx})" class="px-3.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-xs font-semibold rounded-lg transition cursor-pointer">Lihat PDF SLIK</button>` : ''}
                        <button type="button" onclick="muatRingkasanSlikDariServer(${idx}, true)" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg transition cursor-pointer">Ekstrak Ulang PDF</button>
                    </div>
                </div>
            `);
        } else if (!data.status && data.parse_failed) {
            window.slikModalFasilitasArray = [];
            hitungMetrikRingkasanSlik([], false);
            tampilkanStateRingkasanSlik(`
                <div class="flex flex-col items-center justify-center gap-2 max-w-md mx-auto">
                    <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <span class="text-amber-800 font-bold text-sm">Rincian PDF SLIK Belum Terbaca Otomatis</span>
                    <span class="text-slate-500 font-normal text-xs leading-relaxed text-center">${data.message || 'Berkas PDF SLIK tersedia namun rincian fasilitas gagal dibaca otomatis.'}</span>
                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                        <button type="button" onclick="muatRingkasanSlikDariServer(${idx}, true)" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg transition cursor-pointer shadow-2xs">Ekstrak Ulang (AI)</button>
                        ${data.pdf_path ? `<button type="button" onclick="bukaModalPdfSlik(${idx})" class="px-3.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-xs font-semibold rounded-lg transition cursor-pointer">Lihat PDF SLIK</button>` : ''}
                    </div>
                </div>
            `);
        } else {
            window.slikModalFasilitasArray = [];
            hitungMetrikRingkasanSlik([], false);
            const descTxt = !bolehUploadHasil
                ? 'Permohonan SLIK masih menunggu proses upload hasil PDF/TXT oleh <strong>Petugas SLIK OJK</strong>.'
                : (data.message || 'Berkas hasil SLIK belum diunggah. Silakan unggah berkas PDF/TXT hasil SLIK.');
            const btnUploadHtml = bolehUploadHasil
                ? `<button type="button" onclick="tutupModalRingkasanSlik(); bukaModalUploadHasilSlik(${idx});" class="px-3.5 py-1.5 bg-[#0a0082] hover:bg-[#07005e] text-white text-xs font-semibold rounded-lg transition cursor-pointer shadow-2xs">Unggah Berkas Hasil SLIK</button>`
                : '';
            tampilkanStateRingkasanSlik(`
                <div class="flex flex-col items-center justify-center gap-2 max-w-md mx-auto">
                    <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <span class="text-slate-800 font-bold text-sm">Berkas Hasil SLIK Belum Tersedia</span>
                    <span class="text-slate-500 font-normal text-xs leading-relaxed text-center">${descTxt}</span>
                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                        <button type="button" onclick="muatRingkasanSlikDariServer(${idx}, true)" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg transition cursor-pointer">Coba Muat Ulang</button>
                        ${btnUploadHtml}
                    </div>
                </div>
            `);
        }
    } catch (err) {
        if (loadingEl) {
            loadingEl.classList.add('hidden');
            loadingEl.classList.remove('flex');
        }
        console.error('Error saat memuat ringkasan SLIK:', err);
        if (!window.slikModalFasilitasArray || window.slikModalFasilitasArray.length === 0) {
            tampilkanStateRingkasanSlik(`
                <div class="flex flex-col items-center justify-center gap-1.5 max-w-md mx-auto">
                    <span class="text-rose-600 font-bold text-sm">Gagal memuat data SLIK</span>
                    <span class="text-slate-400 font-normal text-xs">Terjadi gangguan jaringan saat memuat data.</span>
                    <button type="button" onclick="muatRingkasanSlikDariServer(${idx}, true)" class="mt-3 px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg transition cursor-pointer">
                        Coba Muat Ulang
                    </button>
                </div>
            `);
        }
    }
}
window.muatRingkasanSlikDariServer = muatRingkasanSlikDariServer;

/**
 * Menghitung Angsuran Bulanan Fasilitas Pinjaman (SLIK / Hutang)
 * Rumus Resmi Komite Kredit:
 * 1. Tenor Tahun = Tenor Bulan / 12 (Konversi jangka waktu bulan ke tahun)
 * 2. Total Bunga Persen = Bunga Pertahun (%) * Tenor Tahun
 * 3. Total Pengembalian = Plafon * (1 + Total Bunga Persen / 100)
 * 4. Angsuran Bulanan = Total Pengembalian / Tenor Bulan
 */
function hitungAngsuranPinjamanResmi(plafon, bungaTahunanPct, tenorBulan) {
    plafon = parseFloat(plafon) || 0;
    bungaTahunanPct = parseFloat(String(bungaTahunanPct || '').replace(',', '.').replace(/[^0-9.]/g, '')) || 10;
    
    // Parsing tenor bulan
    let bln = 12;
    if (typeof tenorBulan === 'number' && tenorBulan > 0) {
        bln = tenorBulan;
    } else {
        const m = String(tenorBulan || '').match(/(\d+)/);
        if (m) bln = parseInt(m[1], 10) || 12;
    }
    if (bln <= 0) bln = 12;

    if (plafon <= 0) return 0;

    // Rumus resmi: (plafon + (plafon * (bunga_persen / 100) * (tenor_bulan / 12))) / tenor_bulan
    const totalBungaNominal = plafon * (bungaTahunanPct / 100) * (bln / 12);
    const angsuranBulanan = Math.round((plafon + totalBungaNominal) / bln);

    return angsuranBulanan;
}
window.hitungAngsuranPinjamanResmi = hitungAngsuranPinjamanResmi;

function slikTextValue(val, fallback = '-') {
    if (val === null || val === undefined) return fallback;
    const str = String(val).trim();
    return str !== '' ? str : fallback;
}

function renderTabelFasilitasSlik(list) {
    const tbody = document.getElementById('bodyRincianFasilitasSlik');
    if (!tbody) return;

    if (!list || list.length === 0) {
        tbody.innerHTML = `
            <tr id="emptyFasilitasRow">
                <td colspan="14" class="py-8 text-center text-xs text-slate-400 italic bg-white">
                    Tidak ada catatan fasilitas pinjaman aktif.
                </td>
            </tr>
        `;
        return;
    }

    if (typeof tampilkanTabelRingkasanSlik === 'function') {
        tampilkanTabelRingkasanSlik();
    }

    let html = '';
    list.forEach((row, i) => {
        const debName = slikTextValue(row.nama_debitur, window.NAMA_DEBITUR_VAL || '-');
        const bankName = slikTextValue(row.bank_lembaga, '-');
        const jenisPenggunaan = slikTextValue(row.jenis_penggunaan || row.keterangan, 'Modal Kerja');
        const jenisKredit = slikTextValue(row.jenis_kredit || row.jenis_fasilitas, 'Kredit Usaha');
        const plafon = parseFloat(row.plafon || 0);
        const outstanding = parseFloat(row.outstanding || 0);
        const sukuBunga = slikTextValue(row.suku_bunga, '-');
        const tglAkad = slikTextValue(row.tgl_akad, '-');
        const jatuhTempo = slikTextValue(row.jatuh_tempo, '-');
        const jangkaWaktu = slikTextValue(row.jangka_waktu, '-');
        const tunggakan = slikTextValue(row.tunggakan, '0');
        const kelancaran = slikTextValue(row.kelancaran, 'Lancar');
        const isLancar = kelancaran.toLowerCase() === 'lancar';
        const badgeColor = isLancar ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : 'bg-rose-50 text-rose-700 border-rose-300';

        // Hitung Angsuran dengan rumus resmi komite jika belum ada
        const pAcuan = plafon > 0 ? plafon : outstanding;
        let angsuran = parseFloat(row.angsuran || 0);
        if (angsuran <= 0 && pAcuan > 0) {
            angsuran = hitungAngsuranPinjamanResmi(pAcuan, sukuBunga, jangkaWaktu);
            row.angsuran = angsuran;
        }

        html += `
            <tr class="hover:bg-slate-50/80 transition" id="row-fasilitas-${i}">
                <td class="py-2.5 px-3 border-r border-slate-100 text-center font-bold">${i + 1}</td>
                <td class="py-2.5 px-3 border-r border-slate-100 font-bold">${escapeHtmlText(debName)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(bankName)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(jenisPenggunaan)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(jenisKredit)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100 font-semibold">${formatRupiahDisplay(plafon)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100 font-bold text-blue-700">${formatRupiahDisplay(outstanding)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(sukuBunga)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(tglAkad)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(jatuhTempo)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(jangkaWaktu)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100 font-bold text-rose-700 bg-rose-50/40">${formatRupiahDisplay(angsuran)}</td>
                <td class="py-2.5 px-3 border-r border-slate-100">${escapeHtmlText(tunggakan)}</td>
                <td class="py-2.5 px-3 text-center">
                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ${badgeColor}">
                        ${escapeHtmlText(kelancaran)}
                    </span>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}
window.renderTabelFasilitasSlik = renderTabelFasilitasSlik;

function hitungMetrikRingkasanSlik(listOverride = null, syncAggregate = true) {
    const list = Array.isArray(listOverride) ? listOverride : (window.slikFasilitasArray || []);
    let totalPlafon = 0;
    let totalBakiDebet = 0;
    let totalAngsuran = 0;
    let countBankUmum = 0;
    let countBpr = 0;
    let countLembaga = 0;
    let countLainnya = 0;
    let rankKol = 1;

    const rankMap = {
        'lancar': 1,
        'dpk': 2,
        'dpd 1-30': 2,
        'kurang lancar': 3,
        'dpd 60-90': 3,
        'diragukan': 4,
        'dpd 90-180': 4,
        'macet': 5,
        'dpd 180+': 5,
        'hapus buku': 5
    };
    const reverseRankMap = {
        1: 'Lancar',
        2: 'DPK',
        3: 'Kurang Lancar',
        4: 'Diragukan',
        5: 'Macet'
    };

    list.forEach(r => {
        const p = parseFloat(r.plafon || 0);
        const b = parseFloat(r.outstanding || 0);
        const pAcuan = p > 0 ? p : b;
        let a = parseFloat(r.angsuran || 0);
        if (a <= 0 && pAcuan > 0) {
            a = hitungAngsuranPinjamanResmi(pAcuan, r.suku_bunga, r.jangka_waktu);
            r.angsuran = a;
        }

        totalPlafon += p;
        totalBakiDebet += b;
        totalAngsuran += a;

        const bankName = (r.bank_lembaga || '').toLowerCase();
        const jenisKredit = (r.jenis_kredit || r.jenis_fasilitas || '').toLowerCase();

        if (bankName.includes('bpr') || bankName.includes('bprs')) {
            countBpr++;
        } else if (
            bankName.includes('leasing') || bankName.includes('finance') || 
            bankName.includes('pembiayaan') || jenisKredit.includes('pembiayaan') || 
            bankName.includes('adira') || bankName.includes('fif') || 
            bankName.includes('oto') || bankName.includes('baf') || 
            bankName.includes('wom') || bankName.includes('kreditplus') || 
            bankName.includes('multifinance') || bankName.includes('indomobil')
        ) {
            countLembaga++;
        } else if (
            bankName.includes('bank') || bankName.includes('mandiri') || 
            bankName.includes('bca') || bankName.includes('bri') || 
            bankName.includes('bni') || bankName.includes('cimb') || 
            bankName.includes('danamon') || bankName.includes('permata') || 
            bankName.includes('btn') || bankName.includes('panin') || 
            bankName.includes('mega') || bankName.includes('ocbc') || 
            bankName.includes('maybank') || bankName.includes('uob') || 
            bankName.includes('dbs') || bankName.includes('bsi')
        ) {
            countBankUmum++;
        } else {
            countLainnya++;
        }

        const k = (r.kelancaran || 'Lancar').toLowerCase().trim();
        const rk = rankMap[k] || 1;
        if (rk > rankKol) rankKol = rk;
    });

    const elPlafon = document.getElementById('ringkasanMetricPlafon');
    const elBakiDebet = document.getElementById('ringkasanMetricBakiDebet');
    const elAngsuran = document.getElementById('ringkasanMetricAngsuran');
    const elKol = document.getElementById('ringkasanMetricKol');
    const elBankUmum = document.getElementById('ringkasanMetricBankUmum');
    const elBpr = document.getElementById('ringkasanMetricBpr') || document.getElementById('ringkasanMetricBankRakyat');
    const elLembaga = document.getElementById('ringkasanMetricLembaga');
    const elLainnya = document.getElementById('ringkasanMetricLainnya');

    if (elPlafon) elPlafon.textContent = formatRupiahDisplay(totalPlafon);
    if (elBakiDebet) elBakiDebet.textContent = formatRupiahDisplay(totalBakiDebet);
    if (elAngsuran) elAngsuran.textContent = formatRupiahDisplay(totalAngsuran);
    if (elKol) elKol.textContent = list.length > 0 ? (reverseRankMap[rankKol] || 'Lancar') : '-';
    if (elBankUmum) elBankUmum.textContent = countBankUmum;
    if (elBpr) elBpr.textContent = countBpr;
    if (elLembaga) elLembaga.textContent = countLembaga;
    if (elLainnya) elLainnya.textContent = countLainnya;

    if (syncAggregate !== false) {
        // Simpan ke state global yang konsisten dari daftar agregat seluruh subjek
        const aggList = Array.isArray(window.slikFasilitasArray) ? window.slikFasilitasArray : list;
        if (aggList === list) {
            window.TOTAL_BAKI_DEBET_SLIK = totalBakiDebet;
            window.OUTSTANDING_SLIK_DEFAULT = totalBakiDebet;
            window.TOTAL_ANGSURAN_SLIK = totalAngsuran;
            window.ANGSURAN_SLIK_DEFAULT = totalAngsuran;
            window.CICILAN_SLIK_PER_BULAN = totalAngsuran;
            sinkronkanFasilitasSlikKeDaftarUtangTab9();
        } else {
            sinkronkanAgregatFasilitasSlik(aggList);
        }
    }
}
window.hitungMetrikRingkasanSlik = hitungMetrikRingkasanSlik;

function isFasilitasPengurusUntukBadanUsaha(fac) {
    if (!window.IS_BADAN_USAHA || !fac) return false;
    const subjekList = Array.isArray(window.daftarPermohonanSlikArray) ? window.daftarPermohonanSlikArray : [];
    const sIdx = (fac.subjek_index !== undefined && fac.subjek_index !== null && String(fac.subjek_index).trim() !== '')
        ? parseInt(fac.subjek_index, 10)
        : null;
    if (sIdx !== null && !isNaN(sIdx)) {
        const sub = subjekList.find((s, i) => parseInt(s?.index ?? i, 10) === sIdx);
        const ket = String(sub?.keterkaitan || '').toLowerCase();
        if (ket && /pasangan|penjamin|pengurus|direk|komisaris|pemegang|pemilik|suami|istri/i.test(ket) && !/pemohon|badan usaha|perusahaan|pt\b|cv\b/i.test(ket)) {
            return true;
        }
        if (sIdx > 0 && !ket) {
            return true;
        }
    }
    const facKet = String(fac.keterkaitan || '').toLowerCase();
    if (facKet && /pengurus|direk|komisaris|pasangan|penjamin|suami|istri|pemegang saham/i.test(facKet)) {
        return true;
    }
    return false;
}

/**
 * Sinkronisasi otomatis dari Fasilitas SLIK ke Daftar Hutang Tab 9 (Pengeluaran Cicilan Bulanan)
 */
function sinkronkanFasilitasSlikKeDaftarUtangTab9() {
    const rawList = window.slikFasilitasArray || [];
    const list = window.IS_BADAN_USAHA
        ? rawList.filter(r => !isFasilitasPengurusUntukBadanUsaha(r))
        : rawList;
    if (!Array.isArray(window.daftarUtang)) window.daftarUtang = [];

    // Jika fasilitas SLIK ada, perbarui atau sinkronkan data SLIK di daftar utang
    if (list.length > 0) {
        // Hapus entri SLIK lama dari daftar utang jika ada
        window.daftarUtang = window.daftarUtang.filter(u => !u.is_slik);

        list.forEach(r => {
            const p = parseFloat(r.plafon || 0);
            const b = parseFloat(r.outstanding || 0);
            const pAcuan = p > 0 ? p : b;
            if (pAcuan <= 0 && b <= 0) return;

            let jwBln = 12;
            const m = String(r.jangka_waktu || '').match(/(\d+)/);
            if (m) jwBln = parseInt(m[1], 10) || 12;
            const jwThn = Math.round((jwBln / 12) * 10) / 10;

            let bungaPct = 11;
            const bm = String(r.suku_bunga || '').replace(',', '.').match(/(\d+(\.\d+)?)/);
            if (bm && parseFloat(bm[1]) > 0) bungaPct = parseFloat(bm[1]);

            // Rumus resmi: (plafon + (plafon * (bunga_persen / 100) * (tenor_bulan / 12))) / tenor_bulan
            const cicilan = r.angsuran || hitungAngsuranPinjamanResmi(pAcuan, bungaPct, jwBln);

            window.daftarUtang.push({
                nama: r.bank_lembaga ? `${r.bank_lembaga} (${r.jenis_fasilitas || 'Kredit'})` : 'Pinjaman Bank',
                plafon: pAcuan,
                baki_debet: b,
                bunga_persen: bungaPct,
                tenor_tahun: jwThn,
                tenor_bulan: jwBln,
                cicilan_bulanan: cicilan,
                is_slik: 1
            });
        });

        if (typeof renderListUtang === 'function') {
            renderListUtang();
        }
        if (typeof window.sinkronkanLaporanKeuangan === 'function') {
            window.sinkronkanLaporanKeuangan();
        }
    } else {
        // Jika tidak ada fasilitas di SLIK, pastikan metrik nol dan hapus entri SLIK lama
        window.TOTAL_BAKI_DEBET_SLIK = 0;
        window.OUTSTANDING_SLIK_DEFAULT = 0;
        window.TOTAL_ANGSURAN_SLIK = 0;
        window.ANGSURAN_SLIK_DEFAULT = 0;
        window.CICILAN_SLIK_PER_BULAN = 0;

        const hadSlik = window.daftarUtang.some(u => u.is_slik);
        if (hadSlik) {
            window.daftarUtang = window.daftarUtang.filter(u => !u.is_slik);
            if (typeof renderListUtang === 'function') {
                renderListUtang();
            }
            if (typeof window.sinkronkanLaporanKeuangan === 'function') {
                window.sinkronkanLaporanKeuangan();
            }
        }
    }
}
window.sinkronkanFasilitasSlikKeDaftarUtangTab9 = sinkronkanFasilitasSlikKeDaftarUtangTab9;

function sinkronkanHiddenFasilitasSlik() {
    const container = document.getElementById('hiddenFasilitasSlikContainer');
    if (!container) return;

    const list = window.slikFasilitasArray || [];
    let html = '';
    list.forEach((r, i) => {
        const p = parseFloat(r.plafon || 0);
        const b = parseFloat(r.outstanding || 0);
        const pAcuan = p > 0 ? p : b;
        const bunga = slikTextValue(r.suku_bunga, '-');
        const tglAkad = slikTextValue(r.tgl_akad, '-');
        const jatuhTempo = slikTextValue(r.jatuh_tempo, '-');
        const jw = slikTextValue(r.jangka_waktu, '-');
        const tunggakan = slikTextValue(r.tunggakan, '0');
        let angsuran = parseFloat(r.angsuran || 0);
        if (angsuran <= 0 && pAcuan > 0) {
            angsuran = hitungAngsuranPinjamanResmi(pAcuan, bunga, jw);
            r.angsuran = angsuran;
        }

        html += `
            <input type="hidden" name="slik[${i}][nama_debitur]" value="${escapeHtmlText(slikTextValue(r.nama_debitur, ''))}">
            ${(r.subjek_index !== undefined && r.subjek_index !== null && String(r.subjek_index).trim() !== '') ? `<input type="hidden" name="slik[${i}][subjek_index]" value="${escapeHtmlText(r.subjek_index)}">` : ''}
            <input type="hidden" name="slik[${i}][bank_lembaga]" value="${escapeHtmlText(slikTextValue(r.bank_lembaga, ''))}">
            <input type="hidden" name="slik[${i}][keterangan]" value="${escapeHtmlText(slikTextValue(r.keterangan || r.jenis_penggunaan, 'Modal Kerja'))}">
            <input type="hidden" name="slik[${i}][jenis_fasilitas]" value="${escapeHtmlText(slikTextValue(r.jenis_fasilitas || r.jenis_kredit, 'Kredit Usaha'))}">
            <input type="hidden" name="slik[${i}][plafon]" value="${escapeHtmlText(p)}">
            <input type="hidden" name="slik[${i}][outstanding]" value="${escapeHtmlText(b)}">
            <input type="hidden" name="slik[${i}][angsuran]" value="${escapeHtmlText(angsuran)}">
            <input type="hidden" name="slik[${i}][kelancaran]" value="${escapeHtmlText(slikTextValue(r.kelancaran, 'Lancar'))}">
            <input type="hidden" name="slik[${i}][suku_bunga]" value="${escapeHtmlText(bunga)}">
            <input type="hidden" name="slik[${i}][tgl_akad]" value="${escapeHtmlText(tglAkad)}">
            <input type="hidden" name="slik[${i}][jatuh_tempo]" value="${escapeHtmlText(jatuhTempo)}">
            <input type="hidden" name="slik[${i}][jangka_waktu]" value="${escapeHtmlText(jw)}">
            <input type="hidden" name="slik[${i}][tunggakan]" value="${escapeHtmlText(tunggakan)}">
        `;
    });
    if (list.length === 0 && window._slikExplicitClear) {
        html += '<input type="hidden" name="slik_clear_all" value="1">';
    }
    container.innerHTML = html;
}
window.sinkronkanHiddenFasilitasSlik = sinkronkanHiddenFasilitasSlik;

function tutupModalRingkasanSlik() {
    const modal = document.getElementById('modalRingkasanSlik');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
    }
}
window.tutupModalRingkasanSlik = tutupModalRingkasanSlik;

// ========================================================
// MODAL VIEWER PDF HASIL SLIK
// ========================================================
function bukaModalPdfSlik(idx) {
    currentActiveSlikIndex = idx;
    const modal = document.getElementById('modalPdfSlik');
    if (!modal) return;

    const iframe = document.getElementById('iframePdfSlik');
    const pdfWrapper = document.getElementById('pdfViewerWrapper');
    const emptyWrapper = document.getElementById('pdfEmptyWrapper');
    const fileNameLabel = document.getElementById('pdfFileNameLabel');
    const btnBukaTab = document.getElementById('btnBukaPdfTab');

    const rowItem = (typeof findSlikRowItem === 'function')
        ? findSlikRowItem(idx)
        : (window.daftarPermohonanSlikArray || []).find(r => parseInt(r.index) === parseInt(idx));

    const hiddenPdf = document.getElementById('hidden_berkas_slik_pdf');
    const baseUrl = (typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '');
    const isSingleOrLegacy = !rowItem || (Array.isArray(window.daftarPermohonanSlikArray) && window.daftarPermohonanSlikArray.length <= 1);

    let path = '';
    let directStreamUrl = '';
    if (rowItem && (rowItem.berkas_pdf_url || rowItem.berkas_pdf)) {
        path = rowItem.berkas_pdf || '';
        directStreamUrl = rowItem.berkas_pdf_url || '';
    } else if (isSingleOrLegacy && hiddenPdf && hiddenPdf.value) {
        path = hiddenPdf.value;
    } else if (isSingleOrLegacy && window.BERKAS_SLIK_PDF_VAL) {
        path = window.BERKAS_SLIK_PDF_VAL;
    }

    if (path || directStreamUrl) {
        if (hiddenPdf && path && !hiddenPdf.value) hiddenPdf.value = path;
        if (rowItem && path && !rowItem.berkas_pdf && isSingleOrLegacy) rowItem.berkas_pdf = path;

        const kidPdf = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
        const cleanBase = baseUrl.replace(/\/+$/, '');
        let fullUrl = directStreamUrl;
        if (!fullUrl) {
            const cleanPath = String(path || '').replace(/^\/+/, '');
            if (cleanPath.startsWith('http://') || cleanPath.startsWith('https://')) {
                fullUrl = cleanPath;
            } else {
                const qsPdf = new URLSearchParams();
                qsPdf.set('file', cleanPath);
                if (kidPdf) qsPdf.set('kredit_id', kidPdf);
                fullUrl = cleanBase + '/pengajuan/stream-berkas?' + qsPdf.toString();
            }
        }

        if (iframe) iframe.src = fullUrl;
        if (fileNameLabel) fileNameLabel.innerText = (path || fullUrl).split('/').pop().split('?')[0] || 'berkas_ideb_slik.pdf';
        if (btnBukaTab) btnBukaTab.href = fullUrl;
        if (pdfWrapper) pdfWrapper.classList.remove('hidden');
        if (emptyWrapper) emptyWrapper.classList.add('hidden');
    } else {
        if (iframe) iframe.src = '';
        if (pdfWrapper) pdfWrapper.classList.add('hidden');
        if (emptyWrapper) emptyWrapper.classList.remove('hidden');
    }

    modal.classList.remove('hidden');
    modal.style.display = 'flex';
}
window.bukaModalPdfSlik = bukaModalPdfSlik;

function tutupModalPdfSlik() {
    const modal = document.getElementById('modalPdfSlik');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
    }
    const iframe = document.getElementById('iframePdfSlik');
    if (iframe) {
        iframe.src = '';
    }
}
window.tutupModalPdfSlik = tutupModalPdfSlik;

// Inisialisasi Drag & Drop pada modal tambah SLIK
document.addEventListener('DOMContentLoaded', function() {
    function setupModalDropzone(dropzoneId, inputId, type) {
        const dropzone = document.getElementById(dropzoneId);
        const input = document.getElementById(inputId);
        if (!dropzone || !input) return;

        ['dragenter', 'dragover'].forEach(function(ev) {
            dropzone.addEventListener(ev, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('border-blue-500', 'bg-blue-50/40');
            }, false);
        });

        ['dragleave', 'drop'].forEach(function(ev) {
            dropzone.addEventListener(ev, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('border-blue-500', 'bg-blue-50/40');
            }, false);
        });

        dropzone.addEventListener('drop', function(e) {
            var dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length) {
                input.files = dt.files;
                handleModalFileSlik(input, type);
            }
        }, false);
    }

    setupModalDropzone('dropzoneIdentitas', 'inputSlikFileIdentitas', 'identitas');
    setupModalDropzone('dropzonePermohonan', 'inputSlikFilePermohonan', 'permohonan');
});

// ========================================================
// AUTO-UPDATE DUA ARAH TANPA REFRESH (PENGUSUL <-> PETUGAS SLIK)
// ========================================================
window._slikMutationSeq = window._slikMutationSeq || 0;
function markSlikSubjectsDirty(dirty = true, bumpSeq = true) {
    window._slikSubjectsDirty = Boolean(dirty);
    if (dirty && bumpSeq) {
        window._slikMutationSeq = (window._slikMutationSeq || 0) + 1;
    }
    const inp = document.getElementById('slik_subjects_dirty');
    if (inp) inp.value = dirty ? '1' : '0';
}
window.markSlikSubjectsDirty = markSlikSubjectsDirty;

function broadcastSlikSyncPing(kreditId, action = 'update') {
    const payload = {
        kredit_id: String(kreditId || ''),
        action: action,
        ts: Date.now(),
        nonce: Math.random()
    };
    try {
        localStorage.setItem('otw_slik_sync_ping', JSON.stringify(payload));
    } catch (e) {
        // Abaikan jika storage diblokir browser
    }
    try {
        if (typeof BroadcastChannel !== 'undefined') {
            const ch = new BroadcastChannel('otw_slik_sync');
            ch.postMessage(payload);
            ch.close();
        }
    } catch (e) {
        // Abaikan jika BroadcastChannel tidak tersedia
    }
}
window.broadcastSlikSyncPing = broadcastSlikSyncPing;

function bukaPratinjauDokumenSlikByIdx(idx, docType) {
    const dokMap = window.slikDokumenUploaded || {};
    const entry = dokMap[idx] || dokMap[String(idx)] || null;
    const doc = entry ? entry[docType] : null;
    if (!doc || (!doc.url && !doc.path)) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: 'Data Kosong', text: 'Berkas belum diunggah untuk subjek ini.', timer: 1500, showConfirmButton: false });
        }
        return;
    }
    let url = doc.url || '';
    if (!url && doc.path) {
        const cleanBase = ((typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '')).replace(/\/+$/, '');
        const kid = document.getElementById('kredit_id')?.value || (window.KREDIT_ID_VAL || '');
        const qs = new URLSearchParams({ file: String(doc.path).replace(/^\/+/, '') });
        if (kid) qs.set('kredit_id', kid);
        url = cleanBase + '/pengajuan/stream-berkas?' + qs.toString();
    }
    const label = docType === 'identitas' ? 'Dokumen Identitas' : 'Dokumen Permohonan';
    if (typeof window.bukaPratinjauDokumenSlik === 'function') {
        window.bukaPratinjauDokumenSlik(url, doc.name || label, label);
    } else if (typeof window.previewFilePengajuanSlik === 'function') {
        window.activePreviewDocIdx = idx;
        window.previewFilePengajuanSlik(docType);
    }
}
window.bukaPratinjauDokumenSlikByIdx = bukaPratinjauDokumenSlikByIdx;

function salinTeksByIdx(idx, field) {
    const item = findSlikRowItem(idx);
    const val = item ? (field === 'no_reff' ? (item.no_reff || '-') : (item.no_id || '-')) : '-';
    const label = field === 'no_reff' ? 'No. Reff SLIK' : 'No. ID';
    if (typeof window.salinTeks === 'function') {
        window.salinTeks(val, label);
    }
}
window.salinTeksByIdx = salinTeksByIdx;

function buildHasilBadgeClass(hasilStr) {
    const low = String(hasilStr || '').toLowerCase();
    if (low.includes('lancar') && !low.includes('kurang')) {
        return 'border-[#00a859] text-[#00a859] bg-emerald-50/30';
    }
    if (['dpk', 'kurang lancar', 'diragukan', 'macet'].includes(low) || low.includes('tunggakan') || low.includes('kol 2')) {
        return 'border-amber-500 text-amber-600 bg-amber-50/30';
    }
    return 'border-slate-300 text-slate-500 bg-slate-50/50';
}

function buildPengusulSlikRowHtml(row, isChecked = true) {
    const esc = window.escapeHtmlText;
    const idx = parseInt(row.index ?? 0, 10);
    const nama = row.nama || '';
    const noId = row.no_id || '';
    const keterkaitan = row.keterkaitan || 'Pemohon';
    const noReff = row.no_reff || '';
    const tanggal = row.tanggal || '';
    const status = row.status || 'Belum Terbit';
    const hasil = row.hasil || 'Menunggu';
    const pengusul = row.pengusul || (window.USER_NAMA_VAL || 'Staff Pengusul Kredit');
    const stLow = status.toLowerCase();
    const isTerbit = (stLow === 'telah terbit' || stLow === 'terbit');
    const hasilColor = buildHasilBadgeClass(hasil);
    const statusBadge = isTerbit
        ? '<span class="inline-block bg-[#00a859] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">Telah Terbit</span>'
        : (stLow.includes('menunggu')
            ? `<span class="inline-block bg-blue-600 text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(status)}</span>`
            : `<span class="inline-block bg-[#f59e0b] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(status)}</span>`);

    return `
        <tr class="hover:bg-slate-50/70 transition slik-row-item" data-index="${idx}" id="slik-row-${idx}">
            <td class="py-2.5 px-2 text-center whitespace-nowrap">
                <div class="flex items-center justify-center">
                    <input type="checkbox" class="slik-select-item w-3.5 h-3.5 rounded text-blue-600 border-slate-300 focus:ring-blue-500 cursor-pointer" data-index="${idx}" value="${idx}" ${isChecked ? 'checked' : ''}>
                </div>
            </td>
            <td class="py-2.5 px-2 whitespace-nowrap text-[11px] text-slate-600" id="cell-tgl-${idx}">
                ${esc(tanggal)}
            </td>
            <td class="py-2.5 px-2 text-[11px] font-semibold text-slate-700 max-w-[130px] truncate" id="cell-reff-${idx}" title="${esc(noReff)}">
                ${esc(noReff)}
            </td>
            <td class="py-2.5 px-2 whitespace-nowrap" id="status-badge-cell-${idx}">
                ${statusBadge}
            </td>
            <td class="py-2.5 px-2 whitespace-nowrap text-[11px] font-semibold text-slate-800" id="cell-noid-${idx}">
                ${esc(noId)}
            </td>
            <td class="py-2.5 px-2 whitespace-nowrap text-[11px] font-bold text-slate-900" id="cell-nama-${idx}">
                <div class="flex items-center gap-1">
                    <span>${esc(nama)}</span>
                    <span class="text-[9px] font-bold px-1 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/60 uppercase">${esc(keterkaitan)}</span>
                </div>
            </td>
            <td class="py-2.5 px-2 whitespace-nowrap text-center" id="hasil-badge-cell-${idx}">
                <span class="inline-block px-2 py-0.5 rounded-full border ${hasilColor} text-[10px] font-bold">
                    ${esc(hasil)}
                </span>
            </td>
            <td class="py-2.5 px-2 text-center whitespace-nowrap">
                <button type="button" onclick="bukaModalRingkasanSlik(${idx})"
                        class="inline-flex items-center justify-center gap-1 h-7 px-2.5 bg-white border border-[#4834d4] hover:bg-indigo-50 text-[#4834d4] rounded-lg text-[11px] font-semibold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0">
                    <svg class="w-3.5 h-3.5 text-[#4834d4] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    <span>Lihat</span>
                </button>
            </td>
            <td class="py-2.5 px-2 text-center whitespace-nowrap">
                <button type="button" onclick="bukaModalPdfSlik(${idx})"
                        class="inline-flex items-center justify-center gap-1 h-7 px-2.5 bg-white border border-[#4834d4] hover:bg-indigo-50 text-[#4834d4] rounded-lg text-[11px] font-semibold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0">
                    <svg class="w-3.5 h-3.5 text-[#4834d4] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    <span>Lihat</span>
                </button>
            </td>
            <td class="py-2.5 px-2 text-[11px] text-slate-600 max-w-[100px] truncate" id="cell-pengusul-${idx}" title="${esc(pengusul)}">
                ${esc(pengusul)}
            </td>
            <td class="py-2.5 px-2 text-center whitespace-nowrap">
                <div class="slik-aksi-group inline-flex flex-nowrap items-center gap-1.5 justify-center whitespace-nowrap" style="display:inline-flex;flex-wrap:nowrap;align-items:center;gap:6px;white-space:nowrap;">
                    <button type="button" onclick="bukaModalLihatDokumenSlik(${idx})"
                            class="inline-flex items-center justify-center w-7 h-7 text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 rounded-lg transition cursor-pointer border border-blue-200 shadow-2xs shrink-0"
                            title="Lihat Dokumen yang Diunggah (Identitas & Permohonan)">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </button>
                    <button type="button" onclick="toggleDropdownProsesSlik(event,${idx})"
                            class="inline-flex items-center justify-center gap-1 h-7 px-2.5 bg-[#0a0082] hover:bg-[#07005e] text-white rounded-lg text-[11px] font-bold transition shadow-xs cursor-pointer whitespace-nowrap shrink-0"
                            data-proses-idx="${idx}">
                        <span>Proses</span>
                        <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path></svg>
                    </button>
                    <button type="button" onclick="hapusBarisPermohonanSlik(${idx})"
                            class="inline-flex items-center justify-center w-7 h-7 text-rose-500 hover:text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-lg transition cursor-pointer border border-rose-200 shrink-0"
                            title="Hapus permohonan ini">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    </button>
                </div>
            </td>
        </tr>
    `;
}

function buildPetugasSlikRowHtml(row, isChecked = true) {
    const esc = window.escapeHtmlText;
    const idx = parseInt(row.index ?? 0, 10);
    const nama = row.nama || (window.NAMA_DEBITUR_VAL || 'Debitur');
    const noId = row.no_id || (window.NO_ID_VAL || '-');
    const keterkaitan = row.keterkaitan || 'Pemohon';
    const noReff = row.no_reff || '-';
    const tanggal = row.tanggal || '-';
    const status = row.status || 'Menunggu Pengecekan';
    const hasil = row.hasil || 'Menunggu';
    const stLower = status.toLowerCase();
    const isTerbit = (stLower === 'telah terbit' || stLower === 'terbit');
    const hasilColor = buildHasilBadgeClass(hasil);

    const statusBadge = isTerbit
        ? '<span class="inline-block bg-[#00a859] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">Telah Terbit</span>'
        : (stLower.includes('menunggu')
            ? `<span class="inline-block bg-blue-600 text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(status)}</span>`
            : `<span class="inline-block bg-[#f59e0b] text-white font-bold text-[10px] px-2.5 py-0.5 rounded shadow-2xs">${esc(status)}</span>`);

    const dokEntry = (window.slikDokumenUploaded && (window.slikDokumenUploaded[idx] || window.slikDokumenUploaded[String(idx)])) || {};
    const docId = dokEntry.identitas || row.file_identitas || null;
    const docPerm = dokEntry.permohonan || row.file_permohonan || null;

    let dokHtml = '';
    if (docId) {
        dokHtml += `<button type="button" onclick="bukaPratinjauDokumenSlikByIdx(${idx}, 'identitas')" class="inline-flex items-center justify-center gap-1 h-7 px-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-[10px] font-bold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0" title="Lihat Identitas: ${esc(docId.name || 'Berkas Identitas')}"><svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"></path></svg><span>Identitas</span></button>`;
    }
    if (docPerm) {
        dokHtml += `<button type="button" onclick="bukaPratinjauDokumenSlikByIdx(${idx}, 'permohonan')" class="inline-flex items-center justify-center gap-1 h-7 px-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg text-[10px] font-bold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0" title="Lihat Permohonan: ${esc(docPerm.name || 'Berkas Permohonan')}"><svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg><span>Permohonan</span></button>`;
    }
    if (!dokHtml) {
        dokHtml = '<span class="text-slate-400 text-[10px] italic">-</span>';
    }

    const btnProsesHtml = !isTerbit
        ? `<button type="button" id="btnProsesSlikRow-${idx}" onclick="bukaModalUploadHasilSlik(${idx})" class="inline-flex items-center justify-center gap-1.5 h-7 px-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-98 text-white rounded-lg text-[11px] font-semibold shadow-2xs transition cursor-pointer whitespace-nowrap shrink-0" title="Proses / Upload Hasil SLIK"><svg class="w-3.5 h-3.5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg><span>Proses</span></button>`
        : '';

    return `
        <tr class="hover:bg-slate-50/80 transition slik-row-item" data-index="${idx}" id="slik-row-${idx}">
            <td class="py-2.5 px-2 text-center whitespace-nowrap" data-label="Pilih">
                <div class="flex items-center justify-center">
                    <input type="checkbox" class="slik-select-item slik-subjek-item w-3.5 h-3.5 rounded text-blue-600 border-slate-300 focus:ring-blue-500 cursor-pointer" data-index="${idx}" value="${esc(noReff)}" ${isChecked ? 'checked' : ''}>
                </div>
            </td>
            <td class="py-2.5 px-2.5 whitespace-nowrap text-[11px] text-slate-600" id="cell-tgl-${idx}" data-label="Tanggal">${esc(tanggal)}</td>
            <td class="py-2.5 px-2.5 text-[11px] font-semibold text-slate-700 md:max-w-[140px] truncate" id="cell-reff-${idx}" title="${esc(noReff)}" data-label="No. Reff">
                <div class="flex items-center justify-end md:justify-start gap-1.5 min-w-0">
                    <span class="font-mono font-bold text-blue-900 text-[11px] truncate">${esc(noReff)}</span>
                    <button type="button" onclick="salinTeksByIdx(${idx}, 'no_reff')" class="p-1 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded transition cursor-pointer shrink-0" title="Salin No Reff"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg></button>
                </div>
            </td>
            <td class="py-2.5 px-2.5 whitespace-nowrap" id="status-badge-cell-${idx}" data-label="Status">${statusBadge}</td>
            <td class="py-2.5 px-2.5 whitespace-nowrap text-[11px] font-semibold text-slate-800" id="cell-noid-${idx}" data-label="No. ID">
                <div class="flex items-center justify-end md:justify-start gap-1.5 min-w-0">
                    <span class="font-mono font-bold text-slate-900 text-[11px] break-all md:break-normal">${esc(noId)}</span>
                    <button type="button" onclick="salinTeksByIdx(${idx}, 'no_id')" class="p-1 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded transition cursor-pointer shrink-0" title="Salin No ID"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg></button>
                </div>
            </td>
            <td class="py-2.5 px-2.5 whitespace-nowrap text-[11px] font-bold text-slate-900" id="cell-nama-${idx}" data-label="Subjek">
                <div class="flex flex-wrap items-center justify-end md:justify-start gap-1.5 min-w-0">
                    <span class="break-words">${esc(nama)}</span>
                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 uppercase shrink-0">${esc(keterkaitan)}</span>
                </div>
            </td>
            <td class="py-2.5 px-2.5 whitespace-nowrap text-center" id="hasil-badge-cell-${idx}" data-label="Hasil">
                <span class="inline-block px-2.5 py-0.5 rounded-full border ${hasilColor} text-[10px] font-bold">${esc(hasil)}</span>
            </td>
            <td class="py-2.5 px-2.5 text-center whitespace-nowrap" data-label="Ringkasan">
                <button type="button" onclick="bukaModalRingkasanSlik(${idx})" class="inline-flex items-center justify-center gap-1 h-7 px-2.5 bg-white border border-[#4834d4] hover:bg-indigo-50 text-[#4834d4] rounded-lg text-[11px] font-semibold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0"><svg class="w-3.5 h-3.5 text-[#4834d4] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg><span>Lihat</span></button>
            </td>
            <td class="py-2.5 px-2.5 text-center whitespace-nowrap" data-label="Hasil PDF">
                <button type="button" onclick="bukaModalPdfSlik(${idx})" class="inline-flex items-center justify-center gap-1 h-7 px-2.5 bg-white border border-[#4834d4] hover:bg-indigo-50 text-[#4834d4] rounded-lg text-[11px] font-semibold transition cursor-pointer shadow-2xs whitespace-nowrap shrink-0"><svg class="w-3.5 h-3.5 text-[#4834d4] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg><span>Lihat</span></button>
            </td>
            <td class="py-2.5 px-2.5 text-center whitespace-nowrap" data-label="Dokumen">
                <div class="slik-dok-group inline-flex flex-nowrap items-center justify-end md:justify-center gap-1.5 whitespace-nowrap" style="display:inline-flex;flex-wrap:nowrap;align-items:center;gap:6px;white-space:nowrap;">${dokHtml}</div>
            </td>
            <td class="py-2.5 px-2.5 text-center whitespace-nowrap" data-label="Aksi">
                <div class="slik-aksi-group inline-flex flex-nowrap items-center justify-end md:justify-center gap-1.5 whitespace-nowrap" style="display:inline-flex;flex-wrap:nowrap;align-items:center;gap:6px;white-space:nowrap;">
                    ${btnProsesHtml}
                    <button type="button" onclick="editHasilSlik(${idx})" class="inline-flex items-center justify-center w-7 h-7 text-amber-600 hover:text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-lg shadow-2xs transition cursor-pointer shrink-0" title="Edit Hasil SLIK"><svg class="w-3.5 h-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg></button>
                    <button type="button" onclick="hapusHasilSlik(${idx})" class="inline-flex items-center justify-center w-7 h-7 text-rose-600 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 border border-rose-300 rounded-lg shadow-2xs transition cursor-pointer shrink-0" title="Hapus Subjek SLIK"><svg class="w-3.5 h-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>
                </div>
            </td>
        </tr>
    `;
}

function updateBannerAlurPetugasSlik(statusSlikVal, hasilSlikVal) {
    const banner = document.getElementById('bannerAlurPetugasSlik');
    if (!banner) return;
    const isPetugasAktif = (parseInt(window.PETUGAS_SLIK_AKTIF, 10) === 1);
    const isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().includes('slik'));
    if (!isPetugasAktif || isPetugasRole) return;

    const stLow = String(statusSlikVal || '').toLowerCase();
    const isTerbit = (stLow === 'terbit' || stLow === 'telah terbit');
    const isMenunggu = (stLow === 'menunggu pengecekan');
    const iconBox = document.getElementById('iconBannerPetugasSlik');
    const titleEl = document.getElementById('titleBannerPetugasSlik');
    const badgeEl = document.getElementById('badgeAlertSlik');
    const descEl = document.getElementById('deskripsiAlertSlik');
    const btnEl = document.getElementById('btnAksiBannerSlik');

    if (isTerbit) {
        banner.className = 'mb-5 p-3.5 sm:p-4 rounded-lg bg-emerald-50/90 border border-emerald-200 text-emerald-950 flex flex-col sm:flex-row sm:items-center justify-between gap-3';
        if (iconBox) {
            iconBox.className = 'w-8 h-8 rounded-md bg-emerald-100 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0';
            iconBox.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"></path></svg>';
        }
        if (titleEl) titleEl.className = 'font-bold text-xs uppercase tracking-wide text-emerald-900';
        if (badgeEl) {
            badgeEl.className = 'text-[10px] font-semibold px-2 py-0.5 rounded whitespace-nowrap shrink-0 bg-emerald-100 text-emerald-800 border border-emerald-200';
            badgeEl.textContent = 'SLIK Terbit';
        }
        if (descEl) {
            descEl.className = 'text-[11px] text-emerald-800 mt-1 leading-relaxed';
            descEl.innerHTML = `Hasil verifikasi SLIK telah diterbitkan oleh <strong>Petugas SLIK OJK</strong> (<strong>${window.escapeHtmlText(hasilSlikVal || 'Terverifikasi')}</strong>). Anda dapat melihat ringkasan fasilitas dan PDF hasil pada tabel di bawah.`;
        }
        if (btnEl) btnEl.textContent = 'Ajukan Cek Ulang';
    } else {
        banner.className = 'mb-5 p-3.5 sm:p-4 rounded-lg bg-amber-50/90 border border-amber-200 text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-3';
        if (iconBox) {
            iconBox.className = 'w-8 h-8 rounded-md bg-amber-100 border border-amber-200 text-amber-700 flex items-center justify-center shrink-0';
            iconBox.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>';
        }
        if (titleEl) titleEl.className = 'font-bold text-xs uppercase tracking-wide text-amber-900';
        if (badgeEl) {
            badgeEl.className = isMenunggu
                ? 'text-[10px] font-semibold px-2 py-0.5 rounded whitespace-nowrap shrink-0 bg-blue-100 text-blue-800'
                : 'text-[10px] font-semibold px-2 py-0.5 rounded whitespace-nowrap shrink-0 bg-amber-200/80 text-amber-900';
            badgeEl.textContent = isMenunggu ? 'Antrean Petugas SLIK' : 'Petugas SLIK Aktif (Upload Hasil Terkunci)';
        }
        if (descEl) {
            descEl.className = 'text-[11px] text-amber-800 mt-1 leading-relaxed';
            descEl.innerHTML = isMenunggu
                ? 'Permohonan SLIK debitur telah berhasil dikirimkan ke <strong>Petugas Verifikator SLIK OJK</strong>. Penguploadan hasil PDF/TXT dilakukan langsung oleh Petugas SLIK.'
                : 'Pemeriksaan dan penguploadan hasil SLIK ditangani oleh <strong>Petugas SLIK OJK</strong>. Silakan periksa data permohonan di bawah lalu klik <strong>Ajukan ke Petugas SLIK</strong>.';
        }
        if (btnEl) btnEl.textContent = isMenunggu ? 'Kirim Ulang ke Petugas' : 'Ajukan ke Petugas SLIK';
    }
}
window.updateBannerAlurPetugasSlik = updateBannerAlurPetugasSlik;

function renderTabelPermohonanSlik(list) {
    const tbody = document.getElementById('bodySlikIdeb');
    if (!tbody) return;
    const isVerifPage = Boolean(window.SLIK_VERIFIKASI_PAGE || document.getElementById('verifNamaDebitur'));

    const prevChecked = {};
    tbody.querySelectorAll('.slik-select-item').forEach(cb => {
        const idx = cb.getAttribute('data-index');
        if (idx !== null) prevChecked[String(idx)] = cb.checked;
    });

    const items = Array.isArray(list) ? list : [];
    const maxIdx = items.length > 0 ? Math.max(...items.map(r => parseInt(r.index, 10) || 0)) : -1;
    permohonanCount = maxIdx + 1;

    if (items.length === 0) {
        if (isVerifPage) {
            tbody.innerHTML = '<tr id="emptySubjekSlikRow"><td colspan="11" class="py-10 px-4 text-center text-xs text-slate-400 italic bg-white"><div class="flex flex-col items-center justify-center gap-1.5"><svg class="w-8 h-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg><span class="font-bold text-slate-600">Belum ada subjek SLIK.</span></div></td></tr>';
        } else {
            tbody.innerHTML = '<tr id="emptyStateSlik"><td colspan="11" class="py-10 text-center text-xs text-slate-400 font-medium">Belum ada permohonan SLIK. Klik <strong>+ Tambah SLIK</strong> untuk menambah.</td></tr>';
        }
    } else {
        tbody.innerHTML = items.map(row => {
            const rIdx = String(parseInt(row.index ?? 0, 10));
            const checked = Object.prototype.hasOwnProperty.call(prevChecked, rIdx) ? prevChecked[rIdx] : true;
            return isVerifPage ? buildPetugasSlikRowHtml(row, checked) : buildPengusulSlikRowHtml(row, checked);
        }).join('');
    }

    const badgeSubjek = document.getElementById('badgeJumlahSubjekSlik');
    if (badgeSubjek) badgeSubjek.textContent = items.length + ' Subjek';
    const badgeSubjekMb = document.getElementById('badgeJumlahSubjekSlikMobile');
    if (badgeSubjekMb) badgeSubjekMb.textContent = items.length + ' Subjek';

    const searchEl = document.getElementById('searchSlikIdeb');
    if (searchEl && searchEl.value) {
        filterTabelSlik(searchEl.value);
    }
}
window.renderTabelPermohonanSlik = renderTabelPermohonanSlik;

var _lastLiveSlikHash = '';
var _isPollingLiveSlik = false;
var _pendingLiveSlikPayload = null;

function isSlikEditModalOpen() {
    const mTambah = document.getElementById('modalTambahPermohonanSlik');
    const mUpload = document.getElementById('modalUploadHasilSlik');
    const tambahOpen = Boolean(mTambah && !mTambah.classList.contains('hidden'));
    const uploadOpen = Boolean(mUpload && !mUpload.classList.contains('hidden') && mUpload.style.display !== 'none');
    return tambahOpen || uploadOpen;
}

function applyLiveSlikSnapshot(data, opts = {}) {
    if (!data) return;

    const prevStatus = document.getElementById('hidden_status_slik')?.value || '';
    const isVerifPage = Boolean(window.SLIK_VERIFIKASI_PAGE || document.getElementById('verifNamaDebitur'));

    window.daftarPermohonanSlikArray = Array.isArray(data.daftar_permohonan_slik) ? data.daftar_permohonan_slik : [];
    window.slikDokumenUploaded = data.dokumen_map || {};
    window.slikFasilitasArray = Array.isArray(data.facilities) ? data.facilities : [];

    if (typeof data.petugas_slik_aktif !== 'undefined') {
        window.PETUGAS_SLIK_AKTIF = parseInt(data.petugas_slik_aktif, 10) || 0;
        const isPetugasRole = Boolean(window.USER_ROLE && window.USER_ROLE.toLowerCase().includes('slik'));
        window.CAN_EDIT_SLIK = (isPetugasRole || window.PETUGAS_SLIK_AKTIF === 0);
    }
    if (data.nama_debitur) window.NAMA_DEBITUR_VAL = String(data.nama_debitur).toUpperCase();
    window.BERKAS_SLIK_PDF_VAL = data.berkas_slik_pdf || '';
    window.BERKAS_SLIK_TXT_VAL = data.berkas_slik_txt || '';

    const hidDaftar = document.getElementById('hidden_daftar_permohonan_slik');
    if (hidDaftar) hidDaftar.value = JSON.stringify(window.daftarPermohonanSlikArray);
    const hidStatus = document.getElementById('hidden_status_slik');
    if (hidStatus && data.status_slik) hidStatus.value = data.status_slik;
    const inpStatus = document.getElementById('inputStatusSlik');
    if (inpStatus && data.status_slik) inpStatus.value = data.status_slik;
    const hidHasil = document.getElementById('hidden_hasil_slik');
    if (hidHasil && data.hasil_slik) hidHasil.value = data.hasil_slik;
    const hidRingkasan = document.getElementById('ringkasan_slik');
    if (hidRingkasan && typeof data.ringkasan_slik !== 'undefined') hidRingkasan.value = data.ringkasan_slik || '';
    const hidPdf = document.getElementById('hidden_berkas_slik_pdf');
    if (hidPdf) hidPdf.value = data.berkas_slik_pdf || '';
    const hidTxt = document.getElementById('hidden_berkas_slik_txt');
    if (hidTxt) hidTxt.value = data.berkas_slik_txt || '';
    markSlikSubjectsDirty(false);

    // Header info halaman Verifikasi Petugas SLIK
    const elNama = document.getElementById('verifNamaDebitur');
    if (elNama && data.nama_debitur) elNama.textContent = data.nama_debitur;
    const elUsaha = document.getElementById('verifUsahaDebitur');
    if (elUsaha && data.usaha_display) elUsaha.textContent = data.usaha_display;
    const elPlafon = document.getElementById('verifPlafonDebitur');
    if (elPlafon && typeof data.plafon_pengajuan !== 'undefined') {
        elPlafon.textContent = formatRupiahDisplay(data.plafon_pengajuan);
    }

    const headerBadge = document.getElementById('headerStatusSlikBadge');
    if (headerBadge && data.status_slik) {
        const stLow = String(data.status_slik).toLowerCase();
        if (stLow === 'terbit' || stLow === 'telah terbit') {
            headerBadge.innerHTML = '<span class="px-2.5 sm:px-3 py-0.5 sm:py-1 rounded-full text-[11px] sm:text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-300 ring-1 ring-emerald-200/50 inline-flex items-center gap-1.5 shadow-2xs whitespace-nowrap"><svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>SLIK Terbit</span>';
        } else {
            headerBadge.innerHTML = '<span class="px-2.5 sm:px-3 py-0.5 sm:py-1 rounded-full text-[11px] sm:text-xs font-bold bg-amber-50 text-amber-700 border border-amber-300 ring-1 ring-amber-200/50 inline-flex items-center gap-1.5 shadow-2xs whitespace-nowrap"><span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse shrink-0"></span>Menunggu Verifikasi</span>';
        }
    }

    renderTabelPermohonanSlik(window.daftarPermohonanSlikArray);
    updateBannerAlurPetugasSlik(data.status_slik, data.hasil_slik);

    if (typeof sinkronkanAgregatFasilitasSlik === 'function') {
        sinkronkanAgregatFasilitasSlik(window.slikFasilitasArray);
    } else {
        if (typeof hitungMetrikRingkasanSlik === 'function') {
            hitungMetrikRingkasanSlik();
        }
        if (typeof sinkronkanHiddenFasilitasSlik === 'function') {
            sinkronkanHiddenFasilitasSlik();
        }
    }

    // Jika modal ringkasan sedang terbuka, perbarui tampilan secara live khusus subjek aktif
    const modalRingkasan = document.getElementById('modalRingkasanSlik');
    if (modalRingkasan && !modalRingkasan.classList.contains('hidden')) {
        const activeRow = findSlikRowItem(currentActiveSlikIndex);
        const debBadge = document.getElementById('ringkasanDebiturHasilBadge');
        if (debBadge && activeRow) {
            debBadge.textContent = activeRow.hasil || 'Menunggu';
            debBadge.className = (String(activeRow.hasil || '').toLowerCase().includes('lancar') && !String(activeRow.hasil || '').toLowerCase().includes('kurang'))
                ? 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 whitespace-nowrap'
                : 'px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300 whitespace-nowrap';
        }
        const modalLiveRows = filterFasilitasSlikBySubject(window.slikFasilitasArray, currentActiveSlikIndex);
        window.slikModalFasilitasArray = modalLiveRows;
        if (typeof renderTabelFasilitasSlik === 'function') {
            renderTabelFasilitasSlik(modalLiveRows);
        }
        if (typeof hitungMetrikRingkasanSlik === 'function') {
            hitungMetrikRingkasanSlik(modalLiveRows, false);
        }
        if (modalLiveRows.length > 0 && typeof tampilkanTabelRingkasanSlik === 'function') {
            tampilkanTabelRingkasanSlik();
        }
    }

    // Jika modal PDF SLIK sedang terbuka, perbarui URL PDF jika baru diupload
    const modalPdf = document.getElementById('modalPdfSlik');
    if (modalPdf && !modalPdf.classList.contains('hidden')) {
        bukaModalPdfSlik(currentActiveSlikIndex);
    }

    if (opts.showToast && typeof Swal !== 'undefined') {
        const newStLow = String(data.status_slik || '').toLowerCase();
        const prevStLow = String(prevStatus || '').toLowerCase();
        let toastMsg = isVerifPage
            ? 'Data permohonan SLIK diperbarui otomatis oleh Pengusul'
            : 'Data SLIK diperbarui otomatis';
        if (!isVerifPage && (newStLow === 'terbit' || newStLow === 'telah terbit') && prevStLow !== newStLow) {
            toastMsg = 'Hasil SLIK telah diterbitkan oleh Petugas SLIK!';
        } else if (!isVerifPage) {
            toastMsg = 'Data & hasil SLIK diperbarui otomatis oleh Petugas SLIK';
        }
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: toastMsg,
            showConfirmButton: false,
            timer: 2600
        });
    }
}

function flushPendingLiveSlikUpdate() {
    if (_pendingLiveSlikPayload && !isSlikEditModalOpen()) {
        const queued = _pendingLiveSlikPayload;
        _pendingLiveSlikPayload = null;
        applyLiveSlikSnapshot(queued.data, queued.opts);
    }
}
window.flushPendingLiveSlikUpdate = flushPendingLiveSlikUpdate;

let _liveSlikDeletedHandled = false;

async function pollLiveStatusSlik(force = false, opts = {}) {
    const kid = parseInt(document.getElementById('kredit_id')?.value || window.KREDIT_ID_VAL || '0', 10);
    if (!kid || kid <= 0 || _isPollingLiveSlik || _liveSlikDeletedHandled) return;
    if (window._slikSubjectsDirty && !force) return;

    const seqAtStart = window._slikMutationSeq || 0;
    _isPollingLiveSlik = true;
    try {
        const rawBase = ((typeof getBaseUrl === 'function') ? getBaseUrl() : (window.BASE_URL || '')).replace(/\/+$/, '');
        let baseUrl = rawBase;
        if (/^https?:\/\//i.test(rawBase)) {
            try {
                const parsedPath = new URL(rawBase).pathname.replace(/\/+$/, '');
                baseUrl = window.location.origin + (parsedPath === '/' ? '' : parsedPath);
            } catch (e) {}
        } else if (window.location && window.location.origin) {
            baseUrl = window.location.origin + rawBase;
        }
        const qs = (!force && _lastLiveSlikHash)
            ? ('?v=' + encodeURIComponent(_lastLiveSlikHash) + '&_t=' + Date.now())
            : ('?_t=' + Date.now());
        const res = await fetch(baseUrl + '/pengajuan/slik-live-status/' + kid + qs, {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        });
        if (res.status === 404) {
            const errJson = await res.json().catch(() => null);
            if (errJson && errJson.status === false && !_liveSlikDeletedHandled) {
                _liveSlikDeletedHandled = true;
                if (typeof Swal !== 'undefined') {
                    await Swal.fire({
                        icon: 'warning',
                        title: 'Pengajuan Dihapus',
                        text: 'Berkas pengajuan ini telah dihapus sehingga data SLIK ikut dihapus.',
                        confirmButtonText: 'Kembali ke Dashboard'
                    });
                }
                window.location.href = baseUrl + '/dashboard';
            }
            return;
        }
        if (!res.ok) return;
        const payload = await res.json();
        if (!payload || !payload.status) return;
        if (!opts.afterSave && (window._slikSubjectsDirty || (window._slikMutationSeq || 0) !== seqAtStart)) {
            return;
        }

        if (!payload.changed) {
            if (payload.version_hash) _lastLiveSlikHash = payload.version_hash;
            return;
        }

        const wasInitialized = (_lastLiveSlikHash !== '');
        _lastLiveSlikHash = payload.version_hash || '';
        const showToast = Boolean(wasInitialized && !opts.suppressToast);

        if (isSlikEditModalOpen()) {
            _pendingLiveSlikPayload = { data: payload.data, opts: { showToast } };
            return;
        }
        applyLiveSlikSnapshot(payload.data, { showToast });
    } catch (e) {
        // Abaikan error jaringan sementara saat polling background
    } finally {
        _isPollingLiveSlik = false;
    }
}
window.pollLiveStatusSlik = pollLiveStatusSlik;

(function initLiveSyncSlikTwoWay() {
    const startSync = function() {
        const kid = parseInt(document.getElementById('kredit_id')?.value || window.KREDIT_ID_VAL || '0', 10);
        if (kid > 0) {
            pollLiveStatusSlik(true, { suppressToast: true });
        }
        setInterval(function() {
            if (document.visibilityState === 'visible') {
                pollLiveStatusSlik(false, { suppressToast: false });
            }
        }, 4000);
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') {
                pollLiveStatusSlik(false, { suppressToast: false });
            }
        });
        window.addEventListener('focus', function() {
            pollLiveStatusSlik(false, { suppressToast: false });
        });
        const handleSyncPing = function(msg) {
            if (!msg || typeof msg !== 'object') {
                pollLiveStatusSlik(false, { suppressToast: false });
                return;
            }
            const myKid = String(document.getElementById('kredit_id')?.value || window.KREDIT_ID_VAL || '');
            if (!msg.kredit_id || !myKid || String(msg.kredit_id) === myKid) {
                pollLiveStatusSlik(msg.action === 'delete', { suppressToast: false });
            }
        };
        window.addEventListener('storage', function(e) {
            if (!e || e.key !== 'otw_slik_sync_ping' || !e.newValue) return;
            try {
                handleSyncPing(JSON.parse(e.newValue));
            } catch (errPing) {
                pollLiveStatusSlik(false, { suppressToast: false });
            }
        });
        try {
            if (typeof BroadcastChannel !== 'undefined') {
                const ch = new BroadcastChannel('otw_slik_sync');
                ch.addEventListener('message', function(e) {
                    handleSyncPing((e && e.data) || {});
                });
            }
        } catch (errBc) {}
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startSync);
    } else {
        startSync();
    }
})();


