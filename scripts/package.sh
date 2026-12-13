#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
name=editorial-mcp-gate
version="$(sed -n 's/^ \* Version: //p' "$root/$name.php")"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT

mkdir -p "$stage/$name/languages" "$root/dist"
cp "$root/$name.php" "$root/LICENSE" "$root/README.md" "$stage/$name/"
cp -R "$root/includes" "$root/assets" "$stage/$name/"
cp "$root/languages/$name-fa_IR.mo" "$stage/$name/languages/"
(
	cd "$stage"
	find "$name" -type f -exec chmod 644 {} +
	TZ=UTC find "$name" -type f -exec touch -t 198001010000 {} +
	export TZ=UTC
	find "$name" -type f | LC_ALL=C sort | zip -q -X "$stage/$name-$version.zip" -@
)
mv "$stage/$name-$version.zip" "$root/dist/"
(
	cd "$root/dist"
	shasum -a 256 "$name-$version.zip" > "$name-$version.zip.sha256"
)
printf '%s\n' "$root/dist/$name-$version.zip"
