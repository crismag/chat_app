#!/usr/bin/env bash
# Puts a built release on the branch the host watches, as one new commit. The
# branch only ever moves forward, because the host pulls it.
#
#   server/tools/publish-release.sh <release folder> <branch>
set -euo pipefail
release="$(cd "$1" && pwd)"
branch="$2"
cd "$(dirname "$0")/../.."
source_commit="$(git rev-parse HEAD)"
git_dir="$(git rev-parse --absolute-git-dir)"

parent=()
if git fetch --depth=1 origin "refs/heads/${branch}" 2>/dev/null; then
  parent=(-p "$(git rev-parse FETCH_HEAD)")
fi
export GIT_INDEX_FILE="${RUNNER_TEMP:-/tmp}/release-index.$$"
trap 'rm -f "${GIT_INDEX_FILE}"' EXIT
git --git-dir="${git_dir}" --work-tree="${release}" add --all --force .
tree="$(git --git-dir="${git_dir}" write-tree)"
if [ ${#parent[@]} -gt 0 ] && [ "${tree}" = "$(git rev-parse 'FETCH_HEAD^{tree}')" ]; then
  echo "Nothing changed since the last release."
  exit 0
fi
commit="$(git commit-tree "${tree}" "${parent[@]}" -m "Release ${source_commit}")"
git push origin "${commit}:refs/heads/${branch}"
