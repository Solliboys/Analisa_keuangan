<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * AuthFilter — Guard akses berbasis sesi & peran (role).
 *
 * Cara pakai di Routes.php:
 *   $routes->group('pengajuan', ['filter' => 'auth'], ...);
 *   $routes->group('reviewer',  ['filter' => 'auth:reviewer,superadmin,ceo'], ...);
 *   $routes->group('slik',      ['filter' => 'auth:petugas_slik,superadmin'], ...);
 *   $routes->group('superadmin',['filter' => 'auth:superadmin'], ...);
 *
 * Parameter (opsional, dipisah koma): daftar jabatan yang boleh akses.
 * Tanpa parameter = hanya wajib login (semua role boleh).
 */
class AuthFilter implements FilterInterface
{
    /**
     * Mapping alias jabatan agar toleran terhadap variasi penulisan.
     * Kunci = alias canonical, nilai = kata kunci yang di-match via strpos.
     */
    private array $roleAliases = [
        'superadmin'    => ['superadmin'],
        'pengusul'      => ['pengusul'],
        'reviewer'      => ['reviewer', 'review'],
        'ceo'           => ['ceo', 'direk'],
        'petugas_slik'  => ['petugas_slik', 'petugas slik', 'slik'],
    ];

    public function before(RequestInterface $request, $arguments = null)
    {
        $isAjax = $request->isAJAX()
            || str_contains((string)($request->getHeaderLine('Accept') ?? ''), 'application/json')
            || str_contains((string)($request->getHeaderLine('Content-Type') ?? ''), 'application/json');

        // 1. Cek apakah sudah login
        if (!session()->get('logged_in')) {
            if ($isAjax) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'status'       => false,
                        'session_error' => true,
                        'message'      => 'Sesi login telah berakhir. Silakan login ulang.',
                    ]);
            }
            session()->setFlashdata('error', 'Silakan login terlebih dahulu.');
            return redirect()->to('/auth');
        }

        // 2. Jika ada argumen role, cek jabatan user saat ini
        if (!empty($arguments)) {
            $jabatan     = strtolower((string)(session()->get('jabatan') ?? ''));
            $allowedRoles = is_array($arguments) ? $arguments : explode(',', (string)$arguments);
            $allowedRoles = array_map('trim', $allowedRoles);

            $hasAccess = false;
            foreach ($allowedRoles as $allowed) {
                $keywords = $this->roleAliases[$allowed] ?? [$allowed];
                foreach ($keywords as $kw) {
                    if (strpos($jabatan, $kw) !== false) {
                        $hasAccess = true;
                        break 2;
                    }
                }
            }

            if (!$hasAccess) {
                if ($isAjax) {
                    return service('response')
                        ->setStatusCode(403)
                        ->setJSON([
                            'status'        => false,
                            'session_error' => true,
                            'message'       => 'Akses ditolak. Role Anda tidak memiliki izin untuk fungsi ini.',
                            'role'          => $jabatan,
                        ]);
                }
                session()->setFlashdata('error', '⛔ Akses ditolak. Halaman ini bukan untuk role Anda (' . session()->get('jabatan') . ').');
                return redirect()->to('/dashboard');
            }
        }

        return null; // lanjut ke controller
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak perlu tindakan setelah response
    }
}
