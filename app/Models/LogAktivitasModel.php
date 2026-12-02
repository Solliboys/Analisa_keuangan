<?php

namespace App\Models;

use CodeIgniter\Model;

class LogAktivitasModel extends Model
{
    protected $table            = 'log_aktivitas';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'nama_user',
        'role',
        'aktivitas',
        'modul',
        'status',
        'ip_address',
        'user_agent',
        'detail',
        'created_at'
    ];

    protected $useTimestamps = false;

    /**
     * Daftar kolom aktual pada tabel log_aktivitas (tahan perbedaan skema antar environment).
     */
    public function getAvailableColumns(): array
    {
        try {
            if (!$this->db->tableExists($this->table)) {
                return [];
            }
            $fields = $this->db->getFieldNames($this->table) ?: [];
            return array_values(array_map('strval', $fields));
        } catch (\Throwable $e) {
            log_message('error', 'Gagal membaca skema tabel log_aktivitas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Bersihkan byte UTF-8 tidak valid agar json_encode dan HTML escaping tidak pernah gagal.
     */
    public static function sanitizeUtf8($value): string
    {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if ($str === '') {
            return '';
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8')) {
            if (function_exists('mb_convert_encoding')) {
                $converted = @mb_convert_encoding($str, 'UTF-8', 'UTF-8');
                if (is_string($converted)) {
                    return $converted;
                }
            }
            if (function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
                if (is_string($converted)) {
                    return $converted;
                }
            }
        }
        return $str;
    }

    /**
     * Konversi opsi rentang waktu UI menjadi batas tanggal YYYY-MM-DD yang aman.
     *
     * @return array{start: ?string, end: ?string}
     */
    public static function resolveDateRange(string $rentang, string $tglMulai = '', string $tglSelesai = ''): array
    {
        $today = date('Y-m-d');
        $start = null;
        $end   = null;

        switch ($rentang) {
            case 'hari_ini':
                $start = $today;
                $end   = $today;
                break;
            case '7_hari':
                $start = date('Y-m-d', strtotime('-7 days'));
                $end   = $today;
                break;
            case '30_hari':
                $start = date('Y-m-d', strtotime('-30 days'));
                $end   = $today;
                break;
            case 'bulan_ini':
                $start = date('Y-m-01');
                $end   = date('Y-m-t');
                break;
            case 'bulan_lalu':
                $prevFirst = strtotime('first day of last month');
                $start = date('Y-m-01', $prevFirst);
                $end   = date('Y-m-t', $prevFirst);
                break;
            case 'tahun_ini':
                $start = date('Y-01-01');
                $end   = date('Y-12-31');
                break;
            case 'custom':
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai)) {
                    $start = $tglMulai;
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSelesai)) {
                    $end = $tglSelesai;
                }
                break;
        }

        if ($start !== null && $end !== null && $start > $end) {
            [$start, $end] = [$end, $start];
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Terapkan filter pencarian, modul, status, dan tanggal secara aman ke query builder.
     */
    protected function applyFilterConditions($builder, array $filters, array $columns): void
    {
        $colSet = array_flip($columns);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $searchableCols = array_values(array_filter(
                ['aktivitas', 'nama_user', 'ip_address', 'modul', 'detail', 'detail_json'],
                static fn(string $col): bool => isset($colSet[$col])
            ));
            if (!empty($searchableCols)) {
                $builder->groupStart();
                foreach ($searchableCols as $idx => $col) {
                    if ($idx === 0) {
                        $builder->like($col, $search);
                    } else {
                        $builder->orLike($col, $search);
                    }
                }
                $builder->groupEnd();
            }
        }

        $modul = trim((string) ($filters['modul'] ?? ''));
        if ($modul !== '' && isset($colSet['modul'])) {
            $builder->where('modul', $modul);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && isset($colSet['status'])) {
            $builder->where('status', $status);
        }

        if (isset($colSet['created_at'])) {
            $range = self::resolveDateRange(
                trim((string) ($filters['rentang'] ?? 'semua')),
                trim((string) ($filters['tgl_mulai'] ?? '')),
                trim((string) ($filters['tgl_selesai'] ?? ''))
            );
            if ($range['start'] !== null) {
                $builder->where('created_at >=', $range['start'] . ' 00:00:00');
            }
            if ($range['end'] !== null) {
                $builder->where('created_at <=', $range['end'] . ' 23:59:59');
            }
        }
    }

    /**
     * Ringkasan metrik audit log menggunakan query ramah-indeks dan tahan error.
     *
     * @return array{total: int, today: int, success: int, warning: int}
     */
    public function getSummaryStats(array $columns = []): array
    {
        $stats = ['total' => 0, 'today' => 0, 'success' => 0, 'warning' => 0];
        if (empty($columns)) {
            $columns = $this->getAvailableColumns();
        }
        if (empty($columns)) {
            return $stats;
        }
        $colSet = array_flip($columns);

        try {
            $stats['total'] = (int) $this->db->table($this->table)->countAllResults();

            if (isset($colSet['created_at'])) {
                $todayStart = date('Y-m-d 00:00:00');
                $todayEnd   = date('Y-m-d 23:59:59');
                $stats['today'] = (int) $this->db->table($this->table)
                    ->where('created_at >=', $todayStart)
                    ->where('created_at <=', $todayEnd)
                    ->countAllResults();
            }

            if (isset($colSet['status'])) {
                $stats['success'] = (int) $this->db->table($this->table)
                    ->where('status', 'SUCCESS')
                    ->countAllResults();

                $stats['warning'] = (int) $this->db->table($this->table)
                    ->whereIn('status', ['WARNING', 'DANGER', 'ERROR'])
                    ->countAllResults();
            }
        } catch (\Throwable $e) {
            log_message('error', 'Gagal menghitung statistik log aktivitas: ' . $e->getMessage());
        }

        return $stats;
    }

    /**
     * Ambil halaman log aktivitas secara terpaginasi di server (hemat memori & cepat).
     */
    public function getPaginatedLogs(array $filters = [], int $page = 1, int $perPage = 15): array
    {
        $perPage = max(5, min(100, $perPage));
        $page    = max(1, $page);
        $columns = $this->getAvailableColumns();

        if (empty($columns)) {
            return [
                'logs'           => [],
                'total_filtered' => 0,
                'page'           => 1,
                'per_page'       => $perPage,
                'total_pages'    => 1,
                'daftar_modul'   => [],
                'stats'          => ['total' => 0, 'today' => 0, 'success' => 0, 'warning' => 0],
            ];
        }

        $colSet = array_flip($columns);

        // Hanya pilih kolom yang dibutuhkan untuk daftar tabel (hindari muat detail/user_agent raksasa di halaman list)
        $listCols = array_values(array_filter(
            ['id', 'user_id', 'nama_user', 'role', 'aktivitas', 'modul', 'status', 'ip_address', 'created_at'],
            static fn(string $col): bool => isset($colSet[$col])
        ));
        $selectExpr = !empty($listCols) ? implode(', ', $listCols) : '*';

        $totalFiltered = 0;
        $logs          = [];
        $daftarModul   = [];

        try {
            $countBuilder = $this->db->table($this->table);
            $this->applyFilterConditions($countBuilder, $filters, $columns);
            $totalFiltered = (int) $countBuilder->countAllResults();

            $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $perPage;

            if ($totalFiltered > 0) {
                $dataBuilder = $this->db->table($this->table)->select($selectExpr);
                $this->applyFilterConditions($dataBuilder, $filters, $columns);
                if (isset($colSet['created_at'])) {
                    $dataBuilder->orderBy('created_at', 'DESC');
                }
                if (isset($colSet['id'])) {
                    $dataBuilder->orderBy('id', 'DESC');
                }
                $logs = $dataBuilder->limit($perPage, $offset)->get()->getResultArray() ?? [];
            } else {
                $totalPages = 1;
            }

            if (isset($colSet['modul'])) {
                $modulRows = $this->db->table($this->table)
                    ->select('modul')
                    ->distinct()
                    ->orderBy('modul', 'ASC')
                    ->get()
                    ->getResultArray() ?? [];
                $daftarModul = array_values(array_filter(array_column($modulRows, 'modul'), static fn($v) => trim((string) $v) !== ''));
            }
        } catch (\Throwable $e) {
            log_message('error', 'Gagal memuat halaman log aktivitas: ' . $e->getMessage());
            $totalPages = 1;
            $logs       = [];
        }

        return [
            'logs'           => $logs,
            'total_filtered' => $totalFiltered,
            'page'           => $page,
            'per_page'       => $perPage,
            'total_pages'    => $totalPages,
            'daftar_modul'   => $daftarModul,
            'stats'          => $this->getSummaryStats($columns),
        ];
    }

    /**
     * Ambil satu detail log beserta hingga 5 aktivitas terkait user yang sama (untuk modal AJAX).
     *
     * @return array{log: array, related_logs: array}|null
     */
    public function getLogDetailWithRelated($id, int $relatedLimit = 5): ?array
    {
        $logId = (int) $id;
        if ($logId <= 0) {
            return null;
        }

        $columns = $this->getAvailableColumns();
        if (empty($columns)) {
            return null;
        }
        $colSet = array_flip($columns);

        try {
            $row = $this->db->table($this->table)->where('id', $logId)->get()->getRowArray();
            if (!$row) {
                return null;
            }

            if (empty($row['detail']) && isset($row['detail_json'])) {
                $row['detail'] = $row['detail_json'];
            }

            foreach (['nama_user', 'role', 'aktivitas', 'modul', 'status', 'ip_address', 'user_agent', 'detail'] as $textKey) {
                if (array_key_exists($textKey, $row)) {
                    $row[$textKey] = self::sanitizeUtf8($row[$textKey]);
                }
            }

            $relatedCols = array_values(array_filter(
                ['id', 'created_at', 'modul', 'aktivitas', 'status', 'user_id', 'nama_user'],
                static fn(string $col): bool => isset($colSet[$col])
            ));

            $relatedLogs = [];
            $uid         = (int) ($row['user_id'] ?? 0);
            $namaUser    = trim((string) ($row['nama_user'] ?? ''));

            if (!empty($relatedCols) && ($uid > 0 || $namaUser !== '')) {
                $relBuilder = $this->db->table($this->table)
                    ->select(implode(', ', $relatedCols))
                    ->where('id !=', $logId);

                $relBuilder->groupStart();
                if ($uid > 0 && isset($colSet['user_id'])) {
                    $relBuilder->where('user_id', $uid);
                    if ($namaUser !== '' && isset($colSet['nama_user'])) {
                        $relBuilder->orWhere('nama_user', $namaUser);
                    }
                } elseif ($namaUser !== '' && isset($colSet['nama_user'])) {
                    $relBuilder->where('nama_user', $namaUser);
                }
                $relBuilder->groupEnd();

                if (isset($colSet['created_at'])) {
                    $relBuilder->orderBy('created_at', 'DESC');
                }
                $relBuilder->orderBy('id', 'DESC');

                $relatedLogs = $relBuilder->limit(max(1, $relatedLimit))->get()->getResultArray() ?? [];
                foreach ($relatedLogs as &$rel) {
                    foreach (['modul', 'aktivitas', 'status', 'nama_user'] as $rk) {
                        if (array_key_exists($rk, $rel)) {
                            $rel[$rk] = self::sanitizeUtf8($rel[$rk]);
                        }
                    }
                }
                unset($rel);
            }

            return [
                'log'          => $row,
                'related_logs' => $relatedLogs,
            ];
        } catch (\Throwable $e) {
            log_message('error', 'Gagal memuat detail log #' . $logId . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Stream seluruh log hasil filter ke output CSV secara bertahap (konstan memori).
     */
    public function streamCsvExport(array $filters = [], string $filenamePrefix = 'Log_Aktivitas_Sistem'): void
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $columns  = $this->getAvailableColumns();
        $colSet   = array_flip($columns);
        $filename = $filenamePrefix . '_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        if ($output === false) {
            exit;
        }

        // UTF-8 BOM agar karakter dan kolom rapi saat dibuka di Microsoft Excel
        fputs($output, "\xEF\xBB\xBF");
        fputcsv($output, [
            'No',
            'ID Log',
            'Waktu Kejadian (WIB)',
            'Nama Pengguna',
            'Hak Akses / Peran',
            'Modul Sistem',
            'Aktivitas / Kejadian',
            'Status',
            'Alamat IP',
            'User Agent / Perangkat',
            'Detail Payload JSON',
        ], ';');

        if (!empty($columns)) {
            $batchSize = 500;
            $offset    = 0;
            $no        = 1;

            while (true) {
                $builder = $this->db->table($this->table);
                $this->applyFilterConditions($builder, $filters, $columns);
                if (isset($colSet['created_at'])) {
                    $builder->orderBy('created_at', 'DESC');
                }
                if (isset($colSet['id'])) {
                    $builder->orderBy('id', 'DESC');
                }

                $rows = $builder->limit($batchSize, $offset)->get()->getResultArray() ?? [];
                if (empty($rows)) {
                    break;
                }

                foreach ($rows as $row) {
                    $detailVal = !empty($row['detail']) ? $row['detail'] : ($row['detail_json'] ?? '');
                    fputcsv($output, [
                        $no++,
                        '#' . ($row['id'] ?? ''),
                        (string) ($row['created_at'] ?? '-'),
                        self::sanitizeUtf8($row['nama_user'] ?? 'System'),
                        self::sanitizeUtf8($row['role'] ?? '-'),
                        self::sanitizeUtf8($row['modul'] ?? 'SISTEM'),
                        self::sanitizeUtf8($row['aktivitas'] ?? '-'),
                        self::sanitizeUtf8($row['status'] ?? 'SUCCESS'),
                        (string) ($row['ip_address'] ?? '-'),
                        self::sanitizeUtf8($row['user_agent'] ?? '-'),
                        self::sanitizeUtf8($detailVal),
                    ], ';');
                }

                $offset += count($rows);
                if (count($rows) < $batchSize) {
                    break;
                }
            }
        }

        fclose($output);
        exit;
    }

    /**
     * Helper statis untuk mencatat aktivitas log ke sistem
     */
    public static function catat(string $aktivitas, string $modul = 'SISTEM', string $status = 'SUCCESS', $detail = null, ?int $userId = null, ?string $namaUser = null, ?string $role = null): bool
    {
        try {
            $session = session();
            $request = service('request');

            $uId   = $userId ?? $session->get('user_id');
            $uName = $namaUser ?? $session->get('nama_lengkap') ?? $session->get('username') ?? 'System/Guest';
            $uRole = $role ?? $session->get('jabatan') ?? 'System';

            $ipAddress = $request ? $request->getIPAddress() : '127.0.0.1';
            $userAgent = $request && $request->getUserAgent() ? (string)$request->getUserAgent() : 'CLI/Agent';

            $detailStr = null;
            if (is_array($detail) || is_object($detail)) {
                $detailStr = json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            } elseif (is_string($detail)) {
                $detailStr = $detail;
            }

            $model = new self();
            return (bool)$model->insert([
                'user_id'    => $uId,
                'nama_user'  => $uName,
                'role'       => $uRole,
                'aktivitas'  => $aktivitas,
                'modul'      => strtoupper($modul),
                'status'     => strtoupper($status),
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'detail'     => $detailStr,
                'created_at' => date('Y-m-d H:i:s')
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Gagal mencatat log aktivitas: ' . $e->getMessage());
            return false;
        }
    }
}
