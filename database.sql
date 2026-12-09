-- Sistem Informasi Administrasi Kelas
-- MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4

CREATE DATABASE IF NOT EXISTS `admin_kelas` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `admin_kelas`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `permasalahan_kelas`, `presensi_mengajar_guru`, `pengaturan_sekolah`, `jadwal_mengajar`, `presensi_siswa`, `jurnal_kelas`, `presensi_guru`, `siswa`, `mapel`, `kelas`, `users`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `nip_nis` VARCHAR(30) DEFAULT NULL,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL COMMENT 'hash password_hash()',
  `role` ENUM('admin','guru','siswa','bk','kurikulum','kesiswaan','sarpras','kepsek') NOT NULL DEFAULT 'guru',
  `siswa_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke siswa.id khusus role siswa',
  `foto` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  UNIQUE KEY `uk_users_nip_nis` (`nip_nis`),
  UNIQUE KEY `uk_users_siswa_id` (`siswa_id`)
) ENGINE=InnoDB;

CREATE TABLE `kelas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_kelas` VARCHAR(50) NOT NULL COMMENT 'contoh: X TKJ 1',
  `wali_kelas_id` INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_kelas_nama` (`nama_kelas`),
  KEY `idx_kelas_wali` (`wali_kelas_id`),
  CONSTRAINT `fk_kelas_wali` FOREIGN KEY (`wali_kelas_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `mapel` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_mapel` VARCHAR(20) NOT NULL,
  `nama_mapel` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mapel_kode` (`kode_mapel`)
) ENGINE=InnoDB;

CREATE TABLE `siswa` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nis` VARCHAR(30) NOT NULL,
  `nama_siswa` VARCHAR(100) NOT NULL,
  `jenis_kelamin` ENUM('L','P') NOT NULL,
  `kelas_id` INT UNSIGNED DEFAULT NULL,
  `no_wa_ortu` VARCHAR(20) DEFAULT NULL,
  `is_pengurus_kelas` TINYINT(1) NOT NULL DEFAULT 0,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_siswa_nis` (`nis`),
  KEY `idx_siswa_kelas` (`kelas_id`),
  CONSTRAINT `fk_siswa_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_siswa` FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE TABLE `presensi_guru` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `guru_id` INT UNSIGNED NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_masuk` TIME DEFAULT NULL,
  `jam_keluar` TIME DEFAULT NULL,
  `status` ENUM('Hadir','Izin','Sakit','Dinas Luar') NOT NULL DEFAULT 'Hadir',
  `lokasi_lat_long` VARCHAR(50) DEFAULT NULL COMMENT 'format: lat,long',
  `keterangan` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_presensi_guru_harian` (`guru_id`,`tanggal`),
  KEY `idx_presensi_guru_tanggal` (`tanggal`),
  CONSTRAINT `fk_presensi_guru_user` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `jurnal_kelas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL,
  `jam_ke` VARCHAR(20) NOT NULL COMMENT 'contoh: 1-2',
  `kelas_id` INT UNSIGNED NOT NULL,
  `mapel_id` INT UNSIGNED NOT NULL,
  `guru_id` INT UNSIGNED NOT NULL,
  `materi_pokok` VARCHAR(255) NOT NULL,
  `kegiatan_pembelajaran` TEXT,
  `catatan_kejadian` TEXT,
  `dokumentasi_foto` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurnal_slot` (`tanggal`,`jam_ke`,`kelas_id`),
  KEY `idx_jurnal_kelas` (`kelas_id`),
  KEY `idx_jurnal_mapel` (`mapel_id`),
  KEY `idx_jurnal_guru` (`guru_id`),
  CONSTRAINT `fk_jurnal_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_jurnal_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mapel`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_jurnal_guru` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `presensi_siswa` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurnal_id` INT UNSIGNED NOT NULL,
  `siswa_id` INT UNSIGNED NOT NULL,
  `status` ENUM('H','S','I','A','B') NOT NULL DEFAULT 'H',
  `keterangan` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_presensi_siswa` (`jurnal_id`,`siswa_id`),
  KEY `idx_presensi_siswa_siswa` (`siswa_id`),
  CONSTRAINT `fk_ps_jurnal` FOREIGN KEY (`jurnal_id`) REFERENCES `jurnal_kelas`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ps_siswa` FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Data awal. Login: admin / admin123  (WAJIB ganti setelah login pertama!)
INSERT INTO `users` (`nama_lengkap`,`nip_nis`,`username`,`password`,`role`) VALUES
('Administrator','000000','admin','$2y$10$stIHUAqOyZXNyq.q.lYohe/MwRNa1c.ePQAax5FODMBz2y67Ugi1e','admin');

CREATE TABLE `pengaturan_sekolah` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `instansi` VARCHAR(150) NOT NULL DEFAULT 'PEMERINTAH PROVINSI / YAYASAN PENDIDIKAN',
  `nama_sekolah` VARCHAR(150) NOT NULL DEFAULT 'SMK NEGERI 1 CONTOH',
  `alamat` VARCHAR(255) NOT NULL DEFAULT 'Jl. Pendidikan No. 123, Kota Contoh',
  `website_email` VARCHAR(150) DEFAULT NULL,
  `kota` VARCHAR(80) NOT NULL DEFAULT 'Jakarta',
  `kepsek_nama` VARCHAR(120) NOT NULL DEFAULT 'Nama Kepala Sekolah',
  `kepsek_nip` VARCHAR(50) DEFAULT '-',
  `logo` VARCHAR(255) DEFAULT NULL,
  `wa_api_url` VARCHAR(255) DEFAULT NULL,
  `wa_api_token` VARCHAR(255) DEFAULT NULL,
  `wa_aktif` TINYINT(1) NOT NULL DEFAULT 0,
  `wa_status_trigger` VARCHAR(20) NOT NULL DEFAULT 'A',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

INSERT INTO `pengaturan_sekolah` (`id`,`instansi`,`nama_sekolah`,`alamat`,`website_email`,`kota`,`kepsek_nama`,`kepsek_nip`) VALUES
(1,'PEMERINTAH PROVINSI / YAYASAN PENDIDIKAN','SMK NEGERI 1 CONTOH','Jl. Pendidikan No. 123, Kec. Contoh, Kota Contoh — Telp. (021) 1234567','Website: www.smkn1contoh.sch.id | Email: info@smkn1contoh.sch.id','Jakarta','Drs. H. Nama Kepala Sekolah, M.Pd.','19700101 199501 1 001');

CREATE TABLE `jadwal_mengajar` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `hari` ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
  `jam_ke` VARCHAR(20) NOT NULL COMMENT 'contoh: 1-2, 3-4',
  `jam_mulai` TIME NOT NULL,
  `jam_selesai` TIME NOT NULL,
  `kelas_id` INT UNSIGNED NOT NULL,
  `mapel_id` INT UNSIGNED NOT NULL,
  `guru_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jadwal_kelas_slot` (`hari`,`jam_ke`,`kelas_id`),
  KEY `idx_jadwal_hari_guru` (`hari`,`guru_id`),
  KEY `idx_jadwal_kelas` (`kelas_id`),
  KEY `idx_jadwal_mapel` (`mapel_id`),
  CONSTRAINT `fk_jadwal_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_jadwal_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mapel`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_jadwal_guru` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `presensi_mengajar_guru` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurnal_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke jurnal_kelas bila jurnal sudah diisi',
  `jadwal_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke jadwal_mengajar (nullable untuk jam tambahan/manual)',
  `guru_id` INT UNSIGNED NOT NULL COMMENT 'Guru pengampu utama sesuai jadwal',
  `kelas_id` INT UNSIGNED NOT NULL,
  `mapel_id` INT UNSIGNED NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_ke` VARCHAR(20) NOT NULL COMMENT 'contoh: 1-2',
  `waktu_scan_masuk` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status_kehadiran_guru` ENUM('Hadir Mengajar','Terlambat','Digantikan Guru Piket','Tugas Mandiri/Kosong') NOT NULL DEFAULT 'Hadir Mengajar',
  `menit_terlambat` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `guru_pengganti_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke users jika digantikan guru piket/pengganti',
  `lokasi_kelas_gps` VARCHAR(64) DEFAULT NULL COMMENT 'Format: lat,long',
  `catatan_piket` TEXT DEFAULT NULL,
  `diinput_oleh` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pmg_slot` (`tanggal`, `jam_ke`, `kelas_id`),
  KEY `idx_pmg_jurnal` (`jurnal_id`),
  KEY `idx_pmg_jadwal` (`jadwal_id`),
  KEY `idx_pmg_guru` (`guru_id`),
  KEY `idx_pmg_pengganti` (`guru_pengganti_id`),
  KEY `idx_pmg_status` (`status_kehadiran_guru`),
  KEY `idx_pmg_tanggal` (`tanggal`),
  CONSTRAINT `fk_pmg_jurnal` FOREIGN KEY (`jurnal_id`) REFERENCES `jurnal_kelas`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal_mengajar`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_guru` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_pengganti` FOREIGN KEY (`guru_pengganti_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mapel`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pmg_input` FOREIGN KEY (`diinput_oleh`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `permasalahan_kelas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurnal_id` INT UNSIGNED DEFAULT NULL,
  `tanggal` DATE NOT NULL,
  `kelas_id` INT UNSIGNED NOT NULL,
  `guru_id` INT UNSIGNED NOT NULL,
  `siswa_id` INT UNSIGNED DEFAULT NULL,
  `kategori_masalah` VARCHAR(80) NOT NULL DEFAULT 'Kedisiplinan/Sikap Siswa',
  `tingkat_urgensi` ENUM('Rendah','Sedang','Tinggi','Kritis') NOT NULL DEFAULT 'Sedang',
  `deskripsi_masalah` TEXT NOT NULL,
  `foto_bukti` VARCHAR(255) DEFAULT NULL,
  `status_penanganan` ENUM('Baru','Diproses','Selesai') NOT NULL DEFAULT 'Baru',
  `catatan_tindak_lanjut` TEXT DEFAULT NULL,
  `estimasi_selesai` DATE DEFAULT NULL,
  `ditangani_oleh` INT UNSIGNED DEFAULT NULL,
  `waktu_tindak_lanjut` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pk_jurnal` (`jurnal_id`),
  KEY `idx_pk_tanggal` (`tanggal`),
  KEY `idx_pk_kelas` (`kelas_id`),
  KEY `idx_pk_guru` (`guru_id`),
  KEY `idx_pk_siswa` (`siswa_id`),
  KEY `idx_pk_kategori` (`kategori_masalah`),
  KEY `idx_pk_urgensi` (`tingkat_urgensi`),
  KEY `idx_pk_status` (`status_penanganan`),
  CONSTRAINT `fk_pk_jurnal` FOREIGN KEY (`jurnal_id`) REFERENCES `jurnal_kelas`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pk_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pk_guru` FOREIGN KEY (`guru_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pk_siswa` FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pk_penindak` FOREIGN KEY (`ditangani_oleh`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

