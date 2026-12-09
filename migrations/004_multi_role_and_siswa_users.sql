-- Migration: 004_multi_role_and_siswa_users.sql
-- Tujuan:
-- 1. Memperbarui kolom users.role menjadi 8 peran:
--    admin, guru, siswa, bk, kurikulum, kesiswaan, sarpras, kepsek.
-- 2. Menambahkan kolom users.siswa_id (nullable, UNIQUE, FK ke siswa.id)
--    agar akun siswa terhubung langsung ke profil siswanya.
-- 3. Menambahkan kolom siswa.is_pengurus_kelas untuk mendukung auto-generate akun
--    khusus pengurus kelas (Ketua/Sekretaris Kelas) atau seluruh siswa.

ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('admin','guru','siswa','bk','kurikulum','kesiswaan','sarpras','kepsek')
  NOT NULL DEFAULT 'guru';

ALTER TABLE `users`
  ADD COLUMN `siswa_id` INT UNSIGNED DEFAULT NULL COMMENT 'Relasi ke siswa.id khusus role siswa' AFTER `role`,
  ADD UNIQUE KEY `uk_users_siswa_id` (`siswa_id`),
  ADD CONSTRAINT `fk_users_siswa` FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`)
    ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `siswa`
  ADD COLUMN `is_pengurus_kelas` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=Pengurus Kelas (Ketua/Sekretaris)' AFTER `no_wa_ortu`;
