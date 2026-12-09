# Panduan API AIoT RAS

Spesifikasi lengkap endpoint v1 ada di [`openapi.yaml`](openapi.yaml). Respons sukses API v1 mempertahankan struktur yang digunakan endpoint lama. Timestamp dikirim sebagai ISO 8601; health mengembalikan waktu UTC berakhiran `Z`. Jangan memasukkan token atau kunci perangkat ke source control atau log.

## URL dasar

| Lingkungan | URL dasar |
|---|---|
| Lokal | `http://127.0.0.1:8000` |
| Staging | `https://<host-staging>` (ganti dengan host deployment) |
| Produksi | `https://<host-produksi>` (ganti dengan host deployment) |

Endpoint health memerlukan header `Authorization: Bearer <token>` dengan peran apa pun: `GET /api/v1/health`.

## Autentikasi pengguna dengan Sanctum

1. Kirim `POST /api/v1/login` dengan email dan kata sandi akun pengguna.
2. Ambil `token` dari respons, simpan di penyimpanan rahasia klien, lalu kirim header `Authorization: Bearer <token>` pada rute terlindungi.
3. `POST /api/v1/logout` mencabut token yang sedang digunakan. `GET /api/v1/me` mengembalikan profil akun.
4. Masa berlaku token ditentukan oleh `SANCTUM_EXPIRATION` dalam menit (bawaan 720 menit = 12 jam). Tetapkan nilainya di environment deployment.

### Google SSO

Web menyediakan tombol **Masuk dengan Google** melalui `GET /auth/google` dan callback `GET /auth/google/callback`. Alur memakai state sesi Socialite. API mobile mengirim ID token Google ke `POST /api/v1/auth/google`; respons sukses berisi `token` Sanctum dan `user`, sama seperti login biasa. Hanya akun yang sudah terdaftar dan aktif dengan email Google terverifikasi yang dapat masuk; akun baru tidak dibuat otomatis. Penolakan memakai pesan umum yang sama.

```powershell
$idToken = Read-Host 'ID token Google dari aplikasi'
$body = @{ id_token = $idToken } | ConvertTo-Json -Compress
curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' -H 'Content-Type: application/json' `
  --data-raw $body http://127.0.0.1:8000/api/v1/auth/google
$idToken = $null
```

Audience yang diterima diatur melalui `GOOGLE_ALLOWED_AUDIENCES` (daftar client ID dipisahkan koma). `AUTH_PASSWORD_LOGIN_ENABLED=false` menonaktifkan login email dan kata sandi tanpa menonaktifkan Google SSO. Login Google berbagi batas lima percobaan per menit dengan endpoint login.

Contoh PowerShell Windows; nilai kredensial dibaca saat dijalankan, tidak disimpan di berkas:

```powershell
$email = Read-Host 'Email'
$securePassword = Read-Host 'Kata sandi' -AsSecureString
$password = [System.Net.NetworkCredential]::new('', $securePassword).Password
$body = @{ email = $email; password = $password } | ConvertTo-Json -Compress
$login = curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' -H 'Content-Type: application/json' `
  --data-raw $body http://127.0.0.1:8000/api/v1/login | ConvertFrom-Json
$token = $login.token
$ponds = curl.exe --silent --show-error `
  -H 'Accept: application/json' -H "Authorization: Bearer $token" `
  http://127.0.0.1:8000/api/v1/ponds
$password = $null
$securePassword.Dispose()
```

`GET /api/v1/ponds/{pond}/readings/series` menerima `parameter`, opsional `from` dan `to` berformat ISO 8601, serta `bucket=hour|day`.

```powershell
curl.exe --get --silent --show-error `
  -H "Authorization: Bearer $token" -H 'Accept: application/json' `
  --data-urlencode 'parameter=ph' `
  --data-urlencode 'from=<waktu-UTC-awal-ISO8601>' `
  --data-urlencode 'bucket=hour' `
  'http://127.0.0.1:8000/api/v1/ponds/<pond-id>/readings/series'
```

## Koordinat kolam

Kolam menyimpan `latitude` dan `longitude` opsional bertipe `decimal(10,7)`. Keduanya harus dikirim bersama atau dikosongkan bersama: `latitude` menerima -90 sampai 90, `longitude` -180 sampai 180, dan keduanya harus berupa angka. Field muncul sebagai angka atau `null` pada respons daftar/detail kolam dan dapat diubah admin lewat `POST`, `PUT`, atau `PATCH /api/v1/admin/ponds`. Petugas tidak memiliki akses tulis.

```json
{
  "name": "Kolam Demo",
  "location": "Blok A1",
  "latitude": -6.55,
  "longitude": 107.45,
  "is_active": true
}
```

Web admin menampilkan koordinat dan tautan **Buka di peta** ke OpenStreetMap hanya bila keduanya terisi. Koordinat kolam tidak ditampilkan di halaman publik.

## Notifikasi push (FCM HTTP v1)

Push nonaktif secara bawaan. Aktifkan hanya di environment deployment dengan `PUSH_ENABLED=true`, `FIREBASE_PROJECT_ID`, dan `FIREBASE_CREDENTIALS_PATH` (path berkas akun layanan di server). Jangan menaruh berkas kredensial atau isinya di repositori, log, atau respons API. Token akses OAuth diambil lewat `google/auth` dan di-cache sampai mendekati kedaluwarsa.

Klien mendaftarkan token perangkat setelah login. `POST /api/v1/push-tokens` bersifat upsert: token yang sama tidak membuat baris baru, dan token yang sebelumnya milik pengguna lain dipindahkan ke pengguna yang sedang login. Nilai token tidak dikembalikan pada respons.

```powershell
$body = @{ token = '<token-perangkat-fcm>'; platform = 'android'; device_label = 'Ponsel Petugas' } | ConvertTo-Json -Compress
curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' -H 'Content-Type: application/json' `
  -H "Authorization: Bearer $token" `
  --data-raw $body http://127.0.0.1:8000/api/v1/push-tokens
```

`DELETE /api/v1/push-tokens` dengan body `{ "token": "<token-perangkat>" }` hanya menghapus token milik pengguna yang sedang login; token pengguna lain tidak terhapus dan keberadaannya tidak dilaporkan.

Admin dapat menguji konfigurasi dengan `POST /api/v1/admin/push/test`. Endpoint mengirim notifikasi uji ke token milik admin sendiri dan mengembalikan `{ message, sent, failed }` tanpa token maupun kredensial.

Saat peringatan **baru** terbuka dengan level `warning` atau `danger`, backend mengirim notifikasi ke seluruh pengguna aktif berperan admin/petugas yang memiliki token. Isi singkat berbahasa Indonesia, contoh `Kolam A: pH rendah, 6,1 (Bahaya)`; `data` hanya berisi `alert_id`, `pond_id`, dan `level`. Peringatan `danger` memakai prioritas tinggi. Tidak ada push saat peringatan ditutup, dan duplikat kolam+parameter+level ditahan selama `PUSH_COOLDOWN_MINUTES` (bawaan 10 menit). Token yang ditolak FCM (`UNREGISTERED`, `NOT_FOUND`, `INVALID_ARGUMENT`) dihapus otomatis.

Jika `QUEUE_CONNECTION` bukan `sync`, jalankan worker agar job push dieksekusi:

```powershell
php artisan queue:work
```

Dengan `QUEUE_CONNECTION=sync`, job dijalankan setelah transaksi ingest commit. Kegagalan pengiriman push tidak menggagalkan `POST /api/v1/device/readings` (tetap 201).

### Menyalakan push web

Web admin memakai FCM JavaScript SDK untuk menerima notifikasi saat tab ditutup. Selain variabel server di atas, isi konfigurasi **publik** klien Firebase pada environment (nilai ini bukan rahasia dan boleh tampil di peramban):

```
PUSH_WEB_API_KEY=<apiKey>
PUSH_WEB_APP_ID=<appId>
PUSH_WEB_SENDER_ID=<messagingSenderId>
PUSH_WEB_VAPID_KEY=<vapidKey pasangan>
```

`projectId` web memakai `FIREBASE_PROJECT_ID` yang sama. Tombol **Aktifkan notifikasi** hanya muncul bila `PUSH_ENABLED=true` dan kelima nilai web terisi; bila salah satu kosong, fitur web push nonaktif dan service worker tidak disajikan. Izin notifikasi hanya diminta setelah pengguna menekan tombol, tidak pernah otomatis saat halaman dimuat.

Service worker disajikan dari root dengan cakupan `/`:

```
GET /firebase-messaging-sw.js
```

Respons `application/javascript` berisi konfigurasi publik dan `importScripts` ke SDK lokal di `/vendor/firebase/`. Tidak ada service account, path kredensial, atau rahasia server di dalamnya. SDK disalin dari `node_modules` saat `npm run build` atau `npm run dev`.

Notifikasi ke token berplatform `web` menyertakan blok `webpush` (judul, isi, ikon, dan tautan ke `/ponds/{pond_id}` atau `/alerts`). Saat tab terbuka, pesan ditampilkan sebagai toast di halaman dan tidak memunculkan notifikasi sistem ganda. Menonaktifkan notifikasi atau logout menghapus token perangkat ini lewat `DELETE /api/v1/push-tokens`.

Syarat pengujian di peramban: **HTTPS** atau **localhost** (service worker dan Notification API tidak berjalan pada HTTP biasa di domain non-localhost). Langkah uji:

1. Isi environment di atas, jalankan `npm run build`, lalu `php artisan serve`.
2. Buka `http://127.0.0.1:8000/login`, masuk, lalu tekan **Aktifkan notifikasi** dan izinkan peramban.
3. Sebagai admin, panggil `POST /api/v1/admin/push/test` atau picu peringatan baru dari `POST /api/v1/device/readings`.
4. Tutup tab untuk menguji notifikasi latar belakang; klik notifikasi harus membuka halaman kolam/peringatan terkait.

## Autentikasi perangkat

Admin membuat perangkat lewat API admin. Kunci perangkat yang diberikan saat pembuatan/rotasi harus disimpan aman. Ingest menggunakan `POST /api/v1/device/readings` dan header `X-Device-Key`; jangan masukkan nilai kunci ke dokumentasi atau log.

```powershell
$env:AIOT_DEVICE_KEY = Read-Host 'Kunci perangkat'
$reading = @{ ph = 7.2; temperature = 28.0; ammonia = 0.02; turbidity = 15.0; dissolved_oxygen = 6.5; water_level = 85.0 } | ConvertTo-Json -Compress
curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' -H 'Content-Type: application/json' `
  -H "X-Device-Key: $env:AIOT_DEVICE_KEY" --data-raw $reading `
  http://127.0.0.1:8000/api/v1/device/readings
Remove-Item Env:AIOT_DEVICE_KEY
```

Parameter sensor opsional pada payload ingest: `ph`, `temperature`, `ammonia`, `turbidity`, `dissolved_oxygen`, `water_level`, dan `recorded_at`. Kirim minimal satu nilai sensor. Contoh nilai di atas hanya data ilustrasi, bukan batas aman.

## Deteksi kamera

Kamera kolam adalah **perangkat** dan memakai `X-Device-Key` yang sama dengan sensor. Ingest memakai limiter `device-ingest`; hasil deteksi adalah **dugaan awal**, bukan diagnosis. Konfirmasi kondisi ikan kepada petugas atau ahli.

### Kontrak ingest

`POST /api/v1/device/detections`

```json
{
  "detected_at": "2026-12-09T08:00:00Z",
  "source_mode": "kolam",
  "model": { "name": "YOLOv8", "version": "1.0.0" },
  "detections": [
    { "label": "ikan_mati", "confidence": 0.92, "count": 2 },
    { "label": "ikan_megap", "confidence": 0.71, "count": 3 }
  ]
}
```

- `detected_at` wajib ISO 8601 dan tidak boleh lebih dari `FISH_HEALTH_FUTURE_MINUTES` (default 5) menit di masa depan.
- `source_mode` bernilai `kolam` (default) atau `sampel`.
- `detections` maksimal `FISH_HEALTH_MAX_DETECTIONS` (default 50); `confidence` 0–1; `count` 1–1000; `label` maksimal 50 karakter.
- Snapshot opsional hanya JPEG/PNG dengan ukuran maksimal `FISH_HEALTH_SNAPSHOT_MAX_KB` (default 5120 KB). Kirim sebagai `multipart/form-data`; `model` dan `detections` boleh berupa string JSON pada multipart.

```powershell
$env:AIOT_DEVICE_KEY = Read-Host 'Kunci perangkat kamera'
$body = @{
  detected_at = (Get-Date).ToUniversalTime().ToString('o')
  source_mode = 'kolam'
  model = @{ name = 'YOLOv8'; version = '1.0.0' }
  detections = @(@{ label = 'ikan_mati'; confidence = 0.92; count = 2 })
} | ConvertTo-Json -Depth 5 -Compress
curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' -H 'Content-Type: application/json' `
  -H "X-Device-Key: $env:AIOT_DEVICE_KEY" --data-raw $body `
  http://127.0.0.1:8000/api/v1/device/detections
Remove-Item Env:AIOT_DEVICE_KEY
```

Multipart dengan snapshot:

```powershell
curl.exe --silent --show-error -X POST `
  -H 'Accept: application/json' `
  -H "X-Device-Key: $env:AIOT_DEVICE_KEY" `
  -F "detected_at=$((Get-Date).ToUniversalTime().ToString('o'))" `
  -F 'source_mode=kolam' `
  -F 'model={"name":"YOLOv8","version":"1.0.0"}' `
  -F 'detections=[{"label":"ikan_mati","confidence":0.92,"count":2}]' `
  -F 'snapshot=@C:\data\kolam-01.jpg;type=image/jpeg' `
  http://127.0.0.1:8000/api/v1/device/detections
```

### Katalog label

Katalog berada di `config/fish_health.php`; menambah atau mengganti label tidak memerlukan perubahan kode. Label di luar katalog disimpan sebagai `tidak_dikenal` dan **tidak** membuat peringatan.

| Kunci | Nama | Mode | Tingkat |
|---|---|---|---|
| `ikan_mati` | Ikan Mati | kolam | bahaya |
| `ikan_megap` | Ikan Megap | kolam | waspada (naik ke bahaya bila DO terakhir di bawah ambang normal) |
| `bintik_putih` | Bintik Putih | sampel | waspada |
| `luka_borok` | Luka Borok | sampel | waspada |
| `jamur_kapas` | Jamur Kapas | sampel | waspada |
| `mata_menonjol` | Mata Menonjol | sampel | waspada |
| `perut_membesar` | Perut Membesar | sampel | waspada |
| `sirip_rusak` | Sirip Rusak | sampel | info |
| `tidak_dikenal` | Tidak dikenal | — | info |

### Aturan peringatan

- Peringatan dibuat bila `confidence >= FISH_HEALTH_ALERT_MIN_CONFIDENCE` (default 0.6) **dan** tingkat efektif label minimal `waspada`. Label `info` dan `tidak_dikenal` tidak membuat peringatan.
- Deteksi label yang sama pada kolam yang sama dalam `FISH_HEALTH_MERGE_WINDOW_MINUTES` (default 15) digabung: peringatan aktif diperbarui (`detection_count` dijumlahkan, `detection_last_seen_at` diperbarui), bukan dibuat baru.
- Peringatan deteksi diselesaikan otomatis setelah `FISH_HEALTH_ALERT_RESOLVE_MINUTES` (default 30) tanpa deteksi baru. Penyelesaian diperiksa saat ingest berikutnya atau saat data deteksi dibaca.
- Push memakai jalur `SendAlertPush` dan cooldown yang sama; kunci cooldown memakai label deteksi. Kegagalan push tidak menggagalkan penerimaan deteksi.

### Endpoint baca

- `GET /api/v1/ponds/{pond}/detections` — paginasi; filter `from`, `to`, `label`, `source_mode`, `per_page`.
- `GET /api/v1/ponds/{pond}/detections/latest` — satu entri per label, total kemunculan, status sensor terakhir, dan maksimal tiga rekomendasi gabungan berlabel "Dugaan awal".
- `GET /api/v1/ponds/{pond}/detections/{event}/snapshot` — hanya dengan token Sanctum dan hanya bila event milik kolam tersebut. Berkas disimpan pada disk privat; tidak ada URL publik.

Semua endpoint baca memakai `auth:sanctum` + `throttle:api-user` untuk admin dan petugas.

### Otorisasi akses kolam

Akses data kolam, termasuk riwayat dan snapshot deteksi, **berbasis peran**: setiap akun `admin` atau `petugas` yang aktif boleh membaca seluruh kolam. Tidak ada ACL per kolam, policy per kolam, maupun tabel penghubung `pond_user`. Guest menerima 401, akun nonaktif 403, kolam atau event yang tidak ada 404, dan event milik kolam lain 404. Pembatasan hanya membedakan jenis akun dan status aktif, bukan kepemilikan kolam.

### Field deteksi pada respons peringatan

`GET /api/v1/alerts` dan `PATCH /api/v1/alerts/{alert}/read` menyertakan field aditif `type`, `detection_label`, `detection_label_name`, `detection_level`, `detection_count`, dan `detection_last_seen_at`. Untuk peringatan sensor, field deteksi bernilai `null` dan field sensor lama (`parameter`, `direction`, `value`) tetap seperti sebelumnya. `GET /api/v1/alerts/recent` tetap memakai bentuk ringkasnya sendiri.

### Batasan dan privasi

- Payload push tidak memuat koordinat, email, nama perangkat, token, atau jalur berkas. Data push hanya `alert_id`, `pond_id`, dan `level`.
- Snapshot disimpan di `storage/app/private` dan diunduh melalui rute terautentikasi; jangan menyalin berkas ke `public/`.
- Biaya komputasi deteksi (kamera/YOLO) berada di sisi perangkat; backend hanya menyimpan hasil dan snapshot.
- Semua rekomendasi adalah dugaan awal. Jangan menambahkan nama obat atau dosis; arahkan konfirmasi ke petugas atau ahli.
- Perintah `php artisan detections:prune --days=30` menghapus event dan snapshot lama; jadwal harian tidak dijalankan otomatis oleh tes.

### Kartu Deteksi kamera di web

Halaman **Detail Kolam** web menampilkan kartu “Deteksi kamera” untuk admin dan petugas. Kerangka kartu dirender Blade; modul `resources/js/detection-card.js` hanya diunduh lewat potongan terpisah bila halaman memuat `[data-detection-card]`, mengikuti pola kartu Prediksi AI. Data diambil dari `GET /api/v1/ponds/{pond}/detections/latest` dan `GET /api/v1/ponds/{pond}/detections` memakai sesi web (`credentials: 'same-origin'`), tanpa token di `localStorage`.

Isi kartu:

- **Deteksi terbaru per label**: nama label katalog, chip tingkat (ikon + kata), persentase keyakinan, jumlah ikan, total terdeteksi, waktu terakhir dalam WIB, dan mode kolam/sampel. Label di luar katalog tampil sebagai “Tidak dikenal” tanpa tingkat peringatan.
- **Rekomendasi tindakan**: maksimal tiga saran gabungan dari deteksi, kondisi sensor, dan prediksi; setiap saran berlabel “Dugaan awal” beserta alasannya.
- **Riwayat deteksi**: 10 per halaman dengan filter label, mode, dan rentang tanggal (hari WIB). Tabel bertumpuk di layar sempit, dengan ringkasan “X deteksi, halaman Y dari Z” dan tombol Sebelumnya/Berikutnya.
- **Snapshot**: thumbnail dimuat malas (IntersectionObserver) hanya saat terlihat. Berkas diambil lewat `fetch` terautentikasi lalu ditampilkan sebagai blob URL yang dilepas kembali (`URL.revokeObjectURL`). Klik thumbnail membuka dialog `role="dialog"` dengan fokus terkunci, tombol tutup, dan Escape; snapshot yang gagal dimuat menampilkan pesan tanpa mematahkan kartu. Bila tidak ada snapshot, tampil teks “Tanpa snapshot”.
- **Segarkan**: mengambil ulang data tanpa memuat ulang halaman, menonaktifkan tombol selama permintaan, dan mencegah klik ganda.

Keadaan yang ditangani: memuat, belum ada deteksi (pesan jelas tanpa angka palsu), galat jaringan/`401`/`403`/`404`/`5xx` dengan tombol coba lagi (`401` mengarahkan ke halaman masuk), snapshot gagal dimuat, dan label tak dikenal. Seluruh kartu memuat penafian “Hasil deteksi adalah dugaan awal, bukan diagnosis.” dan arahan konfirmasi ke petugas atau ahli.

Peringatan deteksi juga tampil di halaman **Peringatan** (judul “Deteksi kamera”, nama label, chip tingkat, jumlah, waktu terakhir terlihat WIB, tautan Detail Kolam), di lonceng/dropdown dan toast pemantauan, pada hitungan peringatan aktif kartu kolam di dasbor, serta pada tautan notifikasi push (klik notifikasi membuka `/ponds/{pond_id}`). Peringatan sensor lama tidak berubah tampilannya.

Batasan: hasil adalah dugaan awal, bukan diagnosis; tidak ada nama obat atau dosis. Kartu ini tidak menambah kontrol aktuator maupun unggahan gambar dari web. Verifikasi di peramban sungguhan, layar sangat sempit, pembaca layar, serta dengan snapshot dan data kolam nyata belum dijalankan pada perubahan ini.

### Contoh respons ingest

```json
{
  "message": "Deteksi kamera diterima.",
  "pond_id": 1,
  "device_id": 4,
  "detected_at": "2026-12-09T08:00:00+00:00",
  "received": 1,
  "alerts_created": 1,
  "alerts_merged": 0,
  "snapshot_stored": false,
  "events": [
    {
      "id": 12,
      "label": "ikan_mati",
      "label_name": "Ikan Mati",
      "known": true,
      "level": "bahaya",
      "confidence": 0.92,
      "count": 2,
      "snapshot_available": false,
      "alert_action": "created",
      "alert_id": 7
    }
  ]
}
```

## Paginasi dan filter

Rute daftar yang dipaginasi menerima `page` dan `per_page` (rentang yang diterima 1–100). Resource paginasi memakai `data`, `meta`, dan `links`. Filter disampaikan sebagai query string, misalnya `active`, `pond_id`, `role`, `search`, `parameter`, `from`, dan `to`, sesuai operasi dalam OpenAPI.

## Format galat

```json
{
  "message": "Data yang dikirim tidak valid.",
  "errors": { "parameter": ["Nilai tidak valid."] },
  "code": "validation_error"
}
```

`errors` hanya ada pada galat validasi. Kode: `validation_error`, `unauthenticated`, `forbidden`, `not_found`, `throttled`, dan `server_error`. Produksi tidak mengirim jejak tumpukan.

## Batas laju

- Login: `AIOT_LOGIN_RATE_LIMIT` per menit untuk kombinasi IP dan email.
- API pengguna: `AIOT_API_RATE_LIMIT` per menit per pengguna.
- Ingest: `AIOT_DEVICE_RATE_LIMIT` per menit per perangkat.

Nilai saat ini diset melalui environment/config backend; respons batas laju memakai HTTP 429 dan kode `throttled`.

## Flutter (Dio)

Set `BaseOptions.baseUrl` ke host deployment ditambah `/api/v1`. Kirim `Accept: application/json`. Tambahkan `Authorization: Bearer <token>` melalui interceptor saat token tersedia. Untuk ingest perangkat, kirim `X-Device-Key` hanya dari komponen perangkat yang berwenang. Tangani status HTTP 401/403/404/422/429/500 dan baca `message`, `errors`, serta `code`.

## Web (fetch, sesi dan CSRF)

Web Laravel di origin yang sama memakai cookie sesi Sanctum. `fetch` same-origin mengirim cookie secara default; jangan taruh token Sanctum di `localStorage`.

```js
const response = await fetch('/api/v1/ponds', {
  credentials: 'same-origin',
  headers: { Accept: 'application/json' },
});
```

Untuk request yang mengubah data, ambil cookie `XSRF-TOKEN` setelah sesi login, decode nilainya, lalu kirim sebagai header `X-XSRF-TOKEN`. Sertakan `Accept: application/json` dan `credentials: 'same-origin'`. Request tanpa CSRF token yang sah ditolak.

Polling lonceng memakai `GET /api/v1/alerts/recent` dengan sesi web yang sama.

## Ringkasan dashboard admin

`GET /api/v1/admin/summary` hanya dapat dipanggil admin dengan token Sanctum. Respons berisi jumlah kolam berdasarkan status `normal`, `warning`, `danger`, `offline`, dan `no_data`; perangkat (`total`, `active`, `offline`); peringatan (`active`, `unread`); serta pengguna (`total`, `active`, `admin`, `petugas`, `google_linked`). `by_status` memakai status akhir dari `PondService`; perangkat online/offline memakai `Device::isOnline()` dan batas `AIOT_DEVICE_OFFLINE_MINUTES`. Jumlah status kolam selalu mencakup total kolam. Respons tidak memuat email pengguna, `google_id`, hash, maupun kunci perangkat. `generated_at` adalah UTC berakhiran `Z`.

```powershell
curl.exe --silent --show-error `
  -H 'Accept: application/json' -H "Authorization: Bearer $token" `
  http://127.0.0.1:8000/api/v1/admin/summary
```

## Metadata login pada Pengguna admin

`GET /api/v1/users` dan `GET /api/v1/users/{user}` menambahkan `google_linked`, `last_login_at`, dan `last_login_method`. Waktu login berupa ISO 8601 UTC berakhiran `Z`; akun yang belum login memiliki `last_login_at` dan `last_login_method` bernilai `null`. Nilai `google_id` tidak pernah dikirim. Respons autentikasi (`/login`, `/auth/google`, `/me`) tetap memakai bentuk profil sebelumnya.

## Prediksi AI

`GET /api/v1/ponds/{pond}/forecast` memberi **perkiraan** nilai enam parameter untuk beberapa jam ke depan, perkiraan waktu melewati ambang, deteksi anomali pada pembacaan terakhir, dan maksimal tiga rekomendasi berbahasa Indonesia. Endpoint ini hanya membaca data; tidak ada penulisan ke database dan tidak mengubah kontrol aktuator. Hasil adalah perkiraan statistik, **bukan kepastian**; konfirmasi kondisi kolam secara langsung sebelum bertindak.

### Metode

Tiga model dibandingkan dan model dipilih **per parameter** lewat `config/forecast.php`:

- `baseline` — ramalan tren datar memakai nilai terakhir (naive/random walk).
- `holt` — Holt linear tanpa peredam (tren diteruskan penuh, `phi=1`).
- `damped` — Holt linear dengan **peredam tren**, yaitu `phi` (default 0,9). Tren masa depan menyusut bertahap sehingga ramalan tidak melaju terlalu jauh ketika tren historis berubah arah.

Pilihan default diambil dari hasil `php artisan forecast:evaluate` pada data simulasi: `ph`, `ammonia`, dan `water_level` memakai `baseline`; `temperature`, `turbidity`, dan `dissolved_oxygen` memakai `damped`. Jika baseline menang, parameter memakai tren datar. Alpha, beta, dan phi dapat diatur per parameter (`parameters.<nama>.alpha|beta|phi`); nilai `null` berarti memakai nilai global.

Langkah pengolahan:

1. Ambil pembacaan `recorded_at` dalam `window_hours` terakhir, dibatasi `max_points` baris.
2. Buang nilai `null` dan nilai di luar batas fisik parameter (bukan ambang budidaya).
3. Urutkan menurut waktu, lalu resample ke langkah tetap `step_minutes` (rata-rata per bucket; celah internal diinterpolasi linear).
4. Latih model yang dipilih, ramalkan `horizon_hours`, dan hitung pita ketidakpastian dari simpangan baku residual yang tumbuh `sqrt(langkah)`.
5. Tentukan waktu pertama tiap ambang terlewati dari tabel `thresholds` (sumber yang sama dengan `ThresholdEvaluator`).
6. Deteksi anomali dengan skor robust median/MAD atas residual; skor di atas `anomaly_threshold` dianggap anomali, lalu dibedakan lonjakan mendadak (`spike`) dan perubahan bertahap (`trend`).

Bila titik valid setelah resample kurang dari `min_points`, respons memakai `status: "data_tidak_cukup"` dengan `status_reason`, prediksi kosong, dan tidak mengarang angka. Bila ambang suatu parameter belum ada di tabel `thresholds`, status parameter menjadi `"ambang_belum_diatur"` (bukan `normal`), prediksi angka tetap ditampilkan, dan rekomendasi meminta admin mengatur ambang. Rekomendasi "semua normal" tidak pernah muncul selama ada parameter tanpa ambang.

### Konfigurasi (`config/forecast.php`)

| Kunci | Bawaan | Arti |
| --- | --- | --- |
| `window_hours` | 24 | Jendela data yang dipakai |
| `max_points` | 2000 | Batas baris yang dibaca |
| `min_points` | 12 | Titik minimum setelah resample |
| `horizon_hours` | 6 | Batas atas horizon yang boleh diminta |
| `step_minutes` | 30 | Jarak antar titik hasil resample/prediksi |
| `anomaly_threshold` | 3.0 | Ambang skor anomali |
| `cache_seconds` | 60 | Cache singkat per kolam |
| `alpha`, `beta` | 0.5, 0.3 | Pemulusan level dan tren Holt |
| `phi` | 0.9 | Peredam tren (`1.0` = Holt klasik) |
| `parameters.<nama>.model` | lihat tabel | `damped`, `holt`, atau `baseline` |
| `parameters.<nama>.alpha/beta/phi` | `null` | Nilai `null` berarti ikut global |

Model default per parameter dari hasil evaluasi simulasi:

| Parameter | Model |
| --- | --- |
| `ph` | `baseline` |
| `temperature` | `damped` |
| `ammonia` | `baseline` |
| `turbidity` | `damped` |
| `dissolved_oxygen` | `damped` |
| `water_level` | `baseline` |

Ambang batas **tidak** disalin ke config; nilainya selalu dibaca dari tabel `thresholds` agar sama dengan evaluasi status pembacaan.

### Batasan

- `horizon_hours` opsional, dibatasi nilai `horizon_hours` di config (default 6). Nilai di luar batas ditolak `422`.
- `parameters[]` opsional; nilai harus salah satu dari `ph`, `temperature`, `ammonia`, `turbidity`, `dissolved_oxygen`, `water_level`. Tanpa parameter, semua parameter diprediksi.
- Hasil di-cache `cache_seconds` detik per kolam, horizon, dan daftar parameter.
- Status parameter bisa `ambang_belum_diatur`; respons tingkat atas memakai status yang sama bila semua parameter yang diminta belum punya ambang.
- Butuh token Sanctum dengan peran `admin` atau `petugas`; tanpa token `401`, kolam tidak ada `404`.

### Kartu Prediksi AI di web

Halaman **Detail Kolam** web menampilkan kartu “Prediksi AI” yang mengambil data dari endpoint ini memakai sesi web (bukan token di `localStorage`). Kerangka kartu dirender Blade; modul `resources/js/forecast-card.js` hanya diunduh lewat potongan terpisah bila halaman memuat `[data-forecast-card]`, sehingga halaman lain tidak memuat kode prediksi. Tombol **Segarkan** mengambil ulang data tanpa memuat ulang halaman dan dikunci selama permintaan berjalan.

Kartu menampilkan status tingkat atas (ikon + kata), waktu dibuat dalam WIB, nama/versi model, disclaimer bahwa hasil adalah **perkiraan**, nilai terkini dan perkiraan akhir horizon per parameter, arah tren (naik/turun/stabil), perkiraan waktu melewati ambang, serta penanda anomali. Rekomendasi dibatasi maksimal tiga dengan tingkat `info`, `warning`, atau `danger`. Tampilan grafik dapat diganti menjadi tabel alternatif yang dapat ditumpuk di layar sempit; grafik memakai garis putus-putus untuk nilai perkiraan dan pita ketidakpastian.

Keadaan yang ditangani: memuat, `data_tidak_cukup` (pesan jelas tanpa angka palsu), `ambang_belum_diatur` (admin mendapat tautan ke halaman ambang; petugas hanya melihat pesan), galat jaringan/`401`/`403`/`500` (pesan ramah dan tombol coba lagi; `401` mengarahkan ke halaman masuk), serta kolam tanpa pembacaan.

Batasan: hasil adalah perkiraan statistik, bukan kepastian. Bila perangkat belum mengirim data nyata, data dapat berasal dari simulasi; kartu tidak menampilkan klaim akurasi. Verifikasi tampilan di peramban sungguhan dan pada layar sangat sempit belum dijalankan pada perubahan ini.

### Contoh permintaan

```powershell
curl.exe --silent --show-error `
  -H 'Accept: application/json' -H "Authorization: Bearer $token" `
  "http://127.0.0.1:8000/api/v1/ponds/1/forecast?horizon_hours=6&parameters[]=ph&parameters[]=temperature"
```

### Contoh respons

```json
{
  "pond_id": 1,
  "generated_at": "2026-12-08T12:00:00+00:00",
  "status": "ok",
  "status_reason": null,
  "model": { "name": "Holt Linear", "version": "2.0", "method": "holt_damped_per_parameter" },
  "horizon_hours": 6,
  "step_minutes": 30,
  "parameters": {
    "ph": {
      "label": "pH",
      "unit": "pH",
      "current": 7.4,
      "status": "normal",
      "direction": null,
      "points": 48,
      "reason": null,
      "model": "baseline",
      "predictions": [
        { "at": "2026-12-08T12:30:00+00:00", "value": 7.4, "lower": 7.32, "upper": 7.48 }
      ],
      "uncertainty": 0.11,
      "trend": "stable",
      "trend_per_hour": 0.0,
      "threshold_eta": {
        "normal_min": null,
        "normal_max": null,
        "danger_min": null,
        "danger_max": null
      },
      "anomaly": { "is_anomaly": false, "score": 0.4, "kind": null }
    },
    "temperature": {
      "label": "Suhu",
      "unit": "°C",
      "current": 30.2,
      "status": "normal",
      "direction": null,
      "points": 48,
      "reason": null,
      "model": "holt_damped",
      "predictions": [
        { "at": "2026-12-08T12:30:00+00:00", "value": 30.25, "lower": 30.05, "upper": 30.45 }
      ],
      "uncertainty": 0.32,
      "trend": "up",
      "trend_per_hour": 0.1,
      "threshold_eta": {
        "normal_min": null,
        "normal_max": { "value": 32, "in_hours": 3.5, "at": "2026-12-08T15:30:00+00:00", "direction": "high" },
        "danger_min": null,
        "danger_max": null
      },
      "anomaly": { "is_anomaly": false, "score": 0.4, "kind": null }
    }
  },
  "recommendations": [
    {
      "code": "forecast.warning.temperature.high",
      "level": "warning",
      "message": "Periksa naungan dan sirkulasi agar suhu kolam turun.",
      "reason": "Suhu diperkirakan naik di atas 32 °C dalam ±3,5 jam.",
      "disclaimer": "Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara langsung sebelum mengambil tindakan."
    }
  ],
  "disclaimer": "Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara langsung sebelum mengambil tindakan."
}
```

### Backtest

`php artisan forecast:evaluate {--pond=} {--days=7}` mengurutkan data historis menurut waktu, melatih model hanya pada bagian sebelum jendela uji (walk-forward, tanpa kebocoran data masa depan), lalu membandingkan tiga model: baseline naif (nilai terakhir), Holt tanpa peredam (`phi=1`), dan Holt teredam (`phi` dari config). Perintah mencetak MAE dan RMSE per parameter serta menandai model terbaik. Pilihan model default di `config/forecast.php` diambil dari hasil perintah ini pada data simulasi. Perintah ini hanya membaca database dan dapat diulang. Deret dengan data kurang dilewati dan dihitung.
