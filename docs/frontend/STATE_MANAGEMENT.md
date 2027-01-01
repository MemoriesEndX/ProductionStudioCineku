# State Management

Pinia digunakan hanya untuk state global yang benar-benar dibutuhkan:

- `useAuth` (`stores/auth.ts`): `user`, `ready`, `restore()`, `signIn()`, `logout()`, `clear()`. Tidak menyimpan token autentikasi di `localStorage` (menggunakan cookie sesi Sanctum HttpOnly).
- `useWorkspace` (`stores/workspace.ts`): `current`, `list`, `loadingList`, `load()`, `select(id)`, `clear()`. Menggunakan counter `generation` untuk mencegah race condition / respons usang menimpa workspace aktif saat berpindah cepat.
- `useStatus` (`stores/status.ts`): Status kesehatan API (`/health`, `/version`).
- Preferensi non-sensitif di `localStorage`: tema (`cineku:theme`), bahasa (`cineku:locale`), dan status ciut sidebar (`cineku:sidebar-collapsed`).
