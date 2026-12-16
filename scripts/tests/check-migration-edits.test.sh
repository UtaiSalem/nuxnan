#!/usr/bin/env bash
set -euo pipefail
script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
guard="$script_dir/check-migration-edits.sh"
scratch=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/migration-guard-test.XXXXXX")
trap 'rm -rf -- "$scratch"' EXIT
# Isolate fixtures from hooks, signing, autocrlf and the caller's repository.
unset GIT_DIR GIT_WORK_TREE GIT_INDEX_FILE GIT_COMMON_DIR
export GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL=/dev/null
export GIT_AUTHOR_NAME=Fixture GIT_AUTHOR_EMAIL=fixture@example.invalid
export GIT_COMMITTER_NAME=Fixture GIT_COMMITTER_EMAIL=fixture@example.invalid
pass=0 fail=0 count=0
migrations=api/nuxnanravel/database/migrations
allow=api/nuxnanravel/database/migrations.allow
p="$migrations/001_first.php"
q="$migrations/002_second.php"

# Construct fixture commits without git commit or changing any branch/ref.
snapshot() {
    git add -A
    local tree
    tree=$(git write-tree)
    if [[ -n "${1:-}" ]]; then
        printf 'fixture\n' | git commit-tree "$tree" -p "$1"
    else
        printf 'fixture\n' | git commit-tree "$tree"
    fi
}
setup() {
    count=$((count + 1))
    mkdir "$scratch/$count"
    cd "$scratch/$count"
    git init -q
    git config core.autocrlf false
    mkdir -p "$migrations" scripts .github/workflows
    printf '<?php\nreturn 10;\n' > "$p"
    printf '<?php\nreturn 20;\n' > "$q"
    printf '# overrides\n' > "$allow"
    printf '# original guard\n' > scripts/check-migration-edits.sh
    printf '# original workflow\n' > .github/workflows/migration-guard.yml
    base=$(snapshot)
}
check() {
    local name=$1 expected=$2 needle=$3 output code=0
    shift 3
    output=$(bash "$guard" "$@" 2>&1) || code=$?
    if [[ "$code" == "$expected" && "$output" == *"$needle"* ]]; then
        printf 'PASS %s\n' "$name"
        pass=$((pass + 1))
    else
        printf 'FAIL %s (expected exit %s, got %s; expected text: %s)\n%s\n' "$name" "$expected" "$code" "$needle" "$output"
        fail=$((fail + 1))
    fi
}

setup
printf 'new migration\n' > "$migrations/003_new.php"
middle=$(snapshot "$base")
printf 'modified new migration\n' > "$migrations/003_new.php"
head=$(snapshot "$middle")
check '1 added then modified on branch' 0 'migration-guard: OK' --base "$base" --head "$head"

setup
printf 'changed\n' > "$p"
head=$(snapshot "$base")
check '2 merged migration modified' 1 "M $p" --base "$base" --head "$head"

setup
git mv "$p" "$migrations/003_renamed.php"
head=$(snapshot "$base")
check '3 merged migration renamed' 1 "D $p" --base "$base" --head "$head"

setup
rm "$p"
head=$(snapshot "$base")
check '4 merged migration deleted' 1 "D $p" --base "$base" --head "$head"

setup
git mv "$p" "$migrations/003_renamed.php"
printf 'entirely different content with no original lines\n' > "$migrations/003_renamed.php"
head=$(snapshot "$base")
check '5 rename below similarity threshold' 1 "D $p" --base "$base" --head "$head"

setup
mv "$p" "$scratch/swap"
mv "$q" "$p"
mv "$scratch/swap" "$q"
head=$(snapshot "$base")
check '6 two merged migrations swap filenames' 1 "M $p" --base "$base" --head "$head"
check '6 second swapped migration reported' 1 "M $q" --base "$base" --head "$head"

setup
printf '<?php\r\n  return   10;  \r\n' > "$p"
head=$(snapshot "$base")
check '7 whitespace-only change' 0 'migration-guard: OK' --base "$base" --head "$head"

setup
check '8 nonexistent base fails closed' 2 'base does not resolve' --base deadbeef --head "$base"
check '9 missing base argument' 2 '--base is required' --head "$base"

setup
printf 'changed\n' > "$p"
head=$(snapshot "$base")
old=$(git rev-parse "$base:$p")
new=$(git rev-parse "$head:$p")
printf '%s %s %s approved fixture\n' "$p" "${old:0:12}" "${new:0:12}" > "$allow"
check '10 matching abbreviated allow line' 0 'migration-guard: OK' --base "$base" --head "$head"
printf '%s %s %s stale approval\n' "$p" "$old" "$old" > "$allow"
check '11 mismatched new blob' 1 "M $p" --base "$base" --head "$head"

setup
printf '# weakened guard\n' > scripts/check-migration-edits.sh
head=$(snapshot "$base")
check '12 guard self-protection' 1 'a change may not weaken its own guard' --base "$base" --head "$head"

setup
printf '# weakened workflow\n' > .github/workflows/migration-guard.yml
head=$(snapshot "$base")
check '13 workflow self-protection' 1 'a change may not weaken its own guard' --base "$base" --head "$head"
check '14 empty base' 2 'missing value for --base' --base '' --head "$head"
check '15 nonexistent head' 2 'head does not resolve' --base "$base" --head deadbeef
check '16 missing allow file' 2 'missing or unreadable allow file' --base "$base" --head "$head" --allow-file missing.allow

# Creating the guard or the workflow is not weakening it: the commit that first
# adds them must pass, or the change that introduces this check fails itself.
setup
rm scripts/check-migration-edits.sh
base_noguard=$(snapshot "$base")
printf '# guard added\n' > scripts/check-migration-edits.sh
head=$(snapshot "$base_noguard")
check '17 guard added for the first time' 0 'migration-guard: OK' --base "$base_noguard" --head "$head"

setup
rm .github/workflows/migration-guard.yml
base_noflow=$(snapshot "$base")
printf '# workflow added\n' > .github/workflows/migration-guard.yml
head=$(snapshot "$base_noflow")
check '18 workflow added for the first time' 0 'migration-guard: OK' --base "$base_noflow" --head "$head"
cd "$migrations"
check '19 works from nested cwd' 0 'migration-guard: OK' --base "$base" --head "$base"

printf 'PASS %s / FAIL %s\n' "$pass" "$fail"
((fail == 0))
