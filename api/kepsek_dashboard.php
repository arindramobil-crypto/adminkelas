<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user = api_require_roles(['kepsek', 'admin']);
$pdo  = db();

$today   = date('Y-m-d');
$hariIni = kbm_hari_indonesia($today);
$bulan   = trim((string)($_GET['bulan'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
$likeBulan = $bulan . '-%';

try {
    $totalGuru = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'guru'")->fetchColumn();

    // 1. Persentase Kehadiran Guru Mengajar (Hari Ini & Bulan Berjalan)
    // Hari ini: dari jadwal hari ini dibanding presensi_mengajar_guru (Hadir Mengajar / Terlambat) atau presensi_guru Hadir
    $jadwalHariIni = 0;
    if ($hariIni !== 'Minggu') {
        $stJh = $pdo->prepare('SELECT COUNT(*) FROM jadwal_mengajar WHERE hari = ?');
        $stJh->execute([$hariIni]);
        $jadwalHariIni = (int)$stJh->fetchColumn();
    }

    $stPmgToday = $pdo->prepare(
        "SELECT COUNT(*) FROM presensi_mengajar_guru
         WHERE tanggal = ? AND status_kehadiran_guru IN ('Hadir Mengajar','Terlambat')"
    );
    $stPmgToday->execute([$today]);
    $guruMengajarToday = (int)$stPmgToday->fetchColumn();

    $stPgToday = $pdo->prepare("SELECT COUNT(*) FROM presensi_guru WHERE tanggal = ? AND status = 'Hadir'");
    $stPgToday->execute([$today]);
    $guruPresensiToday = (int)$stPgToday->fetchColumn();

    $pctGuruToday = $jadwalHariIni > 0
        ? min(100, round(($guruMengajarToday / $jadwalHariIni) * 100, 1))
        : ($totalGuru > 0 ? min(100, round(($guruPresensiToday / $totalGuru) * 100, 1)) : 0);

    // Bulan berjalan: rasio sesi Hadir Mengajar + Terlambat dari total presensi_mengajar_guru bulan ini
    $stPmgBulan = $pdo->prepare(
        "SELECT COUNT(*) AS tot,
                SUM(CASE WHEN status_kehadiran_guru IN ('Hadir Mengajar','Terlambat') THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN status_kehadiran_guru = 'Terlambat' THEN 1 ELSE 0 END) AS terlambat
         FROM presensi_mengajar_guru
         WHERE tanggal LIKE ?"
    );
    $stPmgBulan->execute([$likeBulan]);
    $pmgBulan = $stPmgBulan->fetch() ?: ['tot' => 0, 'hadir' => 0, 'terlambat' => 0];
    $pctGuruBulan = (int)$pmgBulan['tot'] > 0
        ? round(((int)$pmgBulan['hadir'] / (int)$pmgBulan['tot']) * 100, 1)
        : 0;

    // 2. Persentase Keterlaksanaan Jurnal KBM (Hari Ini & Bulan Berjalan)
    $stJkToday = $pdo->prepare('SELECT COUNT(*) FROM jurnal_kelas WHERE tanggal = ?');
    $stJkToday->execute([$today]);
    $jurnalToday = (int)$stJkToday->fetchColumn();
    $pctJurnalToday = $jadwalHariIni > 0 ? min(100, round(($jurnalToday / $jadwalHariIni) * 100, 1)) : 0;

    $totalJadwalMingguan = (int)$pdo->query('SELECT COUNT(*) FROM jadwal_mengajar')->fetchColumn();
    $hariBerjalan = ($bulan === date('Y-m')) ? (int)date('j') : (int)date('t', strtotime($bulan . '-01'));
    $targetJurnalBulan = $totalJadwalMingguan * max(1, (int)ceil($hariBerjalan / 7));

    $stJkBulan = $pdo->prepare('SELECT COUNT(*) FROM jurnal_kelas WHERE tanggal LIKE ?');
    $stJkBulan->execute([$likeBulan]);
    $jurnalBulan = (int)$stJkBulan->fetchColumn();
    $pctJurnalBulan = $targetJurnalBulan > 0 ? min(100, round(($jurnalBulan / $targetJurnalBulan) * 100, 1)) : 0;

    // 3. Kehadiran Siswa (Hari Ini, Bulan Berjalan, & Per Jurusan / Tingkat)
    $stSisToday = $pdo->prepare(
        "SELECT COUNT(ps.id) AS tot,
                SUM(CASE WHEN ps.status = 'H' THEN 1 ELSE 0 END) AS hadir
         FROM presensi_siswa ps
         JOIN jurnal_kelas j ON j.id = ps.jurnal_id
         WHERE j.tanggal = ?"
    );
    $stSisToday->execute([$today]);
    $sisToday = $stSisToday->fetch() ?: ['tot' => 0, 'hadir' => 0];
    $pctSiswaToday = (int)$sisToday['tot'] > 0 ? round(((int)$sisToday['hadir'] / (int)$sisToday['tot']) * 100, 1) : 0;

    $stSisKelas = $pdo->prepare(
        "SELECT k.nama_kelas,
                COUNT(ps.id) AS tot,
                SUM(CASE WHEN ps.status = 'H' THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN ps.status IN ('A','B') THEN 1 ELSE 0 END) AS alpa_bolos
         FROM kelas k
         LEFT JOIN jurnal_kelas j ON j.kelas_id = k.id AND j.tanggal LIKE ?
         LEFT JOIN presensi_siswa ps ON ps.jurnal_id = j.id
         GROUP BY k.id, k.nama_kelas
         ORDER BY k.nama_kelas ASC"
    );
    $stSisKelas->execute([$likeBulan]);
    $perKelasRaw = $stSisKelas->fetchAll();

    // Agregasi otomatis per Jurusan/Tingkat (misal "X TKJ 1" -> kelompok "X TKJ" atau "TKJ" & tingkat "X")
    $groupMap = [];
    $totSiswaBulan = 0;
    $hadirSiswaBulan = 0;
    foreach ($perKelasRaw as $rk) {
        $tot = (int)$rk['tot'];
        $had = (int)$rk['hadir'];
        $ab  = (int)$rk['alpa_bolos'];
        $totSiswaBulan += $tot;
        $hadirSiswaBulan += $had;

        // Ekstrak nama kelompok jurusan/tingkat dengan menghapus angka rombel di belakang (contoh: "X TKJ 1" -> "X TKJ")
        $label = trim(preg_replace('/\s+\d+$/', '', (string)$rk['nama_kelas']) ?: (string)$rk['nama_kelas']);
        if (!isset($groupMap[$label])) {
            $groupMap[$label] = ['label' => $label, 'tot' => 0, 'hadir' => 0, 'alpa_bolos' => 0];
        }
        $groupMap[$label]['tot']        += $tot;
        $groupMap[$label]['hadir']      += $had;
        $groupMap[$label]['alpa_bolos'] += $ab;
    }

    $pctSiswaBulan = $totSiswaBulan > 0 ? round(($hadirSiswaBulan / $totSiswaBulan) * 100, 1) : 0;

    $chartLabels = [];
    $chartHadir  = [];
    $chartAb     = [];
    foreach ($groupMap as $g) {
        $chartLabels[] = $g['label'];
        $chartHadir[]  = $g['tot'] > 0 ? round(($g['hadir'] / $g['tot']) * 100, 1) : 0;
        $chartAb[]     = $g['alpa_bolos'];
    }

    // 4. Daftar Masalah Kelas Urgensi Tinggi / Kritis yang Belum Terselesaikan (Read-Only)
    $stUrg = $pdo->query(
        "SELECT p.id, p.tanggal, p.kategori_masalah, p.tingkat_urgensi,
                p.deskripsi_masalah, p.status_penanganan, p.estimasi_selesai,
                p.catatan_tindak_lanjut, k.nama_kelas,
                u.nama_lengkap AS pelapor_nama
         FROM permasalahan_kelas p
         JOIN kelas k ON k.id = p.kelas_id
         JOIN users u ON u.id = p.guru_id
         WHERE p.tingkat_urgensi IN ('Tinggi','Kritis')
           AND p.status_penanganan != 'Selesai'
         ORDER BY FIELD(p.tingkat_urgensi,'Kritis','Tinggi'), p.tanggal DESC, p.id DESC
         LIMIT 50"
    );
    $masalahTinggi = $stUrg->fetchAll();

    json_response([
        'ok'         => true,
        'hari_ini'   => $hariIni,
        'tanggal'    => $today,
        'bulan'      => $bulan,
        'updated_at' => date('H:i:s'),
        'kpi'        => [
            'pct_guru_today'    => $pctGuruToday,
            'pct_guru_bulan'    => $pctGuruBulan,
            'guru_telat_bulan'  => (int)$pmgBulan['terlambat'],
            'pct_jurnal_today'  => $pctJurnalToday,
            'jurnal_today'      => $jurnalToday,
            'jadwal_today'      => $jadwalHariIni,
            'pct_jurnal_bulan'  => $pctJurnalBulan,
            'jurnal_bulan'      => $jurnalBulan,
            'target_jurnal_bln' => $targetJurnalBulan,
            'pct_siswa_today'   => $pctSiswaToday,
            'pct_siswa_bulan'   => $pctSiswaBulan,
            'masalah_tinggi'    => count($masalahTinggi),
        ],
        'chart_jurusan' => [
            'labels' => $chartLabels,
            'hadir'  => $chartHadir,
            'ab'     => $chartAb,
        ],
        'masalah_tinggi' => $masalahTinggi,
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memuat dashboard eksekutif.'], 500);
}
