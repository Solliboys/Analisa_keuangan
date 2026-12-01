<?php

namespace App\Services;

use App\Models\LogAktivitasModel;

/**
 * MaintenanceService — Layanan terpusat untuk Auto-Backup Database,
 * Rotasi Backup, dan Pembersihan Chunk Sementara.
 * Dipakai bersama oleh CLI Command (php spark maintenance:backup) dan UI Superadmin.
 */
class MaintenanceService
{
    /**
     * Pastikan kolom pengaturan cron tersedia di tabel pengaturan_sistem (auto-heal).
     */
    public function ensureCronSchema($db = null): void
    {
        try {
            $db = $db ?: \Config\Database::connect();
            if (!$db->tableExists('pengaturan_sistem')) {
                return;
            }
            $cols = $db->getFieldNames('pengaturan_sistem');
            if (!in_array('cron_backup_aktif', $cols, true)) {
                $db->query("ALTER TABLE `pengaturan_sistem` ADD COLUMN `cron_backup_aktif` TINYINT(1) NULL DEFAULT 1");
            }
            if (!in_array('cron_retensi_hari', $cols, true)) {
                $db->query("ALTER TABLE `pengaturan_sistem` ADD COLUMN `cron_retensi_hari` INT NULL DEFAULT 30");
            }
        } catch (\Throwable $e) {
            log_message('error', 'ensureCronSchema error: ' . $e->getMessage());
        }
    }

    /**
     * Ambil konfigurasi cron dari tabel pengaturan_sistem.
     */
    public function getCronConfig($db = null): array
    {
        $db = $db ?: \Config\Database::connect();
        $this->ensureCronSchema($db);
        $row = [];
        try {
            $row = $db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
        } catch (\Throwable $e) {}

        $aktif   = isset($row['cron_backup_aktif']) ? (int)$row['cron_backup_aktif'] : 1;
        $retensi = isset($row['cron_retensi_hari']) ? max(1, min(365, (int)$row['cron_retensi_hari'])) : 30;

        return [
            'aktif'   => $aktif,
            'retensi' => $retensi,
        ];
    }

    /**
     * Jalankan seluruh tugas maintenance (Backup DB + Rotasi + Bersihkan Chunk).
     */
    public function runMaintenance(int $retentionDays = 30, int $chunkMaxAgeSeconds = 86400, string $trigger = 'System Cron Job'): array
    {
        $backupResult  = $this->backupDatabase();
        $rotatedCount  = $this->rotateOldBackups($retentionDays);
        $cleanedChunks = $this->cleanExpiredTempChunks($chunkMaxAgeSeconds);

        $summary = sprintf(
            '%s: Backup=%s | Backup lama dihapus=%d | Chunk temp dihapus=%d',
            $trigger,
            $backupResult['ok'] ? basename($backupResult['file']) : 'GAGAL (' . $backupResult['error'] . ')',
            $rotatedCount,
            $cleanedChunks
        );

        try {
            LogAktivitasModel::catat(
                $summary,
                'CRON_MAINTENANCE',
                $backupResult['ok'] ? 'SUCCESS' : 'WARNING',
                [
                    'trigger'        => $trigger,
                    'backup_file'    => !empty($backupResult['file']) ? basename($backupResult['file']) : null,
                    'rotated_count'  => $rotatedCount,
                    'cleaned_chunks' => $cleanedChunks,
                ],
                session()->get('user_id') ? (int)session()->get('user_id') : null,
                session()->get('nama_lengkap') ?: $trigger,
                session()->get('jabatan') ?: 'System'
            );
        } catch (\Throwable $e) {
            log_message('error', 'MaintenanceService log error: ' . $e->getMessage());
        }

        return [
            'status'         => $backupResult['ok'],
            'backup_file'    => !empty($backupResult['file']) ? basename($backupResult['file']) : null,
            'backup_error'   => $backupResult['error'] ?? null,
            'rotated_count'  => $rotatedCount,
            'cleaned_chunks' => $cleanedChunks,
            'summary'        => $summary,
        ];
    }

    /**
     * Daftar file auto-backup di writable/backups/ (terbaru di atas).
     */
    public function listBackups(): array
    {
        $backupDir = WRITEPATH . 'backups' . DIRECTORY_SEPARATOR;
        if (!is_dir($backupDir)) {
            return [];
        }

        $files = glob($backupDir . 'backup_db_*.sql') ?: [];
        usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));

        $result = [];
        foreach (array_slice($files, 0, 15) as $f) {
            $result[] = [
                'name'       => basename($f),
                'size_bytes' => filesize($f),
                'size_label' => $this->formatBytes((int)filesize($f)),
                'created_at' => date('d M Y H:i:s', (int)filemtime($f)),
            ];
        }
        return $result;
    }

    /**
     * Validasi & kembalikan path lengkap file backup secara aman (anti path traversal).
     */
    public function resolveBackupFile(string $filename): ?string
    {
        $clean = basename(trim($filename));
        if (!preg_match('/^backup_db_[0-9_-]+\.sql$/', $clean)) {
            return null;
        }
        $fullPath = realpath(WRITEPATH . 'backups' . DIRECTORY_SEPARATOR . $clean);
        $baseDir  = realpath(WRITEPATH . 'backups');
        if (!$fullPath || !$baseDir || strpos($fullPath, $baseDir) !== 0 || !is_file($fullPath)) {
            return null;
        }
        return $fullPath;
    }

    private function backupDatabase(): array
    {
        $backupDir = WRITEPATH . 'backups' . DIRECTORY_SEPARATOR;
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
            return ['ok' => false, 'error' => 'Gagal membuat folder writable/backups'];
        }

        $htaccess = $backupDir . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }

        $filename = 'backup_db_' . date('Y-m-d_His') . '.sql';
        $filepath = $backupDir . $filename;

        try {
            $db     = \Config\Database::connect();
            $tables = $db->listTables();

            $fh = @fopen($filepath, 'wb');
            if (!$fh) {
                return ['ok' => false, 'error' => 'Tidak bisa menulis file ' . $filepath];
            }

            fwrite($fh, "-- OTW Kredit Auto Backup\n");
            fwrite($fh, "-- Generated at: " . date('Y-m-d H:i:s') . "\n");
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

            foreach ($tables as $table) {
                $createRow = $db->query("SHOW CREATE TABLE `{$table}`")->getRowArray();
                $createSql = $createRow['Create Table'] ?? ($createRow['Create View'] ?? null);
                if (!$createSql) {
                    continue;
                }

                fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n");
                fwrite($fh, $createSql . ";\n\n");

                $rows = $db->table($table)->get()->getResultArray();
                foreach ($rows as $row) {
                    $cols = array_map(static fn($c) => "`{$c}`", array_keys($row));
                    $vals = array_map(static fn($v) => $v === null ? 'NULL' : $db->escape($v), array_values($row));
                    fwrite($fh, "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n");
                }
                fwrite($fh, "\n");
            }

            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
            fclose($fh);

            return ['ok' => true, 'file' => $filepath];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function rotateOldBackups(int $retentionDays): int
    {
        $backupDir = WRITEPATH . 'backups' . DIRECTORY_SEPARATOR;
        if (!is_dir($backupDir)) {
            return 0;
        }
        $cutoff  = time() - ($retentionDays * 86400);
        $deleted = 0;

        foreach (glob($backupDir . 'backup_db_*.sql') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff && @unlink($file)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function cleanExpiredTempChunks(int $maxAgeSeconds): int
    {
        $tmpDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'tmp_rek_chunks' . DIRECTORY_SEPARATOR;
        if (!is_dir($tmpDir)) {
            return 0;
        }
        $cutoff  = time() - $maxAgeSeconds;
        $deleted = 0;

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tmpDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isFile() && $item->getMTime() < $cutoff) {
                if (@unlink($item->getPathname())) {
                    $deleted++;
                }
            } elseif ($item->isDir()) {
                @rmdir($item->getPathname());
            }
        }
        return $deleted;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
