package events

import (
	"encoding/json"
	"errors"
	"fmt"
	"regexp"
	"strings"
	"time"

	"github.com/google/uuid"
)

const (
	MaxEnvelopeBytes = 256 * 1024 // 256 KiB hard cap per message
	MaxSchemaVersion = 2

	ProducerStudio = "cineku-studio"
	ProducerEngine = "cineku-engine"

	TypeProcessingRequested       = "media.processing.requested"
	TypeProcessingCancelRequested = "media.processing.cancel_requested"
	TypeProcessingStarted         = "media.processing.started"
	TypeProcessingProgress        = "media.processing.progress"
	TypeProcessingCompleted       = "media.processing.completed"
	TypeProcessingFailed          = "media.processing.failed"
	TypeProcessingCancelled       = "media.processing.cancelled"
	TypeDerivedArtifactAvailable  = "derived.artifact.available"
)

var (
	ErrEnvelopeTooLarge     = errors.New("event envelope exceeds max size")
	ErrInvalidEnvelope      = errors.New("invalid event envelope")
	ErrUnsupportedSchema    = errors.New("unsupported event schema version")
	ErrInvalidPayload       = errors.New("invalid event payload")
	validSourceObjectKeyRe  = regexp.MustCompile(`^workspaces/[0-9a-f-]+/projects/[0-9a-f-]+/objects/[0-9a-f-]+$`)
	validSHA256Re           = regexp.MustCompile(`^[a-f0-9]{64}$`)
	validDerivedObjectKeyRe = regexp.MustCompile(`^derived/[0-9a-f-]+/[0-9a-f-]+/[0-9a-f-]+/[a-z0-9_-]+/[0-9a-f-]+`)
	validAllowedJobTypes    = map[string]bool{
		"media_metadata":       true,
		"image_thumbnail":      true,
		"video_thumbnail":      true,
		"video_proxy":          true,
		"audio_waveform":       true,
		"analytics_projection": true,
	}
)

type Envelope struct {
	EventID          uuid.UUID       `json:"event_id"`
	EventType        string          `json:"event_type"`
	SchemaVersion    int             `json:"schema_version"`
	OccurredAt       time.Time       `json:"occurred_at"`
	Producer         string          `json:"producer,omitempty"`
	WorkspaceID      uuid.UUID       `json:"workspace_id"`
	ProjectID        *uuid.UUID      `json:"project_id"`
	CorrelationID    uuid.UUID       `json:"correlation_id"`
	CausationID      *uuid.UUID      `json:"causation_id,omitempty"`
	AggregateType    string          `json:"aggregate_type,omitempty"`
	AggregateID      uuid.UUID       `json:"aggregate_id"`
	AggregateVersion int             `json:"aggregate_version,omitempty"`
	Payload          json.RawMessage `json:"payload"`
}

type ProcessingRequestedPayload struct {
	RequestID            uuid.UUID `json:"request_id"`
	AssetID              uuid.UUID `json:"asset_id"`
	AssetVersionID       uuid.UUID `json:"asset_version_id"`
	JobType              string    `json:"job_type"`
	ProcessorProfile     string    `json:"processor_profile"`
	ProcessorVersion     string    `json:"processor_version"`
	LogicalKey           string    `json:"logical_key"`
	SourceObjectKey      string    `json:"source_object_key"`
	SourceChecksumSHA256 string    `json:"source_checksum_sha256"`
	SourceMimeType       string    `json:"source_mime_type"`
	SourceByteSize       int64     `json:"source_byte_size"`
	MaxAttempts          int       `json:"max_attempts"`
	IsReprocess          bool      `json:"is_reprocess,omitempty"`
	StorageReservationID *string   `json:"storage_reservation_id,omitempty"`
	ReservedBytes        int64     `json:"reserved_bytes,omitempty"`
	RequestedByUserID    *string   `json:"requested_by_user_id,omitempty"`
}

type CancelRequestedPayload struct {
	RequestID         uuid.UUID  `json:"request_id"`
	EngineJobID       *uuid.UUID `json:"engine_job_id,omitempty"`
	LogicalKey        string     `json:"logical_key"`
	Reason            *string    `json:"reason,omitempty"`
	RequestedByUserID *string    `json:"requested_by_user_id,omitempty"`
}

type ResultArtifact struct {
	EngineArtifactID uuid.UUID      `json:"engine_artifact_id"`
	ArtifactType     string         `json:"artifact_type"`
	ObjectKey        string         `json:"object_key"`
	ByteSize         int64          `json:"byte_size"`
	MimeType         string         `json:"mime_type"`
	ChecksumSHA256   string         `json:"checksum_sha256"`
	Width            *int           `json:"width,omitempty"`
	Height           *int           `json:"height,omitempty"`
	DurationMs       *int           `json:"duration_ms,omitempty"`
	Metadata         map[string]any `json:"metadata,omitempty"`
}

type ProcessingResultPayload struct {
	RequestID        *uuid.UUID      `json:"request_id"`
	EngineJobID      uuid.UUID       `json:"engine_job_id"`
	AssetID          *uuid.UUID      `json:"asset_id"`
	AssetVersionID   uuid.UUID       `json:"asset_version_id"`
	JobType          string          `json:"job_type"`
	ProcessorProfile string          `json:"processor_profile"`
	ProcessorVersion string          `json:"processor_version"`
	LogicalKey       string          `json:"logical_key"`
	Status           string          `json:"status"`
	ProgressPercent  *int            `json:"progress_percent"`
	AttemptCount     int             `json:"attempt_count"`
	FencingToken     int64           `json:"fencing_token"`
	ErrorCode        *string         `json:"error_code"`
	ErrorMessage     *string         `json:"error_message"`
	Artifact         *ResultArtifact `json:"artifact,omitempty"`
	MediaMetadata    map[string]any  `json:"media_metadata,omitempty"`
}

func ParseEnvelope(raw []byte) (Envelope, error) {
	if len(raw) == 0 {
		return Envelope{}, fmt.Errorf("%w: empty body", ErrInvalidEnvelope)
	}
	if len(raw) > MaxEnvelopeBytes {
		return Envelope{}, ErrEnvelopeTooLarge
	}
	var env Envelope
	if err := json.Unmarshal(raw, &env); err != nil {
		return Envelope{}, fmt.Errorf("%w: %v", ErrInvalidEnvelope, err)
	}
	if env.EventID == uuid.Nil || env.WorkspaceID == uuid.Nil || env.AggregateID == uuid.Nil {
		return Envelope{}, fmt.Errorf("%w: missing required uuid identifier", ErrInvalidEnvelope)
	}
	if strings.TrimSpace(env.EventType) == "" || len(env.EventType) > 120 {
		return Envelope{}, fmt.Errorf("%w: invalid event_type", ErrInvalidEnvelope)
	}
	if env.SchemaVersion < 1 || env.SchemaVersion > MaxSchemaVersion {
		return Envelope{}, fmt.Errorf("%w: version %d", ErrUnsupportedSchema, env.SchemaVersion)
	}
	if env.OccurredAt.IsZero() {
		return Envelope{}, fmt.Errorf("%w: missing occurred_at", ErrInvalidEnvelope)
	}
	if env.CorrelationID == uuid.Nil {
		env.CorrelationID = env.EventID
	}
	if env.AggregateVersion <= 0 {
		env.AggregateVersion = 1
	}
	if len(env.Payload) == 0 {
		env.Payload = json.RawMessage(`{}`)
	}
	return env, nil
}

func ValidateSourceObjectKey(key string) bool {
	return validSourceObjectKeyRe.MatchString(key) && !strings.Contains(key, "..")
}

func ValidateDerivedObjectKey(key string) bool {
	return validDerivedObjectKeyRe.MatchString(key) && !strings.Contains(key, "..")
}

func ValidateProcessingRequested(raw json.RawMessage) (ProcessingRequestedPayload, error) {
	var p ProcessingRequestedPayload
	if err := json.Unmarshal(raw, &p); err != nil {
		return p, fmt.Errorf("%w: %v", ErrInvalidPayload, err)
	}
	if p.RequestID == uuid.Nil || p.AssetID == uuid.Nil || p.AssetVersionID == uuid.Nil {
		return p, fmt.Errorf("%w: missing required asset/request identifiers", ErrInvalidPayload)
	}
	if !validAllowedJobTypes[p.JobType] {
		return p, fmt.Errorf("%w: unsupported job_type %q", ErrInvalidPayload, p.JobType)
	}
	if strings.TrimSpace(p.LogicalKey) == "" || len(p.LogicalKey) > 256 {
		return p, fmt.Errorf("%w: invalid logical_key", ErrInvalidPayload)
	}
	if !ValidateSourceObjectKey(p.SourceObjectKey) {
		return p, fmt.Errorf("%w: forbidden source_object_key", ErrInvalidPayload)
	}
	if !validSHA256Re.MatchString(strings.ToLower(p.SourceChecksumSHA256)) {
		return p, fmt.Errorf("%w: invalid source_checksum_sha256", ErrInvalidPayload)
	}
	p.SourceChecksumSHA256 = strings.ToLower(p.SourceChecksumSHA256)
	if strings.TrimSpace(p.ProcessorProfile) == "" {
		p.ProcessorProfile = "default"
	}
	if strings.TrimSpace(p.ProcessorVersion) == "" {
		p.ProcessorVersion = "1.0.0"
	}
	if p.MaxAttempts <= 0 {
		p.MaxAttempts = 3
	}
	if p.MaxAttempts > 20 {
		p.MaxAttempts = 20
	}
	return p, nil
}

func ValidateCancelRequested(raw json.RawMessage) (CancelRequestedPayload, error) {
	var p CancelRequestedPayload
	if err := json.Unmarshal(raw, &p); err != nil {
		return p, fmt.Errorf("%w: %v", ErrInvalidPayload, err)
	}
	if p.RequestID == uuid.Nil || strings.TrimSpace(p.LogicalKey) == "" {
		return p, fmt.Errorf("%w: missing request_id or logical_key", ErrInvalidPayload)
	}
	return p, nil
}

func SanitizeErrorMessage(msg string, maxLen int) string {
	msg = strings.TrimSpace(msg)
	// Strip potential secret patterns / query strings from URLs
	if idx := strings.Index(msg, "X-Amz-Signature="); idx >= 0 {
		msg = msg[:idx] + "[redacted]"
	}
	if len(msg) > maxLen {
		return msg[:maxLen]
	}
	return msg
}
