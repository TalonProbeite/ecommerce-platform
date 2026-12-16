# Rentify development workflow

`RENTIFY_MASTER_SPEC.md` keeps the complete product/API specification.

Use phases in order:
1. `01-foundation.md`
2. `02-auth.md`
3. `03-catalog.md`
4. `04-checkout.md`
5. `05-profile.md`
6. `06-admin.md`
7. `07-notifications.md`
8. `08-integration-hardening.md`
9. `09-visual-qa.md`

In Antigravity, run one phase at a time. Ask the agent to read the phase file, implement only that phase, test it, and stop.

## Frontend API modes

Run the existing mocks:

```sh
pnpm dev:mock
```

Configure REAL transport:

```sh
cp .env.real.local.example .env.real.local
# Set VITE_API_URL in .env.real.local to your actual backend origin.
pnpm dev:real
```

`VITE_API_MODE=mock` always selects the existing mock adapter, even if an API URL is set. `VITE_API_MODE=real` uses native fetch requests with `credentials: 'include'` and requires a valid HTTP(S) `VITE_API_URL`. A missing or invalid URL stops Vite with a configuration error. HTTP and network failures never switch REAL to mocks. Restart Vite after changing environment files.

`--mode mock` and `--mode real` select the corresponding API mode when `VITE_API_MODE` is absent, even without `.env.mock` or `.env.real`. An explicit `VITE_API_MODE` takes precedence, following Vite's environment-file/process precedence. Startup validation and the browser bundle use the same effective mode. `.env.real.local` is ignored by Git. All `VITE_*` values are public browser configuration: do not put secrets in them. No backend address is supplied implicitly: the supplied `.env.real.local.example` uses `https://localhost` only as a local-development example. Configure only the backend origin, without paths, query parameters, fragments or URL credentials. Paths already contain `/auth/api` or `/notification/api`; an additional base path would duplicate service prefixes. Invalid origins are rejected.

Plain `pnpm dev` and `pnpm build` retain the previous behavior when `VITE_API_MODE` is unset: mocks without `VITE_API_URL`, network requests when it is configured. Select a build mode explicitly with `pnpm build --mode mock` or `pnpm build --mode real` (the latter also requires `VITE_API_URL`).

## AI gear finder

`/ai-finder` is a protected route available to any signed-in role. It lets a user pick one store and chat with Rentify AI; the service request body sends `message`, `store_id`, an optional `conversation_id` and `limit`, and the page renders `conversation_id`, `answer`, `extracted_filters` and `products`. The UI links results to the internal equipment detail route, shows hourly price/deposit/availability, and resets the conversation when the store changes.

- MOCK mode uses local store fixtures and simulated catalog matches, so the page works with `pnpm dev:mock`.
- Global REAL mode calls `${VITE_API_URL}/recommendation/recommendations/chat`.
- Local REAL mode defaults to `https://localhost:8447/recommendations/chat`; override with `NEXT_PUBLIC_RECOMMENDATION_BASE_URL`.
- The recommendation response has no image or category fields, so result cards use a branded placeholder rather than inventing metadata.
- Production assumes the recommendation service is same-origin behind the gateway. A local frontend on `:3000` calling the service directly needs CORS enabled on that service or a development proxy.
- The required `HttpOnly` session cookie means requests use the shared credentialed service transport and its centralized 401 refresh behavior.

## Current REAL application contract — 2026-10-20

These contracts describe the application delivered across the foundation and application PRs; this foundation branch alone does not contain the routed application or its service modules yet.

REAL uses the documented auth, registration, email, profile mutation, password, logout and admin endpoints. Requests are mapped separately from legacy mock payloads. Login and registration return a direct `UserProfile`, which is mapped and stored immediately without a follow-up profile GET. Message-only responses are validated before showing success. No failed REAL request falls back to mocks.

Email verification is optional: registration authenticates the user and enters the application without sending a code or forcing an OTP step. An explicit action in the profile sends `POST /auth/api/private/email/send-verification` **without a body**, then opens `/verify-email`. Direct visits offer **Send code** without automatically sending email. The OTP request sends only `{ code: payload.code.trim() }` to `POST /auth/api/private/email/verify`, preserving case and requiring exactly ten characters. Resending uses the same send-verification endpoint with a cooldown; the former `/email/resend` flow is superseded. After verification, the existing session is retained and the user can return to the profile. Logout also sends no body.

Refresh uses `POST /auth/api/refresh`, shares one in-flight refresh across concurrent failures (including late 401s from requests made before a completed refresh), and retries each request once. Only refresh/retry 401 expires local authentication; 403, server/network errors and cancellation remain visible without declaring the session expired. Password success ends local authentication; logout clears local state even if the server cannot confirm logout. OAuth uses full browser navigation to `/auth/api/oauth/google` at the configured REAL origin. Google sign-in buttons, including the Google demo-account button, are disabled in MOCK; no localhost OAuth request is attempted.

Authenticated focus/60-second session checks use silent, deduplicated profile revalidation: they do not switch the store to loading or unmount protected forms. Transient failures retain the current user for a later retry; confirmed refresh/retry 401 still expires the session. A REAL profile save also reads the updated profile without unmounting the page, and reports read failures without discarding the current user or form draft. Older responses cannot overwrite a later profile mutation or logout.

The root route has an application-shell error screen for failed page loads, including stale lazy chunks after deployment. **Reload page** reloads the document to obtain the current assets; **Back to home** provides a full-navigation recovery path.

REAL profiles are mapped from the backend `UserProfile` contract, including role,
verification and `is_oauth`. Invalid responses produce a visible schema error;
network/session failures remain retryable. Google callbacks redirect to public
`/oauth/success` or `/register/complete`. The completion page reads
`GET /auth/api/oauth/profile` using the HttpOnly registration cookie, then submits
the existing completion API. JavaScript never accesses cookies or Google tokens.

Notification list and detail reads work in REAL through the shared credentialed
client: `GET /notification/api/private/notifications` returns an array of records,
and `GET /notification/api/private/notifications/:id` returns one record. Filters
use `limit`/`offset`, omit empty values, serialize dates as RFC3339 and reset the
offset on filter changes. There is no backend total: a full page enables Next,
which may lead to an empty final page. An API limit of zero uses the backend
default of 100. Catalog remains demo data in REAL;
live reservation, checkout, order history, analytics and listing mutations are
unavailable. MOCK retains existing local business flows; real Google OAuth
requires a configured backend and Google client.

See the dated updates in [REAL integration audit](real-api-integration.md) for current contracts and verification evidence; its original endpoint matrix and blocker list are historical. The [Phase 09 report](phases/09-visual-qa-report.md) records an earlier code-only QA pass, not a current claim that no browser checks ever ran. Actual backend availability and cookie/TLS/OAuth behavior are not certified by fixtures.

Verify adapter selection and REAL HTTP, network errors, and refresh handling with:

```sh
node scripts/api-modes.test.mjs
node scripts/integration-hardening.test.mjs
node scripts/real-integration.test.mjs
node --test --test-concurrency=1 scripts/*.test.mjs
```

The REAL transport test uses a temporary local HTTP fixture, not the actual backend.

### Development host allowlist

Vite listens on `0.0.0.0` for container/LAN development with an explicit
`localhost` hostname allowlist (Vite also permits IP addresses and `.localhost`).
For a custom development hostname you control, set
`__VITE_ADDITIONAL_SERVER_ALLOWED_HOSTS=dev.example.test` in the process environment.
Never enable `allowedHosts: true`.

### Shared agent instructions

Root and frontend `CLAUDE.md` files link to their respective `AGENTS.md`.
The `.claude/skills`, `.claude/rules` and `.claude/mcp_config.json` symlinks
reference the existing `frontend/.agents` infrastructure; the corresponding
frontend links reference `.agents` directly. Update the original files so both
agents see the same instructions. `mcp_config.json` remains a shared reference;
it does not automatically configure Claude Code MCP servers.
