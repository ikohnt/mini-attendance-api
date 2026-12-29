# Mini Attendance API + Check-in Page

Aplikasi absensi pegawai berbasis lokasi (GPS) yang dibangun dengan **Laravel 13**, **Laravel Sanctum**, **MySQL**, **Blade + Tailwind CSS**, serta fitur **koreksi absen berbahasa alami** menggunakan **Gemini API**.

Seluruh pencatatan waktu menggunakan **waktu server (`Asia/Jakarta`)**, jarak ke lokasi kerja dihitung menggunakan **rumus Haversine**, dan setiap pegawai dibatasi check-in **maksimal satu kali per hari**.

---

## Fitur Utama

- **Autentikasi API (Sanctum Bearer Token)** menggunakan `employee_code` dan `password`.
- **Validasi Geofencing (Haversine)**: menghitung jarak koordinat pegawai terhadap titik `work_sites` dan menolak check-in di luar radius (`422`).
- **Penentuan Status Otomatis**: menentukan `on_time` atau `late` berdasarkan waktu server `Asia/Jakarta` dibandingkan `start_time + late_tolerance_minutes`.
- **Anti Duplikat Check-in Harian**: mencegah check-in lebih dari sekali di tanggal yang sama (`409 Conflict`) di level aplikasi dan database (`unique(user_id, check_in_date)`).
- **Koreksi Absen Berbahasa Alami (Gemini API)**:
  - Operator mengirim teks bahasa Indonesia (mis. `"lupa check in kemarin jam 8"`).
  - Gemini API mengembalikan JSON ketat (`date`, `time`, `reason`) dengan konteks tanggal hari ini (`Asia/Jakarta`) dan `null` untuk informasi yang tidak disebutkan.
  - PHP memvalidasi format serta menolak tanggal/jam kosong atau di masa depan (`422`), lalu menyimpan permintaan sebagai `pending` di tabel `corrections`.
  - Hanya user dengan role **`monitor`** yang dapat menyetujui (`approve`) atau menolak (`reject`), tidak boleh menyetujui koreksi milik sendiri (`403`), dan persetujuan tidak akan membuat catatan absen ganda pada tanggal yang sama (`409`).
  - Catatan absen dari koreksi ditandai `source: "correction"` (dengan `lat`, `lng`, `distance_m` bernilai `null`) agar tidak tersamar sebagai check-in GPS asli (`source: "gps"`).
  - Endpoint `POST /api/corrections` dibatasi rate limit `throttle:corrections` (10 request/menit per user) untuk melindungi kuota Gemini API.
- **Halaman `/check-in` Mobile-First**: tampilan Blade + Tailwind dengan form login, jam WIB, tombol **Check in** (`navigator.geolocation` + `fetch`), tampilan status & jarak, serta riwayat absen.
- **Feature Test Lengkap**: 25 PHPUnit test (termasuk panggilan Gemini yang di-fake dengan `Http::fake()`).

---

## Tech Stack

- **Backend**: PHP 8.4+, Laravel 13, Laravel Sanctum 4
- **AI Integration**: Google Gemini REST API (`generateContent` JSON schema via Laravel `Http` client)
- **Database**: MySQL / MariaDB (SQLite in-memory untuk PHPUnit)
- **Frontend**: Blade, Tailwind CSS v4, Vite
- **Testing**: PHPUnit 12

---

## Struktur Database

| Tabel | Kolom Utama |
| --- | --- |
| `users` | `id`, `name`, `employee_code` (unique), `password` (hashed), `role` (`operator\|monitor`) |
| `shifts` | `id`, `name`, `start_time`, `end_time`, `late_tolerance_minutes` |
| `work_sites` | `id`, `name`, `lat`, `lng`, `radius_m` |
| `attendance` | `id`, `user_id`, `shift_id`, `site_id`, `check_in_at`, `check_in_date`, `lat` (nullable), `lng` (nullable), `distance_m` (nullable), `status` (`on_time\|late`), `source` (`gps\|correction`), `unique(user_id, check_in_date)` |
| `corrections` | `id`, `user_id`, `raw_text`, `requested_date`, `requested_time`, `reason`, `status` (`pending\|approved\|rejected`), `reviewed_by`, `reviewed_at` |

---

## Instalasi & Menjalankan Lokal

### Prasyarat
- PHP >= 8.4 (dengan ekstensi `pdo_mysql`)
- Composer
- MySQL / MariaDB
- Node.js & npm (untuk build aset Tailwind/Vite)
- Gemini API Key (untuk mencoba endpoint `/api/corrections` secara live)

### Langkah Setup

1. **Install dependensi backend & frontend**
   ```bash
   composer install
   npm install
   npm run build
   ```

2. **Salin dan sesuaikan file `.env`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Pastikan konfigurasi database, timezone, dan Gemini di `.env` sesuai:
   ```dotenv
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=mini_attendance
   DB_USERNAME=root
   DB_PASSWORD=

   GEMINI_API_KEY=your-gemini-api-key
   GEMINI_MODEL=gemini-3.5-flash-lite
   GEMINI_TIMEOUT=15
   ```

3. **Buat database MySQL**
   ```sql
   CREATE DATABASE IF NOT EXISTS mini_attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

4. **Jalankan migrasi & seeder**
   ```bash
   php artisan migrate:fresh --seed
   ```

5. **Jalankan server lokal**
   ```bash
   php artisan serve
   ```
   Buka halaman check-in di: `http://127.0.0.1:8000/check-in`

---

## Data Contoh (Seeder)

- **Shift**: `Shift Pagi` (`08:00:00` – `17:00:00`, toleransi keterlambatan `10` menit)
- **Work Site**: `Kantor Pusat Jakarta` (`lat: -6.1753924`, `lng: 106.8271528`, radius `100` m)
- **Akun Operator** (password semuanya `password`):
  - `OP001` — Budi Santoso
  - `OP002` — Siti Rahma
  - `OP003` — Andi Wijaya

---

## Dokumentasi API

Semua endpoint menggunakan JSON (`Accept: application/json`). Endpoint yang terproteksi memerlukan header:
```http
Authorization: Bearer <TOKEN>
```

### 1. Login
`POST /api/login`

**Request**
```json
{
  "employee_code": "OP001",
  "password": "password"
}
```

**Response `200 OK`**
```json
{
  "token": "1|..."
}
```
Mengembalikan **`401 Unauthorized`** jika kredensial salah.

### 2. Check-in
`POST /api/attendance/check-in` *(Auth: Sanctum)*

**Request** (`lat`: `-90..90`, `lng`: `-180..180`)
```json
{
  "lat": -6.1753924,
  "lng": 106.8271528
}
```

**Response `201 Created`**
```json
{
  "status": "on_time",
  "distance_m": 0,
  "check_in_at": "2026-12-28T08:05:00+07:00"
}
```

Status error:
- **`401 Unauthorized`**: tanpa token / token tidak valid.
- **`422 Unprocessable Content`**: input koordinat tidak valid atau lokasi berada di luar radius work site.
- **`409 Conflict`**: pegawai sudah melakukan check-in hari ini.

### 3. Riwayat Absen Saya
`GET /api/attendance/me` *(Auth: Sanctum)*

**Response `200 OK`** *(diurutkan dari terbaru)*
```json
{
  "data": [
    {
      "id": 1,
      "status": "on_time",
      "source": "gps",
      "distance_m": 0,
      "lat": -6.1753924,
      "lng": 106.8271528,
      "check_in_at": "2026-12-28T08:05:00+07:00",
      "site": "Kantor Pusat Jakarta",
      "shift": "Shift Pagi"
    }
  ]
}
```

### 4. Ajukan Koreksi Absen (Plain Language)
`POST /api/corrections` *(Auth: Sanctum, rate limit `10/menit` per user)*

**Request**
```json
{
  "text": "lupa check in kemarin jam 8"
}
```

**Response `201 Created`**
```json
{
  "id": 1,
  "status": "pending",
  "requested_date": "2026-12-27",
  "requested_time": "08:00:00",
  "reason": "lupa check in",
  "raw_text": "lupa check in kemarin jam 8"
}
```

Status error:
- **`422 Unprocessable Content`**: tanggal/jam tidak ditemukan (`null`), format tidak valid, atau berada di masa depan.
- **`429 Too Many Requests`**: melebihi batas rate limit (10 request/menit per user).
- **`503 Service Unavailable`**: `GEMINI_API_KEY` belum dikonfigurasi.
- **`504 Gateway Timeout`**: request ke Gemini API timeout.
- **`502 Bad Gateway`**: Gemini API error atau mengembalikan JSON tidak valid.

### 5. Setujui Koreksi (`monitor` only)
`POST /api/corrections/{correction}/approve` *(Auth: Sanctum, role `monitor`)*

**Response `200 OK`**
```json
{
  "id": 1,
  "status": "approved",
  "requested_date": "2026-12-27",
  "requested_time": "08:00:00",
  "reviewed_by": 4,
  "reviewed_at": "2026-12-28T09:00:00+07:00",
  "attendance": {
    "id": 2,
    "status": "on_time",
    "source": "correction",
    "check_in_at": "2026-12-27T08:00:00+07:00"
  }
}
```

Status error:
- **`403 Forbidden`**: user bukan role `monitor` atau mencoba menyetujui koreksi miliknya sendiri.
- **`409 Conflict`**: koreksi sudah direview sebelumnya atau catatan `attendance` untuk tanggal tersebut sudah ada.

### 6. Tolak Koreksi (`monitor` only)
`POST /api/corrections/{correction}/reject` *(Auth: Sanctum, role `monitor`)*

**Response `200 OK`**
```json
{
  "id": 1,
  "status": "rejected",
  "requested_date": "2026-12-27",
  "requested_time": "08:00:00",
  "reviewed_by": 4,
  "reviewed_at": "2026-12-28T09:00:00+07:00"
}
```

---

## Contoh Uji dengan `curl` (Windows CMD)

```cmd
:: 1. Login
curl.exe -i -X POST http://127.0.0.1:8000/api/login -H "Accept: application/json" -H "Content-Type: application/json" -d "{\"employee_code\":\"OP001\",\"password\":\"password\"}"

:: 2. Check-in (ganti <TOKEN> dengan token dari langkah 1)
curl.exe -i -X POST http://127.0.0.1:8000/api/attendance/check-in -H "Accept: application/json" -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN>" -d "{\"lat\":-6.1753924,\"lng\":106.8271528}"

:: 3. Lihat riwayat absen
curl.exe -i http://127.0.0.1:8000/api/attendance/me -H "Accept: application/json" -H "Authorization: Bearer <TOKEN>"

:: 4. Ajukan koreksi absen berbahasa alami
curl.exe -i -X POST http://127.0.0.1:8000/api/corrections -H "Accept: application/json" -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN>" -d "{\"text\":\"lupa check in kemarin jam 8\"}"

:: 5. Setujui / tolak koreksi (gunakan token user dengan role monitor)
curl.exe -i -X POST http://127.0.0.1:8000/api/corrections/1/approve -H "Accept: application/json" -H "Authorization: Bearer <MONITOR_TOKEN>"
curl.exe -i -X POST http://127.0.0.1:8000/api/corrections/1/reject -H "Accept: application/json" -H "Authorization: Bearer <MONITOR_TOKEN>"
```

---

## Menjalankan Pengujian

```bash
php artisan test
```

Cakupan pengujian:
- **`tests/Feature/AttendanceTest.php`**:
  - Login valid (`200`) dan kredensial salah (`401`)
  - Check-in dalam radius & tepat waktu (`201`, `on_time`)
  - Check-in di luar radius (`422`)
  - Check-in melewati `start_time + late_tolerance_minutes` (`201`, `late`)
  - Akses endpoint tanpa token (`401`)
  - Check-in ganda di hari yang sama (`409`)
  - Validasi rentang koordinat `lat`/`lng` (`422`)
  - Riwayat `GET /api/attendance/me` milik user yang login, terbaru dulu
  - Akses halaman `/check-in` (`200`)
- **`tests/Feature/CorrectionTest.php`** *(Gemini API di-fake via `Http::fake()`)*:
  - Pengajuan koreksi teks bahasa Indonesia tersimpan sebagai `pending` (`201`)
  - Tanggal atau jam kosong (`null`) ditolak (`422`)
  - Tanggal atau jam di masa depan ditolak (`422`)
  - Penanganan Gemini timeout (`504`), HTTP error (`502`), JSON tidak valid (`502`), dan API key kosong (`503`)
  - Proteksi autentikasi (`401`) dan role `operator` ditolak saat approve/reject (`403`)
  - `monitor` dapat menyetujui (membuat 1 catatan `attendance` dengan `source: "correction"` dan koordinat `null`) dan menolak koreksi
  - `monitor` diblokir saat mencoba menyetujui koreksi miliknya sendiri (`403`)
  - Persetujuan ditolak (`409`) jika catatan absen pada tanggal tersebut sudah ada
  - Rate limiting pada `POST /api/corrections` (`429 Too Many Requests` setelah 10 request/menit)
