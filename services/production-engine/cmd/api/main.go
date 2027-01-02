package main

import (
	"context"
	"errors"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"syscall"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/config"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/database"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/jobs"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/media"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/transport"
)

func main() {
	cfg := config.Load()
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	pool, err := database.Open(ctx)
	if err != nil || cfg.Address == "" || cfg.Version == "" {
		slog.Error("invalid engine configuration")
		os.Exit(1)
	}
	defer pool.Close()

	proc := media.NewProcessor(cfg.MaxStderrBytes, cfg.MaxFFprobeBytes, cfg.MaxOutputBytes)
	ffmpegVer, ffprobeVer, err := proc.CheckBinaries(ctx)
	if err != nil {
		slog.Warn("media binaries check", "error", err)
	}

	store := jobs.NewStore(pool)
	server := &http.Server{
		Addr: cfg.Address,
		Handler: transport.RouterWithOptions(pool, transport.Options{
			Version:           cfg.Version,
			InternalAuthToken: cfg.InternalAuthToken,
			Store:             store,
			FFmpegVersion:     ffmpegVer,
			FFprobeVersion:    ffprobeVer,
		}),
		ReadHeaderTimeout: 3 * time.Second,
		ReadTimeout:       5 * time.Second,
		WriteTimeout:      8 * time.Second,
		IdleTimeout:       time.Minute,
	}
	errs := make(chan error, 1)
	go func() { errs <- server.ListenAndServe() }()
	select {
	case err := <-errs:
		if !errors.Is(err, http.ErrServerClosed) {
			slog.Error("server stopped", "error", err)
			os.Exit(1)
		}
	case <-ctx.Done():
		drain, cancel := context.WithTimeout(context.Background(), 10*time.Second)
		defer cancel()
		if err := server.Shutdown(drain); err != nil {
			slog.Error("shutdown failed", "error", err)
		}
	}
}
