# Working on CineKU Production Studio

CineKU is a film production SaaS for filmmakers and their teams. Inspect the current files, Git status, remotes and docs/development/PROGRESS.md before editing. Preserve working functionality and user files. Never overwrite unrelated changes. Work on one approved phase at a time. Never advance automatically. Phase 3 covers authentication, workspace administration and RBAC. Wait for explicit approval before merging or starting Phase 4.

## Boundaries

- apps/api owns transactional logic, authorization and workspace isolation. Follow Laravel conventions, inject dependencies, validate input, enforce policies, keep controllers small, run Pint and Pest. Never bypass authorization.
- apps/web uses Vue 3, strict TypeScript, script setup, Composition API, Pinia, Router and translated UI. Use the shared Axios client and relative gateway URLs. Handle loading and failures. Use Indonesian by default, English fallback, IDR and Asia/Jakarta for workspace display.
- services/production-engine uses Gin, pgx, slog and request contexts. Reserve Go for asynchronous and computational workloads. Propagate cancellation and timeouts. Never write Laravel tables from Go or give Go the studio role.
- PostgreSQL stores UTC timestamps. Scope all future tenant operations to the authorized workspace. Prefer UUIDs for future business entities and exact decimal or integer minor-unit money. Use migrations in the owning service.
- packages/contracts owns versioned JSON REST and event schemas. Update contracts with endpoint changes. Only infrastructure/nginx is public. No credentials in source, logs, VITE variables or responses. Never expose secrets.

## Delivery

Always add relevant automated tests and update documentation, changelog and progress. Run scripts/dev.mjs lint, test and health with Node, Playwright through Nginx, gofmt, vet and builds. Record actual outcomes and blockers. Never invent test results or present placeholders as finished work. Review staged files including lockfiles. Preserve remote history, use topic branches after initial main, never force push. Never run destructive operations without explicit approval. Never delete user files without approval.
