<?php

return [

    // Alihkan semua akses HTTP ke HTTPS. Aktif otomatis di staging dan production.
    'force_https' => (bool) env('FORCE_HTTPS', in_array(env('APP_ENV'), ['staging', 'production'], true)),

    // IP reverse proxy / load balancer yang dipercaya (pisahkan dengan koma). Wajib diisi bila
    // HTTPS berakhir di proxy, agar aplikasi tahu koneksi aslinya aman dan membaca IP asli pengguna.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
