package storage

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"os"
	"strings"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/events"
	"github.com/minio/minio-go/v7"
	"github.com/minio/minio-go/v7/pkg/credentials"
)

var (
	ErrForbiddenKey     = errors.New("forbidden storage object key")
	ErrChecksumMismatch = errors.New("source object checksum mismatch")
	ErrSizeLimit        = errors.New("object exceeds allowed size limit")
)

type Client struct {
	mc     *minio.Client
	bucket string
}

func NewClient(endpoint, accessKey, secretKey, bucket string, useSSL bool) (*Client, error) {
	if endpoint == "" || accessKey == "" || secretKey == "" {
		return nil, errors.New("minio storage credentials or endpoint missing")
	}
	mc, err := minio.New(endpoint, &minio.Options{
		Creds:  credentials.NewStaticV4(accessKey, secretKey, ""),
		Secure: useSSL,
	})
	if err != nil {
		return nil, err
	}
	return &Client{mc: mc, bucket: bucket}, nil
}

func (c *Client) Ping(ctx context.Context) error {
	_, err := c.mc.BucketExists(ctx, c.bucket)
	return err
}

// DownloadSourceToFile downloads an original immutable object strictly from workspaces/*,
// enforcing max byte size and verifying SHA-256 checksum on the streamed bytes.
func (c *Client) DownloadSourceToFile(ctx context.Context, objectKey, destPath, expectedSHA256 string, maxBytes int64) (int64, error) {
	if !events.ValidateSourceObjectKey(objectKey) {
		return 0, ErrForbiddenKey
	}
	obj, err := c.mc.GetObject(ctx, c.bucket, objectKey, minio.GetObjectOptions{})
	if err != nil {
		return 0, err
	}
	defer obj.Close()

	f, err := os.Create(destPath)
	if err != nil {
		return 0, err
	}
	defer f.Close()

	h := sha256.New()
	limited := io.LimitReader(obj, maxBytes+1)
	n, err := io.Copy(io.MultiWriter(f, h), limited)
	if err != nil {
		return 0, err
	}
	if n > maxBytes {
		return n, ErrSizeLimit
	}
	gotSHA := hex.EncodeToString(h.Sum(nil))
	if expectedSHA256 != "" && !strings.EqualFold(gotSHA, expectedSHA256) {
		return n, fmt.Errorf("%w: expected %s got %s", ErrChecksumMismatch, expectedSHA256, gotSHA)
	}
	return n, nil
}

// UploadDerivedFromFile uploads an immutable derived object strictly under derived/*
// and returns (byteSize, sha256Hex, err).
func (c *Client) UploadDerivedFromFile(ctx context.Context, objectKey, srcPath, contentType string, maxBytes int64) (int64, string, error) {
	if !events.ValidateDerivedObjectKey(objectKey) {
		return 0, "", ErrForbiddenKey
	}
	fi, err := os.Stat(srcPath)
	if err != nil {
		return 0, "", err
	}
	if fi.Size() > maxBytes {
		return fi.Size(), "", ErrSizeLimit
	}
	f, err := os.Open(srcPath)
	if err != nil {
		return 0, "", err
	}
	defer f.Close()

	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return 0, "", err
	}
	sum := hex.EncodeToString(h.Sum(nil))
	if _, err := f.Seek(0, io.SeekStart); err != nil {
		return 0, "", err
	}
	_, err = c.mc.PutObject(ctx, c.bucket, objectKey, f, fi.Size(), minio.PutObjectOptions{
		ContentType: contentType,
	})
	if err != nil {
		return 0, "", err
	}
	return fi.Size(), sum, nil
}

func (c *Client) DeleteObject(ctx context.Context, objectKey string) error {
	if !events.ValidateDerivedObjectKey(objectKey) && !strings.HasPrefix(objectKey, "engine-tmp/") {
		return ErrForbiddenKey
	}
	return c.mc.RemoveObject(ctx, c.bucket, objectKey, minio.RemoveObjectOptions{})
}
