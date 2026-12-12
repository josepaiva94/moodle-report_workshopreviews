#!/bin/sh
# SPDX-License-Identifier: MIT
set -eu
out=${1:-dist}
mkdir -p "$out"
out=$(cd "$out" && pwd)
cd "$(dirname "$0")/.."
release=$(git show HEAD:version.php | awk -F"'" '/plugin->release/ {print $2}')
component=$(git show HEAD:version.php | awk -F"'" '/plugin->component/ {print $2}')
test "$component" = "report_workshopreviews"
test -n "$release"
archive="$out/$component-$release.zip"
git archive --format=zip --prefix=workshopreviews/ --output="$archive" HEAD
unzip -tq "$archive"
unzip -Z1 "$archive" | grep -Fxq 'workshopreviews/version.php'
if unzip -Z1 "$archive" | grep -Eq '(^|/)(docs|node_modules|scripts|\.git[^/]*|\.env)(/|$)'; then
    echo "Unexpected development files in plugin package" >&2
    exit 1
fi
printf '%s\n' "$archive"
