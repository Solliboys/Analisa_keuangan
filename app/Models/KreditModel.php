<?php

namespace App\Models;

use CodeIgniter\Model;

class KreditModel extends Model
{
    protected $table            = 'kredit';
    protected $primaryKey       = 'kredit_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'nomor_aplikasi',
        'tanggal_permohonan',
        'nama_pengusul',
        'tipe_aplikasi',
        'jenis_debitur',
        'nama_debitur',
        'plafon_pengajuan',
        'tenor_bulan',
        'jenis_jaminan',
        'tujuan_pembiayaan',
        'skema_pembayaran',
        'perhitungan_bunga',
        'bunga_per_bulan',
        'bunga_per_tahun',
        'alamat_ktp',
        'alamat_domisili',
        'kepemilikan_domisili',
        'jenis_usaha',
        'bidang_usaha',
        'nomor_hp',
        'nomor_emergency',
        'nama_kontak_darurat',
        'hubungan_kontak_darurat',
        'npwp_pribadi',
        'nama_ibu_kandung',
        'tempat_tanggal_lahir',
        'tempat_lahir',
        'tanggal_lahir',
        'akta_pendirian',
        'akta_perubahan',
        'sk_pendirian',
        'sk_perubahan',
        'nama_usaha',
        'jabatan',
        'status_pekerjaan',
        'lama_usaha',
        'alamat_usaha',
        'npwp_usaha',
        'nomor_induk_berusaha_nib',
        'daftar_karyawan',
        'sumber_pembayaran',
        'ringkasan_slik',
        'daftar_permohonan_slik',
        'metode_slik',
        'berkas_slik_pdf',
        'berkas_slik_txt',
        'kesimpulan_kolektibilitas',
        'slik_permohonan_nama',
        'slik_permohonan_nik',
        'slik_permohonan_hubungan',
        'slik_ktp_file',
        'slik_surat_kuasa_file',
        'status_slik',
        'hasil_slik',
        'slik_verified_at',
        'slik_verified_by',
        'status_pengajuan',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    /**
     * Ambil status keputusan final CEO / Direktur terakhir dari tabel komite.
     */
    public function getKeputusanCeoTerakhir(int $kreditId): ?string
    {
        if ($kreditId <= 0 || !$this->db->tableExists('komite')) {
            return null;
        }

        $komiteModel = new KomiteModel($this->db);
        $ceoKm = $komiteModel
            ->where('kredit_id', $kreditId)
            ->groupStart()
                ->where('role_approver', 'Direktur Utama / CEO')
                ->orLike('role_approver', 'CEO')
                ->orLike('role_approver', 'Direktur')
            ->groupEnd()
            ->orderBy('komite_id', 'DESC')
            ->first();

        return !empty($ceoKm['status_approval']) ? (string) $ceoKm['status_approval'] : null;
    }

    /**
     * Cek apakah berkas terkunci (Disetujui / Ditolak) untuk dihapus oleh jabatan tertentu.
     * Berkas berstatus Disetujui atau Ditolak hanya dapat dihapus oleh akun CEO / Direktur.
     */
    public function cekKunciHapusBerkas(array $kredit, ?string $jabatan): ?string
    {
        helper('status');

        if (isCeoOrDirekturJabatan($jabatan)) {
            return null;
        }

        $ceoDecision = $this->getKeputusanCeoTerakhir((int) ($kredit['kredit_id'] ?? 0));
        if (!isPengajuanTerkunciUntukPengusul($kredit, $ceoDecision)) {
            return null;
        }

        $meta = getStatusPengajuanMeta($ceoDecision ?: $kredit);
        return 'Pengajuan berstatus ' . $meta['label'] . ' sudah terkunci. Penghapusan berkas final hanya dapat dilakukan melalui akun CEO / Direktur.';
    }

    /**
     * Soft-delete pengajuan kredit beserta seluruh relasi SLIK, agunan, dan komite
     * dalam satu transaksi agar data terkait tidak tertinggal aktif saat dihapus.
     */
    public function hapusDenganRelasi(int $kreditId): bool
    {
        if ($kreditId <= 0) {
            return false;
        }

        $this->db->transBegin();
        try {
            $childModels = [
                SlikModel::class,
                AgunanModel::class,
                KomiteModel::class,
            ];

            foreach ($childModels as $modelClass) {
                $child = new $modelClass($this->db);
                if ($this->db->tableExists($child->getTable())) {
                    $child->where('kredit_id', $kreditId)->delete();
                }
            }

            $this->delete($kreditId);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return false;
            }

            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'KreditModel::hapusDenganRelasi error: ' . $e->getMessage());
            return false;
        }
    }
}
