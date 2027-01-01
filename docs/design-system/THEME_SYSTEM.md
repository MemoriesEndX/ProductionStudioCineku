# Theme System

- Mendukung tiga mode: `dark` (default awal), `light`, dan `system` (mengikuti `prefers-color-scheme`).
- Diimplementasikan melalui `useTheme.ts` dan skrip inline anti-FOIT pada `apps/web/index.html`.
- Preferensi disimpan secara lokal di `localStorage` (`cineku:theme`), tanpa menyimpan data sensitif atau token autentikasi.
- Tersedia pengalih cepat di topbar dan pengaturan lengkap di `/settings/appearance`.
