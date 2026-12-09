-- Migration: 005_enhance_permasalahan_sarpras_and_kategori.sql
-- Tujuan:
-- 1. Memperluas kategori_masalah menjadi VARCHAR(80) agar mendukung kategori terstruktur
--    untuk bidang Kurikulum (Kesulitan Belajar), BK/Kesiswaan (Kedisiplinan/Sikap Siswa,
--    Keterlambatan/Bolos Jam Pelajaran), dan Sarpras (Sarana & Prasarana).
-- 2. Menambahkan kolom foto_bukti (untuk dokumentasi kerusakan/kejadian) dan
--    estimasi_selesai (tanggal target penyelesaian perbaikan oleh Sarpras).

ALTER TABLE `permasalahan_kelas`
  MODIFY COLUMN `kategori_masalah` VARCHAR(80) NOT NULL DEFAULT 'Kedisiplinan/Sikap Siswa',
  ADD COLUMN `foto_bukti` VARCHAR(255) DEFAULT NULL COMMENT 'Nama file foto bukti di uploads/masalah/' AFTER `deskripsi_masalah`,
  ADD COLUMN `estimasi_selesai` DATE DEFAULT NULL COMMENT 'Estimasi tanggal penyelesaian perbaikan (Sarpras/Tindak Lanjut)' AFTER `catatan_tindak_lanjut`;
