#!/usr/bin/env bash
# Next release version for .github/workflows/release.yml. Usage: scripts/next-version.sh patch|minor|major
# Prints `next=X.Y.Z` and `tag=vX.Y.Z` (GITHUB_OUTPUT format). Run from the repo root with the tags fetched.
#
# The git tags are the only source of truth: the app carries no version in its files (the Docker build
# receives it from the tag). The highest plain release tag (vX.Y.Z or X.Y.Z) is bumped; prereleases
# (v1.0.0-rc1) and other tags are ignored. With no tag yet, the base is 0.0.0.
set -euo pipefail

BUMP="${1:-}"
case "$BUMP" in patch | minor | major) ;; *) echo "usage: $0 patch|minor|major" >&2; exit 2 ;; esac

TAGS=$(git tag -l | sed -nE 's/^v?([0-9]+\.[0-9]+\.[0-9]+)$/\1/p')
CURRENT=$(printf '%s\n' "0.0.0" $TAGS | sort -t. -k1,1n -k2,2n -k3,3n | tail -n1)

IFS=. read -r MAJ MIN PAT <<< "$CURRENT"
case "$BUMP" in
  major) NEXT="$((MAJ + 1)).0.0" ;;
  minor) NEXT="${MAJ}.$((MIN + 1)).0" ;;
  patch) NEXT="${MAJ}.${MIN}.$((PAT + 1))" ;;
esac

for t in "v${NEXT}" "${NEXT}"; do
  if git rev-parse -q --verify "refs/tags/${t}" > /dev/null; then
    echo "::error::Tag ${t} already exists. Choose a different increment." >&2
    exit 1
  fi
done

echo "Releasing ${CURRENT} -> ${NEXT}" >&2
echo "next=${NEXT}"
echo "tag=v${NEXT}"
