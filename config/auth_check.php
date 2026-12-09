<?php
declare(strict_types=1);

require_once __DIR__ . '/koneksi.php';

// Pengaturan PHP Session yang aman dari Session Hijacking & Fixation
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $root = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $base = ($doc !== '' && str_starts_with($root, $doc))
            ? rtrim(substr($root, strlen($doc)), '/')
            : '';
    }
    return $base . '/' . ltrim($path, '/');
}

function e(?string $v): string
{
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(?string $token): bool
{
    return !empty($_SESSION['csrf']) && is_string($token) && hash_equals($_SESSION['csrf'], $token);
}

function session_fingerprint(): string
{
    return hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function current_user(): ?array
{
    if (empty($_SESSION['user'])) {
        return null;
    }

    // Validasi fingerprint browser untuk mencegah session hijacking
    $fp = $_SESSION['auth_fp'] ?? '';
    if ($fp !== '' && !hash_equals($fp, session_fingerprint())) {
        destroy_session();
        return null;
    }

    // Timeout sesi tidak aktif (2 jam)
    $now = time();
    if (!empty($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > 7200) {
        destroy_session();
        return null;
    }
    $_SESSION['last_activity'] = $now;

    // Regenerasi ID sesi berkala setiap 15 menit
    if (empty($_SESSION['regenerated_at']) || ($now - (int)$_SESSION['regenerated_at']) > 900) {
        session_regenerate_id(true);
        $_SESSION['regenerated_at'] = $now;
    }

    return $_SESSION['user'];
}

/**
 * Daftar 8 peran pengguna yang didukung sistem.
 */
function all_roles(): array
{
    return ['admin', 'guru', 'siswa', 'bk', 'kurikulum', 'kesiswaan', 'sarpras', 'kepsek'];
}

function role_label(string $role): string
{
    return match ($role) {
        'admin'     => 'Administrator',
        'guru'      => 'Guru',
        'siswa'     => 'Siswa',
        'bk'        => 'Guru BK',
        'kurikulum' => 'Waka Kurikulum',
        'kesiswaan' => 'Waka Kesiswaan',
        'sarpras'   => 'Waka Sarpras',
        'kepsek'    => 'Kepala Sekolah',
        default     => ucfirst($role),
    };
}

function role_home_url(string $role): string
{
    return match ($role) {
        'guru'            => 'guru/index.php',
        'siswa'           => 'siswa/index.php',
        'kurikulum'       => 'kurikulum/index.php',
        'kesiswaan', 'bk' => 'kesiswaan/index.php',
        'sarpras'         => 'sarpras/index.php',
        'kepsek'          => 'kepsek/index.php',
        default           => 'admin/index.php',
    };
}

/**
 * Normalisasi daftar role dari string comma-separated ("kurikulum,kepsek,admin") atau array.
 *
 * @param array<int,string>|string $roles
 * @return array<int,string>
 */
function normalize_roles(array|string $roles): array
{
    $list = is_string($roles) ? explode(',', $roles) : $roles;
    return array_values(array_filter(array_map(fn($r) => strtolower(trim((string)$r)), $list)));
}

function has_role(?array $user, array|string $roles): bool
{
    if (!$user || empty($user['role'])) {
        return false;
    }
    return in_array(strtolower((string)$user['role']), normalize_roles($roles), true);
}

function require_login(array|string|null $roles = null): array
{
    $u = current_user();
    if (!$u) {
        header('Location: ' . base_url('login.php'));
        exit;
    }
    if ($roles !== null) {
        $allowed = normalize_roles($roles);
        if (count($allowed) > 0 && !in_array(strtolower((string)$u['role']), $allowed, true)) {
            http_response_code(403);
            $target = role_home_url((string)$u['role']);
            $labels = implode(', ', array_map('role_label', $allowed));
            echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>Akses Ditolak</title>'
                . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
                . '<body class="bg-light"><div class="container py-5" style="max-width:520px">'
                . '<div class="card shadow-sm"><div class="card-body p-4 text-center">'
                . '<h4 class="text-danger mb-2">403 — Akses Ditolak</h4>'
                . '<p class="text-muted">Halaman ini hanya dapat diakses oleh role: <strong>' . e($labels) . '</strong>.</p>'
                . '<a href="' . e(base_url($target)) . '" class="btn btn-primary btn-sm">Kembali ke Dashboard</a>'
                . '</div></div></div></body></html>';
            exit;
        }
    }
    return $u;
}

/**
 * Filter multi-role untuk halaman HTML (contoh: require_roles('kurikulum,kepsek,admin')).
 */
function require_roles(array|string $roles): array
{
    return require_login($roles);
}

/**
 * Filter multi-role untuk endpoint API JSON (contoh: api_require_roles(['admin','kurikulum'])).
 */
function api_require_roles(array|string $roles): array
{
    $u = current_user();
    if (!$u) {
        json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
    }
    if (!has_role($u, $roles)) {
        json_response(['ok' => false, 'message' => 'Anda tidak memiliki hak akses untuk fitur ini.'], 403);
    }
    return $u;
}

function require_admin(): array
{
    return require_login('admin');
}

function require_guru(): array
{
    return require_login('guru');
}

function require_siswa(): array
{
    return require_login('siswa');
}

function json_response(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Middleware otomatis jika halaman memanggil `require_once '../config/auth_check.php'` dengan $requiredRole(s)
if (isset($requiredRoles) && (is_array($requiredRoles) || is_string($requiredRoles))) {
    $user = require_roles($requiredRoles);
} elseif (isset($requiredRole) && (is_array($requiredRole) || is_string($requiredRole))) {
    $user = require_login($requiredRole);
}
