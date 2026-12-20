<?php

return [
    // Formulir pesanan publik /pesan-terbitan (dipindah dari SIGET). Mati sampai sengaja dinyalakan.
    'pesanan_publik' => [
        'aktif' => (bool) env('TERBITAN_PESANAN_PUBLIK', false),
        // Kode edisi yang dipesan lewat formulir; terbitannya harus berkode MJ dan RH.
        'mj' => env('TERBITAN_MJ_EDISI', 'MJ-2027'),
        'rh' => env('TERBITAN_RH_EDISI', 'RH-2027-01'),
        // Kontak perubahan pesanan yang ditampilkan di formulir (sama dengan SIGET).
        'kontak' => [
            'nama' => env('TERBITAN_KONTAK_NAMA', 'Matelda Simak'),
            'wa' => env('TERBITAN_KONTAK_WA', '6282131438585'),
            'tampil' => env('TERBITAN_KONTAK_TAMPIL', '+62 821-3143-8585'),
        ],
    ],
];
