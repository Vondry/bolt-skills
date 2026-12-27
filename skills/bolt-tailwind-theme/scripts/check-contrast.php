<?php

declare(strict_types=1);

/*
 * WCAG contrast of the theme's colour tokens (SKILL.md section 6): the tokens of css/tailwind/index.css that
 * templates put on top of each other. Prints one line per problem and a summary:
 *
 *   FAIL <message>   text below 4.5:1 (WCAG 1.4.3)
 *   WARN <message>   the accent as text, or a focus ring / control border below 3:1 (WCAG 1.4.11)
 *   PASS <message>
 *
 * Usage: php check-contrast.php public/theme/<theme>/css/tailwind/index.css
 */

$file = $argv[1] ?? '';
if (! is_file($file)) {
    fwrite(STDERR, "Usage: php check-contrast.php path/to/css/tailwind/index.css\n");
    exit(2);
}
$css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file));
preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;{}]+)(?=[;}])/i', $css, $matches, PREG_SET_ORDER);
$tokens = [];
foreach ($matches as [, $name, $value]) {
    $tokens[$name] ??= trim($value); // the first definition: a later one belongs to a variant (dark mode)
}

/** Relative luminance of a token, or null when it is missing or in a notation this script does not read. */
function luminance(string $value, array $tokens, int $depth = 0): ?float
{
    if ($depth > 5) {
        return null;
    }
    if (preg_match('/^var\(\s*(--[a-z0-9-]+)\s*(?:,\s*(.+))?\)$/is', $value, $match) === 1) {
        $next = $tokens[$match[1]] ?? ($match[2] ?? null);

        return $next === null ? null : luminance(trim($next), $tokens, $depth + 1);
    }
    $linear = static fn (float $channel): float => $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value, $match) === 1) {
        $hex = strlen($match[1]) === 3 ? preg_replace('/(.)/', '$1$1', $match[1]) : $match[1];
        [$r, $g, $b] = array_map(static fn (string $pair): float => $linear(hexdec($pair) / 255), str_split((string) $hex, 2));
    } elseif (preg_match('/^rgb\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*\)$/i', $value, $match) === 1) {
        [$r, $g, $b] = array_map(static fn (string $channel): float => $linear((int) $channel / 255), array_slice($match, 1));
    } elseif (preg_match('/^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)(?:deg)?\s*\)$/i', $value, $match) === 1) {
        $lightness = (float) $match[1] / ($match[2] === '%' ? 100 : 1);
        $a = (float) $match[3] * cos(deg2rad((float) $match[4]));
        $bb = (float) $match[3] * sin(deg2rad((float) $match[4]));
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $bb) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $bb) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $bb) ** 3;
        $clamp = static fn (float $channel): float => max(0.0, min(1.0, $channel));
        $r = $clamp(4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s);
        $g = $clamp(-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s);
        $b = $clamp(-0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s);
    } elseif (strtolower($value) === 'white' || strtolower($value) === 'black') {
        return strtolower($value) === 'white' ? 1.0 : 0.0;
    } else {
        return null;
    }

    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

$surfaces = ['canvas', 'surface', 'surface-2'];
$night = ['night', 'night-deep'];
// [foreground, backgrounds, minimum, level, what it is]
$pairs = [
    ['ink', $surfaces, 4.5, 'FAIL', 'text'],
    ['ink-2', $surfaces, 4.5, 'FAIL', 'text'],
    ['ink-3', $surfaces, 4.5, 'FAIL', 'text'],
    ['night-ink', $night, 4.5, 'FAIL', 'text'],
    ['night-ink-2', $night, 4.5, 'FAIL', 'text'],
    ['night-ink-3', $night, 4.5, 'FAIL', 'text'],
    ['accent-ink', ['accent', 'accent-hover'], 4.5, 'FAIL', 'button label'],
    ['accent', ['canvas', 'surface', 'accent-soft'], 4.5, 'WARN', 'link and badge text'],
    ['ink-3', ['canvas'], 3.0, 'WARN', 'border of form fields'],
];
// The focus ring: the accent on light surfaces; on the night zone the ring colour the zone sets.
$zoneRing = preg_match('/bg-night[^{}]*\{[^{}]*--focus-ring\s*:\s*var\(\s*--color-([a-z0-9-]+)/i', $css, $match) === 1 ? $match[1] : 'accent';
$pairs[] = ['accent', ['canvas', 'surface'], 3.0, 'WARN', 'focus ring'];
$pairs[] = [$zoneRing, $night, 3.0, 'WARN', 'focus ring'];

$checked = 0;
$problems = 0;
$unread = [];
foreach ($pairs as [$foreground, $backgrounds, $minimum, $level, $use]) {
    foreach ($backgrounds as $background) {
        if (! isset($tokens["--color-{$foreground}"], $tokens["--color-{$background}"])) {
            continue; // the theme does not use this token
        }
        $a = luminance($tokens["--color-{$foreground}"], $tokens);
        $b = luminance($tokens["--color-{$background}"], $tokens);
        if ($a === null || $b === null) {
            $unread[$a === null ? $foreground : $background] = true;
            continue;
        }
        ++$checked;
        $ratio = (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
        if ($ratio < $minimum) {
            ++$problems;
            $hint = $use === 'focus ring' && in_array($background, $night, true) && $zoneRing === 'accent'
                ? ' — let the dark zone set its own ring: the two --focus-ring rules of examples/index.css' : '';
            printf("%s --color-%s on --color-%s (%s) is %.2f:1, WCAG AA needs %.1f:1%s\n", $level, $foreground, $background, $use, floor($ratio * 100) / 100, $minimum, $hint);
        }
    }
}
if ($unread !== []) {
    echo 'WARN not checked, colour notation not supported (hex, rgb() and oklch() are): --color-' . implode(', --color-', array_keys($unread)) . "\n";
}
if ($checked === 0) {
    echo "WARN no contract colour token found (canvas, ink, accent, night …) — contrast not checked\n";
} elseif ($problems === 0) {
    echo "PASS {$checked} token pairs meet WCAG AA\n";
}
