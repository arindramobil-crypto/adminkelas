<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['admin', 'kurikulum']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
}

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = $_POST;
}

$target      = trim((string)($in['target'] ?? 'all')); // 'all' | 'pengurus'
$kelasId     = (int)($in['kelas_id'] ?? 0);
$resetPass   = !empty($in['reset_password']);

$pdo = db();

try {
    $where  = ['s.status_aktif = 1', "TRIM(COALESCE(s.nis,'')) != ''"];
    $params = [];

    if ($target === 'pengurus') {
        $where[] = 's.is_pengurus_kelas = 1';
    }
    if ($kelasId > 0) {
        $where[]  = 's.kelas_id = ?';
        $params[] = $kelasId;
    }

    $st = $pdo->prepare(
        "SELECT s.id, s.nis, s.nama_siswa, u.id AS existing_user_id
         FROM siswa s
         LEFT JOIN users u ON u.siswa_id = s.id AND u.role = 'siswa'
         WHERE " . implode(' AND ', $where) . "
         ORDER BY s.id ASC"
    );
    $st->execute($params);
    $students = $st->fetchAll();

    if (count($students) === 0) {
        json_response([
            'ok'      => false,
            'message' => $target === 'pengurus'
                ? 'Tidak ada siswa aktif yang ditandai sebagai Pengurus Kelas pada filter ini.'
                : 'Tidak ada siswa aktif dengan NIS valid pada filter ini.',
        ], 422);
    }

    $stCheckUser = $pdo->prepare('SELECT id, siswa_id, role FROM users WHERE username = ? LIMIT 1');
    $stInsert    = $pdo->prepare(
        "INSERT INTO users (nama_lengkap, nip_nis, username, password, role, siswa_id)
         VALUES (?, ?, ?, ?, 'siswa', ?)"
    );
    $stReset     = $pdo->prepare('UPDATE users SET nama_lengkap = ?, password = ? WHERE id = ?');
    $stLink      = $pdo->prepare("UPDATE users SET siswa_id = ?, nama_lengkap = ? WHERE id = ? AND role = 'siswa'");

    $created = 0;
    $updated = 0;
    $skipped = 0;
    $errors  = [];

    $pdo->beginTransaction();
    try {
        foreach ($students as $s) {
            $sid = (int)$s['id'];
            $nis = trim((string)$s['nis']);
            $nama = trim((string)$s['nama_siswa']);

            if (!empty($s['existing_user_id'])) {
                if ($resetPass) {
                    $stReset->execute([$nama, password_hash($nis, PASSWORD_BCRYPT), (int)$s['existing_user_id']]);
                    $updated++;
                } else {
                    $skipped++;
                }
                continue;
            }

            // Cek apakah username (=NIS) sudah dipakai akun lain
            $stCheckUser->execute([$nis]);
            $dup = $stCheckUser->fetch();
            if ($dup) {
                if ($dup['role'] === 'siswa' && empty($dup['siswa_id'])) {
                    $stLink->execute([$sid, $nama, (int)$dup['id']]);
                    if ($resetPass) {
                        $stReset->execute([$nama, password_hash($nis, PASSWORD_BCRYPT), (int)$dup['id']]);
                    }
                    $updated++;
                } else {
                    $skipped++;
                    $errors[] = "NIS {$nis} ({$nama}) dilewati: username sudah digunakan akun lain.";
                }
                continue;
            }

            $hash = password_hash($nis, PASSWORD_BCRYPT);
            $stInsert->execute([$nama, $nis, $nis, $hash, $sid]);
            $created++;
        }
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $t;
    }

    $msg = "Auto-generate akun siswa selesai: {$created} akun baru dibuat"
        . ($updated > 0 ? ", {$updated} akun diperbarui/direset" : '')
        . ($skipped > 0 ? ", {$skipped} sudah memiliki akun/dilewati" : '')
        . '. Username & password default menggunakan NIS masing-masing.';

    json_response([
        'ok'      => true,
        'created' => $created,
        'updated' => $updated,
        'skipped' => $skipped,
        'errors'  => array_slice($errors, 0, 15),
        'message' => $msg,
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal melakukan generate akun siswa.'], 500);
}
