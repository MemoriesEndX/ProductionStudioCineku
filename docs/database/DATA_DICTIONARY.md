# Kamus data CineKU

Snapshot PostgreSQL pada commit 39b20fd, 1 Januari 2027. Hanya struktur Fase 1 yang tersedia. Belum ada spesifikasi Fase 2 untuk dibandingkan.

Tipe, nullability dan default diambil dari katalog PostgreSQL. Wajib berarti NOT NULL. PK dan UK menandai primary key dan unique constraint.

| Tabel | Kolom | Tipe | Nilai | Default | Kunci |
|---|---|---|---|---|---|
| cache | expiration | integer | wajib | — |  |
| cache | key | character varying(255) | wajib | — | PK |
| cache | value | text | wajib | — |  |
| cache_locks | expiration | integer | wajib | — |  |
| cache_locks | key | character varying(255) | wajib | — | PK |
| cache_locks | owner | character varying(255) | wajib | — |  |
| failed_jobs | connection | text | wajib | — |  |
| failed_jobs | exception | text | wajib | — |  |
| failed_jobs | failed_at | timestamp(0) without time zone | wajib | CURRENT_TIMESTAMP |  |
| failed_jobs | id | bigint | wajib | nextval('failed_jobs_id_seq'::regclass) | PK |
| failed_jobs | payload | text | wajib | — |  |
| failed_jobs | queue | text | wajib | — |  |
| failed_jobs | uuid | character varying(255) | wajib | — | UK |
| job_batches | cancelled_at | integer | opsional | — |  |
| job_batches | created_at | integer | wajib | — |  |
| job_batches | failed_job_ids | text | wajib | — |  |
| job_batches | failed_jobs | integer | wajib | — |  |
| job_batches | finished_at | integer | opsional | — |  |
| job_batches | id | character varying(255) | wajib | — | PK |
| job_batches | name | character varying(255) | wajib | — |  |
| job_batches | options | text | opsional | — |  |
| job_batches | pending_jobs | integer | wajib | — |  |
| job_batches | total_jobs | integer | wajib | — |  |
| jobs | attempts | smallint | wajib | — |  |
| jobs | available_at | integer | wajib | — |  |
| jobs | created_at | integer | wajib | — |  |
| jobs | id | bigint | wajib | nextval('jobs_id_seq'::regclass) | PK |
| jobs | payload | text | wajib | — |  |
| jobs | queue | character varying(255) | wajib | — |  |
| jobs | reserved_at | integer | opsional | — |  |
| migrations | batch | integer | wajib | — |  |
| migrations | id | integer | wajib | nextval('migrations_id_seq'::regclass) | PK |
| migrations | migration | character varying(255) | wajib | — |  |
| password_reset_tokens | created_at | timestamp(0) without time zone | opsional | — |  |
| password_reset_tokens | email | character varying(255) | wajib | — | PK |
| password_reset_tokens | token | character varying(255) | wajib | — |  |
| personal_access_tokens | abilities | text | opsional | — |  |
| personal_access_tokens | created_at | timestamp(0) without time zone | opsional | — |  |
| personal_access_tokens | expires_at | timestamp(0) without time zone | opsional | — |  |
| personal_access_tokens | id | bigint | wajib | nextval('personal_access_tokens_id_seq'::regclass) | PK |
| personal_access_tokens | last_used_at | timestamp(0) without time zone | opsional | — |  |
| personal_access_tokens | name | text | wajib | — |  |
| personal_access_tokens | tokenable_id | bigint | wajib | — |  |
| personal_access_tokens | tokenable_type | character varying(255) | wajib | — |  |
| personal_access_tokens | token | character varying(64) | wajib | — | UK |
| personal_access_tokens | updated_at | timestamp(0) without time zone | opsional | — |  |
| sessions | id | character varying(255) | wajib | — | PK |
| sessions | ip_address | character varying(45) | opsional | — |  |
| sessions | last_activity | integer | wajib | — |  |
| sessions | payload | text | wajib | — |  |
| sessions | user_agent | text | opsional | — |  |
| sessions | user_id | bigint | opsional | — |  |
| users | created_at | timestamp(0) without time zone | opsional | — |  |
| users | email_verified_at | timestamp(0) without time zone | opsional | — |  |
| users | email | character varying(255) | wajib | — | UK |
| users | id | bigint | wajib | nextval('users_id_seq'::regclass) | PK |
| users | name | character varying(255) | wajib | — |  |
| users | password | character varying(255) | wajib | — |  |
| users | remember_token | character varying(100) | opsional | — |  |
| users | updated_at | timestamp(0) without time zone | opsional | — |  |

## Indeks aktif

```sql
CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);
CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);
CREATE UNIQUE INDEX cache_locks_pkey ON public.cache_locks USING btree (key);
CREATE UNIQUE INDEX cache_pkey ON public.cache USING btree (key);
CREATE UNIQUE INDEX failed_jobs_pkey ON public.failed_jobs USING btree (id);
CREATE UNIQUE INDEX failed_jobs_uuid_unique ON public.failed_jobs USING btree (uuid);
CREATE UNIQUE INDEX job_batches_pkey ON public.job_batches USING btree (id);
CREATE UNIQUE INDEX jobs_pkey ON public.jobs USING btree (id);
CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);
CREATE UNIQUE INDEX migrations_pkey ON public.migrations USING btree (id);
CREATE UNIQUE INDEX password_reset_tokens_pkey ON public.password_reset_tokens USING btree (email);
CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);
CREATE UNIQUE INDEX personal_access_tokens_pkey ON public.personal_access_tokens USING btree (id);
CREATE UNIQUE INDEX personal_access_tokens_token_unique ON public.personal_access_tokens USING btree (token);
CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);
CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);
CREATE UNIQUE INDEX sessions_pkey ON public.sessions USING btree (id);
CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);
CREATE UNIQUE INDEX users_email_unique ON public.users USING btree (email);
CREATE UNIQUE INDEX users_pkey ON public.users USING btree (id);
```
