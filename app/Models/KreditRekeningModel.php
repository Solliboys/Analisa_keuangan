<?php

namespace App\Models;

use CodeIgniter\Model;

class KreditRekeningModel extends Model
{
    protected $table            = 'kredit_rekening';
    protected $primaryKey       = 'rekening_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'kredit_id',
        'nama_bank',
        'periode',
        'nomor_rekening',
        'atas_nama',
        'saldo_awal',
        'total_mutasi_kredit',
        'total_mutasi_debit',
        'saldo_akhir',
        'jumlah_bulan',
        'rata_rata_kredit',
        'rata_rata_debit',
        'pendapatan_diakui',
        'bukan_pendapatan',
        'perlu_verifikasi',
        'transaksi_json',
        'file_rekening',
    ];

    protected $useTimestamps = false;

    /**
     * Deteksi apakah pengajuan Perorangan berstatus Karyawan / Fixed Income (bukan Wiraswasta/Pengusaha).
     */
    public static function isPeroranganKaryawan(array $kredit, array $usahaRows = []): bool
    {
        $pairs = [];
        if (!empty($usahaRows)) {
            foreach ($usahaRows as $u) {
                $pairs[] = [
                    strtolower(trim((string)($u['jenis_pekerjaan'] ?? ''))),
                    strtolower(trim((string)($u['status_pekerjaan'] ?? ''))),
                ];
            }
        } else {
            $pairs[] = [
                strtolower(trim((string)($kredit['jenis_pekerjaan'] ?? ''))),
                strtolower(trim((string)($kredit['status_pekerjaan'] ?? ''))),
            ];
        }

        $hasUsaha = false;
        $hasKaryawan = false;
        foreach ($pairs as [$jp, $sp]) {
            if ($jp === '' && $sp === '') continue;
            if (
                strpos($jp, 'usaha') !== false
                || strpos($jp, 'wiraswasta') !== false
                || strpos($jp, 'dagang') !== false
                || strpos($jp, 'freelance') !== false
                || strpos($jp, 'profesional') !== false
                || strpos($sp, 'pemilik') !== false
                || strpos($sp, 'owner') !== false
                || strpos($sp, 'freelance') !== false
            ) {
                $hasUsaha = true;
            }
            if (
                strpos($jp, 'karyawan') !== false
                || strpos($jp, 'pns') !== false
                || strpos($jp, 'asn') !== false
                || strpos($jp, 'bumn') !== false
                || strpos($sp, 'pegawai') !== false
                || strpos($sp, 'karyawan') !== false
            ) {
                $hasKaryawan = true;
            }
        }

        return $hasKaryawan && !$hasUsaha;
    }

    /**
     * Agregasi mutasi & klasifikasi pendapatan per nomor rekening unik (mencegah double-count 3 PDF bulanan).
     */
    public static function hitungAgregatRekening(array $rekeningList): array
    {
        $groups = [];
        $fallbackIdx = 0;

        foreach ($rekeningList as $r) {
            if (!is_array($r)) continue;
            $norekClean = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string)($r['nomor_rekening'] ?? ''))));
            $key = ($norekClean !== '') ? ('acc_' . $norekClean) : ('row_' . ($fallbackIdx++));

            $bulan      = max(1, (int)($r['jumlah_bulan'] ?? 6));
            $kredit     = (float)($r['total_mutasi_kredit'] ?? 0);
            $debit      = (float)($r['total_mutasi_debit'] ?? 0);
            $saldoAwal  = (float)($r['saldo_awal'] ?? 0);
            $saldoAkhir = isset($r['saldo_akhir']) && $r['saldo_akhir'] !== ''
                ? (float)$r['saldo_akhir']
                : ($saldoAwal + $kredit - $debit);
            $periode    = strtolower(trim((string)($r['periode'] ?? '')));

            $hasClassified = isset($r['pendapatan_diakui']) && $r['pendapatan_diakui'] !== '' && $r['pendapatan_diakui'] !== null;
            $pendDiakui    = $hasClassified ? (float)$r['pendapatan_diakui'] : null;
            $bukanPend     = (float)($r['bukan_pendapatan'] ?? 0);
            $perluVerif    = (float)($r['perlu_verifikasi'] ?? 0);
            $priveRowTotal = (float)($r['prive_tahunan'] ?? 0);
            $txList        = [];

            if (!empty($r['transaksi_json'])) {
                $decTx = is_string($r['transaksi_json']) ? json_decode($r['transaksi_json'], true) : $r['transaksi_json'];
                if (is_array($decTx)) {
                    $txList = $decTx;
                    $sumPriveTx = 0.0;
                    foreach ($txList as $tx) {
                        $rawDebit = $tx['debit'] ?? 0;
                        if (is_string($rawDebit)) {
                            $cleanD = preg_replace('/[^0-9.,-]/', '', trim($rawDebit));
                            if (preg_match('/[.,]\d{2}$/', $cleanD)) {
                                $cleanD = substr($cleanD, 0, -3);
                            }
                            $td = (float)str_replace(['.', ','], '', $cleanD);
                        } else {
                            $td = (float)$rawDebit;
                        }
                        if ($td <= 0) continue;
                        $catTx = strtolower(trim((string)($tx['kategori'] ?? '')));
                        $ketTx = (string)($tx['keterangan'] ?? '');
                        if ($catTx === 'prive' || preg_match('/\bpenarikan\s+prive\b|\bprive\b/i', $ketTx)) {
                            $sumPriveTx += $td;
                        }
                    }
                    if ($sumPriveTx > 0) {
                        $priveRowTotal = $sumPriveTx;
                    }
                    if ($pendDiakui === null) {
                        $sumP = 0.0;
                        $sumB = 0.0;
                        $sumV = 0.0;
                        $hasAnyCreditCat = false;
                        foreach ($txList as $tx) {
                            $tk = (float)($tx['kredit'] ?? 0);
                            if ($tk <= 0) continue;
                            $cat = strtolower(trim((string)($tx['kategori'] ?? '')));
                            if ($cat === 'pendapatan') {
                                $sumP += $tk;
                                $hasAnyCreditCat = true;
                            } elseif ($cat === 'bukan_pendapatan') {
                                $sumB += $tk;
                                $hasAnyCreditCat = true;
                            } elseif ($cat === 'perlu_verifikasi') {
                                $sumV += $tk;
                                $hasAnyCreditCat = true;
                            }
                        }
                        if ($hasAnyCreditCat) {
                            $hasClassified = true;
                            $pendDiakui = $sumP;
                            $bukanPend  = $sumB;
                            $perluVerif = $sumV;
                        }
                    }
                }
            }

            // Backward-compat untuk baris rekening lama yang belum punya klasifikasi sama sekali
            $pendEffective = $hasClassified ? (float)$pendDiakui : $kredit;

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'key'               => $key,
                    'nama_bank'         => (string)($r['nama_bank'] ?? ''),
                    'nomor_rekening'    => (string)($r['nomor_rekening'] ?? ''),
                    'atas_nama'         => (string)($r['atas_nama'] ?? ''),
                    'rows_count'        => 0,
                    'total_bulan'       => 0,
                    'total_kredit'      => 0.0,
                    'total_debit'       => 0.0,
                    'pendapatan_diakui' => 0.0,
                    'bukan_pendapatan'  => 0.0,
                    'perlu_verifikasi'  => 0.0,
                    'prive_tahunan'     => 0.0,
                    'has_classified'    => false,
                    'periodes'          => [],
                    'has_dup_periode'   => false,
                    'saldo_awal'        => $saldoAwal,
                    'saldo_akhir'       => $saldoAkhir,
                ];
            }

            if ($periode !== '' && $periode !== '-') {
                if (in_array($periode, $groups[$key]['periodes'], true)) {
                    $groups[$key]['has_dup_periode'] = true;
                } else {
                    $groups[$key]['periodes'][] = $periode;
                }
            }

            $groups[$key]['rows_count']++;
            $groups[$key]['total_bulan']       += $bulan;
            $groups[$key]['total_kredit']      += $kredit;
            $groups[$key]['total_debit']       += $debit;
            $groups[$key]['pendapatan_diakui'] += $pendEffective;
            $groups[$key]['bukan_pendapatan']  += $bukanPend;
            $groups[$key]['perlu_verifikasi']  += $perluVerif;
            $groups[$key]['prive_tahunan']     += $priveRowTotal;
            if ($hasClassified) {
                $groups[$key]['has_classified'] = true;
            }
        }

        $totAvgKreditKotor    = 0.0;
        $totAvgPendDiakui     = 0.0;
        $totAvgDebit          = 0.0;
        $totBukanPendapatan   = 0.0;
        $totPerluVerifikasi   = 0.0;
        $totPriveBulanan      = 0.0;
        $totPriveTahunan      = 0.0;
        $hasAnyClassified     = false;
        $hasMergedSameAccount = false;
        $hasDuplicatePeriod   = false;

        foreach ($groups as &$g) {
            $bln = max(1, (int)$g['total_bulan']);
            $g['avg_kredit_kotor']     = round($g['total_kredit'] / $bln);
            $g['avg_pendapatan_diakui'] = round($g['pendapatan_diakui'] / $bln);
            $g['avg_debit']            = round($g['total_debit'] / $bln);
            $g['prive_bulanan']        = round($g['prive_tahunan'] / $bln);
            $g['prive_tahunan']        = ($bln === 12) ? round($g['prive_tahunan']) : round($g['prive_bulanan'] * 12);

            $totAvgKreditKotor  += $g['avg_kredit_kotor'];
            $totAvgPendDiakui   += $g['avg_pendapatan_diakui'];
            $totAvgDebit        += $g['avg_debit'];
            $totBukanPendapatan += $g['bukan_pendapatan'];
            $totPerluVerifikasi += $g['perlu_verifikasi'];
            $totPriveBulanan    += $g['prive_bulanan'];
            $totPriveTahunan    += $g['prive_tahunan'];

            if ($g['has_classified']) $hasAnyClassified = true;
            if ($g['rows_count'] > 1) $hasMergedSameAccount = true;
            if ($g['has_dup_periode']) $hasDuplicatePeriod = true;
        }
        unset($g);

        return [
            'groups'                    => array_values($groups),
            'total_avg_kredit_kotor'    => $totAvgKreditKotor,
            'total_avg_pendapatan_diakui' => $totAvgPendDiakui,
            'total_avg_debit'           => $totAvgDebit,
            'total_bukan_pendapatan'    => $totBukanPendapatan,
            'total_perlu_verifikasi'    => $totPerluVerifikasi,
            'total_prive_bulanan'       => $totPriveBulanan,
            'total_prive_tahunan'       => $totPriveTahunan,
            'has_classified'            => $hasAnyClassified,
            'has_merged_same_account'   => $hasMergedSameAccount,
            'has_duplicate_period'      => $hasDuplicatePeriod,
        ];
    }
}
