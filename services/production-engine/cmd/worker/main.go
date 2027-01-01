package main

import (
	"context"
	"log/slog"
	"os"
	"os/signal"
	"syscall"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/config"
)

func main() {
	cfg := config.Load()
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	slog.Info("worker idle", "version", cfg.Version)
	<-ctx.Done()
	slog.Info("worker stopped")
}
