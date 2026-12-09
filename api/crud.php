<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if (!$user) {
    json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
}

$entities = require __DIR__ . '/../includes/entities.php';
$in = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (json_decode(file_get_contents('php://input'), true) ?: [])
    : $_GET;

$entKey = (string)($in['e'] ?? '');
$ent = $entities[$entKey] ?? null;
if (!$ent) {
    json_response(['ok' => false, 'message' => 'Entitas tidak dikenal.'], 400);
}

// Hak akses multi-role per entitas master data
$entityRoleMap = [
    'guru'  => ['admin'],
    'kelas' => ['admin', 'kurikulum'],
    'mapel' => ['admin', 'kurikulum'],
    'siswa' => ['admin', 'kurikulum', 'kesiswaan'],
];
if (!has_role($user, $entityRoleMap[$entKey] ?? ['admin'])) {
    json_response(['ok' => false, 'message' => 'Tidak diizinkan mengakses entitas ini.'], 403);
}
$action = $in['action'] ?? '';
$pdo = db();
$table = $ent['table'];

try {
    if ($action === 'list') {
        if ($table === 'siswa' && !empty($in['kelas_id'])) {
            $st = $pdo->prepare(
                "SELECT s.id, s.nis, s.nama_siswa, s.jenis_kelamin, s.kelas_id, s.no_wa_ortu, s.is_pengurus_kelas, s.status_aktif,
                        k.nama_kelas, IF(s.status_aktif=1,'Aktif','Nonaktif') AS status,
                        u.id AS user_id, u.username AS akun_username
                 FROM siswa s
                 LEFT JOIN kelas k ON k.id = s.kelas_id
                 LEFT JOIN users u ON u.siswa_id = s.id AND u.role = 'siswa'
                 WHERE s.kelas_id = ?
                 ORDER BY s.nama_siswa"
            );
            $st->execute([(int)$in['kelas_id']]);
            json_response(['ok' => true, 'data' => $st->fetchAll()]);
        }
        json_response(['ok' => true, 'data' => $pdo->query($ent['list'])->fetchAll()]);
    }

    if ($action === 'meta') {
        $opts = [];
        foreach ($ent['fields'] as $name => $f) {
            if ($f['type'] === 'select') {
                $opts[$name] = $pdo->query($f['source'])->fetchAll();
            }
        }
        json_response(['ok' => true, 'options' => $opts]);
    }

    if ($action === 'get') {
        $cols = array_filter(array_keys($ent['fields']), fn($c) => $ent['fields'][$c]['type'] !== 'password');
        $st = $pdo->prepare('SELECT `' . implode('`,`', $cols) . "` FROM `$table` WHERE id = ?");
        $st->execute([(int)($in['id'] ?? 0)]);
        $row = $st->fetch();
        json_response($row ? ['ok' => true, 'data' => $row] : ['ok' => false, 'message' => 'Data tidak ditemukan.'], $row ? 200 : 404);
    }

    // Aksi tulis: wajib POST + CSRF
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'reset_password' && $table === 'users') {
        $id = (int)($in['id'] ?? 0);
        $pw = trim((string)($in['password'] ?? ''));
        if ($id <= 0) {
            json_response(['ok' => false, 'message' => 'Pengguna tidak valid.'], 422);
        }
        if (strlen($pw) < 6) {
            json_response(['ok' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
        }
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        json_response(['ok' => true, 'message' => 'Password berhasil direset.']);
    }

    if ($action === 'delete') {
        $id = (int)($in['id'] ?? 0);
        if ($table === 'users' && $id === (int)$user['id']) {
            json_response(['ok' => false, 'message' => 'Tidak dapat menghapus akun sendiri.'], 422);
        }
        $pdo->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$id]);
        json_response(['ok' => true]);
    }

    if ($action === 'save') {
        $id = (int)($in['id'] ?? 0);
        $vals = [];
        foreach ($ent['fields'] as $name => $f) {
            $v = $in['data'][$name] ?? '';
            $v = is_string($v) ? trim($v) : '';
            if ($f['type'] === 'password') {
                if ($v === '') {
                    if ($id === 0) json_response(['ok' => false, 'message' => $f['label'] . ' wajib diisi.'], 422);
                    continue;
                }
                if (strlen($v) < 6) json_response(['ok' => false, 'message' => 'Password minimal 6 karakter.'], 422);
                $vals[$name] = password_hash($v, PASSWORD_DEFAULT);
                continue;
            }
            if ($v === '') {
                if (!empty($f['required'])) json_response(['ok' => false, 'message' => $f['label'] . ' wajib diisi.'], 422);
                $vals[$name] = null;
                continue;
            }
            if ($f['type'] === 'enum' && !isset($f['options'][$v])) {
                json_response(['ok' => false, 'message' => $f['label'] . ' tidak valid.'], 422);
            }
            $vals[$name] = $f['type'] === 'select' ? (int)$v : $v;
        }

        if ($id > 0) {
            $set = implode(',', array_map(fn($c) => "`$c` = :$c", array_keys($vals)));
            $vals['__id'] = $id;
            $sql = "UPDATE `$table` SET $set WHERE id = :__id";
        } else {
            $cols = array_keys($vals);
            $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (:' . implode(',:', $cols) . ')';
        }
        $pdo->prepare($sql)->execute($vals);
        json_response(['ok' => true]);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        $msg = str_contains($ex->getMessage(), 'Duplicate')
            ? 'Data duplikat (nilai unik sudah dipakai).'
            : 'Data sedang dipakai data lain sehingga tidak dapat diproses.';
        json_response(['ok' => false, 'message' => $msg], 409);
    }
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
