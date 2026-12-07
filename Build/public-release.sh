#!/bin/bash
# Puts a release of this repository into the public repository github.com/learntube/lms3scormplayer: the files of
# the release tag, without the CI configuration of the internal GitLab, as one commit on main with the same tag.
# The history of this repository stays internal; the public history starts with 14.0.4.
#
#   Build/public-release.sh <checkout of the public repository> [<tag>, default: the version of ext_emconf.php]
#
# Then look at the commit and push it: git -C <checkout> push origin main <tag>
# The pushes of main and of the tag start the rendering of the manual on docs.typo3.org (webhook of the repository).
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
public=${1:?give the checkout of the public repository}
tag=${2:-$(php -r '$_EXTKEY = "x"; $EM_CONF = []; include $argv[1]; echo $EM_CONF["x"]["version"];' "$root/ext_emconf.php")}

git -C "$root" rev-parse -q --verify "refs/tags/$tag" > /dev/null || { echo "this repository has no tag $tag"; exit 1; }
[ "$(git -C "$public" rev-parse --show-toplevel)" = "$(cd "$public" && pwd -P)" ] || { echo "$public is not a checkout"; exit 1; }
[ "$(git -C "$public" branch --show-current)" = main ] || { echo "$public is not on main"; exit 1; }
[ -z "$(git -C "$public" status --porcelain)" ] || { echo "$public has uncommitted changes"; exit 1; }
if git -C "$public" rev-parse -q --verify "refs/tags/$tag" > /dev/null; then echo "$public has the tag $tag already"; exit 1; fi

work=$(mktemp -d)
trap 'git -C "$root" worktree remove --force "$work/tree" > /dev/null 2>&1 || true; rm -rf "$work"' EXIT
git -C "$root" worktree add -q --detach "$work/tree" "$tag"
rsync -a --delete --exclude=/.git --exclude=/.gitlab-ci.yml "$work/tree/" "$public/"

git -C "$public" add -A
git -C "$public" commit -q -m "Release $tag"
git -C "$public" tag -a "$tag" -m "$tag"
git -C "$public" log --oneline -1
echo "next: git -C $public push origin main $tag"
