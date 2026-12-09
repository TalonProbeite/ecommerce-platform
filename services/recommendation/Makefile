.DEFAULT_GOAL := help

PHP ?= php

.PHONY: help lint format analyse check test

help:
	@printf '%s\n' \
		'Local development tools:' \
		'  lint              Check PHP syntax on host' \
		'  format            Format PHP files with Laravel Pint' \
		'  analyse           Run Larastan / PHPStan' \
		'  test              Run the PHPUnit test suite' \
		'  check             Run lint, analysis and tests' \
		'' \
		'Usage:' \
		'  make lint' \
		'  make format' \
		'  make analyse' \
		'  make check'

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
