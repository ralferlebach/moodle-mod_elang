# Makefile for mod_elang
# Mirrors the moodle-plugin-ci check suite used in GitHub Actions.
#
# Targets:
#   make all          — fix + full check suite (default)
#   make fix          — auto-fix PHP style + PHPDoc + rebuild React/AMD
#   make check        — check-only (no auto-fix)
#   make clear        — clear terminal
#
# Individual checks:
#   make lint-php     — PHPCS Moodle coding standard
#   make lint-phpdoc  — Moodle PHPDoc checker
#   make lint-js      — ESLint on AMD source files (skipped when amd/src/ is empty)
#   make lint-mustache — Mustache template syntax
#   make lint-cpd     — PHP Copy/Paste Detector (informational)
#   make lint-md      — PHP Mess Detector (informational)
#
# Auto-fixers:
#   make fix-lint-php — phpcbf PHP code-style auto-fix
#   make amd          — rebuild AMD minified files (grunt)
#   make build        — build BOTH the React bundle (esbuild) and AMD (grunt)
#   make react        — bundle the React editor (esbuild → js/vendor/react/editor.bundle.js)
#   make lint-react   — TypeScript type-check (tsc --noEmit)
#   make test-react   — Jest unit tests for the React/TS sources
#
# Tests:
#   make phpunit      — PHPUnit testsuite for this plugin
#   make playwright   — browser + a11y tests (installs Playwright on 1st run)
#   make load-k6      — k6 read-endpoint load test
#   make jmeter       — JMeter read-endpoint load test (independent cross-check)
#   make load-seed    — seed a large exercise + web-service token; prints exports
#   make k6-setup     — download the k6 binary if it is not installed
#
# Setup only:
#   make playwright-setup — install Playwright + Chromium browser
#
# Paths are auto-detected from the makefile's own location.
# The plugin lives at <MOODLE_ROOT>/mod/elang/ — always two
# levels below the Moodle root — so both PLUGIN_DIR and MOODLE_ROOT are
# derived automatically and work on any installation.
# Override on the command line if necessary:
#   make lint-php MOODLE_ROOT=/opt/moodle

THIS_DIR      := $(patsubst %/,%,$(dir $(abspath $(lastword $(MAKEFILE_LIST)))))
PLUGIN_DIR    ?= $(THIS_DIR)
LOAD_DIR      ?= $(PLUGIN_DIR)/tests/load
MOODLE_ROOT   ?= $(abspath $(PLUGIN_DIR)/../..)
PLUGIN_NAME   ?= mod_elang
PLUGIN_REL    ?= mod/elang
PHP           ?= $(shell which php 2>/dev/null || echo /usr/bin/php)
PHPCS         ?= phpcs
PHPCBF        ?= phpcbf
NPX           ?= npx
NPM           ?= npm

# Base URL read from the site's own config.php ($CFG->wwwroot), via Moodle's
# ABORT_AFTER_CONFIG so only the config is loaded, not the whole bootstrap.
# Lazily evaluated: only the load / playwright targets expand it. Empty if no
# config.php is present (e.g. a bare checkout) — then the :8000 fallback applies.
MOODLE_WWWROOT = $(shell $(PHP) -r "define('CLI_SCRIPT',1); define('ABORT_AFTER_CONFIG',1); @include '$(MOODLE_ROOT)/config.php'; echo isset(\$$CFG->wwwroot) ? \$$CFG->wwwroot : '';" 2>/dev/null)

# Load-test parameters (override on the command line):
BASE_URL       ?= $(or $(MOODLE_WWWROOT),http://localhost:8000)
# The web-service token is read from a file (#51): never on a command line,
# in a URL or in a log. `make load-seed` writes it with mode 0600.
TOKEN_FILE     ?= $(LOAD_DIR)/.load-token
CMID           ?=
VERSIONID      ?=
THREADS        ?= 25
RAMPUP         ?= 10
LOOPS          ?= 20
MAXDURATION    ?= 2000
OPLOG          ?= 500

# Values written by `make load-seed` (BASE_URL/TOKEN/CMID/VERSIONID). Auto-read
# here so `make load-k6` needs no manual eval. The leading '-'
# ignores the file when it does not exist yet; a command-line override wins.
-include $(LOAD_DIR)/.load-env
# Optional: override the base URL Playwright uses (otherwise seed.php sets it).
ELANG_BASE_URL ?= $(MOODLE_WWWROOT)

.PHONY: all fix check clear jmeter jmeter-setup \
        lint-php lint-phpdoc lint-js lint-mustache lint-cpd lint-md \
        lint-react test-react react build \
        fix-lint-php amd phpunit \
        playwright playwright-setup load-k6 k6-setup load-seed

all: clear fix check
	@echo ""
	@echo "=== All checks complete. Review output above for errors. ==="

fix: clear fix-lint-php build
	@echo ""
	@echo "=== All fixes complete. ==="

check: clear lint-php lint-phpdoc lint-mustache lint-cpd lint-js lint-react build test-react phpunit
	@echo ""
	@echo "=== All checks complete. Review output above for errors. ==="

clear:
	clear

lint-php:
	@echo "=== phpcs (Moodle standard, excludes tools/) ==="
	-cd $(PLUGIN_DIR) && $(PHPCS) \
		--standard=moodle \
		--extensions=php \
		--severity=1 \
		--no-cache \
		--ignore=tools/ \
		.

fix-lint-php:
	@echo ""
	@echo "=== phpcbf (auto-fix) ==="
	-cd $(PLUGIN_DIR) && $(PHPCBF) \
		--standard=moodle \
		--extensions=php \
		.

lint-phpdoc:
	@echo ""
	@echo "=== PHPDoc (local_moodlecheck, excludes tools/) ==="
	-cd $(MOODLE_ROOT) && $(PHP) local/moodlecheck/cli/moodlecheck.php \
		--path=$(PLUGIN_REL) \
		--exclude=$(PLUGIN_REL)/tools \
		--format=text 2>&1 | grep -B1 '    Line' | grep -v '^--$$' || true

lint-mustache:
	@echo ""
	@echo "=== Mustache syntax check ==="
	@if [ -d $(PLUGIN_DIR)/templates ]; then \
		$(PHP) $(PLUGIN_DIR)/tools/mustache_check.php \
			$(PLUGIN_DIR)/templates 2>&1 | grep -v '^OK:' || true; \
	else \
		echo "No templates/ directory — Mustache check skipped."; \
	fi

lint-cpd:
	@echo ""
	@echo "=== PHP Copy/Paste Detector ==="
	-cd $(PLUGIN_DIR) && phpcpd --min-lines 5 --min-tokens 70 . || true

lint-md:
	@echo ""
	@echo "=== PHP Mess Detector ==="
	-cd $(PLUGIN_DIR) && phpmd . text \
		cleancode,codesize,controversial,design,naming,unusedcode \
		--exclude tests,tools || true

lint-js:
	@echo ""
	@echo "=== ESLint (skipped when amd/src/ is empty) ==="
	@if ls $(PLUGIN_DIR)/amd/src/*.js 2>/dev/null | grep -q .; then \
		cd $(MOODLE_ROOT) && $(NPX) grunt eslint --root=. \
			--files=$(PLUGIN_REL)/amd/src/ --show-lint-warnings; \
	else \
		echo "No AMD source files — ESLint skipped."; \
	fi

amd:
	@echo ""
	@echo "=== AMD rebuild (skipped when amd/src/ is empty) ==="
	@if ls $(PLUGIN_DIR)/amd/src/*.js 2>/dev/null | grep -q .; then \
		cd $(PLUGIN_DIR) && $(NPX) grunt amd --force; \
	else \
		echo "No AMD source files — skipped."; \
	fi

react:
	@echo ""
	@echo "=== React bundle (esbuild → js/vendor/react/editor.bundle.js) ==="
	@if [ -f $(PLUGIN_DIR)/build.mjs ]; then \
		if [ ! -d $(PLUGIN_DIR)/node_modules ]; then \
			echo "Installing frontend dev dependencies..."; \
			cd $(PLUGIN_DIR) && $(NPM) install --no-audit --no-fund; \
		fi; \
		cd $(PLUGIN_DIR) && $(NPM) run build; \
	else \
		echo "No build.mjs — React bundle skipped."; \
	fi

build: react amd
	@echo ""
	@echo "=== Front-end build complete (React bundle + AMD). ==="

lint-react:
	@echo ""
	@echo "=== TypeScript type-check (tsc --noEmit) ==="
	@if [ -f $(PLUGIN_DIR)/tsconfig.json ]; then \
		if [ ! -x $(PLUGIN_DIR)/node_modules/.bin/tsc ]; then \
			echo "Installing frontend dev dependencies..."; \
			cd $(PLUGIN_DIR) && $(NPM) install --no-audit --no-fund; \
		fi; \
		cd $(PLUGIN_DIR) && ./node_modules/.bin/tsc --noEmit; \
	else \
		echo "No tsconfig.json — type-check skipped."; \
	fi

test-react:
	@echo ""
	@echo "=== Jest (React/TS unit tests) ==="
	@if [ -d $(PLUGIN_DIR)/js/tests ]; then \
		if [ ! -x $(PLUGIN_DIR)/node_modules/.bin/jest ]; then \
			echo "Installing frontend dev dependencies..."; \
			cd $(PLUGIN_DIR) && $(NPM) install --no-audit --no-fund; \
		fi; \
		cd $(PLUGIN_DIR) && ./node_modules/.bin/jest; \
	else \
		echo "No js/tests — Jest skipped."; \
	fi

phpunit:
	@echo ""
	@echo "=== PHPUnit ==="
	@if ! $(PHP) -r \
		"define('CLI_SCRIPT',1); require '$(MOODLE_ROOT)/config.php'; \
		exit(empty(\$$CFG->phpunit_dataroot) ? 1 : 0);" 2>/dev/null; then \
		echo "SKIP: phpunit_dataroot not configured."; \
		echo "      Add to config.php: \$$CFG->phpunit_dataroot = '...';"; \
	else \
		reinit_check=$$(cd $(MOODLE_ROOT) && $(PHP) vendor/bin/phpunit \
			--testsuite $(PLUGIN_NAME)_testsuite \
			--testdox 2>&1 | head -5); \
		if printf '%s\n' "$$reinit_check" | grep -q "initialised for different version"; then \
			echo "PHPUnit environment outdated — reinitialising..."; \
			cd $(MOODLE_ROOT) && $(PHP) admin/tool/phpunit/cli/init.php; \
		fi; \
		tmpout=$$(mktemp); \
		cd $(MOODLE_ROOT) && $(PHP) vendor/bin/phpunit \
			--testsuite $(PLUGIN_NAME)_testsuite \
			--testdox > "$$tmpout" 2>&1; \
		phpunit_exit=$$?; \
		grep -v "^ ✔\|^ ✓\|^ ↩" "$$tmpout" || true; \
		rm -f "$$tmpout"; \
		exit $$phpunit_exit; \
	fi

# --- Browser + accessibility tests (Playwright) ----------------------------
# Need a RUNNING Moodle site with mod_elang installed. seed.php creates the
# authoring/player fixture and prints the exports (incl. ELANG_BASE_URL from the
# site's wwwroot), so no manual base URL is needed for a local install.

playwright-setup:
	@echo ""
	@echo "=== Playwright setup (npm install + Chromium) ==="
	cd $(PLAYWRIGHT_DIR) && $(NPM) install --no-audit --no-fund && $(NPM) run install-browsers

playwright: clear
	@echo ""
	@echo "=== Playwright browser + a11y tests (needs a running Moodle site) ==="
	@if [ ! -d $(PLAYWRIGHT_DIR)/node_modules ]; then \
		echo "First run: installing Playwright + Chromium..."; \
		cd $(PLAYWRIGHT_DIR) && $(NPM) install --no-audit --no-fund && $(NPM) run install-browsers; \
	fi
	cd $(PLAYWRIGHT_DIR) && eval "$$($(PHP) seed.php)" && \
		$(if $(ELANG_BASE_URL),ELANG_BASE_URL='$(ELANG_BASE_URL)' )$(NPM) test

# --- Seed a large exercise + token for the load tests ----------------------
# Needs a running, installed Moodle. Prints `export BASE_URL/TOKEN/CMID/
# VERSIONID` for the load run. Disposable dev/staging sites only.
load-seed: clear
	@echo ""
	@echo "=== Seed large exercise + web-service token (cues = $(OPLOG)) ==="
	@umask 077; $(PHP) $(PLUGIN_DIR)/tests/load/seed_large.php $(OPLOG) > $(LOAD_DIR)/.load-seed.out
	@umask 077; sed -n "s/^export TOKEN=.\(.*\)./\1/p" $(LOAD_DIR)/.load-seed.out > $(TOKEN_FILE)
	@sed -n "s/^export \([A-Z_][A-Z_]*\)=.\(.*\)./\1=\2/p" $(LOAD_DIR)/.load-seed.out | grep -v '^TOKEN=' > $(LOAD_DIR)/.load-env
	@rm -f $(LOAD_DIR)/.load-seed.out
	@echo ""
	@echo "Saved BASE_URL/CMID/VERSIONID to $(LOAD_DIR)/.load-env, the token to $(TOKEN_FILE) (0600)"
	@echo "Now just run:  make load-k6 — no eval needed."

# --- Read-endpoint load test (k6) ------------------------------------------
# Needs a live, seeded site + a REST web-service token. Seed a large exercise
# and mint a token first — see tests/load/README.md.

# --- Read-endpoint load test (k6, alternative) -----------------------------
# Download the k6 binary locally if it is not on PATH (single static binary).
k6-setup:
	@echo ""
	@echo "=== k6 setup ==="
	@if command -v $(K6) >/dev/null 2>&1; then \
		echo "k6 already on PATH."; \
	elif [ -x $(LOAD_DIR)/k6 ]; then \
		echo "k6 already present at $(LOAD_DIR)/k6."; \
	else \
		arch=$$(uname -m); case "$$arch" in x86_64) a=amd64;; aarch64|arm64) a=arm64;; *) a=amd64;; esac; \
		echo "Downloading k6 $(K6_VERSION) (linux-$$a)..."; \
		cd $(LOAD_DIR) && \
		curl -fsSL "https://github.com/grafana/k6/releases/download/v$(K6_VERSION)/k6-v$(K6_VERSION)-linux-$$a.tar.gz" -o k6.tgz && \
		tar xzf k6.tgz && cp "k6-v$(K6_VERSION)-linux-$$a/k6" ./k6 && chmod +x ./k6 && \
		rm -rf k6.tgz "k6-v$(K6_VERSION)-linux-$$a" && \
		echo "Installed to $(LOAD_DIR)/k6"; \
	fi

# --- Read-endpoint load test (JMeter) --------------------------------------
#
# The second, independent measurement of the same read path. Kept deliberately
# alongside k6: two tools that disagree about the same endpoint is information,
# and neither is the authority on the other. JMeter is never run automatically —
# it needs a JVM, and it is a release-evidence step, not a per-push gate.

JMETER_VERSION ?= 5.6.3
JMETER_HOME    ?= $(LOAD_DIR)/apache-jmeter-$(JMETER_VERSION)
JMETER         ?= $(JMETER_HOME)/bin/jmeter

jmeter-setup:
	@if [ -x "$(JMETER)" ]; then \
		echo "JMeter already present: $(JMETER)"; \
	else \
		command -v java >/dev/null || { echo "A JRE is required for JMeter."; exit 1; }; \
		echo "Downloading Apache JMeter $(JMETER_VERSION) ..."; \
		cd $(LOAD_DIR) && \
		curl -fsSL https://archive.apache.org/dist/jmeter/binaries/apache-jmeter-$(JMETER_VERSION).tgz -o jmeter.tgz && \
		tar xzf jmeter.tgz && rm -f jmeter.tgz; \
	fi

jmeter: clear jmeter-setup
	@echo ""
	@echo "=== JMeter load test — read endpoints ==="
	@if [ ! -s "$(TOKEN_FILE)" ] || [ -z "$(CMID)" ]; then \
		echo "Missing required parameters. Usage:"; \
		echo "  make jmeter BASE_URL=<wwwroot> TOKEN_FILE=<file> CMID=<id> [VERSIONID=<id>]"; \
		exit 1; \
	fi
	@# The plan's parameters and the token handling are load-site.sh's (#51):
	@# token in a 0600 property file, POST only, sample counts checked after.
	@STATE=$$(mktemp -d) && trap 'rm -rf "$$STATE"' EXIT && chmod 700 "$$STATE" && \
		printf '%s' '$(BASE_URL)' > "$$STATE/base_url" && \
		printf '%s' '$(VERSIONID)' > "$$STATE/versionid" && \
		(umask 077 && cat '$(TOKEN_FILE)' > "$$STATE/token") && \
		PATH="$(dir $(JMETER)):$$PATH" LOAD_STATE="$$STATE" \
		LOAD_PLAN='$(abspath $(LOAD_DIR))/elang-read-endpoints.jmx' LOAD_OUT='$(abspath $(LOAD_DIR))' \
		THREADS='$(THREADS)' RAMPUP='$(RAMPUP)' LOOPS='$(LOOPS)' ARRIVALS=0 LATENCY_ASSERTION='$(MAXDURATION)' \
		bash $(PLUGIN_DIR)/.github/scripts/load-site.sh run-jmeter

load-k6: clear k6-setup
	@echo ""
	@echo "=== k6 load test — read endpoints ==="
	@if [ ! -s "$(TOKEN_FILE)" ] || [ -z "$(CMID)" ]; then \
		echo "Missing required parameters. Usage:"; \
		echo "  make load-k6 BASE_URL=<wwwroot> TOKEN_FILE=<file> CMID=<id> [VERSIONID=<id>]"; \
		exit 1; \
	fi
	@K6BIN=$$(command -v $(K6) 2>/dev/null || echo "$(LOAD_DIR)/k6"); \
	cd $(LOAD_DIR) && "$$K6BIN" run elang-read-endpoints.k6.js \
		-e BASE_URL='$(BASE_URL)' -e TOKEN_FILE='$(abspath $(TOKEN_FILE))' \
		-e CMID='$(CMID)' -e VERSIONID='$(VERSIONID)'
