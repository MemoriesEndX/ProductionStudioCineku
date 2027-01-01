# Policies dan Gates

Otorisasi backend menggunakan `App\Policies\WorkspacePolicy` yang didaftarkan melalui konvensi Laravel untuk model `App\Models\Workspace`.

## Metode Policy

- `WorkspacePolicy::perform(User $user, Workspace $w, string $permission): bool`
  - Memastikan `$this->context->workspace->is($w)` (konsistensi dengan workspace yang diikat oleh middleware `ResolveWorkspace`).
  - Memastikan `$this->context->member->user_id === $user->id`.
  - Memeriksa apakah `$permission` ada dalam daftar izin efektif `TenantContext::permissions($member)`.
- `WorkspacePolicy::transfer(User $user, Workspace $w): bool`
  - Memastikan `perform($user, $w, 'workspace.roles.manage')` bernilai `true` **dan** `$w->owner_id === $user->id`.

## Penegakan di Controller

Setiap endpoint workspace memanggil `Gate::authorize('perform', [$this->c->workspace, '...'])` atau `Gate::authorize('transfer', $w)`. Pemeriksaan izin di frontend (`usePermissions()`) hanya untuk kenyamanan UX dan tidak pernah dipercaya sebagai kontrol keamanan.
