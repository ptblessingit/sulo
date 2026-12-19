# SULO

Aplikasi web PT SULO. Saat ini berisi kalkulator HPP (harga pokok produksi), harga jual, laba, dan titik impas stola Gereja Toraja dari biaya bahan (kain, benang, bordir, listrik), upah, dan overhead, serta pesanan stola, stok bahan, dan laba aktual. Modul Terbitan & Distribusi (katalog, pesanan, invoice, pengiriman) akan dipindahkan ke sini dari SIGET; peran, izin, dan salinan data organisasi sudah disiapkan untuk itu.

Dibangun dengan Laravel 12, Filament 5, dan MySQL (SQLite untuk pengembangan).

## Fitur

- **Master data:** bahan baku (riwayat harga tercatat otomatis), jenis stola dengan komposisi bahan dan proses produksi, proses produksi dan tarif upah, biaya overhead, mesin (penyusutan otomatis masuk overhead), strategi margin, pengaturan.
- **Kalkulator HPP:** pilih jenis stola, strategi margin, dan jumlah pesanan; rincian HPP, harga jual, laba, margin, total pesanan, dan BEP langsung tampil. Hasil bisa disimpan dan dicetak sebagai penawaran PDF.
- **Laporan:** simulasi harga untuk markup 20/30/40/50%, BEP per jenis stola, rekap perhitungan per periode, riwayat harga bahan. Ekspor PDF dan Excel.
- **Dasbor:** ringkasan dan grafik HPP dibanding harga jual.
- **Pengguna dan peran:** setiap akun harus punya minimal satu peran (lihat bagian Peran dan izin).
- **Organisasi (SIGET):** salinan Wilayah, Klasis, Jemaat, dan lembaga dari SIGET untuk pesanan dan pengiriman.

## Peran dan izin

Izin ditulis per aksi (`modul.aksi`, daftar lengkap di `app/Support/Izin.php`). Peran adalah kumpulan izin yang disimpan di database dan bisa diubah Admin dari menu Administrasi → Peran. Satu pengguna boleh punya beberapa peran.

| Peran | Isi |
|---|---|
| Admin SULO | Semua izin, termasuk izin baru kelak |
| Pimpinan | Melihat semua data, margin, kunci/buka kunci dan batalkan pesanan, batal pengiriman |
| Petugas Pesanan | Katalog dan edisi, pelanggan, catat dan konfirmasi pesanan |
| Keuangan | Invoice, pembayaran, melihat pesanan dan HPP |
| Petugas Gudang & Pengiriman | Menandai pesanan dikirim; batch, metode, resi, label, kemasan, alamat |
| Petugas Produksi | Master produksi, stok bahan, kalkulator HPP, tahap produksi pesanan (potong sampai selesai) |
| Pembaca | Hanya melihat |

Aturan pengaman: peran Admin hanya bisa diberikan dan akun Admin hanya bisa diubah oleh Admin; pengguna tidak bisa mengubah perannya sendiri; admin terakhir tidak bisa dicabut atau dihapus; hanya Admin yang mengubah isi peran. Saat pembaruan pertama, semua akun lama otomatis menjadi Admin supaya tidak ada yang terkunci; sesuaikan perannya dari menu Pengguna.

Pemulihan dari server: `php artisan sulo:beri-peran email@contoh.id admin`.

## Sinkronisasi organisasi

Sumber utama sejak Desember 2026 adalah **SIMPEG** (API baca-saja dari Data Center BPS): hanya nama unit Wilayah, Klasis, Jemaat, C.K., dan T.K. SULO menyimpan salinannya di tabel `organisasi` dan tidak memanggil SIMPEG setiap halaman dibuka.

- Pengaturan di `.env`: `SIMPEG_API_URL` (bawaan `https://simpeg.gerejatoraja.org/api/v1`) dan `SIMPEG_API_TOKEN`. Token diserahkan Data Center lewat pengelola sandi dan **hanya** disimpan di `.env` server, tidak di kode atau repositori. Token dikirim di header `Authorization: Bearer`, tidak pernah di URL. Berlaku sampai sekitar 19 Desember 2027.
- Uji setelah terpasang: `php artisan sulo:uji-simpeg`. Hasilnya (pohon organisasi tanpa kolom terlarang, `/pendeta` menjawab 403, dan pemetaan kode jenis unit) dikirim ke Data Center.
- Sinkron: tombol *Sinkronkan dari SIMPEG* di menu Administrasi → Organisasi, `php artisan sulo:sinkron-organisasi`, dan otomatis setiap hari pukul 02.17 WITA. Jadwal otomatis memerlukan cron server: `* * * * * cd /path/ke/sulo && php artisan schedule:run >> /dev/null 2>&1`.
- Kunci organisasi di SULO adalah kolom `uid`: UUID v5 yang selalu sama untuk satu id SIMPEG. Pesanan dan kelas harga merujuk `uid` ini, jadi sinkron ulang tidak memutus rujukan.
- Kode jenis unit SIMPEG dipetakan ke jenis SULO (`wilayah`→region, `klasis`→classis, `jemaat`→congregation, `ck`→branch_congregation, `tk`→worship_place). Bila `sulo:uji-simpeg` menunjukkan kode lain untuk C.K./T.K., tambahkan di `.env`, mis. `SIMPEG_JENIS="cabang_kebaktian:branch_congregation,tempat_kebaktian:worship_place"`.
- Batas SIMPEG 60 permintaan per menit: SULO memberi jeda sekitar 1 detik antarhalaman dan mencoba ulang sekali bila dijawab 429.
- Organisasi tidak pernah dihapus: yang hilang dari sumber hanya dinonaktifkan. Satu baris salah membatalkan seluruh sinkronisasi; bila lebih dari 20% organisasi aktif akan dinonaktifkan, sinkronisasi berhenti dan minta konfirmasi (`--paksa`).
- Cadangan: `--dari=siget` (API SIGET, juga menyalin alamat) atau berkas ekspor CSV/JSON (`php artisan sulo:sinkron-organisasi path/berkas.json`). SIMPEG tidak memberikan alamat; alamat penerima kiriman dikelola di SULO.

## Rumus

- Biaya bahan = Σ jumlah × (1 + susut%) × harga per satuan. Listrik dicatat sebagai bahan dengan satuan kWh.
- Upah = Σ menit ÷ 60 × tarif per jam, atau upah borongan per stola.
- Overhead bulanan = biaya overhead aktif + penyusutan mesin aktif ((harga beli − nilai sisa) ÷ umur ekonomis).
- Overhead per stola: per unit (overhead ÷ kapasitas per bulan) atau per menit (overhead ÷ total menit kerja per bulan × menit stola).
- HPP = bahan + upah + overhead.
- Harga jual: markup `HPP × (1 + %)`, margin `HPP ÷ (1 − %)`, atau nominal `HPP + Rp`, lalu dibulatkan ke atas.
- BEP per bulan = overhead bulanan ÷ (harga jual − biaya bahan − upah).

Logika ada di `app/Services/HppCalculator.php` dan diuji di `tests/Feature/HppCalculatorTest.php`.

## Menjalankan di komputer sendiri

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed          # termasuk data contoh (angka ilustrasi)
php artisan storage:link
php artisan serve
```

Buka http://localhost:8000/admin. Akun awal dibuat dari `ADMIN_EMAIL` dan `ADMIN_PASSWORD` di `.env` (bawaan: `admin@sulo.test` / `ganti-password-ini`). Akun tambahan dibuat dari menu Administrasi → Pengguna. Akun yang dibuat dengan `php artisan make:filament-user` belum punya peran sehingga belum bisa masuk; beri peran dengan `php artisan sulo:beri-peran`.

Tes: `php artisan test`.

## Memasang di VPS (Ubuntu 22.04/24.04)

**Cara cepat** (VPS bersih, record DNS A domain sudah mengarah ke IP VPS), sebagai root:

```bash
curl -fsSLO https://raw.githubusercontent.com/ptblessingit/sulo-hpp-stola/main/deploy/install-vps.sh
bash install-vps.sh hpp.domainanda.com email-admin@domainanda.com
```

Skrip memasang Nginx, PHP 8.3, MySQL, aplikasi, dan SSL, lalu menampilkan password admin sekali. Bila repositori dibuat Private, salin skrip ke VPS dengan `scp` dan ganti `REPO` di dalamnya dengan alamat yang bisa diakses server (mis. deploy key).

**Cara manual:**


1. Paket: `sudo apt install nginx mysql-server php8.3-fpm php8.3-{cli,mysql,mbstring,xml,curl,zip,gd,intl,bcmath} unzip git` lalu pasang Composer.
2. Database:
   ```sql
   CREATE DATABASE sulo_hpp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'sulo'@'localhost' IDENTIFIED BY 'PASSWORD_KUAT';
   GRANT ALL ON sulo_hpp.* TO 'sulo'@'localhost';
   ```
3. Kode: `sudo git clone https://github.com/ptblessingit/sulo-hpp-stola.git /var/www/sulo-hpp-stola`, lalu `composer install --no-dev --optimize-autoloader`.
4. `.env`: salin dari `.env.example`, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://DOMAIN_ANDA`, `DB_CONNECTION=mysql` beserta `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, serta `ADMIN_EMAIL` dan `ADMIN_PASSWORD`. Lalu `php artisan key:generate`.
5. `php artisan migrate --force --seed && php artisan storage:link && php artisan filament:optimize && php artisan optimize`
6. Hak akses: `sudo chown -R www-data:www-data storage bootstrap/cache`
7. Nginx: salin `deploy/nginx-sulo.conf` ke `/etc/nginx/sites-available/sulo`, ganti `DOMAIN_ANDA`, aktifkan, `sudo nginx -t && sudo systemctl reload nginx`.
8. SSL: `sudo apt install certbot python3-certbot-nginx && sudo certbot --nginx -d DOMAIN_ANDA`.
9. Setelah login pertama, ganti password admin dan hapus `ADMIN_PASSWORD` dari `.env`. Hapus atau ubah data contoh di menu Master data.

Pembaruan berikutnya: `./deploy/update.sh` dari folder aplikasi.
