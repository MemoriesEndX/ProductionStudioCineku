# Production Phases

Tabel: `production_phases`

- Setiap proyek baru menginisialisasi 6 fase standar (`development`, `pre_production`, `production`, `post_production`, `distribution`, `completed`) secara transaksional.
- Fase kustom (`phase_type = 'custom'`) dapat ditambahkan dengan `code = 'custom-<uuid>'`, divalidasi rentang tanggal (`end_date >= start_date`, `actual_end_date >= actual_start_date`), dan hanya dapat dihapus jika tidak memiliki milestone.
- Pengurutan ulang (`PUT /phases/reorder`) mengunci seluruh baris fase proyek dalam satu transaksi (`ORDER BY id FOR UPDATE`) untuk menjaga konsistensi urutan saat terjadi permintaan konkuren.
