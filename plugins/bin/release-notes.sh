#!/usr/bin/env bash
# Prints the CHANGELOG.md entry for one version (without its heading).
#
# Usage: plugins/bin/release-notes.sh <plugin-slug> <version>
set -euo pipefail

slug="${1:?usage: $0 <plugin-slug> <version>}"
version="${2:?usage: $0 <plugin-slug> <version>}"
changelog="$(cd "$(dirname "$0")/.." && pwd)/$slug/CHANGELOG.md"

awk -v v="$version" '
	$0 ~ "^## " { if (found) exit; split($0, h, " "); found = (h[2] == v); next }
	found { print }
' "$changelog" | sed -e '/./,$!d'
