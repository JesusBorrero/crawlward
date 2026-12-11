# Crawlward

See which AI companies read your site, which ones send readers back, and decide who gets in.

- Spec: [docs/SPEC-v2.md](docs/SPEC-v2.md) · Tickets: [docs/tickets](docs/tickets/README.md)

## Development

Requires Node 24+ and Docker (for the WordPress test environment). pnpm comes through corepack:

```powershell
corepack enable
pnpm install
pnpm lint; pnpm typecheck; pnpm test; pnpm build
```

Before calling work done, run everything, PHP included (Docker Desktop must be running):

```powershell
pnpm verify
```

If `corepack enable` is not permitted, prefix commands with `corepack` (e.g. `corepack pnpm install`).
