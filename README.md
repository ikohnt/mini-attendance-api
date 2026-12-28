# Mini Attendance API + Check-in Page

Aplikasi absensi pegawai berbasis lokasi (GPS) yang dibangun dengan **Laravel 13**, **Laravel Sanctum**, **MySQL**, dan **Blade + Tailwind CSS**.

Seluruh pencatatan waktu menggunakan **waktu server (`Asia/Jakarta`)**, jarak ke lokasi kerja dihitung menggunakan **rumus Haversine**, dan setiap pegawai dibatasi check-in **maksimal satu kali per hari**.

---

## Fitur Utama

- **Autentikasi API (Sanctum Bearer Token)** menggunakan `employee_code` dan `password`.
- **Validasi Geofencing (Haversine)**: menghitung jarak koordinat pegawai terhadap titik `work_sites` dan menolak check-in di luar radius (`422`).
- **Penentuan Status Otomatis**: menentukan `on_time` atau `late` berdasarkan waktu server `Asia/Jakarta` dibandingkan `start_time + late_tolerance_minutes`.
- **Anti Duplikat Check-in Harian**: mencegah check-in lebih dari sekali di tanggal yang sama (`409 Conflict`) di level aplikasi dan database (`unique(user_id, check_in_date)`).
- **Halaman `/check-in` Mobile-First**: tampilan Blade + Tailwind dengan form login, jam WIB, tombol **Check in** (`navigator.geolocation` + `fetch`), tampilan status & jarak, serta riwayat absen.
- **Feature Test Lengkap**: mencakup skenario dalam radius, luar radius, terlambat, tanpa token, duplikat hari yang sama, validasi koordinat, dan urutan riwayat.

---

## Tech Stack

- **Backend**: PHP 8.3+ (teruji di PHP 8.4), Laravel 13, Laravel Sanctum 4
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
| `attendance` | `id`, `user_id`, `shift_id`, `site_id`, `check_in_at`, `check_in_date`, `lat`, `lng`, `distance_m`, `status` (`on_time\|late`), `unique(user_id, check_in_date)` |

---

## Instalasi & Menjalankan Lokal

### Prasyarat
- PHP >= 8.3 (dengan ekstensi `pdo_mysql`)
- Composer
- MySQL / MariaDB
- Node.js & npm (untuk build aset Tailwind/Vite)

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
   Pastikan konfigurasi database dan timezone di `.env` sesuai:
   ```dotenv
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=mini_attendance
   DB_USERNAME=root
   DB_PASSWORD=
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

---

## Contoh Uji dengan `curl` (Windows CMD)

```cmd
:: 1. Login
curl.exe -i -X POST http://127.0.0.1:8000/api/login -H "Accept: application/json" -H "Content-Type: application/json" -d "{\"employee_code\":\"OP001\",\"password\":\"password\"}"

:: 2. Check-in (ganti <TOKEN> dengan token dari langkah 1)
curl.exe -i -X POST http://127.0.0.1:8000/api/attendance/check-in -H "Accept: application/json" -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN>" -d "{\"lat\":-6.1753924,\"lng\":106.8271528}"

:: 3. Lihat riwayat absen
curl.exe -i http://127.0.0.1:8000/api/attendance/me -H "Accept: application/json" -H "Authorization: Bearer <TOKEN>"
```

---

## Menjalankan Pengujian

```bash
php artisan test
```

Cakupan pengujian di `tests/Feature/AttendanceTest.php`:
- Login valid (`200`) dan kredensial salah (`401`)
- Check-in dalam radius & tepat waktu (`201`, `on_time`)
- Check-in di luar radius (`422`)
- Check-in melewati `start_time + late_tolerance_minutes` (`201`, `late`)
- Akses endpoint tanpa token (`401`)
- Check-in ganda di hari yang sama (`409`)
- Validasi rentang koordinat `lat`/`lng` (`422`)
- Riwayat `GET /api/attendance/me` milik user yang login, terbaru dulu
- Akses halaman `/check-in` (`200`)
