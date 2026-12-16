# DS2 #6 — CI guard: ห้ามแก้ / rename / ลบ migration ที่ merge เข้า main แล้ว

สถานะ: **ร่างเพื่อเข้าประชุม** (2026-12-16) · เจ้าของแผน: Claude · ยังไม่ implement

## 1. ปัญหาที่ต้องกัน

DS2 เกิดจาก commit `665fb1c4` ที่ **rename ไฟล์ migration พร้อมแก้เนื้อหาในคอมมิตเดียว**

```
R076  .../2026_07_18_200002_seed_default_revenue_share_policy.php
   →  .../2026_07_18_220000_seed_default_revenue_share_policy.php
```

Laravel ไม่รู้จัก rename มันเทียบด้วย **ชื่อไฟล์** ตาราง `migrations` จึงมีสองแถว ตัวเก่ารันไปแล้วพร้อมค่าผิด ตัวใหม่รันทีหลังแต่ `exists()`-guard เจอแถวเดิมเลย no-op เงียบ ๆ → โรงเรียนได้ 0% แทน 10% เป็นเวลา 5 เดือนโดยไม่มีใครรู้

## 2. ข้อเท็จจริงจากประวัติจริงของ repo (ผมนับเองด้วย git, 2026-12-16)

นับเฉพาะ commit บน `main` ที่แตะ `api/nuxnanravel/database/migrations/` (514 ไฟล์):

| ชนิด | จำนวน commit | ประเมิน |
|---|---|---|
| **R** (rename) | **1** | คือ `665fb1c4` — บั๊ก DS2 เอง |
| **D** (delete) | **2** | `27e6f5cb` ลบ 6 migration ที่รันบน dev ไปแล้ว ("fold today's repairs"), อีกตัวตามมา |
| **M** (modify) | **31** | **ส่วนใหญ่ชอบธรรม** — `7d73b7f7` ทำให้ migrate-from-zero ผ่านบน MySQL, `0e5954ac`/`404458ad` ทำ idempotent กับ dump จาก prod, `a8867121` ข้าม information_schema บน sqlite |

**นัยสำคัญ:** guard ที่บล็อก R/D จะมี false positive = **0** ในประวัติทั้งหมด · guard ที่บล็อก M ด้วยจะเคยขวาง **31 commit** ซึ่งส่วนใหญ่เป็นงานที่ตั้งใจและถูกต้อง

## 3. ข้อเสนอ

### 3.1 รูปแบบ
- **สคริปต์เชลล์ตัวเดียว** `scripts/check-migration-edits.sh` — logic ทั้งหมดอยู่ที่นี่ รันเองได้บนเครื่อง (`bash scripts/check-migration-edits.sh origin/main`)
- **GitHub Actions workflow** `.github/workflows/migration-guard.yml` — เรียกสคริปต์ตัวข้างบน ไม่ต้องติดตั้ง PHP/composer เลย (git + bash พอ) ทริกเกอร์ `pull_request` targeting `main`
- repo นี้ **ยังไม่มี workflow ใด ๆ เลย** นี่จะเป็นตัวแรก · repo เป็น public → Actions ฟรี

### 3.2 ตรรกะ
```
BASE=$(git merge-base origin/main HEAD)
git diff --name-status -M --diff-filter=MRD $BASE...HEAD -- api/nuxnanravel/database/migrations/
```
- ใช้ **3-dot จาก merge-base** → ไฟล์ที่ "เพิ่มใหม่บน branch นี้แล้วแก้ซ้ำบน branch เดียวกัน" จะเห็นเป็น `A` ไม่ใช่ `M` → **ไม่ถูกจับ** (สำคัญมาก ไม่งั้นงานปกติทำไม่ได้)
- `R` และ `D` → **fail ทันที** (ไม่มี false positive ในประวัติ)
  - หมายเหตุ: rename ที่ similarity ต่ำกว่า threshold จะโผล่เป็น `D`+`A` → การจับ `D` ครอบคลุมเคสนี้ไปด้วย
- `M` → ⚠️ **ต้องให้เจ้าของเคาะ** (ข้อ D1 ด้านล่าง)

### 3.3 ทางหนี (escape hatch)
จำเป็นต้องมี ไม่งั้นงานซ่อม migration ที่ยังไม่เคย deploy จะทำไม่ได้เลย
- ข้อเสนอ: token ใน **PR body** เช่น `MIGRATION-GUARD: allow <เหตุผล>` — เห็นได้ใน review, ติดอยู่กับ PR ไม่ใช่กับ commit ที่ rebase แล้วหาย
- ทางเลือกอื่น: GitHub label `migration-override` / token ในข้อความ commit

### 3.4 นอกสโคปชัด ๆ
- ไม่แตะ Pint / ไม่รันเทสต์ใน workflow นี้ (repo-wide Pint **fail อยู่ก่อนแล้ว** จะทำให้ PR แดงทุกใบ)
- ไม่กัน seeders / factories
- ไม่ตรวจเนื้อหาข้างใน migration (เช่น "แก้แต่ guard ปลอดภัยไหม") — เดาไม่ได้แม่นพอ

## 4. ประเด็นที่ต้องปิดในที่ประชุม

- **D1 — `M` (แก้เนื้อหา migration ที่ merge แล้ว) ควรทำยังไง?**
  (ก) fail เหมือน R/D แต่เปิดทางหนีไว้ · (ข) แค่เตือน (annotation) ไม่บล็อก · (ค) ไม่ตรวจ M เลย กัน R/D อย่างเดียว
  — ประวัติบอกว่า M เกิด 31 ครั้งและส่วนใหญ่ถูกต้อง แต่ที่ถูกต้องเพราะเป็น "แคมเปญ migrate-from-zero" ที่จบไปแล้ว
- **D2 — ทางหนีแบบไหน?** PR body token / label / commit token
- **D3 — ต้องเป็น required check บน branch protection ไหม** หรือปล่อยเป็นเช็คธรรมดาที่เห็นแล้วใช้วิจารณญาณ (ตอนนี้ repo ไม่มี branch protection เลย)
- **D4 — ต้องมี unit test ของสคริปต์ไหม** (สร้าง repo ชั่วคราวใน `/tmp` แล้วจำลองเคส A/M/R/D) หรือทดสอบด้วยการ replay `665fb1c4` ของจริงก็พอ

---

# บันทึกการประชุม (2026-12-16) — ปิดครบทุกประเด็น

ผู้เข้าร่วม: Claude (เจ้าของแผน) · Codex CLI (`gpt-6.1-sol`, read-only, ไม่แก้ไฟล์) · agy / Antigravity (`claude-opus-5-5-high`)
เอกสารวิจารณ์ฉบับเต็มของ agy: `.agents/ds2-6-critique-agy.md`

## ก. สิ่งที่ล้มแผนเดิม — ยืนยันด้วย git เอง

```
665fb1c4 (บั๊ก DS2)   parents=[5086fd1f]  อยู่บน first-parent ของ main  → push ตรง ไม่มี PR
27e6f5cb (ลบ 6 ไฟล์)  parents=[e32e1b55]  อยู่บน first-parent ของ main  → push ตรง ไม่มี PR
ตั้งแต่ 2026-07-01:  commit ตรง 1063  vs  merge 50   → PR ครอบคลุม ~4.5%
.gitattributes: ไม่มี · core.autocrlf=true          → .sh ที่ commit จะพังใน Git Bash
```

**guard ที่ทริกเกอร์ด้วย `pull_request` อย่างเดียวจะไม่เคยเห็นบั๊ก DS2 เลย** (agy พบ, Claude ยืนยัน)

## ข. ข้อตกลงที่ทั้งสามเสียงตรงกัน

1. **ตกลงว่า** `M` (แก้เนื้อหา migration ที่ merge แล้ว) ต้อง **fail** ไม่ใช่แค่เตือน — ถ้า `665fb1c4` แก้ค่าในที่เดิมโดยไม่ rename ผลคือ 0% เหมือนกันเป๊ะ การ rename แค่ทำให้หน้าตาต่าง · warn-only ไร้ค่าในรีโปที่ push ตรงและอ่านโดย agent เป็นหลัก
2. **ตกลงว่า** commit ที่เปลี่ยนแต่ whitespace/Pint ต้องไม่ถูกจับ (กรองด้วย `git diff -w --numstat` ทิ้งแถว `0 0`)
3. **ตกลงว่า** คำอ้าง "false positive = 0" ใน §2 **ผิด** — `27e6f5cb` เป็นการลบที่ตั้งใจ ตรวจ MySQL แล้ว มีเหตุผลเขียนไว้ชัด · ตัวเลขจริงต่อ integration = **27** ไม่ใช่ 31 (`--first-parent -m`) และตัวอย่างที่ผมยกมา (`7d73b7f7`, `0e5954ac`, `404458ad`) ไม่ได้อยู่บน first-parent จึงไม่ใช่เหตุการณ์ที่ guard จะเห็น
4. **ตกลงว่า** `origin/main` + `merge-base` ใน Actions คือบั๊ก **fail-open** ที่ร้ายที่สุดของแผน — checkout ดึงมา 1 commit ไม่มี `refs/remotes/origin/main` → `BASE=""` → `HEAD...HEAD` → diff ว่าง → ผ่านเงียบ · ต้อง `fetch-depth: 0` + ยืนยัน SHA + fail closed
5. **ตกลงว่า** บน `pull_request` ให้ diff ด้วย **`HEAD^1 HEAD` ของ merge ref** (ไม่ใช่ merge-base, ไม่ใช่ `base.sha..head.sha` สองจุด) — `HEAD^1` คือ main ปัจจุบัน `HEAD` คือผลของการ merge · แก้ทั้งเคส squash+branch reuse (agy) และเคส main เดินหน้าเพิ่ม migration ใหม่ที่ branch ไม่มี (ซึ่ง two-dot จะเห็นเป็น `D` ปลอม) · ถ้า `HEAD` ไม่มีสองพ่อแม่ = GitHub สร้าง merge commit ไม่ได้ → fail closed
6. **ตกลงว่า** ใช้ `--no-renames --diff-filter=MDT -z` แทน `-M --diff-filter=MRD` — rename กลายเป็น D+A เอง เลิกพึ่ง similarity heuristic · `T` กันเคสเปลี่ยนไฟล์เป็น symlink · `-z` กันชื่อไฟล์แปลก
7. **ตกลงว่า** เคสที่ guard แบบ diff **พลาดโดยสิ้นเชิง** และต้องยอมรับ: ไฟล์ใหม่ล้วน ๆ ที่ "ซ่อม" ด้วย `exists()`-guard (สร้าง DS2 ซ้ำได้โดยไม่ rename), แก้ command class ที่ migration เรียกผ่าน `Artisan::call`, ก๊อปตอนนี้ลบทีหลังคนละ PR
8. **ตกลงว่า** เช็ค "ชื่อหลัง timestamp ซ้ำ" **จับ DS2 ไม่ได้** (Codex + agy ตรงกัน, Claude ยอมรับว่าเข้าใจผิด) — หลัง rename ไฟล์เก่าหายไปแล้ว ไม่เหลือคู่ให้ซ้ำ ตัวซ้ำอยู่ใน **ฐานข้อมูล** ไม่ใช่ในไฟล์
9. **ตกลงว่า** guard ต้อง fail ถ้า PR แก้ตัว guard เอง (`scripts/check-migration-edits.sh`, workflow) — ไม่งั้น PR ปิดเครื่องตรวจตัวเองได้ (ไฟล์ allowlist ยกเว้น เพราะมันต้องเปลี่ยนเวลาขอยกเว้น)
10. **ตกลงว่า** required check **ห้ามใส่ `paths:` filter** — PR ที่ไม่แตะ migration จะค้างที่ "Expected" ตลอดกาล · ให้รันเสมอแล้ว exit 0 เร็ว ๆ
11. **ตกลงว่า** ต้องมี `.gitattributes` `*.sh text eol=lf` ไม่งั้นสคริปต์พังด้วย `$'\r': command not found` บนเครื่องนี้

## ค. มติของเจ้าของโปรเจค (2026-12-16)

- **D1 ประตูกัน = ทั้งสองชั้น** — ชั้นในเครื่อง (pre-push hook + เทสต์) ครอบคลุม 95% ของงานที่ push ตรง · ชั้น CI เป็น required check บน PR ไว้กันงานที่ agy/codex เปิด PR มา · **ไม่เปิด branch protection บังคับ PR** เพราะจะเปลี่ยนวิธีทำงานประจำวันทั้งหมด
- **D2 ทางยกเว้น = ไฟล์ allowlist ใน repo** (`api/nuxnanravel/database/migrations.allow`) — ไม่ใช่ label ไม่ใช่ commit token · เหตุผล: ใช้ได้ทั้ง push ตรงและ PR, รอด rebase/squash/force-push, อนุญาตเฉพาะการแก้ครั้งนั้น (ผูกกับ blob sha) ไม่ใช่เหมาทั้ง PR, ติดอยู่ใน history ถาวร, และเห็นใน diff · (Codex แนะนำ label แต่ label ใช้กับ push ตรงไม่ได้ และ agent ใช้ `gh` token เดียวกับเจ้าของจึงติด label เองได้ ไม่ใช่ขอบเขตอำนาจจริง)
- **D3 orphan check = เพิ่ม พร้อม baseline** — เป็นงานชุดที่สอง · เครื่องตรวจที่จับ DS2 ได้จริงตัวเดียวในบรรดาที่เสนอมา (Claude รันบน dev แล้ว: 101 orphan รวม, ปี 2026 มี 2 ตัว หนึ่งในนั้นคือ `2026_07_18_200002_seed_default_revenue_share_policy` = ผีของ DS2 เป๊ะ) · 101 แถวเก่าต้องแช่เป็น baseline ที่ commit ลงรีโป
- **D4 เทสต์ = fixture test ไม่ใช่แค่ replay** (ตามที่ทั้งสองเสียงแนะนำ)

## ง. การแบ่งงาน (ไฟล์ไม่ทับกัน)

| Shard | ผู้ทำ | ไฟล์ |
|---|---|---|
| **G1** guard script + CI + hook | Codex | `scripts/check-migration-edits.sh`, `scripts/tests/check-migration-edits.test.sh`, `.github/workflows/migration-guard.yml`, `.githooks/pre-push`, `.gitattributes`, `api/nuxnanravel/database/migrations.allow` |
| **G2** orphan check + baseline | agy | `api/nuxnanravel/app/Console/Commands/MigrationsOrphansCommand.php`, `api/nuxnanravel/database/migrations.orphan-baseline.txt`, `api/nuxnanravel/tests/Feature/MigrationOrphanBaselineTest.php` |

**นอกสโคปรอบนี้ (บันทึกไว้ ยังไม่ทำ):** กฎใน `.agents/rules/backend.md` ห้ามซ่อมข้อมูลที่ ship แล้วด้วยการแก้/rename migration ให้เพิ่ม forward migration ที่ UPDATE ตรง ๆ แทน `exists()`-guarded re-insert (agy ข้อ 5.6 — นี่คือรากของบั๊กจริงและไม่มี diff check ไหนเห็น) · เช็คชื่อซ้ำเป็น PHPUnit (ต้อง grandfather 2 คู่ที่มีอยู่) · migrations.lock แบบ sha256
