#!/usr/bin/env bash
#
# Runs every automated check for Nsol Custom Fields and stops at the first failure.
#
#   bin/run-tests.sh            everything (needs WordPress + WP-CLI for the smoke tests)
#   bin/run-tests.sh --fast     lint + PHPUnit + Jest only (no WordPress, no build)
#
# The smoke tests (tests/smoke/phase*.php) run inside the real WordPress of this site through WP-CLI and clean up after
# themselves. On a Local (localwp.com) site the database socket is found from the running MySQL process; elsewhere set
# NSOL_DB_SOCKET, or run with a normal wp-config.php that can reach its database.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_ROOT="$(cd "$PLUGIN_DIR/../../.." && pwd)"
FAST=0
[[ "${1:-}" == "--fast" ]] && FAST=1

step() { printf '\n\033[1m== %s\033[0m\n' "$1"; }
cd "$PLUGIN_DIR"

step "PHP syntax"
count=0
while IFS= read -r -d '' file; do
	php -l "$file" > /dev/null
	count=$((count + 1))
done < <(find src tests nsol-custom-fields.php uninstall.php -name '*.php' -print0)
echo "$count files, no syntax errors"

step "PHPUnit"
vendor/bin/phpunit --no-progress

step "Jest"
npx wp-scripts test-unit-js

if [[ $FAST -eq 1 ]]; then
	echo; echo "Fast checks passed (smoke tests and build skipped)."
	exit 0
fi

step "Build (assets must compile)"
npm run build --silent

command -v wp > /dev/null || { echo "WP-CLI (wp) not found: cannot run the smoke tests."; exit 1; }

PHP_ARGS=(-d error_reporting=24575 -d memory_limit=1024M)
SOCKET="${NSOL_DB_SOCKET:-}"
if [[ -z "$SOCKET" ]]; then
	# Local by Flywheel: mysqld is started with --defaults-file=<run dir>/<site id>/conf/mysql/my.cnf
	cnf="$(ps -axo command | sed -n 's/.*mysqld --defaults-file=\(.*my\.cnf\).*/\1/p' | grep -v zsh | head -1 || true)"
	if [[ -n "$cnf" ]]; then
		candidate="$(dirname "$(dirname "$(dirname "$cnf")")")/mysql/mysqld.sock"
		[[ -S "$candidate" ]] && SOCKET="$candidate"
	fi
fi
[[ -n "$SOCKET" ]] && PHP_ARGS+=(-d "mysqli.default_socket=$SOCKET") && echo "Using database socket: $SOCKET"

WP=(php "${PHP_ARGS[@]}" "$(command -v wp)" --path="$WP_ROOT" --skip-themes)
"${WP[@]}" plugin is-active nsol-custom-fields > /dev/null 2>&1 || { echo "Nsol Custom Fields is not active on this site, or the database is not reachable."; exit 1; }

for phase in 2 3 4 5 6 7 8 9 9-importexport; do
	step "Smoke test: phase $phase"
	"${WP[@]}" eval-file "tests/smoke/phase${phase}.php" 2>&1 | grep -v -e 'Colors.php' -e 'Deprecated' | tail -25
	[[ ${PIPESTATUS[0]} -eq 0 ]] || { echo "Smoke test phase $phase FAILED"; exit 1; }
done

step "Compatibility: WordPress functions available in 6.5"
"${WP[@]}" eval-file tests/compat/wp-since.php 2>&1 | grep -v -e 'Colors.php' -e 'Deprecated'
[[ ${PIPESTATUS[0]} -eq 0 ]] || exit 1

if [[ "${NSOL_BUILD_ZIP:-0}" == "1" ]]; then
	step "Package"
	bin/build-zip.sh --no-build
fi

echo; echo "All checks passed."
