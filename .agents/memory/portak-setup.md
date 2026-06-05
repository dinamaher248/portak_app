---
name: Portak stack & setup
description: Key architectural decisions, build quirks, and Replit-specific fixes for the Portak logistics app.
---

# Portak — Durable Setup Notes

## Architecture
- Flutter 3.32.0 (Nix: `flutter`) frontend compiled to `build/web`
- Node.js/Express backend on port 3001 (`cd server && node src/server.js`)
- Flutter web served by `serve_web.js` on port 5000 (Replit webview requires port 5000)
- PostgreSQL via `DATABASE_URL` env var; schema auto-migrates + seeds on server start

## Replit-specific: API URL from Flutter web
Flutter web (port 5000) must call the API at port 3001. Since Replit embeds ports in subdomains (`slug-5000.user.replit.dev`), `ApiService.resolveApiUrl()` replaces `-XXXX.` with `-3001.` in the hostname using a regex. This is in `lib/services/api_service.dart`.

**Why:** `http://0.0.0.0:3001` and `localhost:3001` don't resolve from the browser in Replit's proxy environment. `Uri.base` gives the current page origin, and the port is in the subdomain.

## Rebuild Flutter web
```
flutter build web --release
```
Then restart the `Portak Web` workflow (node serve_web.js). No `--web-renderer` flag needed (Flutter 3.22+ removed it).

## express-validator quirk
Use `.isLength({ min: N, max: N })` not `.length(N)` — the latter is not a validator chain method.

## Express 5 / path-to-regexp
Bare `app.get('*', ...)` causes `PathError: Missing parameter name` with newer path-to-regexp. Use `app.use(...)` for catch-all routes.

## Seeded credentials
- Admin: `+249000000001` / `Admin@1234`
- Customs Agent: `+249000000002` / `Agent@1234`
- Driver: `+249000000003` / `Driver@1234`
- Customer: `+249000000004` (OTP-based)

## Workflows
- `Portak API` — console, port 3001 — `cd server && node src/server.js`
- `Portak Web` — webview, port 5000 — `node serve_web.js`
