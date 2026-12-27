#!/usr/bin/env bash
set -e

# bolt-testing verification: the test setup (scripts/check-testing.php), then the production smoke test.
#
#   bash verify.sh               static checks + the smoke test on a local production server
#   bash verify.sh --no-run      static checks only
#   SMOKE_BASE_URL=https://www.example.cz bash verify.sh    the smoke test against a running site
#
# BOLT_BASE_URL (verify-all.sh --base-url) is not used: it usually points at the dev server, and the smoke test
# checks production mode.

RUN=1
for arg in "$@"; do
    case "$arg" in
        --no-run) RUN=0 ;;
    esac
done

# Detect Bolt CMS project root
if [ -f "./config/services.yaml" ]; then
    BASE_DIR="$(pwd)"
else
    DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    while [ "$DIR" != "/" ]; do
        if [ -f "$DIR/config/services.yaml" ]; then
            BASE_DIR="$DIR"
            break
        fi
        DIR="$(dirname "$DIR")"
    done
fi

if [ -z "$BASE_DIR" ] || [ ! -f "$BASE_DIR/config/services.yaml" ]; then
    echo "ERROR: Could not locate Bolt CMS project root (config/services.yaml not found)."
    exit 1
fi

cd "$BASE_DIR"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"

echo "=========================================================="
echo " Bolt CMS Tests & Production Smoke Test Verification"
echo " Project root: $BASE_DIR"
echo "=========================================================="

FAILED=0
WARNINGS=0
SECTION=0
TOTAL_SECTIONS=5

section() { SECTION=$((SECTION + 1)); echo ""; echo "[$SECTION/$TOTAL_SECTIONS] $1"; }
pass() { echo "  ✓ $1"; }
warn() { echo "  ⚠ WARNING: $1"; WARNINGS=$((WARNINGS + 1)); }
fail() { echo "  ✗ FAILED: $1"; FAILED=$((FAILED + 1)); }

while IFS= read -r line; do
    kind="${line%% *}"
    message="${line#* }"
    case "$kind" in
        SECTION) section "$message" ;;
        PASS) pass "$message" ;;
        WARN) warn "$message" ;;
        FAIL) fail "$message" ;;
        *) [ -n "$line" ] && echo "  $line" ;;
    esac
# A checker that dies prints no FAIL line: without this, a crash would count as a pass.
done < <(php "$SCRIPT_DIR/check-testing.php" "$BASE_DIR" 2>&1 || { s=$?; [ "$s" -le 1 ] || echo "FAIL check-testing.php stopped with exit status $s — what follows its last line above was not checked."; })

section "Running the production smoke test"
if [ "$RUN" -eq 0 ]; then
    warn "skipped (--no-run)"
elif [ ! -x vendor/bin/phpunit ] || [ ! -f tests/Smoke/ProductionSmokeTest.php ]; then
    fail "cannot run: vendor/bin/phpunit or tests/Smoke/ProductionSmokeTest.php missing"
else
    TARGET="${SMOKE_BASE_URL:-local production server}"
    set +e
    OUTPUT=$(vendor/bin/phpunit --testsuite smoke --colors=never 2>&1)
    STATUS=$?
    set -e
    SUMMARY=$(echo "$OUTPUT" | grep -E '^(OK|Tests:|FAILURES|ERRORS|OK, but)' | tail -1)
    if [ $STATUS -eq 0 ] && ! echo "$OUTPUT" | grep -q 'Skipped: '; then
        pass "smoke test against $TARGET: $SUMMARY"
    elif [ $STATUS -eq 0 ]; then
        warn "smoke test against $TARGET skipped: $(echo "$OUTPUT" | grep -A1 'skipped test' | tail -1 | sed 's/^ *//')"
    else
        fail "smoke test against $TARGET: $SUMMARY"
        echo "$OUTPUT" | sed -n '/^There w/,/^FAILURES\|^ERRORS/p' | grep -v '^$' | head -40 | sed 's/^/      /'
    fi
fi

echo ""
echo "=========================================================="
if [ $FAILED -ne 0 ]; then
    echo " VERIFICATION FAILED ($FAILED critical error(s), $WARNINGS warning(s))"
    exit 1
elif [ $WARNINGS -gt 0 ]; then
    echo " VERIFICATION PASSED with $WARNINGS warning(s)."
    exit 0
else
    echo " VERIFICATION PASSED (All checks green)."
    exit 0
fi
