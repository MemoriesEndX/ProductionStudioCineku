# Threat Model — Fase 3

| Ancaman | Mitigasi Implementasi |
| --- | --- |
| **Broken Access Control / IDOR** | `ResolveWorkspace` + `TenantContext::bind()` memverifikasi UUID, status `active`, dan keanggotaan aktif. Resource bersarang di-query melalui relasi `$workspace->...` sehingga ID milik tenant lain mengembalikan `404`. |
| **Privilege Escalation** | `TenantContext::canDelegate()` mencegah non-owner menetapkan `owner`/`administrator` atau izin di luar izin efektifnya. `WorkspaceProvisioning` dan `AccountController` mencegah mass assignment `owner_id`, `status`, dan `session_version`. |
| **CSRF & Cross-Origin Writes** | Sanctum stateful SPA + `X-XSRF-TOKEN` + middleware `BrowserOrigin` yang menolak `Origin`/`Referer` asing pada request write. |
| **Session Fixation & Hijacking** | Cookie `HttpOnly`, `SameSite=Lax`, `Secure` di HTTPS, penyimpanan Redis, `session()->regenerate()` saat login, dan `session_version` check di `Eligible` saat reset/ganti sandi. |
| **Brute Force & Enumeration** | Rate limiter `throttle:identity` (IP + hash email ternormalisasi) dan `throttle:mail`; pesan error login dan forgot-password bersifat generik. |
| **Token Replay & Race Condition** | Token undangan disimpan sebagai hash SHA-256 dan diterima dalam `DB::transaction()` + `lockForUpdate()`. Transfer kepemilikan memakai `lockForUpdate()`. |
| **Stale Authorization Cache** | Cache izin Redis `studio:perms:{workspace}:{user}` langsung di-invalidate via `TenantContext::forget()` pada setiap mutasi peran, status anggota, penghapusan anggota, atau transfer kepemilikan. |

## Batasan Pertahanan Mendalam (Defense-in-Depth)

- PostgreSQL Row-Level Security (RLS) belum diaktifkan di Fase 3; isolasi tenant ditegakkan pada lapisan aplikasi Laravel dan constraint FK komposit PostgreSQL (`(workspace_id, id)`).
- Event `audit_logs` dan `account_events` dicatat oleh aplikasi dan belum memakai mekanisme append-only/WORM database terpisah.
