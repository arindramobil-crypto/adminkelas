<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);

$pdo   = db();
$today = date('Y-m-d');
$now   = date('H:i:s');

$mapHari = [
    'Monday'    => 'Senin',
    'Tuesday'   => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday'  => 'Kamis',
    'Friday'    => 'Jumat',
    'Saturday'  => 'Sabtu',
    'Sunday'    => 'Minggu',
];
$hariIni = $mapHari[date('l')] ?? 'Senin';

try {
    // 1. Statistik Master & Guru Hadir Hari Ini
    $totalGuru  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'guru'")->fetchColumn();
    $totalKelas = (int)$pdo->query('SELECT COUNT(*) FROM kelas')->fetchColumn();
    $totalSiswa = (int)$pdo->query('SELECT COUNT(*) FROM siswa WHERE status_aktif = 1')->fetchColumn();

    $stGuruHadir = $pdo->prepare("SELECT COUNT(*) FROM presensi_guru WHERE tanggal = ? AND status = 'Hadir'");
    $stGuruHadir->execute([$today]);
    $guruHadir = (int)$stGuruHadir->fetchColumn();

    // 2. Monitoring KBM Real-Time Hari Ini (jadwal_mengajar LEFT JOIN jurnal_kelas hari ini)
    $kbmList = [];
    if ($hariIni !== 'Minggu') {
        try {
            $stKbm = $pdo->prepare(
                "SELECT jm.id AS jadwal_id, jm.jam_ke,
                        TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                        TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                        k.nama_kelas, m.kode_mapel, m.nama_mapel, u.nama_lengkap AS nama_guru,
                        jk.id AS jurnal_id, jk.materi_pokok, jk.created_at AS waktu_isi,
                        pmg.status_kehadiran_guru, pmg.menit_terlambat, pmg.waktu_scan_masuk,
                        pmg.catatan_piket, up.nama_lengkap AS guru_pengganti_nama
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
        } catch (PDOException $e) {
            $kbmList = [];
        }
    }

    $totalJadwalHariIni = count($kbmList);
    $jadwalTerisi = 0;
    foreach ($kbmList as &$row) {
        $sudah = !empty($row['jurnal_id']) || !empty($row['status_kehadiran_guru']);
        if (!empty($row['jurnal_id'])) $jadwalTerisi++;
        $row['sudah_diisi'] = $sudah;
        $row['sedang_berlangsung'] = ($now >= $row['jam_mulai'] . ':00' && $now <= $row['jam_selesai'] . ':59');
        $mulaiTs = strtotime($today . ' ' . $row['jam_mulai'] . ':00');
        $row['sudah_lewat_15'] = (!$sudah && $mulaiTs !== false && (time() - $mulaiTs) > 15 * 60);
    }
    unset($row);

    // Total kelas unik yang sudah diisi jurnalnya hari ini (termasuk jurnal di luar jadwal bila ada)
    $stKelasJurnal = $pdo->prepare('SELECT COUNT(DISTINCT kelas_id) FROM jurnal_kelas WHERE tanggal = ?');
    $stKelasJurnal->execute([$today]);
    $kelasTerisiJurnal = (int)$stKelasJurnal->fetchColumn();

    // 3. Total Siswa Tidak Hadir (S/I/A) Hari Ini (unik per siswa)
    $stAbsen = $pdo->prepare(
        "SELECT ps.status, COUNT(DISTINCT ps.siswa_id) AS jml
         FROM presensi_siswa ps
         JOIN jurnal_kelas j ON j.id = ps.jurnal_id
         WHERE j.tanggal = ? AND ps.status IN ('S','I','A')
         GROUP BY ps.status"
    );
    $stAbsen->execute([$today]);
    $absenMap = ['S' => 0, 'I' => 0, 'A' => 0];
    foreach ($stAbsen->fetchAll() as $a) {
        $absenMap[$a['status']] = (int)$a['jml'];
    }
    $stAbsenUnik = $pdo->prepare(
        "SELECT COUNT(DISTINCT ps.siswa_id)
         FROM presensi_siswa ps
         JOIN jurnal_kelas j ON j.id = ps.jurnal_id
         WHERE j.tanggal = ? AND ps.status IN ('S','I','A')"
    );
    $stAbsenUnik->execute([$today]);
    $totalSiswaTidakHadir = (int)$stAbsenUnik->fetchColumn();

    // 4. Grafik Tren Kehadiran 30 Hari Terakhir (Siswa & Guru)
    $startDate = date('Y-m-d', strtotime('-29 days'));

    $stTrSiswa = $pdo->prepare(
        "SELECT j.tanggal,
                SUM(CASE WHEN ps.status = 'H' THEN 1 ELSE 0 END) AS hadir,
                COUNT(ps.id) AS total
         FROM presensi_siswa ps
         JOIN jurnal_kelas j ON j.id = ps.jurnal_id
         WHERE j.tanggal BETWEEN ? AND ?
         GROUP BY j.tanggal"
    );
    $stTrSiswa->execute([$startDate, $today]);
    $siswaByDate = [];
    foreach ($stTrSiswa->fetchAll() as $r) {
        $tot = (int)$r['total'];
        $siswaByDate[$r['tanggal']] = $tot > 0 ? round(((int)$r['hadir'] / $tot) * 100, 1) : null;
    }

    $stTrGuru = $pdo->prepare(
        "SELECT tanggal,
                SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) AS hadir,
                COUNT(id) AS total
         FROM presensi_guru
         WHERE tanggal BETWEEN ? AND ?
         GROUP BY tanggal"
    );
    $stTrGuru->execute([$startDate, $today]);
    $guruByDate = [];
    foreach ($stTrGuru->fetchAll() as $r) {
        $denom = $totalGuru > 0 ? $totalGuru : (int)$r['total'];
        $guruByDate[$r['tanggal']] = $denom > 0 ? min(100, round(((int)$r['hadir'] / $denom) * 100, 1)) : null;
    }

    $labels     = [];
    $seriesSiswa = [];
    $seriesGuru  = [];
    for ($i = 29; $i >= 0; $i--) {
        $ts  = strtotime("-{$i} days");
        $ymd = date('Y-m-d', $ts);
        $labels[]      = date('d/m', $ts);
        $seriesSiswa[] = $siswaByDate[$ymd] ?? null;
        $seriesGuru[]  = $guruByDate[$ymd] ?? null;
    }

    json_response([
        'ok'           => true,
        'hari_ini'     => $hariIni,
        'tanggal'      => $today,
        'updated_at'   => date('H:i:s'),
        'stats'        => [
            'guru_hadir'              => $guruHadir,
            'total_guru'              => $totalGuru,
            'jadwal_terisi'           => $jadwalTerisi,
            'total_jadwal_hari_ini'   => $totalJadwalHariIni,
            'kelas_terisi_jurnal'     => $kelasTerisiJurnal,
            'total_kelas'             => $totalKelas,
            'siswa_tidak_hadir'       => $totalSiswaTidakHadir,
            'siswa_sakit'             => $absenMap['S'],
            'siswa_izin'              => $absenMap['I'],
            'siswa_alpa'              => $absenMap['A'],
            'total_siswa'             => $totalSiswa,
        ],
        'monitoring_kbm' => $kbmList,
        'chart'          => [
            'labels' => $labels,
            'siswa'  => $seriesSiswa,
            'guru'   => $seriesGuru,
        ],
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memuat data dashboard.'], 500);
}
