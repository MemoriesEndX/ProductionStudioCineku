package database

import (
	"context"
	"errors"
	"os"
	"time"

	"github.com/jackc/pgx/v5/pgxpool"
)

func Open(ctx context.Context) (*pgxpool.Pool, error) {
	if os.Getenv("PGDATABASE") != "cineku_engine" || os.Getenv("PGUSER") != "cineku_engine_app" {
		return nil, errors.New("unexpected database or role")
	}
	cfg, err := pgxpool.ParseConfig("")
	if err != nil {
		return nil, err
	}
	cfg.ConnConfig.ConnectTimeout = 3 * time.Second
	cfg.MaxConns = 8
	return pgxpool.NewWithConfig(ctx, cfg)
}
