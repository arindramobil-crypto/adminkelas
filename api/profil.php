<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = current_user();
if (!$user) {
    json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
}

$pdo    = db();
$userId = (int)$user['id'];
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if (is_array($raw)) {
        if ($action === '') {
            $action = (string)($raw['action'] ?? '');
        }
        $_POST = array_merge($_POST, $raw);
    }
}

function save_profile_photo(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'message' => 'Gagal mengunggah foto profil.'], 422);
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        json_response(['ok' => false, 'message' => 'Ukuran foto profil maksimal 3 MB.'], 422);
    }
    $finfo  = new finfo(FILEINFO_MIME_TYPE);
    $mime   = $finfo->file($file['tmp_name']);
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        json_response(['ok' => false, 'message' => 'Format foto profil harus JPG, PNG, atau WEBP.'], 422);
    }
    $dir = __DIR__ . '/../uploads/profil';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = 'user_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        json_response(['ok' => false, 'message' => 'Tidak dapat menyimpan foto profil di server.'], 500);
    }
    return $name;
}

try {
    if ($action === 'get') {
        $st = $pdo->prepare('SELECT id, nama_lengkap, nip_nis, username, role, siswa_id, foto, created_at FROM users WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            json_response(['ok' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        $siswa = null;
        if ($row['role'] === 'siswa' && !empty($row['siswa_id'])) {
            $stS = $pdo->prepare(
                'SELECT s.id, s.nis, s.nama_siswa, s.jenis_kelamin, s.no_wa_ortu, s.is_pengurus_kelas, k.nama_kelas
                 FROM siswa s
                 LEFT JOIN kelas k ON k.id = s.kelas_id
                 WHERE s.id = ? LIMIT 1'
            );
            $stS->execute([(int)$row['siswa_id']]);
            $siswa = $stS->fetch() ?: null;
        }

        json_response([
            'ok'         => true,
            'data'       => $row,
            'role_label' => role_label((string)$row['role']),
            'siswa'      => $siswa,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'update_profile') {
        $nama     = trim((string)($_POST['nama_lengkap'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $nipNis   = trim((string)($_POST['nip_nis'] ?? ''));
        $noWaOrtu = trim((string)($_POST['no_wa_ortu'] ?? ''));

        if ($nama === '' || mb_strlen($nama) > 100) {
            json_response(['ok' => false, 'message' => 'Nama lengkap wajib diisi (maks 100 karakter).'], 422);
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            json_response(['ok' => false, 'message' => 'Username harus 3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).'], 422);
        }
        if ($nipNis !== '' && mb_strlen($nipNis) > 30) {
            json_response(['ok' => false, 'message' => 'NIP/NIS maksimal 30 karakter.'], 422);
        }

        // Ambil data lama
        $stOld = $pdo->prepare('SELECT id, role, siswa_id, foto FROM users WHERE id = ? LIMIT 1');
        $stOld->execute([$userId]);
        $old = $stOld->fetch();
        if (!$old) {
            json_response(['ok' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        // Cek duplikat username
        $stDupU = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
        $stDupU->execute([$username, $userId]);
        if ($stDupU->fetchColumn()) {
            json_response(['ok' => false, 'message' => 'Username sudah digunakan oleh akun lain.'], 409);
        }

        // Cek duplikat nip_nis jika diisi
        $nipVal = $nipNis !== '' ? $nipNis : null;
        if ($nipVal !== null) {
            $stDupN = $pdo->prepare('SELECT id FROM users WHERE nip_nis = ? AND id != ? LIMIT 1');
            $stDupN->execute([$nipVal, $userId]);
            if ($stDupN->fetchColumn()) {
                json_response(['ok' => false, 'message' => 'NIP/NIS sudah terdaftar pada akun lain.'], 409);
            }
        }

        $newFoto = null;
        if (!empty($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
            $newFoto = save_profile_photo($_FILES['foto']);
        }
        $fotoSave = $newFoto ?? ($old['foto'] ?: null);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE users SET nama_lengkap = ?, username = ?, nip_nis = ?, foto = ? WHERE id = ?'
            )->execute([$nama, $username, $nipVal, $fotoSave, $userId]);

            // Jika role siswa & terhubung ke tabel siswa, izinkan update no_wa_ortu
            if ($old['role'] === 'siswa' && !empty($old['siswa_id']) && array_key_exists('no_wa_ortu', $_POST)) {
                $waClean = $noWaOrtu !== '' ? mb_substr($noWaOrtu, 0, 20) : null;
                $pdo->prepare('UPDATE siswa SET no_wa_ortu = ? WHERE id = ?')->execute([$waClean, (int)$old['siswa_id']]);
            }

            $pdo->commit();
        } catch (Throwable $t) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newFoto !== null) {
                @unlink(__DIR__ . '/../uploads/profil/' . $newFoto);
            }
            throw $t;
        }

        // Hapus foto lama jika berhasil ganti foto baru
        if ($newFoto !== null && !empty($old['foto'])) {
            $oldPath = __DIR__ . '/../uploads/profil/' . basename((string)$old['foto']);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        // Sinkronisasi session agar topbar & sidebar langsung ter-update
        $_SESSION['user']['nama_lengkap'] = $nama;
        $_SESSION['user']['username']     = $username;
        $_SESSION['user']['nip_nis']      = $nipVal;
        $_SESSION['user']['foto']         = $fotoSave;

        json_response([
            'ok'      => true,
            'foto'    => $fotoSave,
            'message' => 'Data profil berhasil diperbarui.',
        ]);
    }

    if ($action === 'change_password') {
        $oldPass = (string)($_POST['password_lama'] ?? '');
        $newPass = (string)($_POST['password_baru'] ?? '');
        $confirm = (string)($_POST['password_konfirmasi'] ?? '');

        if ($oldPass === '' || $newPass === '' || $confirm === '') {
            json_response(['ok' => false, 'message' => 'Semua kolom password wajib diisi.'], 422);
        }
        if (mb_strlen($newPass) < 6) {
            json_response(['ok' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
        }
        if ($newPass !== $confirm) {
            json_response(['ok' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
        }
        if ($oldPass === $newPass) {
            json_response(['ok' => false, 'message' => 'Password baru harus berbeda dari password saat ini.'], 422);
        }

        $st = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $hash = (string)$st->fetchColumn();

        if ($hash === '' || !password_verify($oldPass, $hash)) {
            json_response(['ok' => false, 'message' => 'Password saat ini salah.'], 422);
        }

        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $userId]);
        session_regenerate_id(true);

        json_response(['ok' => true, 'message' => 'Password berhasil diperbarui.']);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Terjadi kesalahan server.'], 500);
}
