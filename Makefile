.DEFAULT_GOAL := help
# Runs in the api container, so the stack must be up (make up).
RUN := docker compose exec -T api

.PHONY: help up down test test-unit test-integration test-workflow test-failure alerts temporal-test ui-check e2e stan cs cs-check schema migration check sh

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F ':.*## ' '{printf "%-18s %s\n", $$1, $$2}'

up: ## Start everything and wait until it is healthy
	docker compose up --build --wait

down: ## Stop everything, keep the data
	docker compose --profile test down

test: temporal-test ## Run all tests
	$(RUN) vendor/bin/phpunit

test-unit: ## Run the unit tests
	$(RUN) vendor/bin/phpunit --testsuite unit

test-integration: ## Run the integration tests
	$(RUN) vendor/bin/phpunit --testsuite integration

test-workflow: temporal-test ## Run the workflow tests, with real Temporal but without waiting times
	$(RUN) vendor/bin/phpunit --testsuite workflow

test-failure: ## Kill the worker and break the provider in the middle of real purchases (about 1 minute)
	$(RUN) vendor/bin/phpunit --testsuite failure

temporal-test:
	docker compose --profile test up --build --wait temporal-test

stan: ## Run PHPStan. It reads Symfony's compiled container, so build that first
	$(RUN) sh -c 'bin/console cache:warmup --quiet && vendor/bin/phpstan analyse --memory-limit=512M --no-progress'

cs: ## Fix formatting
	$(RUN) vendor/bin/php-cs-fixer fix

cs-check: ## Check formatting without changing files
	$(RUN) vendor/bin/php-cs-fixer fix --dry-run --diff --show-progress=none

schema: ## Check that the mapping and the migrated database agree
	$(RUN) bin/console doctrine:schema:validate

migration: ## Generate a migration from mapping changes
	$(RUN) bin/console doctrine:migrations:diff

alerts: ## Test the Prometheus alert rules, with simulated time
	docker compose exec -T prometheus promtool test rules /etc/prometheus/alerts.test.yml

check: ## Run everything CI runs, in parallel
	@$(MAKE) --no-print-directory -j4 cs-check stan schema alerts test

ui-check: ## Lint, types and unit tests of the UI
	docker build --quiet --target check -f ui/Dockerfile .

e2e: ## Buy keys in a real browser, against the running stack
	docker compose --profile test run --build --rm --no-deps e2e

sh: ## Open a shell in the PHP container
	docker compose exec api sh
