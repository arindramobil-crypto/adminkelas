# Sistem Informasi Administrasi Kelas (Admin Kelas)

Aplikasi web berbasis **PHP 8+ (Native PDO) + MySQL + Bootstrap 5** untuk pengelolaan aktivitas KBM di kelas secara real-time, mendukung **8 peran pengguna** (`admin`, `kepsek`, `kurikulum`, `kesiswaan`, `bk`, `sarpras`, `guru`, `siswa`).

## Fitur Utama
- **Multi-Role (8 Peran)** dengan hak akses terpisah & sidebar dinamis.
- **Form KBM Terpadu 1 Layar (`/guru/jurnal/create`)**: Mobile-first dengan 4 kartu (Presensi Guru Pengajar + deteksi keterlambatan otomatis > 15 menit & GPS, Jurnal Mengajar + kamera langsung, Presensi Siswa cepat `H/S/I/A/B`, dan Pelaporan Permasalahan Kelas).
- **Piket Kelas & Guru Pengganti (`/admin/piket-kelas`)**: Pencatatan guru pengganti dan tugas mandiri/kelas kosong secara real-time.
- **Monitoring & Penyelesaian Permasalahan Kelas**:
  - Admin (`/admin/permasalahan`), Wali Kelas (`/guru/masalah-kelas-binaan`), Kurikulum (`/kurikulum/dashboard`), BK & Kesiswaan (`/kesiswaan/monitoring` dengan peringatan dini otomatis siswa Alpa >= 3x), dan Sarpras (`/sarpras/inventaris-masalah` dengan foto bukti & estimasi penyelesaian).
- **Portal Siswa (`/siswa/dashboard`) & Jadwal Publik (`/jadwal`)**: Rekap kehadiran pribadi, jadwal kelas hari ini, tombol konfirmasi kehadiran guru, dan form lapor kendala fasilitas kelas ke Sarpras.
- **Dashboard Eksekutif Kepala Sekolah (`/kepsek/dashboard`)**: Tampilan read-only KPI sekolah, grafik kehadiran per tingkat/jurusan, dan daftar masalah urgensi tinggi/kritis.
- **Auto-Generate Akun Siswa**: Pembuatan akun siswa massal (seluruh siswa atau khusus pengurus kelas) dengan NIS sebagai username & password default.
- **Laporan & Rekapitulasi (`laporan.php`)**: Cetak PDF (lengkap kop sekolah & tanda tangan) serta ekspor Excel (`.xls`), termasuk Laporan Permasalahan & Penanganan Kelas.
- **Profil & Keamanan Akun (`profil.php`)**: Setiap pengguna dapat mengubah data profil, foto profil, username, dan password secara mandiri.

## Instalasi Lokal (XAMPP)
1. Letakkan proyek di `htdocs/adminkelas`.
2. Sesuaikan koneksi database di `config/koneksi.php`.
3. Impor `database.sql` ke MySQL (`admin_kelas`).
4. (Opsional) Isi data contoh untuk seluruh 8 role via terminal:
   ```bash
   php migrations/seed_demo.php
   ```
5. Akses melalui `http://localhost/adminkelas/`.
