package health

import (
	"context"
	"time"
)

type Database interface {
	Ping(context.Context) error
}

func Ready(ctx context.Context, db Database) bool {
	ctx, cancel := context.WithTimeout(ctx, 2*time.Second)
	defer cancel()
	return db.Ping(ctx) == nil
}
