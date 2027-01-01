# Project Lifecycle & Operational Status

CineKU memisahkan **Status Operasional** (`projects.status`) dari **Tahap Siklus Produksi** (`projects.lifecycle_stage`):

- **Tahap Siklus Produksi (`PhaseCode`)**: `development`, `pre_production`, `production`, `post_production`, `distribution`, `completed`.
- **Status Operasional (`ProjectStatus`)**: `draft`, `active`, `on_hold`, `completed`, `cancelled`, `archived`.

Pembuatan proyek secara transaksional menginisialisasi 6 baris `production_phases` standar. Status `completed` pada proyek tidak diturunkan secara otomatis hanya karena seluruh milestone selesai; perubahan status operasional harus dilakukan secara eksplisit melalui endpoint `/transition` (atau `/archive` dan `/restore`).
