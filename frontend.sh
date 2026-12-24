#!/bin/sh
# Frontend tests of the plan: Playwright with Chromium in its Docker image, no Icinga, PHP or database needed.
# Keep the version of the image in line with @playwright/test in test/js/package.json.
# Usage: ./frontend.sh [playwright arguments], e.g. ./frontend.sh -g group
cd "$(dirname "$0")" || exit 1

if [ -z "$IN_CONTAINER" ]; then
    exec docker run --rm --ipc=host -u "$(id -u):$(id -g)" -v "$PWD":/module -w /module -e IN_CONTAINER=1 \
        -e HOME=/tmp -e NPM_CONFIG_UPDATE_NOTIFIER=false \
        mcr.microsoft.com/playwright:v1.65.1-noble sh frontend.sh "$@"
fi

set -e
cd test/js
npm ci --no-audit --no-fund --loglevel=error
npx lessc plan.less plan.css
exec npx playwright test "$@"
