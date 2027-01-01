# Arsitektur pengembangan

```mermaid
flowchart LR
  Browser -->|localhost 8080| Nginx
  Nginx -->|SPA dan HMR| Vue
  Nginx -->|REST dan Sanctum| Laravel
  Nginx -->|WebSocket| Reverb
  Laravel --> Studio[(cineku_studio)]
  Laravel --> Redis
  Queue --> Redis
  Scheduler --> Laravel
  Engine[Go API] --> DB[(cineku_engine)]
  Laravel -. rencana internal .-> Engine
  Laravel -. opsional .-> MinIO
  Worker[Go worker] -. rencana .-> RabbitMQ
```

Satu jaringan bridge Compose menghubungkan layanan. Hanya gateway memiliki port host. PostgreSQL menjalankan dua database pada satu instance untuk mengurangi beban lokal. Redis wajib untuk sesi, cache, antrean dan health. Garis putus-putus menandai jalur opsional atau rencana. Server Vite dan artisan serve khusus pengembangan.
