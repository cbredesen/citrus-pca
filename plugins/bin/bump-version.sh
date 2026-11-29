#!/usr/bin/env bash
# Sets a plugin's version everywhere it appears and adds a CHANGELOG.md
# entry to fill in.
#
# Usage: plugins/bin/bump-version.sh <plugin-slug> <x.y.z>
set -euo pipefail

slug="${1:?usage: $0 <plugin-slug> <x.y.z>}"
version="${2:?usage: $0 <plugin-slug> <x.y.z>}"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "error: version must be x.y.z" >&2; exit 1; }
bin_dir="$(cd "$(dirname "$0")" && pwd)"
dir="$(dirname "$bin_dir")/$slug"
[[ -f "$dir/$slug.php" ]] || { echo "error: no plugin at $dir/$slug.php" >&2; exit 1; }
cd "$dir"

sed -i.bak -E \
	-e "s/^( \* Version: +)[^ ]+$/\1$version/" \
	-e "s/^(const FLC_[A-Z_]+_VERSION = ')[^']+(';)$/\1$version\2/" \
	"$slug.php"
sed -i.bak -E "s/^(  \"version\": )\"[^\"]+\"/\1\"$version\"/" src/block.json
rm -f "$slug.php.bak" src/block.json.bak
npm version "$version" --no-git-tag-version --allow-same-version >/dev/null

if ! grep -qE "^## ${version//./\\.}( |$)" CHANGELOG.md; then
	entry="## $version — $(date +%Y-%m-%d)\n\n- TODO: describe this release.\n"
	awk -v entry="$entry" '!done && /^## / { printf "%s\n", entry; done = 1 } { print } END { if (!done) printf "\n%s", entry }' CHANGELOG.md > CHANGELOG.md.tmp
	mv CHANGELOG.md.tmp CHANGELOG.md
	echo "Added a CHANGELOG.md entry for $version: fill it in before tagging."
fi

"$bin_dir/check-release.sh" "$slug" "$version"
