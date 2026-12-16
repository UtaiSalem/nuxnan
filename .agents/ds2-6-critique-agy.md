# DS2 #6 critique (agy): `.agents/plans/ds2-ci-migration-guard.md`

Everything below comes from read-only git inspection on `fix/ds2-revenue-share-default` @ `64e3bb6e`.

## 0. The finding that matters most: a `pull_request` guard would NOT have caught DS2

- `665fb1c4` sits on the **first-parent line of `main`**: one parent (`5086fd1f`), author and committer `Utai Salem`, no `(#N)`. It was pushed straight to main. No PR existed, so no `pull_request` run would have happened.
- `27e6f5cb` (the 6-file delete) was also pushed straight to main. Both `R`/`D` events in history therefore bypassed PRs completely.
- Since 2026-07-01, `main` has **1063 first-parent non-merge commits and 50 merges** (`git log main --first-parent --no-merges --since=2026-07-01`). Direct pushes are the normal workflow here, and PRs are the exception.
- So the plan, as written ("trigger `pull_request` targeting `main`", §3.1), covers less than 5% of integrations, and it would have missed the exact incident it exists to prevent. At minimum it also needs `on: push: branches: [main]`, which diffs `github.event.before..github.event.after` and can only raise a red X **after** the push. To actually block anything you need D3 = branch protection that requires PRs, plus a local layer (see §5).

## 1. Detection logic

The plan's command is:
`BASE=$(git merge-base origin/main HEAD); git diff --name-status -M --diff-filter=MRD $BASE...HEAD -- api/nuxnanravel/database/migrations/`

Mechanics first:
- **`origin/main` inside Actions:** `actions/checkout` defaults to `fetch-depth: 1`. On `pull_request` it fetches only `refs/pull/N/merge`, so there is **no `refs/remotes/origin/main`**, and `git merge-base` dies with "Not a valid object name". Without `set -euo pipefail` plus a non-empty-`BASE` assertion, `BASE=""` turns the range into `...HEAD`, which is `HEAD...HEAD`, an empty diff that **passes silently**. That fail-open is the worst bug in the plan. It needs either `fetch-depth: 0` or an explicit fetch of `github.event.pull_request.base.sha`.
- **What `HEAD` is:** on `pull_request`, `HEAD` is the synthetic merge commit (PR head merged into the base tip), not the branch tip. Its first parent is already the base tip. So the simplest correct diff is `git diff --name-status -M HEAD^1 HEAD -- <dir>` (needs `fetch-depth: 2`). That diff is "what merging this PR does to current main". No merge-base is needed, and it is immune to the squash/branch-reuse problem below.
- `merge-base` followed by `$BASE...HEAD` is redundant (the 3-dot form already computes a merge-base). It's harmless but shows the semantics weren't pinned down.

| Case | Plan's result | Correct? |
|---|---|---|
| Migration added on branch, edited on branch | `A`, passes | OK (merge-commit workflow) |
| **Squash-merged PR, branch reused** for a follow-up PR (common for `claude/*` branches) | Squashed commits are not ancestors of main, so merge-base stays at the old fork point. A file already on main via the squash still shows `A`, and an edit to it **passes** | **FALSE NEGATIVE.** The `HEAD^1..HEAD` merge-ref diff fixes it |
| Main merged into branch to resolve conflicts | merge-base moves to the merged main tip. Edits made during conflict resolution to main-origin migrations show `M` | OK |
| Local run with stale `origin/main` (`bash scripts/check-migration-edits.sh origin/main`) | Files main gained after the last fetch, which the branch has via a merge from main, show as `A`, so edits to them pass | FALSE NEGATIVE locally. Script must `git fetch` or refuse |
| Force-push | Re-runs on `synchronize`, diff recomputed | OK for the diff. Kills commit-message tokens (D2) |
| Rename below the 50% `-M` threshold | `D` + `A`, and `D` is caught | OK |
| **Two migrations swap names** (A↔B), or a file's body is replaced wholesale | Both paths exist on both sides, so git does not pair them as renames (that would need `-B`). Result is `M` `M` | **FALSE NEGATIVE if D1 = "don't check M".** Laravel thinks both already ran, so neither new body ever runs |
| Moved to a subdir (`migrations/archive/x.php`) | `R`, caught | OK. Laravel doesn't recurse subdirs, so this is effectively a delete |
| Moved out of the dir | Pathspec leaves only the `D` side, caught | OK |
| **Copy now, delete later** (PR1 adds `…_220000_x.php` with new values, PR2 deletes `…_200002_x.php`) | PR1 is `A` and passes. PR2 is `D` and fails, but "cleanup duplicate" is an easy override | **FALSE NEGATIVE in PR1**, which is where the damage is done |
| **New `A` migration that "fixes" data behind an `exists()` guard** | `A`, passes | **FALSE NEGATIVE.** This is the DS2 failure mode without any rename |
| Behaviour change outside the dir: `2026_08_10_100000_repair_cloned_question_images.php:27` does `Artisan::call('courses:repair-cloned-question-images')` | Editing that command class changes what the migration does, and the dir is never touched | FALSE NEGATIVE |
| Pint / whitespace / CRLF-only commits (`b0efd7f7` "apply Pint formatting"). `core.autocrlf=true`, no `.gitattributes` | `M` | FALSE POSITIVE if M is checked. Filter with `git diff -w --numstat` and drop `0 0` rows (verify `-w` is honoured by `--numstat` on the runner's git) |
| mode-only change | `M` | FALSE POSITIVE (minor) |
| PR edits `scripts/check-migration-edits.sh` or the workflow itself | Under `pull_request` the **PR's own copy** runs, so the PR can neuter the guard | Bypass. The guard must also fail when its own files change, or use CODEOWNERS. An AI agent "making CI green" is a realistic actor here |

**`pull_request` vs `pull_request_target`:** `_target` runs the workflow and script **from main**, so a PR cannot disable the guard. It is safe here because only `git diff` runs on PR data and no PR code is executed. Never `checkout` the PR head and execute anything under `_target`. Plain `pull_request` is simpler but self-disableable (see last table row). Either way, add `types: [opened, synchronize, reopened, edited, labeled, unlabeled]`, otherwise adding the override label or editing the PR body does not re-run the check. Pass `github.event.pull_request.body` through `env:`, never `${{ }}` inside `run:` (script injection).

## 2. D1: recommendation is (a), fail plus escape hatch, with whitespace-only changes excluded

- An in-place `M` is the **same silent no-op as DS2**. Had `665fb1c4` changed 70/20/0/10 in place without renaming, prod would still pay 0% and nothing would show. The rename only made it look different. Not checking M (option c) guards the rarer half of the bug class (1 R ever).
- The "31 legitimate commits" argue *for* friction, not against it. Each of those edits was legitimate **because** its author knew it only mattered on fresh or dump-imported DBs. That knowledge lives in the author's head, not in the diff, and a one-line override is exactly how to make the author write it down. Per integration (`git log main --first-parent -m --diff-filter=M`) it is **27**, not 31, over roughly 11 months, so about 2–3 overrides a month. That's cheap.
- (b) warn-only is worthless here. Annotations on a mostly direct-push repo, read mostly by agents, are what let DS2 sit for 5 months.
- The override text should be forced to answer one question: "already-migrated envs: no-op intended / forward migration `<file>` added".

## 3. D2: escape hatch

| | Survives rebase | Survives squash | Survives force-push | Reviewer sees it | Works for direct push to main |
|---|---|---|---|---|---|
| PR-body token | yes | yes | yes | yes (PR description) | **no** |
| Label | yes | yes | yes | yes (sidebar + timeline with who/when) | **no** |
| Commit-msg token | yes unless reworded or dropped | only if the squash message keeps it (GitHub default concatenation does; edited messages may not) | only if that commit survives | weakly (commits tab only) | **yes** |

- Of the three, the **label** is the most robust and has the best audit trail. It is not an authorization control in this repo, though: the agents use the owner's `gh` token and can add labels themselves.
- Better than all three: a **committed allowlist file**, e.g. `api/nuxnanravel/database/migrations.allow`, with lines like `<filename> <old-blob-sha> <new-blob-sha> <reason>`. It survives rebase, squash and force-push, it shows up in the diff, it works for push-to-main and local hooks, it stays in history permanently, and it is scoped to **one specific edit** instead of "allow everything in this PR".

## 4. D3 and D4

- **D3:** a required check is pointless without "Require a pull request before merging" on `main`, because 95% of commits never open a PR. Recommendation: required **and** PR-required, or else accept that CI is only a post-push alarm (`push` trigger) and put the blocking layer locally (§5). If it is made required, **do not use a `paths:` filter**. Required checks with path filters never report on PRs that don't touch migrations, and those PRs hang at "Expected". Run always and exit 0 fast.
- **D4:** yes, a script test is needed. Replaying `665fb1c4` covers exactly one easy case (R076). The real bugs sit in the edges: empty `BASE` failing open, shallow clone, squash/branch reuse, name swap, whitespace-only. A roughly 60-line temp-repo test covering A-then-M, R, D, low-similarity D+A, swap, whitespace-only, a missing base ref (must fail **closed**), and self-modification is cheap. Run it in the same workflow.

## 5. What the plan misses

1. **Wrong layer for the invariant.** The invariant is "already applied in *production* must not change", and `main` is not production. `27e6f5cb` shows the gap: 6 migrations lived on main about 6h, ran on dev, never reached prod, and were deliberately folded ("so production runs one migration instead of seven"). By the plan's own definition that is a block. Only a check against the real `migrations` table knows what was applied.
2. **Cheapest detector that would actually have caught DS2: an orphan-row check against the live DB.** Something like `php artisan migrations:orphans` (or a `migrate:status` wrapper) that lists `migrations` rows **with no matching file**. After `665fb1c4` was deployed, prod had row `2026_07_18_200002_seed_default_revenue_share_policy` with no file, which is a hard signal on day one, however the code reached main. Run it in the deploy script or health check. It is about 20 lines, needs no CI, and catches every R and D. It should be its own item next to #6.
3. **The "no two files share the same name part" check would NOT have caught DS2.** After the rename only `…_220000_…` exists in the tree. The duplicate lived in the **DB**, not in the files. The static check catches only the copy-now-delete-later variant. It also has **2 existing hits** that would need grandfathering: `2025_10_26_070433_` vs `2026_02_01_183529_create_student_guardians_table.php`, and `2025_12_31_203110_` vs `2026_01_01_032000_add_feedback_to_assignment_answers_table.php`. It's still worth it as a 10-line PHPUnit test (no DB, runs in `php artisan test`, which agents already run locally), but as a complement, not the DS2 catcher.
4. **"No duplicate basenames in the `migrations` table"** is useless in CI. A fresh CI DB mirrors the files exactly, and Laravel never inserts the same name twice anyway. It only means something against a real long-lived DB, and then it collapses into the orphan check in item 2.
5. **Local layer for direct pushes:** a hash lockfile (`database/migrations.lock`, sha256 per file) asserted by a PHPUnit test, or a `pre-push` hook running the same script. This runs before the push, in the environment where 95% of integrations happen.
6. **Convention rule, missing entirely:** add to `.agents/rules/backend.md`: "never correct shipped data or schema by editing or renaming a migration; add a new forward migration that UPDATEs unconditionally (or with a value-aware guard), never an `exists()`-guarded re-insert." The no-op guard is the real root cause, and no diff check sees it.
7. Rollback impact: a deleted or renamed file whose row still sits in a batch makes `migrate:rollback` throw "Migration not found". That's another reason D must fail.
8. Non-standard filenames exist (`2025_06_22_create_academy_invite_links_table.php`, plus 2 more with no time part). Any name-part regex like `^\d{4}_\d{2}_\d{2}_\d{6}_` must handle them.

## 6. Things in the plan that are wrong

- §2 "guard ที่บล็อก R/D จะมี false positive = 0": **false.** `27e6f5cb` is a deliberate, documented, MySQL-verified fold of 6 migrations. Under the plan's "merged to main" rule it gets blocked, so it is a false positive by any useful definition. `b71a59ca` ("fix: update .gitignore and tracked files") deletes `2026_01_27_024224_add_role_and_permissions_to_course_invitations_table.php` and adds an unrelated `2026_01_28_095135_…` file. That looks accidental, so it's a true positive. Honest tally for R/D: 1 true (DS2), 1 probably true, 1 intentional.
- §2 "31 commits" is counted per commit over all reachable history. The guard evaluates per integration, which gives **27** with `--first-parent -m`. The cited examples `7d73b7f7`, `0e5954ac`, `404458ad` are **not** first-parent commits (inner branch commits), so they are not events the guard would ever see in that form.
- §3.2 "เพิ่มใหม่บน branch แล้วแก้ซ้ำ → เห็นเป็น `A` เสมอ" holds only for merge-commit integration. It breaks under squash plus branch reuse.
- §3.1 "รันเองได้บนเครื่อง (`bash scripts/check-migration-edits.sh`)": on this Windows/PowerShell setup with `core.autocrlf=true` and **no `.gitattributes`**, the `.sh` is checked out with CRLF and Git Bash fails with `$'\r': command not found`. It needs `*.sh text eol=lf`. Also, `scripts/` does not exist at the repo root yet.
- §3.1 "trigger `pull_request`" is wrong for this repo's workflow (§0).
- §3.4 "ไม่ตรวจเนื้อหา" is fine, but then §3.2's claim that catching R/D/M "prevents DS2 recurrence" overstates it: a new `A` file with an `exists()`-guarded fix reproduces DS2 and passes.
- §3.1 "repo เป็น public → Actions ฟรี" is unverified (remote `https://github.com/UtaiSalem/nuxnan.git`). Check before relying on it.
