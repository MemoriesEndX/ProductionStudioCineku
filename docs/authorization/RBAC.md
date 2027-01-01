# Role-Based Access Control (RBAC)

CineKU menggunakan tabel `roles` (per workspace) dan `permissions` (katalog global 27 izin) yang sudah disediakan di Fase 2. Template peran global (`is_template = true`) tidak pernah diberikan langsung kepada anggota workspace; saat workspace dibuat, `RoleTemplateSeeder::provision()` menyalin 11 peran beserta relasi `role_permissions` ke ruang lingkup `workspace_id`.

```mermaid
flowchart TD
    R["Request /api/v1/workspaces/{workspace}/..."] --> MW["ResolveWorkspace Middleware"]
    MW --> W["Cek Workspace UUID & status = active"]
    W --> M["TenantContext::bind(): Cek membership status = active"]
    M --> G["Gate::authorize('perform', [workspace, 'workspace.view'])"]
    G --> P["WorkspacePolicy -> TenantContext::permissions()"]
    P --> C{"Cache Redis\nstudio:perms:{w}:{u}"}
    C -- Hit --> E["Evaluasi daftar izin efektif"]
    C -- Miss --> DB["Query roles + permissions (tolak role owner jika bukan owner_id)"]
    DB --> C
```

## Dukungan Multi-Peran & Cache Redis

- Seorang `WorkspaceMember` dapat memiliki 1 hingga 11 peran (`workspace_member_roles`).
- Izin efektif adalah gabungan unik (`unique`) dari seluruh izin peran anggota tersebut di workspace terkait.
- Hasil izin efektif di-cache di Redis dengan kunci `studio:perms:{workspace_id}:{user_id}` (TTL 300 detik) dan **langsung dihapus (`TenantContext::forget()`)** baik seketika maupun melalui `DB::afterCommit()` setelah transaksi selesai saat perubahan peran, suspensi/reaktivasi anggota, penghapusan anggota, keluar workspace, atau transfer kepemilikan.
