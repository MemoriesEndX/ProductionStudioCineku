# Referensi API Kru & Departemen (35 Route)

Dokumentasi lengkap tersedia pada [studio.yaml](../../packages/contracts/openapi/studio.yaml).

- **Direktori Kru (`8` route)**: `GET/POST /crew`, `GET /crew/summary`, `GET /crew/candidates`, `GET/PATCH /crew/{crew}`, `POST /crew/{crew}/archive|restore`.
- **Ketersediaan & Benturan (`5` route)**: `GET/POST /crew/{crew}/availability`, `PATCH/DELETE /crew/{crew}/availability/{availability}`, `GET /crew/{crew}/assignment-conflicts`.
- **Referensi Tarif (`3` route)**: `GET/POST /crew/{crew}/rates`, `PATCH /crew/{crew}/rates/{rate}`.
- **Departemen (`5` route)**: `GET/POST /departments`, `PATCH /departments/{department}`, `POST /departments/{department}/archive|restore`.
- **Posisi Produksi (`5` route)**: `GET/POST /crew-positions`, `PATCH /crew-positions/{position}`, `POST /crew-positions/{position}/archive|restore`.
- **Penugasan Proyek (`6` route)**: `GET/POST /projects/{project}/crew`, `GET/PATCH /projects/{project}/crew/{assignment}`, `POST .../transition|cancel`.
- **Metadata Kontrak (`3` route)**: `GET/POST /projects/{project}/crew/{assignment}/contracts`, `PATCH .../contracts/{contract}`.
