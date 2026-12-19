# Panduan Deployment Staging

Panduan ini memakai Ubuntu 24.04, Nginx, PHP-FPM, dan PostgreSQL di satu server. Ganti `staging.example.com`, `/var/www/monitoring-cr`, dan nama akun sesuai server Anda.

**Yang sudah dicoba:** instalasi Composer tanpa paket pengembang, migrasi dengan akun database biasa, cache, pembuatan admin, pengalihan HTTPS, backup, restore, dan rollback satu migrasi. Semuanya berhasil pada 17 Desember 2026 di salinan proyek pada Windows.

**Yang belum dicoba:** perintah khusus Ubuntu, Nginx, dan Certbot. Baca dulu setiap perintah sebelum menjalankannya.

## 1. Kebutuhan server

| Kebutuhan | Nilai |
|---|---|
| Server | 2 vCPU, RAM 4 GB, penyimpanan 40 GB (perkiraan awal) |
| PHP | 8.2 atau lebih baru |
| Ekstensi PHP | `pdo_pgsql`, `pgsql`, `mbstring`, `xml`, `dom`, `curl`, `gd`, `zip`, `intl`, `bcmath`, `fileinfo`, `opcache` |
| PostgreSQL | 14 atau lebih baru. Diuji pada versi 18 |
| Lainnya | Composer 2, Git, Nginx, domain yang mengarah ke server, dan akun SMTP |

Node.js tidak diperlukan karena tidak ada halaman yang memakai hasil build Vite. Browser pengguna butuh internet, karena font, ikon, dan CSS halaman login diambil dari CDN.

```bash
sudo apt update
sudo apt install nginx postgresql git unzip composer \
  php-fpm php-cli php-pgsql php-mbstring php-xml php-curl php-gd php-zip php-intl php-bcmath
php -v && php -m | grep -iE 'pgsql|opcache|gd|intl'
```

Atur `/etc/php/8.3/fpm/conf.d/99-monitoring-cr.ini` (sesuaikan versi PHP):

```ini
memory_limit = 256M
upload_max_filesize = 6M
post_max_size = 24M
max_execution_time = 60
opcache.enable = 1
expose_php = Off
```

Batas lampiran di aplikasi adalah 5 MB per berkas dan satu form bisa memuat tiga berkas. Ekspor CSV pada data besar memakai sampai sekitar 210 MB.

## 2. PostgreSQL

Buat akun khusus aplikasi, bukan `postgres`. Perintah `\password` meminta password tanpa menampilkannya.

```bash
sudo -u postgres psql
```

```sql
CREATE ROLE cr_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
\password cr_app
CREATE DATABASE cr_monitoring_staging OWNER cr_app;
\q
```

Migrasi memasang ekstensi `pg_trgm`. Pemilik database boleh memasangnya sendiri. Pastikan port 5432 tidak terbuka ke internet.

## 3. Kode aplikasi

```bash
sudo mkdir -p /var/www/monitoring-cr && sudo chown $USER:www-data /var/www/monitoring-cr
git clone <URL-REPOSITORY> /var/www/monitoring-cr
cd /var/www/monitoring-cr
git checkout <TAG-ATAU-COMMIT-RILIS>
composer install --no-dev --optimize-autoloader --no-interaction
```

## 4. Environment

```bash
cp .env.staging.example .env
chmod 640 .env
php artisan key:generate
```

Isi nilai berikut di `.env`:

| Variabel | Isi |
|---|---|
| `APP_URL` | `https://staging.example.com`. Tautan reset password dibentuk dari sini |
| `APP_TIMEZONE` | Biarkan `Asia/Jakarta`. Jangan diubah setelah ada data |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Sesuai langkah 2 |
| `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Akun SMTP |
| `TRUSTED_PROXIES` | IP proxy, hanya bila HTTPS berakhir di load balancer |

Jangan ubah `APP_ENV=staging`, `APP_DEBUG=false`, `FORCE_HTTPS=true`, dan `SESSION_SECURE_COOKIE=true`. Simpan salinan `APP_KEY` di pengelola password. Bila hilang, semua sesi dan data terenkripsi tidak bisa dibaca.

## 5. Migrasi dan akun admin pertama

```bash
php artisan migrate --force
php artisan migrate:status
```

Buat admin pertama. Password acak ditampilkan sekali, jadi catat lalu ganti setelah login. Ganti nama dan emailnya.

```bash
php artisan tinker --execute="\$p = App\Models\User::generatePassword(); App\Models\User::create(['name' => 'Administrator', 'email' => 'admin@example.com', 'password' => \$p, 'role' => 'admin']); echo \$p;"
```

Bila UAT membutuhkan data contoh, jalankan ini **sebelum** langkah 7. Spasi di awal baris pertama mencegah password masuk ke riwayat shell.

```bash
 export DEMO_ACCOUNT_PASSWORD='password-sementara-yang-kuat'
php artisan db:seed --class=UserSeeder --force
php artisan db:seed --class=DemoDataSeeder --force
unset DEMO_ACCOUNT_PASSWORD
```

## 6. Permission

```bash
sudo chown -R $USER:www-data /var/www/monitoring-cr
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

Lampiran disimpan di `storage/app/private` dan hanya bisa dibuka lewat aplikasi. `php artisan storage:link` tidak diperlukan untuk instalasi baru.

Bila membawa lampiran lama di `storage/app/public`, lihat rencananya dengan `php artisan lampiran:pindah-privat`, lalu pindahkan dengan menambah `--jalankan`.

## 7. Cache

Jalankan setiap kali kode atau `.env` berubah:

```bash
php artisan optimize
sudo systemctl reload php8.3-fpm
```

## 8. Nginx

Simpan sebagai `/etc/nginx/sites-available/monitoring-cr`. Root harus folder `public`, bukan folder proyek.

```nginx
server {
    listen 80;
    server_name staging.example.com;
    root /var/www/monitoring-cr/public;
    index index.php;
    charset utf-8;
    client_max_body_size 24M;
    server_tokens off;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/monitoring-cr /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

## 9. SSL/HTTPS

Aplikasi selalu mengalihkan HTTP ke HTTPS, jadi login belum bisa dipakai sebelum langkah ini selesai.

```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d staging.example.com
sudo certbot renew --dry-run
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

Bila browser menampilkan "too many redirects", HTTPS berakhir di proxy. Isi `TRUSTED_PROXIES` dengan IP proxy, lalu ulangi langkah 7.

## 10. Queue dan scheduler

**Tidak perlu dipasang.** Aplikasi belum punya pekerjaan antrean maupun jadwal. Email reset password dikirim langsung setelah halaman selesai dikirim.

## 11. Backup

Yang harus dicadangkan adalah database dan `storage/app`. Simpan password di `~/.pgpass` dengan permission 600, bukan di skrip.

```bash
sudo mkdir -p /var/backups/monitoring-cr && sudo chown $USER /var/backups/monitoring-cr && chmod 700 /var/backups/monitoring-cr
```

Simpan sebagai `~/backup-cr.sh`:

```bash
#!/bin/bash
set -euo pipefail
WAKTU=$(date +%Y%m%d-%H%M)
TUJUAN=/var/backups/monitoring-cr
pg_dump -h 127.0.0.1 -U cr_app -Fc cr_monitoring_staging -f "$TUJUAN/db-$WAKTU.dump"
tar -czf "$TUJUAN/berkas-$WAKTU.tar.gz" -C /var/www/monitoring-cr/storage app
find "$TUJUAN" -type f -mtime +14 -delete
```

Jadwalkan setiap pukul 01.30 lewat `crontab -e`:

```cron
30 1 * * * /bin/bash $HOME/backup-cr.sh
```

Salin hasilnya ke tempat lain, karena backup di server yang sama ikut hilang bila server rusak. Uji restore ke database kosong sebelum UAT:

```bash
sudo -u postgres createdb -O cr_app cr_restore_test
pg_restore -h 127.0.0.1 -U cr_app --no-owner --exit-on-error -d cr_restore_test /var/backups/monitoring-cr/db-<WAKTU>.dump
psql -h 127.0.0.1 -U cr_app cr_restore_test -c "SELECT count(*) FROM change_requests"
```

## 12. Memperbarui versi

```bash
cd /var/www/monitoring-cr
bash ~/backup-cr.sh
git rev-parse HEAD
php artisan down
git fetch --tags && git checkout <TAG-BARU>
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize
sudo systemctl reload php8.3-fpm
php artisan up
```

Catat hasil `git rev-parse HEAD`. Itu versi yang dipakai bila perlu rollback.

## 13. Rollback

**Bila versi baru tidak mengubah database,** cukup kembalikan kodenya:

```bash
php artisan down
git checkout <COMMIT-SEBELUMNYA>
composer install --no-dev --optimize-autoloader --no-interaction
php artisan optimize && sudo systemctl reload php8.3-fpm
php artisan up
```

**Bila versi baru menjalankan migrasi,** pulihkan juga database dari backup langkah 12. Semua data yang masuk setelah backup itu akan hilang, jadi beri tahu pengguna lebih dulu. Restore dilakukan ke database baru agar yang lama masih tersedia:

```bash
sudo -u postgres createdb -O cr_app cr_monitoring_rollback
pg_restore -h 127.0.0.1 -U cr_app --no-owner --exit-on-error -d cr_monitoring_rollback /var/backups/monitoring-cr/db-<WAKTU>.dump
```

Ubah `DB_DATABASE` menjadi `cr_monitoring_rollback`, lalu jalankan `php artisan optimize` sebelum `php artisan up`. Jangan mengandalkan `migrate:rollback` pada data nyata, karena kolom yang dihapus tidak bisa dikembalikan.

## Checklist

**Sebelum deployment**
- [ ] Semua perubahan sudah di-commit dan diberi tag
- [ ] `php artisan test` lulus pada commit itu
- [ ] DNS mengarah ke server
- [ ] Akun SMTP sudah diuji

**Sesudah deployment**
- [ ] `https://staging.example.com/up` menjawab 200
- [ ] Alamat `http://` dialihkan ke `https://`
- [ ] `php artisan about` menampilkan environment `staging`, debug `OFF`, dan timezone `Asia/Jakarta`
- [ ] `https://staging.example.com/.env` tidak bisa dibuka
- [ ] Admin bisa login dan password awalnya sudah diganti
- [ ] Email reset password diterima dan tautannya benar
- [ ] Unggah PDF 5 MB berhasil dan berkasnya bisa dibuka lagi
- [ ] Ekspor PDF dan CSV berhasil
- [ ] Backup pertama sudah dibuat dan berhasil di-restore
- [ ] `storage/logs` tidak berisi error baru
