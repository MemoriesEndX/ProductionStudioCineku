# Component Library

Seluruh komponen UI berada di `apps/web/src/components/ui/` dan `apps/web/src/components/common/`.

- **Core Controls**: `Button`, `Input`, `PasswordInput` (toggle visibilitas sandi), `Textarea`, `Label`, `Select`, `Switch` (`reka-ui`).
- **Data Display**: `Card` (+ `CardHeader`, `CardTitle`, `CardDescription`, `CardContent`, `CardFooter`), `Badge`, `StatusBadge`, `RoleBadge`, `Avatar` (berbasis inisial), `Table`, `Separator`, `Tooltip` (`reka-ui`).
- **Feedback**: `Alert`, `ToastContainer` + `useToast`, `Skeleton`, `Spinner`, `EmptyState`, `ErrorState`, `LoadingState`, `Dialog` (`reka-ui` focus trap + Escape), `ConfirmActionDialog`.
- **Navigation & Shell**: `DropdownMenu` (`reka-ui`), `WorkspaceSwitcher`, `UserMenu`, `CommandPalette` (`Ctrl+K` / `Cmd+K`), `ThemeSwitcher`, `LanguageSwitcher`, `PermissionGate`.

Showcase interaktif khusus development tersedia pada rute `/dev/design-system` (dinonaktifkan pada build produksi melalui `import.meta.env.DEV`).
