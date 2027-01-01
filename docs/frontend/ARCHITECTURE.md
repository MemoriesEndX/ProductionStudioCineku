# Frontend Architecture

`apps/web/src` menggunakan Vue 3 Composition API (`<script setup lang="ts">`) dengan strict TypeScript dan pemisahan tanggung jawab berikut:

- `styles/` & `assets/`: Semantic CSS custom properties (`tokens.css`) dan integrasi Tailwind CSS v4 (`main.css`).
- `components/brand/`: Wordmark dan ikon orisinal `CinekuLogo.vue`.
- `components/ui/`: Primitif UI berbasis `reka-ui` dan `class-variance-authority` (`Button`, `Input`, `PasswordInput`, `Textarea`, `Label`, `Select`, `Switch`, `Badge`, `Card*`, `Avatar`, `Separator`, `Skeleton`, `Spinner`, `Alert`, `Dialog`, `DropdownMenu`, `Tooltip`, `Table`, `ToastContainer`).
- `components/common/`: Komponen aplikasi (`PageContainer`, `PageHeader`, `SectionHeader`, `FormField`, `EmptyState`, `ErrorState`, `LoadingState`, `ConfirmActionDialog`, `PermissionGate`, `StatusBadge`, `RoleBadge`, `ThemeSwitcher`, `LanguageSwitcher`, `StatusRow`).
- `components/navigation/`: `WorkspaceSwitcher`, `UserMenu`, `CommandPalette`.
- `config/`: Registri navigasi terpusat (`navigation.ts`) dengan filter izin dan penandaan modul terencana.
- `layouts/`: `AppShellLayout` (shell terautentikasi), `AuthLayout` (halaman autentikasi), `StudioLayout` (halaman publik `/status`, `404`, `/dev/design-system`).
- `pages/`: Halaman fitur lazy-loaded (`auth/`, `workspace/`, `settings/`, `errors/`, `dev/`, `StatusPage`, `NotFound`).
- `composables/`: `useTheme`, `usePermissions`, `useToast`.
- `stores/`: `auth`, `workspace`, `status`.
- `services/`: `api.ts` (Axios client, CSRF, interceptor 401/419, `extractFieldErrors`, `problem`).
- `utils/`: `cn.ts`, `format.ts` (`Intl` date/time/currency/number/initials).
