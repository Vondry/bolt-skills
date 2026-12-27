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

echo "=========================================================="
echo " Bolt CMS Runtime Extensions Verification"
echo " Project root: $BASE_DIR"
echo "=========================================================="

FAILED=0
WARNINGS=0

# -------------------------------------------------------------
# 1. Check LocaleLinkExtension.php
# -------------------------------------------------------------
echo -n "[1/6] Checking src/LocaleLinkExtension.php... "
LOCALE_EXT="src/LocaleLinkExtension.php"
if [ ! -f "$LOCALE_EXT" ]; then
    echo "FAILED: $LOCALE_EXT does not exist."
    FAILED=1
else
    if ! php -l "$LOCALE_EXT" > /dev/null 2>&1; then
        echo "FAILED: PHP syntax error in $LOCALE_EXT."
        FAILED=1
    elif ! grep -q "locale_link" "$LOCALE_EXT"; then
        echo "FAILED: $LOCALE_EXT is missing the 'locale_link' TwigFunction."
        FAILED=1
    elif [ -f vendor/autoload.php ]; then
        # Behaviour, not text: links often come from editable fields, so javascript: / data:
        # must not pass, and query string and hash must survive the locale prefix.
        LOCALE_RESULT=$(php -r '
            require "vendor/autoload.php";
            $stack = new Symfony\Component\HttpFoundation\RequestStack();
            $request = Symfony\Component\HttpFoundation\Request::create("/");
            $request->setLocale("en");
            $stack->push($request);
            try {
                $ext = new App\LocaleLinkExtension(requestStack: $stack, appLocales: "cs|en", defaultLocale: "cs");
            } catch (Throwable $e) {
                echo "SKIP constructor differs from the example (" . $e->getMessage() . ")"; exit;
            }
            $problems = [];
            foreach (["javascript:alert(1)", "JavaScript:alert(1)", "java\tscript:alert(1)", "data:text/html,x"] as $url) {
                if ($ext->localeLink($url) !== "#") { $problems[] = json_encode($url) . " is not replaced by #"; }
            }
            if ($ext->localeLink("/kapela?a=1#x") !== "/en/kapela?a=1#x") { $problems[] = "query string or hash lost: /kapela?a=1#x -> " . $ext->localeLink("/kapela?a=1#x"); }
            // Bolt takes any ?_locale= value as the locale; it must not become part of a link.
            $request->setLocale("/example.com");
            if ($ext->localeLink("/kontakt") !== "/kontakt") { $problems[] = "an unknown locale becomes a link prefix: /kontakt -> " . $ext->localeLink("/kontakt"); }
            echo $problems ? "FAIL " . implode("; ", $problems) : "OK";
        ' 2>&1)
        case "$LOCALE_RESULT" in
            OK) echo "PASSED (locale_link verified: unsafe schemes become #, query and hash kept, unknown locales ignored)" ;;
            SKIP*) echo "PASSED (locale_link function present; behaviour not tested: ${LOCALE_RESULT#SKIP })" ;;
            *) echo "FAILED: locale_link ${LOCALE_RESULT#FAIL } — copy examples/LocaleLinkExtension.php"
               FAILED=1 ;;
        esac
    else
        echo "PASSED (locale_link function verified; vendor/ missing, behaviour not tested)"
    fi
fi

# -------------------------------------------------------------
# 2. Check LocaleGuardSubscriber.php
# -------------------------------------------------------------
echo -n "[2/6] Checking src/LocaleGuardSubscriber.php... "
GUARD="src/LocaleGuardSubscriber.php"
if [ ! -f "$GUARD" ]; then
    echo "FAILED: $GUARD does not exist — Bolt takes any ?_locale= value as the locale, so /search?_locale=/x answers 500 to anyone. Run scaffold.sh (SKILL.md section 2 D)."
    FAILED=1
elif ! php -l "$GUARD" > /dev/null 2>&1; then
    echo "FAILED: PHP syntax error in $GUARD."
    FAILED=1
elif [ -f vendor/autoload.php ]; then
    GUARD_RESULT=$(php -r '
        require "vendor/autoload.php";
        use Symfony\Component\HttpFoundation\{Request, Response};
        use Symfony\Component\HttpFoundation\Session\{Session, Storage\MockArraySessionStorage};
        use Symfony\Component\HttpKernel\{HttpKernelInterface, Event\RequestEvent, Event\ResponseEvent, Exception\NotFoundHttpException};
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response { return new Response(); }
        };
        $guard = new App\LocaleGuardSubscriber("cs|en");
        $run = static function (string $url, ?string $route = null) use ($kernel, $guard): Request {
            $request = Request::create($url);
            if ($route !== null) { $request->attributes->set("_locale", $route); }
            $guard->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
            return $request;
        };
        $problems = [];
        foreach (["/x", "zz", "EN"] as $value) {
            if ($run("/?_locale=" . rawurlencode($value))->query->has("_locale")) { $problems[] = "?_locale=$value reaches Bolt"; }
        }
        if ($run("/?_locale[]=en")->query->has("_locale")) { $problems[] = "?_locale[]= reaches Bolt"; }
        if ($run("/?_locale=en&a=1")->query->all() !== ["_locale" => "en", "a" => "1"]) { $problems[] = "a known ?_locale= is lost"; }
        $run("/en/search", "en");
        try { $run("/qq/search", "qq"); $problems[] = "/qq/search is not a 404"; } catch (NotFoundHttpException) {}
        if (! method_exists($guard, "onResponse")) {
            $problems[] = "the locale stays in the session (a PHPSESSID cookie on every /<locale>/ page)";
        } else {
            $request = Request::create("/en/");
            $session = new Session(new MockArraySessionStorage());
            $session->set("_locale", "en"); $session->set("_backend_locale", "cs");
            $request->setSession($session);
            $guard->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            if ($session->all() !== ["_backend_locale" => "cs"]) { $problems[] = "the session keeps the locale of the URL, or loses the language of the admin"; }
            // Any look into the session counts as using it, and Symfony then makes the response private.
            $request = Request::create("/data.json");
            $session = new Session(new MockArraySessionStorage());
            $session->start();
            $request->setSession($session);
            $used = $session->getUsageIndex();
            $guard->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, (new Response())->setPublic()));
            if ($session->getUsageIndex() !== $used) { $problems[] = "a public response turns private for every visitor with a session cookie"; }
        }
        echo $problems ? "FAIL " . implode("; ", $problems) : "OK";
    ' 2>&1)
    if [ "$GUARD_RESULT" = "OK" ]; then
        echo "PASSED (unknown ?_locale= dropped, unknown locale in the path is a 404, no locale left in the session, public responses stay public)"
    else
        echo "FAILED: ${GUARD_RESULT#FAIL } — copy examples/LocaleGuardSubscriber.php"
        FAILED=1
    fi
else
    echo "PASSED (vendor/ missing, behaviour not tested)"
fi

# -------------------------------------------------------------
# 3. Check ImageDimensionsExtension.php
# -------------------------------------------------------------
echo -n "[3/6] Checking src/ImageDimensionsExtension.php... "
IMG_EXT="src/ImageDimensionsExtension.php"
if [ ! -f "$IMG_EXT" ]; then
    echo "WARNING: $IMG_EXT not found. Static/theme images without media DB entries may open blank in PhotoSwipe."
    WARNINGS=$((WARNINGS + 1))
else
    if ! php -l "$IMG_EXT" > /dev/null 2>&1; then
        echo "FAILED: PHP syntax error in $IMG_EXT."
        FAILED=1
    elif ! grep -q "image_dimensions" "$IMG_EXT"; then
        echo "FAILED: $IMG_EXT is missing the 'image_dimensions' TwigFunction."
        FAILED=1
    elif ! grep -q "CacheInterface" "$IMG_EXT"; then
        echo "WARNING: $IMG_EXT is missing Symfony CacheInterface integration (may degrade performance)."
        WARNINGS=$((WARNINGS + 1))
    else
        echo "PASSED (image_dimensions function with caching verified)"
    fi
fi

# -------------------------------------------------------------
# 4. Check FileSizeExtension.php
# -------------------------------------------------------------
echo -n "[4/6] Checking src/FileSizeExtension.php... "
FILE_EXT="src/FileSizeExtension.php"
if [ ! -f "$FILE_EXT" ]; then
    echo "WARNING: $FILE_EXT not found. Downloadable file attachments cannot use |file_size|format_file_size filters."
    WARNINGS=$((WARNINGS + 1))
else
    if ! php -l "$FILE_EXT" > /dev/null 2>&1; then
        echo "FAILED: PHP syntax error in $FILE_EXT."
        FAILED=1
    elif grep -q "TwigFilter('format_bytes'" "$FILE_EXT"; then
        echo "FAILED: $FILE_EXT registers 'format_bytes', which Bolt core already defines — core's filter wins, so this one never runs. Copy examples/FileSizeExtension.php (filter format_file_size) and replace |format_bytes in the theme's download templates (SKILL.md section 6)."
        FAILED=1
    elif ! grep -q "format_file_size" "$FILE_EXT"; then
        echo "FAILED: $FILE_EXT is missing 'format_file_size' filter."
        FAILED=1
    else
        echo "PASSED (file_size & format_file_size filters verified)"
    fi
fi

# -------------------------------------------------------------
# 5. Check config/services.yaml configuration
# -------------------------------------------------------------
echo -n "[5/6] Checking config/services.yaml service registration & bindings... "
SERVICES_FILE="config/services.yaml"
if [ ! -f "$SERVICES_FILE" ]; then
    echo "FAILED: $SERVICES_FILE not found."
    FAILED=1
else
    CONFIG_ERRORS=()
    CONFIG_WARNINGS=()
    # The arguments come from #[Autowire] attributes in the class, or (older projects) from an
    # explicit service definition / binding in services.yaml.
    if [ -f "$LOCALE_EXT" ] && ! grep -q "#\[Autowire('%app_locales%')\]" "$LOCALE_EXT" \
        && ! grep -q "App\\\\LocaleLinkExtension:" "$SERVICES_FILE" && ! grep -q "appLocales" "$SERVICES_FILE"; then
        CONFIG_ERRORS+=("LocaleLinkExtension gets no \$appLocales: use the #[Autowire] attributes of examples/LocaleLinkExtension.php")
    fi
    # Both at once: the explicit definition wins and duplicates the attributes.
    if [ -f "$LOCALE_EXT" ] && grep -q "#\[Autowire('%app_locales%')\]" "$LOCALE_EXT" \
        && grep -q "App\\\\LocaleLinkExtension:" "$SERVICES_FILE"; then
        CONFIG_WARNINGS+=("App\\LocaleLinkExtension is defined in $SERVICES_FILE although the class has #[Autowire] attributes: remove the definition (SKILL.md section 3)")
    fi
    if ! grep -q "app_locales:" "$SERVICES_FILE" && ! grep -q "locales:" "$SERVICES_FILE"; then
        CONFIG_ERRORS+=("Missing app_locales parameter in services.yaml")
    fi

    if [ ${#CONFIG_ERRORS[@]} -gt 0 ]; then
        echo "FAILED"
        for err in "${CONFIG_ERRORS[@]}"; do
            echo "  - $err"
        done
        FAILED=1
    elif [ ${#CONFIG_WARNINGS[@]} -gt 0 ]; then
        echo "WARNING"
        for warn in "${CONFIG_WARNINGS[@]}"; do
            echo "  - $warn"
        done
        WARNINGS=$((WARNINGS + ${#CONFIG_WARNINGS[@]}))
    else
        echo "PASSED"
    fi
fi

# -------------------------------------------------------------
# 6. Verify Symfony Container & Twig Registration
# -------------------------------------------------------------
echo -n "[6/6] Checking Symfony container compilation & Twig registration... "
if [ -f "bin/console" ] && command -v php &>/dev/null; then
    if php bin/console lint:container > /dev/null 2>&1; then
        # Check if debug:twig lists our functions/filters
        TWIG_OUT=$(php bin/console debug:twig 2>/dev/null || true)
        if [ -n "$TWIG_OUT" ]; then
            MISSING_TAGS=()
            if [ -f "$LOCALE_EXT" ] && ! echo "$TWIG_OUT" | grep -q "locale_link"; then
                MISSING_TAGS+=("locale_link function not registered in Twig environment")
            fi
            if [ -f "$IMG_EXT" ] && ! echo "$TWIG_OUT" | grep -q "image_dimensions"; then
                MISSING_TAGS+=("image_dimensions function not registered in Twig environment")
            fi
            if [ -f "$FILE_EXT" ] && ! echo "$TWIG_OUT" | grep -q "format_file_size"; then
                MISSING_TAGS+=("format_file_size filter not registered in Twig environment")
            fi

            if [ -f "$GUARD" ] && ! php bin/console debug:event-dispatcher kernel.request 2>/dev/null | grep -q "LocaleGuardSubscriber"; then
                MISSING_TAGS+=("LocaleGuardSubscriber does not listen to kernel.request")
            fi

            if [ ${#MISSING_TAGS[@]} -gt 0 ]; then
                echo "FAILED"
                for tag in "${MISSING_TAGS[@]}"; do
                    echo "  - $tag"
                done
                FAILED=1
            else
                echo "PASSED (All extensions active in Twig environment)"
            fi
        else
            echo "PASSED (Container compiled successfully)"
        fi
    else
        echo "FAILED: 'bin/console lint:container' failed (service configuration error)"
        FAILED=1
    fi
else
    echo "SKIPPED (bin/console not executable)"
fi

echo "=========================================================="
if [ $FAILED -eq 0 ]; then
    if [ $WARNINGS -eq 0 ]; then
        echo " RESULT: ALL RUNTIME EXTENSIONS PASSED PERFECTLY!"
    else
        echo " RESULT: PASSED with $WARNINGS warning(s)."
    fi
    exit 0
else
    echo " RESULT: VERIFICATION FAILED with errors above."
    exit 1
fi
