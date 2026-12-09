<?php
declare(strict_types=1);

/**
 * Seeder Data Contoh (Demo) untuk Sistem Informasi Administrasi Kelas.
 * Menyiapkan 8 peran pengguna (admin, kepsek, kurikulum, kesiswaan, sarpras, bk, guru, siswa),
 * kelas, mapel, siswa, jadwal hari ini, presensi guru, presensi mengajar guru, jurnal,
 * presensi siswa (termasuk contoh peringatan dini Alpa >= 3x), dan permasalahan kelas.
 *
 * Cara menjalankan (via terminal / CLI):
 *   php migrations/seed_demo.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Seeder hanya dapat dijalankan melalui CLI.');
}

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/kbm_helper.php';

$pdo             = db();
$today           = date('Y-m-d');
$yesterday       = date('Y-m-d', strtotime('-1 day'));
$twoDaysAgo      = date('Y-m-d', strtotime('-2 days'));
$hariIni         = kbm_hari_indonesia($today);
if ($hariIni === 'Minggu') {
    $hariIni = 'Senin'; // Fallback bila dijalankan hari Minggu
}
$defaultPassword = password_hash('12345678', PASSWORD_DEFAULT);

echo "Memulai seeding data contoh (Hari ini: {$hariIni}, {$today})...\n";

try {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'permasalahan_kelas',
        'presensi_mengajar_guru',
        'presensi_siswa',
        'jurnal_kelas',
        'presensi_guru',
        'jadwal_mengajar',
        'siswa',
        'mapel',
        'kelas',
        'users',
    ] as $tbl) {
        $pdo->exec("TRUNCATE TABLE `{$tbl}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $pdo->beginTransaction();

    // 1. Pengaturan Sekolah
    $pdo->prepare(
        "INSERT INTO pengaturan_sekolah
            (id, instansi, nama_sekolah, alamat, website_email, kota, kepsek_nama, kepsek_nip, wa_api_url, wa_api_token, wa_aktif, wa_status_trigger)
         VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'A')
         ON DUPLICATE KEY UPDATE
            instansi = VALUES(instansi),
            nama_sekolah = VALUES(nama_sekolah),
            alamat = VALUES(alamat),
            website_email = VALUES(website_email),
            kota = VALUES(kota),
            kepsek_nama = VALUES(kepsek_nama),
            kepsek_nip = VALUES(kepsek_nip),
            wa_api_url = VALUES(wa_api_url)"
    )->execute([
        'PEMERINTAH PROVINSI JAWA TIMUR — DINAS PENDIDIKAN',
        'SMK Negeri 1 Kemlagi',
        'Jl. Raya Kemlagi No. 1, Kec. Kemlagi, Kab. Mojokerto, Jawa Timur',
        'Website: www.smkn1kemlagi.sch.id | Email: info@smkn1kemlagi.sch.id',
        'Mojokerto',
        'Drs. H. Ahmad Fauzi, M.Pd.',
        '196805121994031008',
        'https://api.fonnte.com/send',
        'DUMMY_TOKEN_REPLACE_ME',
    ]);

    // 2. Users (Admin + Kepsek + Kurikulum + Kesiswaan + Sarpras + BK + 2 Guru)
    $stUser = $pdo->prepare(
        'INSERT INTO users (id, nama_lengkap, nip_nis, username, password, role, siswa_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $staffUsers = [
        [1, 'Administrator Sistem',       '199001012020011001', 'admin',     'admin',     null],
        [2, 'Drs. H. Ahmad Fauzi, M.Pd.', '196805121994031008', 'kepsek',    'kepsek',    null],
        [3, 'Dra. Siti Aminah, M.Pd.',    '197504182000122003', 'kurikulum', 'kurikulum', null],
        [4, 'Bambang Sutrisno, S.Pd.',    '198008172005011009', 'kesiswaan', 'kesiswaan', null],
        [5, 'Ir. Hendra Wijaya, S.T.',    '197811222006041011', 'sarpras',   'sarpras',   null],
        [6, 'Rina Kartika, S.Psi.',       '198803142014022002', 'bk',        'bk',        null],
        [7, 'Sudarwanto, S.Kom.',         '198706152015031004', 'guru1',     'guru',      null],
        [8, "A. Mujiono Ma'ruf, S.Pd.",   '198509102011011007', 'guru2',     'guru',      null],
    ];
    foreach ($staffUsers as $u) {
        $stUser->execute([$u[0], $u[1], $u[2], $u[3], $defaultPassword, $u[4], $u[5]]);
    }

    // 3. Kelas
    $stKelas = $pdo->prepare('INSERT INTO kelas (id, nama_kelas, wali_kelas_id) VALUES (?, ?, ?)');
    $stKelas->execute([1, 'XI TKJ 1', 7]); // Sudarwanto, S.Kom.
    $stKelas->execute([2, 'X TJKT 2', 8]); // A. Mujiono Ma'ruf, S.Pd.

    // 4. Mata Pelajaran
    $stMapel = $pdo->prepare('INSERT INTO mapel (id, kode_mapel, nama_mapel) VALUES (?, ?, ?)');
    $stMapel->execute([1, 'AIJ',  'Administrasi Infrastruktur Jaringan']);
    $stMapel->execute([2, 'ASJ',  'Administrasi Sistem Jaringan']);
    $stMapel->execute([3, 'IPAS', 'Ilmu Pengetahuan Alam dan Sosial']);

    // 5. Siswa (Ketua Kelas ditandai is_pengurus_kelas = 1)
    $stSiswa = $pdo->prepare(
        'INSERT INTO siswa (id, nis, nama_siswa, jenis_kelamin, kelas_id, no_wa_ortu, is_pengurus_kelas, status_aktif)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $siswaList = [
        [1, '24001', 'Aditya Pratama',    'L', 1, '081234567801', 1], // Ketua Kelas XI TKJ 1
        [2, '24002', 'Nabila Putri',      'P', 1, '081234567802', 0],
        [3, '24003', 'Dimas Saputra',     'L', 1, '081234567803', 0],
        [4, '24004', 'Siti Nurhaliza',    'P', 1, '081234567804', 0],
        [5, '24005', 'Rizky Ramadhan',    'L', 1, '081234567805', 0],
        [6, '25001', 'Aulia Rahmawati',   'P', 2, '081234567806', 1], // Ketua Kelas X TJKT 2
        [7, '25002', 'Fajar Nugroho',     'L', 2, '081234567807', 0],
        [8, '25003', 'Intan Permatasari', 'P', 2, '081234567808', 0],
    ];
    foreach ($siswaList as $s) {
        $stSiswa->execute($s);
    }

    // 6. Akun Login Siswa (Terhubung langsung via siswa_id)
    $stUser->execute([9,  'Aditya Pratama (Ketua Kelas XI TKJ 1)',  '24001', 'siswa1', $defaultPassword, 'siswa', 1]);
    $stUser->execute([10, 'Aulia Rahmawati (Ketua Kelas X TJKT 2)', '25001', 'siswa2', $defaultPassword, 'siswa', 6]);

    // 7. Jadwal Mengajar Hari Ini (agar semua dashboard langsung aktif)
    $stJadwal = $pdo->prepare(
        'INSERT INTO jadwal_mengajar (id, hari, jam_ke, jam_mulai, jam_selesai, kelas_id, mapel_id, guru_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stJadwal->execute([1, $hariIni, '1-2', '07:00:00', '08:30:00', 1, 1, 7]); // XI TKJ 1 - AIJ - Sudarwanto
    $stJadwal->execute([2, $hariIni, '3-4', '08:30:00', '10:00:00', 1, 2, 7]); // XI TKJ 1 - ASJ - Sudarwanto
    $stJadwal->execute([3, $hariIni, '1-3', '07:00:00', '09:15:00', 2, 3, 8]); // X TJKT 2 - IPAS - A. Mujiono

    // 8. Presensi Harian Guru Hari Ini
    $stPg = $pdo->prepare(
        'INSERT INTO presensi_guru (guru_id, tanggal, jam_masuk, jam_keluar, status, lokasi_lat_long, keterangan)
         VALUES (?, ?, ?, NULL, ?, ?, ?)'
    );
    $stPg->execute([7, $today, '06:50:12', 'Hadir', '-7.412845,112.398120', 'Hadir tepat waktu']);
    $stPg->execute([8, $today, '07:18:40', 'Hadir', '-7.412901,112.398215', 'Terlambat 18 menit']);

    // 9. Jurnal Kelas (Hari ini + 2 hari sebelumnya agar Dimas Saputra terdeteksi Alpa >= 3x di Dashboard BK/Kesiswaan)
    $stJk = $pdo->prepare(
        'INSERT INTO jurnal_kelas (id, tanggal, jam_ke, kelas_id, mapel_id, guru_id, materi_pokok, kegiatan_pembelajaran, catatan_kejadian)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stJk->execute([
        1, $today, '1-2', 1, 1, 7,
        'Konfigurasi VLAN dan Trunking pada MikroTik RouterOS',
        'Praktikum konfigurasi VLAN ID 10 dan 20 menggunakan Winbox serta pengujian ping antar host.',
        '1 siswa tidak hadir tanpa keterangan, proyektor ruang lab berkedip.',
    ]);
    $stJk->execute([
        2, $yesterday, '1-2', 1, 1, 7,
        'Pengenalan VLAN & Manajemen Switch',
        'Pemaparan konsep tagging VLAN dan studi kasus topologi jaringan sekolah.',
        'Dimas Saputra tidak hadir tanpa keterangan.',
    ]);
    $stJk->execute([
        3, $twoDaysAgo, '1-2', 1, 1, 7,
        'Subnetting IPv4 VLSM',
        'Latihan soal pembagian subnet kelas C untuk 4 departemen.',
        'Dimas Saputra tidak hadir tanpa keterangan.',
    ]);

    // 9b. Presensi Mengajar Guru (KBM Real-time)
    $stPmg = $pdo->prepare(
        'INSERT INTO presensi_mengajar_guru
            (jurnal_id, jadwal_id, guru_id, kelas_id, mapel_id, tanggal, jam_ke, waktu_scan_masuk, status_kehadiran_guru, menit_terlambat, lokasi_kelas_gps, diinput_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stPmg->execute([1, 1, 7, 1, 1, $today, '1-2', $today . ' 07:03:00', 'Hadir Mengajar', 0,  '-7.412845,112.398120', 7]);
    $stPmg->execute([null, 3, 8, 2, 3, $today, '1-3', $today . ' 07:18:40', 'Terlambat', 18, '-7.412901,112.398215', 8]);

    // 9c. Presensi Siswa
    $stPs = $pdo->prepare('INSERT INTO presensi_siswa (jurnal_id, siswa_id, status, keterangan) VALUES (?, ?, ?, ?)');
    // Jurnal 1 (hari ini)
    $stPs->execute([1, 1, 'H', null]);
    $stPs->execute([1, 2, 'H', null]);
    $stPs->execute([1, 3, 'A', 'Tanpa keterangan']);
    $stPs->execute([1, 4, 'S', 'Surat izin orang tua']);
    $stPs->execute([1, 5, 'H', null]);
    // Jurnal 2 (kemarin)
    $stPs->execute([2, 1, 'H', null]);
    $stPs->execute([2, 2, 'H', null]);
    $stPs->execute([2, 3, 'A', 'Tanpa keterangan']);
    $stPs->execute([2, 4, 'H', null]);
    $stPs->execute([2, 5, 'H', null]);
    // Jurnal 3 (2 hari lalu)
    $stPs->execute([3, 1, 'H', null]);
    $stPs->execute([3, 2, 'H', null]);
    $stPs->execute([3, 3, 'A', 'Tanpa keterangan']);
    $stPs->execute([3, 4, 'H', null]);
    $stPs->execute([3, 5, 'B', 'Keluar kelas setelah istirahat']);

    // 10. Permasalahan Kelas (untuk BK/Kesiswaan, Sarpras, Kurikulum, Wali Kelas, & Kepsek)
    $stMs = $pdo->prepare(
        'INSERT INTO permasalahan_kelas
            (jurnal_id, tanggal, kelas_id, guru_id, siswa_id, kategori_masalah, tingkat_urgensi, deskripsi_masalah, status_penanganan, catatan_tindak_lanjut, ditangani_oleh, waktu_tindak_lanjut)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stMs->execute([
        1, $today, 1, 7, 3,
        'Keterlambatan/Bolos Jam Pelajaran',
        'Tinggi',
        'Siswa atas nama Dimas Saputra tercatat Alpa pada jam ke 1-2 dan sudah 3 kali tidak hadir minggu ini.',
        'Baru', null, null, null,
    ]);
    $stMs->execute([
        1, $today, 1, 7, null,
        'Sarana & Prasarana',
        'Sedang',
        'Kabel HDMI proyektor utama di kelas XI TKJ 1 longgar dan tampilan sering berkedip saat presentasi.',
        'Baru', null, null, null,
    ]);
    $stMs->execute([
        1, $today, 1, 7, 5,
        'Kesulitan Belajar',
        'Rendah',
        'Membutuhkan pendampingan tambahan pada materi subnetting IPv4 dan konfigurasi bridge VLAN.',
        'Diproses',
        'Dijadwalkan klinik belajar tambahan sepulang sekolah.',
        3, // Dra. Siti Aminah, M.Pd. (Kurikulum)
        date('Y-m-d H:i:s'),
    ]);

    $pdo->commit();

    echo "SEEDING BERHASIL!\n";
    echo "Semua akun menggunakan password default: 12345678\n";
    echo "Daftar username:\n";
    echo "  - admin      (Administrator Sistem)\n";
    echo "  - kepsek     (Kepala Sekolah)\n";
    echo "  - kurikulum  (Wakasek Kurikulum)\n";
    echo "  - kesiswaan  (Wakasek Kesiswaan)\n";
    echo "  - sarpras    (Wakasek Sarpras)\n";
    echo "  - bk         (Guru BK)\n";
    echo "  - guru1      (Sudarwanto, S.Kom. - Wali Kelas XI TKJ 1)\n";
    echo "  - guru2      (A. Mujiono Ma'ruf, S.Pd. - Wali Kelas X TJKT 2)\n";
    echo "  - siswa1     (Aditya Pratama - Ketua Kelas XI TKJ 1)\n";
    echo "  - siswa2     (Aulia Rahmawati - Ketua Kelas X TJKT 2)\n";
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    fwrite(STDERR, 'SEEDING GAGAL: ' . $ex->getMessage() . "\n");
    exit(1);
}
