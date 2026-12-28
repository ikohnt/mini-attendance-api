# Mini Attendance API + Check-in Page

## Tabel
- users: id, name, employee_code (unique), password (hashed), role (operator|monitor)
- shifts: id, name, start_time, end_time, late_tolerance_minutes
- work_sites: id, name, lat, lng, radius_m
- attendance: id, user_id, shift_id, site_id, check_in_at (waktu server),
  lat, lng, distance_m, status (on_time|late), unique(user_id, tanggal)

## Endpoint (JSON, auth pakai Laravel Sanctum token)
- POST /api/login {employee_code, password} -> 200 {token} | 401
- POST /api/attendance/check-in {lat, lng}
  -> 201 {status, distance_m, check_in_at}
  -> 422 jika di luar radius atau input tidak valid
  -> 409 jika sudah check-in hari ini
- GET /api/attendance/me -> daftar absen, terbaru dulu

## Aturan
- Waktu dari server (timezone Asia/Jakarta), bukan dari HP.
- Jarak dihitung dengan rumus haversine ke work_site.
- late jika check_in_at > start_time shift + late_tolerance_minutes.
- Validasi: lat -90..90, lng -180..180.

## Halaman /check-in (mobile-first, Blade + Tailwind)
Form login -> tombol "Check in" (navigator.geolocation, fetch ke API)
-> tampil status, jarak, dan riwayat.

## Data contoh (seeder)
1 shift 08:00-17:00 (toleransi 10 menit), 1 work site (koordinat pilihanmu,
radius 100 m), 3 operator.

## Test (Feature test)
dalam radius, luar radius, terlambat, tanpa token.

## Di luar cakupan
deploy, verifikasi wajah, laporan, Docker.