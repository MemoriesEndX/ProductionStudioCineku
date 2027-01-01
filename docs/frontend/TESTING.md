# Testing

- **Vitest** (`npm test`): 9 file tes, 26 tes lulus (mencakup `useTheme`, `navigation`, `format`, `usePermissions`, `guard`, `api`, `auth`, `status`, `workspace`).
- **Playwright E2E** (`status.spec.ts`, `auth.spec.ts`, `phase4-shell.spec.ts`): 7/7 tes lulus melalui Nginx gateway dan container API + Mailpit terisolasi (`scripts/auth-browser.sh`), termasuk verifikasi tema, bahasa, command palette, sidebar collapse, mobile drawer, dan visual QA 16 screenshot.
- **Static Checks**: `eslint .` dan `vue-tsc --noEmit` lulus tanpa error.
