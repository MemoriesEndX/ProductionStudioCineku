package config

import (
	"log/slog"
	"os"
	"strconv"
	"time"
)

type Config struct {
	Address              string
	Version              string
	InternalAuthToken    string
	RabbitMQHost         string
	RabbitMQPort         string
	RabbitMQUser         string
	RabbitMQPass         string
	RabbitMQVHost        string
	MinIOEndpoint        string
	MinIOAccessKey       string
	MinIOSecretKey       string
	MinIOBucket          string
	MinIOUseSSL          bool
	MediaTmpDir          string
	WorkerID             string
	WorkerConcurrency    int
	MetadataConcurrency  int
	ThumbnailConcurrency int
	ProxyConcurrency     int
	WaveformConcurrency  int
	LeaseDuration        time.Duration
	HeartbeatInterval    time.Duration
	JobTimeout           time.Duration
	MaxInputBytes        int64
	MaxOutputBytes       int64
	MaxStderrBytes       int
	MaxFFprobeBytes      int
}

func envOr(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return fallback
}

func envInt(key string, fallback int) int {
	if v := os.Getenv(key); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			return n
		}
	}
	return fallback
}

func envInt64(key string, fallback int64) int64 {
	if v := os.Getenv(key); v != "" {
		if n, err := strconv.ParseInt(v, 10, 64); err == nil && n > 0 {
			return n
		}
	}
	return fallback
}

func envBool(key string, fallback bool) bool {
	if v := os.Getenv(key); v != "" {
		if b, err := strconv.ParseBool(v); err == nil {
			return b
		}
	}
	return fallback
}

func Load() Config {
	var level slog.Level
	if value := os.Getenv("LOG_LEVEL"); value != "" {
		if err := level.UnmarshalText([]byte(value)); err != nil {
			panic("invalid LOG_LEVEL")
		}
	}
	slog.SetDefault(slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: level})))
	hostname, _ := os.Hostname()
	if hostname == "" {
		hostname = "worker"
	}
	return Config{
		Address:              envOr("HTTP_ADDR", ":8081"),
		Version:              envOr("APP_VERSION", "0.14.0"),
		InternalAuthToken:    os.Getenv("INTERNAL_AUTH_TOKEN"),
		RabbitMQHost:         envOr("RABBITMQ_HOST", "rabbitmq"),
		RabbitMQPort:         envOr("RABBITMQ_PORT", "5672"),
		RabbitMQUser:         os.Getenv("RABBITMQ_USER"),
		RabbitMQPass:         os.Getenv("RABBITMQ_PASS"),
		RabbitMQVHost:        envOr("RABBITMQ_VHOST", "/"),
		MinIOEndpoint:        envOr("MINIO_ENDPOINT", "minio:9000"),
		MinIOAccessKey:       os.Getenv("MINIO_ACCESS_KEY"),
		MinIOSecretKey:       os.Getenv("MINIO_SECRET_KEY"),
		MinIOBucket:          envOr("MINIO_BUCKET", "cineku"),
		MinIOUseSSL:          envBool("MINIO_USE_SSL", false),
		MediaTmpDir:          envOr("MEDIA_TMP_DIR", "/tmp/cineku-media"),
		WorkerID:             envOr("WORKER_ID", hostname),
		WorkerConcurrency:    envInt("WORKER_CONCURRENCY", 4),
		MetadataConcurrency:  envInt("METADATA_CONCURRENCY", 2),
		ThumbnailConcurrency: envInt("THUMBNAIL_CONCURRENCY", 2),
		ProxyConcurrency:     envInt("PROXY_CONCURRENCY", 1),
		WaveformConcurrency:  envInt("WAVEFORM_CONCURRENCY", 1),
		LeaseDuration:        time.Duration(envInt("WORKER_LEASE_SECONDS", 120)) * time.Second,
		HeartbeatInterval:    time.Duration(envInt("WORKER_HEARTBEAT_SECONDS", 20)) * time.Second,
		JobTimeout:           time.Duration(envInt("MEDIA_JOB_TIMEOUT_SECONDS", 300)) * time.Second,
		MaxInputBytes:        envInt64("MEDIA_MAX_INPUT_BYTES", 2*1024*1024*1024),
		MaxOutputBytes:       envInt64("MEDIA_MAX_OUTPUT_BYTES", 1024*1024*1024),
		MaxStderrBytes:       envInt("MEDIA_MAX_STDERR_BYTES", 64*1024),
		MaxFFprobeBytes:      envInt("MEDIA_MAX_FFPROBE_BYTES", 4*1024*1024),
	}
}
