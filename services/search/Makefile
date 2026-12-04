.DEFAULT_GOAL := help

COMPOSE_FILE ?= docker-compose.local.yaml
COMPOSE := docker compose -f $(COMPOSE_FILE)

# The demo Meilisearch configuration uses this master key by default.
# Override it when the running Meilisearch instance uses another key.
MEILI_API_KEY ?= $(shell sed -n 's/^MEILI_API_KEY=//p' .env 2>/dev/null)
ifeq ($(strip $(MEILI_API_KEY)),)
MEILI_API_KEY := search_master_key
endif
export MEILI_API_KEY

.PHONY: help up down restart logs ps \
	test test-unit test-cover test-race \
	lint seed

help:
	@printf '%s\n' \
		'Demo data:' \
		'  seed              Upsert the DEMO catalog into Meilisearch' \
		'' \
		'Docker:' \
		'  up                Build and start local services' \
		'  down              Stop local services' \
		'  restart           Restart local services' \
		'  logs              Follow service logs' \
		'  ps                Show running services' \
		'' \
		'Tests:' \
		'  test              Run all tests' \
		'  test-unit         Run internal package tests' \
		'  test-cover        Run tests with coverage' \
		'  test-race         Run tests with the race detector' \
		'' \
		'Code quality:' \
		'  lint              Run golangci-lint'

up:
	$(COMPOSE) up --build -d $(ARGS)

down:
	$(COMPOSE) down $(ARGS)

restart:
	$(COMPOSE) down
	$(COMPOSE) up --build -d $(ARGS)

logs:
	$(COMPOSE) logs -f $(ARGS)

ps:
	$(COMPOSE) ps

test:
	go test -v ./...

test-unit:
	go test -v ./internal/...

test-cover:
	go test -coverprofile=coverage.out ./...
	go tool cover -func=coverage.out

test-race:
	go test -race -v ./...

lint:
	golangci-lint run --fix ./...

seed:
	$(COMPOSE) --profile seed up -d --wait search-meili
	$(COMPOSE) --profile seed run --rm --no-deps --build search-seed
