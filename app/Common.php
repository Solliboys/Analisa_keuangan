<?php

/**
 * The goal of this file is to allow developers a location
 * where they can overwrite core procedural functions and
 * replace them with their own. This file is loaded during
 * the bootstrap process and is called during the framework's
 * execution.
 *
 * This can be looked at as a `master helper` file that is
 * loaded early on, and may also contain additional functions
 * that you'd like to use throughout your entire application
 *
 * @see: https://codeigniter.com/user_guide/extending/common.html
 */

if (!function_exists('avatar_data_uri')) {
    /**
     * Buat avatar SVG lokal (data URI) dari inisial nama agar tidak bergantung CDN eksternal.
     */
    function avatar_data_uri(?string $name, string $bgHex = '#2563eb'): string
    {
        $clean = trim((string) $name);
        $parts = $clean !== '' ? (preg_split('/\s+/u', $clean) ?: []) : [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($part, 0, 1));
        }
        if ($initials === '') {
            $initials = 'US';
        }

        $bg = ltrim(trim($bgHex), '#');
        if (!preg_match('/^[0-9a-fA-F]{3,8}$/', $bg)) {
            $bg = '2563eb';
        }

        $safeInitials = htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">'
            . '<rect width="128" height="128" fill="#' . $bg . '"/>'
            . '<text x="50%" y="53%" dominant-baseline="middle" text-anchor="middle" '
            . 'fill="#ffffff" font-family="Plus Jakarta Sans, Arial, sans-serif" '
            . 'font-size="48" font-weight="700">' . $safeInitials . '</text>'
            . '</svg>';

        return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }
}

if (!function_exists('asset_versioned_url')) {
    /**
     * Hasilkan URL aset lokal dengan query versi (mtime-filesize) agar cache CDN/proxy
     * tidak pernah terjebak pada berkas kosong (0 byte) atau versi lama setelah deploy.
     */
    function asset_versioned_url(string $relativePath, bool $pathOnly = false): string
    {
        $clean = ltrim($relativePath, '/');
        $mtime = 1;
        $size  = 0;

        if (defined('FCPATH')) {
            $fullPath = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $clean);
            if (is_file($fullPath)) {
                $mtime = @filemtime($fullPath) ?: 1;
                $size  = (int) (@filesize($fullPath) ?: 0);
            }
        }

        $versioned = $clean . '?v=' . $mtime . '-' . $size;

        if ($pathOnly) {
            $basePath = function_exists('base_url')
                ? rtrim((string) (parse_url(base_url(), PHP_URL_PATH) ?: ''), '/')
                : '';
            return $basePath . '/' . $versioned;
        }

        return function_exists('base_url') ? base_url($versioned) : ('/' . $versioned);
    }
}
