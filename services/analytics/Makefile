.DEFAULT_GOAL := help

PHP ?= php
DOCKER ?= docker

COMPOSE_FILE := docker-compose.local.yaml
COMPOSE := $(DOCKER) compose -f $(COMPOSE_FILE)
APP := analytics-app

.PHONY: help test lint format analyse check up down restart build logs ps exec artisan

help:
	@printf '%s\n' \
		'Tests and checks:' \
		'  test              Run the PHPUnit test suite on the host' \
		'  lint              Check PHP syntax on the host' \
		'  format            Format PHP files with Laravel Pint' \
		'  analyse           Run Larastan / PHPStan' \
		'  check             Run lint, analysis and tests' \
		'' \
		'Docker application commands:' \
		'  up                Build and start the local stack' \
		'  down              Stop containers (preserve volumes)' \
		'  restart           Restart containers' \
		'  build             Build application images' \
		'  logs              Follow container logs' \
		'  ps                Show container status' \
		'  exec CMD="..."    Execute command inside analytics-app' \
		'  artisan ARGS="..." Run Artisan inside analytics-app'

test:
	$(PHP) vendor/bin/phpunit --do-not-cache-result

lint:
	find app bootstrap config database routes tests \
		-type f -name '*.php' -print0 | xargs -0 -n 1 $(PHP) -l

format:
	$(PHP) vendor/bin/pint --format agent

analyse:
	$(PHP) vendor/bin/phpstan analyse --no-progress

check: lint analyse test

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

exec:
	$(COMPOSE) exec $(APP) $(if $(CMD),$(CMD),sh)

artisan:
	$(COMPOSE) exec $(APP) php artisan $(ARGS)
