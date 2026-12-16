#!/usr/bin/env bash
set -euo pipefail
trap 'printf "migration-guard: unexpected failure at line %s\n" "$LINENO" >&2; exit 2' ERR

die() { printf 'migration-guard: %s\n' "$*" >&2; exit 2; }
base= head= allow=api/nuxnanravel/database/migrations.allow
while (($#)); do
    case "$1" in
        --base|--head|--allow-file)
            (($# >= 2)) && [[ -n "$2" && "$2" != --* ]] || die "missing value for $1"
            case "$1" in
                --base) base=$2 ;;
                --head) head=$2 ;;
                --allow-file) allow=$2 ;;
            esac
            shift 2 ;;
        *) die "unknown argument: $1" ;;
    esac
done
[[ -n "$base" ]] || die '--base is required and must not be empty'
[[ -n "$head" ]] || die '--head is required and must not be empty'
root=$(git rev-parse --show-toplevel) || die 'cannot resolve repository root'
cd "$root" || die 'cannot enter repository root'
BASE=$(git rev-parse --verify --quiet "$base^{commit}") || die "base does not resolve to a commit: $base"
HEAD=$(git rev-parse --verify --quiet "$head^{commit}") || die "head does not resolve to a commit: $head"
case "$allow" in /*|[A-Za-z]:/*) ;; *) allow="$root/$allow" ;; esac
[[ -f "$allow" && -r "$allow" ]] || die "missing or unreadable allow file: $allow"

# Keep NUL-delimited git output out of shell variables; check git before parsing.
scratch=$(mktemp -d) || die 'cannot create temporary directory'
trap 'rm -rf -- "$scratch"' EXIT
git diff --no-renames --name-status -z --diff-filter=MDT "$BASE" "$HEAD" -- api/nuxnanravel/database/migrations/ > "$scratch/diff" || die 'migration diff failed'
git diff --no-renames --name-status -z --diff-filter=MDT "$BASE" "$HEAD" -- scripts/check-migration-edits.sh .github/workflows/migration-guard.yml > "$scratch/guard" || die 'self-protection diff failed'

allow_paths=() allow_old=() allow_new=() allow_used=()
while IFS= read -r line || [[ -n "$line" ]]; do
    line=${line%$'\r'}
    [[ "$line" =~ ^[[:space:]]*$ || "$line" == \#* ]] && continue
    read -r ap ao an reason <<< "$line"
    [[ -n "$ap" && ( "$ao" == - || "$ao" =~ ^[[:xdigit:]]+$ ) && ( "$an" == - || "$an" =~ ^[[:xdigit:]]+$ ) && -n "$reason" ]] || die "malformed allow line: $line"
    allow_paths+=("$ap") allow_old+=("${ao,,}") allow_new+=("${an,,}") allow_used+=(0)
done < "$allow"

sha_matches() {
    local left=$1 right=$2 size
    if [[ "$left" == - || "$right" == - ]]; then [[ "$left" == "$right" ]]; return; fi
    size=${#left}
    ((${#right} < size)) && size=${#right}
    [[ "${left:0:size}" == "${right:0:size}" ]]
}

violations=0
for source in diff guard; do
    while IFS= read -r -d '' status; do
        IFS= read -r -d '' path || die 'truncated name-status output'
        if [[ "$source" == diff && "$status" == M ]]; then
            stats=$(git diff -w --numstat "$BASE" "$HEAD" -- "$path") || die "whitespace diff failed: $path"
            # Git emits no numstat row when -w removes the entire change.
            if [[ -z "$stats" ]]; then continue; fi
            IFS=$'\t' read -r added deleted rest <<< "$stats"
            if [[ "$added" == 0 && "$deleted" == 0 ]]; then continue; fi
        fi
        old=- new=-
        if [[ "$status" != A ]]; then
            old=$(git rev-parse --verify "$BASE:$path") || die "cannot resolve old blob: $path"
        fi
        if [[ "$status" != D ]]; then
            new=$(git rev-parse --verify "$HEAD:$path") || die "cannot resolve new blob: $path"
        fi
        waived=0
        for ((i=0; i<${#allow_paths[@]}; i++)); do
            if [[ "${allow_paths[i]}" == "$path" ]] && sha_matches "${allow_old[i]}" "$old" && sha_matches "${allow_new[i]}" "$new"; then
                allow_used[i]=1
                waived=1
            fi
        done
        ((waived)) && continue
        violations=$((violations + 1))
        printf '%s %s\n' "$status" "$path"
        if [[ "$source" == guard ]]; then
            printf 'migration-guard: a change may not weaken its own guard\n'
        fi
        if [[ "$status" == M ]]; then
            git diff --stat "$BASE" "$HEAD" -- "$path" || die "stat diff failed: $path"
        fi
        printf 'Add a NEW forward migration instead, or add this override to api/nuxnanravel/database/migrations.allow (replace the reason):\n'
        printf '%s %s %s %s\n' "$path" "$old" "$new" 'reason: explain and approve this override'
    done < "$scratch/$source"
done
for ((i=0; i<${#allow_paths[@]}; i++)); do
    if [[ "${allow_used[i]}" == 0 ]]; then
        printf 'migration-guard: notice: historic/unmatched allow entries exist\n' >&2
        break
    fi
done
((violations == 0)) || exit 1
printf 'migration-guard: OK (no merged migration was modified, deleted or retyped)\n'
exit 0
