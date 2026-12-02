@AGENTS.md

## Reading the bundled Next.js docs in this project
`node_modules/` is a Docker named volume, so `frontend/node_modules/` is EMPTY on the Windows host.
Do not conclude the docs are missing: read them through the container, from the project root:

```bash
docker compose exec frontend ls node_modules/next/dist/docs/
docker compose exec frontend cat node_modules/next/dist/docs/<path-to-guide>.md
```
