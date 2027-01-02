FROM golang:1.26-alpine AS builder
WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download
COPY . .
RUN CGO_ENABLED=0 go build -mod=readonly -o /out/ ./cmd/...
FROM alpine:3.23
RUN apk add --no-cache ffmpeg ca-certificates \
 && mkdir -p /tmp/cineku-media \
 && chown 65532:65532 /tmp/cineku-media
COPY --from=builder /out/ /
ENV MEDIA_TMP_DIR=/tmp/cineku-media
USER 65532:65532
CMD ["/api"]
