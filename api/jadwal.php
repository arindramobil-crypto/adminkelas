<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = current_user();
if (!$user) {
    json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
}

$pdo     = db();
$isAdmin = has_role($user, ['admin', 'kurikulum']);
$userId  = (int)$user['id'];

// Auto-create tabel jadwal_mengajar bila belum ada (aman untuk instalasi existing)
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `jadwal_mengajar` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `hari` ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
      `jam_ke` VARCHAR(20) NOT NULL,
      `jam_mulai` TIME NOT NULL,
      `jam_selesai` TIME NOT NULL,
      `kelas_id` INT UNSIGNED NOT NULL,
      `mapel_id` INT UNSIGNED NOT NULL,
      `guru_id` INT UNSIGNED NOT NULL,
      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uk_jadwal_kelas_slot` (`hari`,`jam_ke`,`kelas_id`),
      KEY `idx_jadwal_hari_guru` (`hari`,`guru_id`),
      KEY `idx_jadwal_kelas` (`kelas_id`),
      KEY `idx_jadwal_mapel` (`mapel_id`),
      CONSTRAINT `fk_jadwal_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
      CONSTRAINT `fk_jadwal_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mapel`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
      CONSTRAINT `fk_jadwal_guru` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB"
);

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$in = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (json_decode(file_get_contents('php://input'), true) ?: $_POST)
    : $_GET;
if ($action === '') {
    $action = $in['action'] ?? '';
}

$allowedDays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

// Download template CSV jadwal (khusus admin)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'template') {
    if (!$isAdmin) {
        json_response(['ok' => false, 'message' => 'Akses khusus admin.'], 403);
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_jadwal.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['hari', 'jam_ke', 'jam_mulai', 'jam_selesai', 'nama_kelas', 'kode_mapel', 'username_guru']);
    fputcsv($out, ['Senin', '1-2', '07:00', '08:30', 'X TKJ 1', 'MTK-X', 'guru1']);
    fputcsv($out, ['Senin', '3-4', '08:30', '10:00', 'X TKJ 1', 'BIN-X', 'guru1']);
    fclose($out);
    exit;
}

try {
    if ($action === 'get') {
        $id = (int)($in['id'] ?? 0);
        $sql = 'SELECT j.*, k.nama_kelas, m.kode_mapel, m.nama_mapel, u.nama_lengkap AS nama_guru
                FROM jadwal_mengajar j
                JOIN kelas k ON k.id = j.kelas_id
                JOIN mapel m ON m.id = j.mapel_id
                JOIN users u ON u.id = j.guru_id
                WHERE j.id = ?';
        $params = [$id];
        if (!$isAdmin) {
            $sql .= ' AND j.guru_id = ?';
            $params[] = $userId;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        if (!$row) {
            json_response(['ok' => false, 'message' => 'Jadwal tidak ditemukan.'], 404);
        }
        json_response(['ok' => true, 'data' => $row]);
    }

    // Semua aksi selain 'get' di bawah ini khusus Admin
    if (!$isAdmin) {
        json_response(['ok' => false, 'message' => 'Akses khusus admin.'], 403);
    }

    if ($action === 'meta') {
        $kelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();
        $mapel = $pdo->query('SELECT id, kode_mapel, nama_mapel FROM mapel ORDER BY nama_mapel')->fetchAll();
        $guru  = $pdo->query("SELECT id, nama_lengkap, username FROM users WHERE role = 'guru' ORDER BY nama_lengkap")->fetchAll();
        json_response(['ok' => true, 'kelas' => $kelas, 'mapel' => $mapel, 'guru' => $guru]);
    }

    if ($action === 'list') {
        $hari   = trim((string)($_GET['hari'] ?? ''));
        $guruId = (int)($_GET['guru_id'] ?? 0);
        $where  = [];
        $params = [];

        if ($hari !== '' && in_array($hari, $allowedDays, true)) {
            $where[]  = 'j.hari = ?';
            $params[] = $hari;
        }
        if ($guruId > 0) {
            $where[]  = 'j.guru_id = ?';
            $params[] = $guruId;
        }

        $sql = "SELECT j.id, j.hari, j.jam_ke,
                       TIME_FORMAT(j.jam_mulai, '%H:%i') AS jam_mulai,
                       TIME_FORMAT(j.jam_selesai, '%H:%i') AS jam_selesai,
                       j.kelas_id, j.mapel_id, j.guru_id,
                       k.nama_kelas, m.kode_mapel, m.nama_mapel, u.nama_lengkap AS nama_guru
                FROM jadwal_mengajar j
                JOIN kelas k ON k.id = j.kelas_id
                JOIN mapel m ON m.id = j.mapel_id
                JOIN users u ON u.id = j.guru_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai ASC, k.nama_kelas ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        json_response(['ok' => true, 'data' => $st->fetchAll()]);
    }

    // Aksi tulis: wajib POST + CSRF
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'delete') {
        $id = (int)($in['id'] ?? 0);
        $pdo->prepare('DELETE FROM jadwal_mengajar WHERE id = ?')->execute([$id]);
        json_response(['ok' => true, 'message' => 'Jadwal berhasil dihapus.']);
    }

    if ($action === 'save') {
        $id         = (int)($in['id'] ?? 0);
        $d          = $in['data'] ?? $in;
        $hari       = trim((string)($d['hari'] ?? ''));
        $jamKe      = trim((string)($d['jam_ke'] ?? ''));
        $jamMulai   = trim((string)($d['jam_mulai'] ?? ''));
        $jamSelesai = trim((string)($d['jam_selesai'] ?? ''));
        $kelasId    = (int)($d['kelas_id'] ?? 0);
        $mapelId    = (int)($d['mapel_id'] ?? 0);
        $guruId     = (int)($d['guru_id'] ?? 0);

        if (!in_array($hari, $allowedDays, true)) {
            json_response(['ok' => false, 'message' => 'Hari tidak valid (Senin–Sabtu).'], 422);
        }
        if ($jamKe === '' || mb_strlen($jamKe) > 20) {
            json_response(['ok' => false, 'message' => 'Jam ke- wajib diisi (maks 20 karakter).'], 422);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jamMulai) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jamSelesai)) {
            json_response(['ok' => false, 'message' => 'Format jam mulai/selesai tidak valid (HH:MM).'], 422);
        }
        if ($jamSelesai <= $jamMulai) {
            json_response(['ok' => false, 'message' => 'Jam selesai harus lebih besar dari jam mulai.'], 422);
        }
        if ($kelasId <= 0 || $mapelId <= 0 || $guruId <= 0) {
            json_response(['ok' => false, 'message' => 'Kelas, mata pelajaran, dan guru wajib dipilih.'], 422);
        }

        if ($id > 0) {
            $st = $pdo->prepare(
                'UPDATE jadwal_mengajar
                 SET hari = ?, jam_ke = ?, jam_mulai = ?, jam_selesai = ?, kelas_id = ?, mapel_id = ?, guru_id = ?
                 WHERE id = ?'
            );
            $st->execute([$hari, $jamKe, $jamMulai, $jamSelesai, $kelasId, $mapelId, $guruId, $id]);
        } else {
            $st = $pdo->prepare(
                'INSERT INTO jadwal_mengajar (hari, jam_ke, jam_mulai, jam_selesai, kelas_id, mapel_id, guru_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([$hari, $jamKe, $jamMulai, $jamSelesai, $kelasId, $mapelId, $guruId]);
        }
        json_response(['ok' => true, 'message' => 'Jadwal mengajar berhasil disimpan.']);
    }

    if ($action === 'import') {
        if (empty($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
            json_response(['ok' => false, 'message' => 'File CSV wajib dipilih.'], 422);
        }
        $f = $_FILES['file_csv'];
        if ($f['size'] > 5 * 1024 * 1024) {
            json_response(['ok' => false, 'message' => 'Ukuran file CSV maksimal 5 MB.'], 422);
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            json_response(['ok' => false, 'message' => 'Format file harus .csv.'], 422);
        }

        // Peta lookup referensi (case-insensitive)
        $kelasMap = [];
        foreach ($pdo->query('SELECT id, nama_kelas FROM kelas')->fetchAll() as $k) {
            $kelasMap[mb_strtolower(trim($k['nama_kelas']))] = (int)$k['id'];
        }
        $mapelMap = [];
        foreach ($pdo->query('SELECT id, kode_mapel, nama_mapel FROM mapel')->fetchAll() as $m) {
            $mapelMap[mb_strtolower(trim($m['kode_mapel']))] = (int)$m['id'];
            $mapelMap[mb_strtolower(trim($m['nama_mapel']))] = (int)$m['id'];
        }
        $guruMap = [];
        foreach ($pdo->query("SELECT id, username, nama_lengkap FROM users WHERE role = 'guru'")->fetchAll() as $g) {
            $guruMap[mb_strtolower(trim($g['username']))]     = (int)$g['id'];
            $guruMap[mb_strtolower(trim($g['nama_lengkap']))] = (int)$g['id'];
        }
        $dayMap = [];
        foreach ($allowedDays as $d) {
            $dayMap[mb_strtolower($d)] = $d;
        }

        $fh = fopen($f['tmp_name'], 'r');
        if (!$fh) {
            json_response(['ok' => false, 'message' => 'Tidak dapat membaca file CSV.'], 500);
        }
        $firstLine = fgets($fh);
        if ($firstLine === false) {
            fclose($fh);
            json_response(['ok' => false, 'message' => 'File CSV kosong.'], 422);
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
        rewind($fh);

        $stCheck = $pdo->prepare('SELECT id FROM jadwal_mengajar WHERE hari = ? AND jam_ke = ? AND kelas_id = ?');
        $stIns   = $pdo->prepare(
            'INSERT INTO jadwal_mengajar (hari, jam_ke, jam_mulai, jam_selesai, kelas_id, mapel_id, guru_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stUpd   = $pdo->prepare(
            'UPDATE jadwal_mengajar SET jam_mulai = ?, jam_selesai = ?, mapel_id = ?, guru_id = ? WHERE id = ?'
        );

        $inserted = $updated = $skipped = $lineNo = 0;
        $errors = [];

        $pdo->beginTransaction();
        try {
            while (($cols = fgetcsv($fh, 0, $delimiter)) !== false) {
                $lineNo++;
                if ($lineNo === 1 && isset($cols[0])) {
                    $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$cols[0]);
                }
                if (count(array_filter($cols, fn($c) => trim((string)$c) !== '')) === 0) {
                    continue;
                }

                $hariRaw    = trim((string)($cols[0] ?? ''));
                $jamKe      = trim((string)($cols[1] ?? ''));
                $jamMulai   = trim((string)($cols[2] ?? ''));
                $jamSelesai = trim((string)($cols[3] ?? ''));
                $kelasRaw   = trim((string)($cols[4] ?? ''));
                $mapelRaw   = trim((string)($cols[5] ?? ''));
                $guruRaw    = trim((string)($cols[6] ?? ''));

                if ($lineNo === 1 && mb_strtolower($hariRaw) === 'hari') {
                    continue;
                }

                $hari = $dayMap[mb_strtolower($hariRaw)] ?? null;
                if (!$hari) {
                    $skipped++;
                    if (count($errors) < 10) $errors[] = "Baris $lineNo: Hari \"$hariRaw\" tidak valid (gunakan Senin–Sabtu).";
                    continue;
                }
                if ($jamKe === '' || !preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $jamMulai) || !preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $jamSelesai)) {
                    $skipped++;
                    if (count($errors) < 10) $errors[] = "Baris $lineNo: Jam ke / jam mulai / jam selesai tidak valid.";
                    continue;
                }
                // Normalisasi 7:00 -> 07:00
                if (strlen($jamMulai) === 4) $jamMulai = '0' . $jamMulai;
                if (strlen($jamSelesai) === 4) $jamSelesai = '0' . $jamSelesai;

                $kelasId = $kelasMap[mb_strtolower($kelasRaw)] ?? 0;
                $mapelId = $mapelMap[mb_strtolower($mapelRaw)] ?? 0;
                $guruId  = $guruMap[mb_strtolower($guruRaw)] ?? 0;

                if ($kelasId === 0 || $mapelId === 0 || $guruId === 0) {
                    $skipped++;
                    $miss = [];
                    if ($kelasId === 0) $miss[] = "Kelas \"$kelasRaw\"";
                    if ($mapelId === 0) $miss[] = "Mapel \"$mapelRaw\"";
                    if ($guruId === 0)  $miss[] = "Guru \"$guruRaw\"";
                    if (count($errors) < 10) $errors[] = "Baris $lineNo: Tidak ditemukan — " . implode(', ', $miss) . '.';
                    continue;
                }

                $stCheck->execute([$hari, $jamKe, $kelasId]);
                $existId = $stCheck->fetchColumn();
                if ($existId) {
                    $stUpd->execute([$jamMulai, $jamSelesai, $mapelId, $guruId, (int)$existId]);
                    $updated++;
                } else {
                    $stIns->execute([$hari, mb_substr($jamKe, 0, 20), $jamMulai, $jamSelesai, $kelasId, $mapelId, $guruId]);
                    $inserted++;
                }
            }
            $pdo->commit();
        } catch (Throwable $t) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fclose($fh);
            error_log($t->getMessage());
            json_response(['ok' => false, 'message' => 'Gagal memproses impor jadwal CSV.'], 500);
        }
        fclose($fh);

        json_response([
            'ok'       => true,
            'inserted' => $inserted,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors,
            'message'  => "Impor selesai: $inserted ditambahkan, $updated diperbarui, $skipped dilewati.",
        ]);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        $msg = str_contains($ex->getMessage(), 'uk_jadwal_kelas_slot')
            ? 'Slot jadwal pada hari, jam ke-, dan kelas tersebut sudah terisi.'
            : 'Referensi kelas, mapel, atau guru tidak valid.';
        json_response(['ok' => false, 'message' => $msg], 409);
    }
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
