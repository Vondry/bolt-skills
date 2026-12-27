#!/usr/bin/env bash
# Runs the skills on a stock Bolt project: scaffolds a theme and the features, then checks that the site
# still boots and that the verifiers agree. CI runs it on a fresh `composer create-project bolt/project`.
#
#   bash tests/stock-project.sh scaffold /path/to/fresh-project   write into it (it is changed for good)
#   bash tests/stock-project.sh verify   /path/to/that-project    boot, lint, verifiers, every one with a result
#   bash tests/stock-project.sh crash    /path/to/that-project    verifiers must fail when their checker dies
#
# Before `scaffold` the project needs what the skills ask for: composer require symfony/lock, and
# `npm` for the theme build.
set -u

MODE="${1:-}"
PROJECT="${2:-}"
SKILLS="$(cd "$(dirname "${BASH_SOURCE[0]}")/../skills" && pwd -P)"
REPO="$(dirname "$SKILLS")"
THEME=acme
export APP_ENV=prod APP_DEBUG=0

if [ ! -f "$PROJECT/config/services.yaml" ]; then
    echo "Usage: bash tests/stock-project.sh scaffold|verify|crash /path/to/bolt-project"
    exit 2
fi
cd "$PROJECT" || exit 2

LOG="$(mktemp -d)"
trap 'rm -rf "$LOG"' EXIT
FAILED=0

# must <label> <command…>: runs the command, prints its output only when it fails
must() {
    local label="$1"
    shift
    if "$@" > "$LOG/out" 2>&1; then
        echo "ok    $label"
    else
        echo "FAIL  $label (exit $?)"
        tail -n 25 "$LOG/out" | sed 's/^/      /'
        FAILED=$((FAILED + 1))
    fi
}

finish() {
    echo ""
    if [ "$FAILED" -gt 0 ]; then
        echo "$FAILED step(s) failed"
        exit 1
    fi
    echo "All steps passed"
    exit 0
}

scaffold() {
    # The scripts overwrite theme files: only a project nobody has worked on.
    if [ ! -d "public/theme/$THEME" ] && ! grep -qE "^theme: *['\"]?(base-20|skeleton)" config/bolt/config.yaml; then
        echo "Refused: the active theme is not a stock one, this is not a fresh project."
        exit 2
    fi
    must "stock project boots" php bin/console cache:clear
    # The decisions of WORKFLOWS.md a scaffold cannot make: two languages, no writing into the catalogs.
    sed -i.bak -E "s/^( *app_locales:).*/\1 en|cs/" config/services.yaml && rm config/services.yaml.bak
    sed -i.bak -E "s/^( *locales:) *\[.*/\1 [en, cs]/" config/bolt/contenttypes.yaml && rm config/bolt/contenttypes.yaml.bak
    sed -i.bak -E "/auto_add_missing_translations:/,/enabled:/ s/(enabled:).*/\1 false/" config/packages/translation.yaml && rm config/packages/translation.yaml.bak
    must "bolt-theme-init" bash "$SKILLS/bolt-theme-init/scripts/scaffold.sh" "$THEME" "$PWD"
    must "bolt-tailwind-theme" cp "$SKILLS/bolt-tailwind-theme/examples/index.css" "public/theme/$THEME/css/tailwind/index.css"
    must "bolt-runtime-extensions" bash "$SKILLS/bolt-runtime-extensions/scripts/scaffold.sh"
    must "bolt-menu" bash "$SKILLS/bolt-menu/scripts/scaffold.sh" --profile=landing --templates --force
    must "bolt-theme-templates" bash "$SKILLS/bolt-theme-templates/scripts/scaffold.sh" --force
    must "bolt-cookie-consent" bash "$SKILLS/bolt-cookie-consent/scripts/scaffold.sh" --model=single --trackers=ga4 --purposes=web_operation,contact_form,contract,map_display
    must "bolt-legal-cz" bash "$SKILLS/bolt-legal-cz/scripts/scaffold.sh" --operator=trade --consumers --online-contracts
    must "bolt-map" bash "$SKILLS/bolt-map/scripts/scaffold.sh" --lat=50.0755 --lng=14.4378
    must "bolt-auth-screens" bash "$SKILLS/bolt-auth-screens/scripts/scaffold.sh"
    must "bolt-edit-links" bash "$SKILLS/bolt-edit-links/scripts/scaffold.sh"
    must "bolt-testing" bash "$SKILLS/bolt-testing/scripts/scaffold.sh"
    local file locale
    while IFS= read -r file; do
        locale="${file%.xlf}"
        locale="${locale##*.}"
        must "texts ${file#"$SKILLS/"}" php "$REPO/scripts/merge-xliff.php" "$file" "translations/messages.$locale.xlf"
    done < <(find "$SKILLS" -path '*/examples/*' -name 'translations.*.xlf' | sort)
    must "theme packages" npm --prefix "public/theme/$THEME" install --no-audit --no-fund # bolt-map adds one
    must "theme build" npm --prefix "public/theme/$THEME" run prod
    must "site boots with everything scaffolded" php bin/console cache:clear
    must "database" php bin/console doctrine:schema:update --force --complete
    must "content" php bin/console doctrine:fixtures:load --no-interaction --group=without-images
    finish
}

verify() {
    must "container" php bin/console lint:container
    local templates=()
    while IFS= read -r file; do templates+=("$file"); done < <(find "public/theme/$THEME" -name '*.twig' -not -path '*/node_modules/*')
    must "templates" php bin/console lint:twig "${templates[@]}"
    must "configuration" php bin/console lint:yaml config --parse-tags
    must "translations" php bin/console lint:xliff translations
    # What a scaffold alone has to satisfy. The other skills need decisions, server files or content, and the
    # live search check needs a sitemap: the pages are requested below instead.
    export BOLT_LIVE_CHECKS=off
    local skill file
    for skill in bolt-theme-init bolt-menu bolt-runtime-extensions bolt-performance bolt-map bolt-theme-templates; do
        must "verify.sh of $skill" bash "$SKILLS/$skill/scripts/verify.sh"
    done
    pages
    must "ContentType examples" php "$REPO/tests/contenttype-examples.php" "$PWD"
    finish
}

# Every page the skills add, from PHP's built-in server in production mode.
pages() {
    local port=18655 server path status
    php -d variables_order=EGPCS -S "127.0.0.1:$port" -t public "$SKILLS/bolt-theme-templates/scripts/php-server-router.php" > "$LOG/server" 2>&1 &
    server=$!
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        curl -s -o /dev/null --max-time 5 "http://127.0.0.1:$port/robots.txt" && break
        sleep 0.5
    done
    for path in / /cs/ /products /search?searchTerm=a /cs/search?searchTerm=a /search?_locale=/x \
        /zasady-ochrany-osobnich-udaju /cs/zasady-ochrany-osobnich-udaju \
        /odstoupeni-od-smlouvy /cs/odstoupeni-od-smlouvy /bolt/login; do
        status=$(curl -s -o "$LOG/page" -w '%{http_code}' --max-time 30 "http://127.0.0.1:$port$path")
        if [ "$status" = 200 ] && grep -qi '</html>' "$LOG/page"; then
            echo "ok    GET $path"
        else
            echo "FAIL  GET $path answers $status"
            FAILED=$((FAILED + 1))
        fi
    done
    # Nothing can be sent here (MAILER_DSN of a stock project): the form has to say so.
    status=$(curl -s -o "$LOG/page" -w '%{http_code}' --max-time 30 "http://127.0.0.1:$port/odstoupeni-od-smlouvy" \
        -d name=Test -d contract=1 -d email=test@example.cz)
    if [ "$status" = 503 ]; then
        echo "ok    the withdrawal form confirms nothing without a mail server"
    else
        echo "FAIL  the withdrawal form answers $status without a mail server (503 expected)"
        FAILED=$((FAILED + 1))
    fi
    kill "$server" 2>/dev/null
    wait "$server" 2>/dev/null
}

# A php that dies in every helper script of the skills, as with exhausted memory, and works otherwise.
crash() {
    mkdir "$LOG/bin"
    cat > "$LOG/bin/php" <<SHIM
#!/usr/bin/env bash
for argument in "\$@"; do
    case "\$argument" in "$SKILLS"/*/scripts/*.php) echo "PHP Fatal error: simulated crash" >&2; exit 255 ;; esac
done
exec "$(command -v php)" "\$@"
SHIM
    chmod +x "$LOG/bin/php"
    local script skill status
    for script in "$SKILLS"/*/scripts/verify.sh; do
        skill="$(basename "$(dirname "$(dirname "$script")")")"
        grep -qE 'php .*\.php"' "$script" || continue # no checker of its own
        status=0
        if [ "$skill" = bolt-add-language ]; then set -- en; else set --; fi
        PATH="$LOG/bin:$PATH" bash "$script" "$@" > "$LOG/out" 2>&1 || status=$?
        # The crash has to be in the output too: a verifier that fails for another reason proves nothing.
        if ! grep -qE "simulated crash|exit status 255" "$LOG/out"; then
            echo "-     $skill did not run its checker on this project"
        elif [ "$status" -ne 0 ]; then
            echo "ok    $skill fails when its checker dies"
        else
            echo "FAIL  $skill passes although its checker died"
            FAILED=$((FAILED + 1))
        fi
    done
    finish
}

case "$MODE" in
    scaffold|verify|crash) "$MODE" ;;
    *) echo "Unknown mode: $MODE"; exit 2 ;;
esac
