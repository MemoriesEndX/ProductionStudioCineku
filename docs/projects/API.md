# Project Management API

Seluruh endpoint berada di bawah `/api/v1/workspaces/{workspace}` dengan middleware `auth:sanctum`, `Eligible`, `verified`, dan `ResolveWorkspace`. Kontrak lengkap tersedia di `packages/contracts/openapi/studio.yaml`.

- `GET /projects`, `GET /projects/summary`, `POST /projects`
- `GET /projects/{project}`, `PATCH /projects/{project}`
- `POST /projects/{project}/transition`, `POST /projects/{project}/archive`, `POST /projects/{project}/restore`
- `GET /projects/{project}/settings`, `PATCH /projects/{project}/settings`
- `GET /projects/{project}/members`, `GET /projects/{project}/members/candidates`, `POST /projects/{project}/members`, `PATCH /projects/{project}/members/{member}`, `DELETE /projects/{project}/members/{member}`
- `GET /projects/{project}/phases`, `POST /projects/{project}/phases`, `PUT /projects/{project}/phases/reorder`, `PATCH /projects/{project}/phases/{phase}`, `DELETE /projects/{project}/phases/{phase}`
- `GET /projects/{project}/milestones`, `POST /projects/{project}/milestones`, `GET /projects/{project}/milestones/{milestone}`, `PATCH /projects/{project}/milestones/{milestone}`, `DELETE /projects/{project}/milestones/{milestone}`
- `GET /project-tags`, `POST /project-tags`, `PATCH /project-tags/{tag}`, `DELETE /project-tags/{tag}`, `PUT /projects/{project}/tags`
- `GET /projects/{project}/status-history`, `GET /projects/{project}/activity`
