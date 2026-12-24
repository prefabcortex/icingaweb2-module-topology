#!/bin/sh
# Frontend tests of the plan: Playwright with Chromium in its Docker image, no Icinga, PHP or database needed.
# Keep the version of the image in line with @playwright/test in test/js/package.json.
# Usage: ./frontend.sh [playwright arguments], e.g. ./frontend.sh -g group
#
# For an extension: ./frontend.sh --extension <its folder> [playwright arguments] runs the tests in test/js of
# the extension on the same page, with the scripts in its public/js loaded, see doc/04-Extending.md.
cd "$(dirname "$0")" || exit 1

if [ -z "$IN_CONTAINER" ]; then
    if [ "$1" = "--extension" ]; then
        extension=$(cd "$OLDPWD" && cd "$2" && pwd) || exit 1
        shift 2
        set -- -v "$extension":/extension:ro -e EXTENSION=/extension -- "$@"
    else
        set -- -- "$@"
    fi

    # Up to "--" for Docker, the rest for Playwright
    docker=""
    while [ "$1" != "--" ]; do
        docker="$docker $1"
        shift
    done
    shift

    # shellcheck disable=SC2086
    exec docker run --rm --ipc=host -u "$(id -u):$(id -g)" -v "$PWD":/module -w /module -e IN_CONTAINER=1 \
        -e HOME=/tmp -e NPM_CONFIG_UPDATE_NOTIFIER=false $docker \
        mcr.microsoft.com/playwright:v1.66.1-noble sh frontend.sh "$@"
fi

set -e
cd test/js
npm ci --no-audit --no-fund --loglevel=error
npx lessc plan.less plan.css
if [ -n "$EXTENSION" ]; then
    # The page with the scripts of the extension, and its tests instead of ours
    node extension/page.js "$EXTENSION" > /tmp/plan.html
    export TOPOLOGY="$PWD" TOPOLOGY_PAGE=/tmp/plan.html NODE_PATH="$PWD/node_modules"
fi

exec npx playwright test "$@"
