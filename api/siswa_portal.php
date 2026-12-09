<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user   = api_require_roles(['siswa']);
$pdo    = db();
$userId = (int)$user['id'];
$today  = date('Y-m-d');
$hari   = kbm_hari_indonesia($today);
$now    = date('H:i:s');

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if (is_array($raw)) {
        if ($action === '') {
            $action = (string)($raw['action'] ?? '');
        }
        $_POST = array_merge($_POST, $raw);
    }
}

// Ambil profil siswa yang tertaut dengan akun ini
$siswa = null;
if (!empty($user['siswa_id'])) {
    $stS = $pdo->prepare(
        'SELECT s.*, k.nama_kelas, u.nama_lengkap AS wali_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id = s.kelas_id
         LEFT JOIN users u ON u.id = k.wali_kelas_id
         WHERE s.id = ? LIMIT 1'
    );
    $stS->execute([(int)$user['siswa_id']]);
    $siswa = $stS->fetch() ?: null;
}

if (!$siswa) {
    json_response(['ok' => false, 'message' => 'Akun Anda belum tertaut dengan profil siswa. Hubungi Admin/Kurikulum.'], 422);
}

$siswaId  = (int)$siswa['id'];
$kelasId  = (int)($siswa['kelas_id'] ?? 0);
$isPengurus = !empty($siswa['is_pengurus_kelas']);

/**
 * Simpan foto bukti kerusakan fasilitas ke uploads/masalah/
 */
function save_masalah_photo(array $file): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'message' => 'Gagal mengunggah foto bukti.'], 422);
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        json_response(['ok' => false, 'message' => 'Ukuran foto bukti maksimal 6 MB.'], 422);
    }
    $finfo  = new finfo(FILEINFO_MIME_TYPE);
    $mime   = $finfo->file($file['tmp_name']);
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        json_response(['ok' => false, 'message' => 'Format foto harus JPG, PNG, atau WEBP.'], 422);
    }
    $dir = __DIR__ . '/../uploads/masalah';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fileName = 'sarpras_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $fileName)) {
        json_response(['ok' => false, 'message' => 'Gagal menyimpan file foto di server.'], 500);
    }
    return $fileName;
}

try {
    if ($action === 'dashboard') {
        $bulan = trim((string)($_GET['bulan'] ?? date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = date('Y-m');
        }

        // 1. Rekap Kehadiran Pribadi Siswa
        $rekap = ['H' => 0, 'S' => 0, 'I' => 0, 'A' => 0, 'B' => 0];
        $stR = $pdo->prepare(
            'SELECT ps.status, COUNT(*) AS jml
             FROM presensi_siswa ps
             JOIN jurnal_kelas j ON j.id = ps.jurnal_id
             WHERE ps.siswa_id = ? AND j.tanggal LIKE ?
             GROUP BY ps.status'
        );
        $stR->execute([$siswaId, $bulan . '-%']);
        foreach ($stR->fetchAll() as $r) {
            if (isset($rekap[$r['status']])) {
                $rekap[$r['status']] = (int)$r['jml'];
            }
        }
        $totSesi = array_sum($rekap);
        $persenHadir = $totSesi > 0 ? round(($rekap['H'] / $totSesi) * 100, 1) : 100.0;

        // 2. Jadwal Pelajaran Kelas Hari Ini + Status Kehadiran Guru
        $jadwal = [];
        if ($kelasId > 0 && $hari !== 'Minggu') {
            $stJ = $pdo->prepare(
                "SELECT jm.id AS jadwal_id, jm.jam_ke,
                        TIME_FORMAT(jm.jam_mulai, '%H:%i') AS jam_mulai,
                        TIME_FORMAT(jm.jam_selesai, '%H:%i') AS jam_selesai,
                        jm.mapel_id, m.kode_mapel, m.nama_mapel,
                        jm.guru_id, u.nama_lengkap AS nama_guru,
                        jk.id AS jurnal_id,
                        pmg.id AS pmg_id, pmg.status_kehadiran_guru, pmg.menit_terlambat,
                        pmg.catatan_piket, up.nama_lengkap AS guru_pengganti_nama
                 FROM jadwal_mengajar jm
                 JOIN mapel m ON m.id = jm.mapel_id
                 JOIN users u ON u.id = jm.guru_id
                 LEFT JOIN jurnal_kelas jk
                   ON jk.tanggal = ? AND jk.jam_ke = jm.jam_ke AND jk.kelas_id = jm.kelas_id
                 LEFT JOIN presensi_mengajar_guru pmg
                   ON pmg.tanggal = ? AND pmg.jam_ke = jm.jam_ke AND pmg.kelas_id = jm.kelas_id
                 LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
                 WHERE jm.kelas_id = ? AND jm.hari = ?
                 ORDER BY jm.jam_mulai ASC"
            );
            $stJ->execute([$today, $today, $kelasId, $hari]);
            $jadwal = $stJ->fetchAll();
            foreach ($jadwal as &$jd) {
                $jd['sedang_berlangsung'] = ($now >= $jd['jam_mulai'] . ':00' && $now <= $jd['jam_selesai'] . ':59');
            }
            unset($jd);
        }

        // 3. Riwayat Laporan Kendala Fasilitas Kelas ini
        $laporanKelas = [];
        if ($kelasId > 0) {
            $stL = $pdo->prepare(
                "SELECT p.id, p.tanggal, p.kategori_masalah, p.tingkat_urgensi,
                        p.deskripsi_masalah, p.foto_bukti, p.status_penanganan,
                        p.catatan_tindak_lanjut, p.estimasi_selesai,
                        u.nama_lengkap AS pelapor_nama
                 FROM permasalahan_kelas p
                 JOIN users u ON u.id = p.guru_id
                 WHERE p.kelas_id = ? AND p.kategori_masalah IN ('Sarana & Prasarana','Sarana & Prasarana Kelas','Kebersihan/Lingkungan')
                 ORDER BY p.tanggal DESC, p.id DESC
                 LIMIT 20"
            );
            $stL->execute([$kelasId]);
            $laporanKelas = $stL->fetchAll();
        }

        json_response([
            'ok'            => true,
            'hari_ini'      => $hari,
            'tanggal'       => $today,
            'bulan'         => $bulan,
            'siswa'         => [
                'id'                => $siswaId,
                'nis'               => $siswa['nis'],
                'nama_siswa'        => $siswa['nama_siswa'],
                'kelas_id'          => $kelasId,
                'nama_kelas'        => $siswa['nama_kelas'] ?? '-',
                'wali_kelas'        => $siswa['wali_kelas'] ?? '-',
                'is_pengurus_kelas' => $isPengurus,
            ],
            'rekap'         => $rekap,
            'persen_hadir'  => $persenHadir,
            'jadwal'        => $jadwal,
            'laporan_kelas' => $laporanKelas,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    // Konfirmasi Kehadiran Guru oleh Siswa / Pengurus Kelas
    if ($action === 'konfirmasi_guru') {
        $jadwalId = (int)($_POST['jadwal_id'] ?? 0);
        $kondisi  = trim((string)($_POST['kondisi'] ?? '')); // 'hadir' | 'kosong'
        $catatan  = trim((string)($_POST['catatan'] ?? ''));

        if ($jadwalId <= 0 || !in_array($kondisi, ['hadir', 'kosong'], true)) {
            json_response(['ok' => false, 'message' => 'Parameter konfirmasi tidak valid.'], 422);
        }

        $stJ = $pdo->prepare(
            'SELECT id, hari, jam_ke, jam_mulai, kelas_id, mapel_id, guru_id
             FROM jadwal_mengajar
             WHERE id = ? AND kelas_id = ? LIMIT 1'
        );
        $stJ->execute([$jadwalId, $kelasId]);
        $jd = $stJ->fetch();
        if (!$jd) {
            json_response(['ok' => false, 'message' => 'Jadwal tidak ditemukan untuk kelas Anda.'], 404);
        }
        if ($jd['hari'] !== $hari) {
            json_response(['ok' => false, 'message' => 'Konfirmasi hanya dapat dilakukan untuk jadwal hari ini.'], 422);
        }

        $stEx = $pdo->prepare(
            'SELECT id, jurnal_id, status_kehadiran_guru
             FROM presensi_mengajar_guru
             WHERE tanggal = ? AND jam_ke = ? AND kelas_id = ? LIMIT 1'
        );
        $stEx->execute([$today, $jd['jam_ke'], $kelasId]);
        $existing = $stEx->fetch();

        if ($existing && !empty($existing['jurnal_id'])) {
            json_response(['ok' => true, 'message' => 'Guru sudah mengisi jurnal KBM untuk jam pelajaran ini.']);
        }

        $labelPelapor = ($isPengurus ? 'Pengurus Kelas' : 'Siswa') . ' ' . $siswa['nama_siswa'];
        if ($kondisi === 'hadir') {
            $eval   = kbm_evaluasi_keterlambatan($today, (string)$jd['jam_mulai']);
            $status = $eval['status_kehadiran_guru'];
            $telat  = $eval['menit_terlambat'];
            $note   = "[Konfirmasi {$labelPelapor}: Guru hadir di kelas]" . ($catatan !== '' ? " {$catatan}" : '');
        } else {
            $status = 'Tugas Mandiri/Kosong';
            $telat  = 0;
            $note   = "[Konfirmasi {$labelPelapor}: Kelas kosong / guru belum hadir]" . ($catatan !== '' ? " {$catatan}" : '');
        }

        if ($existing) {
            $pdo->prepare(
                'UPDATE presensi_mengajar_guru
                 SET status_kehadiran_guru = ?, menit_terlambat = ?, catatan_piket = ?, diinput_oleh = ?
                 WHERE id = ?'
            )->execute([$status, $telat, $note, $userId, (int)$existing['id']]);
        } else {
            $pdo->prepare(
                'INSERT INTO presensi_mengajar_guru
                    (jadwal_id, guru_id, kelas_id, mapel_id, tanggal, jam_ke,
                     waktu_scan_masuk, status_kehadiran_guru, menit_terlambat, catatan_piket, diinput_oleh)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)'
            )->execute([
                (int)$jd['id'], (int)$jd['guru_id'], $kelasId, (int)$jd['mapel_id'],
                $today, $jd['jam_ke'], $status, $telat, $note, $userId
            ]);
        }

        $msg = $kondisi === 'hadir'
            ? 'Konfirmasi kehadiran guru berhasil dicatat.'
            : 'Laporan kelas kosong berhasil dikirim ke Piket & Wakasek Kurikulum.';
        json_response(['ok' => true, 'message' => $msg]);
    }

    // Lapor Kendala Fasilitas Kelas (langsung masuk ke Dashboard Wakasek Sarpras)
    if ($action === 'lapor_sarpras') {
        if ($kelasId <= 0) {
            json_response(['ok' => false, 'message' => 'Kelas Anda belum terdaftar.'], 422);
        }
        $urgensi   = trim((string)($_POST['tingkat_urgensi'] ?? 'Sedang'));
        $deskripsi = trim((string)($_POST['deskripsi_masalah'] ?? ''));

        if (!in_array($urgensi, ['Rendah', 'Sedang', 'Tinggi', 'Kritis'], true)) {
            $urgensi = 'Sedang';
        }
        if ($deskripsi === '') {
            json_response(['ok' => false, 'message' => 'Deskripsi kerusakan fasilitas wajib diisi.'], 422);
        }

        $fotoName = null;
        if (!empty($_FILES['foto_bukti']) && $_FILES['foto_bukti']['error'] !== UPLOAD_ERR_NO_FILE) {
            $fotoName = save_masalah_photo($_FILES['foto_bukti']);
        }

        $stIns = $pdo->prepare(
            "INSERT INTO permasalahan_kelas
                (tanggal, kelas_id, guru_id, siswa_id, kategori_masalah, tingkat_urgensi, deskripsi_masalah, foto_bukti, status_penanganan)
             VALUES (?, ?, ?, ?, 'Sarana & Prasarana', ?, ?, ?, 'Baru')"
        );
        $stIns->execute([$today, $kelasId, $userId, $siswaId, $urgensi, $deskripsi, $fotoName]);

        json_response([
            'ok'      => true,
            'id'      => (int)$pdo->lastInsertId(),
            'message' => 'Laporan kendala fasilitas kelas berhasil dikirim ke Wakasek Sarana & Prasarana.',
        ]);
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
