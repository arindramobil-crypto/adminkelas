<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = current_user();
if (!$user) {
    json_response(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
}

if (has_role($user, 'siswa')) {
    json_response(['ok' => false, 'message' => 'Akses ditolak untuk akun siswa.'], 403);
}

$pdo      = db();
$userId   = (int)$user['id'];
$userRole = (string)$user['role'];
$isAdmin  = has_role($user, ['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);
$isReadOnly = ($userRole === 'kepsek'); // Kepala Sekolah: monitoring saja
$action   = $_GET['action'] ?? ($_POST['action'] ?? '');

// Pembatasan data otomatis per bidang (null = semua kategori)
$roleKategori = [
    'kurikulum' => ['Kesulitan Belajar', 'Akademik/Pembelajaran'],
    'kesiswaan' => ['Kedisiplinan/Sikap Siswa', 'Disiplin/Perilaku Siswa', 'Keterlambatan/Bolos Jam Pelajaran'],
    'bk'        => ['Kedisiplinan/Sikap Siswa', 'Disiplin/Perilaku Siswa', 'Keterlambatan/Bolos Jam Pelajaran'],
    'sarpras'   => ['Sarana & Prasarana', 'Sarana & Prasarana Kelas', 'Kebersihan/Lingkungan'],
];
$allowedKat = $roleKategori[$userRole] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if (is_array($raw)) {
        if ($action === '') {
            $action = (string)($raw['action'] ?? '');
        }
        $_POST = array_merge($_POST, $raw);
    }
}

// Cek kelas binaan jika user adalah guru (Wali Kelas)
$stWali = $pdo->prepare('SELECT id, nama_kelas FROM kelas WHERE wali_kelas_id = ? ORDER BY nama_kelas');
$stWali->execute([$userId]);
$kelasBinaan    = $stWali->fetchAll();
$kelasBinaanIds = array_map(fn($r) => (int)$r['id'], $kelasBinaan);

$validKategori = [
    'Kedisiplinan/Sikap Siswa',
    'Keterlambatan/Bolos Jam Pelajaran',
    'Kesulitan Belajar',
    'Sarana & Prasarana',
    'Kebersihan/Lingkungan',
    'Lainnya',
    // Kompatibilitas data lama
    'Disiplin/Perilaku Siswa',
    'Akademik/Pembelajaran',
    'Sarana & Prasarana Kelas',
];
$validUrgensi = ['Rendah', 'Sedang', 'Tinggi', 'Kritis'];
$validStatus  = ['Baru', 'Diproses', 'Selesai'];

try {
    if ($action === 'meta') {
        $kelas = $isAdmin
            ? $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll()
            : $kelasBinaan;
        $semuaKelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();

        json_response([
            'ok'            => true,
            'is_admin'      => $isAdmin,
            'read_only'     => $isReadOnly,
            'is_wali_kelas' => count($kelasBinaanIds) > 0,
            'kelas'         => $kelas,
            'semua_kelas'   => $semuaKelas,
            'kategori'      => $allowedKat !== null ? array_values(array_intersect($validKategori, $allowedKat)) : $validKategori,
            'urgensi'       => $validUrgensi,
            'status'        => $validStatus,
        ]);
    }

    if ($action === 'siswa') {
        $kelasId = (int)($_GET['kelas_id'] ?? 0);
        if ($kelasId <= 0) {
            json_response(['ok' => true, 'data' => []]);
        }
        $st = $pdo->prepare('SELECT id, nis, nama_siswa FROM siswa WHERE kelas_id = ? AND status_aktif = 1 ORDER BY nama_siswa');
        $st->execute([$kelasId]);
        json_response(['ok' => true, 'data' => $st->fetchAll()]);
    }

    if ($action === 'list') {
        $kelasId  = (int)($_GET['kelas_id'] ?? 0);
        $kategori = trim((string)($_GET['kategori_masalah'] ?? ''));
        $status   = trim((string)($_GET['status_penanganan'] ?? ''));
        $bulan    = trim((string)($_GET['bulan'] ?? ''));
        $scope    = trim((string)($_GET['scope'] ?? ($isAdmin ? 'all' : 'binaan')));

        $where  = [];
        $params = [];

        if ($allowedKat !== null) {
            $where[] = 'p.kategori_masalah IN (' . implode(',', array_fill(0, count($allowedKat), '?')) . ')';
            $params  = array_merge($params, $allowedKat);
        }

        if (!$isAdmin) {
            if ($scope === 'pelapor') {
                $where[]  = 'p.guru_id = ?';
                $params[] = $userId;
            } else {
                // Scope Wali Kelas: tampilkan masalah di kelas binaannya
                if (count($kelasBinaanIds) === 0) {
                    json_response([
                        'ok'            => true,
                        'is_wali_kelas' => false,
                        'summary'       => ['total' => 0, 'baru' => 0, 'diproses' => 0, 'selesai' => 0, 'kritis_tinggi' => 0],
                        'data'          => [],
                    ]);
                }
                $ph       = implode(',', array_fill(0, count($kelasBinaanIds), '?'));
                $where[]  = "p.kelas_id IN ($ph)";
                $params   = array_merge($params, $kelasBinaanIds);
            }
        }

        if ($kelasId > 0) {
            if (!$isAdmin && $scope !== 'pelapor' && !in_array($kelasId, $kelasBinaanIds, true)) {
                json_response(['ok' => false, 'message' => 'Anda tidak memiliki akses ke kelas tersebut.'], 403);
            }
            $where[]  = 'p.kelas_id = ?';
            $params[] = $kelasId;
        }
        if ($kategori !== '' && in_array($kategori, $validKategori, true)) {
            $where[]  = 'p.kategori_masalah = ?';
            $params[] = $kategori;
        }
        if ($status !== '' && in_array($status, $validStatus, true)) {
            $where[]  = 'p.status_penanganan = ?';
            $params[] = $status;
        }
        if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $where[]  = 'p.tanggal LIKE ?';
            $params[] = $bulan . '-%';
        }

        $sql = "SELECT p.*,
                       k.nama_kelas,
                       u.nama_lengkap AS pelapor_nama,
                       up.nama_lengkap AS penindak_nama,
                       s.nis AS siswa_nis, s.nama_siswa,
                       jk.jam_ke, m.nama_mapel
                FROM permasalahan_kelas p
                JOIN kelas k ON k.id = p.kelas_id
                JOIN users u ON u.id = p.guru_id
                LEFT JOIN users up ON up.id = p.ditangani_oleh
                LEFT JOIN siswa s ON s.id = p.siswa_id
                LEFT JOIN jurnal_kelas jk ON jk.id = p.jurnal_id
                LEFT JOIN mapel m ON m.id = jk.mapel_id";
        if (count($where) > 0) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY FIELD(p.status_penanganan,'Baru','Diproses','Selesai'),
                           FIELD(p.tingkat_urgensi,'Kritis','Tinggi','Sedang','Rendah'),
                           p.tanggal DESC, p.id DESC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        $summary = ['total' => count($rows), 'baru' => 0, 'diproses' => 0, 'selesai' => 0, 'kritis_tinggi' => 0];
        foreach ($rows as $r) {
            if ($r['status_penanganan'] === 'Baru') $summary['baru']++;
            elseif ($r['status_penanganan'] === 'Diproses') $summary['diproses']++;
            elseif ($r['status_penanganan'] === 'Selesai') $summary['selesai']++;
            if (in_array($r['tingkat_urgensi'], ['Kritis', 'Tinggi'], true) && $r['status_penanganan'] !== 'Selesai') {
                $summary['kritis_tinggi']++;
            }
        }

        json_response([
            'ok'            => true,
            'is_wali_kelas' => count($kelasBinaanIds) > 0,
            'summary'       => $summary,
            'data'          => $rows,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'create') {
        if ($isReadOnly) {
            json_response(['ok' => false, 'message' => 'Akun Kepala Sekolah bersifat monitoring (read-only).'], 403);
        }
        $tanggal   = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        $kelasId   = (int)($_POST['kelas_id'] ?? 0);
        $siswaId   = (int)($_POST['siswa_id'] ?? 0);
        $jurnalId  = (int)($_POST['jurnal_id'] ?? 0);
        $kategori  = trim((string)($_POST['kategori_masalah'] ?? 'Disiplin/Perilaku Siswa'));
        $urgensi   = trim((string)($_POST['tingkat_urgensi'] ?? 'Sedang'));
        $deskripsi = trim((string)($_POST['deskripsi_masalah'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            json_response(['ok' => false, 'message' => 'Tanggal tidak valid.'], 422);
        }
        if ($kelasId <= 0) {
            json_response(['ok' => false, 'message' => 'Kelas wajib dipilih.'], 422);
        }
        if (!in_array($kategori, $validKategori, true)) {
            json_response(['ok' => false, 'message' => 'Kategori masalah tidak valid.'], 422);
        }
        if (!in_array($urgensi, $validUrgensi, true)) {
            json_response(['ok' => false, 'message' => 'Tingkat urgensi tidak valid.'], 422);
        }
        if ($deskripsi === '') {
            json_response(['ok' => false, 'message' => 'Deskripsi permasalahan wajib diisi.'], 422);
        }

        $st = $pdo->prepare(
            'INSERT INTO permasalahan_kelas
                (jurnal_id, tanggal, kelas_id, guru_id, siswa_id, kategori_masalah, tingkat_urgensi, deskripsi_masalah, status_penanganan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Baru")'
        );
        $st->execute([
            $jurnalId > 0 ? $jurnalId : null,
            $tanggal,
            $kelasId,
            $userId,
            $siswaId > 0 ? $siswaId : null,
            $kategori,
            $urgensi,
            $deskripsi,
        ]);

        json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Laporan permasalahan kelas berhasil disimpan.']);
    }

    if ($action === 'tindak_lanjut') {
        if ($isReadOnly) {
            json_response(['ok' => false, 'message' => 'Akun Kepala Sekolah bersifat monitoring (read-only).'], 403);
        }
        $id       = (int)($_POST['id'] ?? 0);
        $status   = trim((string)($_POST['status_penanganan'] ?? ''));
        $catatan  = trim((string)($_POST['catatan_tindak_lanjut'] ?? ''));
        $estimasi = trim((string)($_POST['estimasi_selesai'] ?? ''));
        $estVal   = ($estimasi !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $estimasi)) ? $estimasi : null;

        if ($id <= 0) {
            json_response(['ok' => false, 'message' => 'ID permasalahan tidak valid.'], 422);
        }
        if (!in_array($status, $validStatus, true)) {
            json_response(['ok' => false, 'message' => 'Status penanganan tidak valid.'], 422);
        }
        if ($status !== 'Baru' && $catatan === '') {
            json_response(['ok' => false, 'message' => 'Catatan tindak lanjut wajib diisi saat memproses atau menyelesaikan masalah.'], 422);
        }

        $stRow = $pdo->prepare('SELECT id, kelas_id, kategori_masalah FROM permasalahan_kelas WHERE id = ? LIMIT 1');
        $stRow->execute([$id]);
        $row = $stRow->fetch();
        if (!$row) {
            json_response(['ok' => false, 'message' => 'Data permasalahan tidak ditemukan.'], 404);
        }

        // Pembatasan bidang: Kurikulum / Kesiswaan / BK / Sarpras hanya untuk kategori masing-masing
        if ($allowedKat !== null && !in_array($row['kategori_masalah'], $allowedKat, true)) {
            json_response(['ok' => false, 'message' => 'Kategori masalah ini bukan bidang Anda.'], 403);
        }

        // Otorisasi: Admin/Pimpinan boleh semua kelas; Guru hanya boleh kelas binaannya (Wali Kelas)
        if (!$isAdmin && !in_array((int)$row['kelas_id'], $kelasBinaanIds, true)) {
            json_response(['ok' => false, 'message' => 'Hanya Pimpinan/Admin atau Wali Kelas terkait yang dapat menindaklanjuti masalah ini.'], 403);
        }

        $stUpd = $pdo->prepare(
            'UPDATE permasalahan_kelas
             SET status_penanganan = ?,
                 catatan_tindak_lanjut = ?,
                 estimasi_selesai = COALESCE(?, estimasi_selesai),
                 ditangani_oleh = ?,
                 waktu_tindak_lanjut = NOW()
             WHERE id = ?'
        );
        $stUpd->execute([
            $status,
            $catatan !== '' ? $catatan : null,
            $estVal,
            $userId,
            $id,
        ]);

        json_response(['ok' => true, 'message' => 'Status penanganan dan catatan tindak lanjut berhasil diperbarui.']);
    }

    if ($action === 'delete') {
        if ($userRole !== 'admin') {
            json_response(['ok' => false, 'message' => 'Hanya admin yang dapat menghapus laporan permasalahan.'], 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            json_response(['ok' => false, 'message' => 'ID tidak valid.'], 422);
        }
        $pdo->prepare('DELETE FROM permasalahan_kelas WHERE id = ?')->execute([$id]);
        json_response(['ok' => true, 'message' => 'Laporan permasalahan berhasil dihapus.']);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
