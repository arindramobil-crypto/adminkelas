<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = current_user();
if (!$user) {
    json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
}

$pdo     = db();
$isAdmin = has_role($user, ['admin', 'kurikulum', 'kepsek']);
$guruId  = (int)$user['id'];
$in      = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (json_decode(file_get_contents('php://input'), true) ?: $_POST)
    : $_GET;
$action  = $in['action'] ?? ($_GET['action'] ?? '');
$today   = date('Y-m-d');
$now     = date('H:i:s');

try {
    // =========================================================================
    // ENDPOINT MONITORING ADMIN (filter tanggal atau bulan)
    // =========================================================================
    if ($action === 'admin_monitor') {
        if (!$isAdmin) {
            json_response(['ok' => false, 'message' => 'Akses khusus admin.'], 403);
        }

        $mode    = ($_GET['mode'] ?? 'tanggal') === 'bulan' ? 'bulan' : 'tanggal';
        $tanggal = $_GET['tanggal'] ?? $today;
        $bulan   = $_GET['bulan'] ?? date('Y-m');
        $status  = trim((string)($_GET['status'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) $tanggal = $today;
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) $bulan = date('Y-m');

        if ($mode === 'tanggal') {
            $st = $pdo->prepare(
                "SELECT u.id AS guru_id, u.nama_lengkap, u.nip_nis,
                        p.id AS presensi_id, p.tanggal, p.jam_masuk, p.jam_keluar,
                        COALESCE(p.status, 'Belum Absen') AS status,
                        p.lokasi_lat_long, p.keterangan
                 FROM users u
                 LEFT JOIN presensi_guru p ON p.guru_id = u.id AND p.tanggal = ?
                 WHERE u.role = 'guru'
                 ORDER BY u.nama_lengkap ASC"
            );
            $st->execute([$tanggal]);
            $rows = $st->fetchAll();

            $stats = ['Hadir' => 0, 'Izin' => 0, 'Sakit' => 0, 'Dinas Luar' => 0, 'Belum Absen' => 0];
            foreach ($rows as $r) {
                if (isset($stats[$r['status']])) $stats[$r['status']]++;
            }

            if ($status !== '') {
                $rows = array_values(array_filter($rows, fn($r) => $r['status'] === $status));
            }

            json_response([
                'ok'      => true,
                'mode'    => 'tanggal',
                'tanggal' => $tanggal,
                'stats'   => $stats,
                'data'    => $rows,
            ]);
        }

        // Mode bulanan: ringkasan per guru + detail harian
        $stSum = $pdo->prepare(
            "SELECT u.id AS guru_id, u.nama_lengkap, u.nip_nis,
                    SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS hadir,
                    SUM(CASE WHEN p.status = 'Izin' THEN 1 ELSE 0 END) AS izin,
                    SUM(CASE WHEN p.status = 'Sakit' THEN 1 ELSE 0 END) AS sakit,
                    SUM(CASE WHEN p.status = 'Dinas Luar' THEN 1 ELSE 0 END) AS dinas_luar,
                    COUNT(p.id) AS total
             FROM users u
             LEFT JOIN presensi_guru p ON p.guru_id = u.id AND p.tanggal LIKE ?
             WHERE u.role = 'guru'
             GROUP BY u.id
             ORDER BY u.nama_lengkap ASC"
        );
        $stSum->execute([$bulan . '-%']);
        $summary = $stSum->fetchAll();

        $where  = ['p.tanggal LIKE ?'];
        $params = [$bulan . '-%'];
        if ($status !== '' && $status !== 'Belum Absen') {
            $where[]  = 'p.status = ?';
            $params[] = $status;
        }
        $stDet = $pdo->prepare(
            "SELECT p.tanggal, u.nama_lengkap, u.nip_nis, p.status, p.jam_masuk, p.jam_keluar,
                    p.lokasi_lat_long, p.keterangan
             FROM presensi_guru p
             JOIN users u ON u.id = p.guru_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY p.tanggal DESC, u.nama_lengkap ASC"
        );
        $stDet->execute($params);
        $detail = $stDet->fetchAll();

        $stats = ['Hadir' => 0, 'Izin' => 0, 'Sakit' => 0, 'Dinas Luar' => 0, 'Total Guru' => count($summary)];
        foreach ($summary as $s) {
            $stats['Hadir']      += (int)$s['hadir'];
            $stats['Izin']       += (int)$s['izin'];
            $stats['Sakit']      += (int)$s['sakit'];
            $stats['Dinas Luar'] += (int)$s['dinas_luar'];
        }

        json_response([
            'ok'      => true,
            'mode'    => 'bulan',
            'bulan'   => $bulan,
            'stats'   => $stats,
            'summary' => $summary,
            'detail'  => $detail,
        ]);
    }

    // =========================================================================
    // ENDPOINT KHUSUS GURU
    // =========================================================================
    if ($user['role'] !== 'guru') {
        json_response(['ok' => false, 'message' => 'Akses khusus guru.'], 403);
    }

    if ($action === 'today') {
        $st = $pdo->prepare('SELECT * FROM presensi_guru WHERE guru_id = ? AND tanggal = ?');
        $st->execute([$guruId, $today]);
        json_response([
            'ok'      => true,
            'tanggal' => $today,
            'waktu'   => $now,
            'data'    => $st->fetch() ?: null,
        ]);
    }

    if ($action === 'history') {
        $bulan = $_GET['bulan'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = date('Y-m');
        }
        $st = $pdo->prepare(
            'SELECT id, tanggal, jam_masuk, jam_keluar, status, lokasi_lat_long, keterangan
             FROM presensi_guru
             WHERE guru_id = ? AND tanggal LIKE ?
             ORDER BY tanggal DESC'
        );
        $st->execute([$guruId, $bulan . '-%']);
        json_response(['ok' => true, 'bulan' => $bulan, 'data' => $st->fetchAll()]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'checkin') {
        $status  = trim((string)($in['status'] ?? 'Hadir'));
        $allowed = ['Hadir', 'Izin', 'Sakit', 'Dinas Luar'];
        if (!in_array($status, $allowed, true)) {
            json_response(['ok' => false, 'message' => 'Status presensi tidak valid.'], 422);
        }

        $lokasi = trim((string)($in['lokasi_lat_long'] ?? ''));
        if ($lokasi !== '' && !preg_match('/^-?\d{1,3}(\.\d+)?,\s*-?\d{1,3}(\.\d+)?$/', $lokasi)) {
            json_response(['ok' => false, 'message' => 'Format koordinat lokasi tidak valid.'], 422);
        }
        $lokasi = $lokasi !== '' ? preg_replace('/\s+/', '', $lokasi) : null;

        $ket = trim((string)($in['keterangan'] ?? ''));
        if ($status !== 'Hadir' && $ket === '') {
            json_response(['ok' => false, 'message' => 'Catatan keterangan wajib diisi untuk pengajuan ' . $status . '.'], 422);
        }
        $ket = $ket !== '' ? mb_substr($ket, 0, 255) : null;

        $st = $pdo->prepare(
            'INSERT INTO presensi_guru (guru_id, tanggal, jam_masuk, status, lokasi_lat_long, keterangan)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$guruId, $today, $now, $status, $lokasi, $ket]);
        json_response([
            'ok'      => true,
            'message' => $status === 'Hadir'
                ? 'Absen masuk berhasil dicatat pada ' . $now . '.'
                : 'Pengajuan ' . $status . ' berhasil dicatat.',
        ]);
    }

    if ($action === 'checkout') {
        $st = $pdo->prepare('SELECT id, jam_keluar, status FROM presensi_guru WHERE guru_id = ? AND tanggal = ?');
        $st->execute([$guruId, $today]);
        $row = $st->fetch();
        if (!$row) {
            json_response(['ok' => false, 'message' => 'Anda belum melakukan Absen Masuk hari ini.'], 422);
        }
        if (in_array($row['status'], ['Izin', 'Sakit'], true)) {
            json_response(['ok' => false, 'message' => 'Absen pulang tidak diperlukan untuk status ' . $row['status'] . '.'], 422);
        }
        if (!empty($row['jam_keluar'])) {
            json_response(['ok' => false, 'message' => 'Anda sudah melakukan Absen Pulang hari ini.'], 409);
        }

        $ket = trim((string)($in['keterangan'] ?? ''));
        if ($ket !== '') {
            $upd = $pdo->prepare('UPDATE presensi_guru SET jam_keluar = ?, keterangan = ? WHERE id = ?');
            $upd->execute([$now, mb_substr($ket, 0, 255), $row['id']]);
        } else {
            $upd = $pdo->prepare('UPDATE presensi_guru SET jam_keluar = ? WHERE id = ?');
            $upd->execute([$now, $row['id']]);
        }
        json_response(['ok' => true, 'message' => 'Absen pulang berhasil dicatat pada ' . $now . '.']);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        json_response(['ok' => false, 'message' => 'Anda sudah melakukan presensi hari ini (1 kali per hari).'], 409);
    }
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
