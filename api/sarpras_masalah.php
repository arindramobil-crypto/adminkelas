<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['sarpras', 'admin', 'kepsek']);
$pdo  = db();

$status  = trim((string)($_GET['status_penanganan'] ?? ''));
$kelasId = (int)($_GET['kelas_id'] ?? 0);

try {
    $kelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();

    $where  = ["p.kategori_masalah IN ('Sarana & Prasarana','Sarana & Prasarana Kelas')"];
    $params = [];

    if ($kelasId > 0) {
        $where[]  = 'p.kelas_id = ?';
        $params[] = $kelasId;
    }
    if (in_array($status, ['Baru', 'Diproses', 'Selesai'], true)) {
        $where[]  = 'p.status_penanganan = ?';
        $params[] = $status;
    }

    $st = $pdo->prepare(
        "SELECT p.*, k.nama_kelas, u.nama_lengkap AS pelapor_nama,
                up.nama_lengkap AS penindak_nama,
                jk.dokumentasi_foto AS jurnal_foto
         FROM permasalahan_kelas p
         JOIN kelas k ON k.id = p.kelas_id
         JOIN users u ON u.id = p.guru_id
         LEFT JOIN users up ON up.id = p.ditangani_oleh
         LEFT JOIN jurnal_kelas jk ON jk.id = p.jurnal_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY FIELD(p.status_penanganan,'Baru','Diproses','Selesai'),
                  FIELD(p.tingkat_urgensi,'Kritis','Tinggi','Sedang','Rendah'),
                  p.tanggal DESC, p.id DESC"
    );
    $st->execute($params);
    $rows = $st->fetchAll();

    $summary = ['total' => count($rows), 'baru' => 0, 'diproses' => 0, 'selesai' => 0];
    foreach ($rows as $r) {
        if ($r['status_penanganan'] === 'Baru') $summary['baru']++;
        elseif ($r['status_penanganan'] === 'Diproses') $summary['diproses']++;
        elseif ($r['status_penanganan'] === 'Selesai') $summary['selesai']++;
    }

    json_response([
        'ok'      => true,
        'kelas'   => $kelas,
        'summary' => $summary,
        'data'    => $rows,
    ]);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memuat data inventaris masalah sarpras.'], 500);
}
