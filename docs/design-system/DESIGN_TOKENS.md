# Design Tokens

Seluruh token didefinisikan sebagai CSS custom properties di `apps/web/src/styles/tokens.css` dan dipetakan ke utilitas Tailwind CSS v4 melalui `@theme inline` di `apps/web/src/assets/main.css`:

- **Permukaan**: `--bg`, `--surface`, `--surface-elevated`, `--sidebar`, `--overlay`.
- **Teks & Border**: `--fg`, `--fg-muted`, `--border`, `--input`, `--ring`.
- **Brand & Semantik**: `--primary`, `--primary-hover`, `--primary-fg`, `--primary-subtle`, `--secondary`, `--accent`, `--success`, `--warning`, `--destructive`, `--info`.
- **Tipografi & Bentuk**: `--font-sans`, `--font-mono`, `--radius-sm` (`6px`), `--radius-md` (`8px`), `--radius-lg` (`12px`).
- **Elevasi & Lapisan**: `--shadow-sm/md/lg`, `--z-topbar` (`20`), `--z-sidebar` (`30`), `--z-dropdown` (`40`), `--z-modal` (`50`), `--z-toast` (`60`).
- **Gerakan**: `--duration-fast` (`150ms`), `--duration-normal` (`200ms`), serta `@media (prefers-reduced-motion: reduce)`.
