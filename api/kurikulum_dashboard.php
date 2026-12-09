<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user = api_require_roles(['kurikulum', 'admin', 'kepsek']);
$pdo  = db();

$today   = date('Y-m-d');
$now     = date('H:i:s');
$hariIni = kbm_hari_indonesia($today);
$bulan   = trim((string)($_GET['bulan'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}

try {
    // 1. Monitoring Kelas Kosong & KBM Real-Time Hari Ini
    $kbmList = [];
    if ($hariIni !== 'Minggu') {
        $stKbm = $pdo->prepare(
            "SELECT jm.id AS jadwal_id, jm.jam_ke,
                    TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                    TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                    k.nama_kelas, m.kode_mapel, m.nama_mapel, u.nama_lengkap AS nama_guru,
                    jk.id AS jurnal_id, jk.materi_pokok,
                    pmg.status_kehadiran_guru, pmg.menit_terlambat, pmg.catatan_piket,
                    up.nama_lengkap AS guru_pengganti_nama
             FROM jadwal_mengajar jm
             JOIN kelas k ON k.id = jm.kelas_id
             JOIN mapel m ON m.id = jm.mapel_id
             JOIN users u ON u.id = jm.guru_id
             LEFT JOIN jurnal_kelas jk
               ON jk.tanggal = ? AND jk.jam_ke = jm.jam_ke AND jk.kelas_id = jm.kelas_id
             LEFT JOIN presensi_mengajar_guru pmg
               ON pmg.tanggal = ? AND pmg.jam_ke = jm.jam_ke AND pmg.kelas_id = jm.kelas_id
             LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
             WHERE jm.hari = ?
             ORDER BY jm.jam_mulai ASC, k.nama_kelas ASC"
        );
        $stKbm->execute([$today, $today, $hariIni]);
        $kbmList = $stKbm->fetchAll();
    }

    $kelasKosong = 0;
    $terlambatHariIni = 0;
    $digantikanHariIni = 0;
    $jurnalTerisiHariIni = 0;

    foreach ($kbmList as &$r) {
        $st = $r['status_kehadiran_guru'] ?? null;
        $sudah = !empty($r['jurnal_id']) || !empty($st);
        if (!empty($r['jurnal_id'])) $jurnalTerisiHariIni++;
        if ($st === 'Terlambat') $terlambatHariIni++;
        if ($st === 'Digantikan Guru Piket') $digantikanHariIni++;

        $mulaiTs = strtotime($today . ' ' . $r['jam_mulai'] . ':00');
        $lewat15 = (!$sudah && $mulaiTs !== false && (time() - $mulaiTs) > 15 * 60);
        $isKosong = ($st === 'Tugas Mandiri/Kosong') || $lewat15;
        if ($isKosong) $kelasKosong++;

        $r['sedang_berlangsung'] = ($now >= $r['jam_mulai'] . ':00' && $now <= $r['jam_selesai'] . ':59');
        $r['sudah_lewat_15'] = $lewat15;
        $r['is_kosong'] = $isKosong;
    }
    unset($r);

    // 2. Rekap Kepatuhan Pengisian Jurnal Guru Bulanan
    // Hitung jumlah jadwal per minggu x estimasi minggu aktif pada bulan berjalan (atau minimal 1)
    $hariBerjalan = ($bulan === date('Y-m')) ? (int)date('j') : (int)date('t', strtotime($bulan . '-01'));
    $mingguAktif  = max(1, (int)ceil($hariBerjalan / 7));

    $stKep = $pdo->prepare(
        "SELECT u.id AS guru_id, u.nama_lengkap, u.nip_nis,
                (SELECT COUNT(*) FROM jadwal_mengajar jm WHERE jm.guru_id = u.id) AS sesi_per_minggu,
                (SELECT COUNT(*) FROM jurnal_kelas jk WHERE jk.guru_id = u.id AND jk.tanggal LIKE ?) AS jurnal_terisi,
                (SELECT COUNT(*) FROM presensi_mengajar_guru pmg WHERE pmg.guru_id = u.id AND pmg.tanggal LIKE ? AND pmg.status_kehadiran_guru = 'Terlambat') AS jml_terlambat,
                (SELECT COUNT(*) FROM presensi_mengajar_guru pmg WHERE pmg.guru_id = u.id AND pmg.tanggal LIKE ? AND pmg.status_kehadiran_guru IN ('Digantikan Guru Piket','Tugas Mandiri/Kosong')) AS jml_diganti_kosong
         FROM users u
         WHERE u.role = 'guru'
         ORDER BY u.nama_lengkap ASC"
    );
    $likeBulan = $bulan . '-%';
    $stKep->execute([$likeBulan, $likeBulan, $likeBulan]);
    $kepatuhan = [];
    foreach ($stKep->fetchAll() as $g) {
        $target = (int)$g['sesi_per_minggu'] * $mingguAktif;
        $terisi = (int)$g['jurnal_terisi'];
        $persen = $target > 0 ? min(100, (int)round(($terisi / $target) * 100)) : ($terisi > 0 ? 100 : 0);
        $kepatuhan[] = [
            'guru_id'            => (int)$g['guru_id'],
            'nama_lengkap'       => $g['nama_lengkap'],
            'nip_nis'            => $g['nip_nis'],
            'sesi_per_minggu'    => (int)$g['sesi_per_minggu'],
            'target_sesi'        => $target,
            'jurnal_terisi'      => $terisi,
            'jml_terlambat'      => (int)$g['jml_terlambat'],
            'jml_diganti_kosong' => (int)$g['jml_diganti_kosong'],
            'persen_kepatuhan'   => $persen,
        ];
    }

    // 3. Kotak Masuk Permasalahan Khusus Kategori Kesulitan Belajar / Akademik
    $stMs = $pdo->prepare(
        "SELECT p.*, k.nama_kelas, u.nama_lengkap AS pelapor_nama,
                up.nama_lengkap AS penindak_nama,
                s.nis AS siswa_nis, s.nama_siswa
         FROM permasalahan_kelas p
         JOIN kelas k ON k.id = p.kelas_id
         JOIN users u ON u.id = p.guru_id
         LEFT JOIN users up ON up.id = p.ditangani_oleh
         LEFT JOIN siswa s ON s.id = p.siswa_id
         WHERE p.kategori_masalah IN ('Kesulitan Belajar', 'Akademik/Pembelajaran')
         ORDER BY FIELD(p.status_penanganan,'Baru','Diproses','Selesai'),
                  FIELD(p.tingkat_urgensi,'Kritis','Tinggi','Sedang','Rendah'),
                  p.tanggal DESC, p.id DESC
         LIMIT 100"
    );
    $stMs->execute();
    $masalahBelajar = $stMs->fetchAll();

    $masalahAktif = 0;
    foreach ($masalahBelajar as $m) {
        if ($m['status_penanganan'] !== 'Selesai') $masalahAktif++;
    }

    json_response([
        'ok'       => true,
        'hari_ini' => $hariIni,
        'tanggal'  => $today,
        'bulan'    => $bulan,
        'stats'    => [
            'total_jadwal_hari_ini' => count($kbmList),
            'jurnal_terisi_hari'    => $jurnalTerisiHariIni,
            'kelas_kosong'          => $kelasKosong,
            'terlambat_hari_ini'    => $terlambatHariIni,
            'digantikan_hari_ini'   => $digantikanHariIni,
            'masalah_belajar_aktif' => $masalahAktif,
        ],
        'kbm_hari_ini'    => $kbmList,
        'kepatuhan_guru'  => $kepatuhan,
        'masalah_belajar' => $masalahBelajar,
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memuat data dashboard kurikulum.'], 500);
}
