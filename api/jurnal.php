<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';
require_once __DIR__ . '/../config/sekolah.php';
require_once __DIR__ . '/../includes/WhatsappService.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$user = current_user();
if (!$user || $user['role'] !== 'guru') {
    json_response(['ok' => false, 'message' => 'Akses khusus guru.'], 403);
}

$pdo       = db();
$guruId    = (int)$user['id'];
$action    = $_GET['action'] ?? ($_POST['action'] ?? '');
$uploadDir = realpath(__DIR__ . '/../uploads/dokumentasi') ?: (__DIR__ . '/../uploads/dokumentasi');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if (is_array($raw)) {
        if ($action === '') {
            $action = (string)($raw['action'] ?? '');
        }
        $_POST = array_merge($_POST, $raw);
    }
}

/**
 * Simpan & kompres foto dokumentasi di sisi server bila ekstensi GD tersedia
 * (sebagai pengaman tambahan selain kompresi Canvas di browser).
 */
function save_compressed_photo(array $file, string $uploadDir): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'message' => 'Gagal mengunggah file foto.'], 422);
    }
    if ($file['size'] > 8 * 1024 * 1024) {
        json_response(['ok' => false, 'message' => 'Ukuran file foto terlalu besar (maks 8 MB sebelum kompresi).'], 422);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        json_response(['ok' => false, 'message' => 'Format foto harus JPG, PNG, atau WEBP.'], 422);
    }

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $baseName = 'jurnal_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));

    // Kompresi ulang via GD jika ekstensi aktif (resize maks 1280px, kualitas JPEG 75)
    if (extension_loaded('gd')) {
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
            'image/png'  => @imagecreatefrompng($file['tmp_name']),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false,
            default      => false,
        };
        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $maxDim = 1280;
            if ($w > $maxDim || $h > $maxDim) {
                $ratio = min($maxDim / $w, $maxDim / $h);
                $nw = max(1, (int)round($w * $ratio));
                $nh = max(1, (int)round($h * $ratio));
            } else {
                $nw = $w;
                $nh = $h;
            }
            $dst = imagecreatetruecolor($nw, $nh);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefill($dst, 0, 0, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $fileName = $baseName . '.jpg';
            $ok = imagejpeg($dst, $uploadDir . DIRECTORY_SEPARATOR . $fileName, 75);
            imagedestroy($src);
            imagedestroy($dst);
            if ($ok) {
                return $fileName;
            }
        }
    }

    // Fallback tanpa GD
    $fileName = $baseName . '.' . $extMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $fileName)) {
        json_response(['ok' => false, 'message' => 'Tidak dapat menyimpan file foto di server.'], 500);
    }
    return $fileName;
}

try {
    if ($action === 'meta') {
        $kelas = $pdo->query('SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();
        $mapel = $pdo->query('SELECT id, kode_mapel, nama_mapel FROM mapel ORDER BY nama_mapel')->fetchAll();
        json_response(['ok' => true, 'kelas' => $kelas, 'mapel' => $mapel]);
    }

    if ($action === 'siswa') {
        $kelasId = (int)($_GET['kelas_id'] ?? 0);
        if ($kelasId <= 0) {
            json_response(['ok' => true, 'data' => []]);
        }
        $st = $pdo->prepare(
            'SELECT id, nis, nama_siswa, jenis_kelamin
             FROM siswa
             WHERE kelas_id = ? AND status_aktif = 1
             ORDER BY nama_siswa ASC'
        );
        $st->execute([$kelasId]);
        json_response(['ok' => true, 'data' => $st->fetchAll()]);
    }

    if ($action === 'scan_check') {
        $jadwalId = (int)($_GET['jadwal_id'] ?? 0);
        $tanggal  = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        $jamKe    = trim((string)($_GET['jam_ke'] ?? ''));
        $kelasId  = (int)($_GET['kelas_id'] ?? 0);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }

        $jadwal   = kbm_find_jadwal($pdo, $jadwalId > 0 ? $jadwalId : null, $tanggal, $jamKe, $kelasId);
        $jamMulai = $jadwal['jam_mulai'] ?? null;
        $eval     = kbm_evaluasi_keterlambatan($tanggal, $jamMulai);

        $existingPiket = null;
        $chkJamKe   = $jamKe !== '' ? $jamKe : ($jadwal['jam_ke'] ?? '');
        $chkKelasId = $kelasId > 0 ? $kelasId : (int)($jadwal['kelas_id'] ?? 0);
        if ($chkJamKe !== '' && $chkKelasId > 0) {
            $stEx = $pdo->prepare(
                'SELECT p.id, p.status_kehadiran_guru, p.menit_terlambat, p.waktu_scan_masuk,
                        p.guru_pengganti_id, p.catatan_piket, up.nama_lengkap AS guru_pengganti_nama
                 FROM presensi_mengajar_guru p
                 LEFT JOIN users up ON up.id = p.guru_pengganti_id
                 WHERE p.tanggal = ? AND p.jam_ke = ? AND p.kelas_id = ?
                 LIMIT 1'
            );
            $stEx->execute([$tanggal, $chkJamKe, $chkKelasId]);
            $existingPiket = $stEx->fetch() ?: null;
        }

        json_response([
            'ok'             => true,
            'server_time'    => $eval['waktu_scan_masuk'],
            'jadwal'         => $jadwal ? [
                'id'          => (int)$jadwal['id'],
                'hari'        => $jadwal['hari'],
                'jam_ke'      => $jadwal['jam_ke'],
                'jam_mulai'   => substr((string)$jadwal['jam_mulai'], 0, 5),
                'jam_selesai' => substr((string)$jadwal['jam_selesai'], 0, 5),
                'kelas_id'    => (int)$jadwal['kelas_id'],
                'mapel_id'    => (int)$jadwal['mapel_id'],
                'guru_id'     => (int)$jadwal['guru_id'],
            ] : null,
            'evaluasi'       => $eval,
            'existing_piket' => $existingPiket,
        ]);
    }

    if ($action === 'list') {
        $bulan = $_GET['bulan'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = date('Y-m');
        }
        $st = $pdo->prepare(
            "SELECT j.id, j.tanggal, j.jam_ke, j.kelas_id, j.mapel_id, j.materi_pokok,
                    j.kegiatan_pembelajaran, j.catatan_kejadian, j.dokumentasi_foto,
                    k.nama_kelas, m.kode_mapel, m.nama_mapel,
                    pmg.waktu_scan_masuk, pmg.status_kehadiran_guru, pmg.menit_terlambat,
                    pmg.lokasi_kelas_gps, up.nama_lengkap AS guru_pengganti_nama,
                    SUM(CASE WHEN ps.status = 'H' THEN 1 ELSE 0 END) AS jml_h,
                    SUM(CASE WHEN ps.status = 'S' THEN 1 ELSE 0 END) AS jml_s,
                    SUM(CASE WHEN ps.status = 'I' THEN 1 ELSE 0 END) AS jml_i,
                    SUM(CASE WHEN ps.status = 'A' THEN 1 ELSE 0 END) AS jml_a,
                    SUM(CASE WHEN ps.status = 'B' THEN 1 ELSE 0 END) AS jml_b
             FROM jurnal_kelas j
             JOIN kelas k ON k.id = j.kelas_id
             JOIN mapel m ON m.id = j.mapel_id
             LEFT JOIN presensi_mengajar_guru pmg ON pmg.jurnal_id = j.id
             LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
             LEFT JOIN presensi_siswa ps ON ps.jurnal_id = j.id
             WHERE j.guru_id = ? AND j.tanggal LIKE ?
             GROUP BY j.id
             ORDER BY j.tanggal DESC, j.jam_ke ASC"
        );
        $st->execute([$guruId, $bulan . '-%']);
        json_response(['ok' => true, 'bulan' => $bulan, 'data' => $st->fetchAll()]);
    }

    if ($action === 'get') {
        $id = (int)($_GET['id'] ?? 0);
        $st = $pdo->prepare(
            'SELECT j.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                    pmg.jadwal_id, pmg.waktu_scan_masuk, pmg.status_kehadiran_guru,
                    pmg.menit_terlambat, pmg.lokasi_kelas_gps, pmg.catatan_piket,
                    up.nama_lengkap AS guru_pengganti_nama
             FROM jurnal_kelas j
             JOIN kelas k ON k.id = j.kelas_id
             JOIN mapel m ON m.id = j.mapel_id
             LEFT JOIN presensi_mengajar_guru pmg ON pmg.jurnal_id = j.id
             LEFT JOIN users up ON up.id = pmg.guru_pengganti_id
             WHERE j.id = ? AND j.guru_id = ?'
        );
        $st->execute([$id, $guruId]);
        $jurnal = $st->fetch();
        if (!$jurnal) {
            json_response(['ok' => false, 'message' => 'Jurnal tidak ditemukan.'], 404);
        }

        $ps = $pdo->prepare(
            'SELECT s.id AS siswa_id, s.nis, s.nama_siswa, s.jenis_kelamin,
                    COALESCE(p.status, "H") AS status, COALESCE(p.keterangan, "") AS keterangan
             FROM siswa s
             LEFT JOIN presensi_siswa p ON p.siswa_id = s.id AND p.jurnal_id = ?
             WHERE s.kelas_id = ? AND (s.status_aktif = 1 OR p.id IS NOT NULL)
             ORDER BY s.nama_siswa ASC'
        );
        $ps->execute([$id, $jurnal['kelas_id']]);
        json_response(['ok' => true, 'data' => $jurnal, 'presensi' => $ps->fetchAll()]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT dokumentasi_foto FROM jurnal_kelas WHERE id = ? AND guru_id = ?');
        $st->execute([$id, $guruId]);
        $row = $st->fetch();
        if (!$row) {
            json_response(['ok' => false, 'message' => 'Jurnal tidak ditemukan.'], 404);
        }
        // Hapus presensi mengajar otomatis (Hadir/Terlambat) agar tidak tersisa data yatim;
        // status piket (Digantikan/Tugas Mandiri) tetap dipertahankan.
        $pdo->prepare("DELETE FROM presensi_mengajar_guru WHERE jurnal_id = ? AND status_kehadiran_guru IN ('Hadir Mengajar','Terlambat')")->execute([$id]);
        $pdo->prepare('DELETE FROM jurnal_kelas WHERE id = ? AND guru_id = ?')->execute([$id, $guruId]);
        if (!empty($row['dokumentasi_foto'])) {
            $oldFile = $uploadDir . DIRECTORY_SEPARATOR . basename($row['dokumentasi_foto']);
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        json_response(['ok' => true, 'message' => 'Jurnal berhasil dihapus.']);
    }

    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $jadwalId = (int)($_POST['jadwal_id'] ?? 0);
        $tanggal  = trim((string)($_POST['tanggal'] ?? ''));
        $jamKe    = trim((string)($_POST['jam_ke'] ?? ''));
        $kelasId  = (int)($_POST['kelas_id'] ?? 0);
        $mapelId  = (int)($_POST['mapel_id'] ?? 0);
        $materi   = trim((string)($_POST['materi_pokok'] ?? ''));
        $kegiatan = trim((string)($_POST['kegiatan_pembelajaran'] ?? ''));
        $catatan  = trim((string)($_POST['catatan_kejadian'] ?? ''));
        $gps      = kbm_sanitize_gps(isset($_POST['lokasi_kelas_gps']) ? (string)$_POST['lokasi_kelas_gps'] : null);
        $scanIn   = kbm_normalize_scan_time(isset($_POST['waktu_scan_masuk']) ? (string)$_POST['waktu_scan_masuk'] : null);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            json_response(['ok' => false, 'message' => 'Tanggal tidak valid.'], 422);
        }
        if ($jamKe === '' || mb_strlen($jamKe) > 20) {
            json_response(['ok' => false, 'message' => 'Jam pelajaran ke- wajib diisi (maks 20 karakter).'], 422);
        }
        if ($kelasId <= 0 || $mapelId <= 0) {
            json_response(['ok' => false, 'message' => 'Kelas dan mata pelajaran wajib dipilih.'], 422);
        }
        if ($materi === '') {
            json_response(['ok' => false, 'message' => 'Materi pokok wajib diisi.'], 422);
        }

        $presensiRaw = $_POST['presensi'] ?? '[]';
        $presensiArr = is_string($presensiRaw) ? json_decode($presensiRaw, true) : $presensiRaw;
        if (!is_array($presensiArr)) {
            json_response(['ok' => false, 'message' => 'Format data presensi siswa tidak valid.'], 422);
        }

        $oldFoto = null;
        if ($id > 0) {
            $chk = $pdo->prepare('SELECT id, dokumentasi_foto FROM jurnal_kelas WHERE id = ? AND guru_id = ?');
            $chk->execute([$id, $guruId]);
            $existing = $chk->fetch();
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Jurnal tidak ditemukan atau bukan milik Anda.'], 404);
            }
            $oldFoto = $existing['dokumentasi_foto'];
        }

        $newFoto = null;
        if (!empty($_FILES['dokumentasi_foto']) && $_FILES['dokumentasi_foto']['error'] !== UPLOAD_ERR_NO_FILE) {
            $newFoto = save_compressed_photo($_FILES['dokumentasi_foto'], $uploadDir);
        }

        // Database Transaction: simpan jurnal_kelas & presensi_siswa secara atomik
        $pdo->beginTransaction();
        try {
            $fotoToSave = $newFoto ?? $oldFoto;
            if ($id > 0) {
                $st = $pdo->prepare(
                    'UPDATE jurnal_kelas
                     SET tanggal = ?, jam_ke = ?, kelas_id = ?, mapel_id = ?,
                         materi_pokok = ?, kegiatan_pembelajaran = ?, catatan_kejadian = ?, dokumentasi_foto = ?
                     WHERE id = ? AND guru_id = ?'
                );
                $st->execute([
                    $tanggal, $jamKe, $kelasId, $mapelId,
                    mb_substr($materi, 0, 255),
                    $kegiatan !== '' ? $kegiatan : null,
                    $catatan !== '' ? $catatan : null,
                    $fotoToSave,
                    $id, $guruId
                ]);
                $jurnalId = $id;
                $pdo->prepare('DELETE FROM presensi_siswa WHERE jurnal_id = ?')->execute([$jurnalId]);
            } else {
                $st = $pdo->prepare(
                    'INSERT INTO jurnal_kelas
                        (tanggal, jam_ke, kelas_id, mapel_id, guru_id, materi_pokok, kegiatan_pembelajaran, catatan_kejadian, dokumentasi_foto)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $st->execute([
                    $tanggal, $jamKe, $kelasId, $mapelId, $guruId,
                    mb_substr($materi, 0, 255),
                    $kegiatan !== '' ? $kegiatan : null,
                    $catatan !== '' ? $catatan : null,
                    $fotoToSave
                ]);
                $jurnalId = (int)$pdo->lastInsertId();
            }

            if (count($presensiArr) > 0) {
                $insPs = $pdo->prepare(
                    'INSERT INTO presensi_siswa (jurnal_id, siswa_id, status, keterangan) VALUES (?, ?, ?, ?)'
                );
                $validStatus = ['H', 'S', 'I', 'A', 'B'];
                foreach ($presensiArr as $item) {
                    $sid = (int)($item['siswa_id'] ?? 0);
                    $stt = strtoupper(trim((string)($item['status'] ?? 'H')));
                    $ket = trim((string)($item['keterangan'] ?? ''));
                    if ($sid <= 0 || !in_array($stt, $validStatus, true)) {
                        continue;
                    }
                    $insPs->execute([$jurnalId, $sid, $stt, $ket !== '' ? mb_substr($ket, 0, 255) : null]);
                }
            }

            // Sinkronisasi Presensi Mengajar Guru & Deteksi Keterlambatan Otomatis (> 15 menit dari jam_mulai)
            $matchedJadwal  = kbm_find_jadwal($pdo, $jadwalId > 0 ? $jadwalId : null, $tanggal, $jamKe, $kelasId);
            $matchedJadwalId = $matchedJadwal ? (int)$matchedJadwal['id'] : null;
            $jamMulaiJadwal = $matchedJadwal['jam_mulai'] ?? null;

            $stPmg = $pdo->prepare(
                'SELECT id, waktu_scan_masuk, status_kehadiran_guru, menit_terlambat, guru_pengganti_id, lokasi_kelas_gps
                 FROM presensi_mengajar_guru
                 WHERE jurnal_id = ? OR (tanggal = ? AND jam_ke = ? AND kelas_id = ?)
                 LIMIT 1'
            );
            $stPmg->execute([$jurnalId, $tanggal, $jamKe, $kelasId]);
            $existingPmg = $stPmg->fetch();

            // Saat edit jurnal yang sudah ada, pertahankan waktu_scan_masuk awal agar audit akurat
            $effectiveScan = ($id > 0 && !empty($existingPmg['waktu_scan_masuk']))
                ? (string)$existingPmg['waktu_scan_masuk']
                : $scanIn;

            $evalKbm = kbm_evaluasi_keterlambatan($tanggal, $jamMulaiJadwal, $effectiveScan);
            $statusKbm = $evalKbm['status_kehadiran_guru'];
            $menitTelat = $evalKbm['menit_terlambat'];

            if ($existingPmg) {
                // Jika sudah ditandai Digantikan Guru Piket oleh admin/piket, pertahankan status piketnya
                if ($existingPmg['status_kehadiran_guru'] === 'Digantikan Guru Piket') {
                    $statusKbm  = 'Digantikan Guru Piket';
                    $menitTelat = (int)$existingPmg['menit_terlambat'];
                }
                $gpsSave = $gps ?? ($existingPmg['lokasi_kelas_gps'] ?: null);
                $updPmg = $pdo->prepare(
                    'UPDATE presensi_mengajar_guru
                     SET jurnal_id = ?, jadwal_id = ?, guru_id = ?, kelas_id = ?, mapel_id = ?,
                         tanggal = ?, jam_ke = ?, waktu_scan_masuk = ?, status_kehadiran_guru = ?,
                         menit_terlambat = ?, lokasi_kelas_gps = ?, diinput_oleh = ?
                     WHERE id = ?'
                );
                $updPmg->execute([
                    $jurnalId, $matchedJadwalId, $guruId, $kelasId, $mapelId,
                    $tanggal, $jamKe, $effectiveScan, $statusKbm,
                    $menitTelat, $gpsSave, $guruId,
                    (int)$existingPmg['id']
                ]);
            } else {
                $insPmg = $pdo->prepare(
                    'INSERT INTO presensi_mengajar_guru
                        (jurnal_id, jadwal_id, guru_id, kelas_id, mapel_id, tanggal, jam_ke,
                         waktu_scan_masuk, status_kehadiran_guru, menit_terlambat, lokasi_kelas_gps, diinput_oleh)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insPmg->execute([
                    $jurnalId, $matchedJadwalId, $guruId, $kelasId, $mapelId, $tanggal, $jamKe,
                    $effectiveScan, $statusKbm, $menitTelat, $gps, $guruId
                ]);
            }

            // Opsional: Simpan Laporan Permasalahan Kelas jika guru mencentang opsi lapor masalah
            if (!empty($_POST['lapor_masalah'])) {
                $mKat  = trim((string)($_POST['masalah_kategori'] ?? 'Disiplin/Perilaku Siswa'));
                $mUrg  = trim((string)($_POST['masalah_urgensi'] ?? 'Sedang'));
                $mSid  = (int)($_POST['masalah_siswa_id'] ?? 0);
                $mDesc = trim((string)($_POST['masalah_deskripsi'] ?? ''));
                if ($mDesc === '') {
                    $mDesc = $catatan;
                }
                $validKat = [
                    'Kedisiplinan/Sikap Siswa',
                    'Keterlambatan/Bolos Jam Pelajaran',
                    'Kesulitan Belajar',
                    'Sarana & Prasarana',
                    'Kebersihan/Lingkungan',
                    'Lainnya',
                    'Disiplin/Perilaku Siswa',
                    'Akademik/Pembelajaran',
                    'Sarana & Prasarana Kelas',
                ];
                $validUrg = ['Rendah','Sedang','Tinggi','Kritis'];
                if ($mDesc !== '' && in_array($mKat, $validKat, true) && in_array($mUrg, $validUrg, true)) {
                    // Cegah duplikat bila form disimpan ulang (mode edit)
                    $dupChk = $pdo->prepare('SELECT id FROM permasalahan_kelas WHERE jurnal_id = ? AND guru_id = ? AND deskripsi_masalah = ? LIMIT 1');
                    $dupChk->execute([$jurnalId, $guruId, $mDesc]);
                    if (!$dupChk->fetchColumn()) {
                        $insMs = $pdo->prepare(
                            'INSERT INTO permasalahan_kelas
                                (jurnal_id, tanggal, kelas_id, guru_id, siswa_id, kategori_masalah, tingkat_urgensi, deskripsi_masalah, status_penanganan)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Baru")'
                        );
                        $insMs->execute([$jurnalId, $tanggal, $kelasId, $guruId, $mSid > 0 ? $mSid : null, $mKat, $mUrg, $mDesc]);
                    }
                }
            }

            $pdo->commit();

            if ($newFoto !== null && !empty($oldFoto)) {
                $oldPath = $uploadDir . DIRECTORY_SEPARATOR . basename($oldFoto);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            // Notifikasi WhatsApp otomatis ke orang tua (hanya saat simpan jurnal baru agar edit tidak spam)
            $waSent = 0;
            if ($id === 0) {
                try {
                    $sekolah = get_sekolah();
                    if (!empty($sekolah['wa_aktif']) && !empty($sekolah['wa_api_url'])) {
                        $triggerStr = (string)($sekolah['wa_status_trigger'] ?? 'A');
                        $triggers   = array_values(array_intersect(['A', 'S', 'I', 'B'], explode(',', $triggerStr)));
                        if (empty($triggers)) $triggers = ['A'];
                        if (in_array('A', $triggers, true) && !in_array('B', $triggers, true)) {
                            $triggers[] = 'B';
                        }

                        $ph = implode(',', array_fill(0, count($triggers), '?'));
                        $stTarget = $pdo->prepare(
                            "SELECT s.nama_siswa, s.no_wa_ortu, ps.status, ps.keterangan
                             FROM presensi_siswa ps
                             JOIN siswa s ON s.id = ps.siswa_id
                             WHERE ps.jurnal_id = ? AND ps.status IN ($ph)
                               AND s.no_wa_ortu IS NOT NULL AND TRIM(s.no_wa_ortu) != ''"
                        );
                        $stTarget->execute(array_merge([$jurnalId], $triggers));
                        $targets = $stTarget->fetchAll();

                        if (count($targets) > 0) {
                            $stInfo = $pdo->prepare(
                                'SELECT k.nama_kelas, m.nama_mapel
                                 FROM jurnal_kelas j
                                 JOIN kelas k ON k.id = j.kelas_id
                                 JOIN mapel m ON m.id = j.mapel_id
                                 WHERE j.id = ?'
                            );
                            $stInfo->execute([$jurnalId]);
                            $info = $stInfo->fetch() ?: ['nama_kelas' => '-', 'nama_mapel' => '-'];

                            $statusLabel = ['A' => 'Alpa (Tanpa Keterangan)', 'S' => 'Sakit', 'I' => 'Izin', 'B' => 'Bolos Jam Pelajaran'];
                            $tglFmt      = date('d/m/Y', strtotime($tanggal));
                            $wa          = new WhatsappService((string)$sekolah['wa_api_url'], (string)($sekolah['wa_api_token'] ?? ''));

                            foreach ($targets as $t) {
                                $stText = $statusLabel[$t['status']] ?? $t['status'];
                                $pesan  = "*NOTIFIKASI PRESENSI SISWA*\n"
                                    . "*" . $sekolah['nama_sekolah'] . "*\n\n"
                                    . "Yth. Orang Tua/Wali dari *" . $t['nama_siswa'] . "*,\n"
                                    . "Berikut informasi kehadiran putra/putri Anda:\n\n"
                                    . "• Tanggal : " . $tglFmt . "\n"
                                    . "• Kelas : " . $info['nama_kelas'] . "\n"
                                    . "• Mata Pelajaran : " . $info['nama_mapel'] . "\n"
                                    . "• Jam Ke- : " . $jamKe . "\n"
                                    . "• Status : *" . $stText . "*\n"
                                    . "• Guru Pengampu : " . $user['nama_lengkap'] . "\n"
                                    . (!empty($t['keterangan']) ? "• Keterangan : " . $t['keterangan'] . "\n" : '')
                                    . "\nTerima kasih atas perhatian Bapak/Ibu.";

                                $resWa = $wa->send((string)$t['no_wa_ortu'], $pesan);
                                if (!empty($resWa['ok'])) {
                                    $waSent++;
                                }
                            }
                        }
                    }
                } catch (Throwable $waEx) {
                    error_log('WA auto-notify error: ' . $waEx->getMessage());
                }
            }

            $kbmNote = $statusKbm === 'Terlambat'
                ? " Status kehadiran mengajar: Terlambat {$menitTelat} menit."
                : " Status kehadiran mengajar: {$statusKbm}.";
            $msgOk = 'Jurnal kelas dan presensi siswa berhasil disimpan.' . $kbmNote
                . ($waSent > 0 ? " ($waSent notifikasi WA terkirim ke orang tua.)" : '');
            json_response([
                'ok'         => true,
                'id'         => $jurnalId,
                'wa_sent'    => $waSent,
                'kbm_status' => [
                    'status_kehadiran_guru' => $statusKbm,
                    'menit_terlambat'       => $menitTelat,
                    'waktu_scan_masuk'      => $effectiveScan,
                    'lokasi_kelas_gps'      => $gps,
                ],
                'message'    => $msgOk,
            ]);
        } catch (Throwable $t) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newFoto !== null) {
                $newPath = $uploadDir . DIRECTORY_SEPARATOR . $newFoto;
                if (is_file($newPath)) {
                    @unlink($newPath);
                }
            }
            throw $t;
        }
    }

    json_response(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        $msg = str_contains($ex->getMessage(), 'uk_jurnal_slot')
            ? 'Jurnal untuk tanggal, jam ke-, dan kelas tersebut sudah tercatat.'
            : 'Referensi kelas, mapel, atau siswa tidak valid.';
        json_response(['ok' => false, 'message' => $msg], 409);
    }
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
