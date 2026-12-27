<?php

declare(strict_types=1);

/*
 * The focus ring check of bolt-tailwind-theme's check-contrast.php on small stylesheets: which themes it warns about.
 *
 * Usage: php tests/contrast.php
 */

const TOKENS = '@theme inline { --color-canvas: #ffffff; --color-night: #18181b; --color-gold: #ffce00;'
    . ' --color-night-ink: #ffffff; --color-accent: #2e4a3e; }';

// stylesheet after the tokens => the grounds the ring is too weak on
$cases = [
    'one accent ring everywhere' => [':focus-visible { outline: 2px solid var(--color-accent); }', ['night']],
    'no rule of its own' => ['a { color: red; }', ['night']],
    'the zone rules of examples/index.css' => [
        ':where(.bg-canvas) > * { --focus-ring: var(--color-accent); } :where(.bg-night) > * { --focus-ring: var(--color-night-ink); }'
        . ' :focus-visible { outline: 2px solid var(--focus-ring, var(--color-accent)); }', [],
    ],
    'a utility for the dark zone, with a plain colour' => [
        ':focus-visible { outline: 2px solid var(--focus-ring, var(--color-accent)); } @utility focus-ring-light { --focus-ring: #fff; }', [],
    ],
    'another property and class name' => [
        ':root { --color-focus: #007942; } .on-dark { --color-focus: var(--color-gold); } :focus-visible { outline-color: var(--color-focus); }', [],
    ],
    'a ring too weak on light grounds' => [':focus-visible { outline: 2px solid var(--color-gold); }', ['canvas']],
    'a nested rule is not the theme\'s ring' => ['@utility light { & :focus-visible { outline: 2px solid #fff; } }', ['night']],
    'a colour of the dark mode does not count' => [
        ':focus-visible { outline: 2px solid var(--focus-ring); } :root { --focus-ring: #2e4a3e; }'
        . ' @media (prefers-color-scheme: dark) { :root { --focus-ring: #ffffff; } }', ['night'],
    ],
];

$failed = 0;
$file = (string) tempnam(sys_get_temp_dir(), 'contrast');
foreach ($cases as $name => [$css, $expected]) {
    file_put_contents($file, TOKENS . $css);
    $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/skills/bolt-tailwind-theme/scripts/check-contrast.php') . ' ' . escapeshellarg($file));
    preg_match_all('/^WARN focus ring .* on --color-([a-z-]+) is/m', $output, $matches);
    if ($matches[1] === $expected) {
        echo "ok    {$name}\n";
    } else {
        ++$failed;
        echo "FAIL  {$name}: expected [" . implode(', ', $expected) . "], got:\n{$output}";
    }
}
unlink($file);
exit($failed > 0 ? 1 : 0);
