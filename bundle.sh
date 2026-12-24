#!/bin/sh
# Builds topology-bundle.tar.gz: this module and its extensions, each in the folder Icinga Web expects.
# The module is taken as committed here, each extension with its newest version tag.
# Usage: ./bundle.sh [where the repositories of the extensions are], by default on GitHub
set -e
cd "$(dirname "$0")"

source="${1:-https://github.com/prefabcortex}"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

mkdir "$work/topology"
git archive HEAD | tar -x -C "$work/topology"
modules=topology

for name in background effects gauges shapes; do
    repository="$source/icingaweb2-module-topology-$name"
    tag=$(git ls-remote --tags --refs --sort=-v:refname "$repository" 'v*' | head -n 1 | sed 's|.*refs/tags/||')
    [ -n "$tag" ] || { echo "No version tag in $repository" >&2; exit 1; }

    git -c advice.detachedHead=false clone -q --depth 1 --branch "$tag" "$repository" "$work/clone"
    mkdir "$work/topology$name"
    git -C "$work/clone" archive HEAD | tar -x -C "$work/topology$name"
    rm -rf "$work/clone"

    modules="$modules topology$name"
    echo "topology$name $tag"
done

# shellcheck disable=SC2086
tar -czf topology-bundle.tar.gz --owner=0 --group=0 -C "$work" $modules
