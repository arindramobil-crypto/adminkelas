<?php
declare(strict_types=1);

require_once __DIR__ . '/koneksi.php';

if (!function_exists('get_sekolah')) {
    function get_sekolah(bool $refresh = false): array
    {
        static $cache = null;
        if ($cache !== null && !$refresh) {
            return $cache;
        }

        $defaults = [
            'instansi'          => 'PEMERINTAH PROVINSI / YAYASAN PENDIDIKAN',
            'nama_sekolah'      => 'SMK NEGERI 1 CONTOH',
            'alamat'            => 'Jl. Pendidikan No. 123, Kec. Contoh, Kota Contoh — Telp. (021) 1234567',
            'website_email'     => 'Website: www.smkn1contoh.sch.id | Email: info@smkn1contoh.sch.id',
            'kota'              => 'Jakarta',
            'kepsek_nama'       => 'Drs. H. Nama Kepala Sekolah, M.Pd.',
            'kepsek_nip'        => '19700101 199501 1 001',
            'logo'              => null,
            'wa_api_url'        => '',
            'wa_api_token'      => '',
            'wa_aktif'          => 0,
            'wa_status_trigger' => 'A',
        ];

        try {
            $pdo = db();
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `pengaturan_sekolah` (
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
                ) ENGINE=InnoDB"
            );

            $row = $pdo->query('SELECT * FROM pengaturan_sekolah WHERE id = 1')->fetch();
            if (!$row) {
                $st = $pdo->prepare(
                    'INSERT INTO pengaturan_sekolah (id, instansi, nama_sekolah, alamat, website_email, kota, kepsek_nama, kepsek_nip, logo)
                     VALUES (1, ?, ?, ?, ?, ?, ?, ?, NULL)'
                );
                $st->execute([
                    $defaults['instansi'], $defaults['nama_sekolah'], $defaults['alamat'],
                    $defaults['website_email'], $defaults['kota'], $defaults['kepsek_nama'], $defaults['kepsek_nip']
                ]);
                $cache = $defaults;
            } else {
                $cache = array_merge($defaults, $row);
            }
        } catch (Throwable $e) {
            error_log('get_sekolah error: ' . $e->getMessage());
            $cache = $defaults;
        }

        return $cache;
    }
}

return get_sekolah();
