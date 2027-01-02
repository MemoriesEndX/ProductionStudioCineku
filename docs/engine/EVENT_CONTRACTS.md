# Event Contracts & Compatibility

Versioned JSON Schemas live in `packages/contracts/events/`:

- `envelope.schema.json` (v1 baseline)
- `envelope.v2.schema.json` (v2 envelope adding `producer`, `causation_id`, `aggregate_type`, `aggregate_version`)
- `media.processing.requested.schema.json`
- `media.processing.result.schema.json`
- `media.processing.cancel_requested.schema.json`

## Rules

- All timestamps are UTC (`Z`).
- Maximum message size is 256 KiB (`events.MaxEnvelopeBytes`).
- Envelopes strictly exclude credentials, presigned URLs, private contact details, raw screenplay text, and confidential financial data.
- Producers and consumers validate schema version (`1..2`), required UUID identifiers, and object key patterns (`workspaces/...` for sources, `derived/...` for outputs).
- Invalid or unsupported messages are recorded in `dead_letter_records` and rejected without infinite requeue loops.
