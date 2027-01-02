package main

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"os"
	"os/signal"
	"path/filepath"
	"sync"
	"syscall"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/analytics"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/config"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/database"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/events"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/jobs"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/media"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/messaging"
	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/storage"
	"github.com/google/uuid"
)

func main() {
	cfg := config.Load()
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	pool, err := database.Open(ctx)
	if err != nil {
		slog.Error("failed to open engine database", "error", err)
		os.Exit(1)
	}
	defer pool.Close()

	_ = os.MkdirAll(cfg.MediaTmpDir, 0o700)

	store := jobs.NewStore(pool)
	projector := analytics.NewProjector(pool)
	proc := media.NewProcessor(cfg.MaxStderrBytes, cfg.MaxFFprobeBytes, cfg.MaxOutputBytes)
	ffmpegVer, ffprobeVer, binErr := proc.CheckBinaries(ctx)
	if binErr != nil {
		slog.Warn("ffmpeg/ffprobe unavailable", "error", binErr)
	} else {
		slog.Info("media binaries ready", "ffmpeg", ffmpegVer, "ffprobe", ffprobeVer)
	}

	var minioClient *storage.Client
	if cfg.MinIOAccessKey != "" && cfg.MinIOSecretKey != "" {
		mc, err := storage.NewClient(cfg.MinIOEndpoint, cfg.MinIOAccessKey, cfg.MinIOSecretKey, cfg.MinIOBucket, cfg.MinIOUseSSL)
		if err != nil {
			slog.Warn("minio client init failed", "error", err)
		} else {
			minioClient = mc
		}
	}

	rmq := messaging.NewClient(messaging.Config{
		Host:  cfg.RabbitMQHost,
		Port:  cfg.RabbitMQPort,
		User:  cfg.RabbitMQUser,
		Pass:  cfg.RabbitMQPass,
		VHost: cfg.RabbitMQVHost,
	})
	defer rmq.Close()

	var wg sync.WaitGroup

	// 1. Outbox publisher loop (engine_outbox_events -> RabbitMQ cineku.engine.results)
	wg.Add(1)
	go func() {
		defer wg.Done()
		runOutboxPublisher(ctx, cfg, store, rmq)
	}()

	// 2. RabbitMQ consumers (processing commands & analytics events)
	wg.Add(1)
	go func() {
		defer wg.Done()
		runConsumers(ctx, cfg, store, projector, rmq)
	}()

	// 3. Lease expiration recovery loop
	wg.Add(1)
	go func() {
		defer wg.Done()
		ticker := time.NewTicker(15 * time.Second)
		defer ticker.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-ticker.C:
				if n, err := store.RecoverExpiredLeases(ctx); err != nil {
					slog.Warn("lease recovery error", "error", err)
				} else if n > 0 {
					slog.Info("recovered expired leases", "count", n)
				}
			}
		}
	}()

	// 4. Bounded job execution workers
	for i := 0; i < cfg.WorkerConcurrency; i++ {
		workerID := fmt.Sprintf("%s-%d", cfg.WorkerID, i+1)
		wg.Add(1)
		go func(id string) {
			defer wg.Done()
			runJobWorker(ctx, id, cfg, store, proc, minioClient)
		}(workerID)
	}

	slog.Info("production worker started", "version", cfg.Version, "concurrency", cfg.WorkerConcurrency)
	<-ctx.Done()
	slog.Info("production worker shutting down")
	wg.Wait()
	slog.Info("production worker stopped")
}

func runOutboxPublisher(ctx context.Context, cfg config.Config, store *jobs.Store, rmq *messaging.Client) {
	ticker := time.NewTicker(1 * time.Second)
	defer ticker.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			if cfg.RabbitMQUser == "" || cfg.RabbitMQPass == "" {
				continue
			}
			if err := rmq.Connect(ctx); err != nil {
				continue
			}
			msgs, err := store.ClaimOutboxBatch(ctx, cfg.WorkerID, 25)
			if err != nil || len(msgs) == 0 {
				continue
			}
			for _, m := range msgs {
				env := events.Envelope{
					EventID:          m.EventID,
					EventType:        m.EventType,
					SchemaVersion:    m.SchemaVersion,
					OccurredAt:       m.OccurredAt.UTC(),
					Producer:         events.ProducerEngine,
					WorkspaceID:      m.WorkspaceID,
					ProjectID:        m.ProjectID,
					CorrelationID:    m.CorrelationID,
					CausationID:      m.CausationID,
					AggregateType:    m.AggregateType,
					AggregateID:      m.AggregateID,
					AggregateVersion: 1,
					Payload:          m.Payload,
				}
				raw, err := json.Marshal(env)
				if err != nil {
					_ = store.MarkOutboxFailed(ctx, m.ID, m.RetryCount, m.MaxRetries, "marshal_error", err.Error())
					continue
				}
				err = rmq.PublishConfirmed(ctx, messaging.ExchangeEngineResults, m.EventType, raw, m.EventID.String(), m.CorrelationID.String(), "application/json")
				if err != nil {
					_ = store.MarkOutboxFailed(ctx, m.ID, m.RetryCount, m.MaxRetries, "publish_error", err.Error())
					continue
				}
				_ = store.MarkOutboxPublished(ctx, m.ID)
			}
		}
	}
}

func runConsumers(ctx context.Context, cfg config.Config, store *jobs.Store, projector *analytics.Projector, rmq *messaging.Client) {
	for {
		select {
		case <-ctx.Done():
			return
		default:
		}
		if cfg.RabbitMQUser == "" || cfg.RabbitMQPass == "" {
			select {
			case <-ctx.Done():
				return
			case <-time.After(5 * time.Second):
				continue
			}
		}
		if err := rmq.Connect(ctx); err != nil {
			slog.Warn("rabbitmq connect retry", "error", err)
			select {
			case <-ctx.Done():
				return
			case <-time.After(3 * time.Second):
				continue
			}
		}
		ch, err := rmq.NewConsumerChannel(4)
		if err != nil {
			select {
			case <-ctx.Done():
				return
			case <-time.After(3 * time.Second):
				continue
			}
		}
		reqMsgs, err := ch.Consume(messaging.QueueProcessingRequests, "", false, false, false, false, nil)
		if err != nil {
			_ = ch.Close()
			continue
		}
		anaMsgs, err := ch.Consume(messaging.QueueAnalyticsEvents, "", false, false, false, false, nil)
		if err != nil {
			_ = ch.Close()
			continue
		}
		slog.Info("rabbitmq consumers active")

	loop:
		for {
			select {
			case <-ctx.Done():
				_ = ch.Close()
				return
			case d, ok := <-reqMsgs:
				if !ok {
					break loop
				}
				env, err := events.ParseEnvelope(d.Body)
				if err != nil {
					_ = store.RecordDeadLetter(ctx, nil, messaging.QueueProcessingRequests, d.RoutingKey, "invalid_envelope", err.Error(), nil)
					_ = d.Reject(false)
					continue
				}
				switch env.EventType {
				case events.TypeProcessingRequested:
					p, perr := events.ValidateProcessingRequested(env.Payload)
					if perr != nil {
						_ = store.RecordDeadLetter(ctx, &env.EventID, messaging.QueueProcessingRequests, d.RoutingKey, "invalid_payload", perr.Error(), d.Body)
						_ = d.Reject(false)
						continue
					}
					if _, _, _, aerr := store.AcceptProcessingRequested(ctx, env, p); aerr != nil {
						slog.Error("accept processing job failed", "event_id", env.EventID, "error", aerr)
						_ = d.Nack(false, true)
						continue
					}
					_ = d.Ack(false)
				case events.TypeProcessingCancelRequested:
					p, perr := events.ValidateCancelRequested(env.Payload)
					if perr != nil {
						_ = store.RecordDeadLetter(ctx, &env.EventID, messaging.QueueProcessingRequests, d.RoutingKey, "invalid_payload", perr.Error(), d.Body)
						_ = d.Reject(false)
						continue
					}
					if _, aerr := store.AcceptCancelRequested(ctx, env, p); aerr != nil {
						slog.Error("accept cancel failed", "event_id", env.EventID, "error", aerr)
						_ = d.Nack(false, true)
						continue
					}
					_ = d.Ack(false)
				default:
					_ = store.RecordDeadLetter(ctx, &env.EventID, messaging.QueueProcessingRequests, d.RoutingKey, "unknown_event_type", env.EventType, nil)
					_ = d.Reject(false)
				}
			case d, ok := <-anaMsgs:
				if !ok {
					break loop
				}
				env, err := events.ParseEnvelope(d.Body)
				if err != nil {
					_ = d.Reject(false)
					continue
				}
				if _, perr := projector.HandleEvent(ctx, env); perr != nil {
					_ = d.Nack(false, true)
					continue
				}
				_ = d.Ack(false)
			}
		}
		_ = ch.Close()
		time.Sleep(2 * time.Second)
	}
}

func runJobWorker(ctx context.Context, workerID string, cfg config.Config, store *jobs.Store, proc *media.Processor, minioClient *storage.Client) {
	ticker := time.NewTicker(1 * time.Second)
	defer ticker.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			j, err := store.ClaimNext(ctx, workerID, cfg.LeaseDuration, nil)
			if err != nil || j == nil {
				continue
			}
			executeJob(ctx, *j, cfg, store, proc, minioClient)
		}
	}
}

func executeJob(parentCtx context.Context, j jobs.Job, cfg config.Config, store *jobs.Store, proc *media.Processor, minioClient *storage.Client) {
	start := time.Now()
	jobCtx, cancel := context.WithTimeout(parentCtx, cfg.JobTimeout)
	defer cancel()

	// Heartbeat goroutine enforcing lease renewal + cancellation propagation
	hbDone := make(chan struct{})
	go func() {
		defer close(hbDone)
		t := time.NewTicker(cfg.HeartbeatInterval)
		defer t.Stop()
		for {
			select {
			case <-jobCtx.Done():
				return
			case <-t.C:
				cancelReq, err := store.Heartbeat(jobCtx, j.ID, j.LeaseOwner, j.FencingToken, cfg.LeaseDuration, nil)
				if errors.Is(err, jobs.ErrLeaseLost) || cancelReq {
					cancel()
					return
				}
			}
		}
	}()
	defer func() {
		cancel()
		<-hbDone
	}()

	if minioClient == nil {
		_ = store.FailJob(parentCtx, j, "storage_error", "engine minio storage client not configured", true, int(time.Since(start).Milliseconds()))
		return
	}

	tmpDir, err := os.MkdirTemp(cfg.MediaTmpDir, "job-*")
	if err != nil {
		_ = store.FailJob(parentCtx, j, "storage_error", "failed to create temp directory", true, int(time.Since(start).Milliseconds()))
		return
	}
	defer os.RemoveAll(tmpDir)

	srcPath := filepath.Join(tmpDir, "source.bin")
	if _, err := minioClient.DownloadSourceToFile(jobCtx, j.SourceObjectKey, srcPath, j.SourceChecksumSHA256, cfg.MaxInputBytes); err != nil {
		code, transient := "storage_error", true
		if errors.Is(err, storage.ErrChecksumMismatch) {
			code, transient = "checksum_mismatch", false
		} else if errors.Is(err, storage.ErrForbiddenKey) {
			code, transient = "forbidden_source", false
		} else if errors.Is(err, storage.ErrSizeLimit) {
			code, transient = "resource_limit", false
		}
		_ = store.FailJob(parentCtx, j, code, err.Error(), transient, int(time.Since(start).Milliseconds()))
		return
	}

	var meta *jobs.MetadataResult
	var artifact *jobs.ArtifactResult
	projID := uuid.Nil
	if j.ProjectID != nil {
		projID = *j.ProjectID
	}
	verID := uuid.Nil
	if j.AssetVersionID != nil {
		verID = *j.AssetVersionID
	}

	switch j.JobType {
	case "media_metadata":
		m, err := proc.ExtractMetadata(jobCtx, srcPath)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), errors.Is(err, media.ErrTimeout), int(time.Since(start).Milliseconds()))
			return
		}
		meta = &m

	case "image_thumbnail":
		outPath := filepath.Join(tmpDir, "thumb.jpg")
		w, h, err := proc.GenerateImageThumbnail(jobCtx, srcPath, outPath)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), errors.Is(err, media.ErrTimeout), int(time.Since(start).Milliseconds()))
			return
		}
		artID := uuid.New()
		objKey := fmt.Sprintf("derived/%s/%s/%s/%s/%s.jpg", j.WorkspaceID, projID, verID, j.ProcessorProfile, artID)
		sz, sha, err := minioClient.UploadDerivedFromFile(jobCtx, objKey, outPath, "image/jpeg", cfg.MaxOutputBytes)
		if err != nil {
			_ = store.FailJob(parentCtx, j, "storage_error", err.Error(), true, int(time.Since(start).Milliseconds()))
			return
		}
		artifact = &jobs.ArtifactResult{
			EngineArtifactID: artID,
			ArtifactType:     "thumbnail",
			ObjectKey:        objKey,
			ByteSize:         sz,
			MimeType:         "image/jpeg",
			ChecksumSHA256:   sha,
			Width:            ptrInt(w),
			Height:           ptrInt(h),
		}

	case "video_thumbnail":
		m, err := proc.ExtractMetadata(jobCtx, srcPath)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), false, int(time.Since(start).Milliseconds()))
			return
		}
		outPath := filepath.Join(tmpDir, "vthumb.jpg")
		w, h, err := proc.GenerateVideoThumbnail(jobCtx, srcPath, outPath, m.DurationMs)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), errors.Is(err, media.ErrTimeout), int(time.Since(start).Milliseconds()))
			return
		}
		artID := uuid.New()
		objKey := fmt.Sprintf("derived/%s/%s/%s/%s/%s.jpg", j.WorkspaceID, projID, verID, j.ProcessorProfile, artID)
		sz, sha, err := minioClient.UploadDerivedFromFile(jobCtx, objKey, outPath, "image/jpeg", cfg.MaxOutputBytes)
		if err != nil {
			_ = store.FailJob(parentCtx, j, "storage_error", err.Error(), true, int(time.Since(start).Milliseconds()))
			return
		}
		artifact = &jobs.ArtifactResult{
			EngineArtifactID: artID,
			ArtifactType:     "thumbnail",
			ObjectKey:        objKey,
			ByteSize:         sz,
			MimeType:         "image/jpeg",
			ChecksumSHA256:   sha,
			Width:            ptrInt(w),
			Height:           ptrInt(h),
		}

	case "video_proxy":
		m, err := proc.ExtractMetadata(jobCtx, srcPath)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), false, int(time.Since(start).Milliseconds()))
			return
		}
		outPath := filepath.Join(tmpDir, "proxy.mp4")
		w, h, err := proc.GenerateVideoProxy(jobCtx, srcPath, outPath, m.HasAudio)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), errors.Is(err, media.ErrTimeout), int(time.Since(start).Milliseconds()))
			return
		}
		artID := uuid.New()
		objKey := fmt.Sprintf("derived/%s/%s/%s/%s/%s.mp4", j.WorkspaceID, projID, verID, j.ProcessorProfile, artID)
		sz, sha, err := minioClient.UploadDerivedFromFile(jobCtx, objKey, outPath, "video/mp4", cfg.MaxOutputBytes)
		if err != nil {
			_ = store.FailJob(parentCtx, j, "storage_error", err.Error(), true, int(time.Since(start).Milliseconds()))
			return
		}
		artifact = &jobs.ArtifactResult{
			EngineArtifactID: artID,
			ArtifactType:     "proxy",
			ObjectKey:        objKey,
			ByteSize:         sz,
			MimeType:         "video/mp4",
			ChecksumSHA256:   sha,
			Width:            ptrInt(w),
			Height:           ptrInt(h),
			DurationMs:       m.DurationMs,
		}

	case "audio_waveform":
		m, err := proc.ExtractMetadata(jobCtx, srcPath)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), false, int(time.Since(start).Milliseconds()))
			return
		}
		if !m.HasAudio {
			_ = store.FailJob(parentCtx, j, "unsupported_media", "source media has no audio stream", false, int(time.Since(start).Milliseconds()))
			return
		}
		dur := 0
		if m.DurationMs != nil {
			dur = *m.DurationMs
		}
		outPath := filepath.Join(tmpDir, "waveform.json")
		wf, err := proc.GenerateWaveform(jobCtx, srcPath, outPath, dur, 120)
		if err != nil {
			_ = store.FailJob(parentCtx, j, classifyMediaErr(err), err.Error(), errors.Is(err, media.ErrTimeout), int(time.Since(start).Milliseconds()))
			return
		}
		artID := uuid.New()
		objKey := fmt.Sprintf("derived/%s/%s/%s/%s/%s.json", j.WorkspaceID, projID, verID, j.ProcessorProfile, artID)
		sz, sha, err := minioClient.UploadDerivedFromFile(jobCtx, objKey, outPath, "application/json", cfg.MaxOutputBytes)
		if err != nil {
			_ = store.FailJob(parentCtx, j, "storage_error", err.Error(), true, int(time.Since(start).Milliseconds()))
			return
		}
		artifact = &jobs.ArtifactResult{
			EngineArtifactID: artID,
			ArtifactType:     "waveform",
			ObjectKey:        objKey,
			ByteSize:         sz,
			MimeType:         "application/json",
			ChecksumSHA256:   sha,
			DurationMs:       ptrInt(wf.DurationMs),
			Metadata: map[string]any{
				"schema_version": wf.SchemaVersion,
				"bucket_count":   wf.BucketCount,
			},
		}
	default:
		_ = store.FailJob(parentCtx, j, "invalid_profile", "unsupported job type", false, int(time.Since(start).Milliseconds()))
		return
	}

	if err := store.CompleteJob(parentCtx, j, artifact, meta, int(time.Since(start).Milliseconds())); err != nil {
		if errors.Is(err, jobs.ErrLeaseLost) {
			slog.Warn("stale worker result rejected", "job_id", j.ID, "worker", j.LeaseOwner, "fencing_token", j.FencingToken)
			if artifact != nil {
				_ = minioClient.DeleteObject(parentCtx, artifact.ObjectKey)
			}
			return
		}
		slog.Error("failed to complete job", "job_id", j.ID, "error", err)
	}
}

func classifyMediaErr(err error) string {
	switch {
	case errors.Is(err, media.ErrTimeout):
		return "timeout"
	case errors.Is(err, media.ErrUnsupportedMedia):
		return "unsupported_media"
	case errors.Is(err, media.ErrOutputTooLarge):
		return "resource_limit"
	default:
		return "corrupt_media"
	}
}

func ptrInt(v int) *int {
	if v <= 0 {
		return nil
	}
	return &v
}
