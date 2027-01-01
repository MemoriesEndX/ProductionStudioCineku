# Manajemen Workspace

Workspace adalah batas isolasi tenant utama di CineKU Production Studio. Pembuatan workspace dijalankan secara transaksional melalui `App\Services\WorkspaceProvisioning::create()`.

```mermaid
flowchart TD
    S["POST /api/v1/workspaces"] --> T["DB::transaction()"]
    T --> W["Buat Workspace (trigger PG otomatis buat owner member)"]
    W --> ST["Buat WorkspaceSetting (week_start, allow_invitations)"]
    ST --> R["RoleTemplateSeeder::provision(): Salin 11 peran & izin"]
    R --> A["Berikan peran owner ke membership pemilik"]
    A --> D["Buat 12 departemen & posisi kru bawaan"]
    D --> AU["Catat audit_logs & activity_logs (workspace.created)"]
    AU --> OK["201 Created + simpan session workspace"]
```

## Ketentuan

- Trigger PostgreSQL pada tabel `workspaces` otomatis membuat baris `workspace_members` aktif untuk `owner_id`, sehingga `WorkspaceProvisioning` tidak menduplikasi pembuatan anggota pemilik.
- Jika salah satu langkah gagal, seluruh transaksi di-rollback.
- Penghapusan workspace permanen belum diimplementasikan di Fase 3.
