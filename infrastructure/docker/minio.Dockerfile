FROM golang:1.26-alpine AS builder
RUN apk add --no-cache git
RUN --mount=type=cache,target=/go/pkg/mod --mount=type=cache,target=/root/.cache/go-build \
    CGO_ENABLED=0 GOMAXPROCS=4 go install -tags kqueue -trimpath \
    github.com/minio/minio@7aac2a2c5b7c882e68c1ce017d8256be2feea27f

FROM alpine:3.23
RUN apk add --no-cache curl && mkdir /data && chown 65532:65532 /data
COPY --from=builder /go/bin/minio /usr/local/bin/minio
USER 65532:65532
ENTRYPOINT ["minio"]
