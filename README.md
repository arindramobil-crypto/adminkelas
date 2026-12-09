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

---

## Flowchart Aplikasi

### 1. Alur Autentikasi & Routing 8 Peran Pengguna

```mermaid
flowchart TD
    Start(["Pengguna Membuka Aplikasi"]) --> CekLogin{"Sudah Login?"}
    CekLogin -- "Belum" --> LoginPage["Halaman Login (login.php)"]
    LoginPage --> PublikJadwal["Akses Publik: Jadwal Pelajaran (/jadwal)"]
    LoginPage --> SubmitLogin["Input Username & Password"]
    SubmitLogin --> AuthCheck{"Validasi CSRF, Password & Role"}
    AuthCheck -- "Gagal" --> LoginPage
    AuthCheck -- "Berhasil" --> RoleRouter{"Deteksi Role (8 Peran)"}
    CekLogin -- "Sudah" --> RoleRouter

    RoleRouter -- "admin" --> DAdmin["Dashboard Operasional Admin"]
    RoleRouter -- "kepsek" --> DKepsek["Dashboard Eksekutif Kepsek (Read-Only)"]
    RoleRouter -- "kurikulum" --> DKur["Dashboard Wakasek Kurikulum"]
    RoleRouter -- "kesiswaan / bk" --> DKes["Monitoring BK & Kesiswaan"]
    RoleRouter -- "sarpras" --> DSar["Inventaris Masalah Sarpras"]
    RoleRouter -- "guru" --> DGuru["Dashboard Guru & Jadwal Hari Ini"]
    RoleRouter -- "siswa" --> DSiswa["Portal Siswa (/siswa/dashboard)"]

    DAdmin --> Profil["Profil & Ubah Password (profil.php)"]
    DKepsek --> Profil
    DKur --> Profil
    DKes --> Profil
    DSar --> Profil
    DGuru --> Profil
    DSiswa --> Profil
```

### 2. Alur KBM Real-Time Guru (Form Terpadu 1 Layar)

```mermaid
flowchart TD
    GStart(["Guru Login & Buka Dashboard"]) --> JadwalHari["Lihat Jadwal Mengajar Hari Ini"]
    JadwalHari --> BukaForm["Klik Isi KBM Sekarang (/guru/jurnal/create)"]
    BukaForm --> AutoScan["Kartu 1: Auto Check-In Waktu & Tangkap GPS Kelas"]
    AutoScan --> CekTelat{"Waktu Scan > jam_mulai + 15 Menit?"}
    CekTelat -- "Ya" --> StatusTelat["Status Otomatis: Terlambat (+X menit)"]
    CekTelat -- "Tidak" --> StatusHadir["Status Otomatis: Hadir Mengajar"]

    StatusTelat --> Kartu2["Kartu 2: Isi Materi, Kegiatan & Foto Kamera"]
    StatusHadir --> Kartu2
    Kartu2 --> Kartu3["Kartu 3: Presensi Siswa (Semua Hadir / Tandai S, I, A, B)"]
    Kartu3 --> Kartu4{"Kartu 4: Ada Permasalahan di Kelas?"}
    Kartu4 -- "Ya" --> FormMasalah["Pilih Kategori, Siswa Terkait, Urgensi & Deskripsi"]
    Kartu4 -- "Tidak" --> KlikSimpan["Klik 1 Tombol: Simpan Administrasi KBM"]
    FormMasalah --> KlikSimpan

    KlikSimpan --> DBTx["Transaksi Database Atomik"]
    DBTx --> SaveJurnal["Simpan jurnal_kelas & presensi_siswa"]
    DBTx --> SavePmg["Simpan presensi_mengajar_guru"]
    DBTx --> SaveMasalah["Simpan permasalahan_kelas (jika dilaporkan)"]

    SaveJurnal --> CekWA{"Notifikasi WA Aktif & Ada S/I/A/B?"}
    CekWA -- "Ya" --> KirimWA["Kirim WhatsApp Otomatis ke Orang Tua"]
    CekWA -- "Tidak" --> Selesai(["Selesai & Tampil di Monitoring Real-Time"])
    KirimWA --> Selesai
```

### 3. Alur Piket Kelas, Konfirmasi Siswa & Eskalasi Permasalahan Lintas Bidang

```mermaid
flowchart LR
    subgraph Kelas ["Aktivitas di Kelas"]
        Siswa["Portal Siswa / Ketua Kelas"]
        Guru["Guru Pengajar"]
    end

    subgraph Monitoring ["Monitoring & Piket Real-Time"]
        KonfGuru["Konfirmasi Kehadiran Guru"]
        Piket["Piket & Guru Pengganti (/admin/piket-kelas)"]
        DashAdmin["Dashboard Admin & Kurikulum"]
    end

    subgraph Eskalasi ["Distribusi Masalah Otomatis per Bidang"]
        KatDis["Kedisiplinan / Bolos"] --> BK["BK & Kesiswaan + Alert Alpa >= 3x"]
        KatBel["Kesulitan Belajar"] --> Kur["Wakasek Kurikulum"]
        KatSar["Sarana & Prasarana + Foto Bukti"] --> Sar["Wakasek Sarpras + Estimasi Perbaikan"]
        KatWali["Semua Masalah Kelas Binaan"] --> Wali["Wali Kelas (/guru/masalah-kelas-binaan)"]
    end

    subgraph Output ["Pimpinan & Bukti Fisik"]
        Kepsek["Dashboard Eksekutif Kepala Sekolah"]
        Laporan["Laporan & Rekap: Cetak PDF & Export Excel"]
    end

    Siswa -- "Guru Belum Hadir / Kosong" --> KonfGuru
    KonfGuru --> Piket
    Piket -- "Catat Guru Pengganti / Tugas Mandiri" --> DashAdmin
    Siswa -- "Lapor Kerusakan Fasilitas" --> KatSar

    Guru -- "Simpan Jurnal & Masalah" --> KatDis
    Guru -- "Simpan Jurnal & Masalah" --> KatBel
    Guru -- "Simpan Jurnal & Masalah" --> KatSar
    Guru -- "Simpan Jurnal & Masalah" --> KatWali

    BK -- "Catat Pembinaan -> Selesai" --> Laporan
    Kur -- "Tindak Lanjut -> Selesai" --> Laporan
    Sar -- "Update Perbaikan -> Selesai" --> Laporan
    Wali -- "Tindak Lanjut -> Selesai" --> Laporan

    DashAdmin --> Kepsek
    BK --> Kepsek
    Sar --> Kepsek
    Kur --> Kepsek
```

### 4. Matriks Hak Akses Menu per Role

| Role | Dashboard Utama | Kelola Master & Jadwal | Piket & Pengganti | Permasalahan Kelas | Laporan PDF/Excel | Profil & Password |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Admin** | `/admin/index.php` | Penuh (+ Manajemen User & Pengaturan) | Penuh | Semua Kategori | Penuh | Ya |
| **Kepala Sekolah** | `/kepsek/dashboard` | Read-Only Monitoring | Monitoring | Read-Only (Urgensi Tinggi) | Penuh | Ya |
| **Waka Kurikulum** | `/kurikulum/dashboard` | Kelas, Mapel, Siswa (+ Generate Akun), Jadwal | Penuh | Khusus Kesulitan Belajar | Penuh | Ya |
| **Waka Kesiswaan** | `/kesiswaan/monitoring` | Data Siswa | Penuh | Khusus Disiplin/Bolos | Sesuai Bidang | Ya |
| **Guru BK** | `/kesiswaan/monitoring` | - | - | Khusus Disiplin/Bolos | Sesuai Bidang | Ya |
| **Waka Sarpras** | `/sarpras/inventaris-masalah` | - | - | Khusus Sarana & Prasarana | Sesuai Bidang | Ya |
| **Guru / Wali Kelas** | `/guru/index.php` | Jadwal Mengajar & Form KBM 1 Layar | - | Kelas Binaan & Laporan Sendiri | Jurnal & Kelas Binaan | Ya |
| **Siswa** | `/siswa/dashboard` | Jadwal Pelajaran (`/jadwal`) | Konfirmasi Guru | Lapor Fasilitas ke Sarpras | Rekap Pribadi | Ya |
