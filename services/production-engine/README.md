# Production Engine

Private HTTP server on 8081. pgx reads PG* from the environment. Run go mod tidy once, then go fmt ./..., go vet ./..., go test -count=1 ./... and go build ./... with Go 1.26. Set PGHOST and the engine credentials for the live test. SIGTERM drains API requests. The worker waits for shutdown without opening a broker connection.
