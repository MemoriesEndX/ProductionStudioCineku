package database

import (
	"context"
	"os"
	"testing"
	"time"
)

func TestPostgres(t *testing.T) {
	if os.Getenv("PGHOST") == "" {
		t.Skip("set PGHOST for integration tests")
	}
	ctx, cancel := context.WithTimeout(t.Context(), 5*time.Second)
	defer cancel()
	pool, err := Open(ctx)
	if err != nil {
		t.Fatal(err)
	}
	defer pool.Close()
	var ok bool
	err = pool.QueryRow(ctx, `SELECT current_database()='cineku_engine'
		AND current_user='cineku_engine_app' AND current_setting('TimeZone')='UTC'
		AND pg_get_userbyid(datdba)=current_user
		AND NOT (rolsuper OR rolcreatedb OR rolcreaterole)
		AND NOT has_database_privilege(current_user, 'cineku_studio', 'CONNECT')
		FROM pg_database JOIN pg_roles ON rolname=current_user
		WHERE datname=current_database()`).Scan(&ok)
	if err != nil || !ok {
		t.Fatalf("engine identity check: %v, %v", ok, err)
	}
}
