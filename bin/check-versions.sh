#!/usr/bin/env bash
#
# Verify that every place the plugin records its version and its minimum
# requirements agrees with every other place.
#
# WordPress.org serves the build from the SVN tag named by `Stable tag`, so a
# mismatch between the plugin header and the readme silently ships the wrong
# version — with no error anywhere. Plugin Check also fails a header/readme
# requirement mismatch.
#
# Usage:
#   bin/check-versions.sh              # check internal consistency
#   bin/check-versions.sh v2.3.0       # also require the release tag to match
#
set -uo pipefail

cd "$( dirname "${BASH_SOURCE[0]}" )/.." || exit 1

MAIN_FILE="shelterkit-events.php"
README="readme.txt"
CHANGELOG="CHANGELOG.md"
POT="languages/shelterkit-events.pot"
PACKAGE_JSON="package.json"
BLOCK_JSON="blocks/shelter-event-list/block.json"

fail=0
err() { printf '  FAIL  %s\n' "$1"; fail=1; }
ok()  { printf '  ok    %s\n' "$1"; }

# --- extract -----------------------------------------------------------------
header_version=$(grep -m1 -E '^ \* Version:' "$MAIN_FILE" \
  | sed -E 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
# The constant keeps the internal SHELTER_EVENTS_ prefix, which deliberately
# does not track the ShelterKit brand name. Match it literally.
const_version=$(grep -m1 "SHELTER_EVENTS_VERSION'" "$MAIN_FILE" \
  | sed -E "s/.*'SHELTER_EVENTS_VERSION',[[:space:]]*'([^']+)'.*/\1/")
readme_stable=$(grep -m1 -E '^Stable tag:' "$README" \
  | sed -E 's/.*Stable tag:[[:space:]]*//' | tr -d '[:space:]')
# Newest *versioned* changelog heading; "## [Unreleased]" is skipped on purpose.
changelog_version=$(grep -m1 -E '^## \[[0-9]' "$CHANGELOG" \
  | sed -E 's/^## \[([^]]+)\].*/\1/')

header_requires=$(grep -m1 -E '^ \* Requires at least:' "$MAIN_FILE" \
  | sed -E 's/.*Requires at least:[[:space:]]*//' | tr -d '[:space:]')
readme_requires=$(grep -m1 -E '^Requires at least:' "$README" \
  | sed -E 's/.*Requires at least:[[:space:]]*//' | tr -d '[:space:]')
header_php=$(grep -m1 -E '^ \* Requires PHP:' "$MAIN_FILE" \
  | sed -E 's/.*Requires PHP:[[:space:]]*//' | tr -d '[:space:]')
readme_php=$(grep -m1 -E '^Requires PHP:' "$README" \
  | sed -E 's/.*Requires PHP:[[:space:]]*//' | tr -d '[:space:]')

echo "Plugin version: ${header_version}"
echo

# --- version fields ----------------------------------------------------------
[ -n "$header_version" ] || err "could not read Version from $MAIN_FILE"

if [ "$const_version" = "$header_version" ]; then
  ok "SHELTER_EVENTS_VERSION matches the plugin header"
else
  err "SHELTER_EVENTS_VERSION ($const_version) != plugin header ($header_version)"
fi

if [ "$readme_stable" = "$header_version" ]; then
  ok "readme.txt Stable tag matches the plugin header"
else
  err "readme.txt Stable tag ($readme_stable) != plugin header ($header_version)"
fi

if [ "$changelog_version" = "$header_version" ]; then
  ok "CHANGELOG.md newest release heading matches the plugin header"
else
  err "CHANGELOG.md newest release heading ($changelog_version) != plugin header ($header_version)"
fi

# readme.txt must document the version being shipped.
if grep -qE "^= ${header_version//./\\.} =" "$README"; then
  ok "readme.txt changelog has a section for ${header_version}"
else
  err "readme.txt changelog has no '= ${header_version} =' section"
fi

# package.json is not shipped, but a stale version there misleads every future
# release and is free to keep honest.
if [ -f "$PACKAGE_JSON" ]; then
  package_version=$(grep -m1 -E '"version"' "$PACKAGE_JSON" \
    | sed -E 's/.*"version"[[:space:]]*:[[:space:]]*"([^"]+)".*/\1/')
  if [ "$package_version" = "$header_version" ]; then
    ok "package.json version matches the plugin header"
  else
    err "package.json version ($package_version) != plugin header ($header_version)"
  fi
fi

# block.json IS shipped. Its version is what WordPress puts on the block's
# stylesheet URL, and on a script URL only when the script has no .asset.php
# beside it. A stale value serves users an outdated stylesheet.
if [ -f "$BLOCK_JSON" ]; then
  block_version=$(grep -m1 -E '"version"' "$BLOCK_JSON" \
    | sed -E 's/.*"version"[[:space:]]*:[[:space:]]*"([^"]+)".*/\1/')
  if [ "$block_version" = "$header_version" ]; then
    ok "block.json version matches the plugin header"
  else
    err "block.json version ($block_version) != plugin header ($header_version)"
  fi
fi

# A script's .asset.php version wins over block.json's. A literal there is
# never bumped: editor.asset.php sat at 2.2.0 while editor.js changed (#25).
asset_files=$(find assets blocks -name '*.asset.php' 2>/dev/null | sort)
for asset in $asset_files; do
  if grep -qE "'version'[[:space:]]*=>[[:space:]]*SHELTER_EVENTS_VERSION" "$asset"; then
    ok "$asset takes SHELTER_EVENTS_VERSION"
  else
    err "$asset does not set 'version' => SHELTER_EVENTS_VERSION, so its script URL won't change on release"
  fi
done

# The .pot is regenerated per release; a stale one ships stale strings.
if [ -f "$POT" ]; then
  pot_version=$(grep -m1 'Project-Id-Version:' "$POT" \
    | sed -E 's/.*ShelterKit Events[[:space:]]*([0-9][0-9.]*).*/\1/')
  if [ "$pot_version" = "$header_version" ]; then
    ok "languages/*.pot Project-Id-Version matches the plugin header"
  else
    err ".pot Project-Id-Version ($pot_version) != plugin header ($header_version) — regenerate with wp i18n make-pot"
  fi
fi

# --- requirement fields ------------------------------------------------------
if [ "$header_requires" = "$readme_requires" ]; then
  ok "'Requires at least' agrees ($header_requires)"
else
  err "'Requires at least': header ($header_requires) != readme ($readme_requires)"
fi

if [ "$header_php" = "$readme_php" ]; then
  ok "'Requires PHP' agrees ($header_php)"
else
  err "'Requires PHP': header ($header_php) != readme ($readme_php)"
fi

# --- CI's WordPress matrix covers the claimed range ----------------------------
# "Requires at least" and "Tested up to" are claims, and the test matrix is
# what makes them true. Without this they drift: the ceiling falls behind
# releases, and the floor gets asserted without anything ever running on it.
CI_WORKFLOW=".github/workflows/ci.yml"
readme_tested=$(grep -m1 -E '^Tested up to:' "$README" \
  | sed -E 's/.*Tested up to:[[:space:]]*//' | tr -d '[:space:]')
if [ -f "$CI_WORKFLOW" ]; then
  ci_wp_versions=$(grep -oE "wp: '[0-9]+\.[0-9]+'" "$CI_WORKFLOW" \
    | sed -E "s/wp: '([^']+)'/\1/" | sort -t. -k1,1n -k2,2n -u)
  ci_wp_min=$(printf '%s\n' "$ci_wp_versions" | head -1)
  ci_wp_max=$(printf '%s\n' "$ci_wp_versions" | tail -1)
  if [ -z "$ci_wp_versions" ]; then
    err "could not read the WordPress versions from $CI_WORKFLOW"
  else
    if [ "$ci_wp_min" = "$readme_requires" ]; then
      ok "CI tests the 'Requires at least' floor ($readme_requires)"
    else
      err "CI's lowest WordPress ($ci_wp_min) != readme 'Requires at least' ($readme_requires)"
    fi
    if [ "$ci_wp_max" = "$readme_tested" ]; then
      ok "CI tests the 'Tested up to' ceiling ($readme_tested)"
    else
      err "CI's highest WordPress ($ci_wp_max) != readme 'Tested up to' ($readme_tested)"
    fi
  fi
else
  err "$CI_WORKFLOW not found"
fi

# --- optional: release tag ---------------------------------------------------
if [ "$#" -ge 1 ] && [ -n "${1:-}" ]; then
  tag_version="${1#v}"
  if [ "$tag_version" = "$header_version" ]; then
    ok "release tag $1 matches the plugin version"
  else
    err "release tag $1 (=> $tag_version) != plugin version ($header_version)"
  fi
fi

echo
if [ "$fail" -ne 0 ]; then
  echo "Version metadata is inconsistent. Fix the fields above before releasing."
  exit 1
fi

echo "All version metadata is consistent."
