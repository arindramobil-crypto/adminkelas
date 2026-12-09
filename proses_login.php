<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('login.php'));
    exit;
}

$now = time();
$_SESSION['login_fail'] = $_SESSION['login_fail'] ?? ['n' => 0, 't' => $now];

if ($_SESSION['login_fail']['n'] >= 5 && ($now - $_SESSION['login_fail']['t']) < 300) {
    set_flash('danger', 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam 5 menit.');
    header('Location: ' . base_url('login.php'));
    exit;
}

if (!csrf_check($_POST['csrf'] ?? null)) {
    set_flash('warning', 'Sesi formulir tidak valid. Silakan muat ulang dan coba lagi.');
    header('Location: ' . base_url('login.php'));
    exit;
}

$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    set_flash('danger', 'Username dan password wajib diisi.');
    header('Location: ' . base_url('login.php'));
    exit;
}

$st = db()->prepare('SELECT id, nama_lengkap, nip_nis, username, password, role, siswa_id, foto FROM users WHERE username = ? LIMIT 1');
$st->execute([$username]);
$row = $st->fetch();

if ($row && password_verify($password, $row['password'])) {
    // Regenerasi session ID untuk mencegah session fixation & hijacking
    session_regenerate_id(true);
    unset($row['password']);

    $_SESSION['user']           = $row;
    $_SESSION['auth_fp']        = session_fingerprint();
    $_SESSION['last_activity']  = $now;
    $_SESSION['regenerated_at'] = $now;
    $_SESSION['csrf']           = bin2hex(random_bytes(32));
    unset($_SESSION['login_fail']);

    $dest = role_home_url((string)$row['role']);
    header('Location: ' . base_url($dest));
    exit;
}

if (($now - $_SESSION['login_fail']['t']) >= 300) {
    $_SESSION['login_fail'] = ['n' => 0, 't' => $now];
}
$_SESSION['login_fail']['n']++;
$_SESSION['login_fail']['t'] = $now;

set_flash('danger', 'Username atau password salah.');
header('Location: ' . base_url('login.php'));
exit;
