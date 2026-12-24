#!/bin/sh
# Keeps the libraries in public/js/vendor as unchanged copies of the npm packages in package.json. Node runs in its
# container, node_modules only in there.
# Usage: ./vendor.sh            install the versions of package.json, update package-lock.json and the copies
#        ./vendor.sh --check    fail if a copy differs from its package in package-lock.json
#        ./vendor.sh --audit    known vulnerabilities in package-lock.json
cd "$(dirname "$0")" || exit 1

if [ -z "$IN_CONTAINER" ]; then
    exec docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/module -w /module -e IN_CONTAINER=1 -e HOME=/tmp \
        -e NPM_CONFIG_UPDATE_NOTIFIER=false \
        node:22-alpine sh vendor.sh "$@"
fi

set -e
# Package file, copy in public/js/vendor
FILES="cytoscape/dist/cytoscape.min.js cytoscape.min.js
elkjs/lib/elk.bundled.js elk.bundled.min.js
cytoscape-elk/dist/cytoscape-elk.js cytoscape-elk.js"

if [ "$1" = "--audit" ]; then
    exec npm audit
fi

mkdir -p /tmp/npm
cp package.json package-lock.json /tmp/npm/ 2> /dev/null || cp package.json /tmp/npm/
if [ "$1" = "--check" ]; then
    # Fails if package-lock.json does not match package.json
    npm ci --prefix /tmp/npm --no-audit --no-fund --loglevel=error
    status=0
    echo "$FILES" | while read -r from to; do
        cmp -s "/tmp/npm/node_modules/$from" "public/js/vendor/$to" \
            || { echo "public/js/vendor/$to: differs from $from, run ./vendor.sh"; exit 1; }
    done || status=1
    exit $status
fi

npm install --prefix /tmp/npm --no-audit --no-fund --loglevel=error
cp /tmp/npm/package-lock.json .
echo "$FILES" | while read -r from to; do
    cp "/tmp/npm/node_modules/$from" "public/js/vendor/$to"
    echo "public/js/vendor/$to: $(node -p "require('/tmp/npm/node_modules/${from%%/*}/package.json').version")"
done
