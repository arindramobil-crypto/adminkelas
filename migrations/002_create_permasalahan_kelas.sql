-- Migration: 002_create_permasalahan_kelas.sql
-- Tujuan: Mencatat laporan permasalahan kelas dari guru saat KBM,
--         tingkat urgensi, status penanganan, dan catatan tindak lanjut
--         oleh Admin / Waka Kesiswaan / Sarpras / Wali Kelas.

CREATE TABLE IF NOT EXISTS `permasalahan_kelas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurnal_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke jurnal_kelas jika dilaporkan saat mengisi jurnal',
  `tanggal` DATE NOT NULL,
  `kelas_id` INT UNSIGNED NOT NULL,
  `guru_id` INT UNSIGNED NOT NULL COMMENT 'Guru pelapor',
  `siswa_id` INT UNSIGNED DEFAULT NULL COMMENT 'Opsional jika permasalahan terkait siswa tertentu',
  `kategori_masalah` ENUM('Disiplin/Perilaku Siswa','Sarana & Prasarana','Akademik/Pembelajaran','Kebersihan/Lingkungan','Lainnya') NOT NULL DEFAULT 'Disiplin/Perilaku Siswa',
  `tingkat_urgensi` ENUM('Rendah','Sedang','Tinggi','Kritis') NOT NULL DEFAULT 'Sedang',
  `deskripsi_masalah` TEXT NOT NULL,
  `status_penanganan` ENUM('Baru','Diproses','Selesai') NOT NULL DEFAULT 'Baru',
  `catatan_tindak_lanjut` TEXT DEFAULT NULL,
  `ditangani_oleh` INT UNSIGNED DEFAULT NULL COMMENT 'User ID (Admin atau Wali Kelas) yang menindaklanjuti',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
