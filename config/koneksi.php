<?php
declare(strict_types=1);

// Pengaturan zona waktu default Indonesia (WIB)
date_default_timezone_set('Asia/Jakarta');

// Kredensial database (ubah sesuai akun cPanel saat deploy)
if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', 3306);
if (!defined('DB_NAME')) define('DB_NAME', 'admin_kelas');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');

// true = tampilkan petunjuk error koneksi; set false di server produksi
if (!defined('APP_DEBUG')) define('APP_DEBUG', true);

if (!function_exists('db_fail')) {
    function db_fail(PDOException $ex): never
    {
        error_log('DB connection failed: ' . $ex->getMessage());

        $msg = $ex->getMessage();
        if (str_contains($msg, '[2002]') || str_contains($msg, '[2006]')) {
            $hint = 'Server MySQL tidak berjalan atau port salah. Pastikan MySQL aktif dan DB_PORT di config/koneksi.php sesuai.';
        } elseif (str_contains($msg, '[1045]')) {
            $hint = 'Username atau password database salah. Periksa DB_USER dan DB_PASS di config/koneksi.php.';
        } elseif (str_contains($msg, '[1049]')) {
            $hint = 'Database "' . DB_NAME . '" belum tersedia. Impor database.sql terlebih dahulu.';
        } else {
            $hint = 'Terjadi kesalahan koneksi database. Periksa log error server.';
        }

        http_response_code(503);

        $isJson = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'      => false,
                'message' => 'Database tidak dapat diakses.' . (APP_DEBUG ? ' ' . $hint : ''),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $detail = APP_DEBUG
            ? '<div class="alert alert-warning mb-0"><strong>Petunjuk:</strong> '
                . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '</div>'
            : '<p class="text-muted mb-0">Silakan hubungi administrator sekolah.</p>';

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Database Tidak Tersedia</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light"><div class="container py-5" style="max-width:600px">'
            . '<div class="card shadow-sm"><div class="card-body p-4">'
            . '<h4 class="text-danger">Database tidak dapat diakses</h4>'
            . '<p>Aplikasi tidak dapat terhubung ke database saat ini.</p>' . $detail
            . '</div></div></div></body></html>';
        exit;
    }
}

if (!function_exists('db')) {
    function db(): PDO
    {
        static $pdo = null;
        if ($pdo === null) {
            try {
                $pdo = new PDO(
                    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ]
                );
            } catch (PDOException $ex) {
                db_fail($ex);
            }
        }
        return $pdo;
    }
}

// Variabel $pdo tersedia langsung bagi file yang hanya meng-include koneksi.php
$pdo = db();
