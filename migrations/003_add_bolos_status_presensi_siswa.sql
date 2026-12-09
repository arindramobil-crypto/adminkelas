-- Migration: 003_add_bolos_status_presensi_siswa.sql
-- Tujuan: Menambahkan status 'B' (Bolos jam pelajaran) pada tabel presensi_siswa.

ALTER TABLE `presensi_siswa`
  MODIFY COLUMN `status` ENUM('H','S','I','A','B') NOT NULL DEFAULT 'H'
  COMMENT 'H=Hadir, S=Sakit, I=Izin, A=Alpa, B=Bolos jam pelajaran';
