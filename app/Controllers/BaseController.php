<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 *
 * Extend this class in any new controllers:
 * ```
 *     class Home extends BaseController
 * ```
 *
 * For security, be sure to declare any new methods as protected or private.
 */
abstract class BaseController extends Controller
{
    /**
     * Be sure to declare properties for any property fetch you initialized.
     * The creation of dynamic property is deprecated in PHP 8.2.
     */

    // protected $session;

    /**
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // Load here all helpers you want to be available in your controllers that extend BaseController.
        // Caution: Do not put the this below the parent::initController() call below.
        // $this->helpers = ['form', 'url'];

        // Caution: Do not edit this line.
        parent::initController($request, $response, $logger);

        // Preload any models, libraries, etc, here.
        // $this->session = service('session');
    }

    /**
     * Memastikan struktur tabel dan baris pengaturan_sistem lengkap (Auto-heal untuk VPS, di-cache agar cepat)
     */
    protected function ensurePengaturanSistemSchema($db = null)
    {
        static $checkedInReq = false;
        if ($checkedInReq) {
            return;
        }
        $checkedInReq = true;

        $cacheKey = 'schema_pengaturan_sistem_ready_v1';
        try {
            if (function_exists('cache') && cache($cacheKey) === true) {
                return;
            }

            $db = $db ?: \Config\Database::connect();
            $existingCols = $db->getFieldNames('pengaturan_sistem');
            $neededCols = [
                'slogan_aplikasi'        => "VARCHAR(100) NULL DEFAULT 'Sistem Analisa Kredit'",
                'alamat_lembaga'         => "VARCHAR(255) NULL DEFAULT 'Financial Center, Lantai 8, Jakarta Selatan'",
                'email_lembaga'          => "VARCHAR(100) NULL DEFAULT 'info@otwkredit.id'",
                'telepon_lembaga'        => "VARCHAR(50) NULL DEFAULT '(021) 5088-2900'",
                'nama_direktur'          => "VARCHAR(150) NULL DEFAULT 'Dr. H. Hendra Wijaya, S.E., M.M.'",
                'jabatan_direktur'       => "VARCHAR(100) NULL DEFAULT 'Direktur Utama / CEO'",
                'petugas_slik_aktif'     => "TINYINT(1) NULL DEFAULT 1",
                'ijin_pengusul_isi_slik' => "TINYINT(1) NULL DEFAULT 0",
                'prefix_nomor_aplikasi'  => "VARCHAR(20) NULL DEFAULT 'CAM'",
            ];

            foreach ($neededCols as $col => $colDef) {
                if (!in_array($col, $existingCols, true)) {
                    $db->query("ALTER TABLE `pengaturan_sistem` ADD COLUMN `{$col}` {$colDef}");
                }
            }

            // Pastikan baris pengaturan minimal 1 baris
            $firstRow = $db->table('pengaturan_sistem')->get()->getFirstRow('array');
            if (!$firstRow) {
                $db->table('pengaturan_sistem')->insert([
                    'id'                     => 1,
                    'nama_aplikasi'          => 'OTW Kredit',
                    'slogan_aplikasi'        => 'Sistem Analisa Kredit',
                    'nama_lembaga'           => 'PT Lembaga Pembiayaan',
                    'alamat_lembaga'         => 'Financial Center, Lantai 8, Jakarta Selatan',
                    'email_lembaga'          => 'info@otwkredit.id',
                    'telepon_lembaga'        => '(021) 5088-2900',
                    'petugas_slik_aktif'     => 1,
                    'ijin_pengusul_isi_slik' => 0,
                    'prefix_nomor_aplikasi'  => 'CAM',
                ]);
            }

            if (function_exists('cache')) {
                cache()->save($cacheKey, true, 3600);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Auto-heal pengaturan_sistem error: ' . $e->getMessage());
        }
    }

    /**
     * Memastikan kolom klasifikasi mutasi & rincian transaksi pada tabel kredit_rekening tersedia (Auto-heal, di-cache)
     */
    protected function ensureRekeningSchema($db = null)
    {
        static $checkedInReq = false;
        if ($checkedInReq) {
            return;
        }
        $checkedInReq = true;

        $cacheKey = 'schema_kredit_rekening_ready_v2';
        try {
            if (function_exists('cache') && cache($cacheKey) === true) {
                return;
            }

            $db = $db ?: \Config\Database::connect();
            if (!$db->tableExists('kredit_rekening')) {
                return;
            }

            $existingCols = $db->getFieldNames('kredit_rekening');
            $neededCols = [
                'file_rekening'     => "VARCHAR(255) NULL DEFAULT NULL",
                'saldo_akhir'       => "DECIMAL(18,2) NULL DEFAULT NULL",
                'pendapatan_diakui' => "DECIMAL(18,2) NULL DEFAULT NULL",
                'bukan_pendapatan'  => "DECIMAL(18,2) NULL DEFAULT 0",
                'perlu_verifikasi'  => "DECIMAL(18,2) NULL DEFAULT 0",
                'transaksi_json'    => "LONGTEXT NULL DEFAULT NULL",
            ];

            $added = false;
            foreach ($neededCols as $col => $colDef) {
                if (!in_array($col, $existingCols, true)) {
                    $db->query("ALTER TABLE `kredit_rekening` ADD COLUMN `{$col}` {$colDef}");
                    $added = true;
                }
            }
            if ($added) {
                $db->resetDataCache();
            }
            if (function_exists('cache')) {
                cache()->save($cacheKey, true, 3600);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Auto-heal kredit_rekening error: ' . $e->getMessage());
        }
    }

    /**
     * Memastikan kolom detail fasilitas pada tabel slik tersedia (Auto-heal, di-cache agar cepat)
     */
    protected function ensureSlikSchema($db = null)
    {
        static $checkedInReq = false;
        if ($checkedInReq) {
            return;
        }
        $checkedInReq = true;

        $cacheKey = 'schema_slik_ready_v2';
        try {
            if (function_exists('cache') && cache($cacheKey) === true) {
                return;
            }

            $db = $db ?: \Config\Database::connect();
            if (!$db->tableExists('slik')) {
                return;
            }

            $existingCols = $db->getFieldNames('slik');
            $neededCols = [
                'subjek_index'    => "INT NULL DEFAULT NULL",
                'jenis_fasilitas' => "VARCHAR(150) NULL DEFAULT 'Kredit Usaha'",
                'angsuran'        => "DECIMAL(15,2) NULL DEFAULT 0.00",
                'suku_bunga'      => "VARCHAR(50) NULL DEFAULT NULL",
                'jangka_waktu'    => "VARCHAR(50) NULL DEFAULT NULL",
                'tgl_akad'        => "VARCHAR(50) NULL DEFAULT NULL",
                'jatuh_tempo'     => "VARCHAR(50) NULL DEFAULT NULL",
                'tunggakan'       => "VARCHAR(50) NULL DEFAULT '0'",
                'tindak_lanjut'   => "TEXT NULL",
                'is_verified'     => "TINYINT(1) NOT NULL DEFAULT 0",
                'diinput_oleh'    => "VARCHAR(100) NULL DEFAULT NULL",
            ];

            $added = false;
            foreach ($neededCols as $col => $colDef) {
                if (!in_array($col, $existingCols, true)) {
                    $db->query("ALTER TABLE `slik` ADD COLUMN `{$col}` {$colDef}");
                    $added = true;
                }
            }

            if ($added) {
                $db->resetDataCache();
            }

            if (function_exists('cache')) {
                cache()->save($cacheKey, true, 3600);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Auto-heal slik error: ' . $e->getMessage());
        }
    }

    /**
     * Memastikan kolom rincian dinamis & pembelian aset pada tabel kredit_keuangan_dsc tersedia (Auto-heal, di-cache)
     */
    protected function ensureKeuanganSchema($db = null)
    {
        static $checkedInReq = false;
        if ($checkedInReq) {
            return;
        }
        $checkedInReq = true;

        $cacheKey = 'schema_kredit_keuangan_dsc_ready_v1';
        try {
            if (function_exists('cache') && cache($cacheKey) === true) {
                return;
            }

            $db = $db ?: \Config\Database::connect();
            if (!$db->tableExists('kredit_keuangan_dsc')) {
                return;
            }

            $existingCols = $db->getFieldNames('kredit_keuangan_dsc');
            $neededCols = [
                'detail_pendapatan_rk'     => "LONGTEXT NULL DEFAULT NULL",
                'detail_hpp_rk'            => "LONGTEXT NULL DEFAULT NULL",
                'total_aset_hpp_rk'        => "DECIMAL(20,2) NULL DEFAULT 0",
                'detail_beban_lainnya_rk'  => "LONGTEXT NULL DEFAULT NULL",
                'detail_harta_json'        => "LONGTEXT NULL DEFAULT NULL",
                'input_capex'              => "DECIMAL(20,2) NULL DEFAULT 0",
                'input_piutang_akhir'      => "DECIMAL(20,2) NULL DEFAULT NULL",
                'input_prive_dividen'      => "DECIMAL(20,2) NULL DEFAULT 0",
                'input_pembayaran_pokok'   => "DECIMAL(20,2) NULL DEFAULT 0",
                'input_beban_bunga'        => "DECIMAL(20,2) NULL DEFAULT 0",
                'neraca_utang_bank_panjang'=> "DECIMAL(20,2) NULL DEFAULT NULL",
            ];

            $added = false;
            foreach ($neededCols as $col => $colDef) {
                if (!in_array($col, $existingCols, true)) {
                    $db->query("ALTER TABLE `kredit_keuangan_dsc` ADD COLUMN `{$col}` {$colDef}");
                    $added = true;
                }
            }

            if ($added) {
                $db->resetDataCache();
            }

            if (function_exists('cache')) {
                cache()->save($cacheKey, true, 3600);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Auto-heal kredit_keuangan_dsc error: ' . $e->getMessage());
        }
    }
}
