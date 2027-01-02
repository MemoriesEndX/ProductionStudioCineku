package migrations

import (
	"context"
	"errors"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/database"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgconn"
	"os"
	"strings"
	"testing"
)

func isolated(t *testing.T) pgx.Tx {
	t.Helper()
	if os.Getenv("PGHOST") == "" {
		t.Skip("requires postgres")
	}
	ctx := t.Context()
	pool, err := database.Open(ctx)
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(pool.Close)
	tx, err := pool.Begin(ctx)
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { _ = tx.Rollback(context.Background()) })
	if _, err = tx.Exec(ctx, "CREATE SCHEMA engine_test; SET LOCAL search_path=engine_test"); err != nil {
		t.Fatal(err)
	}
	if err = migrate(ctx, tx, 1); err != nil {
		t.Fatal(err)
	}
	return tx
}
func TestReapply(t *testing.T) {
	if !strings.HasPrefix(os.Getenv("PGHOST"), "cineku_verify_") {
		t.Skip("rollback only in scripts/verify-database.sh")
	}
	tx := isolated(t)
	expected := map[int]int{0: 1, 1: 3, 2: 11}
	for _, v := range []int{2, 1, 0, 2} {
		if err := migrate(t.Context(), tx, v); err != nil {
			t.Fatal(v, err)
		}
		var count int
		if err := tx.QueryRow(t.Context(), "select count(*) from information_schema.tables where table_schema='engine_test'").Scan(&count); err != nil || count != expected[v] {
			t.Fatal("version", v, "got", count, "want", expected[v], err)
		}
	}
}
func TestIdempotency(t *testing.T) {
	tx := isolated(t)
	for _, n := range []int64{1, 0} {
		res, err := tx.Exec(t.Context(), "INSERT INTO processed_events(event_id,event_type,schema_version) VALUES ('00000000-0000-4000-8000-000000000001','project.created',1) ON CONFLICT(event_id) DO NOTHING")
		if err != nil || res.RowsAffected() != n {
			t.Fatal(res, err)
		}
	}
}
func TestJobs(t *testing.T) {
	tx := isolated(t)
	for _, values := range []string{"'pending',0", "'invalid',0", "'running',0", "'pending',-1"} {
		sub, err := tx.Begin(t.Context())
		if err != nil {
			t.Fatal(err)
		}
		_, err = sub.Exec(t.Context(), "INSERT INTO processing_jobs(job_type,workspace_id,status,attempt_count) VALUES ('test',gen_random_uuid(),"+values+")")
		var e *pgconn.PgError
		if values == "'pending',0" {
			if err != nil {
				t.Fatal(err)
			}
		} else if !errors.As(err, &e) || e.Code != "23514" {
			t.Fatal(err)
		}
		if err = sub.Rollback(t.Context()); err != nil {
			t.Fatal(err)
		}
	}
}
