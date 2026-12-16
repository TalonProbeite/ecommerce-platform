.PHONY: prod-up prod-down prod-stop seed seed-catalog seed-order seed-auth seed-notification seed-search seed-recommendation seed-analytics stripe-listen

STRIPE_WEBHOOK_URL ?= https://localhost/order/webhooks/stripe
STRIPE_EVENTS ?= payment_intent.succeeded,payment_intent.payment_failed,payment_intent.canceled

# The global Compose file requires MEILI_API_KEY even when a target only
# touches another service. Compose itself reads .env; Make only needs a value
# for interpolation, so prefer the environment, then .env, then the local
# demo default.
MEILI_API_KEY ?= $(shell sed -n 's/^MEILI_API_KEY=//p' .env 2>/dev/null)
ifeq ($(strip $(MEILI_API_KEY)),)
MEILI_API_KEY := search_master_key
endif
export MEILI_API_KEY

prod-up:
	docker compose up -d --build $(ARGS)

stripe-listen:
	@command -v stripe >/dev/null 2>&1 || { echo 'Stripe CLI is not installed: https://docs.stripe.com/stripe-cli'; exit 1; }
	stripe listen --forward-to $(STRIPE_WEBHOOK_URL) --skip-verify --events $(STRIPE_EVENTS)

prod-down:
	docker compose down $(ARGS)

prod-stop:
	docker compose stop $(ARGS)

# Explicit DEMO seeds. Every service targets the global Compose stack.
seed: seed-auth seed-notification seed-catalog seed-recommendation seed-order seed-search seed-analytics

seed-catalog:
	$(MAKE) -C services/catalog seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-order:
	$(MAKE) -C services/order seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-auth:
	$(MAKE) -C services/auth seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-notification:
	$(MAKE) -C services/notification seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-search:
	$(MAKE) -C services/search seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-recommendation:
	$(MAKE) -C services/recommendation seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"

seed-analytics:
	$(MAKE) -C services/analytics seed COMPOSE_FILE="$(CURDIR)/docker-compose.yaml"
