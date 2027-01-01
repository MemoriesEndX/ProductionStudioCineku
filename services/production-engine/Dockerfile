FROM golang:1.26-alpine AS builder
WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download
COPY . .
RUN CGO_ENABLED=0 go build -mod=readonly -o /out/ ./cmd/...
FROM alpine:3.23
COPY --from=builder /out/ /
USER 65532:65532
CMD ["/api"]
