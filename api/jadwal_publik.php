<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

header('Content-Type: application/json; charset=utf-8');

$pdo         = db();
$action      = $_GET['action'] ?? 'list';
$allowedDays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today       = date('Y-m-d');
$hariIni     = kbm_hari_indonesia($today);
$nowTime     = date('H:i:s');

try {
    if ($action === 'meta') {
        $kelas = $pdo->query(
            'SELECT k.id, k.nama_kelas, u.nama_lengkap AS wali_kelas
             FROM kelas k
             LEFT JOIN users u ON u.id = k.wali_kelas_id
             ORDER BY k.nama_kelas ASC'
        )->fetchAll();
        $guru = $pdo->query(
            "SELECT id, nama_lengkap FROM users WHERE role = 'guru' ORDER BY nama_lengkap ASC"
        )->fetchAll();

        echo json_encode([
            'ok'       => true,
            'hari_ini' => $hariIni,
            'tanggal'  => $today,
            'kelas'    => $kelas,
            'guru'     => $guru,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list') {
        $kelasId = (int)($_GET['kelas_id'] ?? 0);
        $guruId  = (int)($_GET['guru_id'] ?? 0);
        $hari    = trim((string)($_GET['hari'] ?? ''));

        $where  = [];
        $params = [$today]; // untuk LEFT JOIN presensi_mengajar_guru hari ini

        if ($kelasId > 0) {
            $where[]  = 'j.kelas_id = ?';
            $params[] = $kelasId;
        }
        if ($guruId > 0) {
            $where[]  = 'j.guru_id = ?';
            $params[] = $guruId;
        }
        if ($hari !== '' && in_array($hari, $allowedDays, true)) {
            $where[]  = 'j.hari = ?';
            $params[] = $hari;
        }

        $sql = "SELECT j.id, j.hari, j.jam_ke,
                       TIME_FORMAT(j.jam_mulai, '%H:%i') AS jam_mulai,
                       TIME_FORMAT(j.jam_selesai, '%H:%i') AS jam_selesai,
                       j.kelas_id, k.nama_kelas,
                       j.mapel_id, m.kode_mapel, m.nama_mapel,
                       j.guru_id, u.nama_lengkap AS nama_guru,
                       pmg.status_kehadiran_guru,
                       up.nama_lengkap AS guru_pengganti_nama,
                       pmg.catatan_piket
                FROM jadwal_mengajar j
                JOIN kelas k ON k.id = j.kelas_id
                JOIN mapel m ON m.id = j.mapel_id
                JOIN users u ON u.id = j.guru_id
                LEFT JOIN presensi_mengajar_guru pmg
                  ON pmg.tanggal = ? AND pmg.jam_ke = j.jam_ke AND pmg.kelas_id = j.kelas_id
                LEFT JOIN users up ON up.id = pmg.guru_pengganti_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai ASC, k.nama_kelas ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        foreach ($rows as &$r) {
            $isToday = ($r['hari'] === $hariIni);
            $r['is_today'] = $isToday;
            $r['sedang_berlangsung'] = ($isToday && $nowTime >= $r['jam_mulai'] . ':00' && $nowTime <= $r['jam_selesai'] . ':59');
            // Hanya tampilkan info piket untuk jadwal hari ini
            if (!$isToday) {
                $r['status_kehadiran_guru'] = null;
                $r['guru_pengganti_nama']   = null;
                $r['catatan_piket']         = null;
            }
        }
        unset($r);

        echo json_encode([
            'ok'       => true,
            'hari_ini' => $hariIni,
            'tanggal'  => $today,
            'data'     => $rows,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Aksi tidak dikenal.'], JSON_UNESCAPED_UNICODE);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Gagal memuat data jadwal.'], JSON_UNESCAPED_UNICODE);
}
