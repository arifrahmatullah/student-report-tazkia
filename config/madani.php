<?php

return [
    // API ibadah & hafalan aplikasi matrikulasi MADANI. Kartu "Ibadah dan hafalan" nonaktif bila token kosong.
    'base_url' => env('MADANI_BASE_URL', 'https://matrikulasi.tazkia.ac.id'),
    'api_token' => env('MADANI_API_TOKEN'),
    'timeout' => (int) env('MADANI_TIMEOUT', 5),

    // Lama cache (detik). Mahasiswa yang bukan peserta matrikulasi (404) juga di-cache agar tidak ditanya terus.
    'ttl' => 300,
    'ttl_bukan_peserta' => 900,
];
