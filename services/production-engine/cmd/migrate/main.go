package main

import (
	"context"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/database"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/migrations"
	"log"
	"time"
)

func main() {
	ctx, cancel := context.WithTimeout(context.Background(), 30*time.Second)
	defer cancel()
	pool, err := database.Open(ctx)
	if err != nil {
		log.Fatal("engine connection failed")
	}
	defer pool.Close()
	if err = migrations.Apply(ctx, pool); err != nil {
		log.Fatal(err)
	}
	log.Print("engine schema version 1")
}
