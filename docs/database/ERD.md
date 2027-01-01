# ERD fisik CineKU

Snapshot PostgreSQL pada commit 39b20fd, 1 Januari 2027. Hanya struktur Fase 1 yang tersedia. Belum ada spesifikasi Fase 2 untuk dibandingkan.

Semua tabel berada di cineku_studio.public. cineku_engine kosong. Tidak ada foreign key. Garis relasi sengaja tidak ditampilkan. sessions.user_id memiliki indeks saja. Sanctum menggunakan pasangan tokenable_type dan tokenable_id untuk relasi polimorfik.

```mermaid
erDiagram
    cache {
        integer expiration
        character_varying key PK
        text value
    }
    cache_locks {
        integer expiration
        character_varying key PK
        character_varying owner
    }
    failed_jobs {
        text connection
        text exception
        timestamp failed_at
        bigint id PK
        text payload
        text queue
        character_varying uuid UK
    }
    job_batches {
        integer cancelled_at
        integer created_at
        text failed_job_ids
        integer failed_jobs
        integer finished_at
        character_varying id PK
        character_varying name
        text options
        integer pending_jobs
        integer total_jobs
    }
    jobs {
        smallint attempts
        integer available_at
        integer created_at
        bigint id PK
        text payload
        character_varying queue
        integer reserved_at
    }
    migrations {
        integer batch
        integer id PK
        character_varying migration
    }
    password_reset_tokens {
        timestamp created_at
        character_varying email PK
        character_varying token
    }
    personal_access_tokens {
        text abilities
        timestamp created_at
        timestamp expires_at
        bigint id PK
        timestamp last_used_at
        text name
        bigint tokenable_id
        character_varying tokenable_type
        character_varying token UK
        timestamp updated_at
    }
    sessions {
        character_varying id PK
        character_varying ip_address
        integer last_activity
        text payload
        text user_agent
        bigint user_id
    }
    users {
        timestamp created_at
        timestamp email_verified_at
        character_varying email UK
        bigint id PK
        character_varying name
        character_varying password
        character_varying remember_token
        timestamp updated_at
    }
```
