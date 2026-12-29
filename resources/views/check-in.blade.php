<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Check-in — Mini Attendance</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-md flex-col gap-5 px-4 py-6">
        <header class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">Mini Attendance</h1>
                <p class="text-xs text-slate-500">Waktu server &bull; Asia/Jakarta (WIB)</p>
            </div>
            <button
                id="logout-btn"
                type="button"
                class="hidden rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-xs transition hover:bg-slate-50 active:scale-[0.98]"
            >
                Keluar
            </button>
        </header>

        {{-- Section Login --}}
        <section id="login-section" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-base font-semibold text-slate-900">Masuk Operator</h2>
            <p class="mt-1 text-xs text-slate-500">Gunakan kode pegawai dan password untuk melakukan check-in.</p>

            <form id="login-form" class="mt-4 space-y-4">
                <div>
                    <label for="employee_code" class="block text-xs font-medium text-slate-700">Kode Pegawai</label>
                    <input
                        id="employee_code"
                        name="employee_code"
                        type="text"
                        required
                        autocomplete="username"
                        placeholder="OP001"
                        class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="password" class="block text-xs font-medium text-slate-700">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                    >
                </div>

                <div id="login-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"></div>

                <button
                    id="login-submit"
                    type="submit"
                    class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white shadow-xs transition hover:bg-slate-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
                >
                    Masuk
                </button>
            </form>
        </section>

        {{-- Section Check-in & Riwayat --}}
        <div id="app-section" class="hidden flex-col gap-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs text-slate-500">Login sebagai</p>
                        <p id="current-employee" class="text-sm font-semibold text-slate-900">-</p>
                    </div>
                    <div class="text-right">
                        <p id="clock-time" class="font-mono text-lg font-bold text-slate-900">--:--:--</p>
                        <p id="clock-date" class="text-[11px] text-slate-500">-</p>
                    </div>
                </div>

                <button
                    id="checkin-btn"
                    type="button"
                    class="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
                >
                    Check in
                </button>

                <p id="checkin-hint" class="mt-2.5 text-center text-[11px] text-slate-500">
                    Browser akan meminta izin lokasi GPS untuk menghitung jarak ke lokasi kerja.
                </p>

                <div id="checkin-feedback" class="mt-4 hidden rounded-xl border p-4 text-sm"></div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Riwayat Absen</h2>
                    <button
                        id="refresh-history-btn"
                        type="button"
                        class="text-xs font-medium text-emerald-700 hover:text-emerald-800"
                    >
                        Muat ulang
                    </button>
                </div>

                <div id="history-list" class="mt-3 space-y-2.5">
                    <p class="text-xs text-slate-500">Memuat riwayat...</p>
                </div>
            </section>
        </div>
    </main>

    <script>
        const TOKEN_KEY = 'attendance_api_token';
        const CODE_KEY = 'attendance_employee_code';

        const loginSection = document.getElementById('login-section');
        const appSection = document.getElementById('app-section');
        const logoutBtn = document.getElementById('logout-btn');
        const loginForm = document.getElementById('login-form');
        const loginSubmit = document.getElementById('login-submit');
        const loginError = document.getElementById('login-error');
        const currentEmployee = document.getElementById('current-employee');
        const checkinBtn = document.getElementById('checkin-btn');
        const checkinFeedback = document.getElementById('checkin-feedback');
        const historyList = document.getElementById('history-list');
        const refreshHistoryBtn = document.getElementById('refresh-history-btn');
        const clockTime = document.getElementById('clock-time');
        const clockDate = document.getElementById('clock-date');

        function getToken() {
            return localStorage.getItem(TOKEN_KEY);
        }

        function setSession(token, employeeCode) {
            localStorage.setItem(TOKEN_KEY, token);
            localStorage.setItem(CODE_KEY, employeeCode);
            renderAuthState();
            loadHistory();
        }

        function clearSession() {
            localStorage.removeItem(TOKEN_KEY);
            localStorage.removeItem(CODE_KEY);
            checkinFeedback.classList.add('hidden');
            renderAuthState();
        }

        function renderAuthState() {
            const token = getToken();
            if (token) {
                loginSection.classList.add('hidden');
                appSection.classList.remove('hidden');
                appSection.classList.add('flex');
                logoutBtn.classList.remove('hidden');
                currentEmployee.textContent = localStorage.getItem(CODE_KEY) || '-';
            } else {
                loginSection.classList.remove('hidden');
                appSection.classList.add('hidden');
                appSection.classList.remove('flex');
                logoutBtn.classList.add('hidden');
            }
        }

        function updateClock() {
            const now = new Date();
            clockTime.textContent = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            }).format(now);
            clockDate.textContent = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                weekday: 'short',
                day: '2-digit',
                month: 'short',
                year: 'numeric',
            }).format(now);
        }

        function formatJakartaDateTime(isoString) {
            const date = new Date(isoString);
            return new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            }).format(date) + ' WIB';
        }

        function statusBadge(status) {
            if (status === 'on_time') {
                return '<span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Tepat Waktu</span>';
            }
            return '<span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Terlambat</span>';
        }

        function showFeedback(type, html) {
            const styles = {
                success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
                warning: 'border-amber-200 bg-amber-50 text-amber-900',
                error: 'border-rose-200 bg-rose-50 text-rose-800',
            };
            checkinFeedback.className = `mt-4 rounded-xl border p-4 text-sm ${styles[type] || styles.error}`;
            checkinFeedback.innerHTML = html;
        }

        async function loadHistory() {
            const token = getToken();
            if (!token) return;

            historyList.innerHTML = '<p class="text-xs text-slate-500">Memuat riwayat...</p>';

            try {
                const res = await fetch('/api/attendance/me', {
                    headers: {
                        'Accept': 'application/json',
                        'Authorization': `Bearer ${token}`,
                    },
                });

                if (res.status === 401) {
                    clearSession();
                    return;
                }

                const payload = await res.json();
                const items = payload.data || [];

                if (items.length === 0) {
                    historyList.innerHTML = '<p class="rounded-xl bg-slate-50 p-3 text-center text-xs text-slate-500">Belum ada riwayat absen.</p>';
                    return;
                }

                historyList.innerHTML = items.map((item) => `
                    <article class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-900">${formatJakartaDateTime(item.check_in_at)}</p>
                            <p class="mt-0.5 truncate text-[11px] text-slate-500">
                                ${item.site || 'Work Site'} &bull; ${item.source === 'correction' || item.distance_m === null ? 'Koreksi' : `Jarak ${Number(item.distance_m).toFixed(1)} m`}
                            </p>
                        </div>
                        <div class="ml-3 shrink-0">
                            ${statusBadge(item.status)}
                        </div>
                    </article>
                `).join('');
            } catch {
                historyList.innerHTML = '<p class="text-xs text-rose-600">Gagal memuat riwayat absen.</p>';
            }
        }

        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            loginError.classList.add('hidden');
            loginSubmit.disabled = true;
            loginSubmit.textContent = 'Memproses...';

            const employee_code = document.getElementById('employee_code').value.trim();
            const password = document.getElementById('password').value;

            try {
                const res = await fetch('/api/login', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ employee_code, password }),
                });

                const data = await res.json();

                if (!res.ok) {
                    loginError.textContent = data.message || 'Login gagal. Periksa kembali kode pegawai dan password.';
                    loginError.classList.remove('hidden');
                    return;
                }

                loginForm.reset();
                setSession(data.token, employee_code);
            } catch {
                loginError.textContent = 'Tidak dapat terhubung ke server.';
                loginError.classList.remove('hidden');
            } finally {
                loginSubmit.disabled = false;
                loginSubmit.textContent = 'Masuk';
            }
        });

        logoutBtn.addEventListener('click', clearSession);
        refreshHistoryBtn.addEventListener('click', loadHistory);

        checkinBtn.addEventListener('click', () => {
            if (!navigator.geolocation) {
                showFeedback('error', '<p class="font-semibold">GPS tidak didukung</p><p class="mt-1 text-xs">Browser Anda tidak mendukung fitur geolocation.</p>');
                return;
            }

            checkinBtn.disabled = true;
            checkinBtn.textContent = 'Mengambil lokasi GPS...';

            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    checkinBtn.textContent = 'Mengirim check-in...';
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;

                    try {
                        const res = await fetch('/api/attendance/check-in', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'Authorization': `Bearer ${getToken()}`,
                            },
                            body: JSON.stringify({ lat, lng }),
                        });

                        if (res.status === 401) {
                            clearSession();
                            return;
                        }

                        const data = await res.json();

                        if (res.status === 201) {
                            const type = data.status === 'on_time' ? 'success' : 'warning';
                            showFeedback(type, `
                                <div class="flex items-center justify-between gap-2">
                                    <p class="font-semibold">Check-in berhasil</p>
                                    ${statusBadge(data.status)}
                                </div>
                                <dl class="mt-2.5 grid grid-cols-2 gap-2 text-xs">
                                    <div>
                                        <dt class="text-slate-500">Jarak ke site</dt>
                                        <dd class="font-semibold">${Number(data.distance_m).toFixed(1)} m</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Waktu server</dt>
                                        <dd class="font-semibold">${formatJakartaDateTime(data.check_in_at)}</dd>
                                    </div>
                                </dl>
                            `);
                            await loadHistory();
                        } else if (res.status === 409) {
                            showFeedback('warning', `<p class="font-semibold">Sudah Check-in</p><p class="mt-1 text-xs">${data.message || 'Anda sudah check-in hari ini.'}</p>`);
                        } else {
                            const extra = data.distance_m !== undefined
                                ? `<p class="mt-1 text-xs">Jarak Anda: <strong>${Number(data.distance_m).toFixed(1)} m</strong> (batas maksimal ${data.radius_m} m).</p>`
                                : '';
                            showFeedback('error', `<p class="font-semibold">Check-in ditolak</p><p class="mt-1 text-xs">${data.message || 'Input tidak valid.'}</p>${extra}`);
                        }
                    } catch {
                        showFeedback('error', '<p class="font-semibold">Gagal mengirim</p><p class="mt-1 text-xs">Terjadi kesalahan koneksi ke server.</p>');
                    } finally {
                        checkinBtn.disabled = false;
                        checkinBtn.textContent = 'Check in';
                    }
                },
                (err) => {
                    const messages = {
                        1: 'Izin lokasi ditolak. Aktifkan izin GPS pada browser Anda.',
                        2: 'Informasi lokasi tidak tersedia saat ini.',
                        3: 'Waktu pengambilan lokasi habis. Coba lagi.',
                    };
                    showFeedback('error', `<p class="font-semibold">Gagal mengambil GPS</p><p class="mt-1 text-xs">${messages[err.code] || err.message}</p>`);
                    checkinBtn.disabled = false;
                    checkinBtn.textContent = 'Check in';
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0,
                }
            );
        });

        updateClock();
        setInterval(updateClock, 1000);
        renderAuthState();
        if (getToken()) {
            loadHistory();
        }
    </script>
</body>
</html>
