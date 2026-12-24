#!/bin/sh
# Clones the Icinga code that PHPStan, Rector and PHPUnit need next to the module, as in a local setup.
# Releases, so CI checks against what users install. Keep them in line with doc/01-Installation.md.
set -e
cd "$(dirname "$0")/../.."

clone() {
    git -c advice.detachedHead=false clone -q --depth 1 --branch "$2" "https://github.com/Icinga/$1.git" "$1"
}

clone icingaweb2 v2.14.1
clone icinga-php-library v1.2.2
clone icinga-php-thirdparty v1.1.0
clone icingadb-web v1.5.2
clone icingaweb2-module-graphite v1.3.1
