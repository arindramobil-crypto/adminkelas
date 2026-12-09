<?php
declare(strict_types=1);

/**
 * Konfigurasi CRUD master data (whitelist: hanya tabel/kolom di sini yang bisa diakses API).
 * type: text | select | enum | password
 */
return [
    'guru' => [
        'title' => 'Guru / User', 'table' => 'users',
        'list'  => 'SELECT id, nama_lengkap, nip_nis, username, role FROM users ORDER BY nama_lengkap',
        'columns' => ['nama_lengkap' => 'Nama', 'nip_nis' => 'NIP/NIS', 'username' => 'Username', 'role' => 'Role'],
        'fields' => [
            'nama_lengkap' => ['label' => 'Nama Lengkap', 'type' => 'text', 'required' => true],
            'nip_nis'      => ['label' => 'NIP/NIS', 'type' => 'text', 'nullable' => true],
            'username'     => ['label' => 'Username', 'type' => 'text', 'required' => true],
            'password'     => ['label' => 'Password (kosongkan jika tidak diubah)', 'type' => 'password'],
            'role'         => ['label' => 'Role', 'type' => 'enum', 'options' => [
                'guru'      => 'Guru',
                'admin'     => 'Admin',
                'kurikulum' => 'Waka Kurikulum',
                'kesiswaan' => 'Waka Kesiswaan',
                'bk'        => 'Guru BK',
                'sarpras'   => 'Waka Sarpras',
                'kepsek'    => 'Kepala Sekolah',
                'siswa'     => 'Siswa',
            ], 'required' => true],
        ],
    ],
    'kelas' => [
        'title' => 'Kelas', 'table' => 'kelas',
        'list'  => 'SELECT k.id, k.nama_kelas, k.wali_kelas_id, u.nama_lengkap AS wali_kelas
                    FROM kelas k LEFT JOIN users u ON u.id = k.wali_kelas_id ORDER BY k.nama_kelas',
        'columns' => ['nama_kelas' => 'Nama Kelas', 'wali_kelas' => 'Wali Kelas'],
        'fields' => [
            'nama_kelas'    => ['label' => 'Nama Kelas (mis. X TKJ 1)', 'type' => 'text', 'required' => true],
            'wali_kelas_id' => ['label' => 'Wali Kelas', 'type' => 'select', 'nullable' => true,
                                'source' => "SELECT id, nama_lengkap AS label FROM users WHERE role='guru' ORDER BY nama_lengkap"],
        ],
    ],
    'mapel' => [
        'title' => 'Mata Pelajaran', 'table' => 'mapel',
        'list'  => 'SELECT id, kode_mapel, nama_mapel FROM mapel ORDER BY kode_mapel',
        'columns' => ['kode_mapel' => 'Kode', 'nama_mapel' => 'Nama Mapel'],
        'fields' => [
            'kode_mapel' => ['label' => 'Kode Mapel', 'type' => 'text', 'required' => true],
            'nama_mapel' => ['label' => 'Nama Mapel', 'type' => 'text', 'required' => true],
        ],
    ],
    'siswa' => [
        'title' => 'Siswa', 'table' => 'siswa',
        'list'  => "SELECT s.id, s.nis, s.nama_siswa, s.jenis_kelamin, s.kelas_id, s.no_wa_ortu, s.is_pengurus_kelas, s.status_aktif,
                           k.nama_kelas, IF(s.status_aktif=1,'Aktif','Nonaktif') AS status,
                           u.id AS user_id, u.username AS akun_username
                    FROM siswa s
                    LEFT JOIN kelas k ON k.id = s.kelas_id
                    LEFT JOIN users u ON u.siswa_id = s.id AND u.role = 'siswa'
                    ORDER BY k.nama_kelas, s.nama_siswa",
        'columns' => ['nis' => 'NIS', 'nama_siswa' => 'Nama', 'jenis_kelamin' => 'L/P', 'nama_kelas' => 'Kelas', 'no_wa_ortu' => 'No. WA Ortu', 'status' => 'Status'],
        'fields' => [
            'nis'               => ['label' => 'NIS', 'type' => 'text', 'required' => true],
            'nama_siswa'        => ['label' => 'Nama Siswa', 'type' => 'text', 'required' => true],
            'jenis_kelamin'     => ['label' => 'Jenis Kelamin', 'type' => 'enum', 'options' => ['L' => 'Laki-laki', 'P' => 'Perempuan'], 'required' => true],
            'kelas_id'          => ['label' => 'Kelas', 'type' => 'select', 'nullable' => true,
                                    'source' => 'SELECT id, nama_kelas AS label FROM kelas ORDER BY nama_kelas'],
            'no_wa_ortu'        => ['label' => 'No. WA Orang Tua', 'type' => 'text', 'nullable' => true],
            'is_pengurus_kelas' => ['label' => 'Pengurus Kelas', 'type' => 'enum', 'options' => ['0' => 'Bukan', '1' => 'Pengurus Kelas']],
            'status_aktif'      => ['label' => 'Status', 'type' => 'enum', 'options' => ['1' => 'Aktif', '0' => 'Nonaktif'], 'required' => true],
        ],
    ],
];
