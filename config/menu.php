<?php

// Menu navigasi per role. 'aktif' = pola nama route untuk menandai menu terpilih.
// Item dengan 'anak' tampil sebagai menu tarik-turun, supaya bilah atas tidak sesak.
$komunikasi = ['label' => 'Komunikasi', 'anak' => [
    ['label' => 'Pesan', 'route' => 'akademik.pesan.index', 'aktif' => 'akademik.pesan.*'],
    ['label' => 'Reminder KRS', 'route' => 'akademik.reminder-krs.index', 'aktif' => 'akademik.reminder-krs.*'],
    ['label' => 'Kirim Template', 'route' => 'akademik.kirim-template.index', 'aktif' => 'akademik.kirim-template.*'],
    ['label' => 'Tes Template', 'route' => 'akademik.info-akses.index', 'aktif' => 'akademik.info-akses.*'],
    ['label' => 'Log WhatsApp', 'route' => 'akademik.log-wa.index', 'aktif' => 'akademik.log-wa.*'],
]];
$nomorOrtu = ['label' => 'Nomor Orang Tua', 'route' => 'akademik.nomor-ortu.index', 'aktif' => 'akademik.nomor-ortu.*'];

return [
    'orangtua' => [
        ['label' => 'Beranda', 'route' => 'orangtua.beranda', 'aktif' => 'orangtua.beranda'],
        ['label' => 'Pesan', 'route' => 'orangtua.pesan.index', 'aktif' => 'orangtua.pesan.*'],
    ],
    'akademik' => [
        ['label' => 'Beranda', 'route' => 'akademik.beranda', 'aktif' => 'akademik.beranda'],
        $komunikasi,
        $nomorOrtu,
    ],
    'admin' => [
        ['label' => 'Beranda', 'route' => 'admin.beranda', 'aktif' => 'admin.beranda'],
        ['label' => 'Laporan', 'route' => 'admin.laporan.index', 'aktif' => 'admin.laporan.*'],
        $komunikasi,
        ['label' => 'Data', 'anak' => [
            $nomorOrtu,
            ['label' => 'Penandatangan', 'route' => 'admin.penandatangan.index', 'aktif' => 'admin.penandatangan.*'],
            ['label' => 'Pengguna', 'route' => 'admin.pengguna.index', 'aktif' => 'admin.pengguna.*'],
        ]],
    ],
];
