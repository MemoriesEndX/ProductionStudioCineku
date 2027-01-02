<?php

namespace App\Services\Assets;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\StreamInterface;

/**
 * Authoritative S3-compatible (MinIO) storage adapter.
 * Keeps canonical SigV4 host/path/query intact through the Nginx gateway proxy.
 */
class AssetStorageService
{
    public function bucket(): string
    {
        return (string) config('filesystems.disks.s3.bucket', 'cineku');
    }

    public function client(): S3Client
    {
        /** @var S3Client $client */
        $client = Storage::disk('s3')->getClient();

        return $client;
    }

    /**
     * Separate signing client targeting the browser-accessible gateway endpoint
     * so SigV4 signatures match the exact Host and path forwarded by Nginx.
     */
    public function publicSigningClient(?string $requestOrigin = null): S3Client
    {
        $endpoint = config('assets.public_endpoint') ?: $requestOrigin ?: config('filesystems.disks.s3.endpoint');

        return new S3Client([
            'version' => 'latest',
            'region' => config('filesystems.disks.s3.region', 'us-east-1'),
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => (string) config('filesystems.disks.s3.key'),
                'secret' => (string) config('filesystems.disks.s3.secret'),
            ],
        ]);
    }

    public function ensureBucketExists(): void
    {
        $client = $this->client();
        $bucket = $this->bucket();
        if (! $client->doesBucketExist($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
        }
    }

    public function presignedPutUrl(string $objectKey, string $contentType, ?string $requestOrigin = null, ?int $ttlSeconds = null): array
    {
        $ttl = $ttlSeconds ?? (int) config('assets.presigned_upload_ttl_seconds', 900);
        $cmd = $this->publicSigningClient($requestOrigin)->getCommand('PutObject', [
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'ContentType' => $contentType,
        ]);
        $req = $this->publicSigningClient($requestOrigin)->createPresignedRequest($cmd, "+{$ttl} seconds");

        return [
            'url' => (string) $req->getUri(),
            'method' => 'PUT',
            'headers' => ['Content-Type' => $contentType],
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
        ];
    }

    public function createMultipartUpload(string $objectKey, string $contentType): string
    {
        $result = $this->client()->createMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'ContentType' => $contentType,
        ]);

        return (string) $result['UploadId'];
    }

    public function presignedPartUrl(string $objectKey, string $uploadId, int $partNumber, ?string $requestOrigin = null, ?int $ttlSeconds = null): array
    {
        $ttl = $ttlSeconds ?? (int) config('assets.presigned_upload_ttl_seconds', 900);
        $signer = $this->publicSigningClient($requestOrigin);
        $cmd = $signer->getCommand('UploadPart', [
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'UploadId' => $uploadId,
            'PartNumber' => $partNumber,
        ]);
        $req = $signer->createPresignedRequest($cmd, "+{$ttl} seconds");

        return [
            'part_number' => $partNumber,
            'url' => (string) $req->getUri(),
            'method' => 'PUT',
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array{part_number: int, size: int, etag: string}>
     */
    public function listParts(string $objectKey, string $uploadId): array
    {
        $parts = [];
        $marker = null;
        do {
            $params = [
                'Bucket' => $this->bucket(),
                'Key' => $objectKey,
                'UploadId' => $uploadId,
            ];
            if ($marker !== null) {
                $params['PartNumberMarker'] = $marker;
            }
            $res = $this->client()->listParts($params);
            foreach ($res['Parts'] ?? [] as $p) {
                $parts[] = [
                    'part_number' => (int) $p['PartNumber'],
                    'size' => (int) $p['Size'],
                    'etag' => trim((string) $p['ETag'], '"'),
                ];
            }
            $marker = ! empty($res['IsTruncated']) ? (int) ($res['NextPartNumberMarker'] ?? 0) : null;
        } while ($marker !== null && $marker > 0);

        return $parts;
    }

    /**
     * @param  array<int, array{PartNumber: int, ETag: string}>  $parts
     */
    public function completeMultipartUpload(string $objectKey, string $uploadId, array $parts): ?string
    {
        usort($parts, fn ($a, $b) => $a['PartNumber'] <=> $b['PartNumber']);
        $res = $this->client()->completeMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => $parts],
        ]);

        return isset($res['ETag']) ? trim((string) $res['ETag'], '"') : null;
    }

    public function abortMultipartUpload(string $objectKey, string $uploadId): void
    {
        try {
            $this->client()->abortMultipartUpload([
                'Bucket' => $this->bucket(),
                'Key' => $objectKey,
                'UploadId' => $uploadId,
            ]);
        } catch (\Throwable) {
            // Idempotent abort if already completed/aborted/expired.
        }
    }

    /**
     * @return array{size: int, content_type: string, etag: ?string}|null
     */
    public function headObject(string $objectKey): ?array
    {
        try {
            $res = $this->client()->headObject([
                'Bucket' => $this->bucket(),
                'Key' => $objectKey,
            ]);

            return [
                'size' => (int) ($res['ContentLength'] ?? 0),
                'content_type' => (string) ($res['ContentType'] ?? 'application/octet-stream'),
                'etag' => isset($res['ETag']) ? trim((string) $res['ETag'], '"') : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Streams object in 1 MiB chunks to compute authoritative SHA-256 and read header bytes.
     * Also returns the exact ETag of the read object version so promotion can use CopySourceIfMatch.
     *
     * @return array{byte_size: int, sha256: string, header_bytes: string, etag: ?string}
     */
    public function streamVerifyObject(string $objectKey): array
    {
        $res = $this->client()->getObject([
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
        ]);
        /** @var StreamInterface $body */
        $body = $res['Body'];
        $etag = isset($res['ETag']) ? trim((string) $res['ETag'], '"') : null;
        $ctx = hash_init('sha256');
        $total = 0;
        $header = '';

        while (! $body->eof()) {
            $chunk = $body->read(1048576);
            if ($chunk === '') {
                continue;
            }
            if (strlen($header) < 32) {
                $header .= substr($chunk, 0, 32 - strlen($header));
            }
            hash_update($ctx, $chunk);
            $total += strlen($chunk);
        }

        return [
            'byte_size' => $total,
            'sha256' => hash_final($ctx),
            'header_bytes' => $header,
            'etag' => $etag,
        ];
    }

    public function getObjectRange(string $objectKey, ?string $rangeHeader = null): array
    {
        $params = [
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
        ];
        if ($rangeHeader !== null && preg_match('/^bytes=\d*-\d*$/', $rangeHeader)) {
            $params['Range'] = $rangeHeader;
        }
        $res = $this->client()->getObject($params);

        return [
            'body' => $res['Body'],
            'content_length' => (int) ($res['ContentLength'] ?? 0),
            'content_range' => $res['ContentRange'] ?? null,
            'status' => isset($params['Range']) && isset($res['ContentRange']) ? 206 : 200,
        ];
    }

    public function presignedGetUrl(string $objectKey, string $contentDisposition, string $contentType, ?string $requestOrigin = null, ?int $ttlSeconds = null): array
    {
        $ttl = $ttlSeconds ?? (int) config('assets.presigned_download_ttl_seconds', 300);
        $signer = $this->publicSigningClient($requestOrigin);
        $cmd = $signer->getCommand('GetObject', [
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'ResponseContentDisposition' => $contentDisposition,
            'ResponseContentType' => $contentType,
        ]);
        $req = $signer->createPresignedRequest($cmd, "+{$ttl} seconds");

        return [
            'url' => (string) $req->getUri(),
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
        ];
    }

    public function putObjectStream(string $objectKey, $resource, string $contentType, int $contentLength): ?string
    {
        $res = $this->client()->putObject([
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
            'Body' => $resource,
            'ContentType' => $contentType,
            'ContentLength' => $contentLength,
        ]);

        return isset($res['ETag']) ? trim((string) $res['ETag'], '"') : null;
    }

    public function deleteObject(string $objectKey): void
    {
        $this->client()->deleteObject([
            'Bucket' => $this->bucket(),
            'Key' => $objectKey,
        ]);
    }

    /**
     * Server-controlled promotion from staging key to immutable finalized object key.
     * Uses CopySourceIfMatch when an ETag is provided to prevent TOCTOU staging overwrites
     * between SHA-256 verification and promotion.
     */
    public function copyObject(string $sourceKey, string $destinationKey, string $contentType, ?string $ifMatchEtag = null): ?string
    {
        $bucket = $this->bucket();
        $params = [
            'Bucket' => $bucket,
            'Key' => $destinationKey,
            'CopySource' => "{$bucket}/{$sourceKey}",
            'ContentType' => $contentType,
            'MetadataDirective' => 'REPLACE',
        ];
        if ($ifMatchEtag !== null && $ifMatchEtag !== '') {
            $params['CopySourceIfMatch'] = '"'.trim($ifMatchEtag, '"').'"';
        }
        $res = $this->client()->copyObject($params);

        return isset($res['CopyObjectResult']['ETag'])
            ? trim((string) $res['CopyObjectResult']['ETag'], '"')
            : null;
    }

    /**
     * Bounded prefix listing for reconciliation only. Never unrestricted bucket listing.
     *
     * @return array<int, array{key: string, size: int}>
     */
    public function listPrefixBounded(string $prefix, int $limit = 500): array
    {
        $res = $this->client()->listObjectsV2([
            'Bucket' => $this->bucket(),
            'Prefix' => $prefix,
            'MaxKeys' => min(max($limit, 1), 1000),
        ]);
        $out = [];
        foreach ($res['Contents'] ?? [] as $obj) {
            $out[] = [
                'key' => (string) $obj['Key'],
                'size' => (int) ($obj['Size'] ?? 0),
            ];
        }

        return $out;
    }
}
