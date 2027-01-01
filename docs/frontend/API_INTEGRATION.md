# API Integration

Semua panggilan HTTP melewati `apps/web/src/services/api.ts` dengan base URL relatif `/api/v1` melalui gateway Nginx:

- `csrf()`: Memanggil `/sanctum/csrf-cookie` sebelum mutasi autentikasi/reset.
- Interceptor respons: Menangkap `401` dan `419` (kecuali `/auth/me`) dan memancarkan event `session-expired` untuk membersihkan state auth & mengarahkan ke `/login`.
- `extractFieldErrors(error)`: Memetakan error validasi Laravel `422` (`errors` map) ke field formulir.
- `problem(error, locale)`: Mengembalikan pesan kesalahan terstruktur dan terlokalisasi (`id-ID` / `en-US`) untuk status `401`, `403`, `404`, `409`, `419`, `422`, `429`, dan `5xx`.
