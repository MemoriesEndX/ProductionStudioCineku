package config

import (
	"log/slog"
	"os"
)

type Config struct {
	Address string
	Version string
}

func Load() Config {
	var level slog.Level
	if value := os.Getenv("LOG_LEVEL"); value != "" {
		if err := level.UnmarshalText([]byte(value)); err != nil {
			panic("invalid LOG_LEVEL")
		}
	}
	slog.SetDefault(slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: level})))
	return Config{Address: os.Getenv("HTTP_ADDR"), Version: os.Getenv("APP_VERSION")}
}
