<?php
declare(strict_types=1);

/**
 * Helper terpusat untuk alur kerja KBM real-time:
 * - Pemetaan hari Indonesia
 * - Pencocokan jadwal mengajar
 * - Deteksi keterlambatan otomatis (> 15 menit dari jam_mulai)
 */

if (!defined('KBM_TOLERANSI_TERLAMBAT_MENIT')) {
    define('KBM_TOLERANSI_TERLAMBAT_MENIT', 15);
}

/**
 * Konversi tanggal YYYY-MM-DD (atau timestamp) menjadi nama hari Indonesia.
 */
function kbm_hari_indonesia(?string $tanggal = null): string
{
    $ts = $tanggal ? strtotime($tanggal) : time();
    if ($ts === false) {
        $ts = time();
    }
    $map = [
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
        'Sunday'    => 'Minggu',
    ];
    return $map[date('l', $ts)] ?? 'Senin';
}

/**
 * Cari jadwal_mengajar yang cocok: prioritas by jadwal_id, fallback by (hari, jam_ke, kelas_id).
 */
function kbm_find_jadwal(PDO $pdo, ?int $jadwalId, string $tanggal, string $jamKe, int $kelasId): ?array
{
    if ($jadwalId !== null && $jadwalId > 0) {
        $st = $pdo->prepare(
            'SELECT id, hari, jam_ke, jam_mulai, jam_selesai, kelas_id, mapel_id, guru_id
             FROM jadwal_mengajar
             WHERE id = ?
             LIMIT 1'
        );
        $st->execute([$jadwalId]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
    }

    $hari = kbm_hari_indonesia($tanggal);
    if ($hari === 'Minggu' || $jamKe === '' || $kelasId <= 0) {
        return null;
    }

    $st = $pdo->prepare(
        'SELECT id, hari, jam_ke, jam_mulai, jam_selesai, kelas_id, mapel_id, guru_id
         FROM jadwal_mengajar
         WHERE hari = ? AND jam_ke = ? AND kelas_id = ?
         LIMIT 1'
    );
    $st->execute([$hari, $jamKe, $kelasId]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Evaluasi keterlambatan guru pengajar dibanding jam_mulai jadwal.
 * Jika waktu scan masuk melewati jam_mulai lebih dari $toleransiMenit (default 15 menit),
 * status otomatis menjadi 'Terlambat' beserta jumlah selisih menitnya.
 *
 * @return array{
 *   status_kehadiran_guru: string,
 *   is_terlambat: bool,
 *   menit_terlambat: int,
 *   selisih_menit: int,
 *   toleransi_menit: int,
 *   jam_mulai: ?string,
 *   waktu_scan_masuk: string
 * }
 */
function kbm_evaluasi_keterlambatan(
    string $tanggal,
    ?string $jamMulai,
    ?string $waktuScanMasuk = null,
    int $toleransiMenit = KBM_TOLERANSI_TERLAMBAT_MENIT
): array {
    $scanStr = $waktuScanMasuk && strtotime($waktuScanMasuk) !== false
        ? date('Y-m-d H:i:s', strtotime($waktuScanMasuk))
        : date('Y-m-d H:i:s');

    $result = [
        'status_kehadiran_guru' => 'Hadir Mengajar',
        'is_terlambat'          => false,
        'menit_terlambat'       => 0,
        'selisih_menit'         => 0,
        'toleransi_menit'       => $toleransiMenit,
        'jam_mulai'             => $jamMulai ? substr($jamMulai, 0, 5) : null,
        'waktu_scan_masuk'      => $scanStr,
    ];

    if (!$jamMulai || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        return $result;
    }

    $mulaiNormalized = strlen($jamMulai) === 5 ? $jamMulai . ':00' : $jamMulai;
    $mulaiTs = strtotime($tanggal . ' ' . $mulaiNormalized);
    $scanTs  = strtotime($scanStr);

    if ($mulaiTs === false || $scanTs === false) {
        return $result;
    }

    $selisihMenit = (int)floor(($scanTs - $mulaiTs) / 60);
    $result['selisih_menit'] = $selisihMenit;

    if ($selisihMenit > $toleransiMenit) {
        $result['is_terlambat']          = true;
        $result['menit_terlambat']       = min(65535, $selisihMenit);
        $result['status_kehadiran_guru'] = 'Terlambat';
    }

    return $result;
}

/**
 * Validasi & normalisasi waktu_scan_masuk yang dikirim dari browser (saat modal dibuka).
 * Mencegah manipulasi waktu mundur berlebihan atau waktu masa depan.
 */
function kbm_normalize_scan_time(?string $clientScanTime): string
{
    $nowTs = time();
    if (!$clientScanTime || trim($clientScanTime) === '') {
        return date('Y-m-d H:i:s', $nowTs);
    }

    $ts = strtotime($clientScanTime);
    if ($ts === false) {
        return date('Y-m-d H:i:s', $nowTs);
    }

    // Izinkan waktu buka form hingga maks 2 jam sebelum submit, dan tidak boleh > 2 menit di masa depan
    if ($ts > $nowTs + 120 || $ts < $nowTs - 7200) {
        return date('Y-m-d H:i:s', $nowTs);
    }

    return date('Y-m-d H:i:s', $ts);
}

/**
 * Sanitasi string koordinat GPS "lat,long".
 */
function kbm_sanitize_gps(?string $gps): ?string
{
    if ($gps === null) {
        return null;
    }
    $gps = trim($gps);
    if ($gps === '') {
        return null;
    }
    if (!preg_match('/^-?\d{1,2}(\.\d+)?,\s*-?\d{1,3}(\.\d+)?$/', $gps)) {
        return null;
    }
    return mb_substr(str_replace(' ', '', $gps), 0, 64);
}
