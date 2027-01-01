package transport

import (
	"crypto/rand"
	"log/slog"
	"net/http"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/health"
	"github.com/gin-gonic/gin"
)

func Router(db health.Database, version string) http.Handler {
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
		c.JSON(200, gin.H{"name": "production-engine", "version": version})
	})
	return http.TimeoutHandler(r, 5*time.Second, `{"error":"timeout"}`)
}
