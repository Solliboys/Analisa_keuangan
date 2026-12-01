<?php

if (!function_exists('getStatusPengajuanMeta')) {
    /**
     * Memetakan status_pengajuan (beserta fallback status_komite) menjadi metadata badge,
     * label tampilan, dan key filter/statistik yang seragam di seluruh dashboard dan daftar pengajuan.
     *
     * @param array|string|null $rowOrStatus
     * @return array{key: string, badge: string, dot: string, label: string}
     */
    function getStatusPengajuanMeta($rowOrStatus): array
    {
        if (is_array($rowOrStatus)) {
            $rawStatus = trim((string) ($rowOrStatus['status_pengajuan'] ?? ''));
            if ($rawStatus === '' && !empty($rowOrStatus['status_komite'])) {
                $rawStatus = trim((string) $rowOrStatus['status_komite']);
            }
        } else {
            $rawStatus = trim((string) $rowOrStatus);
        }

        if ($rawStatus === '') {
            $rawStatus = 'Draft';
        }

        $st = strtolower($rawStatus);

        if (strpos($st, 'bersyarat') !== false) {
            return [
                'key'   => 'bersyarat',
                'badge' => 'bg-amber-50 text-amber-800 border-amber-200',
                'dot'   => 'bg-amber-500',
                'label' => 'Bersyarat',
            ];
        }

        if ($st === 'disetujui' || strpos($st, 'setuju') !== false) {
            return [
                'key'   => 'disetujui',
                'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'dot'   => 'bg-emerald-600',
                'label' => 'Disetujui',
            ];
        }

        if ($st === 'ditolak' || strpos($st, 'tolak') !== false) {
            return [
                'key'   => 'ditolak',
                'badge' => 'bg-rose-50 text-rose-700 border-rose-200',
                'dot'   => 'bg-rose-600',
                'label' => 'Ditolak',
            ];
        }

        if ($st === 'revisi' || strpos($st, 'revisi') !== false) {
            return [
                'key'   => 'revisi',
                'badge' => 'bg-purple-50 text-purple-700 border-purple-200',
                'dot'   => 'bg-purple-600',
                'label' => 'Perlu Revisi',
            ];
        }

        if (strpos($st, 'ceo') !== false || strpos($st, 'direk') !== false || strpos($st, 'menunggu keputusan') !== false) {
            return [
                'key'   => 'menunggu_ceo',
                'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                'dot'   => 'bg-indigo-600',
                'label' => 'Menunggu CEO',
            ];
        }

        if ($st === 'diajukan' || strpos($st, 'tinjau') !== false || strpos($st, 'menunggu review') !== false || $st === 'pending') {
            return [
                'key'   => 'diajukan',
                'badge' => 'bg-blue-50 text-blue-700 border-blue-200',
                'dot'   => 'bg-blue-700',
                'label' => 'Diajukan',
            ];
        }

        return [
            'key'   => 'draft',
            'badge' => 'bg-slate-100 text-slate-600 border-slate-200',
            'dot'   => 'bg-slate-400',
            'label' => 'Draft',
        ];
    }
}

if (!function_exists('hitungStatistikStatusKredit')) {
    /**
     * Menghitung ringkasan jumlah pengajuan berdasarkan key status terpadu.
     *
     * @param array $rows
     * @return array{draft: int, menunggu: int, diajukan: int, menunggu_ceo: int, disetujui: int, bersyarat: int, ditolak: int, revisi: int}
     */
    function hitungStatistikStatusKredit(array $rows): array
    {
        $stats = [
            'draft'        => 0,
            'menunggu'     => 0,
            'diajukan'     => 0,
            'menunggu_ceo' => 0,
            'disetujui'    => 0,
            'bersyarat'    => 0,
            'ditolak'      => 0,
            'revisi'       => 0,
        ];

        foreach ($rows as $row) {
            $meta = getStatusPengajuanMeta($row);
            $key  = $meta['key'];
            if ($key === 'draft') {
                $stats['draft']++;
            } elseif ($key === 'diajukan') {
                $stats['diajukan']++;
                $stats['menunggu']++;
            } elseif ($key === 'menunggu_ceo') {
                $stats['menunggu_ceo']++;
                $stats['menunggu']++;
            } elseif ($key === 'disetujui') {
                $stats['disetujui']++;
            } elseif ($key === 'bersyarat') {
                $stats['bersyarat']++;
            } elseif ($key === 'ditolak') {
                $stats['ditolak']++;
            } elseif ($key === 'revisi') {
                $stats['revisi']++;
            }
        }

        return $stats;
    }
}

if (!function_exists('isPengajuanTerkunciUntukPengusul')) {
    /**
     * Mengembalikan true jika pengajuan sudah memiliki keputusan final CEO
     * "Disetujui" atau "Ditolak" sehingga Pengusul tidak bisa mengedit/menghapusnya lagi.
     * Status "Disetujui Bersyarat" / "Bersyarat" tetap diperbolehkan untuk diedit.
     *
     * @param array|string|null $rowOrStatus
     * @param string|null       $ceoDecision
     * @return bool
     */
    function isPengajuanTerkunciUntukPengusul($rowOrStatus, ?string $ceoDecision = null): bool
    {
        $ceoKey = ($ceoDecision !== null && trim($ceoDecision) !== '')
            ? getStatusPengajuanMeta($ceoDecision)['key']
            : null;

        if ($ceoKey !== null) {
            if ($ceoKey === 'bersyarat') {
                return false;
            }
            if (in_array($ceoKey, ['disetujui', 'ditolak'], true)) {
                return true;
            }
        }

        $meta = getStatusPengajuanMeta($rowOrStatus);
        return in_array($meta['key'], ['disetujui', 'ditolak'], true);
    }
}

if (!function_exists('isCeoOrDirekturJabatan')) {
    /**
     * Mengembalikan true jika jabatan merupakan CEO / Direktur / Direksi.
     */
    function isCeoOrDirekturJabatan(?string $jabatan): bool
    {
        $role = strtolower(trim((string) $jabatan));
        return $role !== '' && (strpos($role, 'ceo') !== false || strpos($role, 'direk') !== false);
    }
}
