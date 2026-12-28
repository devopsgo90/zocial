# Zocial — Kontrak API v1 untuk aplikasi React Native

Status: desain, dengan fondasi implementasi pertama sudah ada di dev clone (`/home/hermes/projects/zocial-dev`) dan belum dipakai di production. Tanggal: 2026-12-27.
Dasar: inventaris endpoint di `docs/mobile-api-endpoint-inventory.md` dan kode Laravel yang ada.

### Fondasi yang sudah diimplementasikan

| Endpoint | Catatan |
|---|---|
| `POST /auth/register`, `/auth/login`, `/auth/logout`, `/auth/logout-all`, `GET /auth/me` | Sanctum token 30 hari; gate verifikasi email aktif bila `app.require_email_verification` true. |
| `POST /auth/email/verification-notification`, `GET/POST /auth/email/verify` | Link signed; verifikasi hanya lewat server, bukan klaim client. |
| `POST /auth/password/forgot`, `/auth/password/reset`, `POST|PATCH /auth/password/change` | Reset membatalkan token; change membatalkan token lain. |
| `GET /feed`, `GET /posts/{post}`, `GET /posts/{post}/comments` | Feed cursor; private/moderated tidak terlihat (404 untuk non-author). |
| `POST /posts`, `PATCH/DELETE /posts/{post}`, komentar, like/save | Form Request/Policy/Service yang ada dipakai; upload multipart langsung di `/posts`. |
| `GET /users/{username}` | Profil + status pertemanan/follow. |
| `GET /media/{path}` | Stream media privat dengan bearer, gate visibility sama dengan web. |

Error API memakai `code` machine-readable: `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `rate_limited`, atau `server_error`; 404 tidak menampilkan detail model.

Catatan implementasi: v1 memakai upload multipart langsung di `POST /posts` (bukan `/media` + `media_ids`) sebagai pilihan parity web di kontrak. Upload terpisah dan reuse media ditunda sampai skema media mandiri disepakati. Endpoint sosial, discovery, pesan, notifikasi, grup, event, dan settings masih fase berikutnya.

## 1. Tujuan dan batas

- Aplikasi Android end-user, semua fitur end-user, distribusi Play Store, stack React Native.
- API di Laravel yang ada, di bawah `/api/v1`, memakai Sanctum personal access tokens.
- Web Inertia tidak berubah. Route web tetap untuk browser; API ditambah sebagai jalur mobile.
- Admin portal (`admin.zocial.live`) di luar cakupan aplikasi end-user.
- Versi 1 belum: WebSocket/Realtime, mode offline, ads penuh, dan endpoint admin.
- Prinsip: reuse Form Request, Policy, Service, dan API Resource yang sudah ada; jangan menuliskan ulang bisnis.

## 2. Arsitektur dan base URL

- Base URL: `https://zocial.live/api/v1` (sama host dengan web; kalau nanti memakai subdomain `api.zocial.live`, ubah hanya konfigurasi client).
- Auth API: `Authorization: Bearer <token>`
- Header: `Accept: application/json`, `Content-Type: application/json` untuk JSON; `multipart/form-data` untuk upload.
- Semua komunikasi HTTPS. HTTP di-redirect/ditolak di level app/nginx.
- API routes memakai guard `sanctum`; route web tetap guard `web` (session). Jangan memakai route web untuk request bearer.
- Versi `/api/v1`; perubahan additive tidak perlu version major, breaking change butuh `/api/v2`.

### Pemetaan dari web

| Route web | API v1 |
|---|---|
| `POST auth/login` | `POST /auth/login` |
| `POST auth/register` | `POST /auth/register` |
| `POST auth/logout` | `POST /auth/logout` |
| `GET feed` | `GET /feed` |
| `POST posts` | `POST /posts` |
| `GET posts/{post}` | `GET /posts/{post}` |
| `POST posts/{post}/like` | `POST /posts/{post}/like` |
| `GET u/{user}` | `GET /users/{username}` |
| `GET messages` | `GET /conversations` |
| `GET notifications` | `GET /notifications` |
| `GET g/{group}` | `GET /groups/{group}` |
| `GET events` | `GET /events` |

GET form/web screen (`auth/login`, `posts/create`, `events/create`, `groups/create`, `settings/*` halaman) tidak menjadi endpoint API sendiri. Data yang dibutuhkan dibalutkan oleh endpoint lain (`/auth/me`, `/users/me`, `/groups/{id}`, `/events/{id}`), dan formulir dibuat native di app.

## 3. Autentikasi

### Alur

1. `POST /auth/register` atau `POST /auth/login` mengembalikan user dan token.
2. Simpan token di Keychain/Keystore (bukan SharedPreferences biasa). Token per perangkat, nama token memuat platform dan nama perangkat.
3. Kirim `Authorization: Bearer <token>` di setiap request API yang butuh auth.
4. `POST /auth/logout` membatalkan token yang sedang dipakai. `POST /auth/logout-all` membatalkan semua token user.
5. Token kedaluwarsa/dibatalkan -> `401`; app hapus token lokal dan arahkan ke login. Tidak ada refresh token di v1; user login ulang.

### Endpoints

| Method | Path | Auth | Respons | Catatan |
|---|---|---|---|---|
| POST | `/auth/register` | Tamu | `201` `{data: user, token, token_type}` | Pakai `RegisterRequest` yang ada. Jalankan verifikasi email sesuai konfigurasi. |
| POST | `/auth/login` | Tamu | `200` `{data: user, token, token_type}` | Pakai `LoginRequest`. Pesan error generik; jangan bocorkan apakah email terdaftar. |
| POST | `/auth/logout` | Auth | `204` | Hapus token current. |
| POST | `/auth/logout-all` | Auth | `204` | Hapus semua token user. |
| GET | `/auth/me` | Auth | `200` `{data: user}` | Profil singkat + counts/status hubungan. |
| POST | `/auth/email/verification-notification` | Auth | `202` | Resend verifikasi; pertahankan throttle. |
| POST | `/auth/email/verify` | Auth | `200` `{data: user}` | Menerima `id`, `hash`, `signature` dari deep link email; validasi signature seperti route signed web. |
| POST | `/auth/password/forgot` | Tamu | `202` | Kirim link reset; respons sama untuk email terdaftar/tidak. |
| POST | `/auth/password/reset` | Tamu | `200` `{data: null}` | Token + email + password baru; batalkan token setelah perubahan. |
| POST | `/auth/password/change` | Auth | `200` | Ganti password dengan password lama; batalkan semua token lain. |

Detail:

- Sanctum 4.5 sudah terpasang dan service provider-nya mendaftarkan guard `sanctum`. Belum ada endpoint issue token; ini yang ditambahkan.
- Usulan masa hidup token: 30 hari (`config/sanctum.php` expiration), dapat diubah. Jika lebih panjang, pertimbangkan refresh.
- Ability: `*` untuk app mobile. Jika nanti butuh skala, pecah menjadi `read:own`, `write:own`, dll.
- Token disimpan di secure storage; jangan pernah di-log. App wajib menangani `401` tanpa retry loop.
- Jika `app.require_email_verification` aktif, endpoint yang butuh auth harus mengembalikan `403 email_verification_required` sampai `email_verified_at` terisi. Verifikasi email lewat link web/App Link; app tidak boleh mengklaim verifikasi tanpa server.
- Rate limit yang harus dipertahankan: login 5/menit per email+IP dan per IP; register 3/menit + 10/jam per IP; reset 3/menit; API 60/menit per user/IP; posts 10/menit; comments 10/menit; messages 30/menit; social 30/menit.
- Untuk API, gunakan throttle named yang sama (`api`, `posts`, `comments`, `messages`, `social`) agar batas tidak berubah diam-diam.

## 4. Konvensi respons

### Envelope

- Resource tunggal: `{"data": ...}`.
- Koleksi: `{"data": [...], "meta": {...}}`.
- Aksi: `{"data": {state}}` atau `204` bila tidak ada body.
- `204` tanpa body untuk logout/hapus.

Pagination:

- Cursor untuk `/feed` dan `/conversations/{id}/messages`: `?cursor=...&limit=20`; meta `next_cursor`, `has_more`, `per_page`.
- Halaman untuk koleksi lain: `?page=1&per_page=20`; meta `current_page`, `last_page`, `total`, `per_page`.
- `per_page` maksimal 50; default 20. Cursor bersifat opak; jangan di-parse client.
- Feed memakai cursor karena urutan post berubah; chat memakai `before`/cursor untuk scroll ke atas.

Error:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The email has already been taken."]
  },
  "code": "validation_failed"
}
```

- `422` validation: `errors` berbasis field; `code: validation_failed`.
- `401` `unauthenticated`; `403` `forbidden` atau `email_verification_required`; `404` `not_found`; `429` `rate_limited` plus header `Retry-After`.
- Konten privat yang tidak boleh terlihat: `404`, bukan `403`, agar tidak membocorkan keberadaan.
- Jangan kembalikan stack trace/config di production. `APP_DEBUG=false`.
- untuk aksi gagal validasi, client boleh tampilkan error per field; untuk `401/403/429`, tangani di level app.

Format lain:

- Tanggal: ISO 8601 UTC (`2026-12-27T10:00:00Z`). Form input menerima ISO 8601 dengan zona; server normalisasi ke timezone app.
- ID integer sesuai skema sekarang. Username unik dan slug stabil untuk group/event.
- Boolean eksplisit (`liked_by_me`, `is_own`, `is_following`), bukan hanya hitungan.
- Count dan state selalu konsisten dengan resource; aksi toggle mengembalikan state baru.

## 5. Resource utama

Contoh di bawah adalah inti field; sumber kebenaran adalah Resource/controller yang sudah ada. Penambahan field perlu disepakati, bukan ditambah sembarangan.

### User / UserProfile

```json
{
  "id": 1,
  "name": "Nama User",
  "username": "nama_user",
  "bio": null,
  "avatar_url": "https://zocial.live/api/v1/media/avatars/...",
  "friend_status": "none",
  "friendship_id": null,
  "is_following": false,
  "mutual_count": 0,
  "followers_count": 12,
  "online": false,
  "is_self": false
}
```

`friend_status`: `none`, `pending_sent`, `pending_received`, `friends`.

### Post

```json
{
  "id": 10,
  "author": { "id": 1, "name": "Nama", "username": "nama", "avatar_url": "..." },
  "type": "photo",
  "content": "Isi post",
  "visibility": "public",
  "likes_count": 3,
  "comments_count": 2,
  "shares_count": 0,
  "liked_by_me": false,
  "saved_by_me": false,
  "created_at": "2026-12-27T10:00:00Z",
  "updated_at": "2026-12-27T10:00:00Z",
  "edited_at": null,
  "is_own": false,
  "moderation": null,
  "media": [
    {
      "id": 90,
      "url": "https://zocial.live/api/v1/media/posts/...",
      "thumb_url": "https://zocial.live/api/v1/media/posts/.../thumb",
      "variants": { "320": "..." },
      "type": "photo",
      "width": 1080,
      "height": 1350,
      "duration_seconds": null
    }
  ],
  "group": null,
  "shared_post": null
}
```

- `type` mengikuti post existing: text/photo/video (konfirmasi enum sebelum implementasi).
- `moderation` hanya diisi untuk author; jangan kirim status moderation ke orang lain.
- `shared_post` adalah post yang direpost; null bila tidak terlihat/approved.

### Comment

```json
{
  "id": 50,
  "post_id": 10,
  "author": { "id": 1, "name": "Nama", "username": "nama", "avatar_url": "..." },
  "parent_id": null,
  "content": "Komentar",
  "likes_count": 1,
  "liked_by_me": false,
  "is_own": false,
  "moderation": null,
  "created_at": "2026-12-27T09:00:00Z",
  "edited_at": null,
  "replies": []
}
```

### Media

```json
{
  "id": 90,
  "url": "https://zocial.live/api/v1/media/posts/...",
  "thumb_url": null,
  "variants": {},
  "type": "photo",
  "width": 1080,
  "height": 1350,
  "duration_seconds": null
}
```

- URL media memakai endpoint API yang butuh bearer (lihat bagian 7), bukan route web session.
- Video: `duration_seconds` dan ukuran; thumb/variant bila tersedia.

### Conversation / Message

```json
{
  "id": 5,
  "other_user": { "id": 2, "name": "Orang Lain", "username": "lain", "avatar_url": "...", "online": false },
  "last_message": "Isi terakhir",
  "last_message_sender": "them",
  "last_message_at": "2026-12-27T09:00:00Z",
  "unread_count": 2
}
```

Message:

```json
{
  "id": 100,
  "conversation_id": 5,
  "sender": { "id": 2, "name": "Orang Lain", "username": "lain", "avatar_url": "..." },
  "body": "Pesan",
  "is_me": false,
  "created_at": "2026-12-27T09:00:00Z",
  "read_at": null
}
```

History:

```json
{
  "data": [ "...message..." ],
  "oldest_id": 100,
  "has_more": true
}
```

Chat v1 1:1; group chat dipakai tabel yang sama untuk grup, tapi scope v1 cukup 1:1.

### Notification

```json
{
  "id": 1000,
  "type": "post_liked",
  "actor": { "id": 2, "name": "Orang Lain", "username": "lain", "avatar_url": "..." },
  "subject_type": "post",
  "subject_id": 10,
  "excerpt": "Menyukai post Anda",
  "url": "/posts/10",
  "read_at": null,
  "created_at": "2026-12-27T09:00:00Z"
}
```

`type` mengikuti `kind` di `ZocialNotification::toDatabase`; daftar nilai perlu dikeluarkan dari notification class saat implementasi.

### Group

```json
{
  "id": 3,
  "name": "Nama Grup",
  "slug": "nama-grup",
  "description": "...",
  "privacy": "public",
  "category": "umum",
  "members_count": 12,
  "avatar_url": null,
  "cover_url": null,
  "creator": { "id": 1, "name": "Pemilik", "username": "pemilik", "avatar_url": "..." },
  "my_role": "owner",
  "is_member": true,
  "pending_count": 0,
  "created_at": "2026-12-01T00:00:00Z"
}
```

### Event

```json
{
  "id": 8,
  "slug": "acara-contoh",
  "title": "Acara Contoh",
  "description": "...",
  "location": "Jakarta",
  "starts_at": "2026-12-30T10:00:00Z",
  "ends_at": "2026-12-30T12:00:00Z",
  "visibility": "public",
  "group_id": null,
  "is_own": false,
  "ongoing": false,
  "past": false,
  "moderation": null,
  "group": null,
  "creator": { "id": 1, "name": "Pemilik", "username": "pemilik", "avatar_url": "..." },
  "going_count": 5,
  "attendees": []
}
```

List card menambah `date_label`, `time_label`, `is_group_event`, dan `attendees` ringkas.

## 6. Katalog endpoint

Status: `REUSE` = bentuk JSON ada di controller web; `NEW-READ` = perlu endpoint JSON baca (pakai query/resource existing); `NEW-ACTION` = perlu endpoint JSON aksi (pakai Form Request/Policy/Service existing); `NEW` = fitur/endpoint baru.

### Auth

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| POST | `/auth/register` | NEW-ACTION | `201` user + token |
| POST | `/auth/login` | NEW-ACTION | `200` user + token |
| POST | `/auth/logout` | NEW-ACTION | `204` |
| POST | `/auth/logout-all` | NEW | `204` |
| GET | `/auth/me` | NEW-READ | user |
| POST | `/auth/email/verification-notification` | NEW-ACTION | `202` |
| POST | `/auth/email/verify` | NEW-ACTION | `200`; id/hash/signature |
| POST | `/auth/password/forgot` | NEW-ACTION | `202` |
| POST | `/auth/password/reset` | NEW-ACTION | `200` |
| POST | `/auth/password/change` | NEW-ACTION | `200` |

### Feed, posts, comments

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/feed` | NEW-READ | cursor; `data` post + meta |
| GET | `/posts/{post}` | NEW-READ | post + comments halaman pertama |
| GET | `/posts/{post}/comments` | NEW-READ | page; `data` comment + meta |
| POST | `/posts` | NEW-ACTION | `201`; multipart atau `media_ids` (lihat 7) |
| PATCH | `/posts/{post}` | NEW-ACTION | `200` post |
| DELETE | `/posts/{post}` | NEW-ACTION | `204` |
| POST | `/posts/{post}/like` | REUSE | `200` `{liked, likes_count}` |
| POST | `/posts/{post}/save` | REUSE | `200` state saved |
| POST | `/posts/{post}/share` | NEW-ACTION | `200/201` repost/share state |
| POST | `/posts/{post}/comments` | NEW-ACTION | `201` comment |
| PATCH | `/comments/{comment}` | NEW-ACTION | `200` comment |
| DELETE | `/comments/{comment}` | NEW-ACTION | `204` |
| POST | `/comments/{comment}/like` | REUSE | `200` state |

### Social

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/friends` | NEW-READ | koleksi person |
| GET | `/friend-requests` | NEW-READ | masuk/keluar? perjelas filter |
| GET | `/suggestions` | REUSE | JSON existing |
| POST | `/friends/requests` | REUSE | `{status}` |
| PATCH | `/friends/requests/{friendship}` | REUSE | `{status}` |
| DELETE | `/friends/requests/{friendship}` | REUSE | `{status}` |
| DELETE | `/friends/{user}` | REUSE | `{status}` |
| POST | `/users/{user}/follow` | REUSE | `{is_following}` |
| DELETE | `/users/{user}/follow` | REUSE | `{is_following}` |

`/friend-requests` perlu keputusan filter: request masuk, keluar, atau keduanya. Sarankan filter `?direction=in|out` dan default `in`.

### Discovery

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/search` | NEW-READ | `q`, `type=all|people|posts|groups`, page |
| GET | `/search/suggest` | REUSE | `{items}` |
| GET | `/explore` | NEW-READ | feed/explorasi |
| GET | `/trending` | NEW-READ | post trending |
| GET | `/recent` | NEW-READ | post baru dilihat user |
| GET | `/saved` | NEW-READ | post tersimpan |

### Pesan dan notifikasi

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/conversations` | NEW-READ | inbox + unread total + meta |
| GET | `/conversations/search` | NEW-READ | people picker |
| POST | `/conversations` | REUSE | mulai/ambil 1:1 + pesan pertama |
| GET | `/conversations/{id}` | NEW-READ | metadata conversation |
| GET | `/conversations/{id}/messages` | NEW-READ | `before`, limit; `oldest_id`, `has_more` |
| POST | `/conversations/{id}/messages` | REUSE | kirim pesan |
| PATCH | `/conversations/{id}/read` | REUSE | tandai baca, return unread |
| GET | `/notifications` | REUSE | filter `unread`, page/`since` |
| GET | `/notifications/count` | REUSE | `{notifications, messages}` |
| POST | `/notifications/read-all` | REUSE | `{marked}` |
| POST | `/notifications/{id}/read` | REUSE | `{id, read_at, unread}` |
| POST | `/devices` | NEW | daftarkan FCM token |
| DELETE | `/devices/{id}` | NEW | buang token FCM |

### Grup

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/groups` | NEW-READ | discover/mine |
| POST | `/groups` | NEW-ACTION | buat grup |
| GET | `/groups/{group}` | NEW-READ | detail + posts |
| PATCH | `/groups/{group}` | NEW-ACTION | update |
| DELETE | `/groups/{group}` | NEW-ACTION | hapus |
| GET | `/groups/{group}/members` | NEW-READ | members + pending |
| POST | `/groups/{group}/join` | REUSE | state join |
| DELETE | `/groups/{group}/leave` | REUSE | state leave |
| POST | `/groups/{group}/invite` | REUSE | invite |
| POST | `/groups/{group}/transfer` | REUSE | transfer ownership |
| PATCH | `/groups/{group}/members/{user}` | REUSE | ubah role |
| DELETE | `/groups/{group}/members/{user}` | REUSE | keluarkan |
| POST | `/groups/{group}/posts` | NEW-ACTION | post di grup |

### Event

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/events` | NEW-READ | upcoming/past |
| POST | `/events` | NEW-ACTION | buat event (moderation) |
| GET | `/events/{event}` | NEW-READ | detail + attendee counts |
| PATCH | `/events/{event}` | NEW-ACTION | update (moderation ulang) |
| DELETE | `/events/{event}` | NEW-ACTION | hapus |
| POST | `/events/{event}/rsvp` | REUSE | `{response, going, interested}`; `response=none` menghapus |

### Profil dan settings

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| GET | `/users/{username}` | NEW-READ | profil + posts |
| GET | `/users/{username}/followers` | NEW-READ | koleksi person |
| GET | `/users/{username}/following` | NEW-READ | koleksi person |
| GET | `/users/{username}/friends` | NEW-READ | koleksi person |
| PATCH | `/settings/profile` | NEW-ACTION | update profil |
| GET | `/settings/account` | NEW-READ | settings akun |
| PATCH | `/settings/account` | NEW-ACTION | update akun |
| PATCH | `/settings/password` | NEW-ACTION | ganti password |
| PATCH | `/settings/privacy` | NEW-ACTION | update privasi |
| PATCH | `/settings/notifications` | NEW-ACTION | preferensi notifikasi |
| POST | `/settings/deactivate` | NEW-ACTION | nonaktifkan akun |

### Media, ads, sistem

| Method | Path | Status | Respons / catatan |
|---|---|---|---|
| POST | `/media` | NEW | upload foto/video; return media |
| GET | `/media/{path}` | NEW | token-guarded stream/redirect; ganti jalur web untuk mobile |
| GET | `/ads/serve` | REUSE | `?placement=&count=`; lihat catatan ads |
| GET | `/ads/{ad}/media` | BINARY | media creative; perlu auth API |
| GET | `/ads/{ad}/impression` | REUSE/CHECK | beacon; cek bentuk response, pertimbangkan POST |
| GET | `/ads/{ad}/click` | REUSE/CHECK | redirect/beacon; cek perilaku mobile |
| GET | `/health` | REUSE | health public |

Ads tidak dirancang penuh di dokumen ini. `ads/serve` existing sudah mengembalikan `{ads:[...]}` dengan `media_url`, `click_url`, `impression_url`; untuk mobile, URL tersebut harus berarah ke API/asset yang bisa diakses bearer, dan tracking harus tetap dihitung. Detail targeting/quotas tersendiri.

## 7. Media dan upload

- Usulan: `POST /media` multipart dengan `files[]` (foto) atau `file` (video). Validasi mengikuti `StorePostRequest`: maksimal 10 foto, 10 MB/foto, video 100 MB, tipe `jpg/jpeg/png/webp/gif`, video `mp4/webm/mov`.
- Respons: array/object media dengan `id`, `url`, `thumb_url`, `variants`, `type`, `width`, `height`, `duration_seconds`.
- `POST /posts` memakai `media_ids` (bukan file langsung) agar upload bisa progress/diulang dan media bisa dipakai ulang. Ini butuh penyesuaian kecil `StorePostRequest`/PostService; alternatifnya multipart langsung di `/posts` untuk parity web. Sarankan `media_ids` untuk mobile.
- Media privat: `/media/{path}` web memakai session `auth`. Untuk mobile, tambah `/api/v1/media/{path}` dengan `auth:sanctum`, atau hasilkan signed temporary URL. Jangan memakai route `/storage/{path}` di cache yang tidak punya middleware (temuan inventaris).
- Video processing: jika pipeline asinkron, tambahkan status (`processing`, `ready`, `failed`) di response media/post; jika sinkron, pastikan post tidak terkirim sebelum media siap. Konfirmasi ke `MediaService`/VideoProvider sebelum implementasi.
- Hapus media orphan: perlu endpoint `DELETE /media/{id}` hanya untuk upload milik user, atau bersihkan via queue. Jangan izinkan hapus media yang masih dipakai post.

## 8. Realtime dan push

- Versi 1 tidak punya WebSocket/Reverb. Gunakan:
  - Foreground: poll `/notifications/count` sekitar 30 detik dan refresh chat/feed sesuai kebutuhan; jangan polling agresif.
  - Background: Firebase Cloud Messaging (FCM) untuk notifikasi. Daftarkan token via `POST /devices`.
  - Chat: buka conversation, ambil halaman `before`, kirim pesan, PATCH read. Untuk pesan baru, refresh/ polling history atau push payload berisi `conversation_id`.
- `POST /devices`: `{token, platform, app_version, locale, device_id?}`. Simpan token per user; duplikat di-update. `DELETE /devices/{id}` saat logout/hapus app.
- Push payload: `notification` (title/body) dan `data` (type, notification id, deep link/conversation id). Deep link harus menangani app not installed/background.
- Notifikasi sudah punya database notification; push bukan pengganti, tapi salinan untuk background. `notifications/count` cache 45 detik; jangan jadikan sumber real-time mutlak.
- Chat read: `PATCH /conversations/{id}/read` menandai semua pesan masuk read; response berisi unread count. Untuk read receipt per pesan, butuh desain terpisah (v1 tidak perlu).

## 9. Keamanan, privasi, dan operasional

- Semua endpoint memakai Policy/Form Request existing; jangan tambah endpoint yang melewatkan authorization.
- Private media tidak boleh di URL publik permanen. Gunakan token auth/signed URL; set `Cache-Control: private` dan hindari caching di proxy.
- Nonaktifkan/disable `/storage/{path}` cache anomaly; jangan pernah memakai upload tanpa auth.
- Token: secure storage, satu token per perangkat, revoke pada logout/ganti password/kick. Pertimbangkan biometric lock di app.
- Rate limit dan throttling per di atas; 429 harus bisa ditangani client.
- Validasi tipe/media di server; jangan percaya `Content-Type` client.
- Privacy policy/data safety Play Store: kebutuhan data, notifikasi, media, dan FCM harus dijelaskan. Tidak ada endpoint admin.
- Logging: jangan log token atau PII; request id untuk tracing.
- Migrasi/backup: API tidak boleh langsung mengubah skema tanpa migration dan test.

## 10. Fase implementasi

1. **Fondasi + feed**: verifikasi route cache/storage; buat `/api/v1` + Sanctum token endpoints; `/auth/me`; upload media; `/feed`, `/posts/{post}`, comments, like/save/share, create/edit/delete post, profil sendiri.
2. **Sosial + discovery**: friends/friend requests/suggestions/follow, search/suggest, explore/trending/recent/saved.
3. **Pesan + notifikasi**: conversations, history, send, read, notifications, device/FCM.
4. **Grup + event + settings**: groups/members/join/leave/invite/transfer/posts, events/RSVP, settings/profil/akun/privasi/notifikasi/nonaktifkan.
5. **Polish + store**: ads integration (jika diperlukan), error/analytics, crash, performance, Play Console data safety/review.

Setiap fase punya contract test: auth, authorization, pagination, media, rate limit, error shape, dan skenario offline/401.

## 11. Keputusan yang masih perlu dibahas

1. Base URL: sama host `zocial.live/api/v1` atau subdomain `api.zocial.live`.
2. Masa token: 30 hari tanpa refresh, atau lebih pendek + refresh.
3. Alur upload: `/media` + `media_ids` (disarankan) vs multipart langsung di `/posts`.
4. Verifikasi email/reset: deep link/App Link dan apakah app boleh masuk sebelum verifikasi.
5. Push: FCM langsung atau layanan pihak ketiga; kebutuhan notification di app.
6. Ads: apakah ads termasuk fase 1/4, dan bagaimana URL media/tracking diakses bearer.
7. `/friend-requests`: filter masuk/keluar default.
8. Offline/cache: v1 tanpa offline, atau cache feed/chat minimal.

## 12. Verifikasi sebelum kode

- `php artisan route:list` di clone bersih; pastikan tidak ada route `/storage/{path}` tanpa auth yang bocor ke production.
- Cek `config/sanctum.php` dan expiration; pastikan guard `sanctum` dipakai di route API.
- Uji token dengan `Authorization: Bearer` terhadap endpoint API; pastikan route web session tidak tersentuh.
- Uji media dengan bearer dan dengan URL signed bila dipakai.
- Uji throttling dan respons 429.
- Uji visibility/moderation: post private/friends, event/groups private, komentar/reply, dan hidden shared post.
- Uji akun non-verifikasi dan password reset.
