package transport

import (
	"crypto/rand"
	"log/slog"
	"net/http"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/health"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/jobs"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/security"
	"github.com/gin-gonic/gin"
)

type Options struct {
	Version           string
	InternalAuthToken string
	Store             *jobs.Store
	FFmpegVersion     string
	FFprobeVersion    string
}

func Router(db health.Database, version string) http.Handler {
	return RouterWithOptions(db, Options{Version: version})
}

func RouterWithOptions(db health.Database, opts Options) http.Handler {
	gin.SetMode(gin.ReleaseMode)
	r := gin.New()
	r.Use(func(c *gin.Context) {
		start := time.Now()
		id := rand.Text()
		c.Header("X-Request-ID", id)
		c.Next()
		slog.Info("request", "id", id, "route", c.FullPath(), "status", c.Writer.Status(), "elapsed", time.Since(start))
	}, gin.CustomRecoveryWithWriter(nil, func(c *gin.Context, _ any) {
		c.AbortWithStatusJSON(500, gin.H{"error": "internal"})
	}))
	r.GET("/health/live", func(c *gin.Context) {
		c.JSON(200, gin.H{"status": "live"})
	})
	r.GET("/health/ready", func(c *gin.Context) {
		if !health.Ready(c.Request.Context(), db) {
			c.JSON(503, gin.H{"status": "unavailable"})
			return
		}
		c.JSON(200, gin.H{"status": "ready"})
	})
	r.GET("/version", func(c *gin.Context) {
		c.JSON(200, gin.H{"name": "production-engine", "version": opts.Version})
	})

	internal := r.Group("/internal/v1")
	internal.Use(func(c *gin.Context) {
		if opts.InternalAuthToken == "" || !security.RequireInternalAuth(opts.InternalAuthToken, c.Request) {
			c.AbortWithStatusJSON(401, gin.H{"error": "unauthorized"})
			return
		}
		c.Next()
	})
	internal.GET("/diagnostics", func(c *gin.Context) {
		stats := map[string]any{}
		if opts.Store != nil {
			if s, err := opts.Store.Stats(c.Request.Context()); err == nil {
				stats = s
			}
		}
		c.JSON(200, gin.H{
			"name":            "production-engine",
			"version":         opts.Version,
			"database_ready":  health.Ready(c.Request.Context(), db),
			"ffmpeg_version":  opts.FFmpegVersion,
			"ffprobe_version": opts.FFprobeVersion,
			"stats":           stats,
		})
	})

	return http.TimeoutHandler(r, 5*time.Second, `{"error":"timeout"}`)
}
