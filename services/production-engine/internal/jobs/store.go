package jobs

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"math"
	"math/rand/v2"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/events"
	"github.com/google/uuid"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

const (
	StatusQueued                = "queued"
	StatusPending               = "pending"
	StatusRunning               = "running"
	StatusRetryScheduled        = "retry_scheduled"
	StatusSucceeded             = "succeeded"
	StatusCompleted             = "completed"
	StatusFailed                = "failed"
	StatusCancellationRequested = "cancellation_requested"
	StatusCancelled             = "cancelled"
)

var (
	ErrLeaseLost        = errors.New("worker lease lost or fencing token stale")
	ErrAlreadyCompleted = errors.New("job already succeeded")
	ErrNotFound         = errors.New("job not found")
)

type Job struct {
	ID                   uuid.UUID
	JobType              string
	WorkspaceID          uuid.UUID
	ProjectID            *uuid.UUID
	AssetID              *uuid.UUID
	AssetVersionID       *uuid.UUID
	SourceObjectKey      string
	SourceChecksumSHA256 string
	ProcessorProfile     string
	ProcessorVersion     string
	LogicalKey           string
	Status               string
	AttemptCount         int
	MaxAttempts          int
	FencingToken         int64
	LeaseOwner           string
	LeaseExpiresAt       *time.Time
	ProgressPercent      *int
	CorrelationID        uuid.UUID
	SourceEventID        *uuid.UUID
	Payload              json.RawMessage
	RequestID            *uuid.UUID
	SourceMimeType       string
	SourceByteSize       int64
	StorageReservationID *string
	ReservedBytes        int64
}

type ArtifactResult struct {
	EngineArtifactID uuid.UUID
	ArtifactType     string
	ObjectKey        string
	ByteSize         int64
	MimeType         string
	ChecksumSHA256   string
	Width            *int
	Height           *int
	DurationMs       *int
	Metadata         map[string]any
}

type MetadataResult struct {
	ContainerFormat  *string
	DurationMs       *int
	ByteSize         *int64
	OverallBitrate   *int64
	VideoCodec       *string
	AudioCodec       *string
	Width            *int
	Height           *int
	PixelFormat      *string
	FrameRateNum     *int
	FrameRateDen     *int
	AvgFrameRate     *string
	SampleRate       *int
	ChannelCount     *int
	StreamCount      int
	Rotation         *int
	ColorSpace       *string
	ColorTransfer    *string
	ColorPrimaries   *string
	TimeBase         *string
	Timecode         *string
	HasVideo         bool
	HasAudio         bool
	IsVFR            bool
	SanitizedStreams []map[string]any
}

func (m MetadataResult) ToMap() map[string]any {
	return map[string]any{
		"container_format": m.ContainerFormat,
		"duration_ms":      m.DurationMs,
		"byte_size":        m.ByteSize,
		"overall_bitrate":  m.OverallBitrate,
		"video_codec":      m.VideoCodec,
		"audio_codec":      m.AudioCodec,
		"width":            m.Width,
		"height":           m.Height,
		"pixel_format":     m.PixelFormat,
		"frame_rate_num":   m.FrameRateNum,
		"frame_rate_den":   m.FrameRateDen,
		"avg_frame_rate":   m.AvgFrameRate,
		"sample_rate":      m.SampleRate,
		"channel_count":    m.ChannelCount,
		"stream_count":     m.StreamCount,
		"rotation":         m.Rotation,
		"color_space":      m.ColorSpace,
		"color_transfer":   m.ColorTransfer,
		"color_primaries":  m.ColorPrimaries,
		"time_base":        m.TimeBase,
		"timecode":         m.Timecode,
		"has_video":        m.HasVideo,
		"has_audio":        m.HasAudio,
		"is_vfr":           m.IsVFR,
	}
}

type OutboxMessage struct {
	ID            uuid.UUID
	EventID       uuid.UUID
	EventType     string
	SchemaVersion int
	WorkspaceID   uuid.UUID
	ProjectID     *uuid.UUID
	AggregateType string
	AggregateID   uuid.UUID
	CorrelationID uuid.UUID
	CausationID   *uuid.UUID
	Payload       json.RawMessage
	OccurredAt    time.Time
	RetryCount    int
	MaxRetries    int
}

type Store struct {
	pool *pgxpool.Pool
}

func NewStore(pool *pgxpool.Pool) *Store {
	return &Store{pool: pool}
}

// AcceptProcessingRequested durably deduplicates the incoming event and creates a logical job
// inside a single PostgreSQL transaction. Returns (jobID, isNewEvent, isNewJob, err).
func (s *Store) AcceptProcessingRequested(ctx context.Context, env events.Envelope, p events.ProcessingRequestedPayload) (uuid.UUID, bool, bool, error) {
	var jobID uuid.UUID
	var newEvent, newJob bool

	err := pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		tag, err := tx.Exec(ctx, `
			INSERT INTO processed_events (event_id, event_type, schema_version, workspace_id, project_id, correlation_id, producer, outcome, metadata)
			VALUES ($1, $2, $3, $4, $5, $6, $7, 'accepted', '{}'::jsonb)
			ON CONFLICT (event_id) DO NOTHING
		`, env.EventID, env.EventType, env.SchemaVersion, env.WorkspaceID, env.ProjectID, env.CorrelationID, events.ProducerStudio)
		if err != nil {
			return err
		}
		newEvent = tag.RowsAffected() == 1
		if !newEvent {
			_ = tx.QueryRow(ctx, `SELECT id FROM processing_jobs WHERE logical_key = $1`, p.LogicalKey).Scan(&jobID)
			return nil
		}

		payloadBytes, err := json.Marshal(p)
		if err != nil {
			return err
		}

		err = tx.QueryRow(ctx, `
			INSERT INTO processing_jobs (
				job_type, workspace_id, project_id, asset_id, asset_version_id,
				source_object_key, source_checksum_sha256, processor_profile, processor_version,
				logical_key, status, max_attempts, correlation_id, source_event_id,
				requested_by_user_id, payload
			) VALUES (
				$1, $2, $3, $4, $5,
				$6, $7, $8, $9,
				$10, 'queued', $11, $12, $13,
				$14, $15
			)
			ON CONFLICT (logical_key) WHERE logical_key IS NOT NULL DO NOTHING
			RETURNING id
		`, p.JobType, env.WorkspaceID, env.ProjectID, p.AssetID, p.AssetVersionID,
			p.SourceObjectKey, p.SourceChecksumSHA256, p.ProcessorProfile, p.ProcessorVersion,
			p.LogicalKey, p.MaxAttempts, env.CorrelationID, env.EventID,
			p.RequestedByUserID, payloadBytes).Scan(&jobID)
		if err == nil {
			newJob = true
			_, err = tx.Exec(ctx, `
				INSERT INTO processing_job_histories (job_id, from_status, to_status, actor, reason)
				VALUES ($1, NULL, 'queued', 'consumer', 'accepted from processing request event')
			`, jobID)
			return err
		}
		if errors.Is(err, pgx.ErrNoRows) {
			return tx.QueryRow(ctx, `SELECT id FROM processing_jobs WHERE logical_key = $1`, p.LogicalKey).Scan(&jobID)
		}
		return err
	})
	return jobID, newEvent, newJob, err
}

// AcceptCancelRequested handles cancellation durably and atomically.
// Queued/retry_scheduled jobs transition straight to cancelled; running jobs become cancellation_requested.
func (s *Store) AcceptCancelRequested(ctx context.Context, env events.Envelope, p events.CancelRequestedPayload) (string, error) {
	var finalStatus string
	err := pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		tag, err := tx.Exec(ctx, `
			INSERT INTO processed_events (event_id, event_type, schema_version, workspace_id, project_id, correlation_id, producer, outcome, metadata)
			VALUES ($1, $2, $3, $4, $5, $6, $7, 'accepted', '{}'::jsonb)
			ON CONFLICT (event_id) DO NOTHING
		`, env.EventID, env.EventType, env.SchemaVersion, env.WorkspaceID, env.ProjectID, env.CorrelationID, events.ProducerStudio)
		if err != nil {
			return err
		}
		if tag.RowsAffected() == 0 {
			finalStatus = "duplicate"
			return nil
		}

		var jobID uuid.UUID
		var status string
		var assetID, assetVersionID, projectID *uuid.UUID
		var jobType, profile, version string
		var attemptCount int
		var fencingToken int64
		var correlationID uuid.UUID
		err = tx.QueryRow(ctx, `
			SELECT id, status, project_id, asset_id, asset_version_id, job_type, processor_profile, processor_version,
			       attempt_count, fencing_token, COALESCE(correlation_id, $2)
			FROM processing_jobs
			WHERE logical_key = $1 AND workspace_id = $3
			FOR UPDATE
		`, p.LogicalKey, env.CorrelationID, env.WorkspaceID).Scan(
			&jobID, &status, &projectID, &assetID, &assetVersionID, &jobType, &profile, &version,
			&attemptCount, &fencingToken, &correlationID,
		)
		if errors.Is(err, pgx.ErrNoRows) {
			finalStatus = "not_found"
			return nil
		}
		if err != nil {
			return err
		}

		switch status {
		case StatusQueued, StatusPending, StatusRetryScheduled:
			_, err = tx.Exec(ctx, `
				UPDATE processing_jobs
				SET status = 'cancelled', cancel_requested_at = now(), cancelled_at = now(),
				    lease_owner = NULL, lease_expires_at = NULL, updated_at = now()
				WHERE id = $1
			`, jobID)
			if err != nil {
				return err
			}
			_, err = tx.Exec(ctx, `
				INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
				VALUES ($1, $2, 'cancelled', $3, 'studio', 'cancelled before execution')
			`, jobID, status, fencingToken)
			if err != nil {
				return err
			}
			finalStatus = StatusCancelled
			return insertResultOutbox(ctx, tx, events.TypeProcessingCancelled, env.WorkspaceID, projectID, jobID, correlationID, &env.EventID, events.ProcessingResultPayload{
				RequestID:        &p.RequestID,
				EngineJobID:      jobID,
				AssetID:          assetID,
				AssetVersionID:   derefUUID(assetVersionID),
				JobType:          jobType,
				ProcessorProfile: profile,
				ProcessorVersion: version,
				LogicalKey:       p.LogicalKey,
				Status:           StatusCancelled,
				AttemptCount:     attemptCount,
				FencingToken:     fencingToken,
			})
		case StatusRunning:
			_, err = tx.Exec(ctx, `
				UPDATE processing_jobs
				SET status = 'cancellation_requested', cancel_requested_at = now(), updated_at = now()
				WHERE id = $1
			`, jobID)
			if err != nil {
				return err
			}
			_, err = tx.Exec(ctx, `
				INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
				VALUES ($1, 'running', 'cancellation_requested', $2, 'studio', 'cancellation requested while running')
			`, jobID, fencingToken)
			finalStatus = StatusCancellationRequested
			return err
		default:
			finalStatus = status
			return nil
		}
	})
	return finalStatus, err
}

// ClaimNext atomically claims one queued/retry_scheduled job using FOR UPDATE SKIP LOCKED
// and increments the fencing token.
func (s *Store) ClaimNext(ctx context.Context, workerID string, leaseDuration time.Duration, jobTypes []string) (*Job, error) {
	var claimed *Job
	err := pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		var j Job
		var reqPayload events.ProcessingRequestedPayload
		var rowErr error
		if len(jobTypes) > 0 {
			rowErr = tx.QueryRow(ctx, `
				SELECT id, job_type, workspace_id, project_id, asset_id, asset_version_id,
				       COALESCE(source_object_key,''), COALESCE(source_checksum_sha256,''),
				       processor_profile, processor_version, COALESCE(logical_key,''),
				       status, attempt_count, max_attempts, fencing_token,
				       COALESCE(correlation_id, id), source_event_id, payload
				FROM processing_jobs
				WHERE status IN ('queued','pending','retry_scheduled')
				  AND available_at <= now()
				  AND job_type = ANY($1)
				ORDER BY available_at ASC, created_at ASC
				LIMIT 1
				FOR UPDATE SKIP LOCKED
			`, jobTypes).Scan(
				&j.ID, &j.JobType, &j.WorkspaceID, &j.ProjectID, &j.AssetID, &j.AssetVersionID,
				&j.SourceObjectKey, &j.SourceChecksumSHA256,
				&j.ProcessorProfile, &j.ProcessorVersion, &j.LogicalKey,
				&j.Status, &j.AttemptCount, &j.MaxAttempts, &j.FencingToken,
				&j.CorrelationID, &j.SourceEventID, &j.Payload,
			)
		} else {
			rowErr = tx.QueryRow(ctx, `
				SELECT id, job_type, workspace_id, project_id, asset_id, asset_version_id,
				       COALESCE(source_object_key,''), COALESCE(source_checksum_sha256,''),
				       processor_profile, processor_version, COALESCE(logical_key,''),
				       status, attempt_count, max_attempts, fencing_token,
				       COALESCE(correlation_id, id), source_event_id, payload
				FROM processing_jobs
				WHERE status IN ('queued','pending','retry_scheduled')
				  AND available_at <= now()
				ORDER BY available_at ASC, created_at ASC
				LIMIT 1
				FOR UPDATE SKIP LOCKED
			`).Scan(
				&j.ID, &j.JobType, &j.WorkspaceID, &j.ProjectID, &j.AssetID, &j.AssetVersionID,
				&j.SourceObjectKey, &j.SourceChecksumSHA256,
				&j.ProcessorProfile, &j.ProcessorVersion, &j.LogicalKey,
				&j.Status, &j.AttemptCount, &j.MaxAttempts, &j.FencingToken,
				&j.CorrelationID, &j.SourceEventID, &j.Payload,
			)
		}
		if errors.Is(rowErr, pgx.ErrNoRows) {
			return nil
		}
		if rowErr != nil {
			return rowErr
		}

		prevStatus := j.Status
		j.AttemptCount++
		j.FencingToken++
		j.LeaseOwner = workerID
		exp := time.Now().UTC().Add(leaseDuration)
		j.LeaseExpiresAt = &exp
		j.Status = StatusRunning

		_, err := tx.Exec(ctx, `
			UPDATE processing_jobs
			SET status = 'running',
			    attempt_count = $2,
			    fencing_token = $3,
			    lease_owner = $4,
			    lease_expires_at = $5,
			    started_at = COALESCE(started_at, now()),
			    updated_at = now()
			WHERE id = $1
		`, j.ID, j.AttemptCount, j.FencingToken, workerID, exp)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO processing_job_attempts (job_id, attempt_number, fencing_token, worker_id, status)
			VALUES ($1, $2, $3, $4, 'running')
		`, j.ID, j.AttemptCount, j.FencingToken, workerID)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
			VALUES ($1, $2, 'running', $3, $4, 'claimed by worker')
		`, j.ID, prevStatus, j.FencingToken, workerID)
		if err != nil {
			return err
		}

		if len(j.Payload) > 0 && json.Unmarshal(j.Payload, &reqPayload) == nil {
			if reqPayload.RequestID != uuid.Nil {
				rid := reqPayload.RequestID
				j.RequestID = &rid
			}
			j.SourceMimeType = reqPayload.SourceMimeType
			j.SourceByteSize = reqPayload.SourceByteSize
			j.StorageReservationID = reqPayload.StorageReservationID
			j.ReservedBytes = reqPayload.ReservedBytes
		}

		if err := insertResultOutbox(ctx, tx, events.TypeProcessingStarted, j.WorkspaceID, j.ProjectID, j.ID, j.CorrelationID, j.SourceEventID, events.ProcessingResultPayload{
			RequestID:        j.RequestID,
			EngineJobID:      j.ID,
			AssetID:          j.AssetID,
			AssetVersionID:   derefUUID(j.AssetVersionID),
			JobType:          j.JobType,
			ProcessorProfile: j.ProcessorProfile,
			ProcessorVersion: j.ProcessorVersion,
			LogicalKey:       j.LogicalKey,
			Status:           StatusRunning,
			AttemptCount:     j.AttemptCount,
			FencingToken:     j.FencingToken,
		}); err != nil {
			return err
		}

		claimed = &j
		return nil
	})
	return claimed, err
}

// Heartbeat extends the worker lease ONLY if fencing token and worker ID match.
// Returns (cancelRequested, err). Returns ErrLeaseLost if another worker reclaimed the job.
func (s *Store) Heartbeat(ctx context.Context, jobID uuid.UUID, workerID string, fencingToken int64, leaseDuration time.Duration, progress *int) (bool, error) {
	var status string
	exp := time.Now().UTC().Add(leaseDuration)
	err := s.pool.QueryRow(ctx, `
		UPDATE processing_jobs
		SET lease_expires_at = $4,
		    progress_percent = COALESCE($5, progress_percent),
		    updated_at = now()
		WHERE id = $1
		  AND lease_owner = $2
		  AND fencing_token = $3
		  AND status IN ('running','cancellation_requested')
		RETURNING status
	`, jobID, workerID, fencingToken, exp, progress).Scan(&status)
	if errors.Is(err, pgx.ErrNoRows) {
		return false, ErrLeaseLost
	}
	if err != nil {
		return false, err
	}
	return status == StatusCancellationRequested, nil
}

// RecoverExpiredLeases moves expired running/cancellation_requested jobs safely back to retry_scheduled or failed/cancelled.
func (s *Store) RecoverExpiredLeases(ctx context.Context) (int, error) {
	recovered := 0
	err := pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		rows, err := tx.Query(ctx, `
			SELECT id, workspace_id, project_id, asset_id, asset_version_id,
			       job_type, processor_profile, processor_version, COALESCE(logical_key,''),
			       status, attempt_count, max_attempts, fencing_token, COALESCE(correlation_id, id), source_event_id
			FROM processing_jobs
			WHERE status IN ('running','cancellation_requested')
			  AND lease_expires_at < now()
			FOR UPDATE SKIP LOCKED
		`)
		if err != nil {
			return err
		}
		type expiredRow struct {
			id, workspaceID, correlationID            uuid.UUID
			projectID, assetID, assetVersionID, srcEv *uuid.UUID
			jobType, profile, version, logicalKey     string
			status                                    string
			attemptCount, maxAttempts                 int
			fencingToken                              int64
		}
		var list []expiredRow
		for rows.Next() {
			var r expiredRow
			if err := rows.Scan(&r.id, &r.workspaceID, &r.projectID, &r.assetID, &r.assetVersionID,
				&r.jobType, &r.profile, &r.version, &r.logicalKey,
				&r.status, &r.attemptCount, &r.maxAttempts, &r.fencingToken, &r.correlationID, &r.srcEv); err != nil {
				rows.Close()
				return err
			}
			list = append(list, r)
		}
		rows.Close()

		for _, r := range list {
			_, _ = tx.Exec(ctx, `
				UPDATE processing_job_attempts
				SET status = 'lease_lost', finished_at = now(), error_code = 'lease_expired',
				    error_message = 'worker lease expired before completion', is_transient = true
				WHERE job_id = $1 AND fencing_token = $2 AND status = 'running'
			`, r.id, r.fencingToken)

			var nextStatus string
			var nextEvent string
			var errCode *string
			if r.status == StatusCancellationRequested {
				nextStatus = StatusCancelled
				nextEvent = events.TypeProcessingCancelled
				c := "cancelled"
				errCode = &c
			} else if r.attemptCount < r.maxAttempts {
				nextStatus = StatusRetryScheduled
				nextEvent = events.TypeProcessingFailed
				c := "lease_expired"
				errCode = &c
			} else {
				nextStatus = StatusFailed
				nextEvent = events.TypeProcessingFailed
				c := "lease_expired"
				errCode = &c
			}

			backoff := backoffDelay(r.attemptCount)
			_, err := tx.Exec(ctx, `
				UPDATE processing_jobs
				SET status = $2,
				    lease_owner = NULL,
				    lease_expires_at = NULL,
				    error_code = $3,
				    error_message = 'worker lease expired',
				    available_at = now() + $4::interval,
				    cancelled_at = CASE WHEN $2 = 'cancelled' THEN now() ELSE cancelled_at END,
				    updated_at = now()
				WHERE id = $1
			`, r.id, nextStatus, errCode, fmt.Sprintf("%d seconds", int(backoff.Seconds())))
			if err != nil {
				return err
			}
			_, err = tx.Exec(ctx, `
				INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
				VALUES ($1, $2, $3, $4, 'recovery', 'expired worker lease recovered')
			`, r.id, r.status, nextStatus, r.fencingToken)
			if err != nil {
				return err
			}
			if nextStatus == StatusFailed || nextStatus == StatusCancelled {
				msg := "worker lease expired"
				if err := insertResultOutbox(ctx, tx, nextEvent, r.workspaceID, r.projectID, r.id, r.correlationID, r.srcEv, events.ProcessingResultPayload{
					EngineJobID:      r.id,
					AssetID:          r.assetID,
					AssetVersionID:   derefUUID(r.assetVersionID),
					JobType:          r.jobType,
					ProcessorProfile: r.profile,
					ProcessorVersion: r.version,
					LogicalKey:       r.logicalKey,
					Status:           nextStatus,
					AttemptCount:     r.attemptCount,
					FencingToken:     r.fencingToken,
					ErrorCode:        errCode,
					ErrorMessage:     &msg,
				}); err != nil {
					return err
				}
			}
			recovered++
		}
		return nil
	})
	return recovered, err
}

// CompleteJob atomically marks a job succeeded (ONLY if workerID and fencingToken still match),
// records metadata/artifact, and writes the result event into engine_outbox_events.
func (s *Store) CompleteJob(ctx context.Context, j Job, artifact *ArtifactResult, meta *MetadataResult, durationMs int) error {
	return pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		var status string
		err := tx.QueryRow(ctx, `
			SELECT status FROM processing_jobs
			WHERE id = $1 AND lease_owner = $2 AND fencing_token = $3
			FOR UPDATE
		`, j.ID, j.LeaseOwner, j.FencingToken).Scan(&status)
		if errors.Is(err, pgx.ErrNoRows) {
			return ErrLeaseLost
		}
		if err != nil {
			return err
		}
		if status == StatusCancellationRequested {
			return s.cancelLocked(ctx, tx, j, "cancelled during completion race")
		}
		if status != StatusRunning {
			return ErrLeaseLost
		}

		var outKey, outMime, outSha *string
		var outBytes *int64
		var evArtifact *events.ResultArtifact
		if artifact != nil {
			outKey = &artifact.ObjectKey
			outMime = &artifact.MimeType
			outSha = &artifact.ChecksumSHA256
			outBytes = &artifact.ByteSize
			evArtifact = &events.ResultArtifact{
				EngineArtifactID: artifact.EngineArtifactID,
				ArtifactType:     artifact.ArtifactType,
				ObjectKey:        artifact.ObjectKey,
				ByteSize:         artifact.ByteSize,
				MimeType:         artifact.MimeType,
				ChecksumSHA256:   artifact.ChecksumSHA256,
				Width:            artifact.Width,
				Height:           artifact.Height,
				DurationMs:       artifact.DurationMs,
				Metadata:         artifact.Metadata,
			}
			metaJSON, _ := json.Marshal(artifact.Metadata)
			if len(metaJSON) == 0 {
				metaJSON = []byte("{}")
			}
			_, err = tx.Exec(ctx, `
				INSERT INTO processing_artifacts (
					id, job_id, workspace_id, project_id, asset_id, asset_version_id,
					artifact_type, processor_profile, processor_version,
					object_key, byte_size, mime_type, checksum_sha256,
					width, height, duration_ms, metadata, status
				) VALUES (
					$1, $2, $3, $4, $5, $6,
					$7, $8, $9,
					$10, $11, $12, $13,
					$14, $15, $16, $17, 'uploaded'
				)
				ON CONFLICT (asset_version_id, artifact_type, processor_profile, processor_version)
				DO UPDATE SET status = 'uploaded', updated_at = now()
			`, artifact.EngineArtifactID, j.ID, j.WorkspaceID, derefUUID(j.ProjectID), j.AssetID, derefUUID(j.AssetVersionID),
				artifact.ArtifactType, j.ProcessorProfile, j.ProcessorVersion,
				artifact.ObjectKey, artifact.ByteSize, artifact.MimeType, artifact.ChecksumSHA256,
				artifact.Width, artifact.Height, artifact.DurationMs, metaJSON)
			if err != nil {
				return err
			}
		}

		var evMeta map[string]any
		if meta != nil {
			evMeta = meta.ToMap()
			streamsJSON, _ := json.Marshal(meta.SanitizedStreams)
			if len(streamsJSON) == 0 {
				streamsJSON = []byte("[]")
			}
			_, err = tx.Exec(ctx, `
				INSERT INTO media_metadata (
					job_id, workspace_id, project_id, asset_version_id,
					container_format, duration_ms, byte_size, overall_bitrate,
					video_codec, audio_codec, width, height, pixel_format,
					frame_rate_num, frame_rate_den, avg_frame_rate,
					sample_rate, channel_count, stream_count, rotation,
					color_space, color_transfer, color_primaries,
					time_base, timecode, has_video, has_audio, is_vfr, sanitized_streams
				) VALUES (
					$1, $2, $3, $4,
					$5, $6, $7, $8,
					$9, $10, $11, $12, $13,
					$14, $15, $16,
					$17, $18, $19, $20,
					$21, $22, $23,
					$24, $25, $26, $27, $28, $29
				)
				ON CONFLICT (asset_version_id) DO UPDATE SET
					container_format = EXCLUDED.container_format,
					duration_ms = EXCLUDED.duration_ms,
					byte_size = EXCLUDED.byte_size,
					overall_bitrate = EXCLUDED.overall_bitrate,
					video_codec = EXCLUDED.video_codec,
					audio_codec = EXCLUDED.audio_codec,
					width = EXCLUDED.width,
					height = EXCLUDED.height,
					pixel_format = EXCLUDED.pixel_format,
					frame_rate_num = EXCLUDED.frame_rate_num,
					frame_rate_den = EXCLUDED.frame_rate_den,
					avg_frame_rate = EXCLUDED.avg_frame_rate,
					sample_rate = EXCLUDED.sample_rate,
					channel_count = EXCLUDED.channel_count,
					stream_count = EXCLUDED.stream_count,
					rotation = EXCLUDED.rotation,
					color_space = EXCLUDED.color_space,
					color_transfer = EXCLUDED.color_transfer,
					color_primaries = EXCLUDED.color_primaries,
					time_base = EXCLUDED.time_base,
					timecode = EXCLUDED.timecode,
					has_video = EXCLUDED.has_video,
					has_audio = EXCLUDED.has_audio,
					is_vfr = EXCLUDED.is_vfr,
					sanitized_streams = EXCLUDED.sanitized_streams,
					updated_at = now()
			`, j.ID, j.WorkspaceID, derefUUID(j.ProjectID), derefUUID(j.AssetVersionID),
				meta.ContainerFormat, meta.DurationMs, meta.ByteSize, meta.OverallBitrate,
				meta.VideoCodec, meta.AudioCodec, meta.Width, meta.Height, meta.PixelFormat,
				meta.FrameRateNum, meta.FrameRateDen, meta.AvgFrameRate,
				meta.SampleRate, meta.ChannelCount, meta.StreamCount, meta.Rotation,
				meta.ColorSpace, meta.ColorTransfer, meta.ColorPrimaries,
				meta.TimeBase, meta.Timecode, meta.HasVideo, meta.HasAudio, meta.IsVFR, streamsJSON)
			if err != nil {
				return err
			}
		}

		p100 := 100
		_, err = tx.Exec(ctx, `
			UPDATE processing_jobs
			SET status = 'succeeded',
			    progress_percent = 100,
			    completed_at = now(),
			    lease_owner = NULL,
			    lease_expires_at = NULL,
			    error_code = NULL,
			    error_message = NULL,
			    output_object_key = $2,
			    output_checksum_sha256 = $3,
			    output_byte_size = $4,
			    output_mime_type = $5,
			    updated_at = now()
			WHERE id = $1
		`, j.ID, outKey, outSha, outBytes, outMime)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			UPDATE processing_job_attempts
			SET status = 'succeeded', finished_at = now(), duration_ms = $3
			WHERE job_id = $1 AND fencing_token = $2 AND status = 'running'
		`, j.ID, j.FencingToken, durationMs)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
			VALUES ($1, 'running', 'succeeded', $2, $3, 'processing succeeded')
		`, j.ID, j.FencingToken, j.LeaseOwner)
		if err != nil {
			return err
		}

		return insertResultOutbox(ctx, tx, events.TypeProcessingCompleted, j.WorkspaceID, j.ProjectID, j.ID, j.CorrelationID, j.SourceEventID, events.ProcessingResultPayload{
			RequestID:        j.RequestID,
			EngineJobID:      j.ID,
			AssetID:          j.AssetID,
			AssetVersionID:   derefUUID(j.AssetVersionID),
			JobType:          j.JobType,
			ProcessorProfile: j.ProcessorProfile,
			ProcessorVersion: j.ProcessorVersion,
			LogicalKey:       j.LogicalKey,
			Status:           StatusSucceeded,
			ProgressPercent:  &p100,
			AttemptCount:     j.AttemptCount,
			FencingToken:     j.FencingToken,
			Artifact:         evArtifact,
			MediaMetadata:    evMeta,
		})
	})
}

func (s *Store) FailJob(ctx context.Context, j Job, errorCode, errorMessage string, isTransient bool, durationMs int) error {
	sanitized := events.SanitizeErrorMessage(errorMessage, 500)
	return pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		var status string
		err := tx.QueryRow(ctx, `
			SELECT status FROM processing_jobs
			WHERE id = $1 AND lease_owner = $2 AND fencing_token = $3
			FOR UPDATE
		`, j.ID, j.LeaseOwner, j.FencingToken).Scan(&status)
		if errors.Is(err, pgx.ErrNoRows) {
			return ErrLeaseLost
		}
		if err != nil {
			return err
		}
		if status == StatusCancellationRequested {
			return s.cancelLocked(ctx, tx, j, "cancelled after worker stopped")
		}

		nextStatus := StatusFailed
		var nextDelay time.Duration
		if isTransient && j.AttemptCount < j.MaxAttempts {
			nextStatus = StatusRetryScheduled
			nextDelay = backoffDelay(j.AttemptCount)
		}

		_, err = tx.Exec(ctx, `
			UPDATE processing_jobs
			SET status = $2,
			    lease_owner = NULL,
			    lease_expires_at = NULL,
			    error_code = $3,
			    error_message = $4,
			    available_at = now() + $5::interval,
			    updated_at = now()
			WHERE id = $1
		`, j.ID, nextStatus, errorCode, sanitized, fmt.Sprintf("%d seconds", int(nextDelay.Seconds())))
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			UPDATE processing_job_attempts
			SET status = 'failed', finished_at = now(), duration_ms = $3,
			    error_code = $4, error_message = $5, is_transient = $6
			WHERE job_id = $1 AND fencing_token = $2 AND status = 'running'
		`, j.ID, j.FencingToken, durationMs, errorCode, sanitized, isTransient)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
			VALUES ($1, $2, $3, $4, $5, $6)
		`, j.ID, status, nextStatus, j.FencingToken, j.LeaseOwner, errorCode)
		if err != nil {
			return err
		}

		evType := events.TypeProcessingFailed
		return insertResultOutbox(ctx, tx, evType, j.WorkspaceID, j.ProjectID, j.ID, j.CorrelationID, j.SourceEventID, events.ProcessingResultPayload{
			RequestID:        j.RequestID,
			EngineJobID:      j.ID,
			AssetID:          j.AssetID,
			AssetVersionID:   derefUUID(j.AssetVersionID),
			JobType:          j.JobType,
			ProcessorProfile: j.ProcessorProfile,
			ProcessorVersion: j.ProcessorVersion,
			LogicalKey:       j.LogicalKey,
			Status:           nextStatus,
			AttemptCount:     j.AttemptCount,
			FencingToken:     j.FencingToken,
			ErrorCode:        &errorCode,
			ErrorMessage:     &sanitized,
		})
	})
}

func (s *Store) CancelJob(ctx context.Context, j Job, reason string) error {
	return pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		return s.cancelLocked(ctx, tx, j, reason)
	})
}

func (s *Store) cancelLocked(ctx context.Context, tx pgx.Tx, j Job, reason string) error {
	_, err := tx.Exec(ctx, `
		UPDATE processing_jobs
		SET status = 'cancelled',
		    cancelled_at = now(),
		    lease_owner = NULL,
		    lease_expires_at = NULL,
		    error_code = 'cancelled',
		    error_message = $2,
		    updated_at = now()
		WHERE id = $1
	`, j.ID, events.SanitizeErrorMessage(reason, 500))
	if err != nil {
		return err
	}
	_, _ = tx.Exec(ctx, `
		UPDATE processing_job_attempts
		SET status = 'cancelled', finished_at = now(), error_code = 'cancelled'
		WHERE job_id = $1 AND fencing_token = $2 AND status = 'running'
	`, j.ID, j.FencingToken)
	_, err = tx.Exec(ctx, `
		INSERT INTO processing_job_histories (job_id, from_status, to_status, fencing_token, actor, reason)
		VALUES ($1, 'cancellation_requested', 'cancelled', $2, $3, $4)
	`, j.ID, j.FencingToken, j.LeaseOwner, events.SanitizeErrorMessage(reason, 500))
	if err != nil {
		return err
	}
	c := "cancelled"
	msg := events.SanitizeErrorMessage(reason, 500)
	return insertResultOutbox(ctx, tx, events.TypeProcessingCancelled, j.WorkspaceID, j.ProjectID, j.ID, j.CorrelationID, j.SourceEventID, events.ProcessingResultPayload{
		RequestID:        j.RequestID,
		EngineJobID:      j.ID,
		AssetID:          j.AssetID,
		AssetVersionID:   derefUUID(j.AssetVersionID),
		JobType:          j.JobType,
		ProcessorProfile: j.ProcessorProfile,
		ProcessorVersion: j.ProcessorVersion,
		LogicalKey:       j.LogicalKey,
		Status:           StatusCancelled,
		AttemptCount:     j.AttemptCount,
		FencingToken:     j.FencingToken,
		ErrorCode:        &c,
		ErrorMessage:     &msg,
	})
}

func (s *Store) ClaimOutboxBatch(ctx context.Context, publisherID string, limit int) ([]OutboxMessage, error) {
	if limit <= 0 || limit > 100 {
		limit = 25
	}
	var out []OutboxMessage
	err := pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		rows, err := tx.Query(ctx, `
			WITH candidates AS (
				SELECT id FROM engine_outbox_events
				WHERE (status = 'pending' AND available_at <= now())
				   OR (status = 'publishing' AND claim_expires_at < now())
				ORDER BY available_at ASC, created_at ASC
				LIMIT $1
				FOR UPDATE SKIP LOCKED
			)
			UPDATE engine_outbox_events e
			SET status = 'publishing',
			    claimed_by = $2,
			    claim_expires_at = now() + interval '60 seconds',
			    updated_at = now()
			FROM candidates c
			WHERE e.id = c.id
			RETURNING e.id, e.event_id, e.event_type, e.schema_version, e.workspace_id, e.project_id,
			          e.aggregate_type, e.aggregate_id, e.correlation_id, e.causation_id,
			          e.payload, e.occurred_at, e.retry_count, e.max_retries
		`, limit, publisherID)
		if err != nil {
			return err
		}
		defer rows.Close()
		for rows.Next() {
			var m OutboxMessage
			if err := rows.Scan(&m.ID, &m.EventID, &m.EventType, &m.SchemaVersion, &m.WorkspaceID, &m.ProjectID,
				&m.AggregateType, &m.AggregateID, &m.CorrelationID, &m.CausationID,
				&m.Payload, &m.OccurredAt, &m.RetryCount, &m.MaxRetries); err != nil {
				return err
			}
			out = append(out, m)
		}
		return rows.Err()
	})
	return out, err
}

func (s *Store) MarkOutboxPublished(ctx context.Context, id uuid.UUID) error {
	_, err := s.pool.Exec(ctx, `
		UPDATE engine_outbox_events
		SET status = 'published', published_at = now(), claimed_by = NULL, claim_expires_at = NULL, updated_at = now()
		WHERE id = $1
	`, id)
	return err
}

func (s *Store) MarkOutboxFailed(ctx context.Context, id uuid.UUID, retryCount, maxRetries int, errCode, errMsg string) error {
	status := "pending"
	delay := backoffDelay(retryCount + 1)
	if retryCount+1 >= maxRetries {
		status = "failed"
		delay = 0
	}
	_, err := s.pool.Exec(ctx, `
		UPDATE engine_outbox_events
		SET status = $2,
		    retry_count = retry_count + 1,
		    claimed_by = NULL,
		    claim_expires_at = NULL,
		    last_error_code = $3,
		    last_error_message = $4,
		    available_at = now() + $5::interval,
		    updated_at = now()
		WHERE id = $1
	`, id, status, errCode, events.SanitizeErrorMessage(errMsg, 480), fmt.Sprintf("%d seconds", int(delay.Seconds())))
	return err
}

func (s *Store) RecordDeadLetter(ctx context.Context, eventID *uuid.UUID, queueName, routingKey, reasonCode, errMsg string, sanitizedEnv json.RawMessage) error {
	if len(sanitizedEnv) == 0 {
		sanitizedEnv = json.RawMessage(`{}`)
	}
	_, err := s.pool.Exec(ctx, `
		INSERT INTO dead_letter_records (event_id, queue_name, routing_key, reason_code, error_message, sanitized_envelope)
		VALUES ($1, $2, $3, $4, $5, $6)
	`, eventID, queueName, routingKey, reasonCode, events.SanitizeErrorMessage(errMsg, 950), sanitizedEnv)
	return err
}

func (s *Store) Stats(ctx context.Context) (map[string]any, error) {
	counts := map[string]int64{}
	rows, err := s.pool.Query(ctx, `SELECT status, count(*) FROM processing_jobs GROUP BY status`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	for rows.Next() {
		var status string
		var cnt int64
		if err := rows.Scan(&status, &cnt); err != nil {
			return nil, err
		}
		counts[status] = cnt
	}
	var outboxPending int64
	_ = s.pool.QueryRow(ctx, `SELECT count(*) FROM engine_outbox_events WHERE status IN ('pending','publishing')`).Scan(&outboxPending)
	var dlqPending int64
	_ = s.pool.QueryRow(ctx, `SELECT count(*) FROM dead_letter_records WHERE status = 'pending'`).Scan(&dlqPending)
	return map[string]any{
		"jobs_by_status": counts,
		"outbox_pending": outboxPending,
		"dlq_pending":    dlqPending,
	}, nil
}

func insertResultOutbox(ctx context.Context, tx pgx.Tx, eventType string, workspaceID uuid.UUID, projectID *uuid.UUID, jobID, correlationID uuid.UUID, causationID *uuid.UUID, payload events.ProcessingResultPayload) error {
	evID := uuid.New()
	raw, err := json.Marshal(payload)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `
		INSERT INTO engine_outbox_events (
			event_id, event_type, schema_version, workspace_id, project_id,
			aggregate_type, aggregate_id, aggregate_version, correlation_id, causation_id,
			payload, status, occurred_at, available_at
		) VALUES (
			$1, $2, 1, $3, $4,
			'processing_job', $5, 1, $6, $7,
			$8, 'pending', now(), now()
		)
	`, evID, eventType, workspaceID, projectID, jobID, correlationID, causationID, raw)
	return err
}

func backoffDelay(attempt int) time.Duration {
	if attempt < 1 {
		attempt = 1
	}
	base := math.Min(float64(300), math.Pow(2, float64(attempt))*5)
	jitter := rand.Float64() * base * 0.25
	return time.Duration(base+jitter) * time.Second
}

func derefUUID(u *uuid.UUID) uuid.UUID {
	if u == nil {
		return uuid.Nil
	}
	return *u
}
