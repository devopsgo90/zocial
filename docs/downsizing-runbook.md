# Downsizing droplet zocial: 8 GB -> 4 GB dengan Wazuh tetap (manager only)

Status: DIPUTUSKAN TIDAK DIJALANKAN (27 Des 2026) — kembali ke kondisi lama.
Kalau `stop-wazuh` dan/atau `tune-fpm` sudah dijalankan, lihat "Rollback"
di bawah. Angka batas adalah snapshot 27 Des 2026 ~21:50 UTC.

## Rollback ke kondisi semula

Kalau fase 1 (matikan indexer/dashboard) dan/atau tuning FPM sudah dijalankan
(indexer/dashboard inactive/disabled, FPM 12/4/2/6), kembalikan dengan:

    sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh start-wazuh --yes
    sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh tune-fpm-rollback --yes

`start-wazuh` enables + starts wazuh-indexer dan wazuh-dashboard, menunggu
10 detik, lalu memeriksa aktif dan port 9200/8444. Indexer butuh waktu
tambahan 30-60 detik agar siap; dashboard bisa menampilkan 502 sesaat.
Kalau 502 berlanjut: `journalctl -u wazuh-dashboard -n 100 --no-pager` dan
`curl -k https://127.0.0.1:9200` (port terbuka tapi belum ready).

`tune-fpm-rollback` memulihkan pool dari backup
`/etc/php/8.5/fpm/pool.d/zocial.conf.bak-downsizing-*` (kembali ke
24/6/4/8 plus request_terminate_timeout/slowlog) lalu reload php-fpm.
Kalau backup hilang, set manual:

    pm.max_children = 24
    pm.start_servers = 6
    pm.min_spare_servers = 4
    pm.max_spare_servers = 8

lalu `systemctl reload php8.5-fpm`.

Verifikasi:

    systemctl is-active wazuh-manager wazuh-indexer wazuh-dashboard
    systemctl is-enabled wazuh-indexer wazuh-dashboard
    ss -lntp | grep -E ':(9200|8444)\b'
    curl -k -o /dev/null -w 'dashboard HTTP %{http_code}\n' https://wazuh.zocial.live/
    curl -fsS -o /dev/null -w 'app health HTTP %{http_code}\n' https://zocial.live/health
    grep -E '^pm\.(max_children|start_servers|min_spare|max_spare)' /etc/php/8.5/fpm/pool.d/zocial.conf
    free -m; df -h /

Yang harus teramati: manager tetap active, indexer/dashboard active dan
enabled, port 9200/8444 listening, dashboard HTTP 200/302/401 (bukan 502),
app health 200, FPM kembali 24/6/4/8. Tidak ada resize/swap change:
disk tetap 155 GB, swap 2 GB.

## Pilihan yang pernah dipertimbangkan (tidak dieksekusi)

Pilih satu:

- A. Recommended: matikan `wazuh-indexer` + `wazuh-dashboard`, biarkan
  `wazuh-manager` jalan. Deteksi/rootcheck/FIM/active response/notifikasi
  tetap berjalan; hilangkan UI pencarian/history indexer.
- B. Hapus seluruh Wazuh (termasuk manager) hanya jika tidak ada kebutuhan
  alert/monitoring sama sekali. Hemat tambahan ~0,6 GB, tapi kehilangan
  deteksi.
- C. Pertahankan 8 GB kalau dashboard/history masih wajib. Atau pindahkan
  Wazuh ke mesin lain; jangan dipaksakan di 4 GB.

Catatan: `wazuh.zocial.live` memakai vhost nginx yang proxy ke
`127.0.0.1:8444`. Kalau dashboard dimatikan, URL itu akan 502. Kalau tidak
diperlukan, matikan/sembunyikan blok vhost Wazuh (bahkan lebih aman karena
dashboard Wazuh tidak sebaiknya terbuka publik). Kalau masih dipakai, pilih C.

## Cara cepat (script root)

Setelah snapshot DO dibuat, jalankan fase 1 sebagai root:

```bash
sudo bash /home/hermes/projects/zocial/deploy/run-downsizing-phase1.sh --yes
```

Setelah resize ke 4 GB dan boot, jalankan fase 2:

```bash
sudo bash /home/hermes/projects/zocial/deploy/run-downsizing-finalize.sh --yes
```

Fase 1 melakukan preflight, backup config/log, stop/disable indexer+dashboard,
dan verifikasi. Fase 2 menurunkan FPM dan memverifikasi. Resize tidak
dijalankan script. Rollback: `start-wazuh --yes` dan/atau
`tune-fpm-rollback --yes` (lihat docs/downsizing-runbook.md).

## Baseline sekarang (27 Des 2026 21:50 UTC)

- Total RAM: 7935 MB; used 5819 MB; available 2116 MB; swap 2047 MB
  (dipakai 1032 MB); load average 0.62.
- Disk `/` 155 GB, used 47 GB, avail 108 GB.
- Wazuh indexer: ~3230 MB RSS (Xmx 1983 MB, peak cgroup 4.3 GB).
- Wazuh dashboard: ~194 MB.
- Wazuh manager: ~576 MB (termasuk child).
- Non-Wazuh (zocial, artex, Postgres, Redis, nginx, Hermes, Docker, OS):
  ~1800-2000 MB.
- FPM pool `zocial`: 8 worker aktif, `pm.max_children = 24`,
  `pm.start_servers = 6`, spare 4/8, `pm.max_requests = 500`.
- Docker: images 9.1 GB, build cache 14.3 GB (dari itu ~5.7 GB
  reclaimable), containers 179 MB.

Target plan 4 GB: 2 vCPU / 4 GB / 80 GB / 4 TB (~USD 24/bulan vs ~USD 48).
Setelah indexer+dashboard mati, perkiraan used ~2.4 GB dan available
~1.4-1.6 GB. Indexer tidak boleh tetap hidup: 3.2 GB + ~2 GB lain > 4 GB.

## Fase 0 — preflight dan snapshot (root)

1. Pastikan jendela pemeliharaan dan siapkan rollback. Snapshot DigitalOcean
   sebelum mengubah apa pun, mis. `pre-downsize-YYYYMMDD`. Snapshot harus
   menyertakan `/var/lib/wazuh-indexer` (riwayat alert) dan config.
2. Jalankan preflight read-only:

   ```bash
   sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh preflight
   ```

3. Backup config/log lokal:

   ```bash
   sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh backup
   ```

   Backup ini memuat `/var/ossec/etc`, `/var/ossec/logs`, config Wazuh,
   vhost nginx, pool FPM, dan `/etc/fstab`. Ia TIDAK memuat
   `/var/lib/wazuh-indexer`; untuk itu pakai snapshot DO atau hentikan
   indexer dulu lalu lakukan backup terpisah.

4. Cek sebelum stop:
   - `agent_control -l`: pastikan tidak ada agent lain yang bergantung pada
     dashboard/indexer. Manager tetap aktif, sehingga agent tetap terhubung.
   - Kalau ini cluster node (`wazuh-manager-clusterd`/port 1517 aktif dan
     cluster benar-benar terpakai), pastikan tidak ada peer yang butuh
     indexer/dashboard lokal. Jika ragu, berhenti dan evaluasi ulang.
   - Cek `wazuh.zocial.live`: siapkan user/browser yang mungkin mengakses
     dashboard; UI akan mati.

5. Prune Docker build cache (aman, images yang dipakai tidak dihapus):

   ```bash
   docker builder prune -af
   docker system df
   ```

   Ini mengembalikan ~5.7 GB. Bukan kebutuhan mendesak karena disk masih
   108 GB gratis, tapi membantu target 80 GB.

## Fase 1 — matikan indexer + dashboard (masih di 8 GB)

```bash
sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh stop-wazuh --yes
```

Script melakukan:
- `systemctl stop wazuh-dashboard` lalu `wazuh-indexer`
- `systemctl disable` keduanya (tidak start lagi setelah reboot)
- memverifikasi manager masih active, port 9200/8444 tidak listening
- roll-stop dan pesan rollback kalau manager mati

Verifikasi manual:

```bash
systemctl is-active wazuh-manager wazuh-indexer wazuh-dashboard
ss -lntp | grep -E ':(9200|8444)\b' || echo "port indexer/dashboard closed"
sudo tail -n 50 /var/ossec/logs/alerts/alerts.json 2>/dev/null || true
sudo journalctl -u wazuh-manager -n 100 --no-pager
```

Yang harus teramati:
- alert masih ditulis ke `/var/ossec/logs/alerts/alerts.json` (dan archives
  jika aktif);
- notifikasi email/Slack/webhook tetap keluar kalau dikonfigurasi;
- manager tidak bermasalah karena indexer/dashboard hilang;
- aplikasi `zocial.live`, `admin.zocial.live`, `artex.zocial.live`, webmin
  tetap normal.

Kalau manager error atau alert berhenti: rollback
`sudo bash .../setup-root-downsizing.sh start-wazuh --yes`, lalu evaluasi
config manager (perlu root untuk membaca `/var/ossec/etc/ossec.conf`).

Ukur stabil 24-48 jam. Kriteria lanjut: available > ~1.5 GB, tidak ada
service failed, load normal, alert/notification berjalan, aplikasi sehat.

Catatan log: belum ditemukan entri logrotate Wazuh. Kalau log manager/archive
terus tumbuh, buat `/etc/logrotate.d/wazuh-local` dan uji dengan
`logrotate -d /etc/logrotate.d/wazuh-local`. Jangan asal `rotate` besar; 14
hari biasanya cukup, sesuaikan retensi audit.

## Fase 2 — resize ke 4 GB (manual di DigitalOcean)

Gunakan control panel atau CLI. Kalau `doctl` tersedia dan ter-auth:

```bash
doctl compute droplet list
doctl compute droplet action create <DROPLET_ID> \
  --type resize --size s-2vcpu-4gb
```

Kalau tidak, pakai Control Panel: Droplets -> droplet -> Resize -> pilih
Basic 4 GB (2 vCPU / 4 GB / 80 GB / 4 TB) -> Resize. Resize biasanya butuh
power off/reboot dan menyertakan downtime; IP droplet tetap sama.

Sebelum klik resize, pastikan:
- snapshot `pre-downsize-...` status available;
- backup config/log sudah dibuat;
- Docker cache sudah di-prune (opsional tapi disarankan);
- pemakaian disk < ~70 GB (sekarang 47 GB, aman).

Kalau DigitalOcean menolak reduksi disk 160 -> 80 GB, jangan paksa. Berhenti,
evaluasi apakah perlu droplet baru/pindah aplikasi; dokumentasikan sebelum
melanjutkan.

## Fase 3 — tuning setelah boot

1. Cek swap. Kalau masih ada 2 GB, biarkan. Kalau hilang:

   ```bash
   swapon --show
   ```

   Kalau perlu buat 2 GB (pastikan `/swapfile` belum ada):

   ```bash
   sudo fallocate -l 2G /swapfile
   sudo chmod 600 /swapfile
   sudo mkswap /swapfile
   sudo swapon /swapfile
   echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
   ```

2. Turunkan FPM untuk 4 GB:

   ```bash
   sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh tune-fpm --yes
   ```

   Script mengubah `pm.max_children` 24 -> 12, `start_servers` 6 -> 4,
   spare 4/8 -> 2/6, backup konfigurasi, validasi, lalu reload php-fpm.
   Kalau perlu batal: `tune-fpm-rollback --yes`.

3. Verifikasi:

   ```bash
   sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh verify
   ```

   Cek manual: `free -m` (used ~2.4-2.8 GB, available > ~1 GB),
   `df -h /` (80 GB, > ~20 GB gratis), `systemctl --failed`,
   `curl -I https://zocial.live/health`, `docker ps`, dan
   `/fpm-status` (tidak boleh "max children reached" terus-menerus).

## Fase 4 — monitoring dan rollback

Monitor 1-2 minggu. Ambil tindakan jika available turun di bawah ~500 MB,
swap terus naik, atau FPM kehabisan children. Dalam urutan:

1. Naikkan FPM balik ke 24 hanya sementara dan ukur:
   `sudo bash .../setup-root-downsizing.sh tune-fpm-rollback --yes`.
2. Kalau masih ketat, resize balik ke 8 GB (DO menyetel ulang/upsize;
   data tetap). Tunggu boot, verifikasi, lalu aktifkan kembali indexer/
   dashboard bila perlu:
   `sudo bash .../setup-root-downsizing.sh start-wazuh --yes`.
3. Kalau ada kerusakan data/aplikasi, restore snapshot DO ke droplet baru
   (last resort). Snapshot menyimpan state sebelum downsize; karena DNS/IP
   bisa berubah, siapkan update DNS/floating IP kalau restore ke droplet
   baru. Coba resize balik dulu sebelum restore.

Snapshot boleh dihapus setelah stabil 1-2 minggu, tapi simpan sampai
rollback selesai.

## Catatan operasional

- Wazuh indexer memakai `Xmx` ~1.98 GB tapi RSS ~3.2 GB (off-heap/direct
  memory). Ini alasan indexer tidak boleh tetap hidup di 4 GB.
- Indexer+dashboard mati bukan berarti deteksi mati: manager masih
  menerima event, memproses rule/FIM/rootcheck, dan menghasilkan alert.
  Yang hilang: UI, pencarian lintas waktu, visualisasi, dan query indexer.
- Alert mentah tetap di file; analisis jadi manual. Kalau riwayat wajib,
  ekspor/export dari dashboard sebelum matikan, atau jangan downsize.
- Docker build cache prune tidak menghapus image/container aktif. Image
  yang dipakai container tetap ada; jangan jalanin `docker system prune`
  tanpa `-a`/selesaikan dulu apa yang dipakai.
- Kalau kebutuhan hanya alert dan tidak butuh dashboard, manager-only adalah
  kompromi yang paling cocok dengan 4 GB. Kalau tidak butuh alert sama
  sekali, hapus semua Wazuh dan terima kehilangan deteksi.
- Semua perintah root di sini harus dijalankan oleh orang yang memiliki
  akses root; sesi agent tidak punya passwordless sudo. Jangan simpan token
  DO di chat.