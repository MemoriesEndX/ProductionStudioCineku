# UI Guidelines

1. Gunakan token semantik Tailwind (`bg-surface`, `text-foreground`, `text-muted-foreground`, `border-border`, `bg-primary`) — hindari warna hex hardcoded di komponen Vue.
2. Selalu sediakan state `loading`, `empty`, dan `error` untuk setiap halaman yang memuat data API.
3. Jangan menampilkan metrik atau grafik fiktif yang tidak didukung oleh API backend.
4. Lindungi aksi destruktif atau sensitif dengan `ConfirmActionDialog`.
5. Pastikan seluruh label, tombol ikon, dan dialog memiliki atribut aksesibilitas yang sesuai.
