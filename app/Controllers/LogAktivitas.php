<?php

namespace App\Controllers;

use App\Models\LogAktivitasModel;

class LogAktivitas extends BaseController
{
    private function hasLogAccess(): bool
    {
        if (!session()->get('logged_in')) {
            return false;
        }
        $role = strtolower((string) (session()->get('jabatan') ?? ''));
        return str_contains($role, 'superadmin') || str_contains($role, 'ceo') || str_contains($role, 'direk');
    }

    /**
     * Menampilkan Halaman Log Aktivitas Sistem dengan Tampilan Layout seperti Pengajuan
     */
    public function index()
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth')->with('error', 'Silakan login terlebih dahulu');
        }
        if (!$this->hasLogAccess()) {
            return redirect()->to('/dashboard')->with('error', 'Akses log aktivitas hanya untuk Superadmin atau Direktur.');
        }

        $logModel = new LogAktivitasModel();

        $search     = trim((string) ($this->request->getGet('q') ?? ''));
        $rentang    = trim((string) ($this->request->getGet('rentang') ?? 'semua'));
        $tglMulai   = trim((string) ($this->request->getGet('tgl_mulai') ?? ''));
        $tglSelesai = trim((string) ($this->request->getGet('tgl_selesai') ?? ''));
        $page       = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage    = 15;

        $pengaturanSistem = [
            'nama_aplikasi' => 'OTW Credit Engine & CAM',
            'nama_lembaga'  => 'PT BPR / Lembaga Pembiayaan',
            'logo_aplikasi' => ''
        ];
        try {
            $db  = \Config\Database::connect();
            $cfg = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray();
            if (!empty($cfg)) {
                $pengaturanSistem = $cfg;
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Pengaturan sistem gagal dimuat di LogAktivitas: ' . $e->getMessage());
        }

        $result = $logModel->getPaginatedLogs([
            'q'           => $search,
            'rentang'     => $rentang,
            'tgl_mulai'   => $tglMulai,
            'tgl_selesai' => $tglSelesai,
        ], $page, $perPage);

        $data = [
            'title'              => 'Log Aktivitas Sistem & Audit Trail',
            'nama_lengkap'       => session()->get('nama_lengkap') ?? 'Pengguna',
            'jabatan'            => session()->get('jabatan') ?? 'Staff',
            'daftar_log'         => $result['logs'],
            'total_filtered'     => $result['total_filtered'],
            'current_page'       => $result['page'],
            'per_page'           => $result['per_page'],
            'total_pages'        => $result['total_pages'],
            'total_logs'         => $result['stats']['total'],
            'today_logs'         => $result['stats']['today'],
            'success_logs'       => $result['stats']['success'],
            'warning_logs'       => $result['stats']['warning'],
            'filter_q'           => $search,
            'filter_rentang'     => $rentang,
            'filter_tgl_mulai'   => $tglMulai,
            'filter_tgl_selesai' => $tglSelesai,
            'pengaturan_sistem'  => $pengaturanSistem,
        ];

        return view('log/index', $data);
    }

    /**
     * Download Ekspor Seluruh Riwayat Log Aktivitas ke CSV/Excel
     */
    public function download()
    {
        if (!session()->get('logged_in')) {
            return redirect()->to('/auth');
        }
        if (!$this->hasLogAccess()) {
            return redirect()->to('/dashboard')->with('error', 'Akses unduh log ditolak.');
        }

        $logModel = new LogAktivitasModel();
        $logModel->streamCsvExport([
            'q'           => trim((string) ($this->request->getGet('q') ?? '')),
            'rentang'     => trim((string) ($this->request->getGet('rentang') ?? 'semua')),
            'tgl_mulai'   => trim((string) ($this->request->getGet('tgl_mulai') ?? '')),
            'tgl_selesai' => trim((string) ($this->request->getGet('tgl_selesai') ?? '')),
        ]);
    }

    /**
     * Ambil data detail satu record log via AJAX
     */
    public function detail($id = null)
    {
        if (!session()->get('logged_in')) {
            return $this->response->setStatusCode(401)->setJSON(['status' => false, 'message' => 'Sesi login telah berakhir.']);
        }
        if (!$this->hasLogAccess()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak.']);
        }

        $logModel = new LogAktivitasModel();
        $detail   = $logModel->getLogDetailWithRelated($id, 5);

        if (!$detail) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data log tidak ditemukan.']);
        }

        return $this->response->setJSON([
            'status'       => true,
            'data'         => $detail['log'],
            'related_logs' => $detail['related_logs'],
        ]);
    }
}
