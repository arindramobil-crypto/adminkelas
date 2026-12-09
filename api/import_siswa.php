<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['admin', 'kurikulum', 'kesiswaan']);

// Unduh template CSV
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_siswa.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nis', 'nama_siswa', 'jenis_kelamin', 'nama_kelas', 'status_aktif', 'no_wa_ortu']);
    fputcsv($out, ['2026001', 'Budi Santoso', 'L', 'X TKJ 1', '1', '081234567890']);
    fputcsv($out, ['2026002', 'Siti Aminah', 'P', 'X TKJ 1', '1', '081298765432']);
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_response(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
}

if (empty($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
    json_response(['ok' => false, 'message' => 'File CSV wajib dipilih dan berhasil diunggah.'], 422);
}

$f = $_FILES['file_csv'];
if ($f['size'] > 5 * 1024 * 1024) {
    json_response(['ok' => false, 'message' => 'Ukuran file CSV maksimal 5 MB.'], 422);
}

$ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt'], true)) {
    json_response(['ok' => false, 'message' => 'Format file harus .csv (simpan Excel sebagai CSV UTF-8 / Comma Delimited).'], 422);
}

$defaultKelasId = (int)($_POST['default_kelas_id'] ?? 0);
$pdo = db();

// Peta nama_kelas (lowercase) => id
$kelasMap = [];
foreach ($pdo->query('SELECT id, nama_kelas FROM kelas')->fetchAll() as $k) {
    $kelasMap[mb_strtolower(trim($k['nama_kelas']))] = (int)$k['id'];
}
if ($defaultKelasId > 0 && !in_array($defaultKelasId, $kelasMap, true)) {
    $defaultKelasId = 0;
}

$fh = fopen($f['tmp_name'], 'r');
if (!$fh) {
    json_response(['ok' => false, 'message' => 'Tidak dapat membaca file CSV.'], 500);
}

// Baca baris pertama untuk deteksi BOM & delimiter (koma vs titik koma Excel ID)
$firstLine = fgets($fh);
if ($firstLine === false) {
    fclose($fh);
    json_response(['ok' => false, 'message' => 'File CSV kosong.'], 422);
}
$firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
$delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

rewind($fh);

$inserted = 0;
$updated  = 0;
$skipped  = 0;
$errors   = [];
$lineNo   = 0;

$stCheck = $pdo->prepare('SELECT id FROM siswa WHERE nis = ?');
$stIns   = $pdo->prepare(
    'INSERT INTO siswa (nis, nama_siswa, jenis_kelamin, kelas_id, status_aktif, no_wa_ortu) VALUES (?, ?, ?, ?, ?, ?)'
);
$stUpd   = $pdo->prepare(
    'UPDATE siswa SET nama_siswa = ?, jenis_kelamin = ?, kelas_id = ?, status_aktif = ?, no_wa_ortu = ? WHERE id = ?'
);

$pdo->beginTransaction();
try {
    while (($cols = fgetcsv($fh, 0, $delimiter)) !== false) {
        $lineNo++;
        if ($lineNo === 1 && isset($cols[0])) {
            $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$cols[0]);
        }

        // Lewati baris kosong
        if (count(array_filter($cols, fn($c) => trim((string)$c) !== '')) === 0) {
            continue;
        }

        $nis  = trim((string)($cols[0] ?? ''));
        $nama = trim((string)($cols[1] ?? ''));
        $jk   = strtoupper(trim((string)($cols[2] ?? '')));
        $kls  = trim((string)($cols[3] ?? ''));
        $stat = trim((string)($cols[4] ?? '1'));
        $wa   = preg_replace('/[^0-9+]/', '', trim((string)($cols[5] ?? '')));
        $wa   = $wa !== '' ? mb_substr($wa, 0, 20) : null;

        // Lewati baris header jika baris pertama berupa nama kolom
        if ($lineNo === 1 && in_array(mb_strtolower($nis), ['nis', 'nisn', 'nomor induk'], true)) {
            continue;
        }

        if ($nis === '' || $nama === '') {
            $skipped++;
            if (count($errors) < 10) $errors[] = "Baris $lineNo: NIS dan Nama Siswa wajib diisi.";
            continue;
        }

        // Normalisasi jenis kelamin (terima L/P atau Laki-laki/Perempuan)
        if (str_starts_with($jk, 'L')) $jk = 'L';
        elseif (str_starts_with($jk, 'P')) $jk = 'P';
        if (!in_array($jk, ['L', 'P'], true)) {
            $skipped++;
            if (count($errors) < 10) $errors[] = "Baris $lineNo ($nis): Jenis kelamin harus L atau P.";
            continue;
        }

        $kelasId = null;
        if ($kls !== '') {
            $key = mb_strtolower($kls);
            if (isset($kelasMap[$key])) {
                $kelasId = $kelasMap[$key];
            } else {
                $skipped++;
                if (count($errors) < 10) $errors[] = "Baris $lineNo ($nis): Kelas \"$kls\" tidak ditemukan di Data Kelas.";
                continue;
            }
        } elseif ($defaultKelasId > 0) {
            $kelasId = $defaultKelasId;
        }

        $aktif = in_array(mb_strtolower($stat), ['0', 'nonaktif', 'tidak', 'false'], true) ? 0 : 1;

        $stCheck->execute([$nis]);
        $existId = $stCheck->fetchColumn();
        if ($existId) {
            $stUpd->execute([mb_substr($nama, 0, 100), $jk, $kelasId, $aktif, $wa, (int)$existId]);
            $updated++;
        } else {
            $stIns->execute([mb_substr($nis, 0, 30), mb_substr($nama, 0, 100), $jk, $kelasId, $aktif, $wa]);
            $inserted++;
        }
    }
    $pdo->commit();
} catch (Throwable $t) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($fh);
    error_log($t->getMessage());
    json_response(['ok' => false, 'message' => 'Gagal memproses impor CSV.'], 500);
}
fclose($fh);

json_response([
    'ok'       => true,
    'inserted' => $inserted,
    'updated'  => $updated,
    'skipped'  => $skipped,
    'errors'   => $errors,
    'message'  => "Impor selesai: $inserted ditambahkan, $updated diperbarui, $skipped dilewati.",
]);
