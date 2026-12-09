<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user = api_require_roles(['admin', 'kurikulum', 'kesiswaan', 'kepsek']);

$pdo     = db();
$adminId = (int)$user['id'];
$action  = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if (is_array($raw)) {
        if ($action === '') {
            $action = (string)($raw['action'] ?? '');
        }
        $_POST = array_merge($_POST, $raw);
    }
}

$validStatus = [
    'Hadir Mengajar',
    'Terlambat',
    'Digantikan Guru Piket',
    'Tugas Mandiri/Kosong',
];

try {
    if ($action === 'meta') {
        $guru  = $pdo->query("SELECT id, nama_lengkap, nip_nis FROM users WHERE role = 'guru' ORDER BY nama_lengkap")->fetchAll();
        $kelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();
        $mapel = $pdo->query('SELECT id, kode_mapel, nama_mapel FROM mapel ORDER BY nama_mapel')->fetchAll();
        json_response(['ok' => true, 'guru' => $guru, 'kelas' => $kelas, 'mapel' => $mapel]);
    }

    if ($action === 'list') {
        $tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $hari  = kbm_hari_indonesia($tanggal);
        $now   = date('H:i:s');
        $today = date('Y-m-d');

        $rows = [];
        $usedPmgIds = [];

        // 1. Semua jadwal reguler pada hari tsb + status presensi_mengajar_guru & jurnal_kelas
        if ($hari !== 'Minggu') {
            $stJad = $pdo->prepare(
                "SELECT jm.id AS jadwal_id, jm.jam_ke,
                        TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                        TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                        jm.kelas_id, k.nama_kelas,
                        jm.mapel_id, m.kode_mapel, m.nama_mapel,
                        jm.guru_id, u.nama_lengkap AS nama_guru,
                        pmg.id AS pmg_id, pmg.jurnal_id AS pmg_jurnal_id,
                        pmg.waktu_scan_masuk, pmg.status_kehadiran_guru, pmg.menit_terlambat,
                        pmg.guru_pengganti_id, up.nama_lengkap AS guru_pengganti_nama,
                        pmg.lokasi_kelas_gps, pmg.catatan_piket,
                        jk.id AS jurnal_id, jk.materi_pokok, jk.catatan_kejadian
                 FROM jadwal_mengajar jm
                 JOIN kelas k ON k.id = jm.kelas_id
                 JOIN mapel m ON m.id = jm.mapel_id
                 JOIN users u ON u.id = jm.guru_id
                 LEFT JOIN presensi_mengajar_guru pmg
                   ON pmg.tanggal = ? AND pmg.jam_ke = jm.jam_ke AND pmg.kelas_id = jm.kelas_id
                 LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
                 LEFT JOIN jurnal_kelas jk
                   ON jk.tanggal = ? AND jk.jam_ke = jm.jam_ke AND jk.kelas_id = jm.kelas_id
                 WHERE jm.hari = ?
                 ORDER BY jm.jam_mulai ASC, k.nama_kelas ASC"
            );
            $stJad->execute([$tanggal, $tanggal, $hari]);
            foreach ($stJad->fetchAll() as $r) {
                if (!empty($r['pmg_id'])) {
                    $usedPmgIds[] = (int)$r['pmg_id'];
                }
                $r['sumber'] = 'jadwal';
                $r['sedang_berlangsung'] = ($tanggal === $today && $now >= $r['jam_mulai'] . ':00' && $now <= $r['jam_selesai'] . ':59');
                $r['sudah_lewat_15'] = ($tanggal === $today && empty($r['pmg_id']) && empty($r['jurnal_id'])
                    && strtotime($tanggal . ' ' . $r['jam_mulai'] . ':00') !== false
                    && (time() - strtotime($tanggal . ' ' . $r['jam_mulai'] . ':00')) > KBM_TOLERANSI_TERLAMBAT_MENIT * 60);
                $rows[] = $r;
            }
        }

        // 2. Catatan presensi_mengajar_guru di luar jadwal reguler (manual / jam tambahan)
        $extraSql =
            "SELECT pmg.jadwal_id, pmg.jam_ke,
                    NULL AS jam_mulai, NULL AS jam_selesai,
                    pmg.kelas_id, k.nama_kelas,
                    pmg.mapel_id, m.kode_mapel, m.nama_mapel,
                    pmg.guru_id, u.nama_lengkap AS nama_guru,
                    pmg.id AS pmg_id, pmg.jurnal_id AS pmg_jurnal_id,
                    pmg.waktu_scan_masuk, pmg.status_kehadiran_guru, pmg.menit_terlambat,
                    pmg.guru_pengganti_id, up.nama_lengkap AS guru_pengganti_nama,
                    pmg.lokasi_kelas_gps, pmg.catatan_piket,
                    jk.id AS jurnal_id, jk.materi_pokok, jk.catatan_kejadian
             FROM presensi_mengajar_guru pmg
             JOIN kelas k ON k.id = pmg.kelas_id
             JOIN mapel m ON m.id = pmg.mapel_id
             JOIN users u ON u.id = pmg.guru_id
             LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
             LEFT JOIN jurnal_kelas jk ON jk.id = pmg.jurnal_id
             WHERE pmg.tanggal = ?";
        $params = [$tanggal];
        if (count($usedPmgIds) > 0) {
            $ph = implode(',', array_fill(0, count($usedPmgIds), '?'));
            $extraSql .= " AND pmg.id NOT IN ($ph)";
            $params = array_merge($params, $usedPmgIds);
        }
        $extraSql .= ' ORDER BY pmg.jam_ke ASC, k.nama_kelas ASC';
        $stExtra = $pdo->prepare($extraSql);
        $stExtra->execute($params);
        foreach ($stExtra->fetchAll() as $r) {
            $r['sumber'] = 'manual';
            $r['sedang_berlangsung'] = false;
            $r['sudah_lewat_15'] = false;
            $rows[] = $r;
        }

        // Hitung ringkasan KPI
        $summary = [
            'total'      => count($rows),
            'hadir'      => 0,
            'terlambat'  => 0,
            'digantikan' => 0,
            'kosong'     => 0,
            'belum'      => 0,
        ];
        foreach ($rows as $r) {
            $st = $r['status_kehadiran_guru'] ?? null;
            if ($st === 'Hadir Mengajar') {
                $summary['hadir']++;
            } elseif ($st === 'Terlambat') {
                $summary['terlambat']++;
            } elseif ($st === 'Digantikan Guru Piket') {
                $summary['digantikan']++;
            } elseif ($st === 'Tugas Mandiri/Kosong') {
                $summary['kosong']++;
            } elseif (!empty($r['jurnal_id'])) {
                $summary['hadir']++;
            } else {
                $summary['belum']++;
            }
        }

        json_response([
            'ok'       => true,
            'tanggal'  => $tanggal,
            'hari'     => $hari,
            'summary'  => $summary,
            'data'     => $rows,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'save') {
        $pmgId          = (int)($_POST['pmg_id'] ?? 0);
        $jadwalId       = (int)($_POST['jadwal_id'] ?? 0);
        $tanggal        = trim((string)($_POST['tanggal'] ?? ''));
        $jamKe          = trim((string)($_POST['jam_ke'] ?? ''));
        $kelasId        = (int)($_POST['kelas_id'] ?? 0);
        $mapelId        = (int)($_POST['mapel_id'] ?? 0);
        $guruId         = (int)($_POST['guru_id'] ?? 0);
        $status         = trim((string)($_POST['status_kehadiran_guru'] ?? ''));
        $guruPengganti  = (int)($_POST['guru_pengganti_id'] ?? 0);
        $menitTerlambat = max(0, min(600, (int)($_POST['menit_terlambat'] ?? 0)));
        $catatanPiket   = trim((string)($_POST['catatan_piket'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            json_response(['ok' => false, 'message' => 'Tanggal tidak valid.'], 422);
        }
        if ($jamKe === '' || mb_strlen($jamKe) > 20) {
            json_response(['ok' => false, 'message' => 'Jam ke- wajib diisi (maks 20 karakter).'], 422);
        }
        if ($kelasId <= 0 || $mapelId <= 0 || $guruId <= 0) {
            json_response(['ok' => false, 'message' => 'Kelas, mata pelajaran, dan guru utama wajib dipilih.'], 422);
        }
        if (!in_array($status, $validStatus, true)) {
            json_response(['ok' => false, 'message' => 'Status kehadiran guru tidak valid.'], 422);
        }

        $penggantiVal = null;
        if ($status === 'Digantikan Guru Piket') {
            if ($guruPengganti <= 0) {
                json_response(['ok' => false, 'message' => 'Pilih Guru Pengganti / Guru Piket terlebih dahulu.'], 422);
            }
            if ($guruPengganti === $guruId) {
                json_response(['ok' => false, 'message' => 'Guru pengganti tidak boleh sama dengan guru utama.'], 422);
            }
            $penggantiVal = $guruPengganti;
        }

        if ($status === 'Tugas Mandiri/Kosong' && $catatanPiket === '') {
            json_response(['ok' => false, 'message' => 'Tuliskan instruksi tugas mandiri atau keterangan kelas kosong.'], 422);
        }

        // Cocokkan jadwal untuk referensi & hitung keterlambatan otomatis jika Terlambat dan menit belum diisi
        $matchedJadwal = kbm_find_jadwal($pdo, $jadwalId > 0 ? $jadwalId : null, $tanggal, $jamKe, $kelasId);
        $finalJadwalId = $matchedJadwal ? (int)$matchedJadwal['id'] : ($jadwalId > 0 ? $jadwalId : null);

        if ($status === 'Terlambat' && $menitTerlambat === 0 && !empty($matchedJadwal['jam_mulai'])) {
            $eval = kbm_evaluasi_keterlambatan($tanggal, (string)$matchedJadwal['jam_mulai']);
            $menitTerlambat = $eval['menit_terlambat'] > 0 ? $eval['menit_terlambat'] : 16;
        } elseif ($status !== 'Terlambat') {
            $menitTerlambat = 0;
        }

        // Cek apakah sudah ada jurnal_kelas untuk slot ini
        $stJk = $pdo->prepare('SELECT id FROM jurnal_kelas WHERE tanggal = ? AND jam_ke = ? AND kelas_id = ? LIMIT 1');
        $stJk->execute([$tanggal, $jamKe, $kelasId]);
        $jurnalIdVal = $stJk->fetchColumn();
        $jurnalIdVal = $jurnalIdVal ? (int)$jurnalIdVal : null;

        // Cek apakah sudah ada record di presensi_mengajar_guru
        $existingId = 0;
        if ($pmgId > 0) {
            $stChk = $pdo->prepare('SELECT id FROM presensi_mengajar_guru WHERE id = ? LIMIT 1');
            $stChk->execute([$pmgId]);
            $existingId = (int)$stChk->fetchColumn();
        }
        if ($existingId === 0) {
            $stSlot = $pdo->prepare('SELECT id FROM presensi_mengajar_guru WHERE tanggal = ? AND jam_ke = ? AND kelas_id = ? LIMIT 1');
            $stSlot->execute([$tanggal, $jamKe, $kelasId]);
            $existingId = (int)$stSlot->fetchColumn();
        }

        $catatanVal = $catatanPiket !== '' ? $catatanPiket : null;

        if ($existingId > 0) {
            $stUpd = $pdo->prepare(
                'UPDATE presensi_mengajar_guru
                 SET jurnal_id = COALESCE(?, jurnal_id),
                     jadwal_id = ?,
                     guru_id = ?,
                     kelas_id = ?,
                     mapel_id = ?,
                     tanggal = ?,
                     jam_ke = ?,
                     status_kehadiran_guru = ?,
                     menit_terlambat = ?,
                     guru_pengganti_id = ?,
                     catatan_piket = ?,
                     diinput_oleh = ?
                 WHERE id = ?'
            );
            $stUpd->execute([
                $jurnalIdVal, $finalJadwalId, $guruId, $kelasId, $mapelId,
                $tanggal, $jamKe, $status, $menitTerlambat, $penggantiVal,
                $catatanVal, $adminId, $existingId
            ]);
            json_response(['ok' => true, 'id' => $existingId, 'message' => 'Data piket / kehadiran mengajar guru berhasil diperbarui.']);
        } else {
            $stIns = $pdo->prepare(
                'INSERT INTO presensi_mengajar_guru
                    (jurnal_id, jadwal_id, guru_id, kelas_id, mapel_id, tanggal, jam_ke,
                     waktu_scan_masuk, status_kehadiran_guru, menit_terlambat,
                     guru_pengganti_id, catatan_piket, diinput_oleh)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)'
            );
            $stIns->execute([
                $jurnalIdVal, $finalJadwalId, $guruId, $kelasId, $mapelId,
                $tanggal, $jamKe, $status, $menitTerlambat,
                $penggantiVal, $catatanVal, $adminId
            ]);
            json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Data piket / guru pengganti berhasil disimpan.']);
        }
    }

    if ($action === 'delete') {
        $pmgId = (int)($_POST['pmg_id'] ?? 0);
        if ($pmgId <= 0) {
            json_response(['ok' => false, 'message' => 'ID tidak valid.'], 422);
        }
        $pdo->prepare('DELETE FROM presensi_mengajar_guru WHERE id = ?')->execute([$pmgId]);
        json_response(['ok' => true, 'message' => 'Catatan piket berhasil dihapus.']);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        json_response(['ok' => false, 'message' => 'Slot kelas, tanggal, dan jam ke- tersebut sudah tercatat atau referensi tidak valid.'], 409);
    }
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
