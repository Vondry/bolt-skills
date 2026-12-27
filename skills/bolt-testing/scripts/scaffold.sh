#!/usr/bin/env bash
set -e

# bolt-testing scaffold: copies the test setup into a Bolt project. Existing files are kept;
# --update replaces the files that must stay identical to the skill's (tests/Smoke/*.php,
# tests/Integration/*Test.php). Never touches smoke-pages.yaml once it exists.
#
#   bash scaffold.sh [--update]

UPDATE=0
for arg in "$@"; do
    case "$arg" in
        --update) UPDATE=1 ;;
        *) echo "Usage: bash scaffold.sh [--update]"; exit 1 ;;
    esac
done

if [ ! -f "./config/services.yaml" ]; then
    echo "ERROR: run from the Bolt project root (config/services.yaml not found)."
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
EXAMPLES="$(cd "$SCRIPT_DIR/../examples" && pwd -P)"

copy() { # copy <example> <target> <always-identical: 0|1>
    local source="$EXAMPLES/$1" target="$2" identical="$3"
    mkdir -p "$(dirname "$target")"
    if [ ! -f "$target" ]; then
        cp "$source" "$target"
        echo "  created  $target"
    elif [ "$identical" = "1" ] && [ "$UPDATE" = "1" ] && ! cmp -s "$source" "$target"; then
        cp "$source" "$target"
        echo "  updated  $target"
    else
        echo "  kept     $target"
    fi
}

echo "bolt-testing scaffold"
copy phpunit.dist.xml phpunit.dist.xml 0
copy env.test .env.test 0
copy tests/bootstrap.php tests/bootstrap.php 0
copy tests/Integration/KernelTest.php tests/Integration/KernelTest.php 1
copy tests/Integration/ServiceWiringTest.php tests/Integration/ServiceWiringTest.php 1
copy tests/Smoke/ProductionServer.php tests/Smoke/ProductionServer.php 1
copy tests/Smoke/ProductionSmokeTest.php tests/Smoke/ProductionSmokeTest.php 1
copy tests/Smoke/router.php tests/Smoke/router.php 1
copy tests/Smoke/smoke-pages.yaml tests/Smoke/smoke-pages.yaml 0

# Static analysis covers tests/ too (bolt-code-quality keeps the paths in phpstan.dist.neon).
if [ -f phpstan.dist.neon ] && grep -qE '^[[:space:]]*-[[:space:]]*src([[:space:]]|$)' phpstan.dist.neon && ! grep -qE '^[[:space:]]*-[[:space:]]*tests([[:space:]]|$)' phpstan.dist.neon; then
    awk '{ print } !done && /^[[:space:]]*-[[:space:]]*src([[:space:]]|$)/ { match($0, /^[[:space:]]*/); print substr($0, 1, RLENGTH) "- tests"; done = 1 }' phpstan.dist.neon > phpstan.dist.neon.new && mv phpstan.dist.neon.new phpstan.dist.neon
    echo "  updated  phpstan.dist.neon (paths: tests)"
fi

grep -q '<testsuite name="smoke">' phpunit.dist.xml || echo "  next     phpunit.dist.xml: add the \"smoke\" suite and defaultTestSuite (SKILL.md Step 2)"
grep -q '"smoke"' composer.json || echo "  next     composer.json scripts: \"smoke\": \"@php vendor/bin/phpunit --testsuite smoke\" (SKILL.md Step 4)"
[ -f Makefile ] && ! grep -q '^smoke:' Makefile && echo "  next     Makefile: add the targets of $EXAMPLES/Makefile_snippet"
echo "  next     tests/Smoke/smoke-pages.yaml: the site's pages and what they show — php $SCRIPT_DIR/suggest-pages.php lists them"
