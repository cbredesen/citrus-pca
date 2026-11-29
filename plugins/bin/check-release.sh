#!/usr/bin/env bash
# Verifies a plugin is ready to release.
#
# Usage: plugins/bin/check-release.sh <plugin-slug> [expected-version]
#
# Checks that every copy of the version agrees (plugin header, *_VERSION
# constant, src/block.json, package.json, package-lock.json), that it
# equals expected-version when given (the release workflow passes the
# version from the git tag), and that CHANGELOG.md has an entry for it.
set -euo pipefail

slug="${1:?usage: $0 <plugin-slug> [expected-version]}"
expected="${2:-}"
dir="$(cd "$(dirname "$0")/.." && pwd)/$slug"
[[ -f "$dir/$slug.php" ]] || { echo "error: no plugin at $dir/$slug.php" >&2; exit 1; }
cd "$dir"

json_version() { node -p "const j = require('./$1'); String(${2:-j.version})"; }

version="$(sed -nE 's/^ \* Version: +([^ ]+)$/\1/p' "$slug.php")"
status=0

check() { # <source> <its version>
	if [[ "$2" != "$version" ]]; then
		echo "error: $1 has version '$2', plugin header has '$version'" >&2
		status=1
	fi
}
check "version constant" "$(sed -nE "s/^const FLC_[A-Z_]+_VERSION = '([^']+)';$/\1/p" "$slug.php")"
check "src/block.json" "$(json_version src/block.json)"
check "package.json" "$(json_version package.json)"
check "package-lock.json" "$(json_version package-lock.json)"
check "package-lock.json root" "$(json_version package-lock.json "j.packages[''].version")"

if [[ -n "$expected" && "$version" != "$expected" ]]; then
	echo "error: plugin version is $version but the release is for $expected" >&2
	status=1
fi

if ! grep -qE "^## ${version//./\\.}( |$)" CHANGELOG.md; then
	echo "error: CHANGELOG.md has no '## $version' entry" >&2
	status=1
fi

[[ $status -eq 0 ]] && echo "$slug $version: versions consistent, changelog entry present"
exit $status
