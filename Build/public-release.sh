#!/bin/bash
# Puts a release of this repository into the public repository github.com/learntube/lms3scormplayer: the files of
# the release tag, without the CI configuration of the internal GitLab, as one commit on main with the same tag.
# The history of this repository stays internal; the public history starts with 14.0.4.
#
#   Build/public-release.sh <checkout of the public repository> [<tag>, default: the version of ext_emconf.php]
#
# The job "github" in .gitlab-ci.yml runs it for every version tag and pushes the result. By hand: look at the
# commit, then git -C <checkout> push origin main <tag>
# The pushes of main and of the tag start the rendering of the manual on docs.typo3.org (webhook of the repository).
# Needs git only (the CI image has no rsync).
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
public=$(cd "${1:?give the checkout of the public repository}" && pwd -P)
tag=${2:-$(php -r '$_EXTKEY = "x"; $EM_CONF = []; include $argv[1]; echo $EM_CONF["x"]["version"];' "$root/ext_emconf.php")}

git -C "$root" rev-parse -q --verify "refs/tags/$tag" > /dev/null || { echo "this repository has no tag $tag"; exit 1; }
[ "$(git -C "$public" rev-parse --show-toplevel)" = "$public" ] || { echo "$public is not a checkout"; exit 1; }
[ "$(git -C "$public" branch --show-current)" = main ] || { echo "$public is not on main"; exit 1; }
[ -z "$(git -C "$public" status --porcelain)" ] || { echo "$public has uncommitted changes"; exit 1; }
if git -C "$public" rev-parse -q --verify "refs/tags/$tag" > /dev/null; then echo "$public has the tag $tag already"; exit 1; fi

# The files of the tag replace all files of the checkout; files that the tag no longer has disappear.
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
find "$public" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
GIT_INDEX_FILE="$work/index" git -C "$root" read-tree "$tag^{tree}"
GIT_INDEX_FILE="$work/index" git -C "$root" --work-tree="$public" checkout-index --all --force
rm -f "$public/.gitlab-ci.yml"

git -C "$public" add -A
git -C "$public" commit -q -m "Release $tag"
git -C "$public" tag -a "$tag" -m "$tag"
git -C "$public" log --oneline -1
echo "next: git -C $public push origin main $tag"
