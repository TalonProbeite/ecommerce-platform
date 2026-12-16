# DEMO seeds

Seeds are explicit commands, separate from migrations and application startup.
They require a running stack with migrations already applied.

## Global stack

Run from the repository root after starting the global stack:

```sh
make seed-auth
make seed-notification
make seed-catalog
make seed-recommendation
make seed-order
make seed-search
make seed-analytics
make seed              # auth + notification + catalog + recommendation + order + search + analytics
```

All seven targets use the root `docker-compose.yaml`, so they seed the running
global stack and the database configured in each service's `.env`. The order
seeder writes the DEMO product snapshots required for checkout, so orders can be
created for seeded catalog products without waiting for RabbitMQ events. The
search seeder upserts the same DEMO products into Meilisearch. The recommendation
seeder writes the same DEMO products into pgvector together with precomputed
Gemini embeddings, so AI recommendations work immediately after seeding. The
analytics seeder writes DEMO user, order, and search events into ClickHouse, so
the analytics dashboard is populated immediately.

## Isolated local stacks

```sh
make -C services/auth seed
make -C services/notification seed
make -C services/catalog seed
make -C services/recommendation seed
make -C services/order seed
make -C services/search seed
make -C services/analytics seed
```

These commands use each service's `docker-compose.local.yaml`. To target another
Compose stack, pass `COMPOSE_FILE=/absolute/path/to/compose.yaml`.
No host PostgreSQL/MongoDB client or Go compiler is required.
MongoDB database name comes from `MONGO_DB` inside the database container
(default `shop_notifications`), matching the service Compose configuration.

## Search index

`make seed-search` builds the seeder from the search service Docker image and
upserts 216 DEMO products into the `products` Meilisearch index. Product,
category, and store identifiers are UUIDv5 values generated from the same
deterministic namespace and keys as the catalog seeder, so search results point
at the same catalog entities. Each document also carries the `main_image_url`
of the deterministic DEMO main image written by the catalog seeder; override
the public media base with `CATALOG_MEDIA_PUBLIC_URL` when the catalog uses a
different CDN URL. The seeder applies the search index settings and uses
document upserts, so repeated runs are idempotent. It refuses to run when
`APP_ENV=production`.

## Recommendation projections

`make seed-recommendation` writes 216 DEMO product projections into
`product_projections` using the same deterministic product and store UUIDv5
values as the catalog seeder. Names, descriptions, hourly prices, deposits, and
availability match the catalog DEMO data, and `available` is set from the seeded
stock quantity. Each projection is written with `embedding_hash`,
`embedding_model`, `search_text`, and a precomputed 768-dimensional Gemini
embedding from `database/seeders/data/demo_product_embeddings.json.gz`, so the
recommendation chat can search the seeded products immediately without waiting
for RabbitMQ catalog events or calling an external API during seeding. The
seeder is idempotent, restores soft-deleted DEMO projections, and refuses to run
when `APP_ENV=production`. If DEMO product text changes, regenerate the vector
fixture with the configured Gemini embedding model.

## Analytics events

`make seed-analytics` writes 28 user registrations, 36 orders (21 paid, 9
cancelled, 6 created only) and 56 search events into ClickHouse. All events use
deterministic UUIDv5 identifiers and timestamps relative to the seed run within
the last seven days, so the default dashboard range is populated immediately.
Store IDs are the same deterministic UUIDv5 values as the catalog DEMO stores,
so store filters match seeded catalog data. The seeder uses `ReplacingMergeTree`
event IDs, making repeated runs idempotent. It refuses to run when
`APP_ENV=production`. Apply the ClickHouse schema first with
`make -C services/analytics migrate`; in the global stack the
`analytics-migrate` service already does this on startup.

## Accounts

All eight new accounts use password `admin123` (bcrypt, cost 10).

| Email | Role | Active | Email verified |
| --- | --- | --- | --- |
| analyst1@shop.local | analyst | yes | yes |
| analyst2@shop.local | analyst | yes | yes |
| customer1@shop.local | customer | yes | yes |
| customer2@shop.local | customer | yes | yes |
| customer3@shop.local | customer | yes | yes |
| customer4@shop.local | customer | yes | yes |
| unverified@shop.local | customer | yes | no |
| blocked@shop.local | customer | no | yes |

Each account has a profile. The blocked account cannot log in. The unverified
account can log in and request email verification through the normal flow.
Notification history endpoints require an admin or analyst; customers cannot
read this audit history. Existing `admin@shop.local` is left untouched.

Auth inserts users and their profiles in one transaction. Existing users are
skipped by ID/email, and their password, role, status and profile are preserved.
Redis sessions, verification codes and OAuth identities are created by normal
application flows rather than seeded.

## Notification history

The seed inserts 22 email audit records for the same eight email addresses:
16 successful sends and six failed first attempts. Six of the successful sends
are second attempts after those failures. Each account has welcome and email
verification history. A delivered verification email does not imply that the
user completed verification, so `unverified@shop.local` remains unverified.

Payloads follow the actual event contracts. Verification codes are empty, as in
the notification handler. Failed records include an SMTP error; successful
records omit it. Dates are BSON dates, initially about 12–13 days before seeding,
following account creation 14 days earlier. Object IDs are stable. `$setOnInsert`
keeps existing records and their original dates unchanged on repeated runs.

These are simulated audit entries. Seeding does not send mail or publish events.
No fictitious orders or unsupported notification types are created.
