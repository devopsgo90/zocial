# Zocial — instalasi Docker

Panel admin (owner) dan panel user berjalan dari image yang sama, dipisahkan
oleh **hostname**: `admin.localhost` untuk admin, `localhost` untuk user. Penyorotan
host itu bukan sekadar konvensi — aplikasi memakai `EnforceHostBoundary`, jadi
route admin hanya akan menjawab pada `ADMIN_DOMAIN` dan route user hanya pada
host lain. Karena itu admin butuh hostname, bukan port terpisah.

## Prasyarat

- Docker Desktop + Docker Compose v2 (di WSL: `docker compose version`)
- ±2 GB RAM kosong untuk build, ±3 GB disk untuk image + data
- Port 8089 tidak dipakai aplikasi lain (ubah lewat `ZOCAL_PORT` di `.env`)

## Cepat mulai

```bash
cd zocial
./install.sh
```

`install.sh`:

1. membuat `.env` (APP_KEY dan DB password diacak otomatis) dan `.owner.env`
   berisi 3 baris: email owner, nama owner, password owner (mode 600),
2. build image,
3. **meminta konfirmasi** sebelum `docker compose up -d`,
4. menunggu health check `app` dan menampilkan status.

Isi password owner saat diminta (min. 12 karakter). 2FA tidak aktifkan
otomatis supaya secret TOTP tidak ditulis ke log — lihat [Aktifkan 2FA](#aktifkan-2fa).

## URL

| Layanan | URL |
|---|---|
| Panel user (landing, register, feed) | http://localhost:8089/ |
| Panel admin owner | http://admin.localhost:8089/ |
| Health check | http://localhost:8089/up |

Login admin: email/password owner, lalu ikuti enroll 2FA bila sudah diaktifkan.

### Hostname `admin.localhost`

Chrome/Edge dan Chrome Android menyelesaikan `*.localhost` ke 127.0.0.1 secara
built-in. Kalau browser Anda (umumnya Firefox) atau aplikasi lain tidak,
tambah di host OS:

- Linux/WSL: `/etc/hosts` → `127.0.0.1 admin.localhost`
- Windows: `C:\Windows\System32\drivers\etc\hosts` (butuh Administrator)
  → `127.0.0.1 admin.localhost`

Alternatif: set `ADMIN_DOMAIN=admin.zocial.local` dan pakai hostname yang
sama, atau akses lewat reverse proxy TLS di depan port ini (production).

## File yang dipakai

| File | Isi |
|---|---|
| `docker-compose.yml` | definisi layanan: db, redis, setup (one-shot), app, queue, scheduler |
| `docker/Dockerfile` | multi-stage: build asset Node + composer install + runtime php-fpm/nginx |
| `docker/nginx/` | nginx (fastcgi → php-fpm 127.0.0.1:9000) |
| `docker/supervisor/` | menjalankan php-fpm dan nginx, restart otomatis |
| `docker/entrypoint.sh` | sihak direktur storage, chown, migrasi, lalu supervisord |
| `docker/setup.sh` | one-shot: migrasi + provisioning owner |
| `.env` | konfigurasi runtime (gitignored, 600) |
| `.owner.env` | kredensial owner, 3 baris (gitignored, 600) |

Volume: `db-data` (PostgreSQL), `redis-data` (cache/queue/session),
`zocial-storage` (media, log, framework cache).

## Perintah umum

```bash
docker compose ps                 # status + health
docker compose logs -f app        # log app/nginx/php-fpm
docker compose logs -f queue
docker compose exec app php artisan tinker   # shell artisan
docker compose exec db psql -U zocial zocial
```

### Backup (database + media)

```bash
mkdir -p backup
docker compose exec -T db pg_dump -U zocial zocial | gzip > backup/db-$(date +%F).sql.gz
docker run --rm -v zocial_zocial-storage:/data:ro -v "$PWD/backup":/backup alpine \
  tar czf /backup/media-$(date +%F).tgz -C /data .
```

Nama volume bisa dicek dengan `docker volume ls | grep zocial`.

### Restore

```bash
docker compose down
docker volume create zocial_zocial-storage
docker run --rm -v zocial_zocial-storage:/data -v "$PWD/backup":/backup alpine \
  sh -c 'cd /data && tar xzf /backup/media-YYYY-MM-DD.tgz'
# restore DB ke container db yang sudah running, lalu:
docker compose up -d
gunzip -c backup/db-YYYY-MM-DD.sql.gz | docker compose exec -T db psql -U zocial zocial
```

(Sebaiknya restore DB ke volume/cluster baru, lalu verifikasi jumlah baris,
sebelum menimpa data produksi.)

### Update

```bash
git pull
./install.sh          # build + konfirmasi + up (migrasi berjalan otomatis)
```

### Hapus total

```bash
./install.sh --down              # berhenti, data tetap
./install.sh --down-volumes      # berhenti + hapus database/media (permanen)
```

## Variabel penting di `.env`

| Variabel | Default | Catatan |
|---|---|---|
| `ZOCAL_PORT` | `8089` | port publik panel user/admin |
| `ZOCAL_BIND` | `127.0.0.1` | `0.0.0.0` hanya jika ingin akses LAN |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `zocial` / `zocial` / acak | dipakai postgres & Laravel |
| `APP_URL` | `http://localhost:8089` | untuk generate URL/asset |
| `ADMIN_DOMAIN` | `admin.localhost` | **harus** sesuai hostname admin |
| `REQUIRE_EMAIL_VERIFICATION` | `false` | nyala untuk publik; isi `true` + SMTP kalau butuh |
| `MAIL_MAILER` | `log` | lokal: email hanya masuk log; produksi pakai smtp |
| `FORCE_HTTPS` | `false` | nyala setelah ada cert TLS di depan |
| `ADMIN_IP_ALLOWLIST` | kosong | komma-separated IP; kosong = nonaktif |

Untuk akses LAN: set `ZOCAL_BIND=0.0.0.0` di `.env`, `docker compose up -d`,
lalu buka port di firewall host. Port hanya untuk `app` (8089); db/redis tidak
dipublikasikan.

## Aktifkan 2FA

Provisioning sengaja tanpa TOTP (secret tidak ditulis ke log). Setelah login
admin, reset lalu enroll ulang:

```bash
docker compose exec app php artisan zocial:owner:reset-2fa --email=owner@example.com --force
docker compose exec app php artisan queue:restart   # opsional, agar worker ikut
```

Lalu buka http://admin.localhost:8089/2fa/enroll dan scan QR, simpan recovery
code di tempat aman.

## Keamanan yang sudah dipakai

- Media upload disimpan di disk `media` (private), tidak ada `/storage` publik;
  file hanya diserve lewat `/media/{path}` dengan cek visibility per request.
- Admin terpisah by hostname + `EnsureHostBoundary`, session cookie host-only,
  `SameSite=Strict`, idle 30 menit / absolute 12 jam.
- Container jalan sebagai non-root untuk worker (`www-data`); nginx/php-fpm
  memakai user image resmi.
- `APP_DEBUG=false`, `APP_ENV=production`, log level `warning`.
- Port db/redis tidak dipublikasikan; app hanya pada loopback default.

Catatan: ini instalasi lokal/privat, bukan punakan untuk publik tanpa TLS +
SMTP + 2FA. Untuk internet, taruh reverse proxy TLS (Caddy/nginx+certbot) di
depan port 8089 dan set `FORCE_HTTPS=true`, `APP_URL` dengan `https://`.

## Masalah umum

- **`docker compose` tidak dikenali** — pastikan Docker Desktop dengan Compose v2.
- **`admin.localhost` 404** — browser masih mengisi host lain; cek URL dan
  `/etc/hosts` (lihat di atas). Kalau `ADMIN_DOMAIN` diubah, update juga.
- **502 / "connection refused" php-fpm** — lihat `docker compose logs app`;
  biasanya storage tidak bisa ditulis atau migrate gagal.
- **Port 8089 dipakai** — set `ZOCAL_PORT=8090` di `.env`, lalu
  `docker compose up -d`.
- **Rebuild setelah `git pull` tapi tetap versi lama** — `docker compose up -d
  --build` atau `./install.sh`; cek `docker compose images`.
- **Reset owner password** — `docker compose exec app php artisan
  zocial:owner:reset-password --email=owner@example.com` (interaktif).