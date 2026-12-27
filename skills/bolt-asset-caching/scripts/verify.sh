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
echo " Bolt CMS Asset & Thumbnail Caching Verification"
echo " Project root: $BASE_DIR"
echo "=========================================================="

FAILED=0
WARNINGS=0

# -------------------------------------------------------------
# 1. Check config/packages/security.yaml for /thumbs bypass
# -------------------------------------------------------------
echo -n "[1/5] Checking security.yaml for /thumbs firewall bypass... "
SEC_FILE="config/packages/security.yaml"

if [ ! -f "$SEC_FILE" ]; then
    echo "FAILED"
    echo "  Error: $SEC_FILE not found."
    FAILED=1
else
    # Check if dev firewall pattern includes thumbs
    DEV_PATTERN=$(grep -E "pattern:\s*\^/\(_\(profiler" "$SEC_FILE" || true)

    if echo "$DEV_PATTERN" | grep -q "thumbs"; then
        echo "PASSED (dev firewall bypasses /thumbs statelessly)"
    else
        echo "FAILED"
        echo "  Error: dev firewall does not include 'thumbs' in pattern!"
        echo "  Found: '${DEV_PATTERN:-<pattern not found>}'"
        echo "  Expected: 'pattern: ^/(_(profiler|wdt)|css|images|js|thumbs)/'"
        echo "  Impact: Symfony SessionListener will overwrite thumbnail caching to 'private, max-age=0'!"
        FAILED=1
    fi
fi

# -------------------------------------------------------------
# 2. thumbnails.save_files: right only when bolt/core saves a thumbnail where its URL points
# -------------------------------------------------------------
echo -n "[2/5] Checking thumbnails.save_files for the installed bolt/core... "
BOLT_CONFIG="config/bolt/config.yaml"
CORE_CONTROLLER="vendor/bolt/core/src/Controller/ImageController.php"
# 6.0.1 – 6.1.x save to public/thumbs/<w>_<h>_<q>_<fit>_<location>/, a path no thumbnail URL points to.
# Upstream limit without a fix in 6.x (bolt/core PRs #3828 / #3829 closed; a new route is planned for Bolt 7, #3840).
THUMBS_BY_PHP=""
[ -f "$CORE_CONTROLLER" ] && grep -q "parameterPath()" "$CORE_CONTROLLER" && THUMBS_BY_PHP=1

if [ ! -f "$BOLT_CONFIG" ]; then
    echo "FAILED"
    echo "  Error: $BOLT_CONFIG not found."
    FAILED=1
else
    SAVE_FILES=$(grep -E "^\s*save_files:\s*" "$BOLT_CONFIG" | awk '{print $2}' | head -n 1 || true)
    if [ ! -f "$CORE_CONTROLLER" ]; then
        echo "SKIPPED ($CORE_CONTROLLER not found — run composer install)"
    elif [ -n "$THUMBS_BY_PHP" ] && [ "$SAVE_FILES" = "false" ]; then
        echo "PASSED (false: this bolt/core cannot serve saved thumbnails, PHP answers them with a one-year max-age)"
    elif [ -n "$THUMBS_BY_PHP" ]; then
        echo "WARNING"
        echo "  save_files: ${SAVE_FILES:-missing (the default is true)} — this bolt/core writes a second copy of every thumbnail to"
        echo "  public/thumbs/<w>_<h>_<q>_<fit>_<location>/, a path no URL points to. Set it to false and delete"
        echo "  public/thumbs/*_files/ (SKILL.md Step 2)."
        WARNINGS=$((WARNINGS + 1))
    elif [ "$SAVE_FILES" = "true" ]; then
        echo "PASSED (true: saved thumbnails are served from disk)"
    else
        echo "FAILED"
        echo "  Expected 'save_files: true' under thumbnails, got: '${SAVE_FILES:-missing}' — this bolt/core saves thumbnails"
        echo "  where their URL points, so the web server could serve them without PHP."
        FAILED=1
    fi
fi

# -------------------------------------------------------------
# 3. Check public/.htaccess for mod_expires caching
# -------------------------------------------------------------
echo -n "[3/5] Checking public/.htaccess for mod_expires static caching... "
HTACCESS="public/.htaccess"

if [ ! -f "$HTACCESS" ]; then
    echo "FAILED"
    echo "  Error: $HTACCESS not found."
    FAILED=1
else
    HAS_EXPIRES_MODULE=$(grep -E "<IfModule mod_expires\.c>" "$HTACCESS" || true)
    HAS_EXPIRES_ACTIVE=$(grep -E "ExpiresActive\s+On" "$HTACCESS" || true)
    HAS_IMAGE_EXPIRES=$(grep -E "ExpiresByType image/" "$HTACCESS" || true)

    EXPIRES_BLOCKS=$(grep -cE "<IfModule mod_expires\.c>" "$HTACCESS" || true)
    if [ -n "$HAS_EXPIRES_MODULE" ] && [ -n "$HAS_EXPIRES_ACTIVE" ] && [ -n "$HAS_IMAGE_EXPIRES" ]; then
        echo "PASSED (mod_expires active with image caching rules)"
        if grep -qE "ExpiresByType application/javascript" "$HTACCESS" && ! grep -qE "ExpiresByType text/javascript" "$HTACCESS"; then
            echo "  WARNING: only application/javascript has an expiry; newer Apache serves .js as text/javascript — add both."
            WARNINGS=$((WARNINGS + 1))
        fi
        if [ "$EXPIRES_BLOCKS" -gt 1 ]; then
            echo "  WARNING: $EXPIRES_BLOCKS <IfModule mod_expires.c> blocks found — merge them into one (bolt-htaccess + bolt-asset-caching share it)."
            WARNINGS=$((WARNINGS + 1))
        fi
    else
        echo "FAILED"
        [ -z "$HAS_EXPIRES_MODULE" ] && echo "  - Missing <IfModule mod_expires.c>"
        [ -z "$HAS_EXPIRES_ACTIVE" ] && echo "  - Missing 'ExpiresActive On'"
        [ -z "$HAS_IMAGE_EXPIRES" ] && echo "  - Missing image expiration directives (ExpiresByType image/...)"
        echo "  Impact: uploads and saved thumbnails are sent without max-age / Expires, so browsers revalidate them on every page view."
        echo "  Fix: add the block from examples/htaccess_mod_expires.conf (Nginx-only sites: run with --skip and use examples/nginx_static.conf)."
        FAILED=1
    fi
fi

# -------------------------------------------------------------
# 4. Check Nginx configuration (if present)
# -------------------------------------------------------------
echo -n "[4/5] Checking Nginx configuration for /thumbs and assets... "
NGINX_CONF="docker/nginx/conf.d/default.conf"

if [ -f "$NGINX_CONF" ]; then
    HAS_NGINX_THUMBS=$(grep -E "location\s+\^~\s+/thumbs" "$NGINX_CONF" || true)
    HAS_THUMBS_EXPIRES=$(grep -E -A 8 "location\s+\^~\s+/thumbs" "$NGINX_CONF" | grep -E "expires\s+" || true)
    HAS_ASSET_LOCATION=$(grep -E "location\s+~\*\s+\^\.\+\\\.\(" "$NGINX_CONF" || true)

    if [ -n "$HAS_NGINX_THUMBS" ] && [ -n "$HAS_THUMBS_EXPIRES" ] && [ -n "$HAS_ASSET_LOCATION" ]; then
        echo "PASSED (Nginx has /thumbs caching and static asset rules)"
    else
        echo "WARNING / NOTICE"
        [ -z "$HAS_NGINX_THUMBS" ] && echo "  - Missing 'location ^~ /thumbs' block in Nginx (bolt-security-hardening/examples/docker/nginx_security.conf)"
        [ -z "$HAS_THUMBS_EXPIRES" ] && echo "  - Missing expires header in Nginx /thumbs block"
        [ -z "$HAS_ASSET_LOCATION" ] && echo "  - Missing the generic static-file location (examples/nginx_static.conf)"
        WARNINGS=$((WARNINGS + 1))
    fi
else
    echo "SKIPPED (docker/nginx/conf.d/default.conf not present in this project)"
fi

# -------------------------------------------------------------
# 5. A limit on the thumbnail variants anonymous visitors can create
# -------------------------------------------------------------
echo -n "[5/5] Checking the limit on thumbnail variants... "
if [ -f "src/ThumbnailGuardSubscriber.php" ]; then
    if php -l src/ThumbnailGuardSubscriber.php > /dev/null 2>&1; then
        # The limit in force: $maxSize of the service definition, else the default in the class.
        MAX_SIZE=$(grep -A 8 'App\\ThumbnailGuardSubscriber:' config/services.yaml 2>/dev/null | grep -oE '\$maxSize: *[0-9]+' | grep -oE '[0-9]+' | head -1 || true)
        [ -n "$MAX_SIZE" ] || MAX_SIZE=$(grep -oE '\$maxSize = [0-9]+' src/ThumbnailGuardSubscriber.php | grep -oE '[0-9]+' | head -1 || true)
        # The largest number in any thumbnail(…) of the templates is a width or a height (quality ends at 100).
        LARGEST=$(grep -rhoE 'thumbnail\([^)]*\)' public/theme templates --include='*.twig' --exclude-dir=node_modules 2>/dev/null | grep -oE '[0-9]+' | sort -n | tail -1 || true)
        if [ -n "$MAX_SIZE" ] && [ -n "$LARGEST" ] && [ "$LARGEST" -gt "$MAX_SIZE" ]; then
            echo "WARNING"
            echo "  The templates ask for thumbnails of up to $LARGEST px, but the guard lowers every side to $MAX_SIZE px: these"
            echo "  pictures are served smaller than designed. Raise \$maxSize in config/services.yaml (SKILL.md Step 2)."
            WARNINGS=$((WARNINGS + 1))
        else
            echo "PASSED (src/ThumbnailGuardSubscriber.php, sides up to ${MAX_SIZE:-?} px)"
        fi
    else
        echo "FAILED (PHP syntax error in src/ThumbnailGuardSubscriber.php)"
        FAILED=1
    fi
else
    echo "WARNING"
    echo "  Bolt keeps every size anybody requests (/thumbs/1x1/…, /thumbs/1x2/…) in var/cache/thumbnails/: a script can"
    echo "  fill the disk without logging in. Copy examples/ThumbnailGuardSubscriber.php to src/ (SKILL.md Step 2)."
    WARNINGS=$((WARNINGS + 1))
fi

# -------------------------------------------------------------
# Live HTTP Header Inspection (Optional if server is running for this project): against
# BOLT_BASE_URL when it is set and answers, otherwise the project's `symfony serve`.
# -------------------------------------------------------------
echo -n "Checking live HTTP headers... "
IS_RUNNING=0
if [ -n "${BOLT_BASE_URL:-}" ] && curl -s --max-time 10 "$BOLT_BASE_URL" > /dev/null 2>&1; then
    IS_RUNNING=1
    SERVER_URL="${BOLT_BASE_URL%/}"
elif command -v symfony >/dev/null 2>&1; then
    if symfony server:status --dir="$BASE_DIR" 2>/dev/null | grep -q "Listening on"; then
        IS_RUNNING=1
        SERVER_URL=$(symfony server:status --dir="$BASE_DIR" 2>/dev/null | grep -E "Listening on\s+http" | awk '{print $NF}' || true)
    fi
fi

if [ $IS_RUNNING -eq 1 ] && [ -n "$SERVER_URL" ]; then
    echo "SERVER ONLINE ($SERVER_URL)"

    # Look for an actual image in public/files/
    REAL_IMG=$(find public/files -maxdepth 3 -type f \( -name "*.jpg" -o -name "*.webp" -o -name "*.png" \) 2>/dev/null | head -1 | sed 's|public/files/||' || true)

    if [ -n "$REAL_IMG" ]; then
        SAMPLE_URL="$SERVER_URL/thumbs/320x240/$REAL_IMG"
        HEADERS=$(curl -sI --max-time 30 "$SAMPLE_URL" 2>/dev/null || true)
        STATUS=$(echo "$HEADERS" | head -n 1 | awk '{print $2}')
        CACHE_CONTROL=$(echo "$HEADERS" | grep -i "^cache-control:" || true)

        if [ "$STATUS" != "200" ]; then
            # The local public/files/ need not match the site's uploads (production, staging).
            echo "  Notice: /thumbs/320x240/$REAL_IMG answered HTTP ${STATUS:-<no response>} — the image is not on this site"
        elif echo "$CACHE_CONTROL" | grep -i -q "private, max-age=0"; then
            echo "  ✗ Live Error: Response for '$REAL_IMG' returned 'private, max-age=0'!"
            echo "    $CACHE_CONTROL"
            FAILED=1
        elif echo "$CACHE_CONTROL" | grep -i -q "public"; then
            echo "  ✓ Live OK: Response returned public cache header: $CACHE_CONTROL"
        else
            echo "  Notice: Thumbnail returned: ${CACHE_CONTROL:-<no cache-control>}"
        fi
    else
        echo "  Notice: No sample image found in public/files/ to test live thumbnail generation"
    fi
else
    echo "SKIPPED (BOLT_BASE_URL not set or not reachable, and no symfony serve running for $BASE_DIR)"
fi

# -------------------------------------------------------------
# End-to-end delivery check: against BOLT_DELIVERY_URL, or the site of scripts/serve-apache.sh.
# Not against BOLT_BASE_URL: that is usually `symfony serve`, which ignores .htaccess.
# -------------------------------------------------------------
echo -n "Checking image delivery end to end... "
SERVE_APACHE_URL=""
if [ -f "var/serve-apache/httpd.pid" ] && [ -f "var/serve-apache/httpd.conf" ]; then
    SERVE_APACHE_URL="http://$(awk '/^Listen /{print $2; exit}' var/serve-apache/httpd.conf)"
fi
DELIVERY_URL="${BOLT_DELIVERY_URL:-$SERVE_APACHE_URL}"
if [ -n "$DELIVERY_URL" ]; then
    echo "against $DELIVERY_URL"
    DELIVERY_ARGS=(--base-url="$DELIVERY_URL")
    [ "${DELIVERY_URL%/}" = "$SERVE_APACHE_URL" ] \
        && DELIVERY_ARGS+=(--fpm-log="var/serve-apache/logs/php-fpm-access.log")
    [ -n "$THUMBS_BY_PHP" ] && DELIVERY_ARGS+=(--thumbnails-by-php)
    SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    if DELIVERY_OUTPUT=$(php "$SCRIPT_DIR/check-delivery.php" "${DELIVERY_ARGS[@]}" 2>&1); then
        echo "$DELIVERY_OUTPUT" | sed 's/^/  /'
    else
        echo "$DELIVERY_OUTPUT" | sed 's/^/  /'
        FAILED=1
    fi
else
    echo "SKIPPED (start scripts/serve-apache.sh, or set BOLT_DELIVERY_URL to a staging / production URL; see SKILL.md section 4)"
fi

echo ""
echo "=========================================================="
if [ $FAILED -eq 0 ]; then
    echo " VERIFICATION PASSED ($WARNINGS warning(s))"
    echo " Multi-layer asset and thumbnail caching is properly configured."
    echo "=========================================================="
    exit 0
else
    echo " VERIFICATION FAILED"
    echo " Please review the errors reported above."
    echo "=========================================================="
    exit 1
fi
