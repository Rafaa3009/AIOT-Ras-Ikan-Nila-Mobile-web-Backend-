# AIoT RAS Mobile (Flutter)

Aplikasi mobile/web untuk **Petugas Kolam** dalam memantau kualitas air kolam terpal ikan nila (*view-only*: daftar kolam, detail parameter, grafik riwayat, peringatan, dan pengaturan notifikasi dalam aplikasi).

## Konfigurasi Basis URL (`API_BASE_URL`)

Gunakan `--dart-define=API_BASE_URL=<host>` menunjuk ke **host backend tanpa `/api`** (nilai default: `http://127.0.0.1:8000`). Klien HTTP menambahkan prefiks `/api/v1` secara otomatis.

> Nilai lama yang masih berakhiran `/api` tetap dinormalisasi oleh aplikasi agar tidak merusak build yang sudah ada.

## Menjalankan di Chrome

```powershell
cd aiot_ras_mobile
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000 --dart-define=GOOGLE_WEB_CLIENT_ID=<client-id-web>
```

`GOOGLE_WEB_CLIENT_ID` adalah Client ID web publik dari konfigurasi Google Identity Services, bukan secret. Jika nilainya kosong, tombol Google tidak ditampilkan dan login email/kata sandi tetap tersedia.

Atau jalankan dalam mode data simulasi (tanpa server backend):

```powershell
flutter run -d chrome --dart-define=USE_MOCK=true
```

## Pengujian dan Analisis

```powershell
flutter analyze --no-pub
flutter test --no-pub
```

## Prediksi AI di Detail Kolam

Kartu **Prediksi AI** muncul di bagian bawah layar Detail Kolam (admin dan
petugas). Data diambil dari `GET /api/v1/ponds/{pond}/forecast` memakai
`ApiClient` dan sesi login yang sama dengan layar lain; backend tidak diubah.

Isi kartu:

- Ringkasan status (ikon + kata), waktu pembuatan dalam WIB, dan nama/versi
  model dari API.
- Per parameter: nilai sekarang, perkiraan pada akhir horizon, arah tren
  (ikon + kata), perkiraan waktu melewati ambang, dan tanda anomali bila ada.
- Grafik mini garis putus-putus dengan pita ketidakpastian serta ringkasan
  grafik untuk pembaca layar.
- Maksimal tiga rekomendasi dengan tingkat Info/Waspada/Bahaya, pesan, dan
  alasan.
- Tombol **Segarkan** dan tarik-untuk-menyegarkan (memuat ulang prediksi,
  pembacaan terakhir, dan ambang).

Keadaan yang ditangani:

| Keadaan | Tampilan |
| --- | --- |
| Memuat | Kerangka kartu (skeleton), bukan spinner layar penuh |
| `data_tidak_cukup` | Pesan "Data belum cukup", tanpa angka karangan |
| `ambang_belum_diatur` | Catatan ambang + tautan "Atur ambang batas" hanya untuk admin |
| Galat jaringan/timeout/5xx | Pesan galat Indonesia + tombol "Coba lagi" |
| 401 | Mengikuti alur sesi berakhir global `ApiClient` (kembali ke login) |
| Status tak dikenal | Catatan aman, data yang ada tetap ditampilkan |

Batasan:

- Teks disclaimer dari API selalu ditampilkan; hasil adalah perkiraan
  statistik, bukan kepastian, dan aplikasi tidak menampilkan klaim akurasi.
- Pembacaan bisa berasal dari simulasi bila perangkat belum mengirim data
  nyata.
- Prediksi AI tidak menambahkan kontrol aktuator apa pun.
- Tampilan pada perangkat/emulator sungguhan, layar sangat sempit, mode gelap,
  TalkBack, dan respons API nyata belum diuji pada perubahan ini; verifikasi
  otomatis dilakukan lewat `flutter analyze` dan `flutter test` dengan data
  palsu.

