<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingReferensiModel extends Model
{
    protected $table            = 'setting_referensi';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'jenis_referensi',
        'keterangan_referensi',
        'tipe_referensi',
        'color_referensi',
        'urutan',
        'is_active',
        'is_locked',
        'created_at',
        'updated_at'
    ];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validation
    protected $validationRules      = [
        'jenis_referensi'      => 'required|min_length[2]|max_length[50]',
        'keterangan_referensi' => 'required|min_length[1]|max_length[255]',
    ];
    protected $validationMessages   = [];
    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    /**
     * Ambil daftar unik jenis referensi yang ada
     */
    public function getDistinctJenis()
    {
        return $this->select('jenis_referensi')
                    ->distinct()
                    ->orderBy('jenis_referensi', 'ASC')
                    ->findAll();
    }

    /**
     * Ambil referensi berdasarkan jenis
     */
    public function getByJenis($jenis, $onlyActive = true)
    {
        $builder = $this->where('jenis_referensi', $jenis);
        if ($onlyActive) {
            $builder->where('is_active', 1);
        }
        return $builder->orderBy('urutan', 'ASC')
                       ->orderBy('id', 'ASC')
                       ->findAll();
    }

    /**
     * Susun daftar opsi Bentuk Badan Usaha (bu_bentuk) terstandar untuk form Pengusul.
     */
    public static function getBentukBadanUsahaOptions(?array $referensi = null): array
    {
        if ($referensi === null) {
            $rows = (new self())->getByJenis('bu_bentuk', true);
        } else {
            $rows = array_values(array_filter($referensi, static function ($r) {
                return ($r['jenis_referensi'] ?? '') === 'bu_bentuk'
                    && (int)($r['is_active'] ?? 1) === 1;
            }));
            usort($rows, static function ($a, $b) {
                $ua = (int)($a['urutan'] ?? 0);
                $ub = (int)($b['urutan'] ?? 0);
                if ($ua !== $ub) {
                    return $ua <=> $ub;
                }
                return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
            });
        }

        if (empty($rows)) {
            $rows = [
                ['keterangan_referensi' => 'PT (Perseroan Terbatas)', 'tipe_referensi' => 'pt'],
                ['keterangan_referensi' => 'CV (Persekutuan Komanditer)', 'tipe_referensi' => 'cv'],
                ['keterangan_referensi' => 'Koperasi', 'tipe_referensi' => 'koperasi'],
                ['keterangan_referensi' => 'Yayasan', 'tipe_referensi' => 'yayasan'],
                ['keterangan_referensi' => 'Firma', 'tipe_referensi' => 'firma'],
                ['keterangan_referensi' => 'Badan Usaha Lainnya', 'tipe_referensi' => 'lainnya'],
            ];
        }

        $options = [];
        $usedValues = [];
        foreach ($rows as $row) {
            $label = trim((string)($row['keterangan_referensi'] ?? ''));
            if ($label === '') {
                continue;
            }
            $tipe = trim((string)($row['tipe_referensi'] ?? ''));
            $tipeLow = strtolower($tipe);

            if ($tipeLow === 'lainnya') {
                $value = (stripos($label, 'badan') !== false)
                    ? $label
                    : 'Badan Usaha (' . $label . ')';
            } elseif ($tipe !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $tipe)) {
                $kode = (strlen($tipe) <= 4 && ctype_alpha($tipe))
                    ? strtoupper($tipe)
                    : ucwords(str_replace(['_', '-'], ' ', $tipeLow));
                $candidate = 'Badan Usaha (' . $kode . ')';
                // Jika label diubah total dari tipe_referensi lama atau terjadi duplikasi value, pakai label baru
                $matchesTipeWord = (stripos($label, str_replace(['_', '-'], ' ', $tipeLow)) !== false);
                if (($matchesTipeWord || in_array($tipeLow, ['pt', 'cv', 'ud', 'pd', 'fa'], true)) && !isset($usedValues[strtolower($candidate)])) {
                    $value = $candidate;
                } else {
                    $value = (stripos($label, 'badan') !== false) ? $label : ('Badan Usaha (' . $label . ')');
                }
            } else {
                $value = (stripos($label, 'badan') !== false) ? $label : ('Badan Usaha (' . $label . ')');
            }

            if (mb_strlen($value) > 50) {
                $value = rtrim(mb_substr($value, 0, 49));
                if (substr_count($value, '(') > substr_count($value, ')')) {
                    $value .= ')';
                }
            }
            $usedValues[strtolower($value)] = true;

            $options[] = [
                'value' => $value,
                'label' => $label,
                'tipe'  => $tipeLow,
            ];
        }

        return $options;
    }

    /**
     * Tentukan indeks opsi bu_bentuk yang terpilih untuk nilai jenis_debitur tersimpan.
     */
    public static function resolveSelectedBentukIndex(string $rawJenisDebitur, array $options): int
    {
        if (empty($options)) {
            return -1;
        }
        $needle = trim($rawJenisDebitur);
        if ($needle === '') {
            return 0;
        }

        foreach ($options as $idx => $opt) {
            if (strcasecmp($needle, $opt['value']) === 0 || strcasecmp($needle, $opt['label']) === 0) {
                return $idx;
            }
        }

        foreach ($options as $idx => $opt) {
            $tipe = trim((string)($opt['tipe'] ?? ''));
            if ($tipe !== '' && $tipe !== 'lainnya') {
                $token = preg_quote(str_replace(['_', '-'], ' ', $tipe), '/');
                if (preg_match('/\b' . $token . '\b/i', $needle)) {
                    return $idx;
                }
            }
        }

        foreach ($options as $idx => $opt) {
            if (($opt['tipe'] ?? '') === 'lainnya') {
                return $idx;
            }
        }

        return 0;
    }

    /**
     * Format ringkasan label bentuk badan usaha untuk tampilan info / modal Pengusul.
     */
    public static function formatBentukBadanUsahaSummary(array $options, int $limit = 4, string $separator = ' / ', string $fallback = 'PT / CV / Koperasi / Firma'): string
    {
        if (empty($options)) {
            return $fallback;
        }
        $labels = [];
        foreach ($options as $opt) {
            $lbl = trim((string)($opt['label'] ?? ''));
            if ($lbl !== '' && ($opt['tipe'] ?? '') !== 'lainnya') {
                $labels[] = $lbl;
            }
            if (count($labels) >= $limit) {
                break;
            }
        }
        if (empty($labels)) {
            foreach (array_slice($options, 0, $limit) as $opt) {
                $lbl = trim((string)($opt['label'] ?? ''));
                if ($lbl !== '') {
                    $labels[] = $lbl;
                }
            }
        }
        return !empty($labels) ? implode($separator, $labels) : $fallback;
    }
}
