# Typography

- **Font Utama (`--font-sans`)**: `Inter` dengan fallback sistem (`-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif`) — tanpa permintaan font eksternal wajib agar build dan runtime tetap cepat dan mandiri.
- **Font Monospace (`--font-mono`)**: `JetBrains Mono` dengan fallback `ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace` untuk slug, versi aplikasi, mata uang/locale, dan pintasan keyboard (`Ctrl K`).
- **Hierarki**: Judul halaman `text-2xl sm:text-3xl font-semibold tracking-tight`, judul bagian `text-base font-semibold`, label form `text-sm font-medium`, eyebrow `text-xs font-mono uppercase tracking-wider`.
