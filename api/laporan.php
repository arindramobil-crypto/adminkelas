<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth_check.php';

$user = api_require_roles(['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek', 'guru']);

$pdo     = db();
$sekolah = require __DIR__ . '/../config/sekolah.php';
$isAdmin = has_role($user, ['admin', 'kurikulum', 'kesiswaan', 'bk', 'sarpras', 'kepsek']);
$userId  = (int)$user['id'];

// Cek apakah guru yang login adalah Wali Kelas
$stWali = $pdo->prepare('SELECT id, nama_kelas FROM kelas WHERE wali_kelas_id = ? ORDER BY nama_kelas');
$stWali->execute([$userId]);
$kelasWali   = $stWali->fetchAll();
$kelasWaliIds = array_map(fn($r) => (int)$r['id'], $kelasWali);
$isWaliKelas = !$isAdmin && count($kelasWaliIds) > 0;

$type   = $_GET['type'] ?? '';
$format = $_GET['format'] ?? 'json';
$bulan  = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}

function xls_esc(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function output_xls(string $filename, string $title, string $subtitle, string $tableHtml): never
{
    $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
        . 'body{font-family:Arial,sans-serif;font-size:11pt;}'
        . 'table{border-collapse:collapse;width:100%;}'
        . 'th,td{border:1px solid #333;padding:4px 6px;vertical-align:middle;}'
        . 'th{background:#e9ecef;font-weight:bold;text-align:center;}'
        . '.txt{mso-number-format:"\@";}'
        . '.num{text-align:center;}'
        . '</style></head><body>'
        . '<h3 style="margin:0 0 4px 0">' . xls_esc($title) . '</h3>'
        . '<p style="margin:0 0 10px 0;font-size:10pt">' . xls_esc($subtitle) . '</p>'
        . $tableHtml
        . '</body></html>';
    exit;
}

try {
    if ($type === 'meta') {
        if ($isWaliKelas) {
            $stK = $pdo->prepare(
                'SELECT k.id, k.nama_kelas, k.wali_kelas_id, u.nama_lengkap AS wali_nama, u.nip_nis AS wali_nip
                 FROM kelas k LEFT JOIN users u ON u.id = k.wali_kelas_id
                 WHERE k.wali_kelas_id = ? ORDER BY k.nama_kelas'
            );
            $stK->execute([$userId]);
            $kelas = $stK->fetchAll();
        } else {
            $kelas = $pdo->query(
                'SELECT k.id, k.nama_kelas, k.wali_kelas_id, u.nama_lengkap AS wali_nama, u.nip_nis AS wali_nip
                 FROM kelas k LEFT JOIN users u ON u.id = k.wali_kelas_id ORDER BY k.nama_kelas'
            )->fetchAll();
        }

        $guru = ($isAdmin || $isWaliKelas)
            ? $pdo->query("SELECT id, nama_lengkap FROM users WHERE role = 'guru' ORDER BY nama_lengkap")->fetchAll()
            : [['id' => $userId, 'nama_lengkap' => $user['nama_lengkap']]];

        json_response([
            'ok'            => true,
            'is_admin'      => $isAdmin,
            'is_wali_kelas' => $isWaliKelas,
            'kelas'         => $kelas,
            'guru'          => $guru,
        ]);
    }

    // =========================================================================
    // 1. REKAP PRESENSI SISWA PER KELAS PER BULAN (MATRIKS TANGGAL 1-31)
    // =========================================================================
    if ($type === 'presensi_siswa') {
        $kelasId = (int)($_GET['kelas_id'] ?? 0);
        if (!$isAdmin && $isWaliKelas && $kelasId > 0 && !in_array($kelasId, $kelasWaliIds, true)) {
            json_response(['ok' => false, 'message' => 'Anda hanya dapat mengakses kelas perwalian Anda.'], 403);
        }

        $kelasInfo = null;
        if ($kelasId > 0) {
            $stK = $pdo->prepare(
                'SELECT k.id, k.nama_kelas, u.nama_lengkap AS wali_nama, u.nip_nis AS wali_nip
                 FROM kelas k LEFT JOIN users u ON u.id = k.wali_kelas_id WHERE k.id = ?'
            );
            $stK->execute([$kelasId]);
            $kelasInfo = $stK->fetch() ?: null;
        }

        $daysInMonth = (int)date('t', strtotime($bulan . '-01'));
        $rows = [];

        if ($kelasId > 0) {
            $stSiswa = $pdo->prepare(
                'SELECT id, nis, nama_siswa, jenis_kelamin
                 FROM siswa WHERE kelas_id = ? AND status_aktif = 1
                 ORDER BY nama_siswa ASC'
            );
            $stSiswa->execute([$kelasId]);
            $siswas = $stSiswa->fetchAll();

            // Ambil semua presensi siswa pada kelas & bulan tsb
            $sqlPs = 'SELECT ps.siswa_id, DAY(j.tanggal) AS tgl, ps.status
                      FROM presensi_siswa ps
                      JOIN jurnal_kelas j ON j.id = ps.jurnal_id
                      WHERE j.kelas_id = ? AND j.tanggal LIKE ?';
            $psParams = [$kelasId, $bulan . '-%'];
            if (!$isAdmin && !$isWaliKelas) {
                $sqlPs .= ' AND j.guru_id = ?';
                $psParams[] = $userId;
            }
            $stPs = $pdo->prepare($sqlPs);
            $stPs->execute($psParams);

            // Prioritas status harian jika ada beberapa jam pelajaran dalam 1 hari: A > I > S > H
            $prio = ['H' => 1, 'S' => 2, 'I' => 3, 'A' => 4];
            $matrix = [];
            foreach ($stPs->fetchAll() as $p) {
                $sid = (int)$p['siswa_id'];
                $d   = (int)$p['tgl'];
                $st  = $p['status'];
                if (!isset($matrix[$sid][$d]) || ($prio[$st] ?? 0) > ($prio[$matrix[$sid][$d]] ?? 0)) {
                    $matrix[$sid][$d] = $st;
                }
            }

            foreach ($siswas as $s) {
                $sid  = (int)$s['id'];
                $days = [];
                $h = $sk = $iz = $al = 0;
                for ($d = 1; $d <= 31; $d++) {
                    $code = $matrix[$sid][$d] ?? '';
                    $days[$d] = $code;
                    if ($code === 'H') $h++;
                    elseif ($code === 'S') $sk++;
                    elseif ($code === 'I') $iz++;
                    elseif ($code === 'A') $al++;
                }
                $tot = $h + $sk + $iz + $al;
                $rows[] = [
                    'id'            => $sid,
                    'nis'           => $s['nis'],
                    'nama_siswa'    => $s['nama_siswa'],
                    'jenis_kelamin' => $s['jenis_kelamin'],
                    'days'          => $days,
                    'jml_h'         => $h,
                    'jml_s'         => $sk,
                    'jml_i'         => $iz,
                    'jml_a'         => $al,
                    'total'         => $tot,
                    'persen_hadir'  => $tot > 0 ? round(($h / $tot) * 100, 1) : 0,
                ];
            }
        }

        if ($format === 'xls') {
            $namaKelas = $kelasInfo['nama_kelas'] ?? '-';
            $thDays = '';
            for ($d = 1; $d <= 31; $d++) {
                $thDays .= "<th>$d</th>";
            }
            $tbody = '';
            foreach ($rows as $i => $r) {
                $tdDays = '';
                for ($d = 1; $d <= 31; $d++) {
                    $tdDays .= '<td class="num">' . xls_esc($r['days'][$d]) . '</td>';
                }
                $tbody .= '<tr>'
                    . '<td class="num">' . ($i + 1) . '</td>'
                    . '<td class="txt">' . xls_esc($r['nis']) . '</td>'
                    . '<td>' . xls_esc($r['nama_siswa']) . '</td>'
                    . '<td class="num">' . xls_esc($r['jenis_kelamin']) . '</td>'
                    . $tdDays
                    . '<td class="num">' . $r['jml_h'] . '</td>'
                    . '<td class="num">' . $r['jml_s'] . '</td>'
                    . '<td class="num">' . $r['jml_i'] . '</td>'
                    . '<td class="num">' . $r['jml_a'] . '</td>'
                    . '<td class="num">' . $r['persen_hadir'] . '%</td>'
                    . '</tr>';
            }
            $tbl = '<table><thead><tr>'
                . '<th>No</th><th>NIS</th><th>Nama Siswa</th><th>L/P</th>'
                . $thDays
                . '<th>H</th><th>S</th><th>I</th><th>A</th><th>% Hadir</th>'
                . '</tr></thead><tbody>' . $tbody . '</tbody></table>';
            output_xls(
                "rekap_presensi_siswa_{$namaKelas}_{$bulan}.xls",
                $sekolah['nama_sekolah'] . ' — Rekapitulasi Presensi Siswa',
                "Kelas: $namaKelas | Bulan: $bulan",
                $tbl
            );
        }

        json_response([
            'ok'            => true,
            'bulan'         => $bulan,
            'days_in_month' => $daysInMonth,
            'kelas'         => $kelasInfo,
            'data'          => $rows,
        ]);
    }

    // =========================================================================
    // 2. REKAPITULASI JURNAL MENGAJAR GURU (FILTER GURU, KELAS, RENTANG TANGGAL)
    // =========================================================================
    if ($type === 'jurnal') {
        $kelasId   = (int)($_GET['kelas_id'] ?? 0);
        $guruFlt   = ($isAdmin || $isWaliKelas) ? (int)($_GET['guru_id'] ?? 0) : $userId;
        $tglMulai  = $_GET['tgl_mulai'] ?? date('Y-m-01');
        $tglSelesai = $_GET['tgl_selesai'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai)) $tglMulai = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSelesai)) $tglSelesai = date('Y-m-d');

        $where  = ['j.tanggal BETWEEN ? AND ?'];
        $params = [$tglMulai, $tglSelesai];

        if ($isWaliKelas && !$isAdmin) {
            if ($kelasId > 0) {
                if (!in_array($kelasId, $kelasWaliIds, true)) {
                    json_response(['ok' => false, 'message' => 'Kelas bukan kelas perwalian Anda.'], 403);
                }
                $where[]  = 'j.kelas_id = ?';
                $params[] = $kelasId;
            } else {
                $ph = implode(',', array_fill(0, count($kelasWaliIds), '?'));
                $where[] = "(j.kelas_id IN ($ph) OR j.guru_id = ?)";
                foreach ($kelasWaliIds as $kid) $params[] = $kid;
                $params[] = $userId;
            }
        } elseif ($kelasId > 0) {
            $where[]  = 'j.kelas_id = ?';
            $params[] = $kelasId;
        }

        if ($guruFlt > 0) {
            $where[]  = 'j.guru_id = ?';
            $params[] = $guruFlt;
        }

        $st = $pdo->prepare(
            "SELECT j.id, j.tanggal, j.jam_ke, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                    u.nama_lengkap AS nama_guru, j.materi_pokok, j.kegiatan_pembelajaran,
                    j.catatan_kejadian, j.dokumentasi_foto,
                    SUM(CASE WHEN ps.status = 'H' THEN 1 ELSE 0 END) AS jml_h,
                    SUM(CASE WHEN ps.status = 'S' THEN 1 ELSE 0 END) AS jml_s,
                    SUM(CASE WHEN ps.status = 'I' THEN 1 ELSE 0 END) AS jml_i,
                    SUM(CASE WHEN ps.status = 'A' THEN 1 ELSE 0 END) AS jml_a
             FROM jurnal_kelas j
             JOIN kelas k ON k.id = j.kelas_id
             JOIN mapel m ON m.id = j.mapel_id
             JOIN users u ON u.id = j.guru_id
             LEFT JOIN presensi_siswa ps ON ps.jurnal_id = j.id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY j.id
             ORDER BY j.tanggal DESC, j.jam_ke ASC"
        );
        $st->execute($params);
        $data = $st->fetchAll();

        if ($format === 'xls') {
            $tbody = '';
            foreach ($data as $i => $r) {
                $tbody .= '<tr>'
                    . '<td class="num">' . ($i + 1) . '</td>'
                    . '<td class="txt">' . xls_esc($r['tanggal']) . '</td>'
                    . '<td class="num">' . xls_esc($r['jam_ke']) . '</td>'
                    . '<td>' . xls_esc($r['nama_kelas']) . '</td>'
                    . '<td>' . xls_esc($r['nama_mapel']) . '</td>'
                    . '<td>' . xls_esc($r['nama_guru']) . '</td>'
                    . '<td>' . xls_esc($r['materi_pokok']) . '</td>'
                    . '<td>' . xls_esc($r['kegiatan_pembelajaran']) . '</td>'
                    . '<td>' . xls_esc($r['catatan_kejadian']) . '</td>'
                    . '<td class="num">' . ($r['jml_h'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['jml_s'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['jml_i'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['jml_a'] ?? 0) . '</td>'
                    . '</tr>';
            }
            $tbl = '<table><thead><tr>'
                . '<th>No</th><th>Tanggal</th><th>Jam Ke</th><th>Kelas</th><th>Mapel</th><th>Guru</th>'
                . '<th>Materi Pokok</th><th>Kegiatan Pembelajaran</th><th>Catatan Kejadian</th>'
                . '<th>H</th><th>S</th><th>I</th><th>A</th>'
                . '</tr></thead><tbody>' . $tbody . '</tbody></table>';
            output_xls(
                "rekap_jurnal_mengajar_{$tglMulai}_sd_{$tglSelesai}.xls",
                $sekolah['nama_sekolah'] . ' — Rekapitulasi Jurnal Mengajar Guru',
                "Periode: $tglMulai s/d $tglSelesai",
                $tbl
            );
        }

        json_response(['ok' => true, 'tgl_mulai' => $tglMulai, 'tgl_selesai' => $tglSelesai, 'data' => $data]);
    }

    // =========================================================================
    // 3. REKAPITULASI PRESENSI GURU PER BULAN
    // =========================================================================
    if ($type === 'presensi_guru') {
        $filterGuru = $isAdmin ? (int)($_GET['guru_id'] ?? 0) : $userId;

        $stSum = $pdo->prepare(
            "SELECT u.id AS guru_id, u.nama_lengkap, u.nip_nis,
                    SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS hadir,
                    SUM(CASE WHEN p.status = 'Izin' THEN 1 ELSE 0 END) AS izin,
                    SUM(CASE WHEN p.status = 'Sakit' THEN 1 ELSE 0 END) AS sakit,
                    SUM(CASE WHEN p.status = 'Dinas Luar' THEN 1 ELSE 0 END) AS dinas_luar,
                    COUNT(p.id) AS total
             FROM users u
             LEFT JOIN presensi_guru p ON p.guru_id = u.id AND p.tanggal LIKE ?
             WHERE u.role = 'guru'" . ($filterGuru > 0 ? ' AND u.id = ?' : '') . "
             GROUP BY u.id
             ORDER BY u.nama_lengkap ASC"
        );
        $stSum->execute($filterGuru > 0 ? [$bulan . '-%', $filterGuru] : [$bulan . '-%']);
        $summary = $stSum->fetchAll();

        $where  = ['p.tanggal LIKE ?'];
        $params = [$bulan . '-%'];
        if ($filterGuru > 0) {
            $where[]  = 'p.guru_id = ?';
            $params[] = $filterGuru;
        }
        $stDet = $pdo->prepare(
            "SELECT p.tanggal, u.nama_lengkap, u.nip_nis, p.status, p.jam_masuk, p.jam_keluar,
                    p.lokasi_lat_long, p.keterangan
             FROM presensi_guru p
             JOIN users u ON u.id = p.guru_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY p.tanggal DESC, u.nama_lengkap ASC"
        );
        $stDet->execute($params);
        $detail = $stDet->fetchAll();

        if ($format === 'xls' || $format === 'csv') {
            $tbody = '';
            foreach ($summary as $i => $r) {
                $tbody .= '<tr>'
                    . '<td class="num">' . ($i + 1) . '</td>'
                    . '<td class="txt">' . xls_esc($r['nip_nis']) . '</td>'
                    . '<td>' . xls_esc($r['nama_lengkap']) . '</td>'
                    . '<td class="num">' . ($r['hadir'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['izin'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['sakit'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['dinas_luar'] ?? 0) . '</td>'
                    . '<td class="num">' . ($r['total'] ?? 0) . '</td>'
                    . '</tr>';
            }
            $detRows = '';
            foreach ($detail as $i => $r) {
                $detRows .= '<tr>'
                    . '<td class="num">' . ($i + 1) . '</td>'
                    . '<td class="txt">' . xls_esc($r['tanggal']) . '</td>'
                    . '<td class="txt">' . xls_esc($r['nip_nis']) . '</td>'
                    . '<td>' . xls_esc($r['nama_lengkap']) . '</td>'
                    . '<td class="num">' . xls_esc($r['status']) . '</td>'
                    . '<td class="num">' . xls_esc($r['jam_masuk']) . '</td>'
                    . '<td class="num">' . xls_esc($r['jam_keluar']) . '</td>'
                    . '<td>' . xls_esc($r['lokasi_lat_long']) . '</td>'
                    . '<td>' . xls_esc($r['keterangan']) . '</td>'
                    . '</tr>';
            }
            $tbl = '<h4>A. Ringkasan Bulanan</h4><table><thead><tr>'
                . '<th>No</th><th>NIP/NIS</th><th>Nama Guru</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Dinas Luar</th><th>Total</th>'
                . '</tr></thead><tbody>' . $tbody . '</tbody></table>'
                . '<br><h4>B. Detail Harian</h4><table><thead><tr>'
                . '<th>No</th><th>Tanggal</th><th>NIP/NIS</th><th>Nama Guru</th><th>Status</th><th>Jam Masuk</th><th>Jam Pulang</th><th>Lokasi GPS</th><th>Keterangan</th>'
                . '</tr></thead><tbody>' . $detRows . '</tbody></table>';
            output_xls(
                "rekap_presensi_guru_{$bulan}.xls",
                $sekolah['nama_sekolah'] . ' — Rekapitulasi Presensi Guru',
                "Periode Bulan: $bulan",
                $tbl
            );
        }

        json_response(['ok' => true, 'bulan' => $bulan, 'summary' => $summary, 'detail' => $detail]);
    }

    // =========================================================================
    // 4. REKAP PERMASALAHAN & PENANGANAN KELAS (BUKTI FISIK PEMBINAAN KELAS)
    // =========================================================================
    if ($type === 'permasalahan') {
        $tglMulai   = trim((string)($_GET['tgl_mulai'] ?? date('Y-m-01')));
        $tglSelesai = trim((string)($_GET['tgl_selesai'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai)) $tglMulai = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSelesai)) $tglSelesai = date('Y-m-d');

        $kelasId  = (int)($_GET['kelas_id'] ?? 0);
        $kategori = trim((string)($_GET['kategori_masalah'] ?? ''));
        $status   = trim((string)($_GET['status_penanganan'] ?? ''));

        $where  = ['p.tanggal BETWEEN ? AND ?'];
        $params = [$tglMulai, $tglSelesai];

        // Pembatasan data otomatis per bidang
        $roleKategoriLap = [
            'kurikulum' => ['Kesulitan Belajar', 'Akademik/Pembelajaran'],
            'kesiswaan' => ['Kedisiplinan/Sikap Siswa', 'Disiplin/Perilaku Siswa', 'Keterlambatan/Bolos Jam Pelajaran'],
            'bk'        => ['Kedisiplinan/Sikap Siswa', 'Disiplin/Perilaku Siswa', 'Keterlambatan/Bolos Jam Pelajaran'],
            'sarpras'   => ['Sarana & Prasarana', 'Sarana & Prasarana Kelas', 'Kebersihan/Lingkungan'],
        ];
        $katLap = $roleKategoriLap[(string)$user['role']] ?? null;
        if ($katLap !== null) {
            $where[] = 'p.kategori_masalah IN (' . implode(',', array_fill(0, count($katLap), '?')) . ')';
            $params  = array_merge($params, $katLap);
        }

        if (!$isAdmin) {
            if ($isWaliKelas) {
                $ph = implode(',', array_fill(0, count($kelasWaliIds), '?'));
                $where[] = "(p.kelas_id IN ($ph) OR p.guru_id = ?)";
                $params  = array_merge($params, $kelasWaliIds, [$userId]);
            } else {
                $where[]  = 'p.guru_id = ?';
                $params[] = $userId;
            }
        }
        if ($kelasId > 0) {
            if (!$isAdmin && $isWaliKelas && !in_array($kelasId, $kelasWaliIds, true)) {
                json_response(['ok' => false, 'message' => 'Anda hanya dapat mengakses kelas perwalian Anda.'], 403);
            }
            $where[]  = 'p.kelas_id = ?';
            $params[] = $kelasId;
        }
        if ($kategori !== '') {
            $where[]  = 'p.kategori_masalah = ?';
            $params[] = $kategori;
        }
        if ($status !== '') {
            $where[]  = 'p.status_penanganan = ?';
            $params[] = $status;
        }

        $sql = "SELECT p.id, p.tanggal, p.kategori_masalah, p.tingkat_urgensi,
                       p.deskripsi_masalah, p.status_penanganan,
                       p.catatan_tindak_lanjut, p.waktu_tindak_lanjut,
                       k.nama_kelas,
                       u.nama_lengkap AS pelapor_nama,
                       up.nama_lengkap AS penindak_nama,
                       s.nis AS siswa_nis, s.nama_siswa
                FROM permasalahan_kelas p
                JOIN kelas k ON k.id = p.kelas_id
                JOIN users u ON u.id = p.guru_id
                LEFT JOIN users up ON up.id = p.ditangani_oleh
                LEFT JOIN siswa s ON s.id = p.siswa_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.tanggal DESC, p.id DESC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        $summary = ['total' => count($rows), 'baru' => 0, 'diproses' => 0, 'selesai' => 0];
        foreach ($rows as $r) {
            if ($r['status_penanganan'] === 'Baru') $summary['baru']++;
            elseif ($r['status_penanganan'] === 'Diproses') $summary['diproses']++;
            elseif ($r['status_penanganan'] === 'Selesai') $summary['selesai']++;
        }

        if ($format === 'xls' || $format === 'csv') {
            $tbody = '';
            foreach ($rows as $i => $r) {
                $desc = $r['deskripsi_masalah']
                    . (!empty($r['nama_siswa']) ? ' [Siswa: ' . $r['nama_siswa'] . ' (' . ($r['siswa_nis'] ?? '-') . ')]' : '');
                $tindak = $r['catatan_tindak_lanjut']
                    ? $r['catatan_tindak_lanjut'] . ' (Oleh: ' . ($r['penindak_nama'] ?? '-') . ', ' . ($r['waktu_tindak_lanjut'] ?? '-') . ')'
                    : '-';
                $tbody .= '<tr>'
                    . '<td class="num">' . ($i + 1) . '</td>'
                    . '<td class="txt">' . xls_esc($r['tanggal']) . '</td>'
                    . '<td>' . xls_esc($r['nama_kelas']) . '</td>'
                    . '<td>' . xls_esc($r['pelapor_nama']) . '</td>'
                    . '<td>' . xls_esc($r['kategori_masalah']) . '</td>'
                    . '<td class="num">' . xls_esc($r['tingkat_urgensi']) . '</td>'
                    . '<td>' . xls_esc($desc) . '</td>'
                    . '<td class="num">' . xls_esc($r['status_penanganan']) . '</td>'
                    . '<td>' . xls_esc($tindak) . '</td>'
                    . '</tr>';
            }
            $tbl = '<table><thead><tr>'
                . '<th>No</th><th>Tanggal</th><th>Kelas</th><th>Pelapor</th><th>Kategori</th><th>Urgensi</th>'
                . '<th>Deskripsi Permasalahan</th><th>Status</th><th>Catatan Tindak Lanjut</th>'
                . '</tr></thead><tbody>' . $tbody . '</tbody></table>';
            output_xls(
                "laporan_permasalahan_kelas_{$tglMulai}_sd_{$tglSelesai}.xls",
                $sekolah['nama_sekolah'] . ' — Laporan Permasalahan & Penanganan Kelas',
                "Periode: $tglMulai s/d $tglSelesai | Total: {$summary['total']} (Baru: {$summary['baru']}, Diproses: {$summary['diproses']}, Selesai: {$summary['selesai']})",
                $tbl
            );
        }

        json_response([
            'ok'          => true,
            'tgl_mulai'   => $tglMulai,
            'tgl_selesai' => $tglSelesai,
            'summary'     => $summary,
            'data'        => $rows,
        ]);
    }

    json_response(['ok' => false, 'message' => 'Jenis laporan tidak dikenal.'], 400);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    json_response(['ok' => false, 'message' => 'Kesalahan server.'], 500);
}
