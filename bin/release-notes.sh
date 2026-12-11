#!/usr/bin/env bash
#
# Print the GitHub Release notes for one version: which download to install
# and how, what the plugin requires, and that version's section of
# CHANGELOG.md.
#
# Usage:
#   bin/release-notes.sh 2.3.0        # a leading "v" is accepted: v2.3.0
#   bin/release-notes.sh              # the version in the plugin header
#
# Fails, printing nothing to stdout, when CHANGELOG.md has no section for the
# version or the section is empty, so a release can't go out without notes.
# The release workflow runs this before it publishes anything; CI runs it for
# the version in the plugin header, so a release PR that bumps the version
# without a changelog section fails there first.
#
# Set GITHUB_REPOSITORY (owner/repo; GitHub Actions sets it) to end the notes
# with a link to the full changelog at the version's tag.

set -euo pipefail

cd "$(dirname "$0")/.."

SLUG="shelterkit-events"
MAIN_FILE="${SLUG}.php"
CHANGELOG="CHANGELOG.md"

fail() {
	echo "release-notes: $*" >&2
	exit 1
}

# A plugin header value, e.g. header 'Requires PHP' -> 8.1
header() {
	sed -nE "s/^[[:space:]*]*$1:[[:space:]]*(.+)$/\1/p" "$MAIN_FILE" | head -n 1 | tr -d '\r' | sed -E 's/[[:space:]]+$//'
}

VERSION="${1:-$(header 'Version')}"
VERSION="${VERSION#v}"
[ -n "$VERSION" ] || fail "no version given and no 'Version' in $MAIN_FILE"

WP_MIN="$(header 'Requires at least')"
PHP_MIN="$(header 'Requires PHP')"
[ -n "$WP_MIN" ] || fail "no 'Requires at least' in $MAIN_FILE"
[ -n "$PHP_MIN" ] || fail "no 'Requires PHP' in $MAIN_FILE"

# CHANGELOG.md is hard-wrapped, but GitHub renders a single newline in release
# notes as a line break, so every bullet would break mid-sentence. Join each
# continuation line onto the bullet or paragraph it belongs to. A line starts
# something new if it is blank, a heading or a list item (nested items keep
# their indentation); fenced code passes through untouched.
unwrap() {
	awk '
		function flush() { if (buf != "") { print buf; buf = "" } }
		/^[[:space:]]*```/ { flush(); fenced = !fenced; print; next }
		fenced { print; next }
		/^[[:space:]]*$/ || /^#/ || /^[[:space:]]*([-*+]|[0-9]+[.)])[[:space:]]/ {
			flush()
			if ($0 ~ /^[[:space:]]*$/) { print ""; next }
			buf = $0
			next
		}
		{
			line = $0
			sub(/^[[:space:]]+/, "", line)
			buf = (buf == "") ? line : buf " " line
		}
		END { flush() }
	'
}

# The version's section: everything after its "## [x.y.z]" heading up to the
# next "## [" heading. index() rather than a regex, so the dots in the version
# are literal; the closing bracket keeps 2.3.0 from matching 2.3.0.1.
SECTION="$(awk -v want="## [${VERSION}]" '
	index($0, "## [") == 1 {
		if (found) { exit }
		if (index($0, want) == 1) { found = 1; next }
	}
	found { print }
' "$CHANGELOG" | sed -e '/[^[:space:]]/,$!d' | unwrap)"

[ -n "$(printf '%s' "$SECTION" | tr -d '[:space:]')" ] ||
	fail "$CHANGELOG has no section for ${VERSION}, or it is empty"

ZIP="${SLUG}-${VERSION}.zip"

cat <<EOF
## Installing

Download **${ZIP}** from the assets below. In WordPress, go to **Plugins → Add Plugin → Upload Plugin** and upload it. To update a copy you installed this way, upload the new zip and choose **Replace current with uploaded**.

The **Source code** archives that GitHub adds to every release are the development repository, with tests, build tooling and a folder named after the version. They are not meant to be installed.

**Requires:** WordPress ${WP_MIN} or later, PHP ${PHP_MIN} or later, and [The Events Calendar](https://wordpress.org/plugins/the-events-calendar/) (the free version), which must be active first.

## Changes in ${VERSION}

${SECTION}
EOF

if [ -n "${GITHUB_REPOSITORY:-}" ]; then
	printf '\nEarlier versions are listed in [CHANGELOG.md](%s/%s/blob/v%s/CHANGELOG.md).\n' \
		"${GITHUB_SERVER_URL:-https://github.com}" "$GITHUB_REPOSITORY" "$VERSION"
fi
