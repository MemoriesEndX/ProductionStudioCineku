# Performance

- Route-level code splitting menggunakan dynamic `import()` pada `router/index.ts`.
- `/dev/design-system` dikecualikan dari bundle produksi melalui `import.meta.env.DEV`.
- Ukuran bundle produksi (`vite build`):
  - `dist/index.html`: `1.06 kB` (gzip `0.55 kB`)
  - `dist/assets/index-*.css`: `46.90 kB` (gzip `8.88 kB`)
  - `dist/assets/index-*.js`: `452.25 kB` (gzip `152.86 kB`)
  - Chunk halaman lazy-loaded berkisar `1.50 kB` – `8.49 kB` per rute.
- Tidak menambahkan pustaka animasi berat atau chart tambahan pada Fase 4.
