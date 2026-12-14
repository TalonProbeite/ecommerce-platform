.DEFAULT_GOAL := help

PHP ?= php
COMPOSER ?= composer
DOCKER ?= docker

COMPOSE_FILE := docker-compose.local.yaml
COMPOSE := $(DOCKER) compose -f $(COMPOSE_FILE)
APP := recommendation-app

.PHONY: help lint format analyse check test \
	up down restart build logs ps exec sh artisan migrate seed

help:
	@printf '%s\n' \
		'Local development tools:' \
		'  lint              Check PHP syntax on host' \
		'  format            Format PHP files with Laravel Pint' \
		'  analyse           Run Larastan / PHPStan' \
		'  test              Run the PHPUnit test suite' \
		'  check             Run lint, analysis and tests' \
		'' \
		'Docker application commands:' \
		'  up                Build and start the local stack' \
		'  down              Stop containers (preserve volumes)' \
		'  restart           Restart containers' \
		'  build             Build application images' \
		'  logs              Follow container logs' \
		'  ps                Show container status' \
		'  exec CMD="..."    Execute command inside recommendation-app' \
		'  sh                Open shell inside recommendation-app' \
		'  artisan ARGS="..." Run Artisan inside recommendation-app' \
		'  migrate           Apply database migrations' \
		'  seed              Seed DEMO product projections with prepared embeddings'

# --------------------------------------------------
# Local development tools
# --------------------------------------------------

lint:
	find app bootstrap config database routes tests \
		-type f -name '*.php' -print0 | xargs -0 -n 1 $(PHP) -l

format:
	$(PHP) vendor/bin/pint --format agent

analyse:
	$(PHP) vendor/bin/phpstan analyse --no-progress

test:
	$(PHP) vendor/bin/phpunit

check: lint analyse test

# --------------------------------------------------
# Docker Compose
# --------------------------------------------------

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

restart:
	$(COMPOSE) restart

build:
	$(COMPOSE) build

logs:
	$(COMPOSE) logs --follow --tail=100

ps:
	$(COMPOSE) ps --all

# --------------------------------------------------
# Application container shortcuts
# --------------------------------------------------

exec:
	$(COMPOSE) exec $(APP) $(if $(CMD),$(CMD),sh)

sh:
	$(COMPOSE) exec $(APP) sh

artisan:
	$(COMPOSE) exec $(APP) php artisan $(ARGS)

migrate:
	$(COMPOSE) exec $(APP) php artisan migrate --no-interaction

seed:
	$(COMPOSE) exec $(APP) php artisan db:seed \
		--class=DemoProductProjectionSeeder --no-interaction $(ARGS)
