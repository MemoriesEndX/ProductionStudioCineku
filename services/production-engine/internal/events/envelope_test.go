package events

import (
	"bytes"
	"encoding/json"
	"errors"
	"testing"
	"time"

	"github.com/google/uuid"
)

func TestParseEnvelopeValidAndInvalid(t *testing.T) {
	wsID := uuid.New()
	projID := uuid.New()
	evID := uuid.New()
	aggID := uuid.New()
	corrID := uuid.New()

	raw, _ := json.Marshal(map[string]any{
		"event_id":       evID.String(),
		"event_type":     TypeProcessingRequested,
		"schema_version": 2,
		"occurred_at":    time.Now().UTC().Format(time.RFC3339),
		"producer":       ProducerStudio,
		"workspace_id":   wsID.String(),
		"project_id":     projID.String(),
		"correlation_id": corrID.String(),
		"aggregate_type": "media_processing_request",
		"aggregate_id":   aggID.String(),
		"payload":        map[string]any{"ok": true},
	})
	env, err := ParseEnvelope(raw)
	if err != nil {
		t.Fatalf("expected valid envelope, got %v", err)
	}
	if env.EventID != evID || env.WorkspaceID != wsID {
		t.Fatal("envelope identifiers mismatch")
	}

	// Unsupported schema version
	badVer, _ := json.Marshal(map[string]any{
		"event_id":       evID.String(),
		"event_type":     TypeProcessingRequested,
		"schema_version": 99,
		"occurred_at":    time.Now().UTC().Format(time.RFC3339),
		"workspace_id":   wsID.String(),
		"aggregate_id":   aggID.String(),
		"payload":        map[string]any{},
	})
	if _, err := ParseEnvelope(badVer); !errors.Is(err, ErrUnsupportedSchema) {
		t.Fatalf("expected ErrUnsupportedSchema, got %v", err)
	}

	// Oversized envelope
	huge := bytes.Repeat([]byte("a"), MaxEnvelopeBytes+10)
	if _, err := ParseEnvelope(huge); !errors.Is(err, ErrEnvelopeTooLarge) {
		t.Fatalf("expected ErrEnvelopeTooLarge, got %v", err)
	}
}

func TestValidateObjectKeysAndPayloadSecurity(t *testing.T) {
	ws := uuid.New().String()
	proj := uuid.New().String()
	obj := uuid.New().String()
	validSrc := "workspaces/" + ws + "/projects/" + proj + "/objects/" + obj
	if !ValidateSourceObjectKey(validSrc) {
		t.Fatal("expected valid source object key")
	}
	for _, bad := range []string{
		"staging/" + ws + "/x",
		"workspaces/" + ws + "/../etc/passwd",
		"http://evil.example/video.mp4",
		"file:///etc/passwd",
		"workspaces/" + ws + "/projects/" + proj + "/objects/$(rm -rf /)",
	} {
		if ValidateSourceObjectKey(bad) {
			t.Fatalf("expected forbidden source key: %s", bad)
		}
	}

	validDerived := "derived/" + ws + "/" + proj + "/" + obj + "/proxy_720p/" + uuid.New().String() + ".mp4"
	if !ValidateDerivedObjectKey(validDerived) {
		t.Fatal("expected valid derived object key")
	}
	if ValidateDerivedObjectKey("workspaces/" + ws + "/projects/" + proj + "/objects/" + obj) {
		t.Fatal("derived key validator must reject original workspaces/ key")
	}

	if got := SanitizeErrorMessage("GET https://minio/x?X-Amz-Signature=secret123", 200); got != "GET https://minio/x?[redacted]" {
		t.Fatalf("signature not redacted: %s", got)
	}
}
