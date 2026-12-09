<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['bk', 'kesiswaan', 'admin', 'kepsek']);
$pdo  = db();

$bulan = trim((string)($_GET['bulan'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
$kelasId = (int)($_GET['kelas_id'] ?? 0);

try {
    $kelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();

    // 1. Daftar siswa dengan Alpa / Bolos terbanyak pada bulan terpilih (Peringatan dini otomatis jika Alpa >= 3)
    $whereS  = ['j.tanggal LIKE ?', "ps.status IN ('A','B','S','I')"];
    $paramsS = [$bulan . '-%'];
    if ($kelasId > 0) {
        $whereS[]  = 's.kelas_id = ?';
        $paramsS[] = $kelasId;
    }

    $stAbsen = $pdo->prepare(
        "SELECT s.id AS siswa_id, s.nis, s.nama_siswa, s.no_wa_ortu,
                k.nama_kelas, u.nama_lengkap AS wali_kelas,
                SUM(CASE WHEN ps.status = 'A' THEN 1 ELSE 0 END) AS jml_alpa,
                SUM(CASE WHEN ps.status = 'B' THEN 1 ELSE 0 END) AS jml_bolos,
                SUM(CASE WHEN ps.status = 'S' THEN 1 ELSE 0 END) AS jml_sakit,
                SUM(CASE WHEN ps.status = 'I' THEN 1 ELSE 0 END) AS jml_izin
         FROM presensi_siswa ps
         JOIN jurnal_kelas j ON j.id = ps.jurnal_id
         JOIN siswa s ON s.id = ps.siswa_id
         LEFT JOIN kelas k ON k.id = s.kelas_id
         LEFT JOIN users u ON u.id = k.wali_kelas_id
         WHERE " . implode(' AND ', $whereS) . "
         GROUP BY s.id
         HAVING (jml_alpa + jml_bolos) > 0
         ORDER BY jml_alpa DESC, jml_bolos DESC, s.nama_siswa ASC
         LIMIT 100"
    );
    $stAbsen->execute($paramsS);
    $siswaBermasalah = $stAbsen->fetchAll();

    $jmlPeringatanDini = 0;
    foreach ($siswaBermasalah as &$s) {
        $s['jml_alpa']        = (int)$s['jml_alpa'];
        $s['jml_bolos']       = (int)$s['jml_bolos'];
        $s['jml_sakit']       = (int)$s['jml_sakit'];
        $s['jml_izin']        = (int)$s['jml_izin'];
        $s['peringatan_dini'] = ($s['jml_alpa'] >= 3);
        if ($s['peringatan_dini']) {
            $jmlPeringatanDini++;
        }
    }
    unset($s);

    // 2. Kotak Masuk Permasalahan Kelas khusus Kedisiplinan/Sikap Siswa & Keterlambatan/Bolos Jam Pelajaran
    $whereM  = ["p.kategori_masalah IN ('Kedisiplinan/Sikap Siswa','Disiplin/Perilaku Siswa','Keterlambatan/Bolos Jam Pelajaran')"];
    $paramsM = [];
    if ($kelasId > 0) {
        $whereM[]  = 'p.kelas_id = ?';
        $paramsM[] = $kelasId;
    }

    $stMs = $pdo->prepare(
        "SELECT p.*, k.nama_kelas, u.nama_lengkap AS pelapor_nama,
                up.nama_lengkap AS penindak_nama,
                s.nis AS siswa_nis, s.nama_siswa
         FROM permasalahan_kelas p
         JOIN kelas k ON k.id = p.kelas_id
         JOIN users u ON u.id = p.guru_id
         LEFT JOIN users up ON up.id = p.ditangani_oleh
         LEFT JOIN siswa s ON s.id = p.siswa_id
         WHERE " . implode(' AND ', $whereM) . "
         ORDER BY FIELD(p.status_penanganan,'Baru','Diproses','Selesai'),
                  FIELD(p.tingkat_urgensi,'Kritis','Tinggi','Sedang','Rendah'),
                  p.tanggal DESC, p.id DESC
         LIMIT 100"
    );
    $stMs->execute($paramsM);
    $masalahDisiplin = $stMs->fetchAll();

    $baruCount = 0;
    $diprosesCount = 0;
    $selesaiCount = 0;
    foreach ($masalahDisiplin as $m) {
        if ($m['status_penanganan'] === 'Baru') $baruCount++;
        elseif ($m['status_penanganan'] === 'Diproses') $diprosesCount++;
        elseif ($m['status_penanganan'] === 'Selesai') $selesaiCount++;
    }

    json_response([
        'ok'    => true,
        'bulan' => $bulan,
        'kelas' => $kelas,
        'stats' => [
            'peringatan_dini'     => $jmlPeringatanDini,
            'total_siswa_ab'      => count($siswaBermasalah),
            'masalah_baru'        => $baruCount,
            'masalah_diproses'    => $diprosesCount,
            'masalah_selesai'     => $selesaiCount,
        ],
        'siswa_alpa_bolos' => $siswaBermasalah,
        'masalah_disiplin' => $masalahDisiplin,
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memuat data monitoring BK & Kesiswaan.'], 500);
}
