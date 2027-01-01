# Localization

- `vue-i18n` v11 (`legacy: false`) dengan bahasa default `id-ID` dan fallback `en-US`.
- Berkas terjemahan berada di `apps/web/src/locales/id-ID.json` dan `apps/web/src/locales/en-US.json`.
- Preferensi bahasa antarmuka lokal disimpan pada `localStorage` (`cineku:locale`), terpisah dari pengaturan profil yang disimpan di server (`PATCH /api/v1/profile`).
- Pemformatan tanggal, waktu, angka, dan mata uang menggunakan `Intl.DateTimeFormat` dan `Intl.NumberFormat` di `apps/web/src/utils/format.ts` dengan menghormati zona waktu dan mata uang workspace.
