// Package migrations owns the isolated engine schema.
package migrations

import (
	"context"
	_ "embed"
	"errors"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

//go:embed 001_processing.up.sql
var up001 string

//go:embed 001_processing.down.sql
var down001 string

//go:embed 002_phase14_engine.up.sql
var up002 string

//go:embed 002_phase14_engine.down.sql
var down002 string

const LatestVersion = 2

func Apply(ctx context.Context, pool *pgxpool.Pool) error {
	return pgx.BeginFunc(ctx, pool, func(tx pgx.Tx) error { return migrate(ctx, tx, LatestVersion) })
}

func ApplyTo(ctx context.Context, pool *pgxpool.Pool, target int) error {
	return pgx.BeginFunc(ctx, pool, func(tx pgx.Tx) error { return migrate(ctx, tx, target) })
}

func migrate(ctx context.Context, tx pgx.Tx, target int) error {
	var valid bool
	if err := tx.QueryRow(ctx, "SELECT current_database()='cineku_engine' AND current_user='cineku_engine_app'").Scan(&valid); err != nil {
		return err
	}
	if !valid {
		return errors.New("unexpected engine identity")
	}
	if _, err := tx.Exec(ctx, "SELECT pg_advisory_xact_lock(702001)"); err != nil {
		return err
	}
	if _, err := tx.Exec(ctx, "CREATE TABLE IF NOT EXISTS schema_versions(version integer PRIMARY KEY CHECK(version>0), applied_at timestamptz NOT NULL DEFAULT now())"); err != nil {
		return err
	}
	var version int
	if err := tx.QueryRow(ctx, "SELECT coalesce(max(version),0) FROM schema_versions").Scan(&version); err != nil {
		return err
	}
	if version == target {
		return nil
	}
	if target < 0 || target > LatestVersion {
		return errors.New("unknown migration version")
	}
	for version < target {
		switch version {
		case 0:
			if _, err := tx.Exec(ctx, up001+"INSERT INTO schema_versions(version) VALUES (1)"); err != nil {
				return err
			}
			version = 1
		case 1:
			if _, err := tx.Exec(ctx, up002+"\nINSERT INTO schema_versions(version) VALUES (2)"); err != nil {
				return err
			}
			version = 2
		default:
			return errors.New("unknown migration version")
		}
	}
	for version > target {
		switch version {
		case 2:
			if _, err := tx.Exec(ctx, down002+"\nDELETE FROM schema_versions WHERE version=2"); err != nil {
				return err
			}
			version = 1
		case 1:
			if _, err := tx.Exec(ctx, down001+"DELETE FROM schema_versions WHERE version=1"); err != nil {
				return err
			}
			version = 0
		default:
			return errors.New("unknown migration version")
		}
	}
	return nil
}
