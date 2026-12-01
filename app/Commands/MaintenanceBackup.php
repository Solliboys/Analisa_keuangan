<?php

namespace App\Commands;

use App\Services\MaintenanceService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * MaintenanceBackup — Command CLI untuk dijalankan oleh Cron Job server.
 *
 * Cara jalankan manual:
 *   php spark maintenance:backup
 *
 * Contoh jadwal Cron Job di server Linux (tiap hari jam 02:00 pagi):
 *   0 2 * * * cd /path/to/Analisa_keuangan && php spark maintenance:backup >> writable/logs/cron_maintenance.log 2>&1
 */
class MaintenanceBackup extends BaseCommand
{
    protected $group       = 'Maintenance';
    protected $name        = 'maintenance:backup';
    protected $description = 'Auto-backup database ke writable/backups, rotasi backup > N hari, dan bersih-bersih chunk upload > 24 jam.';

    public function run(array $params)
    {
        CLI::write('=== Memulai Cron Maintenance OTW Kredit ===', 'yellow');

        $service = new MaintenanceService();
        $cfg     = $service->getCronConfig();

        if ((int)$cfg['aktif'] !== 1) {
            CLI::write('[SKIP] Auto-Backup Cron Job sedang dinonaktifkan di Pengaturan Superadmin.', 'yellow');
            return;
        }

        $res = $service->runMaintenance((int)$cfg['retensi'], 86400, 'System Cron Job');

        if ($res['status']) {
            CLI::write('[OK] Backup DB: writable/backups/' . $res['backup_file'], 'green');
        } else {
            CLI::write('[GAGAL] Backup DB: ' . ($res['backup_error'] ?? 'Unknown error'), 'red');
        }
        CLI::write("[OK] Rotasi backup (> {$cfg['retensi']} hari): {$res['rotated_count']} file dihapus.", 'cyan');
        CLI::write("[OK] Pembersihan chunk sementara (> 24 jam): {$res['cleaned_chunks']} file dihapus.", 'cyan');
        CLI::write($res['summary'], $res['status'] ? 'green' : 'red');
    }
}
