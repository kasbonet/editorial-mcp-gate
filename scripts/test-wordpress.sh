#!/usr/bin/env bash
set -euo pipefail

plugin="$(cd "$(dirname "$0")/.." && pwd)"
workspace="$(mktemp -d)"
cleanup() {
	if [[ -n "${server_pid:-}" ]]; then
		kill "$server_pid" 2>/dev/null || true
		wait "$server_pid" 2>/dev/null || true
	fi
	rm -rf "$workspace"
}
trap cleanup EXIT

: "${EMG_WORDPRESS_ZIP:?Path to an official WordPress ZIP is required}"
: "${EMG_TEST_URL:?Set a loopback URL including a port}"
: "${EMG_DB_NAME:?Use an empty disposable database}"
: "${EMG_DB_USER:?Set a database user}"
: "${EMG_DB_HOST:?Set a database host or socket}"

unzip -q "$EMG_WORDPRESS_ZIP" -d "$workspace"
root="$workspace/wordpress"
if [[ -n "${EMG_PLUGIN_ZIP:-}" ]]; then
	unzip -q "$EMG_PLUGIN_ZIP" -d "$root/wp-content/plugins/"
else
	ln -s "$plugin" "$root/wp-content/plugins/editorial-mcp-gate"
fi
mkdir -p "$root/wp-content/mu-plugins"
cp "$plugin/tests/custom-tool.php" "$root/wp-content/mu-plugins/emg-fixture.php"
if [[ -n "${EMG_FA_LANGUAGE_ZIP:-}" ]]; then
	mkdir -p "$root/wp-content/languages"
	unzip -oq "$EMG_FA_LANGUAGE_ZIP" -d "$root/wp-content/languages"
fi
php "$plugin/tests/provision.php" "$root"
php "$plugin/tests/provision.php" "$root" seed
php -S "${EMG_TEST_URL#http://}" -t "$root" "$plugin/tests/router.php" > "$workspace/http.log" 2>&1 &
server_pid=$!
for retry in {1..50}; do
	if curl -fsS "$EMG_TEST_URL/wp-login.php" > /dev/null 2>&1; then
		break
	fi
	sleep 0.1
done
EMG_FIXTURES_DIR="$workspace" node "$plugin/tests/http.mjs"
