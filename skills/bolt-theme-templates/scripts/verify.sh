#!/usr/bin/env bash
set -e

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

BOLT_CONFIG="config/bolt/config.yaml"

echo "=========================================================="
echo " Bolt CMS Theme Templates & Architecture Verification"
echo " Project root: $BASE_DIR"
echo "=========================================================="

# True when a template contains a real {% setcontent %} tag (Twig comments {# … #} are ignored,
# so documentation such as "Rules: Zero setcontent." does not count).
has_setcontent_tag() {
    perl -0777 -ne 's/\{#.*?#\}//gs; exit(/\{%-?\s*setcontent\b/ ? 0 : 1)' "$1"
}

# Lists templates under a directory that contain a real {% setcontent %} tag.
find_setcontent_tags() {
    find "$1" -type f -name "*.twig" 2>/dev/null | while IFS= read -r tpl; do
        if has_setcontent_tag "$tpl"; then
            echo "$tpl"
        fi
    done
}

FAILED=0
WARNINGS=0

# -------------------------------------------------------------
# 1. Detect Active Theme
# -------------------------------------------------------------
echo -n "[1/15] Detecting active theme... "
ACTIVE_THEME="default"
if [ -f "$BOLT_CONFIG" ]; then
    FOUND_THEME=$(grep -E "^theme:" "$BOLT_CONFIG" | head -n 1 | awk '{print $2}' | tr -d '"' | tr -d "'")
    if [ -n "$FOUND_THEME" ]; then
        ACTIVE_THEME="$FOUND_THEME"
    fi
fi

THEME_DIR="public/theme/$ACTIVE_THEME"
if [ ! -d "$THEME_DIR" ]; then
    echo "FAILED: Theme directory '$THEME_DIR' does not exist."
    exit 1
fi
echo "PASSED (Theme: '$ACTIVE_THEME')"

# -------------------------------------------------------------
# 2. Check Directory Structure & Layout Shell (Integration Contract)
# -------------------------------------------------------------
echo -n "[2/15] Checking architectural directories and partials/_master.twig... "
STRUCT_ERRORS=()
for d in components containers pages; do
    [ -d "$THEME_DIR/$d" ] || STRUCT_ERRORS+=("Missing $d/ folder")
done
MASTER="$THEME_DIR/partials/_master.twig"
if [ ! -f "$MASTER" ]; then
    STRUCT_ERRORS+=("Missing partials/_master.twig (the layout every page extends)")
elif ! grep -qE "\{%-?[[:space:]]*block[[:space:]]+main[[:space:]]*-?%\}" "$MASTER"; then
    STRUCT_ERRORS+=("partials/_master.twig does not define {% block main %}")
fi

if [ ${#STRUCT_ERRORS[@]} -eq 0 ]; then
    echo "PASSED (components/, containers/, pages/ and partials/_master.twig with block main)"
else
    echo "WARNING"
    for err in "${STRUCT_ERRORS[@]}"; do
        echo "  - $err"
    done
    WARNINGS=$((WARNINGS + 1))
fi

# -------------------------------------------------------------
# 3. Strict Pure Component Audit: ZERO setcontent in components/
# -------------------------------------------------------------
echo -n "[3/15] Auditing pure components (ZERO setcontent rule)... "
SETCONTENT_VIOLATIONS=0

# Find all components directories (both top-level and page-scoped)
COMPONENT_DIRS=$(find "$THEME_DIR" -type d -name "components" 2>/dev/null || true)

if [ -n "$COMPONENT_DIRS" ]; then
    while IFS= read -r cdir; do
        VIOLATIONS=$(find_setcontent_tags "$cdir")
        if [ -n "$VIOLATIONS" ]; then
            echo ""
            echo "  VIOLATION: setcontent found inside pure component directory '$cdir':"
            echo "$VIOLATIONS" | sed 's/^/    - /'
            SETCONTENT_VIOLATIONS=$((SETCONTENT_VIOLATIONS + 1))
        fi
    done <<< "$COMPONENT_DIRS"

    if [ $SETCONTENT_VIOLATIONS -gt 0 ]; then
        echo "FAILED: Pure components must NEVER call setcontent. Data must be passed via props."
        FAILED=1
    else
        echo "PASSED (All components are pure with zero setcontent)"
    fi
else
    echo "PASSED (No dedicated components/ directory to audit yet)"
fi

# -------------------------------------------------------------
# 4. Page Orchestrator Audit: every page extends a layout
# -------------------------------------------------------------
echo -n "[4/15] Auditing page orchestrators in pages/... "
if [ -d "$THEME_DIR/pages" ]; then
    PAGE_FILES=$(find "$THEME_DIR/pages" -name "*.twig" ! -path "*/components/*" 2>/dev/null || true)
    PAGE_COUNT=0
    NOT_EXTENDING=()
    while IFS= read -r page; do
        [ -z "$page" ] && continue
        PAGE_COUNT=$((PAGE_COUNT + 1))
        if ! grep -qE "\{%-?[[:space:]]*extends[[:space:]]" "$page"; then
            NOT_EXTENDING+=("$page")
        fi
    done <<< "$PAGE_FILES"

    if [ ${#NOT_EXTENDING[@]} -gt 0 ]; then
        echo "WARNING"
        for page in "${NOT_EXTENDING[@]}"; do
            echo "  - $page does not {% extends %} a layout (expected 'partials/_master.twig')"
        done
        WARNINGS=$((WARNINGS + 1))
    else
        echo "PASSED (Found $PAGE_COUNT page templates, all extending a layout)"
    fi
else
    echo "SKIPPED (No pages/ directory)"
fi

# -------------------------------------------------------------
# 5. Link Locale Safety Audit: locale_link usage
# -------------------------------------------------------------
echo -n "[5/15] Auditing URL localization safety (locale_link usage)... "
LOCALE_LINKS=$(grep -rn "locale_link(" "$THEME_DIR" --include="*.twig" 2>/dev/null || true)
if [ -n "$LOCALE_LINKS" ]; then
    echo "PASSED (Found locale_link calls wrapping template URLs)"
else
    echo "WARNING: No locale_link() calls found. Multilingual routing may lose active locale."
    WARNINGS=$((WARNINGS + 1))
fi

# -------------------------------------------------------------
# 6. Translation Fallback Trap: __('key')|default('…')
#    The translator returns the key itself for a missing translation, so the
#    default never renders; every key must exist in every catalog instead.
# -------------------------------------------------------------
echo -n "[6/15] Checking for __('key')|default(...) fallbacks... "
DEFAULT_TRAPS=$(grep -rnE "__\([^)]*\)\|default\(" "$THEME_DIR" --include="*.twig" --exclude-dir=node_modules 2>/dev/null || true)
if [ -n "$DEFAULT_TRAPS" ]; then
    echo "WARNING"
    echo "  The default never applies (a missing key renders as the key). Add the keys to translations/messages.<locale>.xlf:"
    echo "$DEFAULT_TRAPS" | head -10 | sed 's/^/    - /'
    WARNINGS=$((WARNINGS + 1))
else
    echo "PASSED"
fi

# -------------------------------------------------------------
# 7. Same interface text everywhere: lightbox labels on every gallery container, and no
#    aria-label typed in one language on a multilingual site.
# -------------------------------------------------------------
echo -n "[7/15] Checking lightbox labels and translated aria-labels... "
# Every opening tag whose class list holds photoswipe-gallery (not __link / __caption) must
# include components/ui/lightbox-labels.twig, or PhotoSwipe shows English buttons there.
UNLABELLED=$(find "$THEME_DIR" -name "*.twig" -not -path "*/node_modules/*" -print0 2>/dev/null | xargs -0 perl -0777 -ne '
    s/\{#.*?#\}//gs;
    while (/<(?:div|figure|section|ul)\b[^>]*?class="[^"]*\bphotoswipe-gallery\b(?!__)[^"]*"[^>]*>/gs) {
        my $tag = $&;
        print "$ARGV\n" unless $tag =~ /lightbox-labels|data-pswp-close-title/;
    }' 2>/dev/null | sort -u || true)
LOCALE_COUNT=$(grep -E "^\s*app_locales:" config/services.yaml 2>/dev/null | head -n 1 | sed -E "s/[[:space:]]+#.*$//; s/^[[:space:]]*app_locales:[[:space:]]*//" | tr -d "\"'" | tr '|' '\n' | grep -c . || true)
LITERAL_LABELS=""
if [ "${LOCALE_COUNT:-1}" -gt 1 ]; then
    # Brand and social names ("Facebook") are the same in every language; anything else is text.
    LITERAL_LABELS=$(grep -rnE 'aria-label="[A-Za-zÀ-ž][^"{]*"' "$THEME_DIR" --include="*.twig" --exclude-dir=node_modules --exclude-dir=helper-pages 2>/dev/null \
        | grep -vE 'aria-label="(Facebook|Instagram|LinkedIn|YouTube|X|Twitter|TikTok|GitHub|WhatsApp|Pinterest)"' || true)
fi
if [ -n "$UNLABELLED" ]; then
    echo "FAILED"
    echo "  Gallery containers without the lightbox labels (add {{ include('components/ui/lightbox-labels.twig') }}):"
    echo "$UNLABELLED" | sed "s#^$THEME_DIR/#    - #"
    FAILED=$((FAILED + 1))
elif [ -n "$LITERAL_LABELS" ]; then
    echo "WARNING"
    echo "  aria-labels typed in one language on a multilingual site — move them to the catalogs (__('a11y.…')):"
    echo "$LITERAL_LABELS" | head -10 | sed "s#^$THEME_DIR/##; s/^/    - /" | cut -c1-160
    WARNINGS=$((WARNINGS + 1))
else
    echo "PASSED"
fi

# -------------------------------------------------------------
# 8. Undefined Tailwind Classes (colour/token utilities missing from the build)
# -------------------------------------------------------------
echo -n "[8/15] Checking template classes against the compiled css/index.css... "
CSS_OUT="$THEME_DIR/css/index.css"
if [ ! -s "$CSS_OUT" ]; then
    echo "SKIPPED (css/index.css not built yet — run npm run prod in the theme)"
else
    # Twig comments are stripped first, so prose such as "call-to-action" is not mistaken for a class.
    # A utility must start a token (not follow a letter, digit or hyphen), so ids and slugs such as
    # "jak-to-funguje" or "back-to-top" are not read as to-*/from-* gradient utilities.
    # The name is read whole (possessive, no backtracking): text-h2-sm stays text-h2-sm, not text-h.
    # Arbitrary values (border-b-(length:--hairline), text-[0.9rem]) are skipped: they name no token,
    # and cut at the bracket they would be reported as border-b / text.
    MISSING_CLASSES=$(find "$THEME_DIR" -name "*.twig" -not -path "*/helper-pages/*" -not -path "*/node_modules/*" -print0 2>/dev/null \
        | xargs -0 perl -0777 -ne 's/\{#.*?#\}//gs; print' 2>/dev/null \
        | perl -ne 'print "$1\n" while /(?<![\w-])((?:bg|text|border|ring|outline|fill|stroke|from|via|to|divide|decoration|accent|caret|shadow)-[a-z][a-z0-9]*+(?:-[a-z0-9]++)*+)(?!-?[(\[])/g' \
        | grep -vE '^stroke-(linecap|linejoin|width|dasharray|dashoffset|miterlimit|opacity)$' \
        | sort -u | while read -r cls; do
            grep -qE -- "${cls}([^a-zA-Z0-9-]|\$)" "$CSS_OUT" || echo "$cls"
        done)
    # Integration Contract utilities (bolt-tailwind-theme) used in class="…" or in a {% set … = '…' %}
    # class variable. The skills' shared partials rely on them; in a theme that never defined one,
    # Tailwind generates nothing (a page without section padding, a button that looks like text).
    CONTRACT_UTILITIES="wrapper px-edge py-section no-scrollbar btn btn-primary btn-secondary btn-outline btn-ghost btn-on-accent btn-on-accent-outline card link-arrow cms-redactor"
    USED_TOKENS=$(find "$THEME_DIR" -name "*.twig" -not -path "*/node_modules/*" -print0 2>/dev/null \
        | xargs -0 perl -0777 -ne 's/\{#.*?#\}//gs; print' 2>/dev/null \
        | perl -ne 'while (/class="([^"]*)"|\{%-?\s*set\s+\w+\s*=\s*\x27([^\x27]*)\x27/g) { print "$_\n" for split /\s+/, ($1 // $2) }' \
        | sort -u)
    for cls in $CONTRACT_UTILITIES; do
        if grep -qxF -- "$cls" <<< "$USED_TOKENS" && ! grep -qE -- "\.${cls}([^a-zA-Z0-9_-]|\$)" "$CSS_OUT"; then
            MISSING_CLASSES=$(printf '%s\n%s' "$MISSING_CLASSES" "$cls (Integration Contract utility — define it in css/tailwind/index.css, see bolt-tailwind-theme)" | sed '/^$/d')
        fi
    done
    if [ -n "$MISSING_CLASSES" ]; then
        echo "WARNING"
        echo "  Classes used in templates but not generated (undefined token names?):"
        echo "$MISSING_CLASSES" | head -30 | sed 's/^/    - /'
        echo "  Rebuild with npm run prod first; prose words in templates can appear as false positives."
        WARNINGS=$((WARNINGS + 1))
    else
        echo "PASSED (every colour/token and Integration Contract utility used in templates exists in the build)"
    fi
fi

# -------------------------------------------------------------
# 9. Canonical Tailwind classes (the IDE's "can be written as" hint)
# -------------------------------------------------------------
echo -n "[9/15] Checking that Tailwind classes use their canonical (token) form... "
CANONICAL_SCRIPT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/canonical-classes.mjs"
if ! command -v node > /dev/null 2>&1; then
    echo "SKIPPED (node not available)"
else
    set +e
    CANONICAL_OUT=$(node "$CANONICAL_SCRIPT" --theme "$THEME_DIR" 2>&1)
    CANONICAL_STATUS=$?
    set -e
    if [ $CANONICAL_STATUS -eq 0 ]; then
        echo "PASSED (no class has a shorter token form)"
    elif [ $CANONICAL_STATUS -eq 2 ]; then
        echo "$CANONICAL_OUT" | sed 's/^SKIPPED: /SKIPPED (/; s/$/)/'
    else
        echo "FAILED"
        echo "$CANONICAL_OUT" | head -40 | sed 's/^/    /'
        echo "  Fix: node $CANONICAL_SCRIPT --fix, review the diff (a value match is not always a meaning match), npm run prod."
        FAILED=1
    fi
fi

# -------------------------------------------------------------
# 10. Twig Syntax Linting
# -------------------------------------------------------------
echo -n "[10/15] Linting Twig syntax via bin/console lint:twig... "
if [ -f "bin/console" ]; then
    if php bin/console lint:twig "$THEME_DIR" > /dev/null 2>&1; then
        echo "PASSED (0 syntax errors in $THEME_DIR)"
    else
        echo "FAILED: Twig syntax error detected."
        php bin/console lint:twig "$THEME_DIR" || true
        FAILED=1
    fi
else
    echo "SKIPPED (bin/console not available)"
fi

# -------------------------------------------------------------
# 11. Search page: Bolt serves /search and /{_locale}/search on every site
# -------------------------------------------------------------
echo "[11/15] Checking the search page (template, locale, escaping, live results)..."
yaml_value() { grep -E "^$1:" "$2" 2>/dev/null | head -n 1 | sed -E "s/^$1:[[:space:]]*//; s/[[:space:]]+#.*$//" | tr -d "\"'"; }
SEARCH_TEMPLATE=$(yaml_value search_results_template "$THEME_DIR/theme.yaml")
[ -z "$SEARCH_TEMPLATE" ] && SEARCH_TEMPLATE=$(yaml_value search_results_template "$BOLT_CONFIG")
[ -z "$SEARCH_TEMPLATE" ] && SEARCH_TEMPLATE=$(yaml_value listing_template "$BOLT_CONFIG")
if [ -z "$SEARCH_TEMPLATE" ] || [ ! -f "$THEME_DIR/$SEARCH_TEMPLATE" ]; then
    echo "  ✗ FAILED: the search template '${SEARCH_TEMPLATE:-(none)}' does not exist in $THEME_DIR — run scaffold.sh (search.twig → pages/search/search.twig)"
    FAILED=$((FAILED + 1))
else
    echo "  ✓ search_results_template: $SEARCH_TEMPLATE exists"
    # The search template and everything under its folder (page-scoped components, the extended page)
    SEARCH_FILES=$( { echo "$THEME_DIR/$SEARCH_TEMPLATE"; perl -ne "print \"$THEME_DIR/\$1\n\" if /\{%-?\s*extends\s+'([^']+)'/" "$THEME_DIR/$SEARCH_TEMPLATE"; } | sort -u)
    SEARCH_DIRS=$(for f in $SEARCH_FILES; do [ -f "$f" ] && dirname "$f"; done | sort -u | grep -vx "$THEME_DIR" || true)
    SEARCH_SCOPE=$( { echo "$SEARCH_FILES"; for d in $SEARCH_DIRS; do find "$d" -name '*.twig'; done; } | sort -u | while read -r f; do [ -f "$f" ] && echo "$f"; done)
    # path('search') is always the default locale: a form posting there sends /en/search visitors to Czech results.
    LOCALE_LOST=$(grep -rnE "action=\"\{\{ *path\('search'\) *\}\}\"" "$THEME_DIR" --include='*.twig' 2>/dev/null | grep -v node_modules || true)
    if [ -n "$LOCALE_LOST" ]; then
        echo "  ✗ FAILED: a search form posts to path('search'), the default locale only — use the current route (see pages/search/components/search-form.twig):"
        echo "$LOCALE_LOST" | sed 's/^/      /'
        FAILED=$((FAILED + 1))
    fi
    # {{ __() }} printed directly is not escaped, and the term keeps the HTML cleaner's allowed tags.
    # Only direct prints: a __() result passed to a component — {% include … with %} or {{ include(…) }} —
    # is escaped there (|e would double it); the live check catches a component that prints it raw.
    UNESCAPED=$(echo "$SEARCH_SCOPE" | xargs perl -0777 -ne 's/\{#.*?#\}//gs; while (/\{\{(.*?)\}\}/gs) { my $e = $1; next if $e =~ /^\s*-?\s*(?:include|source)\s*\(/; print "$ARGV: {{$e}}\n" if $e =~ /__\([^)]*?:\s*(?:searchTerm|search|term)\s*[,}]/ }' 2>/dev/null || true)
    if [ -n "$UNESCAPED" ]; then
        echo "  ✗ FAILED: {{ __() }} prints the search term unescaped — write searchTerm|e (Bolt's cleaner keeps tags like <img> and <a>):"
        echo "$UNESCAPED" | sed 's/^/      /'
        FAILED=$((FAILED + 1))
    fi
    [ -z "$LOCALE_LOST" ] && [ -z "$UNESCAPED" ] && echo "  ✓ the form keeps the locale and the term is escaped"
fi

# Live: against BOLT_BASE_URL, else PHP's built-in server started for this check.
# The value only: services.yaml may carry a comment after it (app_locales: cs|en # app_locales: en|nl|…).
LOCALES=$(grep -E "^\s*app_locales:" config/services.yaml 2>/dev/null | head -n 1 | sed -E "s/[[:space:]]+#.*$//; s/^[[:space:]]*app_locales:[[:space:]]*//" | tr -d "\"'" | tr '|' ',')
DEFAULT_LOCALE=$(grep -E "^\s*locale:" config/services.yaml 2>/dev/null | head -n 1 | sed -E "s/[[:space:]]+#.*$//; s/^[[:space:]]*locale:[[:space:]]*//" | tr -d "\"'")
if [ -n "$DEFAULT_LOCALE" ] && [ -n "$LOCALES" ]; then
    LOCALES=$( { echo "$DEFAULT_LOCALE"; echo "$LOCALES" | tr ',' '\n'; } | awk 'NF && !seen[$0]++' | paste -sd, - )
fi
SEARCH_BASE=""
LIVE_OFF=""
SERVER_PID=""
if [ -n "${BOLT_BASE_URL:-}" ] && curl -s --max-time 10 -o /dev/null "$BOLT_BASE_URL"; then
    SEARCH_BASE="${BOLT_BASE_URL%/}"
elif [ "${BOLT_LIVE_CHECKS:-}" = "off" ]; then
    # Set by bolt-audit: a server of the project runs on the database its .env names.
    LIVE_OFF=1
elif command -v php > /dev/null 2>&1 && [ -f public/index.php ]; then
    PORT=$((18000 + RANDOM % 1000))
    # The project's .env may limit trusted hosts to the production domain; 127.0.0.1 must pass here.
    SYMFONY_TRUSTED_HOSTS='' php -S "127.0.0.1:$PORT" -t public "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/php-server-router.php" > /dev/null 2>&1 &
    SERVER_PID=$!
    trap '[ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null' EXIT
    for _ in $(seq 1 30); do
        curl -s --max-time 2 -o /dev/null "http://127.0.0.1:$PORT/" && { SEARCH_BASE="http://127.0.0.1:$PORT"; break; }
        sleep 0.5
    done
fi
if [ -n "$LIVE_OFF" ]; then
    echo "  SKIPPED: the live search check is off (BOLT_LIVE_CHECKS=off) — run it with BOLT_BASE_URL"
elif [ -z "$SEARCH_BASE" ]; then
    echo "  ✗ FAILED: no site to test against — set BOLT_BASE_URL, or make PHP's built-in server start (php -S, database reachable)"
    FAILED=$((FAILED + 1))
else
    echo "  (live check against $SEARCH_BASE${SERVER_PID:+, PHP built-in server}; locales: ${LOCALES:-default only})"
    if php "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-search.php" --base-url="$SEARCH_BASE" --locales="$LOCALES" ${BOLT_SEARCH_TERM:+--term="$BOLT_SEARCH_TERM"}; then
        :
    else
        FAILED=$((FAILED + $?))
    fi
fi
# wait reaps the server, so bash prints no "Terminated" notice into the next step's line.
[ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null && { wait "$SERVER_PID" 2>/dev/null || true; SERVER_PID=""; }

# -------------------------------------------------------------
# 12. Links opening a new tab: rel="noopener noreferrer"
#     Every link that opens a new tab carries rel with both noopener and noreferrer, except the
#     author credit to tvondracek.cz: rel="noopener" only, so the portfolio sees the referring site.
#     Covers target="_blank", targets set by Twig, target: '_blank' in Twig hashes and the catalogs.
# -------------------------------------------------------------
echo -n "[12/15] Checking rel on links that open a new tab (templates and translations)... "
BLANK_ISSUES=$(php "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-new-tab-links.php" "$THEME_DIR" translations 2>&1 || true)
if [ -n "$BLANK_ISSUES" ]; then
    echo "FAILED"
    echo "$BLANK_ISSUES" | sed 's/^/      /'
    FAILED=$((FAILED + 1))
else
    echo "PASSED"
fi

# -------------------------------------------------------------
# 13. Parameters of printed translations are escaped
#     Bolt's __() is HTML-safe: {{ __('key', { '%name%': value }) }} prints `value` unescaped, so a
#     record field or theme.yaml value with markup becomes markup on the page. Every parameter of a
#     printed __() goes through |e (numbers and macro output excepted).
# -------------------------------------------------------------
echo -n "[13/15] Checking that parameters of printed translations are escaped... "
TRANS_ISSUES=$(php "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-trans-params.php" "$THEME_DIR" 2>&1 || true)
if [ -n "$TRANS_ISSUES" ]; then
    echo "FAILED"
    echo "$TRANS_ISSUES" | sed 's/^/      /'
    echo "      Bolt prints __() and its parameters unescaped: add |e to each parameter (SKILL.md, Escaping)."
    FAILED=$((FAILED + 1))
else
    echo "PASSED"
fi

# -------------------------------------------------------------
# 14. Record values in attributes
#     A text field Bolt prints as HTML (its default) reaches Twig as markup Twig never escapes; the
#     HTML cleaner leaves `"` alone, so a quote in a title ends alt="…". Plain-text fields
#     (bolt-contenttypes rule 7) are escaped by Twig. Bolt's |title / |excerpt need |e there, and a
#     field used as a URL needs a scheme check.
# -------------------------------------------------------------
echo -n "[14/15] Checking record values printed into attributes... "
ATTR_ISSUES=$(php "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-attribute-values.php" "$THEME_DIR" config/bolt/contenttypes.yaml 2>&1 || { s=$?; [ "$s" -le 1 ] || printf '\nFAIL check-attribute-values.php stopped with exit status %s — the templates were not checked\n' "$s"; })
ATTR_FAILS=$(echo "$ATTR_ISSUES" | grep -c '^FAIL' || true)
ATTR_WARNS=$(echo "$ATTR_ISSUES" | grep -c '^WARN' || true)
if [ "$ATTR_FAILS" -gt 0 ]; then
    echo "FAILED"
    FAILED=$((FAILED + 1))
elif [ "$ATTR_WARNS" -gt 0 ]; then
    echo "WARNING"
    WARNINGS=$((WARNINGS + ATTR_WARNS))
else
    echo "PASSED"
fi
[ -n "$ATTR_ISSUES" ] && echo "$ATTR_ISSUES" | sed 's/^/      /'

# -------------------------------------------------------------
# 15. Translation catalogs are written by hand
#     Bolt's stock translation.yaml enables php-translation's auto_add_missing_translations: every
#     text the translator cannot find (flash messages, form labels, typed values) is stored in
#     translations/ wherever the profiler runs (dev, functional tests). It must be off, and the
#     units it already added (target = source, or placeholders filled in) removed.
# -------------------------------------------------------------
echo -n "[15/15] Checking that the translator does not write into the catalogs... "
SKILLS_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd -P)"
AUTO_ADD=$(php -r '
    $f = "config/packages/translation.yaml";
    if (! is_file($f)) { exit; }
    $in = false;
    foreach (file($f) as $line) {
        if (preg_match("/^\s*auto_add_missing_translations:/", $line)) { $in = true; continue; }
        if ($in && preg_match("/^\s*enabled:\s*(\S+)/", $line, $m)) { echo strtolower($m[1]); exit; }
        if ($in && preg_match("/^\S/", $line)) { exit; }
    }' 2>/dev/null)
STALE_UNITS=""
if [ -d translations ] && [ -f "$SKILLS_ROOT/scripts/clean-xliff.php" ]; then
    CLEAN_STATUS=0
    CLEAN_OUTPUT=$(php "$SKILLS_ROOT/scripts/clean-xliff.php" --dry-run translations 2>&1) || CLEAN_STATUS=$?
    STALE_UNITS=$(echo "$CLEAN_OUTPUT" | grep '^would remove' || true)
    # 0: nothing to remove, 1: units listed. Anything else: the script died and checked nothing.
    [ "$CLEAN_STATUS" -le 1 ] || STALE_UNITS="clean-xliff.php stopped with exit status $CLEAN_STATUS — the catalogs were not checked"
fi
if [ "$AUTO_ADD" = "true" ]; then
    echo "FAILED"
    echo "      config/packages/translation.yaml: auto_add_missing_translations.enabled is true — set it to false (SKILL.md section 4)."
    FAILED=$((FAILED + 1))
elif [ -n "$STALE_UNITS" ]; then
    echo "FAILED"
    echo "$STALE_UNITS" | sed 's/^/      /'
    echo "      Remove them: php $SKILLS_ROOT/scripts/clean-xliff.php translations"
    FAILED=$((FAILED + 1))
else
    echo "PASSED"
fi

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
