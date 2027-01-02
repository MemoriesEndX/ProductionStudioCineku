package analytics

import (
	"context"
	"encoding/json"
	"fmt"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/events"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

const (
	ProjectionName    = "project_activity_metrics"
	ProjectionVersion = 1
)

type Projector struct {
	pool *pgxpool.Pool
}

func NewProjector(pool *pgxpool.Pool) *Projector {
	return &Projector{pool: pool}
}

// HandleEvent idempotently projects Studio domain events into project_metric_projections.
// Safe against duplicate and out-of-order delivery via processed_events deduplication.
func (p *Projector) HandleEvent(ctx context.Context, env events.Envelope) (bool, error) {
	if env.ProjectID == nil {
		return false, nil
	}
	group, key := classifyEvent(env.EventType)
	if group == "" {
		return false, nil
	}

	applied := false
	err := pgx.BeginFunc(ctx, p.pool, func(tx pgx.Tx) error {
		tag, err := tx.Exec(ctx, `
			INSERT INTO processed_events (event_id, event_type, schema_version, workspace_id, project_id, correlation_id, producer, outcome, metadata)
			VALUES ($1, $2, $3, $4, $5, $6, 'cineku-studio', 'accepted', $7)
			ON CONFLICT (event_id) DO NOTHING
		`, env.EventID, env.EventType, env.SchemaVersion, env.WorkspaceID, env.ProjectID, env.CorrelationID, mustJSON(map[string]any{"projection": ProjectionName}))
		if err != nil {
			return err
		}
		if tag.RowsAffected() == 0 {
			return nil
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO project_metric_projections (workspace_id, project_id, metric_group, metric_key, metric_value, unit, last_event_id, last_event_at, updated_at)
			VALUES ($1, $2, $3, $4, 1, 'count', $5, $6, now())
			ON CONFLICT (workspace_id, project_id, metric_group, metric_key)
			DO UPDATE SET
				metric_value = project_metric_projections.metric_value + 1,
				last_event_id = CASE WHEN EXCLUDED.last_event_at >= COALESCE(project_metric_projections.last_event_at, '-infinity'::timestamptz)
				                     THEN EXCLUDED.last_event_id ELSE project_metric_projections.last_event_id END,
				last_event_at = GREATEST(COALESCE(project_metric_projections.last_event_at, '-infinity'::timestamptz), EXCLUDED.last_event_at),
				updated_at = now()
		`, env.WorkspaceID, *env.ProjectID, group, key, env.EventID, env.OccurredAt)
		if err != nil {
			return err
		}

		_, err = tx.Exec(ctx, `
			INSERT INTO analytics_projection_checkpoints (projection_name, projection_version, last_event_id, last_event_at, processed_count, updated_at)
			VALUES ($1, $2, $3, $4, 1, now())
			ON CONFLICT (projection_name)
			DO UPDATE SET
				processed_count = analytics_projection_checkpoints.processed_count + 1,
				last_event_id = CASE WHEN EXCLUDED.last_event_at >= COALESCE(analytics_projection_checkpoints.last_event_at, '-infinity'::timestamptz)
				                     THEN EXCLUDED.last_event_id ELSE analytics_projection_checkpoints.last_event_id END,
				last_event_at = GREATEST(COALESCE(analytics_projection_checkpoints.last_event_at, '-infinity'::timestamptz), EXCLUDED.last_event_at),
				updated_at = now()
		`, ProjectionName, ProjectionVersion, env.EventID, env.OccurredAt)
		if err != nil {
			return err
		}
		applied = true
		return nil
	})
	return applied, err
}

func classifyEvent(eventType string) (string, string) {
	switch eventType {
	case "task.created":
		return "tasks", "created"
	case "task.status_changed", "task.completed":
		return "tasks", "status_changes"
	case "shooting.take_logged":
		return "shooting", "takes_logged"
	case "shooting.day_completed":
		return "shooting", "days_completed"
	case "postproduction.version_submitted":
		return "postproduction", "versions_submitted"
	case "postproduction.version_approved":
		return "postproduction", "versions_approved"
	case "asset.version_created":
		return "assets", "versions_created"
	case "asset.archived":
		return "assets", "archived"
	case "asset.purged":
		return "assets", "purged"
	case "media.processing.completed":
		return "processing", "completed"
	case "media.processing.failed":
		return "processing", "failed"
	default:
		return "", ""
	}
}

func mustJSON(v any) []byte {
	b, err := json.Marshal(v)
	if err != nil {
		panic(fmt.Sprintf("marshal json: %v", err))
	}
	return b
}
