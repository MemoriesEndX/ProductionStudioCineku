# Undangan Workspace

Alur undangan dikelola oleh `App\Http\Controllers\InvitationController` dengan token acak 64 karakter yang hanya disimpan sebagai hash SHA-256 (`token_hash`).

```mermaid
sequenceDiagram
    participant A as Pemilik / Admin
    participant L as Laravel API
    participant P as PostgreSQL
    participant M as Mailpit / SMTP
    participant U as Penerima (Verified)

    A->>L: POST /workspaces/{w}/invitations (email, role_id)
    L->>L: Cek workspace.members.manage, workspace.roles.manage & canDelegate(role)
    L->>P: Simpan token_hash, role_id, expires_at
    L->>M: Kirim StudioInvitation (#token=...)
    U->>L: POST /api/v1/invitations/accept {token}
    L->>P: DB::transaction() + lockForUpdate() pada workspace & invitation
    L->>L: Validasi email cocok, belum kedaluwarsa, pengundang masih aktif & berwenang
    L->>P: Buat/aktifkan WorkspaceMember + peran + status=accepted
    L-->>U: 200 OK {data: {id: workspace_id}}
```

## Perlindungan Keamanan

- Token mentah tidak pernah disimpan di database, tidak dicatat di log audit, dan tidak dikembalikan pada respons API.
- Penerimaan bersifat sekali pakai (`status = 'accepted'`), terikat pada email pengguna yang terverifikasi, dan dilindungi `lockForUpdate()` terhadap penerimaan paralel (race condition).
- Pengiriman ulang (`resend`) merotasi token sehingga tautan lama otomatis tidak berlaku.
