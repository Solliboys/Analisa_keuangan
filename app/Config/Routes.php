<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('simulasi', 'Home::simulasi');
$routes->get('/simulasi', 'Home::simulasi');
$routes->get('/login', 'Auth::index');
$routes->get('login', 'Auth::index');
$routes->get('index.php/login', 'Auth::index');
$routes->get('/auth', 'Auth::index');
$routes->get('index.php/auth', 'Auth::index');
$routes->post('/auth/process', 'Auth::process');
$routes->post('index.php/auth/process', 'Auth::process');
$routes->get('/auth/register', 'Auth::register');
$routes->post('/auth/registerProcess', 'Auth::registerProcess');
$routes->post('/auth/request-reset-password', 'Auth::requestResetPassword');
$routes->post('/auth/request-activation', 'Auth::requestActivation');
$routes->get('/auth/logout', 'Auth::logout');

$routes->get('/dashboard', 'Dashboard::index');
$routes->get('/dashboard/komite-live', 'Dashboard::komiteLive');
$routes->post('/dashboard/update-ai', 'Dashboard::updateAi');
$routes->post('/dashboard/setujui-user/(:num)', 'Dashboard::setujuiUser/$1');
$routes->post('/dashboard/tolak-user/(:num)', 'Dashboard::tolakUser/$1');
$routes->post('/dashboard/update-pengaturan', 'Dashboard::updatePengaturan');
$routes->post('/dashboard/migrasi-prefix-aplikasi', 'Dashboard::migrasiPrefixAplikasi');
$routes->get('/profil', 'Dashboard::profil');
$routes->post('/profil/update', 'Dashboard::updateProfil');
$routes->group('log', ['filter' => 'auth:superadmin,ceo'], static function ($routes) {
    $routes->get('/', 'LogAktivitas::index');
    $routes->get('download', 'LogAktivitas::download');
    $routes->get('detail/(:num)', 'LogAktivitas::detail/$1');
});
$routes->get('/audit/laporan', 'Dashboard::laporanAudit');

// Modul Pengajuan & Analisa Kredit (CAM)
$routes->group('pengajuan', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'Pengajuan::index');
    $routes->get('download', 'Pengajuan::download');
    $routes->get('download-pdf', 'Pengajuan::downloadPdf');
    $routes->get('baru', 'Pengajuan::baru');
    $routes->get('edit/(:num)', 'Pengajuan::edit/$1');
    $routes->post('simpan', 'Pengajuan::simpan');
    $routes->get('cek-sesi', 'Pengajuan::cekSesi');
    $routes->post('cek-sesi', 'Pengajuan::cekSesi');
    $routes->post('hapus/(:num)', 'Pengajuan::hapus/$1');
    $routes->post('upload-dokumen', 'Pengajuan::uploadDokumen');
    $routes->post('hapus-dokumen', 'Pengajuan::hapusDokumen');
    $routes->post('update-kategori-dokumen', 'Pengajuan::updateKategoriDokumen');
    $routes->post('analisa-ai', 'Pengajuan::analisaAi');
    $routes->post('ai-webcheck', 'Pengajuan::aiWebCheck');
    $routes->post('cek-perkara-ma', 'Pengajuan::cekPerkaraMa');
    $routes->post('upload-bukti-pendapatan-lain', 'Pengajuan::uploadBuktiPendapatanLain');
    $routes->post('upload-bukti-webcheck', 'Pengajuan::uploadBuktiWebcheck');
    $routes->post('upload-pdf-slik', 'Pengajuan::uploadPdfSlik');
    $routes->post('upload-hasil-slik', 'Pengajuan::uploadHasilSlik');
    $routes->post('upload-ocr-rekening', 'Pengajuan::uploadOcrRekening');
    $routes->post('upload-file-rekening-saja', 'Pengajuan::uploadFileRekeningSaja');
    $routes->post('upload-file-rekening-chunk', 'Pengajuan::uploadFileRekeningChunk');
    $routes->get('stream-berkas', 'Pengajuan::streamBerkas');
    $routes->post('kirim-ke-petugas-slik', 'Pengajuan::kirimKePetugasSlik');
    $routes->post('ambil-ringkasan-slik', 'Pengajuan::ambilRingkasanSlik');
    $routes->match(['GET', 'POST'], 'slik-live-status/(:num)', 'Pengajuan::slikLiveStatus/$1');
    $routes->post('upload-dokumen-slik', 'Pengajuan::uploadDokumenSlik');
    $routes->get('cetak/(:num)', 'Pengajuan::cetak/$1');
    $routes->get('cetak-laporan/(:num)', 'Pengajuan::cetakLaporan/$1');
    $routes->get('cetakLaporan/(:num)', 'Pengajuan::cetakLaporan/$1');
    $routes->get('cetakLaporanPdf/(:num)', 'Pengajuan::unduhLaporanPdf/$1');
    $routes->get('unduh-laporan-pdf/(:num)', 'Pengajuan::unduhLaporanPdf/$1');
    $routes->get('unduh-laporan-excel/(:num)', 'Pengajuan::unduhLaporanExcel/$1');
    $routes->post('generate-laporan', 'Pengajuan::generateLaporan');
});

// Modul Verifikasi SLIK OJK
$routes->group('slik', ['filter' => 'auth:petugas_slik,superadmin'], static function ($routes) {
    $routes->get('verifikasi/(:num)', 'Slik::verifikasi/$1');
    $routes->post('simpan', 'Slik::simpan');
    $routes->post('setujui-pengusul/(:num)', 'Slik::setujuiPengusul/$1');
    $routes->post('setujui-pengajuan-slik/(:num)', 'Slik::setujuiPengajuanSlik/$1');
    $routes->post('toggle-akses-pengusul', 'Slik::toggleAksesPengusul');
    $routes->get('antrean-live', 'Slik::antreanLive');
    $routes->post('hapus/(:num)', 'Slik::hapusSlik/$1');
    $routes->post('hapus', 'Slik::hapusSlik');
});

// Modul Reviewer & Komite Kredit
$routes->group('reviewer', ['filter' => 'auth:reviewer,superadmin,ceo'], static function ($routes) {
    $routes->get('review/(:num)', 'Reviewer::review/$1');
    $routes->post('simpan-keputusan', 'Reviewer::simpanKeputusan');
    $routes->get('detail-ai/(:num)', 'Reviewer::detailAi/$1');
    $routes->post('refresh-ai/(:num)', 'Reviewer::refreshAi/$1');
    $routes->get('detail-review/(:num)', 'Reviewer::detailReview/$1');
    $routes->post('setujui/(:num)', 'Reviewer::setujui/$1');
    $routes->post('setujui', 'Reviewer::setujui');
    $routes->post('tolak/(:num)', 'Reviewer::tolak/$1');
    $routes->post('tolak', 'Reviewer::tolak');
    $routes->get('surat-keputusan/(:num)', 'Reviewer::suratKeputusan/$1');
});

// Modul Superadmin
$routes->group('superadmin', ['filter' => 'auth:superadmin'], static function ($routes) {
    $routes->get('/', 'Superadmin::index');
    $routes->get('simulasi', 'Superadmin::simulasi');
    $routes->get('ai_5c', 'Superadmin::ai_5c');
    $routes->get('review', 'Superadmin::review');
    $routes->get('manajemen_user', 'Superadmin::manajemen_user');
    $routes->post('tambah-user', 'Superadmin::simpanUser');
    $routes->post('toggle-status-user/(:num)', 'Superadmin::toggleStatusUser/$1');
    $routes->post('hapus-user/(:num)', 'Superadmin::hapusUser/$1');
    $routes->post('reset-password-default/(:num)', 'Superadmin::resetPasswordDefault/$1');
    $routes->post('approve-activation/(:num)', 'Superadmin::approveActivation/$1');
    $routes->get('reset-requests-live', 'Superadmin::resetRequestsLive');
    $routes->post('simpan-pengaturan-ai', 'Superadmin::simpanPengaturanAi');
    $routes->post('tes-koneksi-ai', 'Superadmin::tesKoneksiAi');
    $routes->get('pengaturan', 'Superadmin::pengaturan');
    $routes->post('toggle-petugas-slik', 'Superadmin::togglePetugasSlik');
    $routes->post('toggle-fitur', 'Superadmin::toggleFeatureFlag');
    $routes->get('backup-database', 'Superadmin::backupDatabase');
    $routes->get('backup-berkas', 'Superadmin::backupBerkas');
    $routes->post('simpan-pengaturan-cron', 'Superadmin::simpanPengaturanCron');
    $routes->post('jalankan-cron', 'Superadmin::jalankanCron');
    $routes->get('unduh-auto-backup/(:segment)', 'Superadmin::unduhAutoBackup/$1');
    $routes->get('hapus-simulasi/(:num)', 'Superadmin::hapusSimulasi/$1');
    $routes->post('hapus-simulasi/(:num)', 'Superadmin::hapusSimulasi/$1');
    $routes->get('log', 'Superadmin::log');
    $routes->get('log/download', 'Superadmin::downloadLog');
    $routes->get('log/detail/(:num)', 'Superadmin::detailLog/$1');
    
    // Setting Referensi
    $routes->get('referensi', 'Superadmin::referensi');
    $routes->post('referensi/simpan', 'Superadmin::simpanReferensi');
    $routes->post('referensi/update/(:num)', 'Superadmin::updateReferensi/$1');
    $routes->match(['GET', 'POST'], 'referensi/hapus/(:num)', 'Superadmin::hapusReferensi/$1');
    $routes->get('referensi/detail/(:num)', 'Superadmin::getReferensiDetail/$1');
});


