#!/usr/bin/env bash
# Every SKILL.md: at most 500 lines, a name that matches its folder, a description, no dead relative link.
set -u
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 2

FAILED=0
fail() { echo "FAIL  $1"; FAILED=$((FAILED + 1)); }

for file in skills/*/SKILL.md; do
    folder="$(dirname "$file")"
    lines=$(wc -l < "$file" | tr -d ' ')
    [ "$lines" -le 500 ] || fail "$file has $lines lines — link the files of examples/ instead of repeating them"
    grep -qE "^name: *$(basename "$folder")$" "$file" || fail "$file: name differs from the folder"
    grep -qE "^description:" "$file" || fail "$file: no description"
    while IFS= read -r target; do
        [ -e "$folder/$target" ] || fail "$file links $target, which does not exist"
    # Relative targets only: nothing with a scheme, no placeholder such as [text](URL).
    done < <(grep -oE '\]\([^)#: ]+[)#]' "$file" | sed 's/^](//; s/[)#]$//' | grep -E '[./]' | sort -u)
done

[ "$FAILED" -eq 0 ] && echo "$(find skills -name SKILL.md | wc -l | tr -d ' ') skills: length, names and links are fine"
exit $((FAILED > 0))
