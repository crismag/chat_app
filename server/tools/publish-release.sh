#!/usr/bin/env bash
# Puts a built release on the branch the host watches, as one new commit. The
# branch only ever moves forward, because the host pulls it, and never back to
# an older commit when two merges finish out of order.
#
#   server/tools/publish-release.sh <release folder> <branch>
set -euo pipefail
release="$(cd "$1" && pwd)"
branch="$2"
cd "$(dirname "$0")/../.."
source_commit="$(git rev-parse HEAD)"
git_dir="$(git rev-parse --absolute-git-dir)"

parent=()
found=0
git ls-remote --exit-code --heads origin "refs/heads/${branch}" >/dev/null || found=$?
# 2 means there is no such branch yet. Anything else is a failure to ask.
if [ "${found}" -eq 0 ]; then
  git fetch --depth=1 origin "refs/heads/${branch}"
  parent=(-p "$(git rev-parse FETCH_HEAD)")
  released="$(git log -1 --format=%s FETCH_HEAD)"
  released="${released#Release }"
  if [ "${released}" != "${source_commit}" ] && git merge-base --is-ancestor "${source_commit}" "${released}" 2>/dev/null; then
    echo "${released} is newer and already released."
    exit 0
  fi
elif [ "${found}" -ne 2 ]; then
  echo "Could not read ${branch}." >&2
  exit 1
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
