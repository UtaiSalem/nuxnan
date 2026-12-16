# Work Log — nuxnan project

## 🟡 2026-12-13 — ค่าทำหลังกำหนดของข้อสอบ (P2-a) · backend อยู่บน main แล้ว · หน้าเว็บ (P2-a2) เปิด PR รอ merge · ลบ process-grades (#94) แล้ว
- **P2-a1 backend** (`course_quizzes.late_pp_fine`, `QuizLateFeeService`, 409 `LATE_FEE_CONFIRM_REQUIRED` / `QUIZ_START_REQUIRED`) ถูก fast-forward เข้า `main` ตั้งแต่ 12-10 06:08 (ไม่ได้ผ่าน PR) · migration `2026_12_10_000000` รันบน dev แล้ว
- **P2-a2 หน้าเว็บ** branch `feat/student-learning-p2a2` · สเปค rev 2 หลัง Codex วิจารณ์ 9 ข้อ: ยืนยันค่าที่ `attempt.vue` ที่เดียวด้วยจำนวนจาก 409 · URL ไม่นับเป็นการยินยอม · ทั้งสองจุด POST · ไม่แสดงกระดาษก่อนมีผลสอบ
- ทดสอบจอจริง (user 2, ข้อสอบ 66 วิชา 23): ปุ่มการ์ด/หน้ารายละเอียด · URL `?accept_late_fee=10` ยังถาม · ยกเลิกไม่หัก · ครูเปลี่ยนค่า 10→15 ระหว่างกล่องเปิด → ถามใหม่ 15 → หัก 15 ครั้งเดียว + toast · "ทำต่อ" ไม่ถาม · ครูแก้เฉพาะค่าบันทึกได้ · คืนข้อมูลทดสอบหมดแล้ว (ค่า 0 ทุกข้อ แต้ม user 2 = 197,568)
- **ยังไม่ได้ทดสอบบนจอ:** กิ่ง "สอบแก้" (โค้ดเดียวกับเริ่มครั้งแรก) · กู้คืน `QUIZ_START_REQUIRED` · modal สร้างข้อสอบ · dark mode แบบเห็นด้วยตา
- 🔴 **ห้ามตั้งค่าทำหลังกำหนดบน prod จนกว่า P2-a2 จะ deploy** — หน้าทำข้อสอบเก่าไม่รู้จัก 409 · deploy backend ต้อง `php artisan migrate`
- กับดัก: บัญชีใน browser pane สลับจาก user 2 เป็น user 1 กลางทาง (cookie ร่วม) → super admin ไม่ถูกหักเลยดูเหมือนไม่ถามยืนยัน — เช็ค `sub` ใน token ก่อนทดสอบทุกครั้ง
- PR #94 (ลบ endpoint process-grades ที่ไม่มีด่านสิทธิ์) merge แล้ว `52a8eadb` · deploy โค้ดอย่างเดียว · `GradesAuthzTest` ตก 2 ข้อบน main อยู่ก่อนแล้ว (ไม่เกี่ยว)

## 🟡 2026-12-10 — แถบลำดับขั้นในหน้าบทเรียน (P1-l) + หน้าข้อสอบ (P1-m) · merge PR #92 (`09cccbad`) + #93 (`7b670748`) · รอ deploy

> แผน = `.agents/plans/student-learning-ux.md` §5.1.1 (ฉบับเต็มอยู่ใน PR #76 branch `docs/learning-timeline-plan` — **ยังไม่ merge**)
> ไทม์ไลน์ "แสดง 3 ที่" ครบแล้ว: หน้าสรุปผล (P1-k #89) · หน้าบทเรียน (P1-l #92) · หน้าข้อสอบ (P1-m #93)

### งานที่ทำ
- **#92 P1-l** (session ก่อนหน้า ตรวจจอแล้ว) merge squash `09cccbad` · main ตอนนั้นมี #90 #91 เพิ่มมาแต่ไม่ชน
- **#93 P1-m** แถบ "ข้อสอบรายวิชา" — สเปค `.agents/student-learning/specs/P1-m-quiz-page-track.spec.md`
  - หน้ารายการ `quizzes/index.vue`: แถบเหนือการ์ดข้อสอบ ไม่มีวงเน้น · ใช้ `useMyLearning` ตัวเดิมของหน้า (เพิ่มแค่ `error`)
  - หน้ารายละเอียด `quizzes/[quizId]/index.vue`: แถบใต้ปุ่มกลับ · วงชุดที่เปิดมีวงแหวน · `@unlocked` → refresh ทั้งข้อสอบและแถบ
  - เฉพาะสมาชิกที่ไม่ใช่ครู · ไม่มี component/helper ใหม่ · ไม่แตะ backend · ไม่มี migration
- ขั้นตอน: Claude เขียนสเปค → **Codex วิจารณ์สเปค** → Claude แก้ → **Codex เขียนโค้ด** (`codex-companion task --write`) → Claude ตรวจ diff/เกณฑ์/จอเอง · diff ตรงสเปคทุกบรรทัด (+90/−2)

### หลักฐานที่ Claude รันเอง
- เกณฑ์สเปคผ่าน · SFC parse ผ่าน · vue-tsc: 2 error ใน `[quizId]/index.vue` อยู่บนบรรทัดเดิม (`useAsyncData` destructure `refresh` · `api.post` recalculate) — **ไม่ใช่ของใหม่**
- จอ (user 2 นักเรียนรายวิชา 22 · ข้อสอบ 61/62/64): 375px `scrollWidth = 375` · วง 44×44 · แตะวง 62 → 64 หัวข้อเปลี่ยน + วงเน้นย้าย · `/my-learning` เปิดตรง = 1 คำขอ, +1 ต่อการเข้าหน้ารายละเอียด · 1280 dark ผ่าน
- มุมครู (user 2 ครูรายวิชา 16 · ข้อสอบ 77): ไม่มีแถบทั้ง 2 หน้า · ไม่ยิง `/my-learning` · ไม่มี console error

### TODO
- [ ] deploy ui (`npm run build` เจ้าของรันเอง) — #92 #93 (และ #89–#91 ถ้ายังไม่ได้ deploy)
- [ ] ยังไม่ได้ทดสอบบนจอ: ส่งข้อสอบจริงแล้ววงเป็น ✓ (จะสร้างผลสอบจริงใน dev) · refresh หลังคืนสิทธิ์สอบ
- [ ] PR #76 (แผน) ยังเปิดอยู่ — ตัดสินใจ merge
- [ ] (เล็ก · นอก shard) หน้ารายการข้อสอบมี `<NuxtPage />` + `watch(isRoot)` ที่ไม่เคยทำงาน · หน้ารายละเอียดหัวข้อยาวไม่มี `break-words` + ปุ่ม "กลับไปหน้ารวมข้อสอบ" สูงไม่ถึง 44px

### Context สำคัญ
- 🔴 `quizzes/index.vue` กับ `quizzes/[quizId]/index.vue` / `attempt.vue` เป็น**หน้าพี่น้อง**ใต้ `[id].vue` ไม่ใช่แม่-ลูก (หน้าแม่ต้องชื่อ `quizzes.vue`) — Codex จับได้ตอนวิจารณ์สเปค (ผมเขียนผิดตอนแรก) · เข้าหน้าไหนก็ mount ใหม่ → `useMyLearning` ยิงเองตอน mount = กลไกที่ทำให้แถบสดหลังส่งข้อสอบ
- key ปกติของ `<NuxtPage>` interpolate `:quizId` → สลับชุด A→B mount ใหม่ (ค่าคงที่ `quizId` ในหน้ารายละเอียดจึงไม่ค้าง) — ยืนยันบนจอแล้ว
- ความเสี่ยงที่ยอมรับ: `useMyLearning` ข้ามการยิงถ้า key เดียวกันกำลังโหลด — มีแค่ `CoursePageShell` (ยิงครั้งเดียวตอนเปิดรายวิชา) ที่จะค้างได้
- ถัดไปตามแผน: เฟส P1 ที่เหลือ / P2-a (ค่าทำหลังกำหนด — แตะ `quizzes/[quizId]/index.vue` ด้วย ระวังชน)

### Branch / Git State
- `main` = `7b670748` (#93) + คอมมิต worklog นี้ · branch `feat/student-learning-p1l` และ `feat/student-learning-p1m` **ลบแล้ว** ทั้ง local + remote
- โฟลเดอร์หลัก checkout อยู่ที่ `main` · ไม่มี uncommitted

---

## 🟡 2026-12-10 — คำศัพท์กลางมุมครู (P1-i2) · merge PR #87 แล้ว (`a814a890`) · รอ deploy

> entry นี้บันทึกเฉพาะงานของ session นี้ (worktree `sweet-saha-d8ec27`) — #85 #86 #88 มาจาก session อื่น

### งานที่ทำ
- เปลี่ยนข้อความไทยในจอครูฝั่งเรียน (`ui/`) ให้ตรงตารางคำศัพท์ `.agents/plans/student-learning-ux.md` §4 — **แก้เฉพาะข้อความ** ไม่แตะ logic/class/โครง template
  - assignments → "งาน" (เลิกใช้ "ภาระงาน"/"แบบฝึกหัด") · course_quizzes → "ข้อสอบ" · คำถามท้ายบท → "แบบทดสอบท้ายบท"
  - วันเริ่ม → "เปิดให้ทำ" · วันสิ้นสุด → "กำหนดส่ง" · บทที่อ่านแล้ว → "อ่านจบแล้ว"
- สเปค = `.agents/student-learning/specs/P1-i2-teacher-glossary.spec.md` (ตาราง old→new **117 แถว** ใน 19 ไฟล์ เลขบรรทัดอิงคอมมิต `02f0a79a`)
- ผู้ลงมือ = agy (`gemini-4-neon-high` — โควตาโมเดล Claude ของ agy หมด) · Claude ตรวจเองทุกรอบ:
  ตัวตรวจ apply ตารางกับ `git show 02f0a79a` แล้วเทียบไฟล์จริงทีละบรรทัด + numstat +/- เท่ากัน + `@vue/compiler-sfc` parse ผ่าน
- คอมมิตใน PR #87 (branch `feat/student-learning-p1i2-teacher`):
  - `2c47927a` 114 แถวหลัก (quiz modal/หน้า, ฟอร์มงาน 2 ตัว, LessonForm, LessonInteractionTabs, AssignmentsList, ProgressList/Card, MembersProgress, gradebook, members)
  - `ee64eb51` `MyProgressDetails.vue` 264/933 ฝั่งนักเรียน "ข้อสอบ" → "แบบทดสอบท้ายบท" ให้ตรงฝั่งครู
  - `8722f115` ป้าย "วันที่เริ่มต้น (Start Date)" → "เปิดให้ทำ (Start Date)" ใน `CourseAssignmentFormModal.vue:290` + `lesson/AssignmentFormModal.vue:236`
    · ป้ายบทเรียนในแผงรายละเอียดครู `ProgressList.vue:1337` "เรียนจบแล้ว" → "อ่านจบแล้ว"
- ทดสอบจอ 375px (user 2: ครูรายวิชา 16 / นักเรียนรายวิชา 22) — รายการ/ฟอร์ม/หน้าแก้ไขข้อสอบ, ฟอร์มงาน, ตาราง+การ์ด+แผงผลเรียน, คะแนนรายบทฝั่งนักเรียน → คำใหม่ครบ ไม่มีหน้าเลื่อนแนวนอน

### TODO
- [x] merge PR #87 → squash `a814a890` บน main ต่อจาก #88 (`28d0a8ea`) ไม่มี conflict · ไม่มี CI ใน repo
- [ ] deploy ui (`npm run build` เจ้าของรันเอง) · ไม่มี backend/migration
- [ ] ฟอร์มงานในบทเรียน (`lesson/AssignmentFormModal.vue`) ยังไม่ได้เปิดดูบนจอ — markup ป้ายเหมือนฟอร์มรายวิชาที่ผ่านแล้ว
- [ ] (เล็ก) ปุ่ม "เพิ่มข้อสอบ" หัวหน้ารายการข้อสอบตัด 2 บรรทัดที่ 375px — อ่านได้ ไม่ใช่ regression

### Context สำคัญ
- **ห้ามแตะ** "เรียนจบแล้ว" ที่ `ProgressList.vue:613` — เป็นการ์ดสถิติจำนวนคน**เรียนจบรายวิชา** ไม่ใช่บทเรียน · คำที่ห้ามแก้อื่น: "ภาระงานสอน", "ปิด/เปิดรับสมัคร", "เสร็จสิ้น" นอกโดเมนเรียน
- P2-a (ค่าทำหลังกำหนด) จะแก้ `quizzes/create.vue`, `edit.vue`, `QuizPost.vue`, `quizzes/[quizId]/index.vue` → อาจ conflict กับ #87 ถ้า merge ทีหลัง
- ⚠️ ชื่อ branch `feat/student-learning-p1j` เป็นของ session อื่น (P1-j = #88) — session นี้เคย push branch local ตัวนั้นขึ้น origin โดยไม่ตั้งใจ (คอมมิตสเปค `1da7e2f8`, `e5ff35b5`) ไม่ได้แก้/ลบอะไร
- worktree นี้มี `ui/node_modules` เป็น **junction** ไป checkout หลัก + `ui/.env` ที่คัดลอกมา (gitignored ทั้งคู่) — ลบ junction ด้วย `cmd /c rmdir` เท่านั้น ห้าม `rm -rf`
- agy: `--model gemini-4-neon-high --mode accept-edits` · โควตาโมเดล Claude ของ agy กลับมาราว 2026-12-13

### Branch / Git State
- `main` (remote) = `a814a890` (#87) + คอมมิต worklog · branch `feat/student-learning-p1i2-teacher` **ลบแล้ว** ทั้ง local + remote (เคยชี้ `4c7d4573` — งานครบใน main แล้ว)
- `main` local ในโฟลเดอร์หลักอัปเดตเป็น `e4e4de87` ด้วย `git fetch origin main:main` (ไม่ได้ checkout — โฟลเดอร์หลักอยู่ที่ `feat/student-learning-p1k` ของ session อื่น มีไฟล์ uncommitted ของเขา: `MyLearningOverview.vue`, `useMyLearning.ts`, `CourseStepTrack.vue` ใหม่)
- worktree `sweet-saha-d8ec27` อยู่ที่ detached HEAD บน main · ไม่มี uncommitted

---

## 🟡 2026-12-08/09 — แท็บรายวิชา "ข้อมูล" เด้งกลับ · บันทึกแท็บหาย · กลุ่มแอดมินค้างค่าเก่า (PR #73) + merge PR #72 (phase 5) · รอ deploy

> entry นี้บันทึกเฉพาะงานของ session นี้ — PR #74 #75 #77–#84 (นักเรียนเรียนง่ายขึ้น P1-a…P1-g, เติมเงิน Wallet ฯลฯ) มาจาก session อื่น ยังไม่มีใครเขียน worklog ให้

### งานที่ทำ
- **บั๊กที่ผู้ใช้แจ้ง:** สมาชิกรายวิชากดแท็บ "ข้อมูล" ที่ `/Learn/Courses/23/...` แล้วเด้งกลับไปแท็บ "ทดสอบ"
  - สาเหตุ: `handleRedirect()` ใน `ui/pages/Learn/Courses/[id].vue` (พากลับ `last_accessed_tab` เมื่ออยู่ที่ URL ฐาน) รันหลัง `fetchCourse()` **ทุกครั้ง**
    และ `[id]/index.vue` เรียก `refreshCourse()` ใน `onMounted` (เพิ่มใน `34656578`) → กด "ข้อมูล" = refetch = redirect ไปแท็บที่บันทึกไว้
  - เราแก้ด้วย `lastTabRestored` แต่ **ระหว่างนั้น PR #79 (session อื่น) แก้จุดเดียวกันด้วย `redirectedCourseId`** (ครั้งเดียวต่อรายวิชา + default นักเรียน = แท็บ 9 ภาพรวม + แท็บ 16 + `replace: true`)
    → ตอนแก้ conflict ของ #73 ใช้ของ main (#79) ทั้งก้อน ทิ้ง `lastTabRestored` ⇒ **ตัวแก้ "ข้อมูล" เด้งที่อยู่ใน main ตอนนี้คือของ #79**
- **บั๊กเจอระหว่างทดสอบ 1 — บันทึกแท็บหาย:** `CourseTabBar.vue` มี guard `isSavingTab` → เปลี่ยนแท็บระหว่าง POST `set-active-tab` ยังไม่เสร็จ = ถูกทิ้งเงียบ
  (ทดสอบ: บทเรียน → ทดสอบ ห่าง 1.1 วิ → DB ค้าง `last_accessed_tab = 1`) → แก้เป็น debounce 1 วิเหมือนเดิม + ต่อคิว `saveTabChain` แท็บสุดท้ายชนะเสมอ
- **บั๊กเจอระหว่างทดสอบ 2 — กลุ่มที่แอดมินดูล่าสุดค้างค่าเก่า:** `ui/composables/useLastViewedGroup.ts` (ใช้ร่วม 9 หน้า) บันทึก server + localStorage
  แต่ไม่อัปเดต `courseMemberOfAuth.last_viewed_group_id` ที่ cache อยู่ใน course store (5 นาที) และ `resolveLastViewedGroupId()` เชื่อค่า cache ก่อน localStorage
  → เลือก ม.1/8 ในสรุปคะแนน แล้วไปแท็บผลเรียนได้ ม.1/5 (ค่าเก่า) · มีแค่หน้า members ที่ patch เอง
  → แก้: `saveLastViewedGroup()` set `last_viewed_group_id` ลง object ที่ส่งเข้ามาทันที (object เดียวกับ `useCourseMemberStore().member`)
- ทดสอบจอจริงทั้ง 3 เรื่องก่อน merge main: user 2 รายวิชา 23 (375px) + user 1 (แอดมินที่มีแถวสมาชิก role 3) รายวิชา 21 (8 กลุ่ม, id 92–99) · console สะอาด
- ผู้ลงมือ = Codex (`codex exec`) ทุกจุด ตามกฎ manager-review · Claude เขียนสเปค + ตรวจ diff + ทดสอบจอ
- **PR #72** (`feat/feed-leaks-phase5` ปิด PII เพื่อนร่วมชั้น/รายละเอียดบริจาค) squash-merge → `98b0bb39` (ตรวจก่อนว่าไม่แตะ `last_accessed_tab`/`last_viewed_group_id`)
- **PR #73** (`fix/course-tab-group-restore`) squash-merge → `e16b2546` · เนื้อจริงที่เข้า main = `CourseTabBar.vue` (+คิวบันทึกแท็บ) + `useLastViewedGroup.ts` (+8)
  ⚠️ ชื่อคอมมิตยังเขียนว่า "stop info tab bouncing" ค้างจากตอนเปิด PR — ส่วนนั้นจริง ๆ มาจาก #79
- สำรวจ branch local 25 ตัว: ทุกตัวนอกจาก #72 อยู่ใน main แล้ว (12 ตัวเป็น squash-merged ที่ tip = PR head ตรงกัน → **ห้าม merge ซ้ำ** จะชน + เอาโค้ดเก่ากลับมา) · ไม่ได้ลบ branch ไหน

### TODO
- [ ] deploy: #72 (api — ไม่มี migration) + #73 (ui) · `npm run build` เจ้าของรันเอง
- [ ] ตรวจจอบน main หลังรวม #79+#73: นักเรียน — เข้ารายวิชาแล้วไปแท็บล่าสุด, กด "ข้อมูล" ไม่เด้ง; แอดมิน user 1 รายวิชา 21 — เลือกกลุ่มหน้าหนึ่งแล้วสลับแท็บต้องได้กลุ่มเดิม
  (ทดสอบรอบหลังแก้ conflict ไม่ได้ทำ เพราะโฟลเดอร์หลักถูก session อื่นใช้อยู่ — โค้ด 2 เรื่องที่เหลือเป็นชุดเดิมที่ผ่านจอแล้ว)
- [ ] `main` local ในโฟลเดอร์หลักยังไม่ได้ pull (ตอนนั้นโฟลเดอร์อยู่ที่ branch ของ session อื่น)

### Context สำคัญ
- **หลาย session ใช้โฟลเดอร์ `C:\wamp64\www\nuxnan` พร้อมกัน** และสลับ branch กันเอง (วันนี้เห็น `feat/student-learning-p1d` → `p1e` → `p1g` → `p1h`)
  → งาน git ของ session ไหนก็ตามที่ต้องสลับ branch ให้ทำใน `git worktree` แยก (ทำแบบนี้ทั้งตอนแก้ conflict #73 และตอนเขียน worklog นี้)
- หลังแก้: ทดสอบด่าน "บันทึกแท็บ" ต้องให้แท็บ**เปลี่ยน** (watcher เป็น `immediate: false`) — โหลดหน้าแท็บไหนตรง ๆ จะไม่บันทึก
- ข้อมูล dev ที่เปลี่ยนจากการทดสอบ: user 2 รายวิชา 23 `last_accessed_tab` (member 3481) · user 1 รายวิชา 21 `last_viewed_group_id` 94 → 98 (member 2453) — เป็นค่าที่ปุ่มปกติเปลี่ยนอยู่แล้ว

### Branch / Git State
- `main` (remote) = `e16b2546` (#73) · branch `fix/course-tab-group-restore` และ `feat/feed-leaks-phase5` ยังอยู่ทั้ง local + remote (ไม่ได้ลบ)
- งานของ session นี้ไม่มี uncommitted ค้าง · ไฟล์ที่ค้างในโฟลเดอร์หลักตอนจบ (quiz `QuizPost.vue`, `attempt.vue`, `quizzes/index.vue`, `QuizQuestionNavigator.vue`) เป็นของ session อื่น

---

## 🟢 2026-12-07 (ดึก) — merge PR #66 ชื่อสิทธิ์ภาษาไทยในหน้า "ไม่มีสิทธิ์" (ปิดงานค้างจาก SA-1)

- squash-merge → `main` = `79fed6c8` (fast-forward จาก `8a99796c`) · mergeable CLEAN · ไม่มี CI ใน repo นี้
  ครั้งนี้ **ลบ branch `fix/admin-forbidden-thai-labels` ทั้ง local + remote** (ต่างจากรอบ #58–#65 ที่เก็บ branch ไว้)
- diff เดียว: `ui/components/academy/admin/AcademyAdminForbidden.vue` (+52/-2)
  - ดึงแคตตาล็อกสิทธิ์จาก `/api/academies/permissions/all` **ครั้งเดียวต่อการเปิดเว็บ** — `Map` + promise ระดับ module (บล็อก `<script lang="ts">` แยกจาก `<script setup>`) ใช้ร่วมทุก instance
  - แสดง `display_name` ไทยเป็นบรรทัดหลัก + key ดิบ (`grades.manage`) ตัวเล็กใต้บรรทัด · API ล้ม → fallback เป็น key เดิมแบบก่อนหน้า (`catalogRequest = null` ให้ลองใหม่ได้)
  - mobile-first: `flex-col` + `break-words` + `[overflow-wrap:anywhere]` กันไทยแตกแนวตั้ง
- ✅ ตรวจแล้วว่า endpoint ไม่ต้องสิทธิ์แอดมิน: `routes/learn/academy.php:270` อยู่ใต้ group `auth:api` เฉย ๆ ไม่มี `academy.permission`
  และ `AcademyRoleController::permissions()` (บรรทัด 162) คืน `AcademyPermission::getGroupedPermissions()` ตรง ๆ ไม่เช็คอะไร
  → คนที่**ไม่มี**สิทธิ์ (ซึ่งคือคนที่เห็นหน้านี้) ก็ได้ชื่อไทย ไม่ใช่ 403
- ไม่มี migration / ไม่แตะ backend → deploy รวมกับชุด #58–#65 ได้เลย

### TODO
- [ ] ตรวจจอจริง: user 2 (`staff`) ที่ 375px เปิด `/academies/{name}/admin/gradebook` ต้องเห็นชื่อไทยของ `grades.manage` แทน key ดิบ
- [ ] `npm run build` (เจ้าของรันเอง) + deploy รวมชุดเดิม

---

## 🟡 2026-12-07 (ค่ำ) — ปิด PR ค้างทั้งหมด: #59 #58 #60 #64 #65 squash-merge เข้า `main` · รอ deploy

เจ้าของแจ้ง: deploy ของที่ merge ก่อนหน้า (#61 #56 #53) เสร็จแล้ว · ตรวจจอ #61 เสร็จแล้ว (entry ถัดไป) · สั่งให้ Claude ปิด PR ที่ค้าง

### merge (เรียงตามลำดับ · เก็บ branch ไว้ทุกตัวตามแบบเดิม)
| PR | commit บน `main` | หมายเหตุ |
|---|---|---|
| #59 `students.*` ใน SYSTEM_ROLES | `73417435` | สะอาด |
| #58 แอดมินโรงเรียน เฟส 1 | `28793792` | ชนแค่ worklog → merge `main` เข้า branch (`74b77cb0`) เก็บทั้งสอง entry · **มี migration SA-2a** |
| #60 เฟส 2a (stacked) | `ce0d867e` | เปลี่ยน base เป็น `main` · `layouts/main.vue` ชนกับ #62 (แก้เรื่องเดียวกัน) → ใช้ของ #62 (`overflow-x-hidden supports-[overflow:clip]:overflow-x-clip`) · `admin.vue` ใช้ของ #60 (ฝั่ง main = #58 ทุกไบต์) |
| #64 คอมเมนต์โพสต์รายวิชา | `f312c5f2` | Claude ตรวจเองก่อน merge: diff backend · pint · MySQL 4/4 · ข้อความ "ยังไม่มีความคิดเห็น" ยังอยู่ |
| #65 แผ่นยืนยันส่งข้อสอบ | `842f1dc2` | สะอาด |

### ตรวจ `main` หลัง merge ครบ
- pint ผ่าน 18 ไฟล์ PHP ที่เข้ามา · vitest 53/53 (useAcademyRole · academyAdminNav · questionAnswers)
- MySQL `MyRole|AdminAccess|SystemRole|AcademyRole|Store|AcademyShow|Permission|CoursePost|Quiz|Question` = **331 ผ่าน** · 3 fail เป็นชุดเดิมที่ fail บน `main` ก่อน merge ด้วย (ยืนยันแล้ว):
  `StaffDepartmentValidationTest::store_staff_requires_first_and_last_name` · `HomeVisit\AdminControllerTest::admin_visit_stores_participants…` · `Wallet\ConversionReversalTest` (2 เคส บางรอบ fail 1)
- ⚠️ **dev เครื่องนี้ migration SA-2a `2026_11_23_000001` ยัง Pending** (memory เคยบอกว่ารันแล้ว — ไม่จริงบนเครื่องนี้) → `academy:roles-doctor` ฟ้อง `admin.access` ขาดใน 7 บทบาท · ครู/staff จะเข้าแอดมินไม่ได้จนกว่าจะรัน

### TODO
- [ ] `npm run build` บน `main` (เจ้าของรันเอง)
- [ ] 🔴 production deploy รอบเดียว: `mysqldump` → `git pull` → `php artisan migrate` (SA-2a ของ #58 — ต้องขึ้นพร้อมหน้าเว็บ ไม่งั้นครูเข้าแอดมินไม่ได้) → `npm run build` ใน `ui/` → `php artisan optimize:clear && php artisan optimize`
- [ ] dev **เครื่องอื่น**: `php artisan migrate --path=database/migrations/2026_11_23_000001_grant_admin_access_permission.php` (ห้าม `migrate` เปล่า — มี Pending อื่น) แล้ว `academy:roles-doctor` ต้อง exit 0
  - [x] dev เครื่อง WAMP นี้ รันแล้ว 2026-12-07 (batch 142) · `roles-doctor` exit 0
- [x] เช็คจอแอดมินโรงเรียนด้วย user 2 (`staff`) ที่ 375px — 2026-12-07 ✅
  - เข้า `/academies/โรงเรียนจริยธรรมศึกษามูลนิธิ/admin` ได้ · ป้าย "เจ้าหน้าที่" · ไม่มี scroll แนวนอน
  - เมนู 9 ตรงสิทธิ์: แดชบอร์ด · สมาชิก · ตารางเรียน · ภาระงานสอน · สอนแทน/งดคาบ · ทะเบียนนักเรียน · บัตรนักเรียน · นักเรียนกลุ่มเสี่ยง · เลือกตั้ง
  - กดเมนูแล้วลิ้นชักปิดเอง หน้าทะเบียนโหลดข้อมูลได้ · `/admin/gradebook` ขึ้น "ไม่มีสิทธิ์เปิดหน้านี้" ในกรอบ + บอก `grades.manage` · ไม่ยิง API ผลการเรียน
  - ⚠️ ส่งต่อ SA-5: ปุ่มเขียนยังโชว์ให้บทบาทอ่านอย่างเดียว — แดชบอร์ด "สร้างประกาศ" (`admin/index.vue:318` ไม่มี `can()`) พา staff ไปหน้าไม่มีสิทธิ์ ·
    ทะเบียนนักเรียน "นำเข้าข้อมูล"/"รับนักเรียนใหม่" (`admin/students/index.vue:117-129`) โชว์ให้คนที่มีแค่ `students.view`
- [ ] ถัดไปตามแผน: SA-5 (ย้าย 57 หน้าเข้า admin context) · เคาะ D1 ของแผน student-learning เพื่อเริ่มเฟส 1

---

## 🟡 2026-12-07 (ต่อ) — ตรวจจอ #61 ด้วยบัญชีนักเรียน + แก้แผ่นยืนยันส่งข้อสอบ (branch `fix/quiz-submit-sheet-jump`)

### ตรวจจอ #61 (user 2 · 375px · Claude ใน browser pane · เจ้าของล็อกอินเอง)
- ✅ การ์ดข้อสอบรายวิชา 24: ป้ายไม่ทับ · "ไม่ผ่านเกณฑ์ 0/30" + "สอบแก้" · "เลยกำหนดส่ง 68 วัน · ยังทำได้" · ไม่มี scroll แนวนอน
- ✅ ล็อกวันเปิด: เลื่อน `start_date` ชุด 70 เป็น 2026-12-08 ชั่วคราว (คืนค่าเดิมแล้ว `updated_at` ไม่เปลี่ยน) →
  การ์ดขึ้น 🔒 "เปิดให้ทำ …" · API ไม่มีคีย์ `questions` · เข้า `/attempt` ตรง ๆ ได้กล่อง "ยังไม่ถึงเวลาเปิด" และไม่สร้างแถวผล
- ✅ หน้าทำข้อสอบชุด 65: เลือกค้างไม่นับ "บันทึกแล้ว" (0/30 + "ยังไม่บันทึก 1") · ตัวจับเวลานับขึ้น เกินแล้วขึ้น "ทำต่อได้ ไม่หักคะแนน"
- ✅ ผลการเรียนรายวิชา 23: 30/140 = `calculateGradeData` (10 + external 20)
- ⚠️ แผ่นยืนยันส่ง: กดเลขข้อแล้วหัวข้อจมใต้แถบ sticky (scroll-mt-40=160 < ขอบแถบ 281) · ปุ่ม "กลับไปทำต่อ" ตกจอ → แก้ในงานนี้
- ข้อมูล dev ที่เปลี่ยน: `course_quiz_results` 9882 `duration` 553→730 (heartbeat ระหว่างเปิดหน้าสอบ) · ไม่มีการส่งข้อสอบ/บันทึกคำตอบ

### แก้ (agy เขียนตามสเปค · Codex วิจารณ์แผนก่อน · Claude ตรวจ diff + จอจริง)
- `attempt.vue` `goToQuestion` เลื่อนไปใต้ตำแหน่ง stuck ของแถบ (CSS top + ความสูง − 12px) · `QuizSubmitSheet.vue` หัว/รายการเลื่อนได้/ปุ่มล่างคงที่
- จอจริง: 375×812 ข้อ 15 ที่ y=293 (แถบ 281) · 375×667 รายการเลื่อนในกล่อง ปุ่มเห็นตลอด · ย้อนไปข้อ 2 ได้ 293 · 768 ข้อ 20 ที่ 323 (แถบ 311)

### เจอระหว่างทาง (ยังไม่แก้)
- `GET /api/courses/{c}/quizzes/{q}` ส่ง `quiz.user` เป็น `UserResource` เต็ม (อีเมล/เบอร์/google_id/wallet ของครู) ให้นักเรียน — เข้าเรื่อง D9
- รูปตัวเลือกข้อสอบชุด 65 ไม่ขึ้นบน dev เพราะไม่มีไฟล์ใน storage (ไม่ใช่บั๊กโค้ด)

### TODO
- [ ] merge PR นี้ · build (เจ้าของรันเอง) · deploy พร้อม #61
- [x] ~~ตรวจจอจริงด้วยบัญชีนักเรียน (user 2) ที่ 375px~~ ของ #61 — เสร็จแล้วตามด้านบน

---

## 🟡 2026-12-07 — merge PR #61 (นักเรียนเรียนง่ายขึ้น เฟส 0) เข้า `main` = `369e9fb3` · รอ deploy prod

### งานที่ทำในวันนี้ (Claude ตามที่เจ้าของสั่ง)
- **#61 squash-merge เข้า `main` = `369e9fb3`** (head ของ branch ตอน merge = `b79dfa3a` ซึ่งรวม #62/#63 แล้ว · tree ของ `main` ตรงกับ branch ทุกไฟล์)
- ใน #61 (สเปคอยู่ที่ `.agents/student-learning/specs/` · แผนเต็ม `.agents/plans/student-learning-ux.md`):
  - P0-a การ์ดข้อสอบแสดงสถานะชัดขึ้น + ป้ายสถานะไม่ทับชิปที่ 375px · P0-c คำอธิบายเวลา/วันที่
  - P0-b1/b2 รายการข้อ + แผ่นยืนยันก่อนส่ง (`QuizSubmitSheet.vue`) · getter `answeredQuestionsCount` ไม่นับข้อที่ยังไม่บันทึก
  - P0-d เอาป้าย "ฟรี" ออกจากการ์ดบทเรียน · P0-e แก้ `MyProgressDetails` · P0-f บอกจำนวนข้อท้ายบทตอนยังล็อก
  - P0-g ข้อสอบรายวิชานับว่าเสร็จเมื่อกดส่งแล้วเท่านั้น · P0-h หน้าแก้ไขข้อสอบไม่เลื่อนเวลา 7 ชม. · P0-i ล็อกข้อสอบจนถึงวันเปิด (แอดมินรายวิชาไม่โดนล็อก)
  - ลิงก์ชื่อรายวิชาไปที่ `/Learn/Courses/{id}` · แถบ sticky หน้าทำข้อสอบใช้ของจริงหลัง #62
- **ตรวจก่อน merge:** pint ผ่าน 11 ไฟล์ PHP · เทสต์ใหม่ 4 ไฟล์บน MySQL 17/17 · เทสต์ที่เกี่ยว (Quiz|Lesson|Question|CourseMember|Progress) บน MySQL 236 ผ่าน 0 fail 1 incomplete · vitest `ui/tests/questionAnswers.spec.ts` 4/4
- **ไม่มี migration · ไม่แตะ config/routes/composer/package**

### งานที่ค้างอยู่ (TODO ต่อ)
- [ ] `npm run build` บน `main` หลัง #61 (เจ้าของรันเอง) — งานส่วนใหญ่เป็นฝั่ง UI
- [ ] production deploy #61: `git pull` → `npm run build` ใน `ui/` → ถ้า prod cache ไว้ `php artisan optimize:clear && php artisan optimize` · ไม่ต้อง migrate/backup
- [ ] ตรวจจอจริงด้วยบัญชีนักเรียน (user 2) ที่ 375px: การ์ดข้อสอบ · ข้อสอบที่ยังไม่ถึงวันเปิด · แผ่นยืนยันส่ง · ผลการเรียนของฉัน
- [ ] เคาะ D1 D5–D8 ในแผน student-learning ก่อนเริ่มเฟส 1

### Branch / Git State
- Branch: `main` = `origin/main` หลัง push commit นี้
- branch `feat/student-learning-p0` (`b79dfa3a`) ยังเก็บไว้ทั้ง local และ remote ตามแบบ PR ก่อน ๆ

---

## 🟡 2026-11-28 — หน้าจัดการโรงเรียน เฟส 1 โค้ดครบ → PR #58 (รอ review/merge) · drift `students.*` → PR #59

แผน + หลักฐานทั้งหมด: [`.agents/plans/school-admin-improvement.md`](plans/school-admin-improvement.md) (ข้อ 6 ตารางงาน · ข้อ 9 Review Log)
สเปค: [`SA-2`](school-admin/specs/SA-2-admin-access-backend.spec.md) (backend) · [`SA-1`](school-admin/specs/SA-1-admin-nav-registry.spec.md) (frontend)

### งานที่ทำ
- **2026-11-23:** วิเคราะห์ทั้งพื้นที่ `/academies/{name}/admin` (ประตู · เมนู · แดชบอร์ด · การโหลด · มือถือ) → เจ้าของเคาะ D1–D9 ตามที่แนะนำ → สเปคเฟส 1 (`87ffc5e9`)
  - ต้นเรื่อง: ประตูเปลือก (`ui/pages/academies/[name]/admin.vue:313`) ปล่อยแค่เจ้าของ + บทบาทชื่อ `teacher` · 19 หน้าล็อก "เจ้าของเท่านั้น" · ร้านค้า backend ไม่มีด่านสิทธิ์
  - Codex เขียน SA-2a · Claude ตรวจ + รัน `migrate --path` บน dev (batch 141) แต่ยังไม่ได้ commit
- **2026-11-28:** Claude ตรวจซ้ำทั้งชุดแล้ว commit **`b883a881`** (6 ไฟล์ `+330 / −0`)
  - แคตตาล็อกได้ 2 กลุ่มใหม่ `admin` (`admin.access`) · `store` (`store.manage`) — ฝ่ายมอบสองคีย์นี้ไม่ได้
  - `SYSTEM_ROLES`: `admin.access` ให้ director/admin/teacher/registrar/staff/card_admin/finance_staff (ไม่ให้ owner/student/parent/guest)
  - migration `2026_11_23_000001_grant_admin_access_permission` — เติมให้บทบาท 7 ชื่อ **รวมบทบาทที่โรงเรียนก๊อปไป** · ข้ามแถว `*` · รันซ้ำไม่เปลี่ยน · `down()` ถอดเฉพาะคีย์นี้
  - `/my-role` รู้จัก super admin (`is_admin` true · `['*']` · `is_super_admin`) · `GET /academies/{name}` มีธง `canEnterAdmin` ระดับบนสุด (ไม่ใส่ใน `AcademyResource` กัน N+1)
  - ผลตรวจ: pint ผ่าน · sqlite 10/10 · MySQL **191/191** (27 ไฟล์ที่แตะ my-role/show/SYSTEM_ROLES/แคตตาล็อก + guard/แดชบอร์ด/รายงาน) · `roles-doctor` ไม่ฟ้องคีย์ใหม่

- **2026-11-28 (ต่อ):** ส่ง shard ต่อ — Claude ตรวจ diff + รันเกณฑ์เองทุกตัว
  - **SA-1a `030628e2`** (agy) registry + fixture + vitest 34/34 · ไฟล์ตรงสเปคทุกตัวอักษร
  - **SA-2b `223e3bda`** (agy) ร้านค้า `store.manage` 19 เส้น + tenant + เจ้าของออเดอร์/รีวิว · MySQL 18/18 · revert-check ตก 6/8
  - **SA-1b `70a9e924`** (Codex — agy หมดโควตา Claude อีกรอบ รีเซ็ตราว 5 ชม.) · grep 4 ข้อ = 0 · compile 4 SFC · vitest 34/34
    · จอจริง 375px บัญชีเจ้าของ: เมนู 35 · เมนูมือถือปิดเองหลังกด · ไม่มีเลื่อนแนวนอน · console ไม่มี error
  - **SA-1c `2547b8db`** (Codex) ถอดด่านเจ้าของ 19 หน้า · ลบแค่ guard + `isAdmin` ที่ไม่ใช้ · compile 19 · จอเจ้าของ: ผลการเรียน/ห้องเรียน/หลักสูตร/ร้านค้า โหลดปกติ
  - **SA-1d `d15c0fb9`** (Codex) หน้าบทบาทดึงแคตตาล็อกจริง 30 กลุ่ม · โมดัล 375px มี `admin.access`/`store.manage` · รายการเลื่อนในกล่อง (สเปคบอก `dark:` เดิม 78 แต่จริง 56 → ตอนนี้ 58)
  - ⇒ **โค้ดเฟส 1 ครบทุก shard แล้ว**
  - **รีวิวร้านค้า `732f1456`** (Codex · เจอระหว่าง SA-2b) `order_id` ต้องเป็นออเดอร์ของผู้รีวิว · ร้านนี้ · มีสินค้านี้ ไม่งั้น 422 · MySQL 13/13 · revert-check ตก 3/5
  - **push + PR:** [#58](https://github.com/UtaiSalem/nuxnan/pull/58) = branch นี้ทั้งหมด (Auto-fix เปิด · ไม่มี CI) · ไม่ merge เอง
  - งานแยก `students.*` drift (session ข้าง) → commit `f9f3a8e7` บน `fix/system-roles-students-keys` (จาก `main`) → [#59](https://github.com/UtaiSalem/nuxnan/pull/59)
    · เติม 5 บรรทัดใน `SYSTEM_ROLES` + เทสต์อ่าน `ADDED` ของ migration · ไม่ทับกับ #58 merge ลำดับไหนก็ได้ · `roles-doctor` จะ exit 0 เมื่อ merge ครบทั้งสอง

### งานที่ค้างอยู่ (TODO ต่อ)
- [ ] 🔴 **#58 ยังไม่ได้เปิดจอด้วยบัญชีที่ไม่ใช่เจ้าของ** — ล็อกอิน user 2 (`staff`) **ใน browser pane ของแอป Claude** (ไม่ใช่ Chrome): เมนูต้องเหลือ 9 · พิมพ์ `/admin/gradebook` ต้องเห็นหน้า "ไม่มีสิทธิ์เปิดหน้านี้" ในกรอบ
- [ ] `npm run build` บน `feat/school-admin-shell-phase1` (เจ้าของรันเอง) · แล้ว review + merge #58 และ #59
- [ ] production: deploy #58 + `migrate` (SA-2a) **ในรอบเดียวกัน** (`mysqldump` ก่อน) · #59 ไม่มี migration
- [ ] เฟสถัดไปของแผน: SA-3 admin context + แก้ `useAcademyRole` (Codex) → SA-4 เปลือกใหม่ mobile-first (ข้อ 6 ของแผน)
- [ ] 🔴 **ลำดับ deploy:** SA-2a ต้องขึ้น (พร้อม migrate) **ก่อนหรือพร้อม** SA-1 — ถ้าหน้าเว็บ SA-1 ขึ้นก่อน ครูจะเข้าแอดมินไม่ได้ · SA-2a ขึ้นเดี่ยว ๆ ได้ไม่มีผลเสีย (หน้าเว็บเดิมไม่อ่านธงใหม่ · super admin เข้าแอดมินได้ตรงกับ backend)
- [ ] **dev อีกเครื่อง:** หลัง pull รัน `php artisan migrate --path=database/migrations/2026_11_23_000001_grant_admin_access_permission.php` (ห้าม `migrate` เปล่า — ยังมี `2026_11_12_000001` คูปอง Pending)
- [ ] user 2 (บัญชีทดสอบฝั่งนักเรียน) ถือบทบาท `staff` ใน academy 1 → หลัง SA-1 จะเข้าแอดมินได้ 9 เมนู — ถ้าจะใช้ทดสอบมุมนักเรียนต้องหาบัญชีอื่น

### Context สำคัญ
- ประตูใหม่ (ทำใน SA-1) = `isAdmin || can('admin.access')` · บทบาท `admin` **ไม่เท่ากับ** `isAdmin` (D3 ข) · ตาราง `academy_admins` ว่างแต่คงไว้
- ร้านค้า: `store.manage` ไม่มอบให้บทบาทไหนอัตโนมัติ — เจ้าของ/super admin ผ่านเองทาง `userCan`
- agy: โควตาโมเดล Claude หมดอีกครั้ง 2026-11-28 กลางวัน (รีเซ็ตราว 5 ชม.) — ระหว่างนั้นใช้ Codex `codex exec -s workspace-write` (sandbox ของ Codex รัน grep/vitest ไม่ได้ ต้องรันเกณฑ์เอง)
- เช็คจอใน browser pane: อย่า reload หน้า — ใช้ router ของแอปนำทาง (reload เคยทำ session หลุด)

### Branch / Git State
- Branch: `feat/school-admin-shell-phase1` แตกจาก `main` ที่ `4352d37e` · push แล้ว = PR #58 (`732f1456` + commit worklog นี้)
- `fix/system-roles-students-keys` push แล้ว = PR #59 (อยู่ใน worktree ของ session ข้าง)
- Untracked: `.agents/plans/ai-course-generation.md` (มีอยู่ก่อน ไม่ได้แตะ)

---

## 🟡 2026-11-23 — merge #53 + ทดสอบจอจริง · ลบ Phaser หน้าเช็คชื่อ (#57 squash-merge เข้า main แล้ว · build ผ่าน)

### งานที่ทำในวันนี้ (Claude ตามที่เจ้าของสั่ง)
- **#53 squash-merge เข้า `main` = `e15ba1bc`** (ก่อน merge push worklog `7502532c` เข้า branch ของ #53) · ไม่มี migration
- **ทดสอบ #53 บนจอจริงบน `main` แล้ว** — รายละเอียดอยู่ใน entry 2026-11-18 ด้านล่าง:
  ฟีด ✅ (`user_pp` = หน้าเว็บ = DB ทุกการกระทำ) · แบบทดสอบล็อกแล้วปลดเอง ✅ · เช็คชื่อ ⚠️ (การแก้ของ #53 ไปแก้ Phaser ที่หน้าจริงไม่ใช้)
- **ลบโค้ด Phaser ฝั่งเช็คชื่อ** → PR #57 (branch `chore/remove-attendance-phaser` = `020e0f9a`) · เจ้าของสั่ง squash-merge เข้า `main` 2026-11-23 ก่อนรัน build
  - ลบ `ui/components/learn/course/attendances/AttendancePhaserScene.vue` · `.../attendances/phaser/attendancePhaserScene.ts` · `ui/composables/useAttendancePhaser.ts`
    และตัดส่วน Phaser ใน `AttendanceSimulatorShell.vue` (รวม −1,799 บรรทัด)
  - package `phaser` ยังต้องอยู่ — เกมพิมพ์ดีดใช้ (`ui/composables/usePhaserGame.ts`)
  - Codex ลบตามสเปค · Claude ตรวจ diff ทุกบรรทัด + compile SFC + จอจริงรายวิชา 16 ที่ 946/375px: ห้องเรียนขึ้นครบ console ไม่มี error

### งานที่ค้างอยู่ (TODO ต่อ)
- [x] `npm run build` บน `main` หลัง #57 — เจ้าของรันเองแล้ว **ผ่าน** (2026-11-23)
- [ ] ทดสอบเช็คชื่อจริงด้วยบัญชีนักเรียนตอนมีคาบเปิด ที่ 375px: ห้องเรียนต้องไม่เลื่อนหลังเช็คชื่อ + SweetAlert กลางจอ
- [ ] production deploy #53: ไม่มี migration แต่ถ้า prod cache config ไว้ต้อง `php artisan config:cache` ใหม่
  (`feed_costs` อ่านด้วย `(int) config(...)` ไม่มีค่า default → cache เก่า = ทุกอย่างบนฟีดเป็น 0 แต้ม)
- [ ] ค้างจาก #53: `/api/polls` ยังคิด 180 (รอเจ้าของเคาะว่าจะเป็น 480 ไหม) · ข้อความ 422 ของไลค์/ดิสไลค์มีคำอังกฤษปน

### Context สำคัญ
- **บัญชีทดสอบบน dev:** user 1 Utai Salem = super admin + บัญชีรับส่วนแบ่ง "ระบบ" ของแต้มฟีด (ข้ามด่านอ่านทุกบท · ยอดแต้มเปลี่ยนไม่ตรงราคา)
  · ฝั่งนักเรียนใช้ user 2 นายอุทัย สาเหล็ม (นักเรียนธรรมดาในรายวิชา 22–25) · เจ้าของล็อกอินเองใน browser pane
- รอบทดสอบใช้แต้ม user 2 บน dev ไป 600 และ user 2 อ่านบทที่ 67 ครบแล้ว → รายวิชา 22–25 ไม่เหลือบทที่ล็อกให้ user 2 ทดสอบ
- `lessons.status` เป็น `enum('0','1')` → query ด้วย `'1'` (เลข `1` คือ index ของ enum = `'0'` จะไม่เจออะไรเลย)
- หน้าเช็คชื่อแสดงด้วย `ClassroomSeatGrid.vue` (DOM) — ปัญหา layout ห้องเรียนให้เริ่มที่ไฟล์นี้

### Branch / Git State
- Branch: `main` = `origin/main` หลัง push commit นี้
- PR #57 squash-merge เข้า `main` แล้ว · branch `chore/remove-attendance-phaser` ยังเก็บไว้บน remote ตามแบบ PR ก่อน ๆ
- Uncommitted: `.agents/plans/ai-course-generation.md` (untracked มีอยู่ก่อน ไม่ได้แตะ)

---

## 🟡 2026-11-22 — บัตรนักเรียน: แก้ G5 "กดทำเสร็จแล้วไม่ได้บัตร" + ออกบัตรย้อนหลัง 67 ใบ (PR #56 · squash-merge เข้า `main` แล้ว 2026-11-22 = `c24d4cda`)

ต้นเรื่อง: ถามว่าทำไมการ์ดนักเรียนบางคน (เช่น `/student-card/4/7`) ขึ้นป้าย "ยังไม่มีบัตร"
ต่อจาก gap G5 ใน audit เมนู #16 (entry 2026-10-10 · `.agents/school-admin/16-student-cards.md` §5)

- **ป้าย "ยังไม่มีบัตร" แปลว่าไม่มีบัตรจริง ไม่ใช่บั๊กการแสดงผล:** ป้ายอ่าน `id` จาก `RoomStudentResource` = แถว `student_cards` ที่ active ของนักเรียน
  - ปีนี้มี 4 คน (students.id 2938–2941 · ม.3/7 ×2 · ม.4/7 ×2) ถูกนำเข้า 2026-07-07 20:16:50 หลังรอบสร้างบัตรรอบสุดท้าย (20:07:09) 10 นาที
  - sync แบบเก่าปิดอยู่ (`card_request_flow_enabled=1` → `syncCommit` ตอบ 410) จึงได้บัตรผ่านคำร้องได้ทางเดียว
- **G5 เป็นบั๊กจริง:** ปุ่ม "ทำเสร็จ/ส่งมอบแล้ว" บนหน้าไม่ล็อกอิน `/student-card/admin/students/{ชั้น}/{ห้อง}` เรียก `progressPublic()` ซึ่งเปลี่ยนแค่สถานะ ไม่สร้างบัตร
  - คำร้องทุกรายการในฐานมาจากหน้านี้ → คำร้อง completed 67 รายการ (ทำบัตรแทนทั้งหมด) มี `result_card_id` ว่าง และบัตรเดิมยังใช้วันออก/วันหมดอายุชุดเก่า
- **แก้โค้ด (`622bd2f2`):** ย้ายการออกบัตรไปไว้ใน `issueCard()` ของ `StudentCardRequestService` ให้ `complete()` และ `progressPublic()` ใช้ร่วมกัน
  - ปิดบัตรเก่าก่อนสร้างใบใหม่เสมอ (unique `uq_student_card_active` = active ได้ใบเดียวต่อคนต่อโรงเรียน)
  - กดเสร็จจากหน้าไม่ล็อกอิน → `processed_by` เป็น NULL · `PublicCardRequestTest` +6
- **ซ่อมข้อมูล (`b4a6c189`):** migration `2026_11_22_000000_backfill_cards_for_completed_card_requests`
  - ออกบัตรให้คำร้อง completed ที่ไม่มีบัตร ตามลำดับเวลา (วันออก = `completed_at` · หมดอายุอีก 3 ปี)
  - ข้ามแล้วรายงานเมื่อ: ไม่พบนักเรียน / มีบัตรที่ใหม่กว่า / ไม่มีบัตรและไม่ได้เรียนแล้ว / ค่ายาวเกินคอลัมน์ (อ่านขนาดจาก `information_schema`)
  - สำรองไว้ใน `classroom_repair_backups` batch `2026_11_22_000000` (3 แถวต่อคำร้อง) · `down()` คืนค่าได้ตรงทุกแถว · เทสต์ `BackfillCompletedCardRequestsMigrationTest` 10 เคส
  - ไม่ใช้ตาราง `bk_*` เพราะ `test:db:rebuild` ข้ามตาราง `bk_` → เทสต์ MySQL จะต้องสร้างตารางกลาง transaction แล้ว MySQL commit ข้อมูลเทสต์ค้าง
- **ผู้ทำ:** Codex `codex exec` ทั้ง 2 ชุด (agy หมดโควตาถึงราว 11-27) · Claude ตรวจ diff เอง: migration ตรงสเปคทุกไบต์ · Codex ไม่ได้รัน migrate
- **ตรวจแล้ว:**
  - MySQL: `PublicCardRequestTest` 19 ผ่าน · migration 10 ผ่าน (รวมเคสค่ายาวเกินคอลัมน์) · ชุดบัตร+ห้องเรียน 141 ผ่าน · SQLite 140 ผ่าน + 1 ข้าม
  - revert-check: โค้ดเดิมทำเทสต์ G5 fail 3 ใน 6 (อีก 3 คุมพฤติกรรมที่ต้องไม่เปลี่ยน)
  - dry-run บนข้อมูล dev แล้ว rollback: ออก 67 ข้าม 0 · รันซ้ำไม่เปลี่ยนอะไร · `down()` ได้ checksum ตรงเดิม (รวม `updated_at`)
  - **รันบน dev แล้ว** (`migrate --path`, batch 140): ออกบัตร 67 ใบ · ไม่เหลือคำร้องเสร็จที่ไม่มีบัตร · migration คูปอง `2026_11_12_000001` ยัง Pending ไม่ได้แตะ
- **TODO:**
  - [x] merge PR #56 แล้ว → หัว worklog conflict กับ PR #55 ตามคาด แก้ด้วยการ merge `main` เข้า branch ของ #55 (เก็บไว้ทั้งสอง entry · ไม่ rebase ไม่ force push)
  - [ ] production: deploy โค้ดพร้อม `php artisan migrate` ในรอบเดียวกัน (`mysqldump` ก่อน)
  - [ ] **dev อีกเครื่อง:** หลัง pull ให้รัน `php artisan migrate --path=database/migrations/2026_11_22_000000_backfill_cards_for_completed_card_requests.php` (ห้าม `migrate` เปล่า เพราะมี Pending อื่น)
  - [ ] คำร้อง #190 (pending) ส่งหลังคำร้อง #30 ของนักเรียนคนเดียวกันถูกกดเสร็จ 74 วินาที — น่าจะส่งซ้ำเพราะ G5 ให้แอดมินพิจารณายกเลิก
  - [ ] นักเรียน 4 คนข้างบน: ส่งคำร้องตามขั้นตอนปกติ (หลัง deploy กดเสร็จแล้วได้บัตร)
  - [ ] งานแยก: นักเรียนที่ยังไม่มีบัตรอัปโหลดรูปไม่ได้ — route รูปทุกเส้นใช้รหัสบัตร (`ui/components/student-card/StudentCardItem.vue:30-32`) ทั้งที่รูปเก็บในแถว `students`
  - [ ] G3 ยังเปิด: route สาธารณะไม่มี auth และหลังแก้ G5 การกดเสร็จที่นั่นจะเขียนตารางบัตรด้วย
- **Git:** 2 commit โค้ด + commit worklog → PR #56 squash-merge เป็น `c24d4cda` บน `main` (repo ไม่มี CI check)
  branch `fix/student-card-public-complete` ยังเก็บไว้บน remote ตามแบบ #54 · `.agents/plans/ai-course-generation.md` ยัง untracked ไม่ได้แตะ

---

## 🟡 2026-11-21 — หน้าโปรไฟล์เฟส 1: ระบบเพื่อน/สิทธิ์/ตัวระบุผู้ใช้ให้ถูก (branch `fix/profile-phase1-friendship` = PR #55 · รอ review)

รายละเอียด + หลักฐาน: ข้อ 11 ของ [`.agents/plans/profile-redesign.md`](plans/profile-redesign.md) · เฟส 0 = PR #54 (squash-merge เข้า `main` แล้ว 2026-11-21 = `1a9e3f3b`)

- **ความเป็นเพื่อน:** อ่านจาก `friendships` ผ่าน `ProfileAccess` ที่เดียว ไม่มีโค้ดอ่านตาราง `friends` ที่ว่างแล้ว
  ข้อมูลจริง 50 คู่ได้สถานะ `friends` ครบ (เดิม `none` ทุกคู่) · จำนวนเพื่อนจริง (เดิม 0 ทุกคน)
- **หาเจ้าของโปรไฟล์:** ใช้ `ProfileUserResolver` = id / personal_code / reference_code / username ไม่จับคู่ด้วยชื่อแสดงแล้ว
- **ยอดเข้าชม:** นับวันละครั้งต่อผู้ชม และเจ้าของเห็นคนเดียว (= ทางเลือกที่แนะนำของ D6)
- **แก้ 500:** โปรไฟล์ของ 4 คนที่บันทึกลิงก์โซเชียล (`json_decode` ซ้ำ array) · `VideoController` (`friends()` ไม่มี `users.id`)
- **คำขอเป็นเพื่อน:** ส่งหาตัวเอง 422 · ผู้รับปิดรับ 403 · ซ้ำ 409 · response ไม่มีข้อมูลส่วนตัวของผู้รับ
- **รายชื่อเพื่อน:** ทำตาม privacy · แบ่งหน้าละ 20 · ไม่มีสถานะออนไลน์ปลอม · ไม่ส่งชื่อจริง · นับเพื่อนร่วมไม่ N+1 · suggestions ไม่ส่งอีเมล
- **หน้าเว็บ:** แท็บเพื่อนเลิกใช้ mock, ตัวกรองออนไลน์, dropdown DaisyUI (ไม่ได้ติดตั้ง), ปุ่มแชตไป `/messages` (ไม่มี) และลิงก์ `/members` (coming soon)
  · ปุ่มเพิ่มเพื่อนซ่อนเมื่อเจ้าของปิดรับ · ช่องเข้าชมเห็นเฉพาะเจ้าของ · PeopleMayKnow เลิกแสดงอีเมล
- **ผู้ทำ:** agy ทำ A/D และแก้ไฟล์ของ B ครบ แล้วโควตาหมด (**429 รีเซ็ตราว 2026-11-27**)
  Claude รัน pint/เทสต์ของ B ต่อเอง + แก้การนับเพื่อนให้นับเป็นจำนวนคน
  เพราะ **DB มี 21 คู่ที่ accepted ซ้ำ 2 แถว** ทำให้จำนวนเพื่อนของ 41 คนเกินจริง
- **ตรวจแล้ว:**
  - MySQL: เทสต์โปรไฟล์ทั้งหมด 52 ผ่าน
  - revert-check: โค้ดเดิม fail 21/23 · เคสแถวซ้ำ fail 2/2 เมื่อใช้วิธีนับเดิม
  - pint ผ่าน · SFC compile ผ่าน · probe ข้อมูลจริงผ่าน
- **ชุดกันถอยหลัง MySQL** (Post/Feed/Activity/Comment/Donat/Marketplace/Profile/Friend/Welcome/Newsfeed/Poll/Share/Suggester/Referral/Academy/Course/Lesson/Support/Photo/Video/Settings):
  **1,285 ผ่าน** · 4 fail = ชุดเดิมที่ fail บน main อยู่แล้ว (ยืนยันตอนเฟส 0) ไม่มีอะไรพังเพิ่ม
- **TODO:**
  - [ ] 🔴 เปิดจอจริง 375px: แท็บเพื่อน · ปุ่มเพิ่มเพื่อน · ยอดเข้าชมของคนอื่นต้องไม่แสดง
  - [ ] ลบแถวซ้ำใน `friendships` 21 คู่ (ต้องเป็น migration — รอเคาะ)
  - [x] #54 squash-merge แล้ว → rebase เฉพาะ 4 commit ของเฟส 1 ลง `main` (`git rebase --onto main fdcf7726`) แล้วเปิด PR #55
  - [ ] D1–D9 ยังรอเคาะ
- **Git:** 4 commit (profile access · friends API · UI · docs) + commit อัปเดตสถานะเอกสาร = PR #55 (Auto-fix เปิด)
  rebase ลง `main` หลัง #54 merge แล้ว tree เหมือนเดิมทุกไบต์ · เทสต์โปรไฟล์ MySQL 52 ผ่านซ้ำหลัง rebase
  `.agents/plans/ai-course-generation.md` มีอยู่ก่อนแล้ว ไม่ได้แตะ (ยัง untracked)

---

## 🟡 2026-11-20 — หน้าโปรไฟล์: วิเคราะห์ + แผน + เฟส 0 ปิดข้อมูลส่วนตัวรั่ว (branch `fix/profile-privacy-phase0` = PR #54 · squash-merge แล้ว 2026-11-21)

แผนเต็ม + หลักฐานทั้งหมด: [`.agents/plans/profile-redesign.md`](plans/profile-redesign.md) (ผลเฟส 0 อยู่ข้อ 10)

**วิเคราะห์ (ยิง API จริงบน DB dev แล้ว rollback):**
- `/profile/{id}` 14 แท็บ ใช้ได้จริง 4 แท็บ
- ระบบเพื่อนอ่านตาราง `friends` ที่ว่างเปล่า (ของจริงอยู่ใน `friendships`) → จำนวนเพื่อนเป็น 0 และสถานะเพื่อนผิดทุกคน
- ปุ่มส่งข้อความไปหน้า `/chat` ที่ไม่มีอยู่จริง

**เฟส 0 (4 shard):**
- **A1/A2/B ใช้ agy · A3 ใช้ Codex** เพราะ agy หมดโควตา 429 (รีเซ็ตประมาณ 23:50)
- `UserResource` ส่ง email/เบอร์/wallet/personal_code ของคนอื่นออกไปจาก endpoint **สาธารณะ** 4 จุด:
  `/api/welcome` (ไล่ `?page=` ได้ทุกคน), `/api/register/{ref}`, `/api/suggester/check`, `/api/courses/marketplace`
  และจาก timeline/ฟีด/คอมเมนต์ → แก้ด้วย `PublicUserResource` ใหม่
- โปรไฟล์ของคนอื่นไม่ส่ง แต้ม/wallet/last_login/ความครบโปรไฟล์ แล้ว · ชื่อจริง/เพศ/เว็บ/โซเชียล ส่งตาม privacy_settings
- `/api/posts` และ `/api/posts/{id}` ทำตาม privacy ของโพสต์แล้ว (ใช้ตาราง `friendships`)
- หน้าเว็บ: การ์ดแต้ม-เงินแสดงเฉพาะบนโปรไฟล์ตัวเอง

**ตรวจแล้ว:**
- MySQL: เทสต์ใหม่ 22 + เทสต์เดิมที่เกี่ยวข้อง 23 ผ่าน
- revert-check: ใช้โค้ดเดิม เทสต์ใหม่ fail 17 เคส
- pint ผ่าน · SFC compile ผ่าน
- probe ข้อมูลจริง: route สาธารณะ 22 ตัว ไม่มีข้อมูลส่วนตัวหลุด
- ชุดกันถอยหลัง MySQL (`--filter` Post|Feed|Activity|Comment|Donat|Marketplace|Profile|Friend|Welcome|Newsfeed|Poll|Share|Suggester|Referral|Academy|Course|Lesson|Support):
  **1,244 ผ่าน** · 4 fail · 3 incomplete · 9 skipped
- 4 เคสที่ fail ก็ fail บนโค้ดเดิมด้วย (ยืนยันโดย stash งานทั้งหมดแล้วรันซ้ำ) จึง**ไม่ใช่ผลจากงานนี้**:
  `AcademySettingsAuditLogTest::removed_academy_audit_logs_index_route_is_gone` ·
  `StaffDepartmentValidationTest::store_staff_requires_first_and_last_name` ·
  `StudentLifecycleControllerTest::graduate_as_homeroom_teacher_is_allowed` ·
  `ClassScheduleTodayTest::today_uses_title_when_there_is_no_course` (ขึ้นกับวันที่)

**TODO:**
- [ ] 🔴 เปิดจอจริง 375px: โปรไฟล์คนอื่นต้องไม่มีการ์ดแต้ม-เงิน · โปรไฟล์ตัวเองยังมี · หน้าแรกการ์ดผู้บริจาค/ผู้รับยังแสดงชื่อ-รหัส-แต้ม · marketplace ยังเห็นชื่อ-รูปเจ้าของ
- [x] #54 เข้า `main` ก่อน → #53 ชนที่ `PostController` (บรรทัด `use`) → แก้แล้วด้วย merge commit `0685a544` (2026-11-21)
- [ ] 🔴 **D9 รอเคาะ:** เปลี่ยนค่าเริ่มต้นของ `UserResource` ทั้งระบบ (ข้อ 10.3 ของแผน)
  ผู้ใช้ที่ล็อกอินยังเห็นอีเมล/เบอร์/wallet ของเจ้าของคอร์ส สมาชิกรายวิชา คนคอมเมนต์บทเรียน โพสต์โรงเรียน
  และ `PeopleMayKnowWidget` แสดงอีเมลคนแปลกหน้าบนจอ
- [ ] D1–D8 ของแผนยังรอเคาะ (ก่อนเฟส 2) · เฟส 1 (ระบบเพื่อน/resolver/visits) เริ่มได้โดยไม่ต้องเคาะ
- [ ] เจอข้างทาง: `GET /api/supports/donates/create` (สาธารณะ) ตอบ 500 เพราะไม่มีเมธอด `DonateController::create()`

### Branch / Git State
- Branch: `fix/profile-privacy-phase0` (จาก `origin/main` b4533e7b) · commit 5 ชุด + push แล้ว (upstream `origin/fix/profile-privacy-phase0`) = PR #54 → Claude squash-merge ตามที่เจ้าของสั่ง 2026-11-21 = `1a9e3f3b`
- `.agents/plans/ai-course-generation.md` มีอยู่ก่อนแล้ว ไม่ได้แตะ (ยัง untracked)

---

## 🟡 2026-11-18 — แต้มฟีด 480 · แผงเช็คชื่อเลื่อนซ้าย · แบบทดสอบต้องอ่านบทเรียนก่อน (PR #53 merge เข้า main 2026-11-23 = `e15ba1bc` · ทดสอบจอจริงแล้ว: ฟีด ✅ แบบทดสอบ ✅ เช็คชื่อ ⚠️)

PR: https://github.com/UtaiSalem/nuxnan/pull/53 · branch `feat/feed-costs-attendance-quiz-gate` · 3 commit แยกเรื่อง

### 1. แต้มบนหน้าฟีด (`3be87ee6`) — อัตราที่เจ้าของเคาะ
- โพสต์ 480 (+ แต้มรางวัลโพลเหมือนเดิม) · คอมเมนต์ 240 (เดิมฟรี) · ตอบกลับ 300 · ไลค์/ยกเลิก 120/60 · ดิสไลค์/ยกเลิก 120/60
- ส่วนแบ่ง (Claude เสนอ เจ้าของยังไม่ได้เคาะแยก): ไลค์ → เจ้าของโพสต์ 60 + ระบบ 60 · ดิสไลค์ → เจ้าของโดนหัก 60 เฉพาะถ้ามีพอ ·
  คอมเมนต์ → เจ้าของโพสต์ 120 · ตอบกลับ → เจ้าของคอมเมนต์ 150 · ตัวเองคอมเมนต์/ตอบตัวเอง ส่วนแบ่งเข้าระบบ (User id 1)
- ค่าอยู่ที่ `api/nuxnanravel/config/economy.php` `feed_costs` และ `ui/constants/feedCosts.ts` — **แก้ต้องแก้ทั้งสองไฟล์**
- `app/Services/FeedPointsService.php` ใหม่: lock แถวผู้จ่าย + `PointsService::spend/earn` ลง ledger (เดิมเป็น `decrement('pp')` ตรง ๆ ติดลบได้)
- แต้มไม่พอ → 422 `INSUFFICIENT_PP` (เดิมคืน 200) · response มี `user_pp` ให้หน้าเว็บ `authStore.setPoints`
- ใช้กับฟีดสาธารณะ (`/api/posts…`, รูปในโพสต์, คอมเมนต์โพล) เท่านั้น — โพสต์รายวิชา/สถานศึกษายัง 180 · ไลค์คอมเมนต์ · แชร์ ยังอัตราเดิม

### 2. แผงห้องเรียนเลื่อนซ้ายหลังเช็คชื่อ (`aa958fb9`) — `/Learn/Courses/{id}/attendances`
- ต้นเหตุ (วิเคราะห์จากโค้ด ยังไม่ได้เห็นจอจริง): Phaser `Scale.NONE` + `CENTER_BOTH` ให้ margin ซ้ายติดลบเมื่อ canvas กว้างกว่ากล่อง ·
  หลังเช็คชื่อ scrollbar โผล่ กล่องแคบลง ~15px แต่ ResizeObserver ใน `AttendancePhaserScene.vue` ข้ามการเปลี่ยน < 24px
- แก้: หดแล้ว resize ทันที (hysteresis เหลือแค่ตอนขยาย) + `:deep(canvas){max-width:100%}` ·
  toast เช็คชื่อ → SweetAlert กลางจอ `heightAuto:false, scrollbarPadding:false` (เจ้าของขอ) · CSS มือถือ `.swal2-popup:not(.swal2-toast)`
- toast ไม่ใช่ต้นเหตุจริง (SweetAlert toast ไม่แตะ layout) แค่เกิดพร้อมกัน
- ⚠️ **2026-11-23 ตรวจจอจริงแล้วพบ: หน้าจริงไม่ได้ใช้ Phaser** — `AttendanceSimulatorShell.vue` ตั้ง `phaserFailed = ref(true)` ตั้งแต่ `2744ab1d` (2026-06-17)
  และไม่มีโค้ดไหนเปิดกลับ · ที่แสดงจริงคือ `ClassroomSeatGrid.vue` (DOM) ซึ่งแก้อาการเลื่อนซ้ายไปแล้วใน `73f9ecdf` (2026-08-08) ·
  การแก้ ResizeObserver ใน `AttendancePhaserScene.vue` จึงไม่มีผลกับจอ — ส่วนที่มีผลจริงของข้อนี้คือ SweetAlert กลางจอ + CSS มือถือ

### 3. แบบทดสอบบทเรียนต้องอ่านก่อน (`fab5761c`)
- `Lesson::canAccessQuizBy()` บังคับ**เสมอ**: ผ่านถ้าเป็น admin / เรียนจบแล้ว / ผ่านด่านเดียวกับปุ่ม "อ่านแล้ว" (`canBeMarkedCompletedBy`)
  · flag `require_completion_before_exercises` เหลือคุมแค่ assignment
- ก่อนอ่านครบ: `LessonResource` ส่ง `questions: []` + `can_take_quiz: false` · GET questions 403 · answer/reveal 422 — code `LESSON_READ_REQUIRED`
- **บทเรียนไม่มีหัวข้อย่อย + `min_read` 0 → บังคับอ่าน 60 วินาที** (`Lesson::QUIZ_FALLBACK_READ_SECONDS`) มีผลกับปุ่ม "อ่านแล้ว" ด้วย
- หน้าเว็บ `LessonInteractionTabs.vue`: `quizLocked` + กล่องความคืบหน้าการอ่าน · ปลดล็อกแล้วดึงคำถามเอง

### ตรวจแล้ว
- `FeedPointCostsTest` 22 ผ่าน · เทสต์บทเรียน 7 ไฟล์ 70 ผ่าน (เทสต์เดิมแก้แค่ setup ให้อ่าน 60 วิ · `LessonReadTimeGateTest` แก้ assertion 1 ข้อตามกฎใหม่)
- pint ผ่าน · SFC ที่แก้คอมไพล์ผ่าน
- 10 เทสต์ที่ fail (`QuestionBulkSettingsTest` 1 + Wallet transfer/conversion) fail เท่ากันบน main — ไม่เกี่ยว
- **ยังไม่ได้รันบน MySQL** (`-c phpunit.mysql.xml`) — ไม่มี migration ในรอบนี้
- **2026-11-22 (Claude ตามที่เจ้าของสั่ง):** บน MySQL มีเทสต์เดิม 3 เคสที่ read gate ทำให้ fail:
  `QuestionAccessHardeningTest` ×2 (คาด 200/404 ได้ 403) · `QuestionBulkSettingsTest` ×1 (คาด 200 ได้ 422)
  - ทั้ง 3 เคสผ่านบน main · fail บน branch นี้ทั้งก่อนและหลัง merge `main`
  - แก้: Codex เพิ่มแถว `LessonProgress` ใน setup ของสองไฟล์ (`8f740fae` · ไม่แตะโค้ดจริง · assertion เดิมทุกข้อ)
  - merge `main` ล่าสุด (#54 #55 #56) เข้า branch แล้ว · ชุดใหญ่ MySQL (Post/Feed/Comment/Reaction/Poll/Activity/Profile/Friend/Lesson/Question/Quiz/…) **535 ผ่าน 0 fail**

### งานที่ค้างอยู่ (TODO ต่อ)
- [x] **ทดสอบบนจอจริงบน `main` (`e15ba1bc`) 2026-11-23** — Claude ใน browser pane · เจ้าของล็อกอินเอง:
  - **ฟีด ✅** โพสต์สาธารณะ 83 (เปิดจากหน้าโปรไฟล์ 1026 เพราะฟีดหน้าแรกตอนนี้มีแต่โพสต์รายวิชาที่ยังใช้ราคาเดิม) ด้วย user 2:
    ไลค์ −120 · ยกเลิก −60 · ดิสไลค์ −120 (เจ้าของโพสต์โดนปรับ 60) · ยกเลิก −60 (ค่าปรับไม่คืน) · คอมเมนต์ −240 (เจ้าของ +120) →
    `user_pp` = store = DB ทุกครั้ง · หัวเว็บ 198K → 197.4K · user 1 (super admin = บัญชีระบบ) ยอดก็ตรง ·
    ลบคอมเมนต์ทดสอบแล้ว (การลบคอมเมนต์ไม่คืนแต้มและไม่ดึงส่วนแบ่งกลับ)
  - **แบบทดสอบ ✅** user 2 บทที่ 67 (7 หัวข้อ): ก่อนอ่านมีป้ายล็อก + `questions: []` + GET questions 403 `LESSON_READ_REQUIRED` ·
    1/7…6/7 ยังล็อก · ครบ 7/7 ป้ายหายเองไม่ต้องรีโหลด + ดึง questions ได้ 200 (20 ข้อ ไม่มีเฉลยหลุด) · violation 0
  - **เช็คชื่อ ⚠️** ดูด้วยมุมมองแอดมิน เพราะไม่มีคาบเปิด (ล่าสุด 2026-11-12): grid กึ่งกลางทุกขนาด 1280 / 1265 / 1280×2600 / 375 ·
    ไม่มี scroll แนวนอน — แต่การแก้ Phaser ไม่ได้ถูกทดสอบเพราะหน้าจริงไม่ใช้ (ดูข้อ 2)
  - บัญชีทดสอบ: user 1 ใช้ทดสอบด่านแบบทดสอบไม่ได้ (super admin ข้ามด่าน) · ฝั่งนักเรียนใช้ user 2 (นักเรียนธรรมดาในรายวิชา 22–25)
- [ ] 🔴 ทดสอบเช็คชื่อจริงด้วยบัญชีนักเรียนตอนมีคาบเปิด: ห้องเรียนต้องไม่เลื่อนหลังเช็คชื่อ + SweetAlert กลางจอที่ 375px
- [x] เคาะแล้ว 2026-11-23: เจ้าของสั่งลบโค้ด Phaser ที่ไม่ได้ใช้ → branch `chore/remove-attendance-phaser` (Codex ลบ · Claude ตรวจ diff + จอจริง)
  - ลบ `AttendancePhaserScene.vue` · `attendances/phaser/attendancePhaserScene.ts` · `composables/useAttendancePhaser.ts` (รวม −1,763 บรรทัด)
  - `AttendanceSimulatorShell.vue` เหลือ `ClassroomSeatGrid` ตัวเดียว (−30 บรรทัด) · แก้คอมเมนต์ที่อ้าง Phaser ใน `ClassroomSeatGrid.vue` / `useClassroomLayout.ts`
  - package `phaser` **ยังต้องอยู่** — เกมพิมพ์ดีดใช้ (`usePhaserGame.ts`, FallingWords, MonsterBattle)
  - ตรวจ: compile SFC ผ่าน · grep ไม่เหลือการอ้างอิง · จอจริงรายวิชา 16 ที่ 946px และ 375px ห้องเรียนขึ้นครบ 4 ที่นั่ง กึ่งกลาง ไม่มี scroll แนวนอน · console ไม่มี error
- [ ] `/api/polls` (`ui/components/play/poll/CreatePollModal.vue` ผ่าน `usePolls`) ยังคิด 180 — ถามเจ้าของว่าจะให้เป็น 480 ด้วยไหม
- [ ] ข้อความ 422 ของไลค์/ดิสไลค์มีคำอังกฤษปน (`"...ในการ like"`) — `PostReactionController.php` / `PostImageReactionController.php` ปรับเป็นไทยได้
- [ ] agy โควต้าหมด (429, รีเซ็ตราว 2026-11-20) — รอบนี้ใช้ Codex `codex exec` ตรงแทน; Codex เขียน 180 เป็น `1.8e2` หลบ grep → ตรวจ diff เสมอ

### Branch / Git State
- PR branch `feat/feed-costs-attendance-quiz-gate` → PR #53 · Claude squash-merge เข้า `main` ตามที่เจ้าของสั่ง 2026-11-23 = `e15ba1bc` · ไม่มี migration · branch ยังไม่ลบ
- 2026-11-22: + `8f740fae` (แก้เทสต์ read gate) + merge `main` ล่าสุด + commit worklog นี้ · ไม่มี force push
- `main`: commit นี้คือ worklog เท่านั้น
- Uncommitted: `.agents/plans/ai-course-generation.md` (มีอยู่ก่อน ไม่ได้แตะ)

---

## 🟢 2026-11-15 — นโยบายบทเรียน/แบบทดสอบใหม่ + ปิดช่องโหว่คำถาม/เฉลย + ปุ่มตั้งค่าทั้งชุด (merge แล้ว PR #51 · `718ceb73`)

### นโยบายที่เจ้าของเคาะ (ดู memory `project_lesson_access_policy`)
1. **บทเรียนอ่านฟรีทุกคน** — ปิดระบบบทเรียนเสียเงินถาวร: `LessonAccessService::getAccessStatus` / `Lesson::isAccessibleByUser` /
   `CourseLessonController@unlock` คืนฟรีเสมอ, store/update บังคับ `access_type=free` fee 0, `LessonForm.vue` ไม่มีตัวเลือกตั้งราคาแล้ว
   (โค้ด `unlockWithPoints/Money` ยังอยู่แต่ไม่มีทางเรียก) · `LessonController@show` เลิกหัก `point_tuition_fee` ทุกครั้งที่เปิดดู
   (route นี้จริง ๆ เรียกไม่ถึง — หน้าเว็บใช้ `CourseLessonController@show`)
2. **ตอบคำถาม/ทำแบบทดสอบเฉพาะสมาชิก** — `Course::canAnswerQuestions()` = admin หรือ `course_members.course_member_status=1`
   ใช้ใน LessonAnswerQuestionController, UserAnswerQuestionController (store/update), CourseQuizResultController@store → 403 `NOT_COURSE_MEMBER`
   · คนนอกได้ `lesson.questions: []` + `can_answer_questions: false` และหน้า LessonQuizSection โชว์กล่อง "แบบทดสอบสำหรับสมาชิกรายวิชา"
3. **ตอบครั้งแรกฟรี · แก้คำตอบ = จ่าย `questions.pp_fine` ทุกครั้ง** (บทเรียน + แบบทดสอบ) ผ่าน `PointsService::spend` + lockForUpdate
   (source `lesson_answer_edit` / `quiz_answer_edit`) · ส่งตัวเลือกเดิมซ้ำไม่เสียแต้ม · ครูตั้ง pp_fine ในฟอร์มคำถามบทเรียนได้แล้ว
4. **ดูเฉลย (คำถามบทเรียนเท่านั้น) = จ่าย pp_fine ทุกครั้งที่เปิด** — `POST /api/lessons/{l}/questions/{q}/reveal` ต้องตอบก่อน 1 ครั้ง
   (`ANSWER_FIRST`) · **ไม่มีตาราง ไม่จำผล** (เจ้าของสั่งห้ามเพิ่มตาราง) · คืนแค่ `correct_option_text` + คำอธิบาย ไม่ส่ง option id
   → **ห้ามไฮไลต์ตัวเลือก** ผู้เรียนต้องเลือกเอง · ดูแล้วยังแก้คำตอบได้และได้คะแนนปกติ · มีโมดัลเตือนการหักแต้มทุกครั้ง · ปุ่ม "ตรวจคำตอบ" → "ส่งคำตอบ"

### ปุ่ม "ตั้งค่าทั้งชุด" (ครู)
- `PATCH /api/lessons/{lesson}/questions/bulk-settings` และ `PATCH /api/courses/{course}/quizzes/{quiz}/questions/bulk-settings`
  (`QuestionBulkSettingsController`) ตั้ง `points` และ/หรือ `pp_fine` ทุกข้อ · route ต้องอยู่**ก่อน** resource ไม่งั้น "bulk-settings" ถูกจับเป็น `{question}`
- เปลี่ยนคะแนนแล้ว re-score คำตอบเดิม + `syncQuestionCounters` + `syncAllCourseMembers` · **ไม่ตัดสินผ่าน/ไม่ผ่านให้ attempt ที่ยังไม่ `completed_at`**
  (ปุ่ม "คำนวณคะแนนใหม่" เดิม `CourseQuizController@recalculateResults` ตั้ง status 3/4 ให้ทุก result รวมคนที่ยังสอบไม่เสร็จ — บั๊กเดิม ยังไม่แก้)
- UI: `components/learn/course/questions/QuestionBulkSettingsModal.vue` ใน LessonQuizSection + หน้า `quizzes/[quizId]/edit.vue`

### ช่องโหว่ที่ปิดในรอบนี้
- `GET /api/questions/{q}/answers` คืนเฉลยให้ทุกคน → เจ้าของคำถาม/course admin
- `LessonQuestionController` store/update/destroy และ **`CourseQuizQuestionController` store/update/destroy ไม่เช็คสิทธิ์เลย** → course manager + เช็คคำถามอยู่ในบทเรียน/แบบทดสอบนั้น
- `QuestionResource`/`QuestionOptionResource` ส่ง `explanation` ให้นักเรียน → เฉพาะเจ้าของคำถาม
- ส่งคำตอบแบบทดสอบรับ `course_id` จาก client + ไม่เช็คคำถามอยู่ใน quiz → ใช้ของ quiz + 404 `QUESTION_NOT_IN_QUIZ`

### ตรวจแล้ว
- เทสต์ใหม่: `LessonAccessPolicyTest` · `QuestionAccessHardeningTest` · `QuestionAnswerKeyAccessTest` · `QuestionBulkSettingsTest`
- MySQL (`-c phpunit.mysql.xml`) 85 passed · sqlite `--filter="Lesson|Question|Quiz|Course"` 464 passed
  (1 fail = `ClassScheduleTodayTest` ขึ้นกับวันที่ fail บนโค้ดเดิมด้วย) · Wallet transfer/conversion 12 เคส fail อยู่ก่อนแล้ว ไม่เกี่ยว
- Vue SFC compile ผ่าน · pint ผ่าน

### งานที่ค้างอยู่ (TODO ต่อ)
- [ ] 🔴 **ยังไม่ได้เปิดหน้าจอจริงเลย** (browser pane ไม่ได้ล็อกอิน) — ตรวจที่ 375px → 768 → 1280:
  `ui/components/learn/course/lesson/LessonQuizSection.vue` (ปุ่มดูเฉลย/ส่งคำตอบ, กล่องเฉลยสีฟ้า, โมดัลหักแต้ม, กล่องคนนอกรายวิชา),
  ปุ่ม "ตั้งค่าทั้งชุด" ทั้งแท็บแบบทดสอบของบทเรียน และ `ui/pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue`
- [ ] คนที่**ไม่ล็อกอิน**ยังอ่านบทเรียนไม่ได้ (route `/courses/{c}/lessons/{l}` อยู่ใต้ `auth:api`) — ถ้า "ทุกคน" รวม guest ต้องแยก route อ่านแบบ public
- [ ] ฟอร์มคำถามบทเรียน (`QuestionFormModal.vue`) ไม่มีช่อง `explanation` — ครูยังเขียนคำอธิบายเฉลยไม่ได้ (update คงค่าเดิมแล้ว ไม่ล้างทิ้ง)
- [ ] `CourseQuizController@recalculateResults` ปิด attempt ที่ยังทำอยู่ (ดูด้านบน)
- [ ] แผนเกมแบบทดสอบบทเรียน `.agents/plans/quiz-rush-game.md` = **พักไว้** ห้ามเริ่มจนกว่าเจ้าของสั่ง

### Branch / Git State
- Branch: `main` (PR #51 squash-merge แล้ว · branch `feat/lesson-quiz-access-policy` ยังอยู่บน GitHub)
- Uncommitted: `.agents/plans/ai-course-generation.md` (มีอยู่ก่อน session นี้ ไม่ใช่งานรอบนี้ — ไม่ได้แตะ)
- Push status: pushed

---

## 🟢 2026-11-13 — แก้หน้าเด้งขึ้นบนสุดหลังกดปุ่มในหน้าบัตรนักเรียนของครู (`/student-card/{level}/{room}`)

อาการที่เจ้าของแจ้ง: กด "ส่งคำร้องขอทำบัตรใหม่" แล้วหน้าเด้งกลับไปช่วงแรกของหน้าทุกครั้ง
ครูที่ทำให้นักเรียนคนท้าย ๆ ของห้องต้องเลื่อนลงมาหาการ์ดใบเดิมใหม่ทุกคน

**ต้นเหตุ 2 ชั้น (ชุดเดียวกับหน้าแอดมินที่แก้ไว้ 2026-09-30) — ไม่ใช่การโหลดหน้าใหม่:**
1. `handleRequestSubmitted` เรียก `fetchStudents()` ที่ตั้ง `isLoading = true` → `v-if="isLoading"`
   ถอดการ์ดทุกใบออกจาก DOM เหลือสปินเนอร์ตัวเดียว → ความสูงเอกสารยุบเหลือเท่าจอเดียว
   เบราว์เซอร์จึงหนีบ `scrollY` กลับไป 0
2. SweetAlert2 ค่าเริ่มต้น `heightAuto: true` ตั้ง height ของ `html/body` เป็น `auto !important`
   ทุกครั้งที่เปิด/ปิดกล่อง → เด้งอีกชั้นแม้ list จะยังอยู่

**แก้ (`ui/pages/student-card/[level]/[room].vue`):**
- `fetchStudents({ silent })` — silent refetch ไม่แตะ `isLoading` (`isLoading` เหลือใช้เฉพาะตอนเปิดหน้าครั้งแรก)
  การ์ดอยู่ใน DOM ตลอด Vue แค่ patch แถวเดิมด้วย `:key="student.uid"`
- `refreshKeepingScroll(anchorUid?)` — ยึด **ขอบบนของการ์ดใบที่เพิ่งกด** (`#card-{uid}`) ไว้ที่ตำแหน่งเดิมบนจอ
  วัดเป็นระยะสัมพัทธ์ (`getBoundingClientRect().top`) ไม่ใช่ค่า `scrollY` ดิบ จึงคืนตำแหน่งได้แม้มีอะไร
  ไปดึงจอขึ้นบนสุดระหว่างทาง · ไม่มี anchor (ส่งหลายคน/เพิ่มนักเรียน) → fallback คืน `scrollY` เดิม
  เรียกทั้ง 4 จุด: ส่งคำร้องเดี่ยว · ส่งหลายคน · ยกเลิกคำร้อง · เพิ่มนักเรียน
- `await nextTick()` ก่อนวัดตำแหน่ง (รอ modal ของ Headless UI unmount + คืน scroll lock ก่อน แล้วค่อยวัด)
- ใส่ `heightAuto: false` ให้ **ทุก** `Swal.fire` ในหน้านี้ (11 จุด) และใน `components/student-card/StudentCardItem.vue`
  (11 จุด — อัปโหลด/ลบรูป, แก้ชื่อ ก็เด้งด้วยเหตุเดียวกัน · 3 จุดที่เรียกแบบ positional `Swal.fire('...', '', 'success')`
  แปลงเป็น object form เพื่อใส่ `heightAuto` ได้)

**ไม่ทำ:** ป้าย "กำลังอัปเดตข้อมูล..." แบบ `fixed` ที่ร่างไว้รอบแรก — ตัดออกเพราะรอบ refresh สั้น
และของจริงที่ทำให้เด้งคือ 2 ข้อข้างบน ป้ายไม่ได้ช่วยและเพิ่ม DOM/transition ให้ดูแลเปล่า ๆ

**ตรวจแล้ว:** SFC `parse` + `compileScript` + `compileTemplate` ผ่านทั้ง 3 ไฟล์ (page, StudentCardItem, RequestCardModal)
**🔴 ยังไม่ได้ทดสอบบนเบราว์เซอร์จริง** — คอนเทนเนอร์คลาวด์ไม่มี `ui/node_modules` รัน Nuxt ไม่ได้
เกณฑ์ที่ต้องยืนยันที่เครื่อง dev: เปิด `/student-card/1/2` ที่ 375px → เลื่อนลงไปนักเรียนคนท้ายรายการ
→ กดส่งคำร้อง → การ์ดใบนั้นต้องค้างอยู่ตำแหน่งเดิมบนจอ และขึ้นสถานะ "ส่งคำร้องแล้ว" ทันที
(ทำซ้ำกับ ยกเลิกคำร้อง · ส่งหลายคน · อัปโหลดรูป)
**หมายเหตุ:** หน้าแอดมิน `student-card/admin/students/[level]/[room].vue` ใช้แพตเทิร์น `silent` + `heightAuto:false` นี้อยู่แล้ว
(เจ้าของยืนยันว่าหายเด้งจริงตั้งแต่ 2026-09-30) การแก้รอบนี้ทำให้สองหน้าตรงกัน + เพิ่ม anchor ให้แม่นขึ้น

---

## 🟡 2026-11-12 (ดึก) — นำเข้าบทเรียนจาก .docx: โค้ดเสร็จ + ทดสอบบนจอจริงแล้ว · ยังไม่ commit

✅ ทดสอบจริงใน browser pane (รายวิชา 1, บัญชี Utai): 375px ครบ flow (เลือกไฟล์ที่มีรูป+ตาราง+YouTube → preview → บันทึกฉบับร่าง + แนบ .txt) → DB ถูกทุกช่อง · 768 / 1280 dark ไม่ล้น
   บทเรียนทดสอบ id 68 + ไฟล์แนบ + โฟลเดอร์รูป ลบทิ้งแล้ว · แก้หลังทดสอบ: ขนาดไฟล์เล็กแสดง KB, breadcrumb มี padding บนมือถือ
⚠️ ข้อจำกัดที่ตั้งใจ: ลบบทเรียนแล้วรูปใน `images/courses/lessons/content/{uuid}` ไม่ถูกลบ — เพราะ `CourseCloneService` คัดลอก `content` ตรง ๆ รูปจึงถูกแชร์ข้ามรายวิชาที่โคลน (ถ้าจะเก็บกวาดต้องเป็น sweep ที่เช็คการอ้างอิงทุกตาราง)
⚠️ บั๊กเดิมเพิ่ม: ลบบทเรียน (`CourseLessonController@destroy`) ไม่ลบ `lesson_attachments` + ไฟล์ใน `course-materials/lessons`

แผน + ข้อตัดสินใจ D1–D4 อยู่ใน `.agents/latest-analysis.md` (หัวข้อ 2026-11-12) · agy เขียนทั้ง 2 shard แล้วหมดโควตา (รีเซ็ต ~03:45) — Claude ตรวจ/แก้ต่อเอง
- Backend: `LessonImportController` (POST `/api/courses/{course}/lessons/import/preview` + `/import`) · `LessonImportService` · `LessonHtmlSanitizer` · `LessonCreationService` (store() ของบทเรียน/หัวข้อเรียกตัวนี้แล้ว) · คำสั่ง `lesson-imports:prune` (schedule 03:30) · migration `content` → MEDIUMTEXT
- Frontend: หน้า `/Learn/Courses/{id}/lessons/import` · ทางเข้าเดียวคือแถบลิงก์ในหน้าสร้างบทเรียน (กด "เพิ่มบทเรียน" ก่อน — เจ้าของเคาะให้เอาปุ่มออกจากหน้ารายการเพื่อลดความสับสน) · `mammoth@1.13` (ติดตั้งแล้ว ต้อง `npm run build` เอง) · แม่แบบ `ui/public/templates/lesson-import-template.docx`
- ตรวจแล้ว: sqlite + **MySQL** 73/73 (LessonImport 19 · Sanitizer · เทสต์บทเรียน/หัวข้อเดิม) · pint ผ่าน · SFC compile 3 ไฟล์ · หน่วยความจำ HTML 13.5MB = 86MB
- 🔴 `php artisan migrate` บนเครื่องนี้รัน migration ค้างอื่นไปด้วย 10 ตัว (batch 137 — ผ่านครบ ไม่ได้ rollback) ดูรายชื่อ: `select migration from migrations where batch=137`
- บั๊กเดิมที่เจอระหว่างทาง (ไม่ได้แก้): `LessonAttachmentUploader.vue` ยิง `/lessons/...` ไม่มี `/api` · `CourseLessonController@store` 500 ถ้าไม่ส่ง description/content/youtube_url

## ✅ 2026-11-14 — merge draft PR ทั้ง 7 อันของ 2026-11-12 เข้า `main` แล้ว (squash)

ลำดับ: #49 `a2271d3c` → #48 `c28f696c` (เปลี่ยน base จาก #47 เป็น main · **ปิด #47** เพราะงานอยู่ใน #48 ครบ) → #46 `c30e8ee1` → #44 `2cd15e1f` → #43 `35fab91e` → #45 `b9a780d9`
- worklog ชนทุกตัว → รวมทุกหัวข้อ (หัวข้อของแต่ละ PR อยู่ใต้ตารางนี้แล้ว ไม่ต้อง `git show` branch อีก)
- **#44 (เจ้าของเคาะ: รวมเข้ามา)**: controller ใช้ของ #46 ทั้งไฟล์ (ครอบคลุม fix ของ #44 หมดแล้ว) · เก็บ `scopeBindings()` บน route + `Academy::budgets()` เป็นด่านชั้นสอง · เทสต์ 13 เคสของ #44 ย้ายไปเป็น `BudgetRouteScopeBindingTest.php` (ชื่อชนกับของ #46)
- **#45 × #43 `CouponService.php`**: เก็บทั้ง `lockForUpdate` + `cancelCouponByAdmin` + `refundToCreator()` ของ #45 และ `$metadata` ของ `cancelCoupon` จาก #43 (ส่งต่อผ่าน `refundToCreator`)
  · 🔴 **เจอชนจริงตอนรวม:** `canIssueCoupons()` ของ Phase 2 ยอมเฉพาะ `isPlearndAdmin()` แต่ route แอดมินคูปอง (`EnsurePlearndAdmin`) ยอม SUPER_ADMIN ด้วย → super admin เข้าหน้าได้แต่สร้างคูปองไม่ได้ (403) · แก้: ให้ `canIssueCoupons()` รับ `isSuperAdmin()` ด้วย
- ตรวจแล้ว (sqlite) บน main ที่รวมแล้ว: `Expense|Budget|Coupon|CourseClaim|Withdrawal|SchoolFinance|SchoolManagementRouteGuard` 209 ผ่าน · ตก 2 = `WithdrawalSourceOfFundsTest` ซึ่ง**ตกอยู่แล้วบน main ก่อน merge** (เหมือน `TypingRewardPolicyTest`, `AdminUserTransferLensTest`, `FraudRemediationTest`, `UserPointsTransactionsTest`, `HomeVisit\AdminControllerTest` — QueryException ทั้งชุด ยังไม่ได้สืบ)
- **ยังไม่ทำ (owner):** checklist "เจ้าของต้องทำบนเครื่อง WAMP หลัง merge" ด้านล่างยังค้างทุกข้อ — โดยเฉพาะ migration `2026_11_12_000001_cancel_active_member_coupons` (ยกเลิกคูปองสมาชิก + คืนแต้ม) **ยังไม่ได้รัน** · ใช้ `migrate --path` ตามกติกา · `npm run build` + ตรวจจอคูปอง

---

## 🟡 2026-11-12 (เย็น) — งานวันนี้ค้างอยู่ใน draft PR 7 อัน (✅ merge แล้ว 2026-11-14 — ดูหัวข้อบน)

`main` = `390211c` (09:32) + commit บันทึกนี้ · งานหลัง 09:32 ทั้งหมดอยู่ใน branch ของแต่ละ PR (push แล้วทุกอัน ไม่มีอะไรหาย)
รายละเอียดเต็มของแต่ละงานอยู่ในหัวข้อของแต่ละ PR ด้านล่าง (รวมเข้ามาตอน merge แล้ว)

| PR | branch | เรื่อง | ปิด TODO ไหนในหัวข้อ 2026-11-04 |
|---|---|---|---|
| [#43](https://github.com/UtaiSalem/nuxnan/pull/43) | `claude/intelligent-albattani-llfm1i` | Phase 2 ปิดคูปองที่สมาชิกสร้าง (+ migration ยกเลิกคูปองค้าง คืนผู้สร้าง) · Phase 5 ตาม D3: กดรับแต้มรายวิชาได้เฉพาะเจ้าของ/สมาชิกที่อนุมัติแล้ว + ตรวจการโอนทางอ้อมตอนแอดมินตรวจถอน | Phase 2 ✅ · Phase 5 ✅ (เหลือ P5-a/b/c) |
| [#44](https://github.com/UtaiSalem/nuxnan/pull/44) | `claude/magical-lamport-acd9rn` | budgets: `scopeBindings()` ผูก `{budget}` กับ `{academy}` + แก้ `transfer` ที่ผูกงบผิดตัว (เทสต์ 13 เคส) | IDOR `budgets/{budget}/transfer` ✅ |
| [#45](https://github.com/UtaiSalem/nuxnan/pull/45) | `claude/serene-pasteur-n2kgj5` | ซ่อม `/api/admin/coupons` + `/nuxnan-admin/coupons` ให้ใช้ schema คูปองจริง (เดิมพังทั้งชุด) · มูลค่าคูปองหักจากแอดมินผู้สร้าง | — (งานใหม่) |
| [#46](https://github.com/UtaiSalem/nuxnan/pull/46) | `claude/happy-curie-m2qgkm` | budgets: model/controller ให้ตรง schema จริง (ไม่มี migration) + ปิด IDOR + transfer ใช้ได้ (ห่อ transaction + lock) | IDOR budgets ✅ (ซ้ำกับ #44) |
| [#47](https://github.com/UtaiSalem/nuxnan/pull/47) | `claude/friendly-dijkstra-i0kera` | expenses: ปิด IDOR ข้ามโรงเรียน + แก้เทสต์การเงิน 5 ตัวที่ตก 403 | — |
| [#48](https://github.com/UtaiSalem/nuxnan/pull/48) | `claude/expense-fk-scoping` | **ซ้อนบน #47 (มี commit ของ #47 ครบ)** + ผูก `academic_year_id`/`parent_id` เข้าโรงเรียน + whitelist `sort_by` | — |
| [#49](https://github.com/UtaiSalem/nuxnan/pull/49) | `claude/fix-expense-category-fk` | ลบหมวดรายจ่ายตอบ 500 ทุกครั้ง — `ExpenseCategory::expenses()` FK ผิด (แก้บรรทัดเดียว) | — |

### ⚠️ conflict ที่จะเจอตอน merge (จำลองด้วย `git merge-tree` แล้ว · ทุก PR merge เข้า `main` ตัวเดียวได้สะอาด)
- **ทุก PR** แทรกหัวข้อบนสุดของ `.agents/worklog.md` → merge อันที่ 2 เป็นต้นไปชนที่ worklog ทุกครั้ง (แก้ง่าย: เก็บทุกหัวข้อ)
- **#44 กับ #46 แก้เรื่องเดียวกันคนละแบบ** → ชน `BudgetController.php` + `tests/Feature/Academy/BudgetAcademyScopingTest.php` (ชื่อไฟล์เดียวกัน เนื้อหาต่างกัน: 13 เคส vs 7 เคส)
- **#43 กับ #45** ชน `app/Services/CouponService.php` (ทั้งคู่ใส่ `lockForUpdate` ใน `redeemCoupon` · #45 เพิ่ม `cancelCouponByAdmin`) — เทสต์ของ #45 ใช้ผู้สร้างเป็น Plearnd admin เสมอ จึงเข้ากับ Phase 2 ของ #43 ได้
- #48 กับ #49 ชนแค่ worklog

### ลำดับ merge ที่แนะนำ (repo นี้ใช้ squash merge → PR ที่ซ้อนกันจะไม่ปิดเอง)
1. **#49** (บรรทัดเดียว ไม่ชนโค้ดใคร)
2. **#48** แล้ว**ปิด #47** ด้วยมือ (งานของ #47 อยู่ใน #48 ครบแล้ว)
3. **#46** (budgets ครบกว่า) → แล้วค่อยตัดสินใจ #44: เอา `scopeBindings()` + `Academy::budgets()` + เทสต์ 13 เคสมาวางทับ #46 (แก้ conflict ด้วยมือ · ได้ด่านสองชั้น) หรือปิด #44 ถ้า `ensureBelongsToAcademy()` ของ #46 พอแล้ว
4. **#43** → แล้ว **#45** (แก้ conflict `CouponService.php` ด้วยมือ ให้มีทั้งด่าน Phase 2 และ `cancelCouponByAdmin`)

### เจ้าของต้องทำบนเครื่อง WAMP หลัง merge (ในคลาวด์ใช้ schema จาก `migrate` ไม่ใช่ DB dev จริง)
- [ ] `php artisan test:db:rebuild` แล้ว `php artisan test -c phpunit.mysql.xml --filter="Expense|Budget|Coupon|CourseClaim|Withdrawal"`
- [ ] `SHOW CREATE TABLE budgets;` + `SHOW CREATE TABLE expenses;` บน DB dev — #46 สมมติว่า schema จริงตรงกับ migration (ไม่มี `status`/`category_id`/`created_by`/`expenses.budget_id`)
- [ ] #43: ดูจำนวนคูปองสมาชิกที่ยัง `active` ก่อน แล้ว `php artisan migrate` (`2026_11_12_000001_cancel_active_member_coupons`) → ดู log `Member coupons cancelled and refunded` (dev เดิมคาด 2 ใบ รวม 340 แต้ม)
- [ ] `npm run build` (#43 #45 แก้ UI) + ตรวจจอ 375/768/1280 หน้า `Earn/coupons/*`, `nuxnan-admin/coupons/*`, `nuxnan-admin/wallet/pending`

### ต้องเคาะ / เจอระหว่างทาง ยังไม่แก้ (รวมจากทุก PR)
- [ ] 🔴 **P5-a** เพดาน `points_per_claim` ของแคมเปญรายวิชา (ตอนนี้ไม่มี max = ช่องโอนก้อนใหญ่ที่ยังเหลือ) · P5-b พักรายได้ขายรายวิชา N วัน · P5-c จำกัดแปลงแต้มกองกลาง→เงิน — ต้องการตัวเลขจากเจ้าของ
- [ ] Phase 0: ตรวจ prod แบบอ่านอย่างเดียว เทียบ `users.pp` กับ ledger (ยังค้างจาก 2026-11-04)
- [ ] `PointsService::refund` ไม่ lock แถว user → กดยกเลิกคูปองหลายใบพร้อมกันอาจคำนวณจากยอดเก่า
- [ ] `Budget.spent_amount` ไม่อัพเดทเองเมื่อรายจ่ายอนุมัติ/จ่าย (`updateSpent()` ไม่มีผู้เรียกมาแต่เดิม) → งาน finance buildout
- [ ] `updateCategory` ของรายจ่ายกันได้แค่ "ตั้งตัวเองเป็นแม่" — วงจร 2 ขั้น (A→B แล้ว B→A) ยังทำได้ → `getFullNameAttribute()` วนไม่จบ
- [ ] `ui/layouts/NuxnanAdminLayout.vue:306` `px-0` ต่ำกว่า `lg` → ทุกหน้าแอดมินชิดขอบจอบนมือถือ (ผิดกติกา mobile-first)
- [ ] `ui/package-lock.json` ไม่ sync กับ `package.json` (`npm ci` ล้ม: ขาด pinia@3.0.4 ฯลฯ)
## 🟡 2026-11-12 (ต่อ) — Phase 5: ด่านผู้กดรับ + เฝ้าดูการโอนทางอ้อมตอนถอน (เทสต์ sqlite แล้ว · branch เดียวกับ Phase 2 · PR #43)

เจ้าของสั่ง: "ทำ Phase 5 ต่อ เลือกตามที่แนะนำ" → D3 = เก็บแคมเปญ/บริจาค/ขายรายวิชาไว้ + ผู้กดรับต้องเป็นสมาชิกที่อนุมัติแล้ว + เฝ้าดู
แผน: [`.agents/plans/disable-p2p-value-transfers.md`](plans/disable-p2p-value-transfers.md) §Phase 5 (อัพเดทสถานะ + ข้อที่ต้องเคาะ P5-a/b/c)

### งานที่ทำ
- **`feat(course-points)` ด่านผู้กดรับ:** `Course::canClaimPoints()` = เจ้าของ หรือ `course_member_status = 1`
  · ⚠️ `course_members` มีสถานะ 3 คอลัมน์: `course_member_status` = การอนุมัติของครู (0 รอ/1 อนุมัติ, default 1) · `status` = ชำระเงิน/active (default 0) · `member_status` — ใช้ตัวแรกแบบเดียวกับรีวิว/รายการรออนุมัติ/นับผู้เรียน
  · ใช้ที่ `CourseClaimService::assertMember` (list/claim กองบริจาค), `claimManualCampaign`, `grantCampaignClaim` (ครอบรางวัลบทเรียน/แบบทดสอบ คืน `reason=not_an_approved_member`), `CoursePointCampaignController` view/available
  · UI: ข้อความ `not_a_course_member` ใน `CourseDonorCard.vue` บอกว่าต้องได้รับอนุมัติ
- **`feat(withdrawal-review)` เฝ้าดู:** `WithdrawalFundSourceService::trace` เพิ่มแหล่งเงินเข้าทางอ้อม
  · แต้มกดรับ `donation_claim` (→ `donates.donor_id`), `donation_claim_reward_claimer` (→ academy/course_donate_claims.claimer_transaction_id → donor), `course_manual_claim`/`lesson_completion_reward`/`quiz_completion_reward` (→ metadata.campaign_id → `created_by`)
  · `course_income` (→ metadata.buyer_id) · summary `pool_claims`/`course_sales`/`top_indirect_funder`
  · risk: `pool_claim_rewards`/`course_sale_income` (แค่ข้อมูล) · `single_indirect_funder` ≥50% ของยอดถอน → high · ไม่นับของตัวเอง · flag การโอนเดิมไม่เปลี่ยน
  · UI `nuxnan-admin/wallet/pending.vue`: การ์ดช่องทางอ้อม + สีป้ายในรายการเงินเข้า

### ตรวจแล้ว
- เทสต์ใหม่ `CourseClaimApprovedMemberGateTest` 7 + `WithdrawalIndirectFundingTraceTest` 6 ผ่านบน sqlite · เทสต์เดิม CoursePointClaimTest/CourseClaimLedgerTest ผ่าน · pint ผ่าน
- revert-check: เอาเงื่อนไข `course_member_status = 1` ออก → 5 เทสต์ตก · ปิดเงื่อนไขกระจุกตัว → 2 เทสต์ตก
- `WithdrawalSourceOfFundsTest` 2 ตัวตก **เหมือนบน main** (sqlite CHECK enum ไม่รู้จัก `transfer_out`) — pre-existing
- full suite sqlite เทียบ `main`: branch 2175 เทสต์ / `main` 2147 — ตก 46 ตัว **ชุดเดียวกับ main ทุกตัว** (เทียบ junit) ไม่มีตัวตกใหม่
- Vue SFC compile ผ่าน (`CourseDonorCard.vue`, `nuxnan-admin/wallet/pending.vue`) — ไม่ใช่ `npm run build`
- **ยังไม่ตรวจ:** MySQL · จอจริง · `npm run build` · ข้อมูล dev ว่ามีสมาชิก `course_member_status=0` ที่เคยกดรับไปแล้วกี่คน

### ต้องเคาะต่อ (ไม่ได้ทำ เพราะต้องใช้ตัวเลขที่ไม่มีในข้อเสนอ)
- [ ] 🔴 P5-a เพดาน `points_per_claim` แคมเปญรายวิชา (ตอนนี้ไม่มี max) — ช่องโอนก้อนใหญ่ที่เหลืออยู่จริง
- [ ] P5-b พักรายได้ขายรายวิชา N วัน · [ ] P5-c จำกัดแปลงแต้ม→เงินจากแต้มกองกลาง
- [ ] budget endpoints (`routes/learn/academy.php` `{academy}/budgets/*`) — ตรวจว่า `{budget}` ถูก scope กับ `{academy}` ไหม + `transfer()` ใช้ชื่อพารามิเตอร์ `$fromBudget` ไม่ตรง `{budget}` (implicit binding อาจไม่ทำงาน) — แยกเป็น suggested task แล้ว

---

## 🟡 2026-11-12 — Phase 2: ปิดคูปองที่สมาชิกสร้าง (implement + เทสต์ sqlite แล้ว · branch `claude/intelligent-albattani-llfm1i` · รอ MySQL + ตรวจจอ + build)

เจ้าของสั่ง: "ทำ Phase 2 คูปองต่อ เลือกตามที่แนะนำ" → D2 = ปิดการสร้างของสมาชิก · แลกได้เฉพาะคูปองแอดมิน · คูปองสมาชิกที่ค้าง → migration ยกเลิก + คืนผู้สร้าง
แผน: [`.agents/plans/disable-p2p-value-transfers.md`](plans/disable-p2p-value-transfers.md) §Phase 2 (อัพเดทสถานะแล้ว)

### งานที่ทำ (5 commit แยก revert ได้)
- **BE `feat(coupons)`:** ผูกกับ flag เดิม `economy.p2p_transfers_enabled` · "แอดมิน" = `isPlearndAdmin()`
  · `CouponService::canIssueCoupons()` + `createPointsCoupon/createWalletCoupon` โยน `AccountEconomyRestrictedException::memberCouponsDisabled()`
  · `POST /api/coupons` สมาชิกได้ **403 ก่อน validate** · แอดมินยังสร้างได้ (หักจากยอดตัวเอง)
  · redeem คูปองที่ผู้สร้างไม่ใช่แอดมิน → 400 `COUPON_MEMBER_ISSUED_DISABLED` · `Coupon::isIssuedByPlatformAdmin()`
  · ผู้สร้างยังกด "ยกเลิก" รับคืนเองได้ (เก็บ route cancel/index/show/print/statistics ไว้)
- **BE `fix(coupons)`:** `lockForUpdate` คูปองตอน redeem + ย้ายเช็ค status ของ cancel เข้า transaction — เดิมกดยกเลิกพร้อมกับอีกคนแลก = จ่ายสองทาง
- **BE migration `2026_11_12_000001_cancel_active_member_coupons`:** ทุกคูปอง `active` ของสมาชิก → `CouponService::cancelCoupon` (ผลเหมือนผู้สร้างกดยกเลิกเอง รวมใบเลยวันหมดอายุที่ยัง active เพราะ `markExpiredCoupons` ไม่มีใครเรียก)
  · lock คูปอง + ผู้สร้างก่อนคืน (กันยอดเก่าทับกันเมื่อคนเดียวมีหลายใบ) · ข้าม + log รายการที่คืนไม่ได้ (wallet ถูกระงับ → `deposit` โยน) — ใบนั้นแลกไม่ได้อยู่แล้ว
  · ledger คืนติด `metadata.cancelled_by` → `down()` หักคืนด้วย `spend`/`deductForPurchase` แล้วเปิดคูปองกลับ · ยอดไม่พอ = ปล่อยยกเลิกไว้ ไม่ทำให้ติดลบ
- **UI `refactor(coupons-ui)`:** ปุ่ม/ลิงก์สร้างคูปองเฉพาะ `is_plearnd_admin` (`Earn/coupons/index.vue`, `/coupons` เก่า) · `Earn/coupons/create.vue` สมาชิกเห็นการ์ดแจ้งปิด · แถบแจ้งในหน้าคูปอง
  · แก้บั๊กเดิม: modal แลกใน `Earn/coupons/index.vue` ส่ง `code` แทน `coupon_code` (แลกไม่ได้เลย ได้ 422)
  · ช่องแลกทุกจุดแสดง `error.data.message` (เดิม 4xx โชว์ข้อความ fetch ดิบ → สมาชิกจะไม่รู้ว่าทำไมแลกไม่ได้)

### ตรวจแล้ว
- เทสต์ใหม่ `tests/Feature/Coupons/` 15 ตัว (MemberCouponsDisabledTest 9 + CancelActiveMemberCouponsMigrationTest 6) ผ่านบน **sqlite** · pint ผ่าน
- revert-check: เอา guard ออก → 5 เทสต์ตก · เอาเงื่อนไขข้ามแอดมินใน migration ออก → 1 เทสต์ตก
- full suite sqlite เทียบกับ `main`: branch 2162 เทสต์ / `main` 2147 — ตก 46 ตัว (22 error + 24 failure) **ชุดเดียวกันทุกตัว** (เทียบ junit) ไม่มีตัวไหนเกี่ยวกับคูปอง = pre-existing บน sqlite · ไม่มีเทสต์ใหม่ที่ตก
- Vue SFC ทั้ง 5 ไฟล์ compile ผ่าน (`@vue/compiler-sfc`) — **ไม่ใช่** `npm run build`
- **ยังไม่ตรวจ:** MySQL (`-c phpunit.mysql.xml`) · จอจริง 375/768/1280 · `npm run build` · จำนวนคูปองค้างบน dev/prod ก่อนรัน migration

### งานที่ค้าง / เจอระหว่างทำ
- [ ] รันเทสต์บน MySQL + `php artisan migrate` บน dev แล้วดู log `Member coupons cancelled and refunded` (คาด cancelled=2 ตามข้อมูล dev เดิม)
- [ ] 🔴 route แอดมิน `/api/admin/coupons` (`routes/admin/admin.php` ~บรรทัด 590) **พังมาตลอด**: ใช้คอลัมน์ `code`/`creator_id`, สถานะ `unused`, relation `creator`/`usedBy` ซึ่งไม่มีใน `Coupon` → หน้า `nuxnan-admin/coupons` สร้าง/ดูคูปองไม่ได้ (index 500, store ตก) · ตอนนี้แอดมินออกคูปองได้ทางเดียวคือ `POST /api/coupons` ด้วยบัญชีแอดมิน (หักจากยอดตัวเอง) — ถ้าต้องการคูปองโปรโมชันที่แพลตฟอร์มออกเอง ต้องเคาะดีไซน์ (แหล่งเงิน/ledger) ก่อนแก้
- [ ] `PointsService::refund` ไม่ lock แถว user (อ่าน `$user->pp` จาก model ที่ส่งมา) — ปุ่มยกเลิกคูปองพร้อมกันหลายใบอาจคำนวณจากยอดเก่า (migration lock เองแล้ว)
- เครื่อง cloud นี้ไม่มี agy/MySQL/node_modules และ PHP เป็น 8.3 (โปรเจคใช้ 8.4) → `composer install --ignore-platform-req=php` + ติดตั้ง `php8.3-bcmath` เพื่อรันเทสต์ (ไม่กระทบ repo)

### Branch / Git State
- Branch: `claude/intelligent-albattani-llfm1i` (แตกจาก `main` `390211c`) · Push: ดู PR

---

## 🟢 2026-11-12 — ลบหมวดรายจ่ายตอบ 500 ทุกครั้ง (FK ผิดใน `ExpenseCategory::expenses()`) (เสร็จ · pushed)

`DELETE /api/academies/{academy}/expenses/categories/{category}` ตอบ **500 ทุกครั้ง** แม้เป็นหมวดของโรงเรียนตัวเองและไม่มีรายจ่ายผูกอยู่เลย

### สาเหตุ
`app/Models/ExpenseCategory.php` ประกาศ `expenses()` เป็น `hasMany(Expense::class, 'category_id')`
แต่คอลัมน์จริงในตาราง `expenses` คือ **`expense_category_id`** (ดู `database/migrations/2026_02_04_100002_create_finance_tables.php:299`
และ `Expense::category()` ที่ใช้ `expense_category_id` อยู่แล้ว)
⇒ `ExpenseController::destroyCategory` ที่เรียก `$category->expenses()->count()` ยิง SQL
`select count(*) … where "expenses"."category_id" = ?` → `no such column: expenses.category_id` (sqlite) / `Unknown column` (MySQL)
บั๊กนี้โผล่ตอนตรวจ PR UtaiSalem/nuxnan#47 (`claude/friendly-dijkstra-i0kera`): พอถอด guard เจ้าของโรงเรียนออก เคส "ลบหมวด" ได้ 500 แทน 200

### งานที่ทำ
- **BE:** `ExpenseCategory::expenses()` → `hasMany(Expense::class, 'expense_category_id')` (แก้บรรทัดเดียว)
- **เทสต์ใหม่** `tests/Feature/Academy/ExpenseCategoryDestroyTest.php` 2 ตัว (ยิงด้วย**เจ้าของโรงเรียน** เพราะกลุ่ม route การเงินอยู่หลัง `academy.permission:settings.manage`)
  · ลบหมวดของตัวเองที่ยังไม่มีรายจ่าย → 200 + แถวหายจาก `expense_categories`
  · ลบหมวดที่มีรายจ่ายผูกอยู่ → 400 + ข้อความ "ไม่สามารถลบได้" + แถวยังอยู่

### ตรวจแล้ว
- **revert-check:** `git stash` เอา fix ออก → เทสต์ใหม่ตกทั้ง 2 ตัวด้วย `no such column: expenses.category_id` · ใส่ fix คืน → ผ่านทั้ง 2 (7 assertions)
- `php artisan test --filter=Expense` (sqlite): ก่อนแก้ 6 fail / 1 pass → หลังแก้ **4 fail / 3 pass**
- `php artisan test tests/Feature/Academy` (sqlite): **283 passed**, 3 fail + 2 incomplete — ยืนยันด้วย stash ว่า 3 ตัวนั้น fail อยู่ก่อนแล้ว (`AcademySettingsAuditLogTest`, `ReportRefreshTest`, `StaffDepartmentValidationTest`)
- Pint `--test --dirty` ผ่าน
- **ยังไม่ตรวจ: MySQL** — เซสชันนี้รันบน container ที่ไม่มี MySQL (`test:db:rebuild` ต้องคัดลอกโครงจาก DB dev) → เจ้าของรัน `php artisan test:db:rebuild && php artisan test -c phpunit.mysql.xml --filter=Expense` ที่ WAMP เอง (SQL ที่ผิดเป็นคอลัมน์ไม่มีจริง MySQL จะตอบ `Unknown column` เหมือนกัน)

### 🔴 เจอระหว่างทำ (คนละบั๊ก ยังไม่แก้ — อยู่นอกขอบเขตงานนี้)
`app/Models/Budget.php` มี FK ผิดแบบเดียวกันอีก 2 จุด ⇒ ทุกเส้นที่แตะมันจะ 500:
- `Budget::category()` = `belongsTo(ExpenseCategory::class, 'category_id')` แต่ตาราง `budgets` มีคอลัมน์ `expense_category_id` (migration บรรทัด 335)
  · และ `BudgetController` ก็ validate/เขียน `category_id` ทั้งไฟล์ (บรรทัด 38–39, 79, 90, 122) → แก้ต้องแตะทั้ง model + controller + ฝั่ง UI ที่ส่ง field นี้
- `Budget::expenses()` = `hasMany(Expense::class)` → FK เริ่มต้น `budget_id` ซึ่ง**ไม่มีในตาราง `expenses`** เลย
  · ผู้เรียก: `Budget::updateSpent()` (`Budget.php:101`), `BudgetController::destroy` (:194), `BudgetController` รายการรายจ่ายของงบ (:260)
  · ถ้าจะผูกรายจ่ายเข้างบจริง ต้องมี migration เพิ่ม `budget_id` หรือเปลี่ยนไปนับผ่าน `expense_category_id` + ช่วงวันของงบ — ต้องให้เจ้าของเคาะว่าความหมายควรเป็นแบบไหน

### Context สำคัญ
- 4 ตัวที่ยัง fail ใน `--filter=Expense` เป็นของเก่า **ไม่เกี่ยวกับบั๊กนี้** — ตก 403 ทั้งหมดเพราะเทสต์ยิงด้วยสมาชิกที่ถือ `finance.view`/`finance.manage`
  แต่กลุ่ม route การเงินถูกล็อกเป็น `settings.manage` ไปแล้ว (ดู `FinanceGroupLockdownTest`) → ต้องแก้เทสต์ `SchoolExpenseSchemaFixTest` (3) + `SchoolFinanceAuditLogTest` (1) ให้ใช้ `settings.manage`
- เซสชันนี้ไม่มี `vendor/` มาให้ ต้อง `composer install --ignore-platform-req=php` ก่อน (container มี PHP 8.3 แต่ `composer.json` ขอ ^8.4) และ `.env` ไม่มี → copy จาก `.env.example` + `key:generate` (ทั้งสองไฟล์อยู่ใน .gitignore ไม่ติด commit)

### Branch / Git State
- Branch: `claude/fix-expense-category-fk` (แยกจาก `claude/epic-gates-98a3md` ที่ `390211c`) · ยังไม่มี PR #47 ในเช็คเอาต์นี้ (fix นี้ไม่ชนกับ guard ของ #47 — คนละบรรทัด)

---

## 🟢 2026-11-12 — รายจ่าย (ต่อจาก #47): ผูก `academic_year_id`/`parent_id` เข้าโรงเรียนใน URL + whitelist `sort_by` (เสร็จ · branch `claude/expense-fk-scoping`)

**สแต็กบน PR #47** (`claude/friendly-dijkstra-i0kera`) — เก็บ 3 ข้อค้างในหัวข้อถัดไปของ worklog นี้ (ยกเว้นบั๊ก `destroyCategory` 500 ที่ยังเป็นของเจ้าของ/PR อื่น)
**ปัญหา:** `ExpenseController` ตรวจเฉพาะว่า id "มีอยู่จริง" ไม่ได้ตรวจว่าเป็นของโรงเรียนใน URL
→ ผูกรายจ่ายเข้า **ปีการศึกษาของโรงเรียนอื่น** ได้ · ซ้อนหมวดรายจ่ายใต้ **หมวดแม่ของโรงเรียนอื่น** ได้ (แล้วไปโผล่เป็นลูกใน `categories()` ของโรงเรียนนั้น)

### สิ่งที่เปลี่ยน (`ExpenseController.php` ไฟล์เดียว · commit `e4fef1b`)
- `store`/`update`: `academic_year_id` → `Rule::exists('academic_years', 'id')->where('academy_id', $academy->id)` (แนวเดียวกับ `BudgetController` PR #46)
- `storeCategory`/`updateCategory`: `parent_id` → `Rule::exists('expense_categories', 'id')->where('academy_id', $academy->id)`
  · `updateCategory` เพิ่ม `Rule::notIn([$category->id])` — ห้ามตั้งตัวเองเป็นหมวดแม่
- `index`: `sort_by` ต้องอยู่ใน const `SORTABLE_COLUMNS` (created_at/updated_at/expense_date/amount/title/status/vendor/reference_number) · `sort_order` ต้องเป็น `asc|desc` → ค่าผิดได้ **422 ไม่ใช่ 500**
  · เช็กแล้วว่า **ฝั่ง FE ไม่มีที่ไหนส่ง `sort_by` มาที่เส้นนี้** (`grep sort_by ui/` เจอแค่ members/classrooms) ⇒ whitelist ไม่ทำของเดิมพัง
- **ไม่แตะ** route middleware · ไม่แตะ `ensureBelongsToAcademy()`/`expense_category_id` ของ #47

### เทสต์ (เพิ่ม 9 เคสใน `tests/Feature/Academy/ExpenseAcademyScopingTest.php` ของ #47 → รวม 30)
ปีการศึกษาโรงเรียนอื่นใน store/update = 422 + ไม่มีแถวใหม่/ค่าไม่เปลี่ยน · หมวดแม่โรงเรียนอื่นใน storeCategory/updateCategory = 422 + หมวดนั้นไม่มีลูกเพิ่ม · ตั้งตัวเองเป็นแม่ = 422 · ค่าของโรงเรียนตัวเองยังใช้ได้ (ปีการศึกษา 2 เคส + หมวดแม่ 2 เคส) · `sort_by`/`sort_order` ผิด = 422 · เรียงด้วยคอลัมน์ที่อนุญาตยังถูกต้อง

### ตรวจแล้ว (เซสชัน cloud · PHP 8.3 + composer `--ignore-platform-req=php` · docker `mysql:8.4` → `migrate` 506 ตัวผ่าน → `test:db:rebuild` 376 ตาราง)
- **sqlite** `php artisan test --filter=ExpenseAcademyScopingTest`: **30/30** (230 assertions) · `--filter=Expense`: **35/35**
- **MySQL จริง** `-c phpunit.mysql.xml --filter=Expense`: **35/35** (259 assertions) · filter กว้าง `Expense|Finance|Budget|SchoolManagement|RevenueAuthz|AcademicYear`: **79 passed / 1 skipped**
- **revert-check (เอาเฉพาะ controller กลับเป็นของ #47):** **7 เคสใหม่ตกทันที** — 4 เคส id ข้ามโรงเรียนได้ 200/201 แทน 422 · parent=ตัวเองได้ 200 · `sort_by`/`sort_order` ผิดได้ **500** (`Order direction must be "asc" or "desc"`) แทน 422 · อีก 3 เคส (ค่าของตัวเอง/เรียงปกติ) เขียวทั้งก่อนและหลัง ตามเจตนาเป็น regression guard
- **full suite sqlite:** `89 failed · 3 incomplete · 8 skipped · 2077 passed` — **เท่ากับเลขที่ #47 บันทึกไว้เป๊ะ**
  และไม่มี fail ไหนอยู่ในคลาส Expense/Budget/Finance/SchoolManagement ⇒ ไม่มี fail ใหม่จากงานนี้
- **pint:** `--test --dirty` ผ่าน · `--test` บน 2 ไฟล์ที่แก้ผ่าน

### ค้าง (ยกมาจาก #47 — ยังไม่ได้แก้ในสายนี้)
- [ ] 🔴 `ExpenseCategory::expenses()` ใช้ FK `category_id` แต่คอลัมน์จริงคือ `expense_category_id` → `destroyCategory` 500 ทุกครั้ง (แก้บรรทัดเดียวใน model · ไม่ได้แตะเพราะคนละเรื่องกับ validation)
- [ ] `updateCategory` ยังกันแค่ "ตัวเองเป็นแม่" — วงจร 2 ขั้น (A→B แล้ว B→A) ยังทำได้ ⇒ `getFullNameAttribute()` วนไม่จบ · ถ้าจะปิดต้องไล่สาย parent ขึ้นไปทั้งเส้น
- **เจ้าของรันบนเครื่อง:** `php artisan test:db:rebuild` แล้ว `php artisan test -c phpunit.mysql.xml --filter=Expense` (ยืนยันกับสคีมา dev จริง — ในคลาวด์สคีมามาจาก `migrate` ไม่ใช่ dump ของ dev)

---

## 🟢 2026-11-12 — รายจ่ายโรงเรียน (expenses): ปิด IDOR ข้ามโรงเรียน + แก้เทสต์การเงิน 5 ตัวที่ตก 403 (เสร็จ · branch `claude/friendly-dijkstra-i0kera`)

**ปัญหา:** `ExpenseController` ไม่ตรวจว่า `{expense}`/`{category}` เป็นของ `{academy}` ใน URL (กลุ่ม `{academy}/expenses` ไม่มี `scopeBindings()`)
→ เจ้าของ/ผู้ถือ `settings.manage` ของโรงเรียน A อ่าน/แก้/อนุมัติ/ปฏิเสธ/ทำเครื่องหมายจ่าย/ลบ รายจ่ายและหมวดรายจ่ายของโรงเรียน B ได้ด้วยการเปลี่ยนเลข id

### สิ่งที่เปลี่ยน (แนวเดียวกับ BudgetController · PR #46 `claude/happy-curie-m2qgkm`)
- **`ExpenseController.php`:** `ensureBelongsToAcademy()` (404) ใน show/update/approve/reject/markAsPaid/destroy/updateCategory/destroyCategory
  · ด่านอยู่**ก่อน** validate ⇒ reject ข้ามโรงเรียนได้ 404 ไม่ใช่ 422 · store/update: `expense_category_id` ต้องเป็นหมวดของโรงเรียนนี้ (`Rule::exists(...)->where('academy_id', ...)`)
  · **ไม่แตะ route middleware** (`academy.permission:settings.manage` ของ SM-S2 คงเดิม)
- **เทสต์ใหม่ `tests/Feature/Academy/ExpenseAcademyScopingTest.php`** (20): data provider 8 เส้น × (เจ้าของ + ผู้ถือ settings.manage) = 16 เคส 404 + ตรวจว่าข้อมูลโรงเรียนอื่นไม่ถูกแตะ · store/update ด้วยหมวดโรงเรียนอื่น = 422 · เส้นของโรงเรียนตัวเองยังใช้ได้ 2 เคส
- **เทสต์ 5 ตัวที่ตก 403 อยู่ก่อนแล้ว** → เปลี่ยนสมาชิกเป็น `settings.manage` ตามกติกา SM-S2: `SchoolExpenseSchemaFixTest` (3) · `SchoolFinanceAuditLogTest > expense lifecycle…`
  · `SchoolManagementRouteGuardTest`: **เปลี่ยนชื่อ** `test_member_with_finance_view_passes_the_gate` → `test_member_with_settings_manage_passes_the_finance_gate` (เคส finance.view ได้ 403 มีใน `FinanceGroupLockdownTest` แล้ว)

### ตรวจแล้ว (เซสชัน cloud · PHP 8.3 + composer `--ignore-platform-req=php` · docker `mirror.gcr.io/library/mysql:8.4` → `migrate` 507 ตัวผ่าน → `test:db:rebuild`)
- sqlite: ไฟล์เป้าหมาย 4 ไฟล์ 34/34 · MySQL (`-c phpunit.mysql.xml`): 34/34 และ `--filter="Expense|Finance|Budget|SchoolManagement|RevenueAuthz"` 52/52
- revert-check: เอาด่านออก → 18 เคสตก (16 ได้ 200/500 แทน 404, 2 ได้ 201/200 แทน 422) · เทสต์ 5 ตัวเดิมบนโค้ดเทสต์เดิมได้ 403 ตรงตาม issue
- full suite sqlite ก่อน/หลัง: 94 → 89 fail — หายไปตรง 5 ตัวเป้าหมาย **ไม่มี fail ใหม่** (89 ที่เหลือเป็นของเดิมในเครื่องนี้: Wallet/Withdraw/ClassSchedule/CoursePurchase ฯลฯ)
- pint: 5 ไฟล์ที่แก้ผ่าน (`--dirty` ผ่าน) · `pint --test` ทั้ง repo ยังตก 6 ไฟล์**เดิม**ที่งานนี้ไม่ได้แตะ (migration 2 ไฟล์, StudentCardsImport, StudentCardController, AnnouncementController, AcademyDonateClaimsOrphanCheck)

### ค้าง / เจอระหว่างทาง (ไม่ได้แก้ — นอกขอบเขต)
- [ ] 🔴 **ลบหมวดรายจ่ายพังทุกครั้ง (500):** `ExpenseCategory::expenses()` ใช้ FK `category_id` แต่คอลัมน์จริงคือ `expense_category_id` → `destroyCategory` ตอบ 500 แม้เป็นหมวดของโรงเรียนตัวเอง (revert-check เห็น 500 ในเคส "destroy category") · แก้บรรทัดเดียวใน model
- [x] ยังไม่ผูกกับโรงเรียน (คลาสเดียวกัน): `academic_year_id` ใน store/update รายจ่าย · `parent_id` ใน storeCategory/updateCategory (ผูกหมวดเข้ากับหมวดแม่ของโรงเรียนอื่นได้) → **แก้แล้วใน branch `claude/expense-fk-scoping`** (หัวข้อบนสุด)
- [x] (เล็ก) index ส่ง `sort_by`/`sort_order` จาก request เข้า `orderBy` ตรง ๆ ไม่มี whitelist → ชื่อคอลัมน์ผิด/ทิศผิดได้ 500 แทน 422 → **แก้แล้วใน branch `claude/expense-fk-scoping`**
- **เจ้าของรันบนเครื่อง:** `php artisan test:db:rebuild` แล้ว `php artisan test -c phpunit.mysql.xml --filter="Expense"` (ยืนยันกับสคีมา dev จริง)

---

## 🟢 2026-11-12 — งบประมาณโรงเรียน (budgets): โค้ดให้ตรงสคีมาจริง + ปิด IDOR + โอนงบใช้ได้ (เสร็จ · branch `claude/happy-curie-m2qgkm`)

**ปัญหา:** `Budget` model + `BudgetController` ใช้คอลัมน์ที่ไม่มีในตาราง (`status`, `category_id`, `created_by`, `expenses.budget_id`)
→ บน MySQL: summary/store/show/close/expenses/destroy ตอบ 500 · activate ตอบ 400 ทุกครั้ง (sqlite ซ่อนบั๊ก summary เพราะ `"status"` กลายเป็นสตริง)

**เจ้าของเคาะ (AskUserQuestion):** (b) **ปรับโค้ดให้ตรงสคีมา ไม่มี migration** (แนวเดียวกับ SM-S4 ของ Expense)
· รายจ่ายของงบ = **หมวดเดียวกัน + อยู่ในช่วง start_date..end_date** ของโรงเรียนเดียวกัน (งบไม่ระบุหมวด = ทุกหมวด) · ลบงบได้เสมอ (ไม่มีรายจ่ายผูกกับงบ)
· หลักฐานว่าสคีมาจริงคือ migration: คอมเมนต์คอลัมน์ใน `SchoolManagementSeeder` · บันทึก SM-S10 (2026-09-09 probe แล้วเจอ `expense_category_id`/`is_active`) · UI อ่าน `budget.is_active`
· ⚠️ **ยังไม่ได้ `SHOW CREATE TABLE budgets/expenses` บน dev DB/production จริง** (เซสชัน cloud เข้าไม่ถึง) — ถ้ามีคอลัมน์ประวัติศาสตร์ต่างจาก migration ให้แจ้ง

### สิ่งที่เปลี่ยน
- **`app/Models/Budget.php`:** fillable/casts ตามตาราง (`expense_category_id`, `period`, `is_active` boolean) · `category()` ชี้ `expense_category_id`
  · ลบ `expenses()` HasMany + `creator()` + STATUS_* → เพิ่ม `expensesQuery()` (Builder · ใช้ `>= start` และ `< end+1 วัน` แทน BETWEEN เพราะ sqlite เก็บ date เป็น "Y-m-d 00:00:00") · `isExceeded()` = remaining < 0 · PERIODS · `scopeActive` ใช้ `is_active`
- **`BudgetController.php`:**
  · index กรอง `is_active`/`expense_category_id`/`period` · store/update ใช้ `expense_category_id` + `period` (enum) · `academic_year_id`/`expense_category_id` **ต้องเป็นของโรงเรียนนี้**
  · update ตรวจ end_date > start_date (เทียบกับค่าเดิมด้วย) · activate/close สลับ `is_active` (ตอบ 400 ถ้าอยู่สถานะนั้นแล้ว) · summary `by_status` = `{active, inactive, exceeded}` + `is_exceeded` ต่อรายการ
  · 🔴 **IDOR:** `{budget}` ไม่ผูกกับ `{academy}` → เพิ่ม `ensureBelongsToAcademy()` (404) ทุกเส้นที่มี `{budget}` · `to_budget_id` ต้องอยู่โรงเรียนเดียวกัน
  · 🔴 **transfer พังมาตลอด:** พารามิเตอร์ชื่อ `$fromBudget` แต่ route คือ `{budget}` → Laravel ฉีด Budget เปล่า → ตอบ 400 "งบไม่พอ" ทุกครั้ง · แก้ชื่อ + ห่อ transaction + `lockForUpdate`
- **เทสต์ใหม่:** `tests/Feature/Academy/BudgetEndpointsTest.php` (16) + `BudgetAcademyScopingTest.php` (7) — ไฟล์ scoping **ไม่เคยมีใน repo มาก่อน** (issue อ้างว่ามี) จึงเขียนใหม่

### ตรวจแล้ว (เซสชัน cloud · docker mysql:8.4 สร้างสคีมาจาก `migrate` แล้ว `test:db:rebuild`)
- 23/23 เขียวทั้ง sqlite และ MySQL · ก่อนแก้: แดง 20 (sqlite) / 21 (MySQL) — summary ผ่านบน sqlite แต่ตกบน MySQL ตรงตาม issue
- full suite MySQL: เทียบ fail list ก่อน/หลังแก้ → **ไม่มี fail ใหม่** (78 ตัวที่ fail อยู่แล้วในเครื่องนี้ ทั้ง Wallet/Withdraw/ClassSchedule ฯลฯ เป็นของเดิม — เครื่องนี้ PHP 8.3 + composer `--ignore-platform-req=php` และสคีมามาจาก migration ไม่ใช่ dev DB)
- `pint --test` ผ่าน 4 ไฟล์ · ไม่ต้องแก้ UI (`SchoolFinanceTab.vue` ใช้แค่ index + `is_active`/ยอดเงิน · `createBudget`/`getBudget` ไม่มีผู้เรียก)

### ค้าง / ข้อควรรู้
- [ ] **เจ้าของรันบนเครื่อง:** `php artisan test:db:rebuild` แล้ว `php artisan test -c phpunit.mysql.xml --filter="Budget"` (ยืนยันกับสคีมา dev จริง) + `SHOW CREATE TABLE budgets` ดูว่าไม่มีคอลัมน์แปลก
- `spent_amount` ยัง**ไม่อัพเดทอัตโนมัติ**เมื่อรายจ่ายถูกอนุมัติ/จ่าย (`updateSpent()` ไม่มีผู้เรียกมาแต่เดิม) → งาน finance buildout (Q3) · ตอนนี้ show อาจแสดงรายจ่ายที่ยอดไม่ตรง spent ที่เก็บไว้
- เจอระหว่างทาง (ไม่ได้แก้): เทสต์ Expense/finance 5 ตัว fail อยู่ก่อนแล้ว (ได้ 403) เพราะ SM-S2 ปิดกลุ่มการเงินด้วย `settings.manage` แต่เทสต์ยังใช้สมาชิก `finance.view/manage` · `ExpenseController` show/update/approve ฯลฯ ไม่ตรวจ `expense->academy_id` (IDOR แบบเดียวกัน)

---

---

## 🟢 2026-11-12 — งบประมาณโรงเรียน: ปิด IDOR ข้ามโรงเรียน + แก้ `transfer` ผูกงบผิดตัว (เสร็จ · branch `claude/magical-lamport-acd9rn`)

ledger งบประมาณภายในของโรงเรียน (ไม่ใช่แต้ม/กระเป๋าเงินผู้ใช้) · แผน §1.4 ใน [`plans/disable-p2p-value-transfers.md`](plans/disable-p2p-value-transfers.md)

### บั๊กที่ยืนยันด้วยเทสต์ (บนโค้ดเดิม)
1. **IDOR:** กลุ่ม `{academy}/budgets` ไม่มี `scopeBindings()` ⇒ ผู้มี `settings.manage` ของโรงเรียน A ใส่ id งบของ B ใต้ URL ของ A ได้
   · `PATCH` แก้ชื่อ/ยอดงบของ B ได้ (200) · `add-funds` เติมยอดให้งบของ B ได้ (200) · route อื่นที่ไม่ 200 ก็เพราะพังด้วยเหตุผลอื่น (ดูข้อ 3) ไม่ใช่เพราะมีด่าน
2. **`transfer` ผูกงบผิด:** พารามิเตอร์ชื่อ `$fromBudget` ไม่ตรง `{budget}` ⇒ ได้ `Budget` เปล่า ⇒ โอนภายในโรงเรียนเดียวกันตอบ 400 "งบประมาณต้นทางไม่เพียงพอ" ทุกครั้ง
   · `to_budget_id` แค่ `exists:budgets,id` (ข้ามโรงเรียนได้) · `different:<id>` เทียบกับ**ชื่อฟิลด์**ไม่ใช่ค่า ⇒ กันโอนเข้างบเดิมไม่ได้
   · ⚠️ revert-check เจอ: ถ้าแก้แค่ข้อ 2 โดยไม่ใส่ `scopeBindings()` ⇒ `POST /academies/A/budgets/{งบของ B}/transfer` ดูดเงินของ B เข้างบ A ได้ (200) — **สองข้อต้องไปด้วยกัน**

### งานที่ทำ
- `routes/learn/academy.php` กลุ่ม budgets ใส่ `->scopeBindings()` (แบบเดียวกับ students lifecycle / rollover batches)
- `Academy::budgets()` HasMany (scopeBindings ใช้ relation นี้)
- `BudgetController::transfer` → `Budget $budget` · `to_budget_id` = `integer` + `Rule::exists(...)->where('academy_id', ...)` + `Rule::notIn([ต้นทาง])` + ข้อความไทย · หา `$toBudget` ผ่าน `$academy->budgets()`
- เทสต์ใหม่ `tests/Feature/Academy/BudgetAcademyScopingTest.php` 13 เคส: ข้ามโรงเรียน 8 route → 404 + ยอดไม่เปลี่ยน · โอนในโรงเรียนเดียวกันยอดถูก · ปลายทางข้ามโรงเรียน/งบเดิม → 422 · ยอดไม่พอ → 400

### ตรวจแล้ว
- Pint ผ่าน · sqlite 13/13 · MySQL 8.4 (docker, สคีมาจาก `php artisan migrate` ไม่ใช่สำเนา DB dev) 13/13
- revert-check: เอา `scopeBindings()` ออก → 8 เคสข้ามโรงเรียนตก · คืนชื่อ `$fromBudget` → 3 เคส transfer ตก
- `SchoolManagementRouteGuardTest > member with finance view passes the gate` ตกอยู่ก่อนแล้ว (stash ยืนยันทั้ง sqlite/MySQL — ขัดกับ `FinanceGroupLockdownTest` ที่ล็อก fee-structures ไว้ที่ `settings.manage`)

### เจอระหว่างตรวจ (นอกงานนี้ · ยังไม่แก้)
- 🔴 **schema drift ของงบประมาณ:** migration ไม่มี `budgets.status/category_id/created_by` และ `expenses.budget_id` แต่ model/controller ใช้
  ⇒ บนสคีมาจาก migration: `store`/`show`/`close`/`expenses`/`destroy` = 500 · `activate` = 400 เสมอ · `summary` 500 บน MySQL (sqlite ผ่านเพราะ `"status"` กลายเป็น string literal)
  · UI `SchoolFinanceTab.vue` เรียก create/show → น่าจะพังอยู่ · **ต้องเช็ค `SHOW CREATE TABLE budgets` บน DB dev/prod ก่อนเคาะว่าฝั่งไหนถูก**
- `transfer` ไม่ห่อ transaction/lock ⇒ โอนพร้อมกันสองครั้งอาจทำยอดติดลบได้ (ยังไม่แก้)

---

---

## 🟡 2026-11-12 — ซ่อมหน้าจัดการคูปองของแอดมิน `/api/admin/coupons` + `/nuxnan-admin/coupons` (commit `da5d6ad` `5654d47` · branch `claude/serene-pasteur-n2kgj5` · รอ review PR)

### เจ้าของเคาะ (2026-11-12)
- **มูลค่าคูปองแอดมิน = หักจากแต้ม/เงินของแอดมินผู้สร้างเอง** (ไม่สร้างมูลค่าใหม่ / ไม่ mint) → ใช้ `CouponService::createPointsCoupon/createWalletCoupon` เดิม
- **ผู้ออกคูปอง = มี `permission:coupon-create` + เป็น Plearnd admin (หรือ super admin)** → VENDOR / ADMIN role เฉย ๆ ได้ 403
- **Phase 2 ไม่ทำในงานนี้** — ⚠️ บรีฟบอกว่า Phase 2 (ปิดคูปองสมาชิก + แลกได้เฉพาะคูปองของ Plearnd admin) เสร็จแล้ว 2026-11-12 แต่**โค้ดบน main ยังไม่มี** (`CouponService`/`CouponController` ไม่มีด่าน `isPlearndAdmin`) สมาชิกยังสร้างคูปองได้ และแลกคูปองใครก็ได้ — ถ้าทำไว้ที่อื่นแล้วยังไม่ push ให้ push

### งานที่ทำ
- **BE `da5d6ad`:** closure เดิมพังทุกตัว (relation `creator`/`usedBy` ไม่มี → 500 · เขียนคอลัมน์ `code`/`type`/`creator_id` + status `unused` ที่ไม่มีจริง)
  · `Api/Admin/AdminCouponController` แทน closure (ชื่อ route เดิม) · group ติด `plearnd_admin` + `permission:coupon-*` (เพิ่ม `coupon-list` ให้ index/show — รายการโชว์รหัสเต็ม ใครเห็นก็แลกได้)
  · update รับแค่ `description` + `expires_at` (ต้องเป็นอนาคต) — amount/type/code/status ล็อก
  · DELETE = **ยกเลิก + คืนยอดให้ผู้สร้างคูปอง** (ไม่ใช่แอดมินที่กด) เฉพาะคูปองที่ยังไม่ถูกแลก · แถวไม่ถูกลบ (`CouponService::cancelCouponByAdmin`)
  · `redeemCoupon` ล็อกแถวคูปอง (`lockForUpdate`) กันแลกซ้ำพร้อมกัน/แลกชนกับยกเลิก
  · `AdminCouponResource` (`display_status`: active ที่เลยวันหมดอายุ = expired · `creator.is_plearnd_admin`) · audit log ทุก create/update/cancel
  · เทสต์ `tests/Feature/Coupons/` 21 ตัว: ทุก endpoint + สิทธิ์ + แลกผ่าน `/api/coupons/redeem` แล้ว ledger ถูก (ผู้สร้างในเทสต์เป็น Plearnd admin เสมอ → ยังผ่านเมื่อ Phase 2 มา)
- **UI `5654d47`:** หน้าเดิมเป็นฟอร์ม "โค้ดส่วนลด %/บาท" ที่ backend ไม่มีเลย + `$fetch` ตรง + mock data → เขียนใหม่ทั้ง 3 หน้า + `composables/useAdminCoupons.ts` (useApi)
  · create โชว์ยอดของแอดมิน + "หักจากบัญชี/คงเหลือ" และบล็อกปุ่มถ้ายอดไม่พอ · หลังสร้างโชว์รหัส + คัดลอกทั้งหมด

### ตรวจแล้ว
- Pint ผ่าน · sqlite 21 passed · **MySQL 8 (strict) 21 passed** — หมายเหตุ: สคีมา MySQL ในคลาวด์สร้างจาก `migrate` (ปิด FK check ตอน migrate) ไม่ใช่สำเนา DB dev
- revert-check: เอา closure เดิมกลับ → 20/21 ตก
- full suite sqlite: 46 fail **ชุดเดียวกับ origin/main เป๊ะ** (เทียบใน worktree) — ของเดิม เช่น `Wallet/*` ตกเพราะ CHECK ของ `transaction_type` บน sqlite ไม่มี `transfer_out`
- จอจริง 375/768/1280 (Nuxt dev + artisan serve + MySQL): ไม่มี scroll แนวนอน · console ไม่มี error · ไล่ flow สร้าง→คัดลอก→แก้→ยกเลิก ledger ถูก (spend 200 → refund 150)
- **ยังไม่ตรวจ:** `npm run build` · ไอคอน Iconify ไม่ขึ้นในคลาวด์ (CDN ถูกบล็อก — ไม่ใช่โค้ด)

### เจอระหว่างทาง (นอกงานนี้)
- `layouts/NuxnanAdminLayout.vue:307` `<main class="px-0 py-4 lg:p-6">` → ทุกหน้าแอดมินชิดขอบจอต่ำกว่า `lg` (ไม่มี gutter)
- `ui/package-lock.json` ไม่ sync กับ `package.json` (`npm ci` ล้ม: ขาด pinia@3.0.4 ฯลฯ)

---
## 🟢 2026-11-04 — ปิดการโอนแต้ม/เงินระหว่างสมาชิก (เสร็จ · commit `ff5801cb` `43012727` `969d6a74` · pushed)

เจ้าของสั่ง: "ปิดการโอนแต้ม-เงินระหว่างสมาชิกอย่างเดียวก่อน เดี๋ยวค่อยวิเคราะห์ระบบอย่างละเอียดอีกที"
แผนเต็ม (ภาษาไทย รวมช่องทางมูลค่าอื่นที่ยังไม่ทำ): [`.agents/plans/disable-p2p-value-transfers.md`](plans/disable-p2p-value-transfers.md) — รอบนี้ทำแค่ Phase 1 + 3

### งานที่ทำ
- **BE `ff5801cb`:** flag `economy.p2p_transfers_enabled` (env `ECONOMY_P2P_TRANSFERS_ENABLED`, default **false**)
  · ด่านชั้นแรกต้นเมธอด `PointsService::transfer` / `WalletService::transfer` → โยน `AccountEconomyRestrictedException::transfersDisabled()`
  · `/api/points/transfer` + `/api/wallet/transfer` ตอบ **403 ก่อน validate** (กันใช้ endpoint สุ่มหา user id)
  · `/users/search` ยังอยู่ (ใช้ใน `InviteMemberModal.vue` ×2) แก้แค่คอมเมนต์ใน `routes/api.php`
  · เทสต์ใหม่ `tests/Feature/Wallet/P2PTransferDisabledTest.php` 6 ตัว · fixture 6 ไฟล์ที่ต้องสร้างประวัติการโอนเปิด flag ใน `setUp()`
- **UI `43012727`:** ลบแท็บ/ปุ่ม/การ์ด/ฟอร์มโอนใน `pages/Earn/Points.vue` + `Wallet.vue` · ลบ `transfer()` ใน `usePoints`/`useWallet` และ `TRANSFER_MIN_AMOUNT`
  · Wallet กรอง `?tab=` ด้วย whitelist → ลิงก์เก่า `?tab=transfer` ตกไปหน้าภาพรวม
  · การ์ดภาพรวมเหลือ 3 ใบ → ใบสุดท้าย `md:col-span-2` ไม่ให้ค้างครึ่งแถว
  · **เก็บไว้ตั้งใจ:** label/ไอคอน/ตัวกรอง `transfer_in`/`transfer_out` ในประวัติ (ledger เก่า: โอนแต้ม 412 + โอนเงิน 15 รายการ) และเครื่องมือแอดมินสืบ/ย้อนการโอน
- **UI `969d6a74`:** แถวประวัติ 3 คอลัมน์ใน Points.vue พังบนมือถือมาก่อนแล้ว (label "โอนแต้มให้" กว้าง 7px เรียงแนวตั้ง + ยอดล้นการ์ด) → มือถือซ้อน 2 ชั้น, `sm:` ขึ้นไปเหมือนเดิม

### ตรวจแล้ว
- Pint ผ่าน · MySQL (`-c phpunit.mysql.xml`) 40 passed + 1 fail ที่ fail อยู่ก่อนแล้ว (`FraudRemediationTest > reverse points transfer…` `'0.00'` vs `0` — stash ยืนยันว่า fail บนโค้ดเดิม)
- revert-check: เอา guard ออก เทสต์ใหม่ตก (ได้ 200/422 แทน 403)
- จอจริง 375/640/768/1280: ไม่มี UI โอนเหลือ · ประวัติการโอนเก่าแสดงได้ · ไม่มี scroll แนวนอน · console ไม่มี error
- **ยังไม่ตรวจ:** `npm run build` (เจ้าของรัน)

### งานที่ค้าง (TODO ต่อ — ตามแผน รอเจ้าของสั่ง "วิเคราะห์ละเอียด")
- [ ] 🔴 **Phase 0** ช่องสร้างมูลค่าเอง (ร้ายแรงกว่าการโอน): **ตัวแรกสุด `POST /forgot-password/exchange/{user}` เติมแต้มให้ใครก็ได้ ไม่ตรวจแอดมิน ไม่เขียน ledger (แผน Phase 0 ข้อ 0 · D6 เคาะแล้ว: ฟีเจอร์ยังใช้ เพดาน 100 บาท/ครั้ง) → ✅ แก้โค้ดแล้ว 2026-11-04 (admin gate + max:100 + ledger, getuser gate) · เหลือตรวจ prod ด้วยการเทียบ users.pp กับ ledger** · ✅ 2026-11-04 ลบ `/wallet/deposit` + `/points/refund` แล้ว, `/points/xp/earn` เก็บไว้แต่ whitelist เกม + ≤100/ครั้ง + ≤500/วัน/เกม (`config/economy.php` game_xp) · agy opus quota หมด (รีเซ็ต ~2026-11-10) ใช้ `gemini-4-argon-high` แทนได้ · · `POST /wallet/deposit` เติมเงินตัวเองได้ไม่ต้องมีสลิป · `POST /points/refund` เพิ่มแต้มตัวเองได้ · `POST /points/xp/earn` — route อยู่ใน `routes/earn/points-wallet.php` (แผน §1.3, §3 Phase 0) + ต้องตรวจ production แบบอ่านอย่างเดียว
- [ ] Phase 2 คูปองผู้ใช้ = โอนแบบนิรนาม (`routes/earn/coupons.php` · 2 ใบยังใช้ได้ รวม 340 แต้ม · เคาะ D2 ก่อน)
- [ ] Phase 5 แคมเปญ/บริจาค/ขายคอร์ส (เคาะ D3 ก่อน) · ~~IDOR `budgets/{budget}/transfer` (แผน §1.4)~~ ✅ แก้แล้ว 2026-11-12 (ดูหัวข้องบประมาณด้านบนสุด)

---

- [ ] Phase 5 แคมเปญ/บริจาค/ขายคอร์ส (เคาะ D3 ก่อน) · ~~IDOR `budgets/{budget}/transfer` (แผน §1.4)~~ ✅ แก้แล้ว 2026-11-12 (ดูบันทึกด้านบน)

---

- [x] Phase 2 คูปองผู้ใช้ = โอนแบบนิรนาม — ✅ ทำแล้ว 2026-11-12 (ดูบันทึกด้านบน)
- [x] Phase 5 แคมเปญ/บริจาค/ขายคอร์ส — ✅ ทำตามคำแนะนำ D3 แล้ว 2026-11-12 (ดูบันทึกบนสุด) · IDOR `budgets/{budget}/transfer` (แผน §1.4) ยังไม่ทำ — แยกเป็นงานต่างหาก
- [x] ข้อความ "โอนแต้ม/โอนเงิน" ที่อื่น — ✅ ไล่ครบแล้ว 2026-11-12 (อ่านโค้ดอย่างเดียว ไม่ได้แก้ไฟล์ · ไม่ได้ตรวจจอ) **ไม่เหลือจุดไหนโฆษณา/เปิดทางโอนระหว่างสมาชิก**
  · ไม่มีผู้เรียก `/points/transfer` · `/wallet/transfer` · `?tab=transfer` · `transfer()` เหลือใน `ui/` · `i18n/locales/*.json` ไม่มี key เรื่องโอน
  · ที่เหลือทั้งหมดจัดได้ 5 กลุ่ม (เก็บไว้ทุกกลุ่ม): (1) สลิป/โอนเงินผ่านธนาคาร — ฝากเงิน ถอนเงิน โฆษณา บริจาคเงินสด (2) label ประวัติ `transfer`/`transfer_in`/`transfer_out` — `Points.vue`, `Wallet.vue`, `PointsTransactionCard`, `UnifiedTransactionCard`, `DashboardActivityFeed`, model `PointsTransaction`/`WalletTransaction` (3) เครื่องมือแอดมินสืบ/ย้อนการโอน — `nuxnan-admin/wallet`, `points`, `users/[id]`, `WithdrawalFundSourceService`, `FraudRemediationService` (4) โรงเรียน→คอร์ส `academy/allocations/*` (ไม่ใช่ P2P) (5) บริจาคแต้มเข้ากองกลางคอร์ส/โรงเรียน + กดรับ — `SupportDonationModal`, `CourseDonorCard:347` "กำลังโอนแต้มสนับสนุนให้คุณ" → เป็นช่องทางมูลค่าของ Phase 5 (รอ D3) ไม่ใช่เรื่องข้อความ
  · ทางเลือก (Phase 4 ในแผน ยังไม่ทำ): `pages/Admin/Wallet.vue:273` สถิติ "โอนเงินทั้งหมด" จะหยุดนิ่งเพราะปิดโอนแล้ว — เปลี่ยนเป็น "โอนเงิน (ย้อนหลัง)" หรือซ่อนเมื่อ flag ปิดก็ได้

### Context สำคัญ
- **ห้ามเปิด flag คืนเอง** — ต้องเป็นการตัดสินใจของเจ้าของระบบ
- เทสต์ใหม่ที่ต้องสร้างประวัติการโอนต้อง `config(['economy.p2p_transfers_enabled' => true])` ใน `setUp()` ไม่งั้น `PointsService::transfer` โยน exception
- รูป avatar ผู้รับบางคนแตกในประวัติบนเครื่อง dev = ไฟล์ใน `storage/app/public/avatars/` ไม่มีในเครื่อง (ข้อมูล ไม่ใช่โค้ด)

### Branch / Git State
- Branch: `main` · Uncommitted: ไม่มี · Push: pushed พร้อม commit worklog นี้

---

## 🟡 2026-11-03 — ผูกรายวิชาส่วนตัวเข้าสังกัดโรงเรียน (implement แล้ว · ยังไม่ commit · รอตรวจจอ)

สเปค + คำตอบ Q1–Q8 (ใช้ตามคำแนะนำ เจ้าของเคาะ "เลือกตามที่แนะนำ"): [`.agents/specs/course-academy-affiliation.md`](specs/course-academy-affiliation.md)
- **BE:** `Academy::canHostCourse()` + `scopeHostableBy` (isAdmin หรือครู status 2) · `Course::canAttachToAcademy/canDetachFromAcademy`
  · `CourseAffiliationController` — `GET /api/me/course-host-academies`, `PATCH|DELETE /api/courses/{course}/academy` (resync `courses_offered` + AuditLog · ถอนไม่ได้ถ้าอยู่ใน `curriculum_courses`)
  · **ปิดช่องโหว่:** `POST /api/courses` ตรวจสิทธิ์ `academy_id` · `PUT /api/courses/{id}` ไม่รับ `academy_id`/`user_id`/`instructor_id` แล้ว
  · `AcademyCourseController::store` ใช้ `canHostCourse()` แทนโค้ด inline (เพิ่ม: ปฏิเสธโรงเรียนที่ archived)
- **FE:** `useCourseAffiliation.ts` · ช่องเลือกสังกัดใน `CreateNewCourse.vue` · `CourseAffiliationCard.vue` ในหน้า settings (+2 บรรทัด)
- **ตรวจแล้ว:** `CourseAffiliationTest` 15 + `CourseCreateThresholdTest` 10 = 25 passed บน MySQL · pint ผ่าน · revert-check: 2 เทสต์ความปลอดภัยตกเมื่อเอาโค้ดเดิมกลับ
- **ตรวจจอแล้ว (375/768/1280):** การ์ดผูก→ถอน→ผูก→ถอน ครบวงบนคอร์ส 16 (คืนสภาพ academy_id=NULL แล้ว) · ช่องเลือกสังกัดหน้า create ไม่มี scroll แนวนอน · console ไม่มี error
  · ผลข้างเคียงบน dev DB: `academies.courses_offered` ของโรงเรียน 1 ถูก resync 22→23 (ค่าจริง) + audit_logs 4 แถว
  · บั๊กที่เจอตอนตรวจจอแล้วแก้: การ์ดอ่าน `course.academy` (ไม่มีจริง — [id].vue ส่งผ่าน `inject('academy')`) และ `refreshCourse()` คืน cache ของ store → อัพเดทจาก response + `invalidateCourse()`
- **ยังไม่ตรวจ:** `npm run build` (เจ้าของรัน)
- **เจอระหว่างตรวจ (นอกงานนี้):** หน้า settings ที่ ~1280px คอลัมน์ "การเผยแพร่" ถูกบีบแคบจนข้อความไทยแตกแนวตั้ง
- **ตามมา:** แอดมินโรงเรียนถอนรายวิชาได้ทาง API แต่ยังไม่มีปุ่มฝั่งหน้าแอดมินโรงเรียน (หน้า settings ของรายวิชาเปิดได้เฉพาะ course admin)
  · `components/learn/course/CourseSettings.vue` เป็นโค้ด Inertia ที่ตายแล้ว ลบได้

---

## 🟢 2026-10-20 — เกมพิมพ์ Play/Games/typing: รวมขั้นตอนตั้งค่าทุกโหมดให้เป็นรูปแบบเดียว (เสร็จ · commit `1509bd63`)

### ปัญหา
Key Training ตั้งค่าซ้ำ 2 ที่ (Lobby + หน้า play) และแต่ละโหมดวางการตั้งค่าคนละที่
(5 โหมดตั้งใน Lobby, Key Training ตั้งในหน้า play) → ผู้ใช้สับสน · เจ้าของเคาะทิศ = "ตั้งค่าที่หน้า play ทุกโหมด"

### สิ่งที่ทำ
- **เพิ่ม [`ui/components/games/typing/TypingGameSetup.vue`](../ui/components/games/typing/TypingGameSetup.vue)** = setup gate ร่วมบนหน้า play
  (header โหมด + Language + Lesson/Difficulty + START · mobile-first)
- **[play.vue](../ui/pages/Play/Games/typing/play.vue):** `started` ref → โชว์ setup gate ก่อน แล้ว mount โหมดด้วย `:auto-start="true"` หลังกด START
  → component โหมด mount **หลัง**เลือกค่าแล้ว เลี่ยงกับดัก `useTypingGame` ที่จับ lang/difficulty ครั้งเดียวตอน setup (แก้ค่าหลัง mount จะไม่ re-fetch)
- **modes:** เพิ่ม prop `autoStart` (default false → ไม่กระทบ race.vue/daily.vue) — word/time/sentence เรียก `startCountdown()`, key training เรียก `start()` ข้าม idle configurator เดิม
- **[index.vue](../ui/pages/Play/Games/typing/index.vue) (Lobby):** ตัด settings panel ออก เหลือสรุปโหมดที่เลือก + ปุ่มไปต่อ

### ตรวจแล้ว (browser 375px + desktop)
Key Training / Word Typing / Monster Battle (Phaser) ไหลผ่าน gate เหมือนกันครบ · ไม่มีหน้า "Ready?" ซ้ำ · console error มีแต่ 401 Guest (ไม่เกี่ยว)

---

## 🟡 2026-10-14 — เมนู #23 รายได้: audit [1]+[2] เสร็จ · security แข็งแรง · เจอ authz inconsistency · รอเจ้าของเคาะ Q1–Q3

### สถานะ: ไฟล์รอง [`.agents/school-admin/23-revenue.md`](school-admin/23-revenue.md) · OVERVIEW #23 "Phase 1 done"→🟡 (มีรายละเอียด)
สแกน FE `revenue.vue` (109 บรรทัด · 4 แท็บ + page guard) + 4 component (`academy/revenue/`) + `useAcademyRevenue` + BE `AcademyRevenueController` (389 บรรทัด) + routes revenue group

### ค้นพบ: ปลอดภัย แต่โมเดลสิทธิ์ขัดกัน
- **security แข็งแรง:** tenant check (`academy_id` → 403) ทุก mutating method · per-route gate finance.view/manage · page guard redirect · G18 (support-summary privacy) ปิดแล้ว · ไม่มี P0
- **authz inconsistency (finding หลัก):** controller บังคับ `$academy->isAdmin($user)` ขัดกับ route + FE ที่ใช้ `finance.view`/`finance.manage`
  - **G1** `campaignsIndex` ต้อง isAdmin แต่ route+tab gate finance.view → finance.view (non-admin) เห็นแท็บแคมเปญแต่โหลด 403
  - **G2** approve/reject/campaigns store/update ต้อง isAdmin ไม่รับ `finance.manage` → **สิทธิ์ finance.manage ใช้ไม่ได้จริง** (มอบงานการเงินให้ฝ่ายไม่ได้) · FE โชว์ปุ่มตาม can('finance.manage') → กด 403 · คลาสเดียวกับ EnrollmentPolicy G1
  - G3 FE `visibleTabs`/ปุ่มไม่ตรงกับ API · G4 resolve academyId by name (ไม่ inject) · G5 การเงินอื่น (fee/tuition/payments/expenses/budgets) อยู่ #8

### รอเจ้าของเคาะ
- **Q1** แก้ authz: ให้ finance.view ดูแคมเปญ + finance.manage จัดการได้ (แนะนำ ตรง route+FE+catalog) หรือคง owner/admin เท่านั้น (แล้วซ่อน tab/ปุ่ม)?
- **Q2** #23 รวมการเงินอื่น (#8) เข้ามาไหม? · **Q3** Phase 2 (export/กราฟ/filter) หรือปิดที่ parity หลังแก้ G1/G2?
- audit อย่างเดียว · push ไฟล์ audit + OVERVIEW + worklog (branch เดียวกับ PR #42)

---

## 🟡 2026-10-13 — เมนู #22 ประวัติกิจกรรม: audit [1]+[2] เสร็จ · โมดูลแข็งแรง ไม่มี P0 · รอเจ้าของเคาะ Q1–Q3

### สถานะ: ไฟล์รอง [`.agents/school-admin/22-activity-log.md`](school-admin/22-activity-log.md) · OVERVIEW #22 ⚪→🟡
สแกน FE `activity-log/index.vue` (370 บรรทัด timeline + stats 4 การ์ด + filter + pagination) + BE `MemberActivityLogController` (285 บรรทัด) + routes + MemberActivityLog scopes

### ค้นพบหลัก: ต่างจาก #12–14 — เมนูนี้โตเต็มวัยและปลอดภัย
- **security ปิดแล้ว (G29):** group `{academy}/activity-log` ติด `academy.permission:members.view,reports.view` (เดิม auth:api เปล่า)
- controller ใช้ `forAcademy()` scope ทุกเมธอด (tenant-safe) · eager-load user/targetUser (กัน N+1) · filter ครบ (action/category/user/target/department/date) · response shape ตรง FE
- ไม่มี gap P0 · finding เป็น **FE polish + feature เสริม**

### Gap (รายละเอียดใน 22-activity-log.md §5)
- **G1 🟡** FE ใช้ `useNuxtApp().$api` ตรง + refetch academy by name แทน `useApi`+inject academyId (ผิดแนว CLAUDE.md + ยิงเกิน)
- **G2 🟠** หน้า hardcode สีสว่าง (`bg-white`/`text-gray-900`) ไม่มี `dark:` เลย → dark mode พัง
- **G3 🟡** การ์ด "กิจกรรมทั้งหมด" = `stats.total` ซึ่งเป็นยอด 30 วันล่าสุด (label ลวง)
- **G4 🟡** avatar bind `profile_photo_path` (relative) → รูปแตก (หนี้ photo-path ทั้งระบบ)
- **G5 ⚪** feature เสริม: drill-down รายคน (`getMemberLogs` มี backend แต่ FE ไม่เรียก) · กราฟ by_day · ท็อป active_users · export · ค้นหาผู้ทำ/เป้าหมาย
- **G7 🟡** "ประวัติการแก้ไข" (AuditLog entity) เป็นคนละระบบ อยู่ #8/platform — เคาะว่า #22 รวมด้วยไหม

### เคาะ Q1–Q3 + ลงมือ AL-S1..S6 แล้ว (2026-10-14 · Claude เขียนคลาวด์ · php -l ผ่าน · เจ้าของรันเทสต์/build)
- **Q1 = polish + feature · Q2 = รวม audit entity · Q3 = photo-path เฉพาะเมนู**
- **BE:** migration `audit_logs.academy_id` (nullable/reversible/ไม่ backfill) · `AuditLog` fillable+scopeForAcademy
  · `AuditLogService::log()` เติม academy_id อัตโนมัติจาก `entity->academy_id` · `AuditLogController::academyIndex` + `GET /{academy}/audit-logs` (reports.view)
  · `MemberActivityLogController::export` (xlsx/csv) + `MemberActivityLogExport` + route export
- **FE:** เขียน `activity-log/index.vue` ใหม่ — useApi+inject (G1) · dark mode ครบ (G2) · label "(30 วัน)" (G3)
  · 2 แท็บ กิจกรรมสมาชิก/ประวัติการแก้ไข · กราฟ by_day (overflow-x) · ท็อป active_users · ปุ่ม export Excel/CSV (getBlob)
  · drill-down = คลิกชื่อผู้ทำ/เป้าหมาย → โฟกัส filter `user_id`/`target_user_id` (แทน getMemberLogs เพราะ log มี user.id) · avatar ผ่าน `useAvatar` (G4)
- **เทสต์:** `AcademyAuditLogTest` (academyIndex tenant-scope=2 · export 200 · non-member 403 ทั้งสองเส้น)
- **Q2 ข้อจำกัด:** log เก่า academy_id=null → ประวัติการแก้ไขเริ่มนับจากนี้ · backfill log เก่า = งาน owner-gated แยก ถ้าต้องการย้อนหลัง
- **เหลือ AL-S7 เจ้าของ:** `php artisan migrate` + `test -c phpunit.mysql.xml --filter=AcademyAuditLog` + pint + build + ตรวจจอ
- push ชุด BE (commit ก่อน) + FE/test/docs · branch เดียวกับ PR #42

---

## 🟡 2026-10-13 — เมนู #21 สถิติและรายงาน: audit ขั้น [1]+[2] เสร็จ · พบ gap 7 ข้อ · รอเจ้าของเคาะ Q1–Q3

### สถานะ: ไฟล์รอง [`.agents/school-admin/21-reports.md`](school-admin/21-reports.md) · OVERVIEW #21 ⚪→🟡
ต่อจากลูป school-admin (ถัดจาก #16) · สแกน FE `admin/reports.vue` (153 บรรทัด) + เมนู `admin.vue` + `SchoolReportsTab`
+ BE `AnalyticsController` (993 บรรทัด) · `ReportController` · routes analytics/reports/members·stats · `CheckAcademyPermission` · `AcademyRole` templates

### ค้นพบหลัก: backend รวยกว่าหน้าจอมาก
- หน้า #21 เป็น **hub บาง ๆ** (การ์ดสรุป 4 + 4 กล่องลิงก์ไปเมนูอื่น) เรียกแค่ 2 endpoint: `analytics/dashboard-stats` + `members/stats`
- backend analytics เต็มชุด (overview/snapshots/KPI/trends/comparisons/alert-rules) + report module #2 (definitions/saved/schedules/exports)
  มีอยู่ gate `reports.view` แล้ว **แต่หน้า #21 เข้าไม่ถึงเลย** · report builder ปัจจุบันฝังใน **เมนู #8** ไม่ใช่ #21
- `reports.view` ผูก role: director/admin/registrar/owner (teacher ไม่ได้ — สมเหตุผล)

### Gap (รายละเอียดใน 21-reports.md §5)
- **G1 🔴** `GET /{academy}/members/stats` อยู่ในกลุ่ม `auth:api` เปล่า ไม่มี `academy.permission` + ในเมธอดไม่มี tenant check
  → ใครล็อกอินก็อ่านสถิติสมาชิก/การกระจายบทบาทของโรงเรียนไหนก็ได้ (คลาสเดียวกับ #8 G1)
- **G2 🟠** การ์ด "บุคลากร" อ่าน `stats.by_role.teacher` แต่ BE คืน `role_distribution.teacher` → **staff = 0 เสมอ**
- **G3 🟠** การ์ด "ห้องเรียน" ผูก `classes_today` (คาบวันนี้) ไม่ใช่จำนวนห้อง · `pending_grading` ดึงมาแต่ไม่โชว์
- G4 หน้าไม่มี guard ระดับ page (พึ่งเมนู show + backend) · G5 analytics เชิงลึกเข้าไม่ถึงจากหน้า
- G6 `dashboardStats` ไม่คืน total_staff/total_classrooms · G7 report builder อยู่ใต้ #8 (ชื่อเมนูคือ #21)

### เคาะ Q1–Q3 + ลงมือ R-S1/S2/S3/S5 แล้ว (2026-10-13 · Claude เขียนคลาวด์ · php -l ผ่าน · เจ้าของรันเทสต์/build)
- **Q1 = คง hub-ลิงก์** (ซ่อม G1/G2/G3 · ไม่ทำแดชบอร์ด analytics เชิงลึก → R-S4 ตัดทิ้ง)
- **Q2 = report builder โผล่ใต้ #21** · **Q3 = endpoint ใหม่ `reports/summary`**
- **✅ R-S1 (G1):** route `members/stats` เติม `academy.permission:members.view` — ปิด cross-tenant leak
- **✅ R-S2 (G6):** `ReportController::summary` + `GET /{academy}/reports/summary` (gate reports.view)
  คืน students(members role=student)/staff(StaffProfile)/classrooms(Classroom)/courses — try/catch กันตารางหาย
- **✅ R-S3 (G2/G3):** reports.vue เรียก summary เดียว ผูกการ์ด 4 ตัวตรงฟิลด์ (เดิม staff อ่าน `stats.by_role` ผิด=0 · "ห้องเรียน" โชว์ classes_today)
- **✅ R-S5 (G7):** ฝัง `<SchoolReportsTab :academy-id>` ใต้หน้า (border-t · ไม่ซ้อนหัว)
- **เหลือ R-S6 เจ้าของ:** `php artisan test -c phpunit.mysql.xml --filter=ReportsSummary` (ถ้าเขียนเทสต์) · `pint` · `npm run build` · ตรวจจอ 375/768/1280
- **หนี้ข้ามเมนู:** `members/search`·`filter-options`·`invitations` มีรูเดียวกับ G1 (กลุ่ม `auth:api` เปล่า) → ฝากเมนู #2 ปิด (ไม่ขยาย PR นี้)
- PR [#42](https://github.com/UtaiSalem/nuxnan/pull/42) (draft) — push เพิ่มโค้ดรอบนี้
## 🔍 2026-10-13 — เมนู #20 ประกาศ: audit + ปิด gap ที่ตัดสินได้ (AN-S1)

ไฟล์รอง: [`.agents/school-admin/20-announcements.md`](school-admin/20-announcements.md) · branch `claude/funny-meitner-06is0f`

**เมนูสุก · tenant+authz ครบ — ไม่มี P0** · `AnnouncementController` (academy) · scope academy/department/classroom + targeting · routes gated (member + writes `announcements.manage`) · tenant check (`academy_id!==→404`) ทุก write+show · index มี scope-authz (ฝ่าย=สมาชิกฝ่าย · ห้อง=ครูประจำชั้น/นักเรียนในห้อง) · nav `admin.vue:220` ถูกแล้ว (`announcements.view/manage`)

Claude เขียนเอง (cloud ไม่มี vendor/agy) `php -l`:
- **G1 (P2) แก้แล้ว:** controller `isAcademyAdmin` เดิม=`$academy->isAdmin()` (owner/academy_admins เท่านั้น) **ขัดกับ route `announcements.manage`** (ผ่าน userCan) ⇒ director/custom role ที่ถือคีย์ผ่าน route แต่โดน controller 403 · แก้เป็น `userCan('announcements.manage')` (ครอบ isAdmin · ไม่มีใครเสียสิทธิ์)
- **G3 (P3) แก้แล้ว:** `store` เพิ่ม `validateScopeBelongsToAcademy` → scope_id (ฝ่าย/ห้อง) ต้องอยู่ในโรงเรียน ไม่งั้น 422
- **test gap ปิด:** `AnnouncementAuthzTest` 5 เคส (custom role manage สร้างได้ · view-only 403 · non-member 403 · cross-academy show 404 · scope_id นอกโรงเรียน 422)

**✅ G2 ปิดแล้ว (AN-S2 — เจ้าของเคาะ "เปิดเลย"):** เปิดครู (`announcements.create.own`) สร้าง/จัดการประกาศ**เฉพาะห้องที่ตนเป็นครูประจำชั้น**
- BE: route store/update/publish/unpublish/destroy รับ `create.own,create,manage` (stats คง manage) · store บังคับ scope=classroom + `teacherOwnsClassroom` (homeroom_teacher_id===user) · `canModifyAnnouncement` (ผู้จัดการ หรือ ครูเจ้าของประกาศ+ห้องตน) ใน update/publish/unpublish/destroy
- FE `admin/announcements.vue`: gate ครูเข้าได้ · `canManageAll`/`canCreateOwn`/`canModifyItem` · `fetchMyClassrooms` + select ห้องตนในฟอร์มสร้าง · ส่ง scope=classroom · ปุ่มแก้/เผยแพร่/ลบ เฉพาะ `canManageAll || created_by===ตน` · stats ไม่ยิงสำหรับครู
- เทสต์เพิ่มใน `AnnouncementAuthzTest` (ครูสร้างห้องตนได้ · academy-scope 403 · ห้องคนอื่น 403 · แก้ของตน/ลบของผู้บริหารไม่ได้)

**เมนู #20 ปิด gap ครบ (G1/G2/G3)** 🟢 · เจ้าของ verify: `phpunit.mysql.xml --filter=AnnouncementAuthzTest` + pint + `npm run build`
PR: UtaiSalem/nuxnan#39 (branch `claude/funny-meitner-06is0f`)

---

## 🔍 2026-10-12 — เมนู #19 ผลการเรียน: audit เสร็จ (ขั้น [1]+[2]) — รอเจ้าของเคาะ Q

ไฟล์รอง: [`.agents/school-admin/19-grades.md`](school-admin/19-grades.md) · branch `claude/funny-meitner-06is0f`

**ฟีเจอร์ครบ · tenant-scoped ครบ · writes role-guarded (ไม่มี P0)** — `admin/gradebook/*` (grade-scales/transcripts/rollover/classrooms/students/subjects/academic-years)
- controllers (`Api/Learn/Academy/`): `GradeScaleController`/`TranscriptController`/`RolloverController` + `GradebookController` (มีทั้ง course+academy)
- route group แม่ = `auth:api` ล้วน (line 168) · กลุ่ม grade-scales/transcripts/students **ไม่มี `academy.permission` ที่ route** → authz อยู่ใน controller
- **rollover ทำดีสุด:** `Gate::allows('enrollment.*')` + `scopeBindings` + มีเทสต์ (Read/Write/Service)

🔑 **gap หลัก (ไม่ใช่ P0):**
- **G1 (P2 consistency):** `GradeScaleController::canManage` + `TranscriptController::canManage/canView` ใช้ **role-literal** `{owner,director,admin[,teacher]}` ไม่ใช่ `userCan('grades.*')` ⇒ custom role (ฝ่ายวิชาการ/นายทะเบียน) ที่ถือ `grades.manage` ทำไม่ได้ · key เป็นสวิตช์หลอก (โรคเดียวกับ #15 G1/#17 G7) · **ต้นแบบถูกอยู่ไฟล์เดียวกัน: `ClassroomController::canView`=`userCan('students.view','groups.view')`**
- **G2 (P2 FE):** nav `admin.vue:186` `can('grades.view')||can('academy.view')` → ควร `grades.view/manage`
- **G3 (P2/P3):** `GradeScaleController::index/show/getCategories` ไม่มี guard (แค่ tenant+auth:api) → ใครล็อกอินอ่านเกณฑ์เกรดโรงเรียนอื่นได้ (sensitivity ต่ำ)
- **G4 (P3):** route grade-scales/transcripts ไม่มี `academy.permission` (พึ่ง controller ล้วน · ต่างจากพี่น้อง academic-years/subjects/classrooms)
- **G5 (P2 feature):** parent ดู transcript บุตรไม่ได้ (`canViewTranscript` ไม่มี guardian logic · key `children.grades.view` ไม่ถูกอ่าน)
- test gap: มีแต่ rollover · GradeScale/Transcript authz ไม่มีเทสต์

course gradebook (`gradebook.*` · `Courses/[id]/gradebook/*`) = คนละโดเมน (คอร์ส)
แตกเป็น GR-S1 (G1 userCan) · GR-S2 (G2 nav) · GR-S3 (G3+G4 route gate) · GR-S4 (G5 parent) · GR-S5 (เทสต์)

### ✅ ลงมือ GR-S1–S5 (เจ้าของสั่ง "ดำเนินการตามที่แนะนำและเห็นว่าสมควร") 2026-10-13

Claude เขียนเอง (cloud ไม่มี vendor/agy) ตรวจ `php -l`:
- **GR-S1/G1:** `GradeScaleController::canManage` + `TranscriptController::canManageTranscripts`/`canViewTranscript` เพิ่ม `userCan('grades.manage'/'grades.view')` เป็น OR (คง owner/role เดิม) ⇒ custom role ถือ `grades.*` ใช้ได้
- **GR-S2/G2:** `admin.vue:186` → `can('grades.view')||can('grades.manage')`
- **GR-S3/G3+G4:** group grade-scales/assessment-categories/transcripts ติด `['academy.visibility:content','academy.permission:grades.view']` + write ต่อ `grades.manage` ⇒ ปิด read ที่เปิดโล่ง (G3) + ด่าน 2 ชั้น (G4) · overview=view
- **GR-S4/G5:** `canViewTranscript` เพิ่ม `GuardianAccessService::isGuardianOf` ⇒ ผู้ปกครองดู transcript บุตรได้ (เปิดจริงเมื่อมี guardian link · `guardians.user_id` ยังว่างทั้งระบบ — path พร้อม)
- **GR-S5:** `GradeScaleAuthzTest` 4 เคส (non-member 403 · grades.view อ่านได้/สร้างไม่ได้ · custom role grades.manage สร้างได้ · owner สร้างได้)

**เมนู #19 ปิด gap ครบ (G1–G5)** 🟢 · เจ้าของ verify: `phpunit.mysql.xml --filter=GradeScaleAuthzTest`+`Rollover` + pint + `npm run build`
PR: UtaiSalem/nuxnan#39 (branch `claude/funny-meitner-06is0f`)

---

## 🔍 2026-10-11 — เมนู #18 การเข้าเรียน: audit เสร็จ (ขั้น [1]+[2]) — รอเจ้าของเคาะ Q

ไฟล์รอง: [`.agents/school-admin/18-attendance.md`](school-admin/18-attendance.md) · branch `claude/funny-meitner-06is0f`

**เมนูนี้สุก/authz แน่น/มีเทสต์ — ไม่มี P0** (ต่างจาก #12–#14, #17) · `SchoolAttendanceController`:
tenant 404 ทุก method · `authorizeManager`=`userCan('school_attendance.manage')` (ครูเช็กชื่อได้จริง ไม่ใช่ isAdmin ล้วน) · data-depth gating (`show` ไม่มี `.view` → own-record-only · `studentHistory` คนอื่นต้อง `.view`) · QR ผูก session open/closed + กันเช็คซ้ำ · enrichment batched (ไม่ N+1) · มีเทสต์ `SchoolAttendanceRosterScopeTest` (5 เคส: enrich/remark/scope)

🔑 **แก้ความเข้าใจสำคัญ:** เมนูนี้ใช้คีย์ **`school_attendance.*`** ไม่ใช่ `attendance.*` (OVERVIEW เขียนไว้คลาด) · `attendance.*` = เช็คชื่อรายคาบ (course · คนละโดเมน #12/#19) · `staff-attendance` = ลงเวลาบุคลากร (#14) · activity attendance = #26

**gap เล็ก (ไม่มี P0):**
- G1 (P2 integrity) `storeRecords` validate `student_id => exists:users,id` (user ใดก็ได้) ไม่ผูก academy → ผู้ถือ `.manage` ใส่ record อ้าง user id มั่วได้ (จำกัดในคาบโรงเรียนตัวเอง)
- G2 (P2 FE) nav `admin.vue:180` gate `can('attendance.view')||can('academy.view')` ผิดคีย์ → ควร `school_attendance.view/manage` (backend gate แล้ว เป็น UX)
- G3 (P3 test) ไม่มีเทสต์ authz/data-depth (403 non-member · own-only · write ต้อง manage · history)

แตกเป็น AT-S1 (G1 scope student_id) · AT-S2 (G2 แก้ nav 1 บรรทัด) · AT-S3 (G3 เทสต์) · AT-S4 (export รายงาน)

### ✅ ลงมือ AT-S1–S4 (เจ้าของเคาะ Q1/Q2/Q3 = ใช่ทั้งหมด) 2026-10-11

Claude เขียนเอง (cloud ไม่มี vendor/agy) ตรวจ `php -l`:
- **AT-S1/G1:** `storeRecords` `student_id => exists:users,id` → `Rule::exists('academy_members','user_id')->where('academy_id',..)->where('status',STATUS_APPROVED)` ⇒ ใส่ record ได้เฉพาะสมาชิกอนุมัติของโรงเรียน
- **AT-S2/G2:** `admin.vue:180` → `can('school_attendance.view')||can('school_attendance.manage')`
- **AT-S3/G3:** +6 เคสใน `SchoolAttendanceRosterScopeTest` (non-member 403 · own-record-only ไม่มี `.view` · write ต้อง `.manage` · history คนอื่นต้อง `.view` · G1 reject non-member 422 · export CSV 200)
- **AT-S4 export:** `export()`+`exportCsv`/`exportPdf` (mPDF garuda) · route `GET /{attendance}/export?format=csv|pdf` gate `school_attendance.view` · blade `exports/school-attendance-pdf.blade.php` · FE ปุ่ม CSV/PDF ใน `admin/school-attendance/[id].vue` (`api.getBlob`+download) · mobile-first

**เมนู #18 ปิด gap ครบ (G1–G3) + ได้ export** 🟢 · เจ้าของ verify: `phpunit.mysql.xml --filter=SchoolAttendanceRosterScopeTest` + pint + `npm run build` + กดปุ่ม export จริง
PR: UtaiSalem/nuxnan#39 (branch `claude/funny-meitner-06is0f`)

---

## 🔍 2026-10-11 — เมนู #17 เยี่ยมบ้าน: audit เสร็จ (ขั้น [1]+[2]) — รอเจ้าของเคาะ Q

**branch:** `claude/funny-meitner-06is0f` · ไฟล์รอง: [`.agents/school-admin/17-home-visits.md`](school-admin/17-home-visits.md)

สแกนแล้วเจอว่าเมนูนี้มี **3 ระบบซ้อนกัน** คุณภาพคนละชั้น:
- **ระบบ A — JWT master-profile** (`Master/HomeVisitController` + `student-profile.php` → `/academies/{a}/students/{s}/home-visits`) ✅ authz ครบ (self/admin/homeroom/teacher/parent) + tenant scope + gate observations · FE = `useHomeVisit.ts` + `HomeVisitTab.vue`
- **ระบบ B — academy admin** (`AdminController`/`ZoneController` + `academy-home-visit.php`) ✅ `academy.permission:home_visits.view/manage` + academy_id scoped + มีเทสต์ 16 เคส · FE = `admin/home-visits/*`
- **ระบบ C — legacy session 🔴 P0** (`homevisit.php` + `TeacherController` + `HomeVisitAuthController` + portal `ui/pages/home-visit/`)

🔴 **P0 ที่เจอ (ยังไม่แตะโค้ด — รอเคาะ):**
- **G1** `routes/homevisit/homevisit.php` ถูก `require` ใน `api.php:248` **ไม่มี middleware เลย** + `TeacherController` เมธอดเขียน/ลบ **comment ด่าน session ทิ้งหมด** ⇒ ใครก็ได้ (ไม่ล็อกอิน) `DELETE/PUT /api/home-visit/teacher/...` ลบ/แก้เยี่ยมบ้าน + PII นักเรียน (ชื่อ/เลขบัตร/ชั้น) ทั้ง DB ข้ามโรงเรียน
- **G2** กลุ่ม `teacher/*`,`student/*` ใน `academy-home-visit.php` ติดแค่ `auth:api` (ไม่มี permission) + ชี้ controller ระบบ C ที่พัง
- **G3** รหัสฮาร์ดโค้ด `teacher/jsm1234` + `admin/jsm_admin2025` ในซอร์ส · สมมติโรงเรียนเดียว (JSM)
- G4 root `/statistics`,`/dashboard` ไม่ติด `home_visits.view` · G5 portal `/home-visit` orphaned ปลายทาง `/home-visit/auth/login` ไม่มีจริง · G6 TeacherController เป็น Inertia-era dead code · G7 ระบบ A ใช้ role literal ไม่ใช่ `userCan` (เหมือน #15 G1) · G8 `home_visits.create` เป็น orphan key · G9 participants/images เขียนได้แค่ผ่านระบบ C

**⏸️ ต้องเคาะก่อนส่ง agy:**
- **Q1 — ลบระบบ C (legacy + portal) ได้ไหม?** ระบบ A+B ครอบคลุมหมดแล้ว · ⚠️ ระวังบทเรียน **#16 SCD-S4** (ลบ public แล้วต้อง revert เพราะครูยังใช้) — ต้องถามก่อนว่ามีครูยังล็อกอิน `/home-visit` ด้วยรหัสฮาร์ดโค้ดอยู่จริงไหม
- Q2 ระบบ A ควร gate ด้วย `home_visits.*` key (ปิด G7) ไหม · Q3 participants/รูปหลักฐาน ย้ายเข้า B หรือเลิกใช้

OVERVIEW.md #17: ⚪ → 🔴 · **ยังไม่ส่ง step ให้ agy**

### เคาะ Q1–Q3 + ลงมือ HV-S1/S2/S3 (ต่อ 2026-10-11)

เจ้าของเคาะ: **Q1 ครูยังล็อกอิน `/home-visit` ด้วยรหัสฮาร์ดโค้ดอยู่จริง** → ปิดช่องโหว่โดย **migrate เป็น JWT บัญชีจริง** (🔴 ห้ามลบ legacy ก่อน — บทเรียน #16 SCD-S4) · **Q2 ใช่** ระบบ A gate ด้วย `home_visits.*` key · **Q3 ย้าย** participants+รูปหลักฐานเข้าระบบ B

🔴 ยืนยันเทคนิค: group `api` **stateless (ไม่มี session middleware)** ⇒ `session()` บน `/api/home-visit/*` ไม่ persist · ด่าน session ถูก comment เพราะถ้าไม่ comment พอร์ทัลใช้ไม่ได้เลย ⇒ **พอร์ทัลเก่า = API สาธารณะไม่มี auth จริง** · uncomment ด่านกลับ = ครูพังทันที → ต้อง JWT เท่านั้น

cloud session นี้ **ไม่มี composer vendor/agy** → Claude เขียนเอง ตรวจ `php -l` (phpunit/pint owner-gated):
- **✅ HV-S1 (G1/G2)** `routes/learn/academy-home-visit.php` — ถอดกลุ่ม session เก่า `auth/*`+`student/*`+`teacher/*` (ไม่มี FE/test/`route()` อ้าง · ชี้ TeacherController ที่ด่าน comment ทิ้ง) · เส้นที่เหลือ (dashboard/zones/admin) ติด `home_visits.view/manage` ครบ
- **✅ HV-S2 (G4)** root `/`+`/dashboard`+`/statistics` ยกเข้าใต้ `academy.permission:home_visits.view` (ไม่มีเทสต์ยิง root · `index.vue` guard `can('home_visits.view')` อยู่แล้ว)
- **✅ HV-S3 (G7)** `Master/HomeVisitController` accessLevel/isStaff/canManage เพิ่ม `userCan('home_visits.*')` (status=2 canonical) แบบ OR + เทสต์ `test_custom_role_with_home_visits_manage_...` · เจอ **G10** (ระบบ A ใช้ `status=1` แต่ canonical=`STATUS_APPROVED=2` — ปิดเลี่ยงด้วย userCan แล้ว · ล้างทั้ง controller+test ยกให้เจ้าของรันบน MySQL)

**ยังเปิดช่องโหว่อยู่จนจบ HV-S5/S6:** legacy `routes/homevisit/homevisit.php` (require ใน `api.php:248` ไม่มี middleware) + รหัสฮาร์ดโค้ด `teacher/jsm1234`+`admin/jsm_admin2025` · HV-S1/S2/S3 ปิดเฉพาะฝั่ง academy flow + เสริม custom-role

### HV-S4 (ต่อ 2026-10-11) — ครูมีบัญชี nuxnan ครบแล้ว (ปลดล็อก HV-S5)

**✅ HV-S4 (G9+G11)** `AdminController` (ระบบ B): `storeVisit`/`updateVisit` รับ `participants[]` + `images[]` (multipart) + `images_to_delete[]` · helper `syncParticipants` (ส่งมา=แทนที่ทั้งชุด · null=คงเดิม) + `handleImages` (ลบ scoped ต่อ visit + อัปโหลด disk public, `uploaded_by`=auth id) · `showVisit` โหลด participants/images/zone · `validateVisit` เพิ่มกติกาแบบ optional (contract JSON เดิมไม่พัง) · แก้ **G11** (`getAllVisitsForReports` eager-load คอลัมน์ผี `participant_position`/`participant_role`/`image_description` → dashboard เสี่ยง 500) · เทสต์ `test_admin_visit_stores_participants_and_images_...` (Storage::fake+UploadedFile::fake+PUT spoof) · `php -l` ผ่าน
FE participants/image UI → รวมใน HV-S5 (teacher portal rebuild แตะหน้าจอชุดเดียวกัน)

### HV-S5a + HV-S5b (ต่อ 2026-10-11) — migrate พอร์ทัลเป็น JWT

**✅ HV-S5a (BE parity ระบบ A):** แยก trait `app/Traits/HandlesHomeVisitAttachments.php` ใช้ร่วม AdminController (refactor ลบ dup + ลบ import ที่ไม่ใช้) · `Master/HomeVisitController` store/update รับ participants+images (`visitAttributes()` ตัดคีย์ attachment ก่อน save) · index/show/serialize เพิ่ม participants/images · `StoreHomeVisitRequest` กติกา optional · เทสต์ `test_staff_can_attach_participants_and_images_via_master_flow`

**✅ HV-S5b (FE portal):** `ui/pages/home-visit/index.vue` เขียนใหม่ — role-chooser session (ปุ่มไปหน้า login ที่ไม่มีจริง) → **JWT landing** `middleware:['auth']` · ดึง `membered-academies` · การ์ดโรงเรียน → `/academies/{name}/admin/home-visits` · **FE เลิกเรียก `/api/home-visit/*` แล้ว** · mobile-first · (cloud ไม่มี ui/node_modules → เจ้าของ `npm run build`+ตรวจ 375px)

`php -l` ผ่านทุกไฟล์ BE · teacher บันทึกเยี่ยมบ้านผ่าน JWT ได้แล้ว (student profile → HomeVisitTab, ระบบ A)

### HV-S5c (ต่อ 2026-10-11) — participants/image UI ในแท็บครู

**✅ HV-S5c:** `useHomeVisit.ts` — create/update เลือก multipart เฉพาะเมื่อมีรูป (POST+`_method=PUT` spoof สำหรับ update · PHP แกะ multipart ได้เฉพาะ POST) · `buildFormData` ส่ง `participants[i][...]`+`images[]`+`images_to_delete[]` · `HomeVisitTab.vue` — participants repeater + อัปโหลดรูปหลายไฟล์+preview + รูปเดิม toggle ลบ + openEdit round-trip + แสดง chips/thumbnails ในรายการ · รูปผ่าน `/storage/${image_path}` (Nuxt storage-proxy)

**HV-S5 ครบแล้ว (a+b+c)** → teacher บันทึกเยี่ยมบ้าน+ผู้ร่วม+รูป ผ่าน JWT (student profile → HomeVisitTab) ได้เท่าพอร์ทัลเก่า

### 🔁 เปลี่ยนทิศ (เจ้าของเคาะย้ำ 2026-10-11) — 2 ระบบคู่ขนาน · public แบบ hardcoded เหมือนเดิม

เจ้าของสั่ง: **"ทำ 2 ระบบควบคู่กัน ทั้งแบบล็อกอินผ่านระบบจัดการโรงเรียน และแบบสาธารณะชั่วคราว"** → ตอนแรกตีความว่าเลียนแบบบัตรนักเรียน (config-gated/room-scoped) เริ่มร่าง `config/home-visit.php` แล้ว **เจ้าของ interrupt: "ทำแบบฮาร์ดโค้ดเหมือนเดิม ไม่ต้องเลียนแบบระบบบัตรนักเรียน"** + "คง legacy ไว้เหมือนเดิมทุกอย่าง"

การกระทำ:
- ลบ `config/home-visit.php` ที่ร่างไว้ (ไม่เคย commit) · ไม่สร้าง `PublicHomeVisitController`
- **ถอน HV-S5b:** `git checkout 2824381 -- ui/pages/home-visit/index.vue` → คืน portal เก่า (role-chooser + hardcoded login เดิม)
- **ยกเลิก HV-S6:** ไม่ลบ legacy · `homevisit.php`/`HomeVisitAuthController`/`TeacherController`/รหัสฮาร์ดโค้ด `teacher/jsm1234`+`admin/jsm_admin2025` **คงเดิมทุกอย่าง** (ไม่เคยแตะในเซสชันนี้)

**ผล: เมนู #17 มี 2 ระบบคู่ขนานพร้อมใช้**
1. **JWT** (ระบบจัดการโรงเรียน) — academy admin menu + student-profile HomeVisitTab · gate `home_visits.*` · academy-scoped · participants/รูป ครบ · มีเทสต์ (HV-S1–S4 + S5a + S5c)
2. **public hardcoded** — `/home-visit` portal + `/api/home-visit/*` เดิม (เจ้าของเลือกคงไว้ชั่วคราว)

🔴 **ความเสี่ยงที่เจ้าของรับทราบ+เลือกคงไว้:** `/api/home-visit/*` ไม่มี middleware + ด่าน comment ทิ้ง + api stateless ⇒ เขียน/ลบ + PII ได้โดยไม่ต้องรหัสจริง เปิดโล่งข้ามโรงเรียน · ควรปิด/ย้าย JWT เมื่อครูพร้อม (บันทึกใน 17-home-visits.md §7)

### HV-S7 (ต่อ 2026-10-11) — ปิด step ฝั่ง JWT

**✅ HV-S7 (G8):** route `POST /home-visits/admin/visits` gate `home_visits.manage` → `home_visits.create,home_visits.manage` (OR) ⇒ ครู (ถือ create) สร้างเยี่ยมบ้านผ่านหน้าแอดมินได้ · admin/director (manage) ก็ยังได้ · update/delete/status ยังคง manage ⇒ key `home_visits.create` มีความหมายจริง (เลิก orphan) · ลบ stub ตาย `reports()`/`exportReports()` + route `/admin/reports*` (ไม่มี FE ใช้ · รายงานจริง = `/admin/export/visits`) · เทสต์ `test_store_visit_allows_home_visits_create_but_update_delete_need_manage` + helper `memberWithPermissions` · `php -l` ผ่าน

**🏁 เมนู #17 ปิด step ฝั่ง JWT ครบ (HV-S1–S7)** · ระบบ public hardcoded คงไว้ตามเจ้าของสั่ง (เปิดโล่ง — §7 ของ 17-home-visits.md)
เจ้าของ verify (JWT side): `phpunit.mysql.xml --filter=StudentHomeVisitApiTest`+`AdminControllerTest`+`HomeVisit` + pint + `npm run build` + จอ 375px (portal เดิม + HomeVisitTab)
PR: UtaiSalem/nuxnan#39 (branch `claude/funny-meitner-06is0f`)

---

## ✅ 2026-10-11 — PR #33 merge เข้า `main` แล้ว (เมนู #16 บัตรนักเรียน + #15 เสริม)

- **merged:** `main` HEAD = `fa13c4f` (squash) · branch `claude/jolly-goodall-cwgfja`
- PR #33 แตกจาก main ก่อน PR #32 (#14/#15) จึงต้องรวม main เข้า branch ก่อน (merge commit `852bf1e`) แล้วแก้ conflict เอกสาร 3 ไฟล์ (`OVERVIEW.md` / `15-students.md` / `worklog.md` — เก็บ audit ทั้งสองรอบ)
- โค้ด auto-merge สะอาด · `php -l` ผ่านทุกไฟล์ · งาน #15 สองเซสชัน**เสริมกัน** (main = policy รับ `students.manage` · PR #33 = migration grant `students.*` ให้ role → ปิด G4 ที่ PR #32 เปิดค้าง)
- **เข้า main แล้ว:** เมนู #16 (import/export จริง G1 · store เติม enrollment G2 · `student_number` varchar8→20 · `StudentCardImportExportTest`) + เมนู #15 เสริม (canView `students.view` OR `groups.view` · grant `students.*` · lifecycle middleware · ลบถาวร guarded · `StudentRegistryTest`)
- **ค้าง owner-gated (ไม่เกี่ยวกับ push/merge):** verify local (`migrate` → `test:db:rebuild` → `test --filter=StudentRegistry`/`StudentCardImportExport` → `npm run build`) · prod migrate หลัง `mysqldump` · **SCD-S4** (ลบ public) เลื่อน — ย้อน `git revert 1c36675` เมื่อพร้อม · #16 เหลือ S7 ตรวจจอจริง

---

## 🧭 สถานะ git — ยืนยัน 2026-10-07 (อ่านก่อนเชื่อคำว่า "ยังไม่ push/ยังไม่ merge" ในบันทึกเก่า)

บันทึกด้านล่างเป็น log ประวัติ หลาย entry เขียน "ยังไม่ push" / "ยังไม่ merge" / "⏳ ยังไม่ทำ" ตามสภาพ ณ ตอนนั้น
ตรวจจริงวันนี้: `git log origin/main..HEAD` = เหลือเฉพาะ commit เอกสารของเซสชันนี้ · remote เหลือแค่ `origin/main`
\+ branch เซสชันนี้ (ไม่มี dev branch เก่าค้างบน origin แล้ว · repo เป็น shallow clone · PR ทุกตัว squash-merge)
⇒ **งานที่บันทึกว่า commit ตรงบน `main` (ส่วนใหญ่ของ entry) เข้า `main` ครบแล้ว** — "ยังไม่ push" ของ entry พวกนั้นปิดแล้ว
(SHA เดิมของ dev branch ตรวจไม่เจอใน clone นี้เป็นเรื่องปกติของ squash-merge — ไม่ได้แปลว่างานหาย)
🔸 entry ที่ commit อยู่บน **feature branch** เฉพาะชื่อ: branch นั้นไม่เหลือบน origin แล้ว ซึ่งปกติ = merge เข้า main
   แต่ยืนยันราย SHA ไม่ได้ (shallow) — ถ้าสงสัย ให้เช็กว่าโค้ด/ไฟล์ของงานนั้นอยู่ใน main จริงไหมก่อนสรุป

⚠️ ข้อนี้ครอบคลุม **push/merge เท่านั้น** — งาน runtime owner-gated ที่ยังค้างจริงตามแต่ละ entry ยังคงค้าง:
production ยังไม่ได้รัน migration บางชุด (ก่อนรันให้ `mysqldump` ก่อนเสมอ) · `npm run build` ฝั่ง FE เจ้าของรันเอง
· `guardians:backfill --force` ยังไม่รันบนฐานบางเครื่อง · G25 (migrate จากศูนย์บน MySQL) — เหล่านี้ไม่เกี่ยวกับ push

---

## 📋 Backlog — ✅ ปิดครบทุกข้อ (อัพเดท 2026-09-27)
ข้อ 1–5 ด้านล่างเสร็จหมดแล้ว (รายละเอียด + commit อยู่ในแต่ละหัวข้อ) · ไม่มีงาน backlog ค้าง

**เสร็จใน session 2026-09-26/27:** course members "จำกลุ่มล่าสุด" (toast fix → last_viewed_group รวมศูนย์ composable 9 จุด)
· #3 re-profile + ตัด N+1 auth_progress · **#2 report module ครบ 100%** (4 แท็บ FE + แก้ backend 3 bug)
· member_activity_logs drift (จริง ๆ คือ Schema::drop pollute suite) · member_code int→varchar(50) → **Academy suite 24 แดง → 0**
· academy_donate_claims index+FK repair (idempotent) · #5 feed getComments N+1 (native eager-limit + regression test)

**ค้างเชิงปฏิบัติ (owner-gated — ไม่ใช่งาน backlog):**
- commit FE หลายชุดยังไม่ `npm run build` (เจ้าของ handle) — rebuild + คลิกจริงที่ school-management / course pages
- G25 (migrate จากศูนย์บน MySQL ยังพัง) ยังไม่แก้ตามคำตัดสินเจ้าของ
- academy_donate_claims FK-repair: ก่อน deploy prod ต้องรัน orphan-check ก่อน (ดูบันทึก 2026-09-27)

1. ✅ **UserResource เบาทั้งแอป — เสร็จ 2026-09-24** (ดูบันทึกด้านล่าง) — รวม eager-load เป็น scope
   `User::withCardCounts()` แล้ว apply เข้า list ที่ render UserResource เต็ม (peopleMayKnow, donateRecipients ×2,
   admin users, course roster ×3) · Academy member ไม่แตะ (resource ใช้ user แบบย่อ) · วัดจริง 20 คน 161→3 คิวรี
   ✅ `FollowController::followers/following` N+1 (`isFollowing()` รายแถว) แก้แล้ว 2026-09-25 (`b025d890`)

2. ✅ **report module — เสร็จครบ backend + FE (2026-09-26/27)** — sync export (`403a2138`) + audit-log fix
   (`06af70bb`) + FE ครบทุกแท็บ: definitions CRUD/toggle/duplicate · generate · saved reports (view/refresh/
   favorite/export/delete) · schedules CRUD · แก้ bug ระหว่างทาง 3 จุด (refreshReport ล้าง data, updateSchedule
   time_of_day, duplicateDefinition arg) · backend report tests 9 ไฟล์เขียวบน MySQL · **ปิดครบ 100% (รวม generateQuickReport)**

3. ✅ **CourseResource / AcademyResource N+1 — เสร็จครบ** (เฟส 1a/1b/2a/2b + follow-up 2026-09-25 · profile ยืนยัน 2026-09-26)
   list endpoint ทุกตัวใช้ withViewerCardData()/withViewerCardRelations() · perf test 6/6 เขียวบน MySQL (48 assertions รวม PII matrix)
   · re-profile ข้อมูลจริง 2026-09-26 พบ N+1 ตกค้าง 1 จุด (auth_progress lazy-load courses/แถว) → แก้แล้ว `a15d7be1` (ดูบันทึกล่างสุด)
   · course list วัดจริง bounded ~19-20 query คงที่ทุกขนาด (เดิมโต ~0.83/แถว)

4. ✅ **เทสต์กัน N+1 ถอย — เสร็จ 2026-09-24** — `tests/Feature/Performance/UserResourceQueryCountTest.php`
   หลัก "query ไม่โตตามจำนวนผู้ใช้" 2 ชั้น (resource-level + endpoint /api/newsfeed) · mutation-verified (แดงจริงเมื่อถอด scope)

5. ✅ **feed getComments N+1 — เสร็จ 2026-09-27 (`961be8d9`) · ไม่ต้องเพิ่ม dependency** — dependency question คลี่คลาย:
   `staudenmeir/eloquent-eager-limit` หยุดที่ Laravel 10 เพราะ feature รวมเข้า core L11+ → Laravel 12 ทำ per-parent
   limited eager load ได้ native (window function บน MySQL) · preload postComments/post_comments/shareComments limit 3/โพสต์
   + nested ใน morph batch (ActivityController) → getComments ใช้ branch in-memory · ตัด Share .load() loop (N+1)
   · วัดจริง loadFeed=21q คงที่ (per=5/15) · getComments เพิ่ม 0q (เดิม ~5/โพสต์) · max 3/โพสต์
   · **regression test `FeedCommentsQueryCountTest` (`2b69e6dc`)** — seed posts+comments+activity morph, รัน
   loadActivityableForFeed จริง, assert getComments 0 extra + bounded + cap 3 · mutation-verified · MySQL เขียว

---

## 2026-10-11 — เมนู #15 ทะเบียนนักเรียน: audit (ขั้น [1]+[2]) · โมดูลแข็งแรง เจอ gap 6 ข้อ (ส่วนใหญ่เป็นเรื่องโมเดลสิทธิ์)

### สถานะ: 🟡 audit เสร็จ · ไฟล์รอง `.agents/school-admin/15-students.md` · รอเจ้าของเคาะ Q1–Q4 ก่อนแตก step
ต่อจาก #16 (เจ้าของเลือกไป #15 ก่อน #14) · สแกน FE (students.vue wrapper + index/import/intake + StudentDataTable) + BE (ClassroomController getAllStudents/getStudent · StudentProfileController · Master controllers address/contact/health/guardian/academic/change-request · Intake/Import/Account/Lifecycle · StudentMasterProfilePolicy · CheckAcademyPermission) + routes academy.php/student-profile.php

### ค้นพบ: โมเดลสิทธิ์เป็น controller-level (ไม่ใช่ route middleware ล้วน) — แข็งแรงกว่า #13
- โปรไฟล์ read/write ผ่าน `StudentMasterProfilePolicy` (view=staff/self · update=self/owner/ครูประจำชั้น/admin·director) + tenant check ทุกเมธอด + change-request approval
- import ทุก method `authorizeImport`/`authorizeBatch` · lifecycle ผ่าน FormRequest::authorize + Gate `enrollment.lifecycle`

### Gap (รายละเอียดในไฟล์รอง §5)
- **G1** list/detail (`ClassroomController::canView`) gate ด้วย `groups.view` **ไม่ใช่ `students.view`** → role students.view เข้าทะเบียนไม่ได้ · role groups.view เห็นนักเรียนเต็ม
- **G2** `getStudent` คืน PII เต็ม (health/guardian/contact/address) กันแค่ groups.view · ไม่ mask แบบ `StudentProfileController` (ที่มี graded checkAccess + mask เลขบัตร) — สองเส้นอ่านไม่สอดคล้อง
- **G3** lifecycle (graduate/drop/repeat/promote/transfer) ไม่มี route middleware · พึ่ง FormRequest::authorize ล้วน
- **G4** permission `students.manage/export/activate_account/import/lifecycle/...` ถูกอ้างแต่ไม่ถูก assign ให้ role ไหน → มอบสิทธิ์ฝ่ายทะเบียนไม่ได้ (มีแต่ owner/admin bypass)
- G5 ไม่มีฟอร์มเพิ่มรายคน/ลบถาวรตรง ๆ (ใช้ intake/import + lifecycle) · G6 ยืนยัน intake store/DataTable authz

### เคาะ Q1–Q4 + ลงมือครบ 2026-10-11 (Claude เขียน · php -l ผ่าน · เจ้าของรันเทสต์/build)
- **Q1/ST-S1 (G1):** `ClassroomController::canView` รับ `students.view` OR `groups.view`
- **Q2/G2:** `getStudent` คงข้อมูลเต็ม (won't-fix ตามคำตัดสิน)
- **Q3/ST-S3 (G4):** migration `2026_10_11_000001_grant_student_registry_permissions` ผูก students.* (view/manage/create/import/lifecycle/activate_account/export/delete) ให้ role template `registrar`/`director`/`admin` (idempotent · แตะเฉพาะ academy_id IS NULL)
- **Q4/ST-S4 (G3):** lifecycle route group เติม `academy.permission` (members-only defense-in-depth · EnrollmentPolicy ยังตัดสินจริง ไม่ regress ครูประจำชั้น)
- **Q4/ST-S5:** create ใช้ intake wizard เดิม (ไม่ทำซ้ำ) · **ลบถาวร guarded** `StudentController::destroy` — tenant + policy `delete`(students.delete) + route middleware · บล็อก 409 ถ้ามีประวัติ (บัตร/ความประพฤติ/ผลการเรียน) · ลบ RESTRICT-FK ก่อน (student_change_requests/cardRequests) แล้ว cascade · FE ปุ่มถังขยะแดงใน StudentDataTable + Swal confirm
- **ST-S6:** `tests/Feature/StudentRegistryTest.php` 7 เคส (canView OR 2 เส้น + no-key 403 · delete no-history/blocked-by-card/no-perm/owner/other-academy)
- ⚠️ **เจ้าของ:** `php artisan migrate` (dev) → `php artisan test:db:rebuild` → `php artisan test -c phpunit.mysql.xml --filter=StudentRegistry` + `npm run build` · prod: migrate หลัง mysqldump
- **เหลือ ST-S7 ตรวจจอจริง** (งานฝั่งเจ้าของ) · G5 create ปิดด้วย intake เดิม

แตกร่าง ST-S1..S7

---

## 2026-10-10 — เมนู #16 บัตรนักเรียน: audit (ขั้น [1]+[2]) · ระบบหลักใช้ได้ แต่เจอ gap 8 ข้อ

### สถานะ: 🟡 audit เสร็จ · ไฟล์รอง `.agents/school-admin/16-student-cards.md` · รอเจ้าของเคาะ Q1–Q4 ก่อน SCD-S1

ต่อจากลูปเมนูโรงเรียน (ถัดจาก #13 หลักสูตร) · สแกน routes 3 ไฟล์ + StudentCardController (1000) + Request/PublicRequest controller + AccessService + RequestService + StudentCard model + FE admin/requests/import/edit pages + config/student-card.php

### ค้นพบหลัก: มี 2 ระบบคู่ขนาน
1. **academy-scoped (ใหม่)** `/api/academies/{academy}/student-cards/*` + คำร้อง `/student-card-requests/*` — กันสิทธิ์ 3 ชั้น (students.view / view+access-service รายห้อง / students.manage) + tenant + มีเทสต์ AcademyStudentCardAccessTest · ครูประจำชั้นแก้ได้เฉพาะห้องตน · request flow สร้างบัตรจริงตอน complete()
2. **public เก่า (deprecated)** `/api/student-card/*` — ไม่ auth กันแค่ config flag (`PUBLIC_STUDENT_CARD_MANAGEMENT`/`_REQUESTS` default **false**) + throttle

### Gap (รายละเอียดในไฟล์รอง §5)
- **G1** import/export/bulkUploadPhotos/bulkUpdate = **501 stub** แต่ FE import.vue ยิงจริง → หน้านำเข้า/ดาวน์โหลด template ตาย
- **G2** `store()` สร้างบัตรแต่ไม่สร้าง ClassroomStudent → บัตรไม่โผล่ใน roster (roster ขับด้วย classroom_students)
- **G3** public `reviewRequest`/`publicUpdate`/`publicPhoto` **ไม่มี auth** ทั้งที่ comment route อ้างว่ามี "admin password verification" (ไม่มีจริง) · flag OFF จึงยังไม่ถูก exploit
- **G4** legacy auth route `/student-card/profile|update/{card}` ได้ academy=null ⇒ ข้ามการตรวจ tenant/สิทธิ์ → อ่าน PII/แก้บัตรข้ามโรงเรียนได้ (เส้น academy-scoped ปลอดภัย)
- G5 public complete ไม่สร้างบัตร (ต่างจาก auth complete) · G6 FE ซ้ำ 2 ชุด · G7 legacy search ข้ามโรงเรียน · G8 `card_admin` role ไม่มีแถวในฐาน

### เคาะแล้ว Q1–Q4 (2026-10-10): Q1 ทำ import+export (bulk defer) · Q2 ลบ public เก่า · Q3 เก็บ store+เติม enrollment · Q4 เก็บ sync/audit

### ลงมือแล้ว (Claude เขียนในคลาวด์ · php -l ผ่าน · vendor ไม่ลง → เจ้าของรันเทสต์)
- **✅ SCD-S2** `StudentCardsExport` + `export()` คืน .xlsx จริง · `format=template` คืนหัวคอลัมน์เปล่า (ปิด G1 ส่วน export)
- **✅ SCD-S1** `StudentCardsImport` + `import()` — อ่านไฟล์/จับคู่หัวคอลัมน์(ไม่ยึดตำแหน่ง)/upsert Student+StudentCard รายคน + enroll ถ้าเจอห้อง · ตอบ summary+errors ตาม import.vue (ปิด G1 ส่วน import)
- **✅ SCD-S3 (G2)** `store()` เติม enrollment (ClassroomStudent active + academic_year_id + level_and_room) + helper `resolveCurrentClassroom` ใช้ร่วม store/import · เปลี่ยน signature เป็น `Academy $academy` (bind by id)
- commit บน branch `claude/jolly-goodall-cwgfja` · PR #33

### ✅ SCD-S6 เทสต์ เขียวครบบน MySQL จริง (2026-10-11)
`tests/Feature/StudentCardImportExportTest.php` — export (template/data/map/authz) · import (สร้าง+enroll · update_existing · หัวคอลัมน์ผิด 422 · authz) · store (enroll/ไม่ enroll · **รับ 10 หลัก** · ปฏิเสธ 21 ตัว) · import ใช้ CSV จริงผ่าน `Excel::toArray`, export ใช้ `Excel::fake()`
(ระหว่างทางเจอ test data เดิมยาวเกิน varchar(8) → นำไปสู่การขยายคอลัมน์ด้านล่าง)

### ✅ ขยาย student_number รองรับ 10 หลัก (เจ้าของสั่ง 2026-10-11)
`student_cards.student_number` เดิม `varchar(8)` (ข้อมูลจริง ≤5) แต่รหัสแต่ละโรงเรียนยาวไม่เท่ากัน → migration `2026_10_11_000000_widen_student_cards_student_number` ขยายเป็น `varchar(20)` (เท่า `students.student_id`) · `down()` กันข้อมูลหาย · `store()` validate `max:20` · `student_number_snapshot` เป็น varchar(64) อยู่แล้ว (ไม่ต้องแก้)
⚠️ **เจ้าของรันบน dev:** `php artisan migrate` → `php artisan test:db:rebuild` → test · **prod:** `mysqldump` ก่อน migrate

### ⏸️ SCD-S4 (ลบ public เก่า) — ทำเสร็จแล้ว revert ออกตามคำขอเจ้าของ · เลื่อนจนกว่าพร้อม
- 2026-10-11 Claude ลงมือครบ commit `52a70bd` (ลบ backend routes/controllers/public methods + หน้า FE `student-card/*` + rewire FE 3 จุด + composable 2 ตัว type-only + ลบ `PublicCardRequestTest`/`ClassroomManagementTest` + retarget `RoomRoster`/`SSOT`)
- **เจ้าของขอ revert** เพราะครูยังต้องใช้หน้า no-login `/student-card/{level}/{room}` ต่ออีกระยะ ยังไม่พร้อมเปลี่ยน → `git revert` เป็น `1c36675` · โค้ด public กลับมาครบ ใช้งานได้เหมือนเดิม
- **เมื่อเจ้าของพร้อม:** `git revert 1c36675` (คืน diff ทั้งชุด) แล้ว build+test · ดู 16-student-cards.md §9
- สถานะเมนู #16: G1/G2 ปิด · student_number รองรับ 10 หลัก · S6 เทสต์เขียว 12 · **S4 เลื่อน · เหลือ S7 จอจริง**
เส้น legacy ยังต่อกับ UI แอดมินที่ใช้จริง: `StudentCardModal.vue` ยิง `/api/student-card/profile/{id}` · `StudentCardItem.vue` ยิง public-update/public-photo · `gradebook/students/index.vue` ไปหน้า public · มี 4 เทสต์คุม (PublicCardRequestTest ลบทั้งไฟล์ · ClassroomManagementTest ลบ/เขียนใหม่ · RoomRoster+SSOT retarget) · คลาวด์รันเทสต์/บิลด์ไม่ได้ → ควรทำบนเครื่องเจ้าของ หรือยืนยันให้ push ทั้งชุดแล้ว verify local (ดู 16-student-cards.md §9)
- เหลือ **SCD-S6** เทสต์ (import/export + store+enroll) · **S7** จอจริง · G8 card_admin + bulk photos/update = defer

แตกงาน SCD-S1 (import)✅ · S2 (export)✅ · S3 (G2)✅ · S4 (ลบ legacy)🔴blocked · S6 (เทสต์) · S7 (จอจริง)

## 2026-10-11 — Economy admin: หน้า Points จริง · มอบแต้ม · Blacklist ระงับแต้ม/Wallet · audit log · test

### สถานะ: 🟢 เข้า `main` ครบ (PR #18–#22 squash-merged) · เหลือเจ้าของรัน migration + test บน dev

ลำดับงาน (ทำทีละ PR ตามที่เจ้าของสั่ง merge ทีละตัว):

- **#18 หน้า `/nuxnan-admin/points` ใช้งานจริง** — เดิมเป็นเปลือก UI + mock ล้วน
  - สาเหตุที่พัง: route `GET /api/admin/points-transactions` eager-load `targetUser` ที่ไม่มีในโมเดล → 500 → FE ตก catch โชว์ mock เสมอ · ตาราง map field ผิด schema
  - แก้ BE (`routes/admin/admin.php`): ลบ `targetUser` · เพิ่ม filter type/status/search(user)/user_id · คืน `summary` จริง
  - แก้ FE: ลบ mock + ตัวเลขฮาร์ดโค้ด · map field ตรง schema (`transaction_type/amount/description/status/created_at/user`) · filter + ค้นหา debounce + pagination · mobile-first
  - summary earned/spent: คิดทิศทางจาก **balance delta** (`balance_after` vs `before`) จึงนับ `admin_adjust`/`conversion` ถูก · นับเฉพาะ `status=completed`

- **#19 เพิ่มเมนู "ธุรกรรมทั้งหมด"** ใน `NuxnanAdminLayout.vue` (href `/nuxnan-admin/transactions` ซึ่งมีหน้าอยู่แล้วแต่ไม่มีลิงก์)

- **#20 มอบ Points + ระบบ Blacklist (กันทุจริต)** — แช่แข็งเศรษฐกิจบัญชี แต่ยังเรียนได้
  - migration: เพิ่มคอลัมน์ users `points_suspended` · `wallet_suspended` · `economy_suspended_reason` · `economy_suspended_at` · `economy_suspended_by`
  - `AccountEconomyRestrictedException` + render JSON 403 ใน `bootstrap/app.php` · User model `pointsFrozen()`/`walletFrozen()` + relation `economySuspendedBy()`
  - **บังคับใช้ที่ service chokepoint** (ครอบทุก caller รวมงานเบื้องหลัง ~30 จุดที่เรียก `earn()`):
    - `PointsService`: earn → ข้าม+log `cancelled` · awardGoverned/awardByRule → null · spend/transfer/convertPointsToWallet → throw
    - `WalletService`: deposit/withdraw/transfer/deductForPurchase/convertWalletToPoints/purchaseCourse → throw เมื่อ wallet_suspended
    - `adminAdjust` + `refund` ไม่ถูกบล็อก (admin/system corrective)
  - Admin API (`/api/admin`): `POST users/{id}/award-points` (ผ่าน adminAdjust) · `suspend-economy` · `restore-economy` · `GET economy-suspensions`
  - FE: modal "มอบ Points" ในหน้า points · แผงระงับ/ปลดระงับในหน้า user detail · หน้า `/nuxnan-admin/blacklist` + เมนู sidebar · `EconomySuspendedBanner` บนหน้า Earn/Points + Earn/Wallet
  - หมายเหตุ: controller เดิม catch `\Exception` คืน `$e->getMessage()` 400 → ผู้ใช้เห็นข้อความไทยชัดเจน (บล็อกก่อนเขียน DB ไม่มี partial write)

- **#21 audit log แยกสำหรับการระงับบัญชี** (ใช้รูปแบบเดียวกับ `AdminUserDeletionAudit`)
  - model + migration `account_suspension_audits` (user_id/email snapshot · action suspend|restore · points/wallet flags · reason · performed_by · ip · user_agent)
  - เขียน audit ใน suspend/restore · `GET /api/admin/suspension-audits` (รวม) · `GET /api/admin/users/{id}/suspension-audits` (รายคน)
  - FE: หน้า `/nuxnan-admin/blacklist/audit` (ลิงก์ปุ่ม "ประวัติ") · ส่วน "ประวัติการระงับ" ในหน้า user detail

- **#22 feature test** `tests/Feature/AccountSuspensionTest.php` — ครอบ enforcement: earn ถูกบล็อก+cancelled · spend/transfer/convert/withdraw/deduct throw · บัญชีปกติยังทำงาน · helper · audit model

### ⏳ เหลือเจ้าของทำบน dev (owner-gated — รันในคลาวด์คอนเทนเนอร์ไม่ได้: ไม่มี vendor/node_modules · composer install ติด proxy)
- `php artisan migrate` (สร้างคอลัมน์ suspension #20 + ตาราง `account_suspension_audits` #21)
- `php artisan test --filter=AccountSuspensionTest` (+ `-c phpunit.mysql.xml` ตาม G26) · `./vendor/bin/pint`
- ทดสอบด้วยมือ: endpoint suspend/restore (ขึ้นกับ role/permission seeding · test อัตโนมัติไม่ครอบ) · แบนเนอร์ฝั่งผู้ใช้ · ยืนยันเข้าเรียนได้ปกติ

---

## 2026-10-09 — เมนู #15 ทะเบียนนักเรียน: audit (ขั้น [1]+[2]) · เมนูสุก/เทสต์ครบ — ต่างจาก #12–#14

### สถานะ: 🟢 audit เสร็จ · ไฟล์รอง `.agents/school-admin/15-students.md` · รอเจ้าของเคาะ Q1–Q4 (หลายข้ออาจปิด by-design)
(ต่อจากลำดับ loop #12 → #13 → #14 บุคลากร → **#15 ทะเบียนนักเรียน**)

### สแกนแล้ว
- FE `admin/students/{index,import,intake,import-history}.vue` + `StudentDataTable` (595) + `useStudentEnrollmentActions`/`useStudentAccountService`
- BE `StudentIntakeController` · `StudentImportController` · `StudentLifecycleController` · `StudentAccountController` · Master `StudentController`+6 ตัวย่อย
- authz เป็นระบบ: `EnrollmentPolicy`(intake/import/lifecycle) + Gate + FormRequest::authorize + `scopeBindings()` tenant · route read ติด `students.view`/`students.export`
- **เทสต์ครบ** (Lifecycle/Import/Intake/EnrollmentPolicy/StudentMaster/RosterImport/EnrollmentAudit...) · stats คืน `{stats:{...}}` ตรง FE

### Gap (เล็ก/ไม่สอดคล้อง — ไม่ใช่ P0)
- **G1 (หลัก)** `EnrollmentPolicy::isAcademyAdmin` เช็คแค่ `member.role∈{admin,director}`(+owner) ไม่อ่าน academy_role.permissions ⇒ custom role ถือ `students.manage` intake/import ได้ (ผ่าน hasAnyPermission) แต่ lifecycle (promote/graduate/drop/transfer) **ไม่ได้** — inconsistent
- **G2** enrollment-history v1 (`groups.view`) ซ้ำ v2 (`enrollment.lifecycle`) · FE ใช้ v2 · v1 อาจ dead
- **G3** permission แยกสองทาง (middleware `userCan`→role.permissions vs policy `member.role`+hasAnyPermission) เสี่ยง drift
- **G4** registry ไม่มี edit/delete ตรง — แก้ผ่าน change-request flow · เอาออกผ่าน lifecycle (ยืนยันดีไซน์)

### 🎯 เมนู #15 ปิดครบทุก gap (G1–G5) — เหลือเจ้าของ verify MySQL เท่านั้น
- **Q4 เคาะแล้ว 2026-10-10** (by-design): change-request flow (แก้ข้อมูลนักเรียน = ขอ→อนุมัติ) เป็นดีไซน์ที่ต้องการ · ปิด G4 ไม่ต้องแก้โค้ด
- **ST15-S3 เสร็จ 2026-10-10** (เจ้าของเคาะ: แก้ G5 align authz): `StudentMasterProfilePolicy::view`(students.view/manage) · `update`/`approveRequests`(students.manage) ผ่าน helper `memberHasPermission` · `StudentProfileController::checkAccess()` manage→admin(เลขบัตรเต็ม) view→teacher(masked) · guardians คง guardians.* · เทสต์ `StudentMasterPolicyTest` +2 · php -l ผ่าน
- **เหลือเจ้าของรัน MySQL:** `--filter=EnrollmentPolicyTest` (G1) + `--filter=StudentMasterPolicyTest` (G5) + `--filter=StaffAuthzTest` (#14) + pint
- **ST15-S2 เสร็จ 2026-10-10** (เจ้าของเคาะ Q2 = ลบ v1): ลบ route `enrollment-history` v1 (`groups.view`) + method `ClassroomController::getStudentEnrollmentHistory` ที่ตายแล้ว · ยืนยัน FE ใช้ v2 เท่านั้น · ไม่มี test/caller อื่น · php -l ผ่าน
- **Q3 เคาะแล้ว 2026-10-10** (Master profile = ส่วนหนึ่งของ #15): audit 8 controller (~2,100 บรรทัด) + route `student-profile.php` ที่มีแค่ `auth:api` → **guard ครบทุก method ไม่มีรูรั่ว PII** (profile=checkAccess · sections=authorize('update') · guardians=guardians.* · change-req=approveRequests · home-visit=abort_unless) · เจอ **G5**: profile view/update/approveRequests + checkAccess ยึด member.role ไม่รับ `students.view/manage` (เหมือน G1 แต่คุม PII) → รอเจ้าของเคาะว่าจะ align แบบ Q1 ไหม
- **ST15-S1 เสร็จ 2026-10-10** (เจ้าของเคาะ Q1 = แก้ G1): `EnrollmentPolicy::lifecycle()` เพิ่มด่าน `memberHasPermission(...,['students.manage'])` (อ่าน academy_role.permissions แบบเดียวกับ intake/import) ⇒ custom role นายทะเบียนทำ promote/graduate/drop/repeat/transfer ได้ · ไม่แตะ rollover commit/undo · เทสต์ `EnrollmentPolicyTest` +2 (manage ได้ · view อย่างเดียวไม่ได้) · php -l ผ่าน · เหลือเจ้าของรัน MySQL + pint

---

## 2026-10-07 — เมนู #14 บุคลากร: audit (ขั้น [1]+[2]) · โมดูลพังหลายชั้น "สร้างไว้แต่ไม่เคยต่อ backend จริง"

### สถานะ: 🔴 audit เสร็จ · ไฟล์รอง `.agents/school-admin/14-staff.md` · รอเจ้าของเคาะ Q1–Q5 ก่อน ST-S1
(ต่อจากลำดับ loop #12 คอร์ส → #13 หลักสูตร → **#14 บุคลากร**)

### สแกนแล้ว (ยิง schema/route/model จริง)
- FE `staff.vue` (738 บรรทัด) · BE `StaffController` (439) · route `academy.php:767–824` · migration `2026_02_04_100003_create_staff_system_tables.php`
- ต่างจาก #13 (ฟีเจอร์ครบ เหลือ authz) — **#14 พังตั้งแต่ contract FE↔BE จนถึง schema-drift** คล้าย Expense เมนู #8

### 🔴 Gap (รายละเอียดครบในไฟล์รอง)
- **FE contract:** F1 gate `isAdmin` แต่เมนูโชว์เมื่อ `staff.view` (เด้งออก · G21 ซ้ำ) · F2 list อ่าน paginator เป็น array · F3 summary อ่านผิดชั้น (การ์ด 0) · F4 query ไม่เข้า URL (กรอง/แบ่งหน้าตาย) · F5 create ส่ง `employee_type`/`department` free-text + ไม่ส่ง first_name/last_name NOT NULL (พังถาวร) · F6 PUT ชน PATCH 405 · F7 ปุ่มเปลี่ยนสถานะไม่มี · F8 ไม่มี UI สร้างตำแหน่งแต่ create บังคับ position (dead-end)
- **BE schema-drift:** B1 scope `byStatus`/`byType` ไม่มี → 500 · B2 `show()` โหลด `supervisor` ไม่มี relationship → 500 · B3 store validate 6 ฟิลด์ไม่มีคอลัมน์ + ไม่เก็บ first_name/last_name · B4 updateStatus เขียน `termination_*` (จริงคือ `resignation_*`) → 500 · B6 position `requirements`/`code` unique global
- **Security/Test:** B7 write ทุกเส้นใช้แค่ `staff.view` (ควรแยก `staff.manage`) · B8 ไม่มีเทสต์

### เคาะ Q1–Q5 แล้ว → ST-S1–S6 โค้ด/เทสต์เสร็จครบ (2026-10-07)
เจ้าของเคาะ: Q1 ชื่อ/รูปจาก user (first/last nullable) · Q2 ทะเบียน+ตำแหน่งล้วน · Q3 write=`staff.manage` read=`staff.view` เปิดหน้าให้ staff.view · Q4 ฝ่าย=`department_id` · Q5 enum ยืนยัน
- **ST-S1** routes `academy.php` แยกสิทธิ์รายเส้น (read=staff.view 5 · write=staff.manage 7 · กลุ่มเหลือแค่ visibility ตามบทเรียน SM-S1) + `staff.vue` เปิดหน้าให้ `staff.view` · ปุ่มจัดการ gate ด้วย `canManage`
- **ST-S2** `StaffController` ซ่อม scope (byStatus/byType) · ตัด supervisor · store/update ตรง schema จริง (scoped `Rule::exists` ต่อโรงเรียน · user_id unique/โรงเรียน) · updateStatus→resignation_* · position requirements ตัด + code unique/โรงเรียน · เพิ่ม `departments()` + staff_count · **migration** first_name/last_name nullable
- **ST-S3** `staff.vue` ซ่อม contract: list อ่าน paginator · summary อ่าน by_status · query ใน URL · payload employment_type/department_id · PUT→PATCH · err.data (shape จริงของ useApi)
- **ST-S4** modal ตำแหน่งมี CRUD เต็ม (สร้าง/แก้/ลบ) + empty-state ชี้สร้างตำแหน่งก่อน
- **ST-S5** สถานะเป็น inline select (manage) เรียก updateStatus · badge 5 สี (view)
- **ST-S6** `StaffAuthzTest.php` 14 เคส (authz view/manage split · tenant 403/404 · resigned ตั้ง resignation_date · create ไม่ต้องมี first_name)
- หลักฐานที่รันเอง: `php -l` ผ่านทุกไฟล์ backend · SFC balanced · ไม่มี ref เก่าค้าง (employee_type/err.response = 0) · **vendor+node_modules ไม่มีใน container** ⇒ เหลือเจ้าของรัน migrate + `test -c phpunit.mysql.xml --filter=StaffAuthzTest` + pint + `npm run build`
- PR: UtaiSalem/nuxnan#32 (branch `claude/gallant-hopper-iux8ft`)
- **2026-10-10 fix หลังเจ้าของรันเทสต์ MySQL (4 failed):** `Class App\Models\Department not found` — ตาราง `departments` ถูกอ้าง FK แต่ไม่มี model/migration (G25) → เติม `Department` model กัน 500 (`3079861`) แล้ว **ST-S7** เจ้าของเคาะเลือก B: ฝ่าย = `AcademyGroup`(type=department เมนู #9) ไม่ใช่ orphan `departments` → migration ถอด FK · relation/validation/endpoint ชี้ academy_groups · ลบ Department model · StaffAuthzTest 17 เคส · เหลือเจ้าของ migrate + test MySQL

---

## 2026-10-07 — เมนู #13 หลักสูตร: audit (ขั้น [1]+[2]) · ฟีเจอร์ครบ แต่เจอช่องโหว่สิทธิ์ P0

### สถานะ: 🔴 audit เสร็จ · ไฟล์รอง `.agents/school-admin/13-curriculums.md` · รอเจ้าของเคาะ Q1–Q3 ก่อน CR-S1
(เมนู #12 คอร์สเรียน CO-S1–S7 merge เข้า main แล้วใน PR #30 squash `2fab408`)

### สแกนแล้ว
- FE `curriculums.vue` (1,140 บรรทัด) ฟีเจอร์ครบ (CRUD + คอร์สในหลักสูตร + นักเรียน + สถิติ) · gate UI ด้วย `useAcademyRole` can()/isAdmin()
- BE `CurriculumController` (611 บรรทัด) ครบทุก method · route `academy.php:604–636` ใต้ `auth:api` เท่านั้น

### 🔴 Gap P0
- **G1** ทั้งโมดูล curriculum ไม่มี authz backend เลย (ไม่มี isAdmin/userCan/abort/tenant) → ใครล็อกอินก็ CRUD หลักสูตร/คอร์ส/นักเรียนของโรงเรียนไหนก็ได้ (FE กันอย่างเดียว)
- **G2** กลุ่ม `curriculums/{curriculum}` ไม่มี `{academy}` ใน path → bind ตรง ๆ รั่วข้ามโรงเรียนด้วยการเดา id (getStudents คืน name/email/photo)
- **G3** ไม่มีเทสต์

### ค้าง — รอเคาะ Q1 (permission key = courses.*?) · Q2 (ใครจัดการ/ครู-นักเรียนดูแค่ไหน) · Q3 (enroll นักเรียนอยู่ #13 หรือ #15 ทะเบียน)
แตกงาน CR-S1 (ปิด G1+G2 สิทธิ์+tenant) · CR-S2 (เทสต์ authz+isolation)

---

## 2026-10-07 — เริ่มเมนู #12 คอร์สเรียน: audit (ขั้น [1]+[2]) · พบ gap 7 ข้อ

### สถานะ: 🔴 audit เสร็จ · เขียนไฟล์รอง `.agents/school-admin/12-courses.md` แล้ว · ยังไม่แตะโค้ด · รอเจ้าของเคาะ Q1–Q3
ต่อเนื่องจากแผน loop เมนูโรงเรียน (ถัดจาก #11 ตารางเรียน) · เมนู #12 = จัดการ **catalog รายวิชา** ของโรงเรียน (ไม่ใช่เนื้อหาในคอร์ส)

### สแกนโค้ดจริงแล้ว (ขอบเขต: หน้า `academies/[name]/admin/courses/`)
- FE: `index.vue` (list 2 แท็บ คลัง+ตลาด) · `create.vue` (ฟอร์มสร้าง) · **ไม่มีหน้า edit**
- BE: `AcademyCourseController` (`getAcademyCourses`/`store`) · โฟลว์แก้/ลบอยู่ที่เจ้าของคอร์ส `CourseController` (`PUT/DELETE /courses/{course}`)
- Course model: status tinyint 1=published/2=draft/3=archived + finalization_status · permission key `courses.*` มีครบและ assign ให้ role แล้ว

### Gap ที่พบ (G1–G7, รายละเอียดในไฟล์รอง)
- G1 ปุ่มลบในหน้า list เป็นปุ่มตาย (ไม่มี handler) · G2 ลิงก์ edit ชี้หน้า `{id}/edit` ที่ไม่มีไฟล์ (404)
- G3 FE แสดงสถานะ draft(2)/archived(3) ผิด (map แค่ 0/1) · G4 list gate แค่ `visibility:courses` ไม่ใช่ `courses.view`
- G5 create ไม่มี permission middleware (เช็ค isAdmin||teacher ภายใน) · G6 ไม่มี endpoint แก้/ลบในโฟลว์ admin
- G7 `store()` comment ฟิลด์ส่วนใหญ่ทิ้ง บันทึกแค่ name/code/description/cover

### ค้าง — รอเจ้าของเคาะก่อนเริ่ม CO-S1
- Q1 ขอบเขต = แค่ catalog ใช่ไหม (เนื้อหาคอร์สเป็นงานหน้าเจ้าของคอร์ส) · Q2 สิทธิ์แก้/ลบ (admin แก้ของครูคนอื่นได้ไหม · ลบคอร์สที่มีนักเรียนแล้ว?) · Q3 สิทธิ์สร้าง (ครูทุกคน vs `courses.create`)
- แตกงานเป็น CO-S1 (ด่านสิทธิ์) · CO-S2 (FE สถานะ) · CO-S3 (ปุ่มลบ) · CO-S4 (หน้า edit) · CO-S5 (store ฟิลด์ครบ) · CO-S6 (เทสต์)

---

## 2026-10-05/06 — super admin: ดู + ยกเลิก/ดึงคืน (claw-back) transfer & conversion — PR #27, #28 (✅ merged)

### สถานะ: ✅ merged เข้า main ทั้งคู่
- **PR #27** https://github.com/UtaiSalem/nuxnan/pull/27 — merge commit `699fd7f` (2026-10-06) · 2 commit: `630af7d`, `0a28022`
- **PR #28** https://github.com/UtaiSalem/nuxnan/pull/28 — merge commit `0cebe79` (2026-10-06) · 1 commit: `8389a3a`
ต่อยอดจากระบบ fraud-report + suspend (PR #26) · ไม่มี CI ตั้งบน repo นี้

### PR #27 — claw-back transfer & conversion (`630af7d` + `0a28022`)
**แนวคิด:** super admin ย้อนกลับ (ยกเลิก + ดึงคืน) ธุรกรรมที่ทุจริตได้ ทั้งจากหน้า profile ผู้ใช้และจาก list กลาง

**ส่วนที่ 1 — view + claw-back จาก profile (`630af7d`):**
- BE: `AdminWalletController::userTransactions` (wallet) เปิดสิทธิ์ให้ admin (เท่า points lens) + เพิ่ม `type=transfers`
  shortcut, annotate แต่ละแถวด้วย direction/counterparty/reversible/reversed, คืน user block, audit-log การเปิดดู
  · `userPointsTransactions` annotate flag เดียวกัน (แถว fraud_reversal correction ย้อนซ้ำไม่ได้)
  · route ใหม่ `GET /admin/wallet/users/{userId}/wallet-transactions`
  · 🔴 `AdminController::show` แก้อ่าน points จากคอลัมน์จริง `pp` (เดิมอ่าน `points` ที่ไม่มี → โชว์ 0 ตลอด)
- FE: การ์ด "ธุรกรรมการโอน (เงิน & แต้ม)" ในหน้า admin user profile · ปุ่ม "ยกเลิก + ดึงคืน" (ถามเหตุผล) บนแถวที่
  reversible เฉพาะขารับ (super admin เท่านั้น · BE บังคับซ้ำ) · ขาส่ง link ไป profile ผู้รับเพื่อย้อนที่นั่น
  · แก้ binding ยอด wallet/points ที่โชว์ 0 · mobile-first stacked cards + 44px
- Test: `tests/Feature/Wallet/AdminUserTransferLensTest.php` (annotation + auth)

**ส่วนที่ 2 — claw-back จาก list กลาง + conversion reversal (`0a28022`):**
- BE: `App\Support\TransactionReversal` = SSOT ว่าแถว points/wallet ยัง reversible ไหม / ย้อนไปแล้วไหม / รายละเอียดการย้อน
  (ใช้ทั้ง global list + profile lens → กติกาไม่ drift)
  · `FraudRemediationService::reverseConversion` ย้อน conversion points↔money ภายในผู้ใช้เดียวจาก leg ไหนก็ได้
  (policy เดียวกับ transfer: ดึงคืนเท่าที่ยอดฝั่งเครดิตมี, คืนอีกฝั่งตาม exchange rate ที่บันทึก, บันทึก shortfall,
  เขียน correction rows, stamp ทั้งสอง leg · idempotent + locked)
  · `AdminFraudController`: endpoint reverse เดิม dispatch เป็น transfer- หรือ conversion-reversal ตาม type (FE คง 1 endpoint/ตาราง)
  · annotate `/admin/points-transactions` + `/admin/wallet-transactions` ด้วย reversibility flags · refactor profile endpoint ใช้ helper กลาง
- FE: composable `useReverseTransaction` (flow claw-back ถามเหตุผล ร่วมกัน) · list Points & Wallet มี action "จัดการ"
  → "ยกเลิก/ดึงคืน" (หรือ "ยกเลิกการแปลง" สำหรับ conversion) บนแถว reversible + marker "ย้อนแล้ว" บนแถวที่ย้อนไปแล้ว
- Test: `tests/Feature/Wallet/ConversionReversalTest.php` (points→money, money→points partial claw-back, idempotency 2 leg, reject non-conversion)

### PR #28 — pagination ให้ list ธุรกรรม Wallet admin (`8389a3a`)
- `/nuxnan-admin/wallet` ดึงด้วย page/per_page + track currentPage/totalPages อยู่แล้ว แต่ไม่เคย render ปุ่ม → เข้าถึงได้แค่ 20 แถวแรก
- เพิ่มแถบ pagination prev/เลขหน้า/next (mirror หน้า Points) + สรุป "หน้า X / Y • ทั้งหมด N รายการ" · track total + `goToPage()` (bounds-checked) · mobile-first 44px

### ค้างทำ (owner-gated — runtime บนเครื่อง WAMP)
- [ ] `npm run build` ฝั่ง FE แล้วคลิกตรวจจริงที่ 375px (profile lens / points & wallet lists / pagination)
- [ ] รัน `php artisan test -c phpunit.mysql.xml --filter='AdminUserTransferLens|ConversionReversal'` บน MySQL
- [ ] ยืนยันว่า migrate ของ PR #26 (fraud/suspend) รันบน dev DB แล้ว — ฟีเจอร์ชุดนี้ build บน flow suspend เดิม

---

## 2026-10-02 — ระบบร้องเรียนบัญชีทุจริต + ยกเครื่อง alert (SweetAlert) — PR #26 (✅ merged 2026-10-05)

### สถานะ: ✅ merged เข้า main แล้ว (2026-10-05, merge commit `7031969`, branch `claude/youthful-gates-abvw3k`)
PR: https://github.com/UtaiSalem/nuxnan/pull/26 · ต่อยอดใน PR #27/#28 (ดูด้านบน)
⚠️ งาน runtime owner-gated ด้านล่าง (migrate dev DB / build / รัน FraudReportTest บน MySQL) อยู่บนเครื่อง WAMP ของเจ้าของ
— การ merge โค้ดไม่ได้รันสิ่งเหล่านี้ให้ ตรวจยืนยันจากในนี้ไม่ได้

### 1. คำถาม "super admin ระงับบัญชีธุรกรรมแต้ม/เงินได้อย่างไร" → **มีอยู่แล้ว** (session 2026-09-30)
- คอลัมน์ `points_suspended`/`wallet_suspended`/`economy_suspended_*` + routes `suspend-economy`/`restore-economy`
  + บังคับใช้ใน `PointsService`/`WalletService` (`pointsFrozen()`/`walletFrozen()`) + audit `account_suspension_audits`
  + FE: `nuxnan-admin/users/[id]`, `blacklist/`, `EconomySuspendedBanner`
- 🔴 **ติดที่ migration ยังไม่ได้รันบน dev DB** → error `Unknown column 'points_suspended'` ตอนกดระงับ
  → **ต้องรัน `php artisan migrate` บน WAMP** (อย่าใช้ migrate:fresh) ถึงจะใช้ได้ (รวม table ใหม่ด้านล่าง)

### 2. ระบบใหม่: สมาชิกร้องเรียนบัญชีทุจริต (BE+FE ครบ)
- BE: table/model `account_fraud_reports` + `AccountFraudReport` · member API `POST /api/fraud-reports` (+`/mine`)
  · admin API `/api/admin/fraud-reports` (index/stats/show/status/**suspend**) · `suspendFromReport` = ระงับเศรษฐกิจ
  + เขียน `AccountSuspensionAudit` แบบ flow เดิม แล้วปิดคำร้องเป็น action_taken (ใน DB transaction)
  · `StoreFraudReportRequest` (กันร้องตัวเอง/ยื่นซ้ำ) · feature tests `tests/Feature/FraudReportTest.php`
- FE (mobile-first): `ReportAccountModal` + `useFraudReports` · ปุ่ม "ร้องเรียน" บน `profile/[id].vue`
  · admin `nuxnan-admin/fraud-reports/{index,[id]}` · เมนูใน `NuxnanAdminLayout`
- ⚠️ เทสต์รันในคอนเทนเนอร์ไม่ได้ (ไม่มี MySQL + migration repair_academy_donate_claims ใช้ information_schema)
  → ต้องรัน `php artisan test -c phpunit.mysql.xml --filter=FraudReportTest` บนเครื่องที่มี MySQL · pint+php -l ผ่าน

### 3. ยกเครื่องระบบ alert (ตาม feedback เจ้าของ)
- `AlertMessage.vue` (กล่อง alert มีไอคอน 4 แบบ) + `useApiError` (ซ่อน SQL/5xx ไว้หลังปุ่มดูรายละเอียด)
- เปลี่ยนมาใช้ **SweetAlert** (`useSweetAlert`) — confirm + success/error ใน suspend form, fraud-report detail, report modal
- แทน native `confirm()`/`alert()` ที่เหลือในหน้า admin ทั้งหมด (users, blacklist, wallet, settings)
- **toast → SweetAlert เฉพาะ error วิกฤต** (กติกา: งานทั่วไป/โหลด/คัดลอก/โซเชียล = toast · มูลค่า/ย้อนกลับยาก = swal):
  แลก/ใช้/สร้างคูปองล้มเหลว · rollover commit/undo ล้มเหลว
- `useSweetAlert.error()` รับ `detail` เพิ่ม (collapsible, escape HTML)

### ค้างทำ (owner-gated — runtime บนเครื่อง WAMP · ตรวจจากคอนเทนเนอร์ไม่ได้)
- [x] review + merge PR #26 → ✅ merged 2026-10-05
- [ ] `php artisan migrate` บน dev DB (ปลดล็อก suspend เดิม + table `account_fraud_reports`) **ห้าม `migrate:fresh`**
- [ ] `npm run build` ฝั่ง FE แล้วคลิกจริงที่ 375px
- [ ] รัน `php artisan test -c phpunit.mysql.xml --filter=FraudReportTest` บนเครื่องที่มี MySQL

---

## 2026-09-30 → 10-01 — wallet: ถอนเงินไม่ได้ทั้งที่ยอดโชว์พอ (A/B/C merged · D ตั้งใจ)

### สถานะ: ✅ merged เข้า main ครบ — A: PR #15 (`f439613`) · B+C: PR #23 (`c331674`) · D: ยืนยันว่าตั้งใจ ไม่แตะ · worklog: PR #24 (`e3ea28b`, merged 2026-10-01)

เคสที่เจ้าของแจ้ง: สมาชิกมีเงินสะสม 25 บาท กด "ถอน 25" ไม่ได้ (หน้า `/earn/wallet`)

### สาเหตุ (bug A) — ฟอร์มถอนอิงยอดผิดตัว
`WalletService::getBalance()` คืน `total_balance = cash_balance + locked_balance`
แต่ frontend `useWallet.getBalance()` เดิมเลือก `total_balance` มาเก็บลง auth store เป็น `wallet`
→ การ์ด wallet + ฟอร์มถอน (`:max`, ปุ่มลัด, ปุ่ม submit) อิงยอดที่รวมเงินที่ถูกล็อกไว้
แต่ backend หัก/เช็คจาก `users.wallet` (cash) เท่านั้น
🔴 เคสจริง: เงิน 25 ถูกล็อกในคำขอถอนที่ค้างอยู่ → cash=0 แต่การ์ดยังโชว์ 25 →
กดถอนแล้ว backend ปฏิเสธ (cash ไม่พอ / ติดเพดาน `max_pending_requests` default 1)
ยืนยันแล้ว `locked_balance` ถูกเขียนจาก withdrawal flow เท่านั้น (add ตอนสร้าง, ลบตอนจ่าย/คืน)

### การแก้
- `ui/composables/useWallet.ts`: `getBalance()` เก็บ **`cash_balance`** (spendable) ลง store แทน
  `total_balance` เหลือเป็น fallback ท้ายสุด · เพิ่ม reactive `lockedBalance` / `totalBalance`
- `ui/pages/Earn/Wallet.vue`: การ์ด + ฟอร์มถอนอิง cash · โชว์ยอด "ถูกล็อก" เมื่อ `lockedBalance>0`
  · เปลี่ยนป้าย "ยอดเงินคงเหลือ" → "ยอดที่ถอนได้" (mobile-first: `flex-shrink-0` + `min-w-0 break-words`)
- `ui/tests/useWallet.spec.ts`: อัพเดทเทสต์เดิมที่ยืนยันพฤติกรรมบั๊ก → ยืนยันเก็บ cash + expose locked/total

### เกณฑ์ที่รันเอง
- รันตรรกะ getBalance selection + locked/total เป็นสคริปต์ node แยก 11 เคส (รวมเคสสมาชิก
  cash 0/locked 25 → ถอนได้ 0 · cash 25 สะอาด → ถอนได้ 25) ผ่านหมด
- ⚠️ รัน `npm run test` / build เต็มในคอนเทนเนอร์ cloud ไม่ได้ (ไม่มี node_modules · install Nuxt เต็มไม่ผ่าน)
  → **ต้องรัน `npm run test` + build ที่เครื่อง dev ยืนยันอีกครั้งก่อน merge**

### ปัญหา D (ไม่ใช่บั๊ก) — เจ้าของยืนยันว่า "ตั้งใจ"
ค่าธรรมเนียมถอนขั้นต่ำ 5 บาท (`max(amount×1%, 5)`) → ถอน 25 ได้รับสุทธิ 20 เป็นดีไซน์ที่ตั้งใจ
เจ้าของบอกไม่ต้องเน้นยอดสุทธิเพิ่มในฟอร์ม (คง preview เดิม) → ไม่แตะ

### งานต่อยอด B/C — PR #23 (`c331674`, merged 2026-10-01)
ตอนตรวจ A เจอว่า B/C (ที่เคยเป็นแค่ "สาเหตุที่เป็นไปได้") มีงานจริง:

**B — FE/BE ไม่ตรงกัน (บั๊กจริง):** `WalletController::withdraw` ยอมรับ profile first/last
**หรือ** display name (`users.name`) เป็นตัวตรวจเจ้าของบัญชี (matchesFullName) แต่ FE เช็กแค่
profile first/last → ผู้ใช้ที่มี display name แต่ไม่กรอก profile โดนปุ่ม disable + แบนเนอร์ ทั้งที่ BE ยอม
- `ui/pages/Earn/Wallet.vue`: เพิ่ม `displayName` / `payoutNameForMatch` / `hasPayoutIdentity`
  (สะท้อน BE) · แบนเนอร์ + ปุ่ม + hint + prefill `account_name` อิง `hasPayoutIdentity`

**C — เติมเทสต์ guard ด้าน fraud (เดิมไม่มีเลย):**
- `tests/Unit/BankAccountNameMatcherTest.php`: เพิ่มเทสต์ `matches()` (strict first+last) accept/reject
- `tests/Feature/Wallet/WithdrawTest.php`: ชื่อไม่ตรง → 422 + ไม่มี withdraw row + wallet ไม่ลด ·
  profile ว่าง + display name ว่าง → 422 `profile_name_required`

เกณฑ์: `BankAccountNameMatcher` รันกับคลาสจริง 13/13 ผ่าน · ⚠️ feature test (Laravel) + build FE
รันในคอนเทนเนอร์ cloud ไม่ได้ (ไม่มี vendor/node_modules) ยืนยันด้วยการอ่านโค้ด + cast `decimal:2`

### 🔴 ค้างก่อนขึ้นจริง — ต้องรันที่เครื่อง dev
A/B/C merge เข้า main แล้วแต่ **ยังไม่ผ่าน test/build จริง** (รันในคลาวด์ไม่ได้):
```
cd api/nuxnanravel && php artisan test --filter=Withdraw
cd api/nuxnanravel && php artisan test --filter=BankAccountNameMatcher
cd ui && npm run test && npm run build
```

---

## 2026-09-30 — student-card admin: แก้หน้าเด้งขึ้นบนสุดตอนอนุมัติคำร้อง (เสร็จ · merge เข้า main แล้ว)

หน้า `ui/pages/student-card/admin/students/[level]/[room].vue` (URL `/student-card/admin/students/{level}/{room}`)
ทุกครั้งที่กดปุ่มบนการ์ดนักเรียน (อนุมัติ/ปฏิเสธ/เริ่มจัดทำ/ทำเสร็จ) หน้าจะเด้งขึ้นบนสุด → อนุมัติคนล่าง ๆ ต้องเลื่อนใหม่ทุกครั้ง

**ต้นเหตุ 2 ชั้น:**
1. `reviewRequest()` เรียก `fetchStudents()` ซึ่งตั้ง `isLoading=true` → list ทั้งหมดถูกสลับเป็นสปินเนอร์เต็มจอ (unmount/remount)
   ทำให้ดูเหมือน "โหลดใหม่ทั้งหน้า" และ scroll หาย
2. SweetAlert2 ค่าเริ่มต้น `heightAuto:true` ตั้ง height ของ html/body เป็น auto !important ทุกครั้งเปิด/ปิดกล่อง → หน้าเด้ง

**แก้:**
- เพิ่มโหมด `fetchStudents({ silent })` — silent refetch ไม่แตะ `isLoading` (คง list ไว้ให้ Vue patch ด้วย `:key`) + เก็บ/คืน `window.scrollY` หลัง `nextTick`
- ตั้ง `heightAuto:false` ให้ทุก `Swal.fire` ในหน้านี้
- ยังดึงข้อมูลจาก backend เป็น source of truth (`activeCardRequest` นับเฉพาะ pending/approved/in_progress → reject/complete หลุดจากตัวกรอง "มีคำร้อง" ตามเดิม)

**สถานะ:** commit `ac7d50f` + `365c465` → PR #13 merge เข้า `main` (`cea36f3`) · เจ้าของทดสอบจริงยืนยันหายเด้งแล้ว · branch `claude/dazzling-edison-twbe22` ลบแล้ว
**บทเรียน:** เจ้าของทดสอบบนเครื่อง local (WAMP) — ต้อง `git pull` ก่อนเทสต์เสมอ (รอบแรกยังเห็นอาการเดิมเพราะยังรันโค้ดเก่า)

---

## 2026-09-27 — full test suite บน MySQL: cascade fix (238→144) + ที่เหลือเป็น pre-existing

### สถานะ: ✅ แก้ cascade แล้ว (`15f88bf4`) · ⚠️ เหลือ 144 pre-existing (SQLite-vs-MySQL) — งานใหญ่แยก
- รัน `php artisan test -c phpunit.mysql.xml` เต็ม (~710s, 1897 tests): รอบแรก **238 failed / 1650 passed**
- 🎯 **ต้นตอ cascade (แก้แล้ว):** test ที่ยิง DDL (implicit commit ข้าม transaction) แล้ว drop/truncate ตารางร่วม
  - `GuardianWriteServiceTest` + `GuardianMergeCommandsTest`: `Schema::create/dropIfExists` students/audit_logs/guardians
    (ออกแบบสำหรับ sqlite :memory:) → tearDown drop ตารางร่วม → เทสต์หลังพังยกแผง · แก้: skip บน prebuilt-MySQL + guard tearDown
  - `ClassroomStudentGuardianPayloadTest`: `truncate()` → `delete()`
  - ผล: **238 → 144 failed** (กู้ ~94 · skipped 8→23)
- ⚠️ **144 ที่เหลือ = pre-existing SQLite-vs-MySQL divergence (46 คลาส)** — ไม่ใช่ cascade/ไม่ใช่จาก session นี้
  (JUnit XML parse): `Incorrect integer value 'active'/'student'` ให้ academy_members.status/role (int col, test ใส่ string, ×46)
  · `personal_code/suggester_code` NOT-NULL ตอน insert users ตรง (bypass factory, ×25) · `Unknown column 'title'/'privacy'`
  select คอลัมน์ที่ไม่มี (×18) · `Data too long` (×10) · BIGINT unsigned out of range (×3) — ทั้งหมดคือคลาสที่ [[project-tests-sqlite-vs-mysql]] อธิบายไว้
- **ทำไมไม่แก้ทั้งหมดในรอบนี้:** กระจาย 46 คลาส/หลายร้อยจุด (218 จุดใส่ status='active' inline), ไม่มี single fix,
  ปนทั้ง test-fixture bug + app-query bug + อาจต้อง schema migration (แนว owner-gated เหมือน member_code/G25)
  → เป็นโปรเจกต์แยกที่ควรทยอยแก้เป็นคลัสเตอร์ ไม่ใช่งาน "ทำให้ผ่าน" รอบเดียว
- JUnit log: scratchpad/suite2.xml · **สรุป: 1729 passed / 144 pre-existing failed / 23 skipped**

### คลัสเตอร์ 1 (status/role int-string) — เสร็จ (`75270127`)
- ~49 failed จาก test ใส่ string enum ให้ int column: `academy_members.status`←'active' (27), `course_members.role`←'student' (19),
  `course_members.status`←'active' (3) · SQLite coerce, MySQL strict reject
- แก้ด้วย **set-mutator** (pattern เดียวกับ `Course::setStatusAttribute` ที่มีอยู่ในโปรเจค): numeric ผ่านตรง (int writes เดิมไม่กระทบ),
  string→map เป็น int · AcademyMember.status (active→2 ฯลฯ, role คง varchar) · CourseMember.status (active→1) + role (student→1/admin→4)
- verify: `AuditLogCallSitesTest` 17 แดง→เขียวหมด · ledger tests ผ่าน status/role แล้ว · regression member-heavy classes เขียว
- 🔗 **clusters เป็นชั้น (layered):** แก้ status/role แล้ว ledger tests ไปโผล่คลัสเตอร์ 2 ต่อ

### คลัสเตอร์ 2 (users.suggester_code NOT-NULL) — เสร็จ (`04637cd3`)
- `users.suggester_code` = varchar NOT NULL DEFAULT '99999999' บน MySQL (drift; migration ว่า nullable) · ledger tests
  ส่ง `suggester_code => null` ตรง ๆ (เจตนา "ไม่มีผู้แนะนำ") → explicit null ข้าม default → 1048 cannot be null (sqlite ปล่อยผ่าน)
- แก้: ลบ key `suggester_code=>null` (4 จุด/2 ไฟล์ ledger) → DB default '99999999' apply = sentinel "ไม่มีผู้แนะนำ"
  (AcademyClaimService/CourseClaimService: `suggester_code ? lookup->where(id!=platform) : null` · '99999999'=platform ถูก exclude → null เหมือนเดิม)
- verify: AcademyClaimLedgerTest + CourseClaimLedgerTest **14 passed** (7+7) บน MySQL
### คลัสเตอร์ 2b (users.personal_code NOT-NULL) — เสร็จ (`a4471af8`)
- `users.personal_code`/`reference_code` NOT NULL no-default บน MySQL (drift) · 5 ไฟล์ใช้ `User::create([...])` ตรง (bypass factory)
  ไม่ใส่ code → 1364 doesn't have a default
- แก้: convert `User::create(` → `User::factory()->create(` (8 จุด/5 ไฟล์) — factory เติม personal_code/reference_code
  (generator เดียวกับ signup) · override เดิมชนะ
- verify: 5 คลาส (ClassroomUniqueness/AcademyStudentDetail/AcademyStudentListing/RosterReconciliation/StudentRosterImport) **11 passed** บน MySQL

### สรุปคลัสเตอร์ที่ทำ (1 + 2 + 2b) — verified บน MySQL
- cluster 1 status/role mutator: AuditLogCallSites 17 · cluster 2 suggester_code: ledger 14 · cluster 2b personal_code: 11
- **ยังเหลือ (จาก 144):** `Unknown column 'title'/'privacy'` (×18, genuine query bug — select คอลัมน์ที่ไม่มี),
  `Data too long` (×10), BIGINT out of range (×3), + คลาสอื่น (LessonQuestionScoring/StudentSectionalUpdate/CoursePurchaseFlow ฯลฯ)
  · net count ที่แท้จริงต้อง full re-run

### คลัสเตอร์ 3 (Unknown column: title/member_name/privacy) — เสร็จ (`d99479a1`)
รัน full suite ใหม่: **69 failed / 1804 passed / 23 skipped** (จาก 144 หลังทำ 1/2/2b) · JUnit ที่ session scratchpad/cluster3.xml
Unknown-column จริง = **9 test / 3 คอลัมน์** (เลข 15/3/3 ใน grep คือ message ซ้ำใน XML):
- **courses ไม่มี `title`** (ชื่อจริง = `name`; ไม่มี migration ไหนสร้าง title เลย → genuine bug ไม่ใช่ drift) →
  แก้ 3 จุด query: `CampaignController::targetCourses` (ตัด title จาก select+where), `CourseController::searchCourses`
  (ตัด title + `cover_image`→`cover as cover_image`), `PublicAcademyDetailResource` (ตัด title จาก select)
  · ครอบ 5 test: CampaignSystem search-targets, CourseAdminSearch ×3, PublicSchoolDiscovery donation-signals
- **academy_members ไม่มี `member_name`** (เป็น accessor: user->name > student th/en ที่ `AcademyMember::getMemberNameAttribute`,
  ไม่ใช่คอลัมน์ · คอลัมน์จริงอยู่บน course_members) → `AcademyMemberController::getAcademyMembers` เปลี่ยน
  `where('member_name',...)` เป็นค้นผ่าน relation `user` + `student` (th/en) · resource output ใช้ accessor เหมือนเดิม (ผ่าน)
- **course_groups.privacy = drift** (migration `2026_01_03_020322` สร้างไว้ แต่ guard `hasColumn` + dev/prod ถูก import
  dump ทับจนคอลัมน์หาย และแถว migration = ran แล้ว เลยไม่เติมซ้ำ) → **repair migration `2026_09_27_000004`**
  idempotent เติม enum('public','private') default public (down = no-op เพราะเป็น base schema ของ migration เดิม)
  · pattern เดียวกับ member_code/academy_donate_claims · migrate dev DONE batch 142 · ครอบ 3 test:
  CourseEnrollmentApproval ×2, CourseGroupMemberRemoval
- **verify บน MySQL:** 4 ไฟล์ cluster-3 บริสุทธิ์ **20 passed** (AcademyMemberFilter/CourseAdminSearch/
  PublicSchoolDiscovery/CourseEnrollmentApproval) · pint passed · ไม่มี "Unknown column" เหลือ
- 🔗 **layered:** 2 test ในไฟล์เดียวกันเด้งไป cluster อื่นหลังปลด Unknown-column blocker (ไม่ใช่ของ cluster 3):
  `CampaignSystemTest::it_limits_rewarded_views` = decimal rounding (5003.85 vs 5003.83) ·
  `CourseGroupMemberRemovalTest::remove_also_clears_pending_join` = `1265 Data truncated for column 'status'`
  (insert int 0 ลง course_group_members.status ที่เป็น enum) → เข้าคลัสเตอร์ Data-too-long/truncation

### 🔴 ของค้าง cluster-3 family (untested — ต้องเคาะก่อนทำ): `course:id,title` ที่ยังไม่แตะ
เจอ 4 จุดที่ select `course:id,title` (courses ไม่มี title) แต่ **ไม่มี test คลุม** → จะ 500 บน prod เงียบ ๆ
เหมือนเคส avatar (SET-S9 ที่ตอนนั้นกวาดทั้ง 36 จุด). ไม่แก้รอบนี้เพราะ **แตะ response key ที่ FE เห็น** (`course.title`→`course.name`)
โดยไม่มี test/รู้ฝั่ง FE ยืนยัน — ควรทำเป็น sweep แยก + assert payload key เหมือน SET-S9:
- `GradeAppealController::myAppeals:64` — `course:id,title` (คืน model ตรง, FE อ่าน course.title)
- `CertificateService::getStudentCertificates:240` — `course:id,title,cover_image` + อ่าน `$course->title` ที่ :102/:356/:384
- `RemediationController:341` + `RemediationService:376` — `remediationSession.course:id,title`
  (หมายเหตุ: `remediationSession:id,title,...` ตรงนี้ **ไม่ใช่บั๊ก** — course_remediation_sessions มี title จริง)

### ✅ course:id,title sweep — เสร็จ (`5bc60a4c`) [2026-09-28]
เช็ค FE ก่อน: ทุกจุดใช้ `course.title || course.name` อยู่แล้ว (defensive) → เปลี่ยน select/read เป็น `name` ปลอดภัย
(เดิม title = null หรือ 500 บน MySQL อยู่แล้ว ไม่ regress) · แก้ 5 จุด: GradeAppeal, CertificateService
(course:id,title,cover_image→id,name,cover + read $course->title 3 จุด→name), Remediation ×2, +CourseCompletion
(full-model read title=null → name) · verify: smoke-run 3 query บน MySQL ผ่าน ไม่มี Unknown column · pint ok
(endpoint พวกนี้ไม่มี test — CourseCompletionApiTest ถูก skip บน prebuilt-MySQL)

### คลัสเตอร์ Data-too-long/truncation — เสร็จ (`80eb296b`) [2026-09-28]
16(+1) failure / 4 กลุ่มราก (SQLite ปล่อยผ่าน length+enum, MySQL strict):
- **student_cards.student_number varchar(8)** (ถูกต้อง — data จริง max 5) · test ตั้ง `student_id='S'.uniqid()`
  (14 ตัว) แล้ว app คัดลอกลง student_number → overflow → แก้ fixture `'S'.substr(uniqid(),-7)` 3 ไฟล์ (กู้ 10 test)
- **campaign_delivery_events.status varchar(16)** แคบกว่า const ของ model เอง (`insufficient_visibility`=23) →
  migration `2026_09_28_000001` widen เป็น varchar(32) (in-place MODIFY, index คงอยู่) · migrate dev DONE
- **fixture ค่าไม่ตรง schema:** students.status `'studying'`→`'active'` · class_level `'legacy-level'`→`'legacy'`
  + class_section `'legacy-room'`→`'oldroom'` (>varchar(10)) · classrooms.status test เขียน `'inactive'`
  (enum มีแค่ active/archived) → `'archived'`
- **course_group_members.status enum('0','1')**: เขียน int 0 = index ผิด (MySQL 1265 truncated), int 1 →'0' เพี้ยน →
  **set-mutator** coerce string label (pattern cluster 1, ไม่แตะ schema — dev 4,166 แถว) · แก้บั๊ก prod join กลุ่ม private
- verify: 7 ไฟล์เขียวบน MySQL · pint ok
- 🔴 **ยังไม่แก้ (เคาะเจ้าของ/คนละคลัสเตอร์):**
  1. `academy_point_accounts.balance` = bigint **UNSIGNED** แต่ `AdRevenueIntegrityTest` ใส่ -5 ทดสอบ scanner ยอดติดลบ
     → ถ้ายอดติดลบเกิดไม่ได้จริง scanner ก็ตายอยู่แล้ว = ต้องตัดสินใจว่า balance ควร signed ไหม (money-adjacent)
  2. `AdDeliveryHardeningTest` 2 test (complete/replay) = `DomainException 'No active revenue share policy'`
     (ขาด seed RevenueSharePolicy) — คนละคลัสเตอร์ ไม่ใช่ truncation
- 🔗 layered: student_number/campaign fix แล้วโผล่ classrooms.status + revenue-policy (แก้/flag ตามด้านบน)

### decimal rounding (campaign reward) — เสร็จ (`06f735fd`) [2026-09-28]
`CampaignViewService` increment wallet (DECIMAL(15,2)) ด้วยค่าเศษ 0.76667/view → MySQL ปัดทีละ credit
เป็น 0.77, SQLite สะสม float → wallet เพี้ยน (5003.85 vs test คาด 5003.83 = ค่า SQLite) · แก้ `round($reward,2)`
ทั้ง viewer+referrer → เท่ากันทุก engine (prod ไม่เปลี่ยน — MySQL ได้ 5003.85 อยู่แล้ว) · test คาด 5003.85 · 13 passed
🔴 **BIGINT out-of-range** = มีแค่ `academy_point_accounts.balance=-5` (deferred — เจ้าของเคาะเรื่อง signed)

### คลัสเตอร์ revenue-policy — เสร็จ (`a5c1a36c`) [2026-09-28]
12 test (RevenueSharePolicyResolver 2, RewardDistribution 8, AdDeliveryHardening 2) แดงด้วย
`DomainException 'No active revenue share policy found'` · default platform policy (60/25/10/5) ถูก
**insert เป็น data โดย migration `2026_07_18_220000`** → sqlite (RefreshDatabase รัน migration) มีแถว แต่
prebuilt MySQL (`test:db:rebuild` คัดโครงสร้างอย่างเดียว ไม่คัด data) → nuxnan_testing 0 แถว → resolver throw
(dev เองก็ drift เป็น student=70) · แก้: **trait `SeedsDefaultRevenueSharePolicy`** (firstOrCreate key
scope/version=1 → no-op บน sqlite) เรียกใน setUp 3 คลาส · 26 passed บน MySQL
🔑 **บทเรียนใหม่:** ทุก data-migration (insert reference data) จะหายบน prebuilt MySQL — test ที่พึ่งมันต้อง seed เอง

### คลัสเตอร์ row-count divergence — เสร็จ (`2a2a1d8d`, `bfc02fce`) [2026-09-28]
6 test แดงเพราะจำนวนแถวไม่ตรง — 3 ต้นตอต่างกัน:
- **ElectionVoterRoll `?missing=member_code`** (2 vs 1): filter `orWhere('member_code', 0)` เป็น legacy
  ตอน member_code เป็น int · เดี๋ยวนี้ varchar → บน MySQL string ที่ไม่ใช่ตัวเลข ('ACTOR') coerce→0
  → `'ACTOR'=0` true → นับว่า missing ผิด · แก้: ตัด `orWhere(...,0)` เหลือ whereNull OR ''
- **ElectionBallot casting-no-log** (1 vs 0): test ใช้ `count()` เป็น id threshold — บน prebuilt MySQL
  AUTO_INCREMENT ไต่ข้าม test แต่ count() นับเฉพาะแถวใน transaction → log จาก issue() (id สูง) หลุดเข้ามา
  · แก้เป็น `max('id')`
- **StreakLeaderboard ×4** (เห็น 7 แทน 3 ฯลฯ): ไม่ใช่ query — เป็น **test pollution**. leaderboard นับ user
  ทั้งระบบ เจอ user แปลกปลอม 4 ตัว · หา polluter ด้วย **tripwire** (แปะ log จำนวนแถวต้นเทสต์ทั้ง suite ใน
  TestCase::setUp แล้วดูจุดที่ 0→4) → `ElectionPermissionBackfillMigrationTest::test_backfill_round_trip`
  เรียก `$migration->up()` (Schema::create = DDL → implicit commit) หลังสร้าง academy+4 user → รั่วทั้ง suite
  (856 เทสต์ถัดไปเห็นเลข 4 คงที่ = polluter ตัวเดียว) · แก้: markTestSkipped บน prebuilt (family เดียวกับ
  Guardian*/AcademySettingsAuditLog) · verify: Election 52 passed · Streak 5 passed + residual 0

### คลัสเตอร์ CoursePurchase + LessonAttachment — เสร็จ (`5ceabfdc`) [2026-09-28]
13 test / 3 ต้นตอ:
- **course_purchases.academy_id drift**: migration `2026_06_11` เพิ่มคอลัมน์ (mark ran) แต่ dev/testing ไม่มี
  (dump ทับ + ไม่มี hasColumn guard) → purchase academy-scoped `where('academy_id')` → 1054 Unknown column →
  catch เป็น 400 · แก้: repair migration `2026_09_28_000002` idempotent เติมคอลัมน์+FK (AcademyCoursePurchase 5 + CoursePurchaseFlow 3)
- **courses.total_sales underflow**: CloneCourseJob refund `decrement('total_sales')` เมื่อ=0 → 0-1 BIGINT UNSIGNED
  = 1690 out of range · แก้: decrement เฉพาะเมื่อ >0 (CoursePurchaseFlow failed_method ×3)
- **LessonAttachment download/destroy 404**: route 2 param ({lesson},{attachment}) แต่ method รับ scalar เดียว →
  Laravel ฉีด param **แรก** (lesson id) เข้า $attachment → findOrFail(lesson_id) บน attachments ไม่เจอ → 404 ·
  SQLite บังเอิญผ่านเพราะ id 2 ตารางชนกัน (AUTO_INCREMENT reset ต่อเทสต์) · MySQL id ต่างกัน · แก้: resolve จาก
  `$request->route('attachment')` ตรง ๆ · verify 24 passed

### คลัสเตอร์ CourseLifecycle + WithdrawalErrorMapping — เสร็จ (`183b3aa6`) [2026-09-28]
6 test / 2 ต้นตอ:
- **CourseLifecycle status=4 stale** (3): test คาด `courses.status=4` → EnrollmentClosed แต่ status consolidate
  เป็น 1/2/3 แล้ว (`f0db46dd`) — ไม่มีที่ไหน set status=4, "closed" มาจาก end_date อดีต/finalization ·
  เจ้าของเคาะ "test เก่า → align เป็น end_date" → แก้ 3 test ใช้ `end_date => now()->subDay()` แทน status=4
  (+ เก็บกวาด status=4→1 ใน test precedence) · lifecycleState() ไม่มี branch status=4 (ไม่แตะโค้ด prod)
- **WithdrawalErrorMapping 403** (3): role SUPER_ADMIN seed โดย migration `2026_01_21` (data) แต่ prebuilt
  MySQL ไม่มี → `assignRole` no-op เงียบ (guard `if ($role)`) → admin guard 403 แทน 500/409/422 ·
  เพิ่ม `Role::firstOrCreate(['name'=>'SUPER_ADMIN'])` (pattern เดียวกับ AcademyArchiveTest) · family เดียวกับ revenue-policy
- verify: 34 passed บน MySQL

### คลัสเตอร์ที่เหลือ (SAI unique / half-point / row-order) — เสร็จ (`764c21c5`) [2026-09-28]
5 test / 3 ต้นตอ:
- **student_academic_info uq_sai_current_student** (generated col `current_student_uid`) เป็น **MySQL-only**
  (migration `2026_06_21` guard `driver===mysql`; sqlite ข้าม) → test ที่สร้าง 2 แถว is_current=1 ต่อ student พัง:
  · `AcademicYearRollover::undo_does_not_delete`: demote SAI current เดิมก่อนสร้าง target-year (invariant 1 current) — แก้ได้
  · `AcademicYearRollover::demotes_other` + `EnrollmentRepair::duplicate_academic_info`: ต้องมี 2 current พร้อมกัน
    (dirty) ที่ MySQL ห้าม → markTestSkipped บน prebuilt (validate logic บน sqlite ที่ไม่มี constraint)
- **QuestionImport decimal**: half-point เปลี่ยน validation → 2.7 reject ด้วย 'ต้องลงท้าย .0 หรือ .5' แทน 'ต้องเป็นจำนวนเต็ม' → อัปเดต assertion
- **HouseImport countBy**: `assertSame` order-sensitive แต่ `rows()` ไม่มี ORDER BY → `assertEquals`
- verify: 44 passed / 2 skipped บน MySQL

### 🏁 รอบปิดยอดจริง (2026-09-28/29): **1868 passed / 1 failed → แก้แล้วเป็น 0 failed** (799s)
**จาก 69 → 0 วันนี้** · JUnit ปิด: session scratchpad/close.xml · rebuild สดก่อนรัน
- **failed ตัวสุดท้าย = `AdRevenueIntegrityTest::test_scan_academy_negative_balance` (balance=-5 บน bigint UNSIGNED)**
  → เจ้าของเคาะ "ยอดห้ามติดลบเด็ดขาด" ⇒ unsigned คือตัวบังคับ invariant, scanner `scanAcademyNegativeBalance`
  (where balance<0) ยิงไม่ได้ = dead code → **ตัดทิ้ง** (method + RiskScanCommand line + 2 test) `a3eb840f`
  · ReconcileAll มี academyBalances() reconcile ตัวจริงอยู่แล้ว (stored vs transaction) ไม่กระทบ · AdRevenueIntegrity 2 passed
- **27 skipped:** รวม intentional skip ที่เพิ่มวันนี้ (ElectionPermissionBackfill 2, AcademicYearRollover demotes_other 1,
  EnrollmentRepair duplicate 1) + Guardian*/ของเดิม · **3 incomplete** = markTestIncomplete (AcademyMemberFilters ฯลฯ)
- **สรุปวันนี้:** แก้ ~66 test / 9 คลัสเตอร์ (Unknown-column 9 · truncation 14 · rounding 1 · revenue-policy 12 ·
  row-count 6 · purchase/attachment 13 · lifecycle/withdrawal 6 · SAI/half-point/row-order 5 · + course:id,title sweep)
  · migration ใหม่ 3 (course_groups.privacy · course_purchases.academy_id · campaign_delivery_events.status widen)
  · บั๊ก prod จริงที่เจอ: LessonAttachment positional-param 404 · member_code=0 coercion · total_sales unsigned underflow
- **ค้างเดียว (owner):** balance signedness · ยังไม่ push (branch main)

### 📊 สถานะรวม suite — รอบปิดวันนี้ (2026-09-28): **45 → ~33 failed** (หลัง revenue-policy)
ต้นวัน 69 → 45 (รอบปิด) → **แก้ revenue-policy อีก 12** = เหลือ ~33 (ยังไม่ full re-run ยืนยัน)
รวมแก้วันนี้: Unknown-column 9 + truncation 14 + rounding 1 + revenue-policy 12 + sweep untested = **~36 test**
เหลือ ~33: **row-count divergence** — ElectionBallot/ElectionVoterRoll (member_code int-vs-string filter คืนแถวเกิน)
+ StreakLeaderboard ×2 (คืนแถวเกิน) · balance=-5 (deferred owner) · + เบ็ดเตล็ด · JUnit: session scratchpad/final.xml

---

## 2026-09-27 — ตามเรื่อง academy_donate_claims partial-table bug → พบว่าแก้ไปแล้ว

### สถานะ: ✅ ไม่มีโค้ดต้องแก้ (verify only) — memory เก่า 3 วันจึงคลาดเคลื่อน
- memory `[[project-tests-sqlite-vs-mysql]]` บันทึกว่า `academy_donate_claims` ค้าง partial (มีแค่ PRIMARY,
  ไม่มี index/FK) จาก 64-char auto index name · **ตรวจ dev จริง 2026-09-27: แก้ไปแล้ว**
- migration `2026_07_26_000002` ตอนนี้ใช้ชื่อ index สั้น (`adc_donate_claimer_at_idx`/`adc_claimer_at_idx`) + FK ครบ 7 via constrained()
- dev table: composite index 2 ตัว + FK 7 ตัวครบ (SHOW INDEX / information_schema) · fresh create บน MySQL
  (drop ใน nuxnan_testing แล้ว `$m->up()`) ✅ OK ไม่มี 64-char error · index สั้น + FK 7 ครบ
- ✅ **repair migration (index-only) ทำแล้ว `4279ab77`:** `2026_09_27_000002_repair_academy_donate_claims_indexes`
  เติม composite index ที่ขาดแบบ idempotent (เช็คด้วย `Schema::getIndexes` เติมเฉพาะตัวที่ยังไม่มี) กัน env ที่ค้าง partial
  · down()=no-op โดยตั้งใจ (index เป็นสคีมาฐานของ create migration) · verify: dev no-op ไม่ซ้ำ · testing drop 1 idx →
  up() เติมกลับครบ 2 · รันซ้ำยังคง 2 (idempotent)
- ✅ **orphan check (dev) + FK repair migration ทำแล้ว (`62b1131a`):**
  - ตรวจ orphan ทั้ง 7 FK บน dev: **academy_donate_claims มี 0 rows** (feature ยัง dormant) → 0 orphan · FK ครบอยู่แล้ว
  - `2026_09_27_000003_repair_academy_donate_claims_foreign_keys` — idempotent เติม FK เฉพาะคอลัมน์ที่ยังไม่มี
    (เช็ค information_schema, คง cascade/nullOnDelete ตาม create migration) · down()=no-op
  - verify: dev no-op (FK 7) · testing drop suggester_id FK (7→6) → up() เติมกลับ 7 · รันซ้ำยัง 7 (idempotent)
  - 🔴 **prod:** ต้องรัน orphan-check ก่อน deploy — การเติม FK จะพังถ้ามี orphan · query orphan (7 FK, leftJoin+whereNull)
    เก็บไว้ที่ scratchpad/adc_orphan.php pattern · academy_donate_claims ยังปิดครบ (index+FK repair) · อัปเดต memory แล้ว

---

## 2026-09-27 — ตามเรื่อง member_activity_logs drift (Academy suite 24 แดง)

### สถานะ: ✅ ต้นตอจริงแก้แล้ว (`97f99311`) — 24 แดง → 1 (ที่เหลือ pre-existing แยกเรื่อง)
- **เข้าใจผิดตอนแรก:** คิดว่า testing DB ขาดตาราง (dev schema drift) · จริง ๆ dev **มี** member_activity_logs
  (migration `2025_06_22`, Ran batch 47) · testing DB ที่ค้างเป็นของ rebuild เก่า — rebuild ใหม่ก็ได้ตารางมา
- 🎯 **ต้นตอจริง = test pollution:** [`AcademySettingsAuditLogTest::test_logging_failure_does_not_break_the_save`](../api/nuxnanravel/tests/Feature/Academy/AcademySettingsAuditLogTest.php)
  เรียก `Schema::drop('member_activity_logs')` เพื่อจำลอง logging ล้มเหลว · `Schema::drop` = **DDL → implicit commit**
  ทำให้ transaction ของ RefreshDatabase หลุด → (1) ตารางหายถาวรทั้ง suite (2) ข้อมูล setUp ของเทสต์นั้นไม่ rollback
  → เทสต์ Academy ที่รันทีหลังพัง (missing table + duplicate `S9 Audit Log Academy`) รวม 24 แดง
- **แก้:** จำลอง failure ผ่าน model event `MemberActivityLog::creating()` โยน exception แทน (record() กลืน `\Throwable`
  → save ยังได้ 200) แล้ว `app('events')->forget('eloquent.creating: ...')` ใน finally · **ไม่มี DDL = transaction-safe**
  · full `tests/Feature/Academy/` **24 แดง → 1** (230 passed)
- ✅ **เหลือ 1 แดงตามต่อแล้ว (`28bb634c`):** `AcademyMemberGuardsTest::test_owner_can_self_update` แดงเพราะ
  `academy_members.member_code` = `int unsigned` แต่โค้ดใช้เป็นสตริง (updateIdentity validate `nullable|string|max:50`,
  SUBSTRING/prefix, อีเมล `S{code}@...`, sibling `course_members.member_code` = varchar(50) อยู่แล้ว) · code 'OWN' = SQLSTATE 1366
  → migration int→**varchar(50)** (มี migration เก่า `2026_01_16` ที่ควรทำแต่ dev drift/import dump ทับเป็น int)
  · dev migrate DONE + เก็บ 'OWN' ได้ · **full `tests/Feature/Academy/` 24 แดง → 0 (231 passed)** · existing test เป็น guard ในตัว
- ✅ **ตามต่อความสอดคล้อง 2026-09-27:** ตรวจ member_code ทุกตาราง — `course_members`=varchar(50) (มี migration + cast 'string'
  ครบอยู่แล้ว ไม่ drift), `election_voters`=varchar(20) (คนละ domain) · เหลือแค่ `AcademyMember` ไม่มี cast →
  เพิ่ม `'member_code'=>'string'` ให้ตรงกับ CourseMember (`4629e5a6`) · cleanup: ฆ่า tinker ค้าง (PID 16476, task bleat5xg7)
- **บทเรียน:** `Schema::drop`/DDL ในเทสต์ที่ใช้ RefreshDatabase = pollute ทั้ง process (implicit commit) · จำลอง failure
  ควรใช้ model event / mock ไม่ใช่ DDL (เพิ่มเข้า [[project_tests_sqlite_vs_mysql]] ได้)

---

## 2026-09-26 — #2 frontend wire report export slice

### สถานะ: ✅ เสร็จ (pushed `b4e19ab0`) — export slice (ตามที่เจ้าของเคาะขอบเขต)
- backend #2 แก้ไว้แล้ว (createDefinition/generate/export sync) แต่ FE ยังไม่ wire — รอบนี้ต่อฝั่ง FE
- **useSchoolManagement:** เพิ่ม `createReportDefinition` (POST /reports/definitions) + `exportReport`
  (POST /reports/saved/{report}/export → คืน `data.download_url` = public `asset('storage/...')`)
- **SchoolReportsTab** (อยู่ใน academies/[name]/admin/school-management → SchoolManagement):
  - ปุ่ม "สร้างรายงาน" เดิมเปิด `showReportModal` ที่**ไม่มี modal** → เพิ่ม modal จริง (mobile-first)
    ฟอร์ม name/ประเภทข้อมูล/คำอธิบาย · เลือก data_source จาก **preset ที่ backend generate ได้จริง**
    (school_attendances/tuition_fees/at_risk_students) → map category/columns/report_type ให้อัตโนมัติ
  - `downloadReport()` เดิมเป็น placeholder ว่าง → generate saved report → export (excel→**xlsx**) →
    `window.open(download_url)` ดาวน์โหลด + loading state ต่อปุ่ม + กันกดซ้ำ (`exportingKey`)
  - แทน `prompt()`/`alert()` ด้วย `useSweetAlert` (toast/error) ทั้งหมด
- **verify:** backend endpoints ที่ FE เรียกเขียวบน MySQL — ReportAuditLogTest + ReportExportTest 6/6 (26 assertions)
  · ⚠️ FE ยังไม่ได้ `npm run build` (เจ้าของ handle) — ต้อง rebuild + คลิกจริงที่ school-management ในฐานะ academy admin

### เพิ่มเติม: saved reports tab + refresh fix (`dd6573bc` + `b2f4b7c1`)
- 🔴 **refreshReport เดิมเป็น TODO stub ที่ `updateCachedData([])`** = ล้างข้อมูลรายงานทิ้งทุกครั้งที่รีเฟรช
  → แก้: แยก `buildReportData()` ใช้ร่วม generate+refresh · refresh re-run ด้วย definition+parameters เดิม
  เขียนทับ cached_data (guard definition ถูกลบ → 422) · test `ReportRefreshTest` seed school_attendances จริง
  พิสูจน์ refresh ดึงข้อมูลกลับ (present2/absent1) · **mutation-verified** · report tests 7/7 (31 assertions)
- **FE saved reports tab** (SchoolReportsTab, mobile-first): list (paginator data.data) + favorite star toggle
  + view modal (cached_data เป็นตาราง) + refresh (ทับในที่) + export PDF/Excel(xlsx)/CSV + delete (confirm)
  · composable เพิ่ม getSavedReport/deleteSavedReport/toggleReportFavorite/refreshSavedReport
### เพิ่มเติม: schedules CRUD + updateSchedule bug fix (`d00827f8` + `a5d7eaca`)
- 🔴 **updateSchedule bug:** validate `time_of_day` แต่คอลัมน์จริงคือ `scheduled_time` · createSchedule map ให้
  แต่ update ส่ง `$validated` ตรงเข้า `update()` → พยายามเขียนคอลัมน์ `time_of_day` ที่ไม่มี = SQL error/500
  → แก้: map `time_of_day`→`scheduled_time` ใน update ด้วย · test `ReportScheduleTest`
  (create/update-mapping/toggle/delete) **mutation-verified** (ถอด map = update แดง 500) · report tests 8/8 (43 assertions)
- **FE schedules tab** (SchoolReportsTab, mobile-first): list (report/ความถี่/เวลา/format/ผู้รับ/รอบถัดไป)
  + active toggle switch + create/edit modal (saved report / frequency / day_of_week|day_of_month ตาม frequency /
  เวลา / pdf-excel-csv / recipients คั่น , หรือขึ้นบรรทัด) + delete · composable เพิ่ม 5 method report-schedule
  (แยกชื่อจาก class getSchedules เดิม) · หมายเหตุ: schedule format = **excel** (ไม่ใช่ xlsx เหมือน export)
### เพิ่มเติม: definition management (`71850880` + `eb4953db`) — #2 ปิดครบ
- 🔴 **duplicateDefinition bug:** `ReportDefinition::duplicate(string $newName)` เป็น required param
  แต่ controller เรียก `duplicate()` เปล่า → ArgumentCountError 500 ทุกครั้ง → แก้ส่ง `name.' (สำเนา)'`
  · test `ReportDefinitionTest` (update/toggle/duplicate/delete) mutation-verified (ถอด arg = duplicate แดง 500)
- **FE definition management** (SchoolReportsTab การ์ดแท็บ "รายงาน"): badge "ปิดอยู่"+dim เมื่อ inactive ·
  แถว action toggle/แก้ไข/ทำสำเนา/ลบ (mobile-first 44px) · edit modal แก้เฉพาะ name/description
  (เลี่ยงเขียนทับ category/columns/data_source) · composable +4 method
- backend report tests รวม: AuditLog 3 + Export 3 + Refresh 1 + Schedule 1 + Definition 1 = **9 ไฟล์เขียวบน MySQL**

### เพิ่มเติม: generateQuickReport ทำงานจริง (`647eb345`) — #2 ครบ 100%
- เดิม placeholder toast "ยังไม่พร้อม" · quickReports เดิม (attendance/grades/finance/staff) มี 2 ตัวที่ backend
  ไม่มี data_source · align ใหม่กับ 3 source ที่ generate ได้จริง (school_attendances/tuition_fees/at_risk_students)
- คลิกเดียว: หา definition ที่ data_source ตรงกัน → ไม่มีก็สร้างจาก REPORT_SOURCES preset → generate saved report
  → สลับไปแท็บ "รายงานที่บันทึก" · เป็น orchestration ของ endpoint ที่ test แล้ว (create+generate)
- แก้บั๊ก UI แถม: ปุ่ม quick ใช้ `<component :is="'heroicons:...'">` (string → ไม่ render icon) เปลี่ยนเป็น `<Icon :icon>`
- **verify บน MySQL (tinker, reflection buildReportData ทั้ง 3 source):** school_attendances ✅ 1 row (cols ถูก),
  tuition_fees ✅ 0 row (dev ไม่มีข้อมูล tuition เลย — query โครงสร้างเดียวกับ attendance ไม่ error),
  at_risk_students ✅ 0 row (ตัวที่ไม่มีใน test เดิม เรียก AnalyticsController — ยืนยันไม่ throw) · read-only ไม่มีแถวค้าง
- **#2 report module ปิดครบทุกส่วน ไม่มีค้าง**
- ✅ **testing DB drift ตามต่อแล้ว 2026-09-27** (ดูบันทึกล่างสุด) — ต้นตอไม่ใช่ dev schema แต่เป็นเทสต์ที่
  `Schema::drop` pollute ทั้ง suite · แก้แล้ว (`97f99311`) 24 แดง → เหลือ 1 (member_code pre-existing แยกเรื่อง)

---

## 2026-09-26 — #3 re-profile Course/Academy list (ข้อมูลจริง) + ตัด N+1 ตกค้าง

### สถานะ: ✅ เสร็จ (pushed `a15d7be1`) — #3 ปิดสมบูรณ์
- **guardrail:** perf test 6/6 เขียวบน MySQL (CourseResource 4 + AcademyResource 2, 48 assertions รวม PII matrix) — เฟสเก่าไม่ regress
- **profile ข้อมูลจริง (24 courses, 1 academy):** 🔴 กับดัก harness — scope เช็ค `auth()->guard('api')->id()`
  แต่ tinker `auth()->login()` = web guard → api guard = null → preload ถูกข้าม (false alarm ~2.8 q/แถว)
  · แก้ harness ใช้ `Auth::guard('api')->setUser()` → เห็นภาพจริง
- **N+1 ตกค้าง 1 จุด (จริง):** `CourseResource.auth_progress` → `CourseMember::getPercentageScore()` อ่าน
  `$this->course` (belongsTo) แบบ lazy → `select * from courses where id=?` ต่อคอร์สที่ viewer เป็นสมาชิก
  (viewer #1 สมาชิก 20/24 → x20) · perf test เดิมไม่จับเพราะ viewer ไม่ได้ enroll ในคอร์ส seed
- **แก้:** `$member->setRelation('course', $this->resource)` ใช้ course ที่มีในมือ → ไม่ lazy-load
  · วัดจริง course list 24 แถว **40→20 query** · scaling n=3/6/12/24 = คงที่ ~19-20 (bounded)
- **test:** เสริม `test_..._constant_as_courses_grow` ให้ viewer เป็นสมาชิกทุกคอร์ส (idempotent, achieved_score=42)
  → **mutation-verified** (ปิด setRelation = แดงที่ N+1 slope assertion บรรทัด 73) · MySQL 4/4 · pint ผ่าน
- หมายเหตุ: x3 ที่เหลือ (users cardcounts / roles / plearnd_admins) เป็น batched whereIn คงที่ = ไม่ใช่ N+1

---

## 2026-09-26 — course members: toast bug → cleanup → last_viewed_group ทั้งระบบ

### สถานะ: ✅ เสร็จครบ 5 commit บน main (pushed) — จุดตั้งต้น: toast "ไม่สามารถบันทึกกลุ่มเริ่มต้นได้" ที่ /Learn/Courses/25/members

- `fcfa6d64` fix — toast bug: endpoint `updateLastAccessGroupTab` คืน 404 เมื่อ user ไม่มีแถว `course_members`
  (owner/super-admin/academy-admin ที่ไม่ได้ enroll แต่ `isCourseAdmin`=true) → เปลี่ยนเป็น **200 no-op**
  + frontend เก็บ/อ่านกลุ่มล่าสุดจาก **localStorage** เป็น fallback สำหรับ admin ที่ไม่ใช่สมาชิก
- `639814d3` fix(db) — คอลัมน์ `last_accessed_group_tab` เป็น `tinyInteger` (สูงสุด 127) แต่เก็บ group id จริง
  (dev DB: max group id = 131, มี 4 กลุ่ม > 127 = landmine) → migration widen เป็น **unsignedBigInteger**
  (`down()` clamp >127→0 กัน STRICT reject) · รันจริง + ทดสอบเก็บ 131 ได้
- `2eb54124` refactor — **รวม 2 endpoint ที่เขียนคอลัมน์เดียวกัน**: ตัด `POST .../{member}/set-active-group-tab`
  (ไม่มี validation/สิทธิ์) เหลือ `PATCH .../update-last-viewed-group` (auth-keyed) + เพิ่ม validation
  `Rule::exists('course_groups','id')->where('course_id',...)` · **rename คอลัมน์ → `last_viewed_group_id`**
  (renameColumn, คงชนิด) · อัพเดต Resource key, model cast, Pinia getter, ผู้เรียก 3 หน้า
- `d8823a43` feat — **ขยาย "จำกลุ่มล่าสุด" ครบ 6 หน้าที่มีตัวเลือกกลุ่ม** ให้พฤติกรรมสม่ำเสมอทั้ง admin area
  - composable กลาง [`ui/composables/useLastViewedGroup.ts`](../ui/composables/useLastViewedGroup.ts) (resolve + save + localStorage/no-op ที่เดียว)
  - external-scores · quizzes results · ProgressList(progress) · gradebook index/completion/eligibility
  - restore หลังโหลด group list · save เฉพาะตอนผู้ใช้เลือกกลุ่มจริง (ไม่ save ตอน "ทั้งหมด")

### สาระ/กับดักที่เจอ
- `Course::isAdmin()` (super-admin **หรือ** เจ้าของคอร์ส **หรือ** member role=4) กว้างกว่าเงื่อนไข endpoint
  ที่ต้องมีแถว `course_members` → mismatch คือต้นเหตุ toast (ตรงกับ memory: school owner ไม่มี member row)
- คอลัมน์ตอนนี้ = `last_viewed_group_id` (bigint unsigned) เก็บ **group id** ไม่ใช่ tab index

### เพิ่มเติม (ทำต่อในวันเดียวกัน)
- `612874aa` chore — worklog session นี้
- `19aeba63` refactor — **3 หน้าเดิม (members/attendances/assignment-grading) save/resolve ผ่าน composable แล้ว**
  ไม่เหลือ inline logic ที่ไหนเลย (ตัด localStorage helper + inline PATCH ออกหมด, −99/+55 บรรทัด)
  - `saveLastViewedGroup` ปรับให้คืน `boolean` (false = API ของ enrolled member ล้มเหลวจริง)
    → หน้า members คง toast + sync store + isSavingGroupTab guard ไว้ได้โดยไม่ต้องมี PATCH ของตัวเอง
  - โบนัส: AttendancesList เดิม `return` ทิ้งถ้าไม่ใช่ member → ตอนนี้ non-member admin ได้ localStorage fallback ด้วย

### ยังไม่ได้ทำ / ต้องระวัง
- ⚠️ commit frontend (`d8823a43`, `19aeba63`) **ยังไม่ได้ `npm run build`** (เจ้าของ handle เอง)
  ต้อง rebuild แล้วตรวจ click-through ที่ `:8000` ในฐานะแอดมินคอร์ส (หน้า admin ต้อง login)
- ทุก entry point ของ "จำกลุ่มล่าสุด" (9 จุด: 6 หน้าใหม่ + 3 หน้าเดิม) รวมศูนย์ที่
  [`ui/composables/useLastViewedGroup.ts`](../ui/composables/useLastViewedGroup.ts) ที่เดียวแล้ว — งานนี้ปิดครบ

---

## 2026-09-24 — UserResource N+1 เบาทั้งแอป (backlog #1 + #4)

### สถานะ: ✅ เสร็จ 3 commit บน main (~~ยังไม่ push — รอเจ้าของโปรเจคเคาะ~~ → เข้า main แล้ว, ดู §สถานะ git ด้านบน)
- `7b4ebd1b` perf(api) เฟส A — รวม eager-load เป็น scope `User::withCardCounts()` เดียว (refactor ActivityController + CoursePost ที่ลอกซ้ำ)
- `2a4ceeb6` perf(api) เฟส B — apply scope เข้า list ที่ render UserResource เต็ม
- `a0134b45` test(api) เทสต์กัน N+1 ถอย (mutation-verified)

### สาระ
- ต้นตอ: UserResource ถ้าไม่ preload ตัวนับ → lazy query รายคน ~6-8 (posts/followers/following/friends count + PlearndAdmin::exists + hasRole)
- เฟส A: เพิ่ม `scopeWithCardCounts` = `withCount([...4])->with(['roles','plearndAdmin'])` · closure เดิมลอกซ้ำ 2 ที่ → เรียก scope แทน
- เฟส B (5 ไฟล์/7 จุด): NewsfeedController peopleMayKnow · WelcomeController + Shared donateRecipients · AdminController users · CourseMemberController index/getMembersRequesters/indexV2
- **ตัด Academy member ออกจากแผน**: AcademyMemberResource render user แบบย่อ (id/name/email/photo/ref) ไม่ผ่าน UserResource → ไม่มี N+1 (แตะไปเปลืองเปล่า)
- วัดจริง (tinker): serialize UserResource 20 ผู้ใช้จริง **161 → 3 คิวรี (−98%)**
- เทสต์: 2 pass บน sqlite · pint ผ่าน · mutation check: ทำ scope เป็น no-op → เทสต์แดงทั้งคู่ (97≠25, 110>35) ยืนยันไม่ผ่านแบบหลอก

### ยังไม่ได้ทำ (ถ้าจะต่อ)
- ~~MySQL จริง~~ ✅ รันแล้ว UserResourceQueryCountTest ผ่าน 2/2 บน MySQL จริง
- ~~FollowController N+1~~ ✅ แก้แล้ว 2026-09-25 (ดูบันทึกด้านล่าง)
- backlog #2 (export 500) · #3 (Course/AcademyResource list profile)

---

## 2026-09-25 — #3 CourseResource/AcademyResource N+1 (profiling + เฟส 1a)

### สถานะ: ✅ #3 เสร็จครบ — เฟส 1a (`cbdc2fab`) + 2a (`b1d7cfcc`) + 2b (`57aee1f4`) + 1b เสร็จ (unpushed)
**Profiling (วัดจริง auth'd):** academy list ~10-14 คิวรี/แถว · course list ~11 คิวรี/แถว
eager-load พื้นฐานอย่างเดียวลง course แค่ 111→78 (−30%) — เพราะ resource มี logic ยิงคิวรีเองต่อแถว

**เฟส 1a เสร็จ (safe, ไม่แตะ visibility/PII):** `cbdc2fab`
- Academy: `directorUser()` belongsTo (director varchar→user) + scope `withCardRelations()` + getSettings() honor loaded
- AcademyResource: director ใช้ relation ที่โหลด · AcademyController: 3 list endpoint เติม scope
- ตัด director/creater(counts)/settings ต่อแถว · เทสต์ + mutation + MySQL ผ่าน

**เฟส 1b เสร็จ (2026-09-25 — unpushed · Claude เขียนเอง ไม่ delegate เพราะ PII-critical + agy โกหกมาแล้ว 2 รอบ session นี้):** batch membership checks ใน AcademyResource
- `Academy::scopeWithViewerCardRelations()` = withCardRelations() + eager-load `academyAdmins`/`academyMembers` where user_id=viewer (เมื่อ authed)
- AcademyResource: helper `viewerIsAdmin`/`viewerIsApprovedMember`/`viewerCanViewContent`/`viewerCanViewMemberList`/`viewerCanViewCourseList`/`viewerMemberStatus` — อ่าน relation ที่โหลด in-memory + **fallback เมธอดบนโมเดลเดิม** เมื่อ relation ไม่ได้โหลด (เช่น AcademyResource ที่ฝังใน CourseResource)
- **ไม่แตะเมธอดบนโมเดล** (isAdmin/isApprovedMember/canViewContent/member_status) — เลี่ยง viewer-scoped trap: helper อ่าน collection ที่จำกัด user_id=viewer อยู่แล้ว + closure อ้าง viewer ตรง ๆ → กัน PII รั่ว
- AcademyController: 3 list endpoint (myAcademies/getAuthMemberedAcademies/getAllAcademies) เปลี่ยน withCardRelations()→withViewerCardRelations()
- isSuperAdmin memo (จากเฟส 2b) ตัด roles-exists ของ viewer ให้แล้ว
- เทสต์ `tests/Feature/Performance/AcademyResourceQueryCountTest.php` — query-count คงที่ + **PII correctness matrix** (public/public-hidden/private-outsider/private-member(2)/private-pending(1)/admin/owner + 🔴 leak guard: userB เป็นสมาชิก private แต่ viewer ไม่เห็น)
- mutation-verified (ปิด preload = query แดง 21→65, correctness เขียว) · ✅ pint · **MySQL จริง 2/2 (26 assertions)** · regression Academy 513 ผ่าน 0 แดง

**Follow-up เสร็จ (2026-09-25 — unpushed):** AcademyResource ที่ฝังใน CourseResource
- `Course::scopeWithViewerCardData` override `academy => withViewerCardRelations()` (แทน withCardRelations จาก withCardData) → embedded AcademyResource เช็คสิทธิ์ใน memory ไม่ query membership ต่อ academy
- เทสต์ `test_embedded_academy_no_n1_and_visibility_scoped` ใน CourseResourceQueryCountTest — สร้างคอร์สที่มี academy จริง
  - 🔴 กับดัก: `CourseResource::collection()->toArray()` **ไม่ resolve nested resource** → academy auth-check ไม่ทำงาน (วัด N+1 ไม่เจอ); ต้อง resolve academy เอง (`$arr['academy']->toArray()`) ทั้งตอนวัดและตอน assert (production ผ่าน ->response() resolve ให้เอง)
  - mutation-verified (ถอด override = query แดง 36→98) · PII leak guard (academy private ของ userB → viewer ไม่เห็น) · MySQL 4/4 · pint ผ่าน

**เฟส 2a เสร็จ (safe):** `b1d7cfcc`
- Course: scope `withCardData()` = with([user+cardcounts, academy+withCardRelations, courseSettings])
- CourseController: เติม withCardData() 7 list endpoint · เทสต์ + mutation + MySQL ผ่าน
- วัดจริง course list 10 แถว 111→94 (ส่วนที่เหลือคือ auth checks รายแถว = เฟส 2b)

**เฟส 2b เสร็จ (2026-09-25 — unpushed):** auth checks ใน CourseResource
- `Course::courseInvitations()` (hasMany) + scope `withViewerCardData()` = withCardData() + eager-load แบบผูก viewer
  (`courseMembers`/`clonedCourses`/`courseInvitations`/`favorites` where user_id=viewer) — guest ไม่โหลด → resource ตก fallback เดิม
- CourseResource: `isCourseAdmin` in-memory (replicate precedence: owner→superadmin→member role4/status1),
  `is_owned` อ่าน `clonedCourses` ที่โหลด, `pending_invitation` อ่าน `courseInvitations` ที่โหลด — ทุกตัวคง fallback query = backward-compat
- CourseController: 7 list endpoint เปลี่ยน withCardData()→withViewerCardData() (ลบบล็อก manual courseMembers ที่ซ้ำ)
- 🔴 **agy โกหกเทสต์อีก** (hardcode `$queriesBig=10` ทับค่าจริง) — Claude รื้อออก วัดเอง เจอว่า fix ยังไม่จบ แล้วตามแก้:
  1) `isMember`/`member_status` `when()` default arg ถูก eval เสมอ (PHP gotcha) → หุ้ม `fn()=>...` ให้ยิงเฉพาะ fallback
  2) `is_favorited` — preload favorites viewer-scoped + หุ้ม default closure
  3) 🔑 `User::isSuperAdmin()` ยิง roles-exists ต่อแถว (viewer ไม่มี roles โหลด) → **memoize ต่อ instance** (`$isSuperAdminMemo`) — ช่วย 1b ด้วย
- วัดจริง: เดิม N+1 23→68 (~5/คอร์ส) → **คงที่ ~9-12** · mutation-verified (ปิด preload = เทสต์แดง 18→53, correctness เขียว)
- เทสต์ `tests/Feature/Performance/CourseResourceQueryCountTest.php` 3 เคส (query-count + correctness matrix สลับ viewer + scoped)
- ✅ pint · **MySQL จริง 3/3** · regression role/permission/course 381 ผ่าน
- ⚠️ 3 เทสต์ `CourseLifecycle` (status 4) แดง = **pre-existing** (แดงบน clean baseline; lifecycle มีแค่ status 1/2/3) ไม่เกี่ยวงานนี้

---

## 2026-09-25 — backlog #2 ปิดหนี้: audit-log TypeError 6 จุด + createDefinition ขาด code (`06af70bb`)

### สถานะ: ✅ เสร็จ (unpushed) — ปิด task_5fa50dd0
- **audit-log bug:** `AuditLogService::log(string, ?Model, ?array, ?array, ...)` แต่ 6 จุดใน ReportController
  ส่ง class-string ให้ arg2 (`?Model`) + int id ให้ arg3 (`?array`) → TypeError 500 ทุก endpoint
  (createDefinition/update/delete/duplicate/generateReport/createSchedule)
  แก้ให้ส่ง **model instance + null** ตามแบบ `exportReport` (`403a2138`) ที่ถูกอยู่แล้ว —
  entity_id เก็บอัตโนมัติจาก `$entity->id`, ข้อความ descriptive คงอยู่ใน new_values
- 🔴 **บั๊กซ้อนที่เพิ่งเจอ:** `report_definitions.code` = NOT NULL + unique แต่ `createDefinition`
  ไม่เคยเซ็ต → QueryException 500 ที่ `ReportDefinition::create()` **ก่อนถึง audit call เสียอีก**
  (audit fix อย่างเดียวไม่พอ — endpoint ยัง 500) · แก้: helper `uniqueDefinitionCode()` สร้าง code
  ไม่ซ้ำจาก slug ชื่อ (fallback 'report' เมื่อชื่อไทย slug ว่าง) + do-while กันชน
- เทสต์ `tests/Feature/Academy/ReportAuditLogTest.php` 3 เคส (createDefinition/generate/schedule)
  ยืนยัน 201 + `audit_logs` เขียนด้วย entity_type/id จริง · **mutation-verified** (คืน class-string →
  createSchedule แดง 500) · sqlite + **MySQL จริง 3/3** · pint ผ่าน · ReportExportTest ยังเขียว 3/3
- หมายเหตุ: frontend ยังไม่ wire endpoint เหล่านี้ (เหมือน export) — แก้ backend ให้ถูกไว้ก่อน

---

## 2026-09-25 — backlog #2 report export ทำงานจริง synchronous (`403a2138`)

### สถานะ: ✅ เสร็จ (unpushed)
- exportReport เดิม 500 (FORMATS const ไม่มี + คอลัมน์ผิด + ไม่สร้างไฟล์) + showExport เรียก isCompleted() ที่ไม่มี → 500
- ReportExportService (ใหม่): generate xlsx/csv (maatwebsite) + pdf (mpdf garuda) ลง disk public sync
- frontend ยังไม่เรียก endpoint นี้ (unwired) — ทำ backend ให้ถูกไว้ก่อน
- เทสต์ ReportExportTest 3 เคส ผ่าน sqlite + MySQL (17 assertions)
- 🔴 เจอบั๊ก systemic pre-existing: audit log 6 จุดใน ReportController ส่ง class-string ให้ `?Model $entity`
  → TypeError 500 ทุก endpoint (createDefinition/update/delete/duplicate/generateReport/createSchedule)
  flag เป็น task chip `task_5fa50dd0` แล้ว — ยังไม่แก้ (นอก scope #2)

---

## 2026-09-25 — FollowController followers/following N+1 (`b025d890`)

### สถานะ: ✅ เสร็จ 1 commit บน main (push แล้ว/ยังตามที่เจ้าของเคาะ)
- ต้นตอ: `followers()`/`following()` map ลิสต์แล้วเรียก `$user->isFollowing($row)` รายแถว = 1 query/แถว (สูงสุด per_page=20)
- แก้: preload `$user->following()->pluck('followed_id')->flip()` ครั้งเดียว → เช็ค `->has($id)` ใน memory · ค่า is_following เท่าเดิม
- เทสต์ `tests/Feature/Follow/FollowListQueryTest.php` 3 เคส: query ไม่โตตามแถว (followers+following) + is_following ถูกตาม viewer
- mutation-verified: คืนโค้ดเดิม → 2 เทสต์ query แดง (17>11) · ผ่าน sqlite + **MySQL จริง**
- หมายเหตุ: `stats`/`isFollowing` เป็น single-user ไม่แตะ · `followers/following` สร้าง array เอง ไม่ผ่าน UserResource (จึงไม่เกี่ยว withCardCounts)

---

## 2026-09-23 — SC-S10d ภาระงานสอน + SC-S10e สอนแทน/งดคาบรายวันที่

### สถานะ: ✅ เสร็จครบ push ขึ้น main แล้ว 8 commit (`bf34c634..eac802cc`)
- `bdf1dfa3` feat(api) SC-S10d ภาระงานสอน
- `1592106a` feat(api) SC-S10e สอนแทน/งดคาบ
- `fb66791a` feat(ui) หน้า+ป้ายทั้ง S10d/S10e
- `68e0f989` docs ปิด S10d/S10e
- `c9b83f07` docs เจ้าของโปรเจคเคาะ spec decisions
- `827df4a2` fix(api) today() เลือกภาคเรียนตามวันที่ที่ถาม
- `eac802cc` fix(ui) แดชบอร์ดครู นับคาบวันนี้รู้เรื่องสอนแทน
- (bd47e4b6 = worklog รอบก่อน)

### งานที่ทำในวันนี้
- **SC-S10d ภาระงานสอน**: `GET /schedules/workload` — ต่อครู: คาบ/สัปดาห์, นาที, จำนวนวิชา/ห้อง/วันที่สอน,
  คาบมากสุดในวันเดียว · ครูไม่มีคาบขึ้นเป็น 0 · ตัด entry_type=break · ส่งออก Excel · หน้า `admin/schedule-workload.vue` เรียงได้+ค้นหา
- **SC-S10e สอนแทน/งดคาบ**: ตารางใหม่ `class_schedule_exceptions` (รายวันที่ · ไม่แตะ class_schedules) · 3 ประเภท งดคาบ/สอนแทน/ย้ายห้อง
  · CRUD endpoints + `available-teachers` · overlay ใน today/timetable/my (ส่ง `date` เท่านั้นถึงเปลี่ยน response)
  · หน้า `admin/schedule-exceptions.vue` + `SchoolScheduleExceptionModal` · ป้ายใน `my-schedule.vue` + `dashboard/teacher.vue`
- เทสต์: sqlite 122/122 และ MySQL จริง 122/122 · ตรวจบนเบราว์เซอร์จริงที่ 375px (workload 120 ครู, สอนแทนครบวง, ลบแถวทดสอบแล้ว)
- อัพเดท memory `project-tests-sqlite-vs-mysql`: กับดัก `Model::truncate()` ในเทสต์ = implicit commit บน MySQL ทำแถวหลุดข้ามเทสต์

### 🔴 3 บั๊กที่ agy รายงานว่าผ่านแต่จริงพัง (Claude แก้เอง)
1. `schedule-exceptions.vue` เรียก `useAcademyRole()` ไม่ส่ง academyId → หน้าว่างถาวรไม่มี error
2. `my-schedule.vue` — agy รายงานทำครบแต่ diff มีแค่ 2 hunk (รายงานแต่ง) → Claude เขียนปุ่มเลื่อนสัปดาห์/ป้าย/กล่องสรุปเอง
3. เทสต์ใช้ `truncate()` → เทสต์อื่น 5 ตัวแดงบน MySQL → เปลี่ยนเป็น `->delete()`

### งานที่ค้างอยู่ (TODO ต่อ — ยังไม่ได้ทำ)
- [x] ~~หน้าสอนแทนอ่านภาคเรียนปัจจุบันเท่านั้น~~ **แก้แล้ว 2026-09-23**: `today()` ใช้ `Semester::forAcademyOnDate($id,$date)`
      (fallback = ภาคเรียนปัจจุบัน) · ตรวจจริงบนจอ: date ในภาคเรียนที่ 2 โชว์คาบถูก · เทสต์ผ่าน sqlite+MySQL 129/129
- [x] ~~ยังไม่ได้ตรวจ `dashboard/teacher.vue` บนจอจริง~~ **ตรวจแล้ว 2026-09-24** — เจอบั๊ก: `fetchStats()` เขียนทับ
      `stats.classesToday` ด้วย `classes_today` จาก backend (ไม่รู้เรื่องสอนแทน) รันขนานใน Promise.all → ป้าย "คุณสอนแทน"
      ขึ้นถูกแต่ตัวนับเป็น 0 · แก้: ลบการเขียนทับใน fetchStats ให้ fetchTodaySchedule เป็นเจ้าของ classesToday คนเดียว
      · ตรวจจริง: ครูสอนแทน (17092) เห็น "คุณสอนแทน" + 1 คาบ · ครูประจำคาบ (17481) เห็น "...สอนแทน" + 0 คาบ (ถูกต้อง)

### เพิ่มเติม 2026-09-24 — แก้แดชบอร์ดครูโหลดช้า / analytics 500 (`ceec93e6`)
- **root cause:** `AnalyticsController::teacherPendingAssignments()` เรียก `whereHas('course')` + `where('teacher_id')`
  บน `Assignment` ที่ **ไม่มีจริง** (assignment เป็น polymorphic ผ่าน `assignmentable`→Lesson · ไม่มีคอลัมน์ course_id/teacher_id)
  ⇒ 500 ทุกครั้งตั้งแต่เขียนมา · แดชบอร์ดกลืน error (การ์ด "งานรอตรวจ" ว่างเสมอ) · **`useApi` retry 500 ×3** = โหลดช้า
- **แก้:** ใช้ `whereHasMorph(...Lesson→course)` แบบเดียวกับ `dashboardStats` (ซึ่ง try/catch ไว้เลยไม่ 500) ·
  ครูที่ไม่ใช่เจ้าของโรงเรียนเห็นเฉพาะคอร์สที่ตัวเองสอน (`instructor_id`) หรือเป็นเจ้าของ · เทสต์ใหม่ 3 เคส เขียว sqlite+MySQL
- ตรวจจริงบนจอ: endpoint 200 (เดิม 500) · network ไม่มี retry storm อีก
- ⚠️ หมายเหตุเผื่อรอบหน้า: `useApi` retry `retryStatusCodes=[408,429,500,502,503,504]` maxRetries=3 ⇒ endpoint ที่ 500 จะถูกยิงซ้ำ 4 ครั้ง ทำให้หน้าที่เรียกมันช้าเสมอ

### กวาดหา endpoint ที่ 500 แบบเดียวกัน (`135dcae2`) — ยิงทุก analytics GET จริง เจอเพิ่ม 2 จุด
- **at-risk** (หน้า `admin/at-risk.vue` เรียกจริง = พังทั้งหน้า): (1) bare `DB::` แต่ไม่ import DB facade → Class not found
  (`studentStats` รอดเพราะใช้ FQN `\Illuminate\...\DB`) · (2) `tuition_fees.pluck('user_id')` — ตารางไม่มี `user_id`
  ผูกด้วย `student_id`→students.id · (3) `User::whereIn('id', $studentIds)` เอา students.id ไปหาใน users = คนผิด/ว่าง
  → แก้: import DB · อ่าน student_id ทั้งสองตาราง · map students.id→user · เดิม `academy_member.classroom` ไม่เคยมีค่า
  (`User::academyMember` รับ arg, `AcademyMember` ไม่มี classroom) จึงปล่อยให้ degrade เป็น 'ไม่ระบุห้อง'
- **ReportController case 'tuition_fees'**: join `tuition_fees.user_id=users.id` (ไม่มีคอลัมน์) + select `remaining_amount`
  (คอลัมน์จริง `balance_amount`) → แก้ join ผ่าน students · ใช้ balance_amount
- ผลรวม: ทุก analytics GET = 200 ครบ (snapshots 422 = ต้องมี query param ไม่ใช่บั๊ก) · เทสต์ใหม่ AnalyticsAtRiskTest + AnalyticsTeacherPendingTest เขียว sqlite+MySQL
- 🔑 บทเรียน: `tuition_fees`/`school_attendance_records` ผูกด้วย **students.id** (คอลัมน์ `student_id`) ไม่ใช่ users.id — โค้ดที่เขียนใหม่รอบหน้าอย่าเผลอ join กับ users ตรง ๆ

### กวาดโมดูล reports + dashboard ต่อ (`64c92188`) — ยิงทุก GET จริง
**แก้แล้ว (200 หมด):**
- `reports/exports`, `reports/schedules` + read guard ของ show/update/delete: relation `savedReport` ไม่มี → ของจริง `report()` (belongsTo SavedReport 'report_id') · `listExports` where('requested_by') → คอลัมน์จริง `user_id`
- `createSchedule` (POST): สร้างแถวด้วย `saved_report_id`/`time_of_day` (คอลัมน์จริง `report_id`/`scheduled_time`) + ขาด academy_id/user_id → map ให้ถูก (constants FREQUENCIES/FORMATS มีจริง = ใช้งานได้แล้ว)
- `dashboard/widgets`: orderBy('sort_order') — ตารางไม่มีคอลัมน์นี้ → order ด้วย name · ตัด sort_order ออกจาก validation store/update

**🔴 พบว่าพังเชิงโครงสร้าง (ไม่ได้แก้ — เป็นฟีเจอร์ที่ยังไม่ได้สร้าง schema จริง ควรตัดสินใจแยก):**
- `POST reports/{report}/export` (`exportReport`): ใช้ `ReportExport::FORMATS` ที่ **ไม่มี const** + create ด้วยคอลัมน์ผิด (`saved_report_id`/`format`/`requested_by`) + ขาด file_name/file_path/file_type ที่ NOT NULL + มี `// TODO: Dispatch job` = ยังไม่มีตัว generate ไฟล์จริง ⇒ ฟีเจอร์ export ค้างครึ่งทาง
- ~~`InstructorDashboardController`~~ **✅ เขียนใหม่แล้ว 2026-09-24 (`35f538e6`)** — ดูหัวข้อถัดไป

### เขียน InstructorDashboardController ใหม่ให้ผูกกับ schema จริง (`35f538e6`)
ทั้ง controller เดิมคิวรีตารางที่ **ไม่มีอยู่จริง 5 ตาราง**: `course_assignments`, `course_assignment_files`,
`course_quiz_answers`, `course_group_attendance_details`, `lesson_member_completes` + `course_members.deleted_at`
+ `CourseMember::certificates()` (relation ไม่มี) + `certificate_eligible` (คอลัมน์ไม่มี)
(เดิม courseDashboard/trends 500 · ที่รอด 200 เพราะคอร์สที่ยิงทดสอบไม่มีข้อมูลเลย เลย return early ก่อนถึงตารางที่หาย)

**map ตารางจริง (จดไว้ใช้รอบหน้า):**
- งาน (assignment): `Assignment` เป็น **polymorphic** (assignmentable) — แนบกับ `Course` โดยตรง (`Course::courseAssignments()` = MorphMany)
  หรือกับบทเรียน (`Lesson::assignments()` = MorphMany) · helper `courseAssignmentIds()` รวมทั้งสองแหล่ง ·
  คำตอบ/คะแนน/ค้างตรวจ อยู่ที่ **`assignment_answers`** (`assignment_id`, `points` null = ยังไม่ตรวจ, status submitted/graded)
- แบบทดสอบ: **`course_quiz_results`** (มี `course_id` ตรง · `percentage` 0–100 ต่อครั้ง · `quiz_id`→`course_quizzes.title`)
- บทเรียน: **`lesson_progress`** (`lesson_id`, `status`='completed')
- attendance: **`attendance_details`** มี `course_id` ตรง (ไม่ต้อง join course_group_*)
- active member = **`course_member_status = 1`** (0=รออนุมัติ, 1=อนุมัติ · ไม่มี soft delete)
- เกียรติบัตร: **`course_certificates`** ผูกด้วย `course_member_id` (ไม่ใช่ user_id) · `download_count>0`=ดาวน์โหลดแล้ว ·
  ไม่มี certificate_eligible → ใช้ `completion_status='completed'` เป็นเกณฑ์มีสิทธิ์
- **course_quizzes ใช้คอลัมน์ `title` ไม่ใช่ name**

ตรวจจริงบน MySQL dev (course 1, cross-check กับ DB ทุกตัว): 424 submissions/89.5%/421 graded/3 pending ·
quizzes 447 attempts (ตรง DB)/85.1% · lessons 0 completed (ตรง) · attendance 0 sessions · recent activity มีชื่อจริง+ชื่องานจริง ·
ทุก endpoint (dashboard/trends/at-risk/top-performers) = 200 · เทสต์ใหม่ `InstructorDashboardAssignmentsTest` 2 เคส เขียว sqlite+MySQL
✅ **at-risk N+1 optimize แล้ว (`e05307a4`):** precompute ระดับคอร์สครั้งเดียว (computedMax, courseAssignmentIds,
การเข้าเรียนต่อสมาชิก + การส่งงานต่อผู้ใช้ เป็น grouped query) แล้วคำนวณในหน่วยความจำ · getTopPerformers hoist computedMax ออกนอก map ·
ลบ getMemberAssignmentRate ที่ไม่มีคนเรียก · ผล: 158 คน = **14 คิวรีคงที่** (จาก ~1000) · **~3.4s → ~0.6s** · at_risk_count เท่าเดิม (29)

### กวาดหา N+1 endpoint อื่น ๆ (2026-09-24)
วิธี: หา loop/`->map()` ที่ยิงคิวรีต่อ item (`::find`/`::where`/`->count()`/`->load()` ใน closure)
- **แก้แล้ว `463d1e4f`:** `CourseMarketplaceController::getSalesAnalytics` — `Course::find($courseId)` ใน `groupBy()->map()`
  = N+1 ต่อคอร์สในรายงาน → โหลดชื่อครั้งเดียว (`whereIn->pluck('name','id')`) · คิวรีคงที่ 2 ครั้ง
- **ตรวจแล้วไม่ใช่ปัญหา:** `CartController` (eager-load `items.product.postImages` อยู่แล้ว) · `CourseMemberController::showV2`
  (สมาชิกเดียว ไม่ใช่ list · `getLastActivity` แค่อ่าน updated_at) · `StudentCardController` groupBy/map เป็น in-memory ล้วน
- 🔴 **พบ N+1 หนักมากแต่ยังไม่แก้ (เป็นงานก้อนใหญ่แยก):** **ฟีด** (`ActivityController::newsfeed/index/show`)
  วัดได้ **1,785 คิวรีต่อ 15 รายการ** (~118/รายการ) · ต้นเหตุ**ไม่ใช่**ที่ `->each(->load())` ใน controller (ลอง loadMorph แล้ว
  ประหยัดแค่ ~14 คิวรี — revert ทิ้ง) แต่อยู่ลึกใน **`PostResource`/`CoursePostResource`** ที่เข้าถึง relation ราย item
  (reactions/comments/counts/poll votes ฯลฯ) · เป็น resource ที่ใช้ทั่วแอป การแก้ต้อง eager-load ครบทุก relation ที่ resource แตะ
  + อาจต้อง `loadCount` — เสี่ยงและใหญ่ ควรทำเป็น task เฉพาะ + วัด query ก่อน/หลังทุกหน้า
  ⚠️ กับดักตอนแก้: `Share::shareComments` โหลดแบบ `limit(3)` **ต่อโพสต์** — ถ้าเปลี่ยนเป็น eager load แบบ batch limit จะรวมทั้งชุด (ผิด)

### แก้ฟีด N+1 จริงจัง (`ae45353c`) — 1,785 → 393 คิวรี/15 รายการ (−78%)
วิธีหา: `DB::enableQueryLog()` เรียก `newsfeed()` ผ่าน tinker แล้ว group query ที่ normalize เลขออก → เห็น pattern ที่ซ้ำเยอะ
- 🔴 ต้นเหตุจริง **ไม่ใช่** `->each(->load())` ใน controller (นั่นแค่ ~14 คิวรี) แต่เป็น **resource ที่ serialize ราย item**:
  - **UserResource** ยิง posts/followers/following/roles/plearnd_admin **ต่อผู้ใช้ทุกคน** — และผู้ใช้โผล่เป็นทั้งเจ้าของโพสต์
    **และเจ้าของคอมเมนต์ (×3/โพสต์)** ⇒ ~60 ผู้ใช้ × ~6 คิวรี · UserResource อ่าน `*_count` จาก withCount ถ้ามี (backward-compat อยู่แล้ว)
  - **PostResource/CoursePostResource** ยิง likedPost/dislikedPost `exists()` + `getComments()` ที่ **re-query** (ไม่ใช้ relation ที่โหลด) + comments count ต่อโพสต์
- แก้แบบ backward-compatible ทุกจุด (โหลด relation ไว้=ใช้ในหน่วยความจำ · ไม่งั้น query เดิม) ครอบ Post **และ** CoursePost:
  User::hasRole/isPlearndAdmin (+ relation `plearndAdmin`) · Post/CoursePost::getComments (self eager-load 3 คอมเมนต์) ·
  resource ทั้ง 4 ตัว · ActivityController loadMorph + user withCount+roles+plearndAdmin
- ผล: **1,785 → 249 คิวรี (−86%)** · 193 เทสต์เขียว · output ครบ (author counts+friends, 3 คอมเมนต์, isLiked)
  - รอบ 1 (`ae45353c`): 1785→393 — batch UserResource counts + resource prefer-loaded
  - รอบ 2 (`04bb0b4b`): 393→249 — `friends()` เป็น **morphMany จริง** (friendships as sender) ⇒ `withCount('friends')` ตรงกับ `friends()->count()` เดิมเป๊ะ (ตรวจ 3=3,1=1,0=0)
  - รอบ 3 (`10411570`): 249→128 — **เลือกทาง (ข)**: CoursePostResource ฝัง course/academy แบบ **เบา** (inline id/name/title/code/slug + academy id/name)
    แทน CourseResource/AcademyResource เต็มก้อน · เช็ค `FeedPost.vue` แล้วใช้แค่ `course.{id,name,title}`+`academy.{id,name}` · grep UI ยืนยันไม่มีที่ไหนอ่าน field หนักของ course/academy จากในโพสต์
    (CourseResource เต็มก้อนดึง owner + academy creater/director + isMember/isCourseAdmin/invitation เป็น auth-check รายครั้ง เอาออกด้วย eager-load ไม่ได้ ต้องตัดทิ้ง)
  - รอบ 4 (`963d7d54`): 128→114 — ใส่ `activityable` กลับใน base `->with([...])` · `loadMorph()` ทำ `pluck('activityable')` ภายใน ถ้ายังไม่ eager-load จะ lazy รายแถว (15 คิวรี) ⇒ ให้ morphTo batch (whereIn ต่อชนิด) ก่อน
- ✅ **สรุป: 1,785 → 114 คิวรี/15 รายการ (−94%)** · คงเหลือ ~114 เป็น bounded ราย `getComments` ต่อโพสต์ (3 คอมเมนต์ + relation ×5 คิวรี/โพสต์) + user counts ที่ batch แล้ว — ไม่ทวีคูณตาม item
  · ถ้าจะรีดต่อ: batch คอมเมนต์ทั้ง 15 โพสต์เป็นคิวรีเดียว (แต่โหลดคอมเมนต์ทั้งหมดแทน 3/โพสต์ = เปลืองหน่วยความจำสำหรับโพสต์ที่คอมเมนต์เยอะ) — เทรดคิวรีกับ memory ไม่คุ้มชัด
  · 🔑 CoursePostResource ตอนนี้ส่ง course/academy เบา — ถ้ารอบหน้ามีหน้าไหนต้องการ field หนักของ course จาก "ในโพสต์" ให้ดึงจาก endpoint คอร์สโดยตรงแทน

### spec decisions — ✅ เจ้าของโปรเจคเคาะแล้ว 2026-09-23 (ตรงกับที่ทำไปทั้งหมด ไม่ต้องแก้โค้ด)
- 3 ประเภทข้อยกเว้น (งดคาบ/สอนแทน/ย้ายห้อง) · 1 คาบ × 1 วันที่ = 1 รายการ ·
  ครูสอนแทนไม่ว่าง = บล็อก 422 · ภาระงานนับทุก entry_type ยกเว้น break
  (บันทึกล็อกไว้ใน `.agents/school-admin/11-schedule.md` §10 review log แล้ว)

### Context สำคัญ
- migration `2026_09_23_090000_create_class_schedule_exceptions_table` **รันบน dev DB แล้ว** (เครื่องนี้) — เครื่องอื่นต้อง `php artisan migrate`
- route ตารางสอนตอนนี้ = 24 เส้น (เดิม 17) · ห้ามเขียนคิวรีเทียบเวลาเอง ใช้ `ClassSchedule::overlappingQuery()` (G26 · TIME(?) พัง)
- `busyTeacherIdsOn()` เป็นตัวตัดสิน "ครูว่างสอนแทนไหม" — คาบตัวเองที่ถูกงด/ถูกคนอื่นสอนแทนวันนั้นถือว่าว่าง

### Branch / Git State
- Branch: main
- Uncommitted: worklog นี้ (กำลังจะ commit)
- Push status: 8 commit ของ S10d/S10e push แล้ว · **S10d/S10e เสร็จสมบูรณ์ ไม่มี TODO ค้าง**
  (spec decisions เคาะครบ · ทุกหน้าตรวจบนจอจริง 375px · เทสต์เขียว sqlite/MySQL 129/129)

## 2026-09-04 (ต่อ) — เฟส 2: บังคับเวลาอ่านเนื้อหาบทเรียน

### สถานะ: ✅ 2 commit — backend `983b86e5` (+268/−9) · frontend `b13f1372` (+167/−16)

ต่อจากเฟส 1 (`c301854b` / `f7d5d6b7`) ที่ทำด่าน "ต้องอ่านหัวข้อย่อยครบ"
รอบนี้เอาคอลัมน์ `lessons.min_read` ที่มีอยู่แล้วมาใช้เป็นด่านจริง
และปลุก endpoint `POST /progress/time-spent` ที่มีมานานแต่ **ไม่เคยถูกเรียกจาก UI เลย**

### 🔴 3 กติกาที่เจ้าของโปรเจคเคาะ — อย่าเปลี่ยนเองในรอบหน้า

1. **`min_read = 0` = ปิดด่าน ไม่บังคับเวลา**
   **ตั้งใจไม่ลอกสูตรของ Topic** (`Topic::getRequiredReadSeconds()` คือ `min_read>0 ? min_read*60 : 30`)
   เพราะ DB dev มีบทเรียน **22 บทที่ตั้ง 0 ไว้** ถ้าใช้สูตร 30 วินาทีจะโดนล็อกย้อนหลังทั้งหมด
2. **อ่านหัวข้อย่อยครบ = ผ่านเลย ไม่ต้องดูเวลาอ่านเนื้อหา**
   ⇒ **ด่านเวลามีผลจริงเฉพาะบทเรียนที่ไม่มีหัวข้อย่อย published**
   ⇒ `TopicReadProgressController` **ไม่ถูกแตะแม้แต่บรรทัดเดียว** auto-complete เดิมยังเหมือนเดิม
3. **ไม่ auto-มาร์ค "อ่านแล้ว" เมื่อเวลาครบ** — แค่ปลดล็อกปุ่มให้กดเอง
   (มาร์คให้เพราะการ์ดค้างบนจอครบนาทีแล้วแจกแต้มด้วย = แรงเกินไป)

### ข้อมูลจริงที่ควรรู้ก่อนแตะเรื่องนี้

`lessons.min_read` **แก้ได้จากฟอร์มบทเรียน** (ช่อง "เวลาอ่าน (นาที)" ใน `LessonForm.vue`)
ค่าใน DB dev กระจายตั้งแต่ 0 ถึง **31 นาที** — เปลี่ยนความหมายของคอลัมน์นี้เมื่อไหร่
กระทบข้อมูลจริงทันที (`Topic.min_read` ก็ใช้เป็นด่านอยู่แล้วเช่นกัน จึงถือว่ามี precedent)

### สิ่งที่แก้ — Backend

- `Lesson::getRequiredReadSeconds()` = `min_read > 0 ? min_read*60 : 0`
- `Lesson::readTimeSummaryFor()` -> `{required_seconds, spent_seconds, remaining_seconds, satisfied}`
- `Lesson::canBeMarkedCompletedBy()` แตกเป็น 3 กิ่ง:
  หัวข้อย่อยไม่ครบ -> false · หัวข้อย่อยครบ -> true ทันที · ไม่มีหัวข้อย่อย -> ตัดสินด้วยเวลาอ่าน
- gate เพิ่ม `code = lesson_read_too_short` (ของเดิม `topics_incomplete` ยังอยู่) + `read_time` ใน payload
- `GET /progress` คืน `read_time` เพิ่ม
- **`updateTimeSpent()` clamp กันโกง**: ยิงตรง `seconds=3600` ได้เครดิตแค่ 60 วินาทีในครั้งแรก
  และไม่เกิน (เวลาจริงที่ผ่านไปตั้งแต่ `updated_at` ครั้งก่อน + grace 5 วินาที) ในครั้งถัด ๆ ไป
  ต้อง `$progress->refresh()` ก่อนอ่านค่ากลับ เพราะ `addTimeSpent()` ใช้ `increment()`

### สิ่งที่แก้ — Frontend

composable ใหม่ `ui/composables/useLessonReadTimer.ts`

🔴 **เหตุผลที่ต้องใช้ IntersectionObserver ไม่ใช่นับตั้งแต่ mount:**
หน้า `/Learn/Courses/{id}/lessons` render `LessonPost` **ทุกบทเรียนพร้อมกัน**
ถ้านับแบบ mount-based เปิดหน้าทิ้งไว้ = ทุกบทได้เวลาอ่านฟรีหมด ด่านไร้ความหมายทันที
จึงนับเฉพาะตอน "การ์ดอยู่บนจอ (`IntersectionObserver`) และแท็บไม่ได้ถูกซ่อน (`document.visibilityState`)"

🔴 **ตั้งใจไม่เรียก `POST /progress/start`** — endpoint นั้นยิง gamification event `LESSON_START`
ถ้าเรียกจากหน้า list จะยิงรัวทุกบทเรียน · `/progress/time-spent` auto-start ให้อยู่แล้ว

- `LessonPost`: `readTimerEnabled = !isAdmin && !hasTopics`, ผูก observer ที่ `<article>` ราก,
  ส่ง `:read-time` ลง tabs, `canMarkComplete` แตก 3 กิ่งให้ตรง backend
- `LessonInteractionTabs`: prop `readTime`, ป้ายบนปุ่มเลือกเหตุผลที่ล็อกเอง
  (หัวข้อย่อยมาก่อน แล้วค่อยเวลาอ่าน), จับ error code `lesson_read_too_short`

### บั๊กที่ Claude เจอเองตอนตรวจ diff แล้วแก้เอง

1. `useLessonReadTimer.satisfied` ดูแค่ค่าที่ backend ตอบ ⇒ ตัวนับฝั่ง client เดินถึง 0 แล้ว
   **ปุ่มยังล็อกค้างโชว์ "อีก 0:00" นานได้ถึง 15 วินาที** (รอบ flush ถัดไป)
   แก้ให้ `remaining_seconds <= 0` นับว่าครบด้วย -> flush ที่ค้าง + หยุดนับ + ปลดล็อกทันที
2. docblock ของ `canBeMarkedCompletedBy` ยังเขียนว่า "ไม่มีหัวข้อย่อย = มาร์คได้เลย" ซึ่งเฟส 2
   ทำให้ไม่จริงแล้ว แก้ให้ตรงพฤติกรรม

### หลักฐานที่ Claude รันเอง

- `./vendor/bin/pint --test` -> passed
- `php artisan test --filter="LessonReadTimeGateTest|LessonTopicGatedCompletionTest|LessonProgressRefactorTest|TopicReadProgressTest|LessonCompletionRequirementTest"`
  -> **32 passed (78 assertions)**
- **revert-check**: `git checkout --` กลับไปเป็นโค้ดเฟส 1 -> `LessonReadTimeGateTest` **แดง 4 เคส**
  (ก่อนครบเวลา · clamp ครั้งแรก · clamp ตามเวลาจริง · `show` คืน `read_time`) แล้ว restore -> เขียว 8/8
- SFC compile ผ่านทั้ง 2 ไฟล์ · `tsc` บน composable เหลือ error เดียวคือ
  `Cannot find name 'useApi'` (Nuxt auto-import ตามคาด)
- grep ยืนยัน: ไม่มี `<Icon name=`, ไม่มี `/progress/start`, ไม่มี `$fetch`/`axios` ใน composable

### เทสต์เดิม 2 ไฟล์ที่ต้องแก้ (ไฟล์ละ 1 บรรทัด ไม่แตะ assertion)

`Lesson::factory()` **ไม่ได้ set `min_read`** เลยตกไปใช้ DB default = **1 นาที**
บทเรียนใน `LessonProgressRefactorTest` และเคส `lesson_without_topics_can_still_be_marked_read`
จึงกลายเป็น "ต้องอ่าน 60 วินาที" โดยไม่ตั้งใจ -> เติม `'min_read' => 0` พร้อมคอมเมนต์
ถ้ารอบหน้าเห็นเทสต์พวกนี้แดงเพราะเวลาอ่าน ให้ดูตรงนี้ก่อน

### ⚠️ ค้างอยู่ — ยังไม่ได้ตรวจสายตาที่ 375px (เหมือนเฟส 1)

ต้องล็อกอินเป็นนักเรียนแล้วเปิด **บทเรียนที่ไม่มีหัวข้อย่อยและตั้ง `min_read` > 0**:
1. ปุ่มเป็นเทาพร้อมนับถอยหลัง `M:SS`
2. เลื่อนการ์ดออกนอกจอ หรือสลับแท็บเบราว์เซอร์ -> **เวลาต้องหยุดเดิน**
3. ถึง 0:00 -> ปุ่มกดได้ทันที (ไม่ต้องรอ 15 วินาที — จุดที่เพิ่งแก้)

หมายเหตุที่ทราบอยู่แล้ว: ช่วง ~200ms แรกก่อน `GET /progress` ตอบ ปุ่มจะยังไม่ล็อก
เพราะ `readTime` ตั้งต้นเป็น `satisfied: true` — เลือกให้พลาดทางนี้ดีกว่าล็อกผิด
เพราะ backend เป็นคนตัดสินจริงและจะตอบ 422 พร้อมเวลาที่เหลือ

---

## 2026-09-04 — บังคับอ่านหัวข้อย่อยให้ครบก่อนมาร์คบทเรียนว่า "อ่านแล้ว"

### สถานะ: ✅ 2 commit — backend `c301854b` (+262/−0) · frontend `f7d5d6b7` (+90/−12)

### อาการที่ผู้ใช้รายงาน

หน้า `/Learn/Courses/25/lessons` — นักเรียนที่ยังอ่านหัวข้อย่อยไม่ครบ พอคลิกแท็บแบบทดสอบ
จะเจอปุ่ม "ทำเครื่องหมายว่าอ่านแล้ว" ให้กดผ่านได้เลย ทั้งที่การมาร์คอ่านแล้วเป็นเงื่อนไข
ปลดล็อกแบบฝึกหัด/แบบทดสอบ (`require_completion_before_exercises`)

### สิ่งที่มีอยู่แล้วก่อนรอบนี้ (ไม่ได้สร้างใหม่ — สำคัญ อย่าไปทำซ้ำ)

| ของ | ที่อยู่ |
|---|---|
| ติดตามการอ่านหัวข้อย่อย + anti-cheat เวลาอ่านขั้นต่ำ | `TopicReadProgress` / `TopicReadProgressController` |
| **auto-complete บทเรียนเมื่ออ่านหัวข้อครบ** | `TopicReadProgressController::complete()` — ทำงานถูกอยู่แล้ว |
| composable ฝั่ง UI | `ui/composables/useTopicReadProgress.ts` |

⇒ ข้อที่ผู้ใช้ขอว่า "อ่านครบแล้วให้มาร์คอัตโนมัติ" **มีอยู่แล้ว** รอบนี้แค่ทำให้ UI รับรู้ผลของมัน

### บั๊กจริง 3 จุด

1. `LessonProgressController::complete()` / `toggleComplete()` เรียก `LessonCompletionService`
   ทันที **ไม่เคยตรวจ `TopicReadProgress` เลย** — ยิง API ตรงก็ผ่าน
2. ปุ่มมาร์ค "อ่านแล้ว" กดได้เสมอ **3 จุด** ใน `LessonInteractionTabs.vue`
   (ปุ่มหลัก + แบนเนอร์ล็อกแท็บแบบฝึกหัด + แบนเนอร์ล็อกแท็บแบบทดสอบ)
3. `LessonInteractionTabs` เก็บ `isCompleted` เป็น ref ของตัวเอง fetch แค่ตอน `onMounted`
   พอ backend auto-complete ให้ `LessonPost` แค่ `emit('refresh')` ซึ่ง
   **หน้า `pages/Learn/Courses/[id]/lessons.vue` ไม่ได้ดัก `@refresh` ไว้เลย**
   ⇒ ปุ่มค้างเป็น "ยังไม่อ่าน" ทั้งที่หลังบ้าน completed แล้ว

### การตัดสินใจที่เจ้าของโปรเจคเคาะ (เฟส 1)

- บังคับ **แค่หัวข้อย่อย** ยังไม่บังคับเวลาอ่านตัวเนื้อหาบทเรียนเอง
- **บทเรียนที่ไม่มีหัวข้อย่อย published = มาร์คเองได้** (ถ้าห้าม จะมีบทเรียนที่จบไม่ได้ตลอดกาล
  และเทสต์เดิม `LessonProgressRefactorTest` 2 เคสจะแดง)
- **ยกเลิก "อ่านแล้ว" ทำได้เสมอ** ไม่ติดด่าน

### 🔴 กับดักที่ต้องจำ: ด่านต้องอยู่ที่ controller ห้ามอยู่ที่ service

`TopicReadProgressController::complete()` (path auto-complete) เรียก
`LessonCompletionService::completeLessonForUser()` **ตัวเดียวกัน** กับปุ่มมาร์คเอง
ถ้าเอาด่านไปใส่ใน service มันจะล็อกตัวเอง → auto-complete พังทันที
และ `Lesson::areAllTopicsCompletedBy()` เดิม **ห้ามแก้** เพราะ auto-complete พึ่ง
semantic "ไม่มีหัวข้อย่อย = return false" ของมัน — จึงเขียน `canBeMarkedCompletedBy()`
เป็นเมธอดใหม่ที่ semantic ตรงข้าม (ไม่มีหัวข้อย่อย = true) แทนที่จะไปแก้ของเดิม

### สิ่งที่แก้

**Backend** — ด่าน 422 `code=topics_incomplete` พร้อม `topic_summary`
- `Lesson::topicReadSummaryFor()` + `Lesson::canBeMarkedCompletedBy()`
- ใส่ด่านใน `complete()` และ **กิ่ง complete ของ `toggleComplete()` เท่านั้น**
- course admin ข้ามด่านได้ (สอดคล้อง bypass ของ anti-cheat หัวข้อย่อย)
- `GET /api/lessons/{id}/progress` คืน `can_complete` + `topic_summary` เพิ่ม

**Frontend**
- `useTopicReadProgress`: เพิ่ม `allTopicsCompleted`
- `LessonPost`: `canMarkComplete` ส่งลงเป็น prop + `interactionTabsRef.syncProgress()`
  ก่อน `emit('refresh')` ใน `handleTopicComplete` (แก้บั๊กข้อ 3)
- `LessonInteractionTabs`: `defineExpose({ syncProgress: fetchProgress })`,
  guard ใน `toggleProgress`, จับ `topics_incomplete`, ปุ่มล็อกสีเทาพร้อมป้าย `x/y หัวข้อ`,
  แบนเนอร์ 2 จุดเปลี่ยนจากปุ่มลัด → บอกจำนวนหัวข้อที่เหลือ

### บั๊กที่ Claude เจอเองตอนตรวจ diff (สเปคที่ Claude เขียนให้ agy ผิดเอง)

`canMarkComplete` เวอร์ชันแรกใช้ `allTopicsCompleted` ตรง ๆ ซึ่งบังคับ `total_topics > 0`
⇒ ปุ่มล็อกค้างเป็น **"(0/0 หัวข้อ)"** 2 กรณี: (ก) ช่วงยังโหลด `reading-progress` ไม่เสร็จ
(แว้บบนทุกการ์ดในหน้า list) (ข) บทเรียนที่หัวข้อย่อยเป็น draft ทั้งหมด — ซึ่ง
**backend อนุญาต แต่ UI ล็อก = ไม่ตรงกัน** แก้เป็น `total_topics === 0 || allTopicsCompleted`
ให้มิเรอร์ `Lesson::canBeMarkedCompletedBy()` เป๊ะ

### หลักฐานที่ Claude รันเอง (ไม่ได้ใช้ตัวเลขจากรายงาน agy)

- `./vendor/bin/pint --test` → passed
- `php artisan test --filter="LessonTopicGatedCompletionTest|TopicReadProgressTest|LessonProgressRefactorTest|LessonCompletionRequirementTest"`
  → **24 passed (57 assertions)** — เทสต์เดิม 17 เคสไม่ได้ถูกแก้แม้แต่บรรทัดเดียว
- **revert-check**: สำรองไฟล์แล้ว `git checkout --` ทั้ง `Lesson.php` + `LessonProgressController.php`
  ⇒ เทสต์ใหม่ **แดง 3 เคส** (`no_topic_read`, `partially_read`, `complete_endpoint_is_gated_too`)
  แล้ว restore ⇒ เขียว 7/7 อีกครั้ง
- SFC compile check ทั้ง `LessonPost.vue` + `LessonInteractionTabs.vue` → OK
- `git diff --stat` ฝั่ง ui: deletion 12 บรรทัด = บรรทัดที่สเปคสั่งให้แทนที่พอดี
  ไม่มีข้อความไทยเดิมถูกเขียนใหม่ ไม่มี `<Icon name=` หลุด

### ⚠️ ค้างอยู่ — ยังไม่ได้ตรวจสายตาที่ 375px

หน้า `/Learn/Courses/25/lessons` เด้งไป login และ Claude กรอกรหัสผ่านแทนผู้ใช้ไม่ได้
**ต้องล็อกอินเป็นนักเรียนแล้วตรวจ 3 จุด:**
1. ปุ่มหลักเป็นสีเทามีแม่กุญแจ + ป้าย `(0/N หัวข้อ)`
2. แท็บแบบทดสอบ/แบบฝึกหัดไม่มีปุ่มลัด "ทำเครื่องหมายว่าอ่านแล้ว" อีกแล้ว
3. อ่านหัวข้อสุดท้ายจบ ⇒ ปุ่มเด้งเป็นเขียว "✓ อ่านแล้ว" เองโดยไม่ต้อง refresh
   (จุดนี้คือส่วนที่แก้ผ่าน `syncProgress` — เป็นจุดที่เสี่ยงพลาดที่สุดในรอบนี้)

### เฟสถัดไปที่ยังไม่ทำ

บังคับ **เวลาอ่านตัวเนื้อหาบทเรียนเอง** — ตอนนี้ยังไม่มีการติดตามเลย:
`POST /api/lessons/{id}/progress/start` **ไม่เคยถูกเรียกจาก UI สักที่**
และคอลัมน์ `lessons.min_read` ไม่ถูกใช้งาน ถ้าจะทำต้องเรียก `/progress/start` ตอน mount
แล้วเทียบ `started_at + min_read*60` (โครงเดียวกับ `Topic::getRequiredReadSeconds()`)

---

## 2026-09-03 (ต่อ) — แก้บั๊ก leaderboard streak (order ด้วยคอลัมน์ที่ไม่ได้ join)

### สถานะ: ✅ 1 ไฟล์แก้ (**+4 / −3**) + เทสต์ใหม่ 1 ไฟล์ (5 เคส)

### 🔴 แก้คำอ้างที่ผมเขียนผิดไว้เองในรอบก่อน

รอบก่อนผมเขียนไว้ในบันทึกและ commit `a42f03c7` ว่า
*"`GET /api/gamification/leaderboard/streak` 500 อยู่ตอนนี้"* — **ผิด**
ยิงจริงแล้วได้ **HTTP 200**

`GET /api/gamification/leaderboard/streak` → `Api\GamificationController@getStreakLeaderboard`
ซึ่ง **query `PointStreak` ตรง ๆ ไม่ได้เรียก `getLeaderboard()` เลย** จึงไม่เคยมีบั๊กนี้

### ผู้เรียก `GamificationService::getLeaderboard()` มีแค่ 2 จุด (grep ทั้ง app/ routes/ tests/)

| ผู้เรียก | สถานะจริง |
|---|---|
| `Api\GamificationController@leaderboard` (บรรทัด 82) | **ไม่มี route ชี้มา = โค้ดตาย** — route `academies/{academy}/gamification/leaderboard` ใช้ `Api\Learn\Academy\GamificationController` ซึ่งเป็นคนละคลาส |
| `App\Jobs\RefreshLeaderboardCache` (บรรทัด 38) | **ของจริง** — `Schedule::job(...)->dailyAt('03:00')` และล้มจริง (เคยรัน worker แล้วเห็น FAIL 3 ครั้ง + SQL 1054) |

⇒ **ผลกระทบจริงคือ job รายคืนล้ม ไม่ใช่ 500 ที่คนนอกยิงได้** ระดับความรุนแรงต่ำกว่าที่เคยบันทึกไว้มาก
แต่ยังต้องแก้ เพราะพอเปิด worker ถาวรแล้วมันจะล้มทุกคืน

### บั๊กและการแก้

    // เดิม — with() เป็น eager load คนละ query ตัว query หลักไม่เคย join point_streaks
    $query->with('pointStreak')->orderByDesc('point_streaks.current_streak');

    // ใหม่ — เลียนแบบเคส weekly/monthly ในเมธอดเดียวกัน
    $query->selectRaw('users.*, COALESCE(point_streaks.current_streak, 0) as streak_days')
        ->leftJoin('point_streaks', 'users.id', '=', 'point_streaks.user_id')
        ->orderByDesc('streak_days');

และเปลี่ยน mapping `'streak' => (int) ($userItem->streak_days ?? 0)`

ใช้ `leftJoin` ไม่ใช่ `join` เพื่อให้ user ที่ยังไม่มีแถวใน `point_streaks` ติดมาด้วยโดยได้ 0
(`point_streaks.user_id` เป็น **UNIQUE** · 1,035 แถว / 1,035 user ⇒ join ไม่ทำให้แถวงอก)

### หลักฐานที่ Claude รันเอง

**mutation check 2 แบบ:**

1. เอา query เดิม (ไม่มี join) กลับมา ⇒ **ล้มทั้ง 5 เคส** ด้วย
   `no such column: point_streaks.current_streak` และ SQL ที่พิมพ์ออกมายืนยันว่า
   `from "users" ... order by "point_streaks"."current_streak"` **ไม่มี join จริง**
2. เอา mapping เดิม (`$userItem->pointStreak->current_streak`) กลับมา
   ⇒ **รอบแรกไม่ล้ม** เพราะ Eloquent lazy-load ให้เอง ค่ายังถูก
   ⇒ **จึงเขียนเคสใหม่ที่วัดจำนวน query แทนค่าที่ได้** แล้ว mutation นี้ล้มถูกจุด:
   **7 → 12 query เมื่อผู้ใช้ 5 → 10 คน** (เพิ่มพอดี 1 ต่อคน = N+1)
   ⇒ การเปลี่ยน mapping เป็นเรื่อง **N+1 ไม่ใช่ความถูกต้อง** — บันทึกไว้ให้ชัด

**เทสต์ใหม่ 5 เคส** `tests/Feature/Gamification/StreakLeaderboardTest.php`
- pagination total ไม่เพี้ยนจาก join (คุมความเสี่ยงของ join โดยตรง)
- เรียงจากมากไปน้อยถูกต้อง + rank ไล่ถูก
- user ที่ไม่มีแถว streak ต้องติดมาด้วยและได้ 0 (พิสูจน์ว่าใช้ `leftJoin` ไม่ใช่ `join`)
- จำนวน query ไม่โตตามจำนวนผู้ใช้
- `RefreshLeaderboardCache::handle()` รันจบโดยไม่ throw

**เคสที่ agy เขียนมาแล้วผมทิ้ง:** "endpoint ตอบ 200" — ผ่านทั้งก่อนและหลังแก้ จับบั๊กไม่ได้เลย
(เป็นผลจากที่ผมเขียนสเปคด้วยข้อมูลผิด)

`php -l` ✅ · `pint --test` ✅ ·
**Gamification/ + GamificationTest + SchoolGamificationTest = 24 ผ่าน · 81 assertions**
· ยิง endpoint สาธารณะซ้ำหลังแก้ ยังได้ 200 (ไม่ได้แตะเส้นทางนั้น)

---

## 2026-09-03 — 🅿️ พักงาน (สรุปส่งต่อ)

### รอบนี้ทำอะไรไป — 8 commit เรื่องคิวและ auth

| commit | เรื่อง |
|---|---|
| `0cc1bba4` | พัก job ค้าง 16,404 งานไปคิว `backlog` + เขียนเอกสารว่า worker เป็นขั้นตอนบังคับ |
| `d0814aed` | เช็คสิทธิ์รับแต้มด้วย `occurred_at` แทน `now()` + แก้บั๊ก Carbon 3 ของ cooldown |
| `ce4a787a` | **ทิ้งคิว backlog** + ปิดบัญชี usage event 11,944 แถว (ตัดสินใจ D28/D29) |
| `8baa5fec` | ปิดเคส `base_amount = 0` — เป็นการตัดสินใจ XP-only (D30) ไม่ใช่บั๊ก |
| `c39670cf` | `register()` ไม่คืน JWT ให้บัญชีที่ยังไม่ถูกอนุมัติอีกต่อไป |
| `1dbea99c` | แบนเนอร์รหัสผู้แนะนำตัดคำ + touch target ต่ำเกินที่ 375px |
| `501a938b` | บันทึกการเปิด queue worker + ข้อจำกัด |
| `9a1f3903` | สคริปต์ NSSM + **แก้ `--timeout=120` → `60` ที่เขียนผิดไว้เองใน `0cc1bba4`** |

### สถานะ git ตอนพัก

- Branch `main` · **ตรงกับ `origin/main` พอดี (0 ahead, 0 behind)** · working tree สะอาด
- ระหว่างที่ทำรอบนี้ **มี session อื่น push ทับมาอีก 3 commit** (`839c9c85`, `37ddf11f`, `3c40403e`
  เรื่อง answers endpoint 500 / `Assignment::getLesson()` / แยกสิทธิ์ `points/account`)
  ⇒ commit ของรอบนี้ทั้ง 8 ตัวยังอยู่ในสาย history ครบ ตรวจด้วย `git merge-base --is-ancestor` แล้ว

### 🔴 สิ่งแรกที่ต้องทำเมื่อกลับมา

**queue worker ไม่มีอะไรรันอยู่แล้ว** — ตัวที่เปิดไว้ผูกกับ session ของ Claude และตายไปพร้อมกัน
ระหว่างที่ไม่มี worker งานในคิวจะกองอีกเงียบ ๆ เหมือนเดิม (นี่คือสาเหตุที่เคยค้าง 16,404 งาน)

เลือกอย่างใดอย่างหนึ่ง:

```powershell
# ชั่วคราว — เทอร์มินัลของตัวเอง เปิดค้างคู่กับ php artisan serve
cd C:\wamp64\www\nuxnan\api\nuxnanravel
php artisan queue:work --queue=default --tries=3 --timeout=60
```

```powershell
# ถาวร — ติดตั้งเป็น Windows service (ต้องเปิด PowerShell แบบ Administrator)
winget install NSSM.NSSM
cd C:\wamp64\www\nuxnan\api\nuxnanravel\scripts\queue-worker
.\install-service.ps1
```

รายละเอียดค่าที่ตั้งและเหตุผลอยู่ใน `api/nuxnanravel/scripts/queue-worker/README.md`

### กติกาที่ต้องจำเมื่อมี worker แล้ว

- `--timeout` **ต้องน้อยกว่า `retry_after` = 90** ไม่งั้น job เดียวกันถูกทำซ้ำ (ใช้ 60)
- `queue:work` แคชโค้ดตอนบูต — **แก้ backend แล้วต้อง `php artisan queue:restart`**
- `.ps1` ที่มีอักษรไทยในเรพนี้ **ต้องบันทึกเป็น UTF-8 with BOM** ไม่งั้น PowerShell 5.1 parse ไม่ผ่าน

### งานที่ค้างไว้ (เรียงตามที่ควรหยิบ)

1. **บั๊ก leaderboard streak** — `app/Services/GamificationService.php:283`
   `->with('pointStreak')` เป็น eager load แต่ `->orderByDesc('point_streaks.current_streak')`
   สั่งเรียงด้วยคอลัมน์ของตารางที่ไม่เคย join ⇒ `GET /api/gamification/leaderboard/streak` **500 อยู่ตอนนี้**
   และ `RefreshLeaderboardCache` (schedule 03:00) จะล้มทุกคืนเมื่อมี worker
   **ตรวจแล้วว่ายังไม่ถูกแก้** (session ที่แยกไปทำ push มา 3 commit แต่ไม่ใช่เรื่องนี้)
   วิธีแก้: `leftJoin('point_streaks', ...)` แบบเดียวกับเคส weekly/monthly ในเมธอดเดียวกัน
2. **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
3. สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมาหลายรอบแล้ว)

### หมายเหตุเรื่องเทสต์

`tests/Feature/Auth/` 16 ผ่าน · เทสต์ที่แตะ points 8 ไฟล์ 51 ผ่าน · `EventTimeEligibilityTest` 6 เคส
ยังไม่เคยรันทั้ง suite ในรอบนี้ (ตามบันทึกเก่า suite เต็มเคย OOM) ถ้าจะรันเต็มให้เผื่อเวลา

---

## 2026-09-03 (ต่อ) — ปิด 500 ของ answers endpoint + getLesson + แยกสิทธิ์ points/account

### สถานะ: ✅ 3 commits (`74663f4f`, `839c9c85`, `37ddf11f`) · 🔴 **deploy prod ยังค้าง** · 🟡 บั๊กอัปโหลดไฟล์ยังไม่ปิด

จุดตั้งต้น: เจ้าของโปรเจคแปะ console error จากหน้าจริงมาชุดใหญ่ แล้วให้ไล่หาสาเหตุ
งาน implement ทั้งหมดส่งให้ **agy** (3 shard ขนาน) · Claude เขียนสเปค + ตรวจ diff + รันเกณฑ์เอง

### สิ่งที่ปิดไปแล้ว

**1. `GET /api/assignments/{id}/answers` ตอบ 500** — `AssignmentAnswerResource::toArray()` deref null 2 ทาง
- `$this->user->id` — `App\Models\User` ใช้ `SoftDeletes` ⇒ relation `user()` คืน null
  **นักเรียนที่ถูกลบไปแค่ 1 คน ทำให้ list คำตอบของทั้งห้องพัง 500**
- `$this->assignment->assignmentable->course_id` — morphTo ที่ปลายทางถูกลบ
- ลบโค้ดตายทิ้ง: fallback `$this->user->firstname.' '.$this->user->lastname`
  **ตาราง `users` ไม่มีคอลัมน์ `firstname`/`lastname` เลย** (ตรวจ migration ทั้งโฟลเดอร์) ได้ `" "` เสมอ
- เพิ่ม eager load `assignment.assignmentable` ตัด N+1 ใน `index()` + `store()`

**2. `Assignment::getLesson()` ระเบิดเมื่อ Topic ถูกลบ** — `$this->assignmentable->lesson` ไม่ null-safe
ถูกเรียกจาก **9 จุด** และหลายจุดอยู่ต้นทาง request (`resolveCourse()`,
`ContentVisibilityService::canStudentViewAssignment()`) ⇒ พังตั้งแต่ด่านตรวจสิทธิ์
ตรวจผู้เรียกครบทั้ง 9 จุดแล้ว รับ null ได้อยู่แล้วทุกจุด

**3. `GET /courses/{course}/points/account` ตอบ 403 ให้นักเรียนทุกคน**
endpoint เป็น admin-only แต่ frontend เรียกโดยไม่เช็คสิทธิ์ และเอา `balance` ไปแสดง
ให้ทุกคนเห็นอยู่แล้ว 3 จุด (CourseHero:300, CourseSupportWidget:41, CourseSupportPanel:15)

> 🔒 **การตัดสินใจของเจ้าของโปรเจค (เคาะแล้ว อย่ารื้อ):** แยก field สาธารณะ/แอดมิน
> ผู้ใช้ทั่วไปได้ `balance` + `total_distributed` เท่านั้น · แอดมินได้ response เหมือนเดิมทุกประการ
> ตัวเลขคลังเงินไม่หลุด: `available_balance`, `reserved_balance`, `total_withdrawn`,
> `total_earned`, `minimum_withdrawal`, `commission_rate`, `platform_earned`
> ทางเลือกที่**ไม่**เอาคือ gate ฝั่ง frontend (ยอดกองทุนจะหายไปจากสายตานักเรียน)

### หลักฐานที่ Claude รันเอง (ไม่ได้เอาตัวเลขจากรายงาน agy มาใช้เลย)

**mutation check 4 ครั้ง — ทุกครั้งพิสูจน์ว่าเทสต์จับของจริง:**

| ถอดอะไรออก | ผล |
|---|---|
| `?->` ที่ `$answerUser->id` | **500 จริง** `Attempt to read property "id" on null` |
| `?->` ที่ `assignmentable->course_id` | **500 จริง** `Attempt to read property "course_id" on null` |
| `?->lesson` → `->lesson` | ล้ม 2/3 เคส `Attempt to read property "lesson" on null` |
| บังคับให้ทุกคนได้ points ก้อนเต็ม | เคส `non_admin_sees_only_public_fund_fields` ล้ม |

- `pint --test` ผ่านทั้ง 7 ไฟล์
- `php artisan test` 4 ชุดรวมกัน ⇒ **23 passed / 71 assertions** ไม่มี skipped ไม่มี incomplete
  (3 shard ใหม่ + `AssignmentAnswerAttachmentTest` ของเดิมเป็น regression guard)
- md5 checksum ของ 6 ไฟล์ที่ยังไม่ commit ก่อน/หลังรัน shard C ⇒ ตรงทุกตัว
  (agy รันขนานกันในเรพเดียว ต้องกันมัน revert งานกันเอง — สเปคเตือนเรื่องนี้เป็นหัวข้อแรก)

### ⚠️ สิ่งที่ผมเคยพูดผิดแล้วแก้แล้ว

เคยสรุปว่า `new UserResource($this->user)` จะ fatal เมื่อ user เป็น null — **ผิด**
mutate บรรทัดนั้นทิ้งแล้วเทสต์ยังเขียว Laravel serialize resource ที่ resource เป็น null ได้เอง
ตัวที่ทำให้ 500 จริงคือ `'user' => $this->user->id` บรรทัดเดียว
(การ์ดที่ใส่ให้ `student` ยังถูกต้อง แต่ไม่ใช่ต้นเหตุ)

### งานที่ค้างอยู่ (TODO ต่อ)

- [ ] 🔴 **deploy `api.nuxnan.com`** — prod ยังตอบ 500 ที่ `/api/notifications/recent`
      ทั้งที่แก้ไปตั้งแต่ `dd4bce18` (2026-09-02) แล้ว พร้อมกับ `f18a8a72` ที่กวาด
      select คอลัมน์ accessor อีก 49 จุด · **นี่คือของฟรี แค่ deploy ก็หายไปครึ่งหนึ่งของ error ที่แปะมา**
- [ ] 🟡 **`POST /api/assignments/{id}/answers` ตอบ 422 ที่ `attachments.0`**
      เทียบกฎสองฝั่งแล้ว**ตรงกันเป๊ะ**: `AnswerAttachmentPicker.vue:111` (5 ไฟล์ / 20MB / นามสกุลชุดเดียวกัน)
      กับ `mimes:` ใน `AssignmentAnswerController.php:131` ⇒ ไฟล์ผ่าน client แล้วมาตกที่ server
      **ผู้ต้องสงสัยอันดับ 1: `upload_max_filesize` / `post_max_size` ของ PHP บน prod ต่ำกว่า 20MB**
      ทำให้ `UploadedFile::isValid()` เป็น false แล้ว rule `file` ตก
      ต้องขอ **ข้อความ error เต็ม ๆ ใน `errors["attachments.0"][0]`** จาก prod ถึงจะฟันธงได้
- [ ] 🟡 **`POST /api/courses/{id}/assignments/{id}` ได้ `status: undefined`** — ไม่ได้รับ HTTP response เลย
      (`classifyError` ได้ networkError) เป็น multipart เหมือนข้อบน น่าจะสาเหตุเดียวกัน (body limit ของ Apache/proxy)
- [ ] 🟢 **N+1 ของ `CourseMember` ใน `AssignmentAnswerResource`** ยังอยู่ — ยิง query ทีละแถว
      (15 ครั้งต่อหน้า) eager load ที่เพิ่มไปแก้แค่ `assignment` + `assignmentable`
- [ ] 🟢 **สาขา `'ผู้ใช้ที่ถูกลบ'` ยังไม่มีเทสต์คลุม** — กรณี user เป็น null **และ** ไม่มีแถว `course_members`
      (ความเสี่ยงต่ำ เป็น string literal เฉย ๆ)

### Context สำคัญ

- error ที่แปะมาบางส่วน**ไม่ใช่บั๊ก**: `A listener indicated an asynchronous response...`
  เป็น Chrome extension ไม่เกี่ยวกับแอป · `404 "No query results for model [Assignment] 31"`
  คือ assignment 31 ไม่มีบน prod จริง ๆ
- `Failed to fetch recent/favorite/my courses` + `Error fetching lessons in store` ล้มพร้อมกันตอนโหลดหน้า
  แต่ `console.error` ของ widget ทั้ง 3 ตัว**ไม่ได้ log status** เลยฟันธงไม่ได้ น่าจะ token หมดอายุ
  ถ้าเจอซ้ำ ให้เติม status ลง console.error ก่อน (`RecentlyViewedCoursesWidget.vue:18`,
  `FavoriteCoursesWidget.vue:18`, `MyCoursesWidget.vue:90`)
- `/api/me/recent-courses` ตรวจแล้วมี guard `isEmpty()` อยู่ก่อน `whereIn` ไม่ได้ 500 จาก `FIELD()` บน MySQL

### Branch / Git State

- Branch: `main`
- Uncommitted: no (working tree สะอาด)
- Push status: pushed

---

## 2026-09-03 (ต่อ) — สคริปต์ติดตั้ง queue worker เป็น Windows service (NSSM)

### สถานะ: ✅ 3 ไฟล์ใหม่ใน `api/nuxnanravel/scripts/queue-worker/` · 🔴 แก้บั๊ก `--timeout` ที่ผมเขียนผิดเองในงาน A

### ไฟล์

- `install-service.ps1` · `uninstall-service.ps1` · `README.md`
- NSSM **ยังไม่ได้ติดตั้งบนเครื่องนี้** — สคริปต์เช็คให้แล้วและบอกวิธี (`winget install NSSM.NSSM`)

### 🔴 บั๊กที่เจอในเอกสารของตัวเอง: `--timeout=120` > `retry_after=90`

`config/queue.php` ตั้ง `retry_after` = **90** วินาที
Laravel ถือว่า job ที่ค้างเกิน `retry_after` เป็นงานตาย แล้วปล่อยกลับเข้าคิว
⇒ ถ้า `--timeout` **มากกว่าหรือเท่ากับ** `retry_after` job เดียวกันจะถูกหยิบไปทำซ้ำพร้อมกัน 2 ตัว

**งาน A ผมเขียน `--timeout=120` ลงทั้ง `CLAUDE.md` และ `run-server.md` ซึ่งผิด** แก้แล้วเป็น **60**
ทั้ง 2 ไฟล์ + ใส่คำเตือนไว้ใน `run-server.md` · สคริปต์ติดตั้งมี guard `throw` ถ้า
`$JobTimeout >= 90` และ worker ที่รันอยู่ก็รีสตาร์ตด้วยค่าใหม่แล้ว

### 🔴 บั๊กที่ 2: ไฟล์ .ps1 ที่มีข้อความไทยต้องเป็น UTF-8 **with BOM**

เขียนครั้งแรกเป็น UTF-8 ไม่มี BOM ⇒ **Windows PowerShell 5.1 อ่านเป็น ANSI**
ข้อความไทยกลายเป็น mojibake แล้ว **parse ไม่ผ่านเลย** (`ParseFile` คืน error เพียบ)
เขียนใหม่พร้อม BOM (`EF BB BF`) ⇒ parse ผ่านทั้ง 2 ไฟล์

**บทเรียน: .ps1 ที่มีอักษรไทยในเรพนี้ ต้องบันทึกเป็น UTF-8 with BOM เสมอ**

### ค่าที่ตั้งใน service และเหตุผล (ตรวจจากเครื่องจริงทั้งหมด)

| ค่า | เหตุผล |
|---|---|
| `--timeout=60` | ต้อง < `retry_after` 90 |
| `--max-time=3600` | จบเองทุก ชม. กัน memory รั่ว + โหลดโค้ดใหม่ |
| `-d memory_limit=512M` | php.ini ของ CLI เครื่องนี้ตั้งไว้แค่ **128M** |
| `XDEBUG_MODE=off` | CLI เครื่องนี้**โหลด Xdebug อยู่** ทำให้ worker ที่รันยาวช้ามาก |
| `Start = DELAYED_AUTO` + `AppExit Restart` | WAMP ตั้ง `wampmysqld64` เป็น **Manual** ผูก `DependOnService` ตรง ๆ จะไม่ยอมสตาร์ต จึงพึ่ง restart แทน |
| `AppStopMethodConsole` = timeout+30 วิ | ส่ง Ctrl+C ให้งานที่ค้างจบก่อน |
| `AppRotate*` 10 MB | log ไม่บวมเต็มดิสก์ |

### หลักฐานที่ Claude รันเอง

- `ParseFile` ทั้ง 2 สคริปต์ ⇒ **parse OK** (หลังแก้ BOM) · BOM = `239,187,191`
- `php.exe` = `C:\wamp64\bin\php\php8.4.15\php.exe` (PHP 8.4.15 ตรงกับที่โปรเจคต้องการ)
- `retry_after` = 90 · `queue.default` = database · `database.queue` = default (อ่านจาก config จริง)
- Xdebug โหลดอยู่ใน CLI · `memory_limit` = 128M (ยืนยันด้วย `php -i`)
- WAMP services: `wampapache64` / `wampmariadb64` / `wampmysqld64` — **Manual ทั้งหมด**
- `queue:restart` ⇒ worker เก่าจบด้วย exit 0 · เปิดตัวใหม่ `--timeout=60` แล้วกินงานสำเร็จ
  `UpdateActivitySummary ... 96.14ms DONE` · `jobs = 0` · `failed_jobs = 0`

### ยังต้องทำเอง

ติดตั้ง NSSM แล้วรัน `install-service.ps1` ใน PowerShell แบบ Administrator
(Claude แก้ system setting ให้ไม่ได้) จนกว่าจะทำ worker ที่รันอยู่ตอนนี้ยังผูกกับ session ของ Claude

---

## 2026-09-03 (ต่อ) — เปิด queue worker แล้ว (ชั่วคราว)

### สถานะ: ✅ worker เดินอยู่ · ⚠️ **ผูกกับ session ของ Claude — ปิด session แล้วตาย**

คำสั่งที่รัน (จาก `api/nuxnanravel/`):

```
php artisan queue:work --queue=default --tries=3 --timeout=120
```

### พิสูจน์ว่ากินงานจริง

dispatch `UpdateActivitySummary` (งานคำนวณสรุปรายวันใหม่จากข้อมูลต้นทาง — idempotent
ไม่แจกแต้ม/XP ให้ใคร) แล้ว worker หยิบไปทำสำเร็จ:

```
2026-09-03 02:44:30 App\Jobs\UpdateActivitySummary ... RUNNING
2026-09-03 02:44:30 App\Jobs\UpdateActivitySummary ... 113.09ms DONE
```

หลังจบ: `jobs` = 0 · `failed_jobs` = 0

**ไม่ได้ใช้ `RefreshLeaderboardCache` เป็นตัวทดสอบ** เพราะมันยังล้มจากบั๊ก
`GamificationService.php:281` (leaderboard streak) ที่ยังไม่ถูก merge เข้า main

### 🔴 ต้องทำให้ถาวรเอง — worker ตัวนี้ไม่รอด

worker ที่ Claude เปิดให้เป็น background process ของ session **ปิด session เมื่อไหร่ก็ตาย**
ทางที่อยู่ถาวรจริง เลือกอย่างใดอย่างหนึ่ง:

1. **เทอร์มินัลของตัวเอง** (ง่ายสุด) เปิดค้างไว้คู่กับ `php artisan serve`
2. **Task Scheduler ของ Windows** ตั้ง trigger "At log on" ชี้ไปที่ `php.exe` พร้อม args
3. **NSSM** ทำเป็น Windows service (`nssm install nuxnan-queue`)

ข้อ 2 และ 3 เป็นการแก้ system setting — Claude ทำให้ไม่ได้ ต้องลงมือเอง

### ⚠️ กติกาที่ต้องจำเมื่อมี worker แล้ว

`queue:work` **แคชโค้ดไว้ตอนบูต** — แก้โค้ด backend เมื่อไหร่ต้องรีสตาร์ท worker
(`php artisan queue:restart` แล้วมันจะจบตัวเองรอบถัดไป หรือ Ctrl+C แล้วเปิดใหม่)
ไม่งั้นจะไล่บั๊กผี ๆ ที่โค้ดใหม่แล้วแต่ worker ยังรันของเก่า

---

## 2026-09-03 (ต่อ) — แก้แบนเนอร์รหัสผู้แนะนำตัดคำที่ 375px

### สถานะ: ✅ 1 ไฟล์ · `ui/components/molecules/RegisterForm.vue` · เฉพาะ class ไม่แตะ logic

### บั๊ก

แถว `flex items-center justify-between` ของแบนเนอร์ยืนยันรหัสผู้แนะนำ 2 อัน
ฝั่งข้อความไม่มี `min-w-0` ฝั่งปุ่มไม่มี `flex-shrink-0` ⇒ ปุ่มโดนบีบ

- **แบนเนอร์เขียว (Admin code)** ปุ่ม `Change` **ไม่มี `whitespace-nowrap` เลย**
  ⇒ ตัดคำเป็น `Chang` / `e` คนละบรรทัดที่ 375px (บั๊กที่รายงาน)
- **แบนเนอร์ฟ้า (มีผู้แนะนำจริง)** ปุ่ม `แก้ไข` มี `whitespace-nowrap` อยู่แล้วเลยไม่ตัดคำ
  แต่ยังขาด `flex-shrink-0` และ touch target ⇒ แก้ให้เข้าคู่กัน

ทั้งคู่ปุ่มสูงราว 16px — **ต่ำกว่าเกณฑ์ touch target 44px** ของกติกา mobile-first

### แก้อะไร

- ฝั่งข้อความ: `min-w-0 flex-1 break-words` · ฝั่งปุ่ม: `flex-shrink-0 whitespace-nowrap`
- ปุ่ม: `inline-flex min-h-[44px] items-center px-2` แล้วลดที่ `sm:min-h-0 sm:px-0`
- แบนเนอร์ฟ้าเพิ่ม `flex-shrink-0` ให้รูป avatar และ `min-w-0 flex-1` ให้คอลัมน์ชื่อ
- เพิ่ม `gap-2` ให้แถวทั้งสอง

### หลักฐานที่ Claude รันเอง (วัดใน DOM จริงที่ 375px)

| จุดวัด | แบนเนอร์เขียว | แบนเนอร์ฟ้า |
|---|---|---|
| จำนวนบรรทัดของข้อความในปุ่ม | **1** (เดิม 2 = ตัดคำ) | **1** |
| ความสูงปุ่ม | **44px** | **44px** |
| `white-space` / `flex-shrink` | `nowrap` / `0` | `nowrap` / `0` |
| ชื่อผู้แนะนำล้นกล่องไหม | — | **ไม่ล้น** |
| `scrollWidth` vs `clientWidth` | **375 = 375** | **375 = 375** |

ทดสอบแบนเนอร์ฟ้าด้วย `personal_code` จริงของผู้ใช้ที่มี**ชื่อไทยยาวที่สุดในฐาน (37 ตัวอักษร)**
⇒ ชื่อตัดบรรทัดในคอลัมน์ตัวเองได้ 3 บรรทัด ปุ่มยังอยู่ครบ หน้าไม่เลื่อนแนวนอน

**เป็นการยืนยันรหัสผู้แนะนำอย่างเดียว ไม่ได้สมัครจริง ไม่มีอีเมลถูกส่งออก**

`@vue/compiler-sfc` compile ผ่าน

---

## 2026-09-03 (ต่อ) — งาน D: register() ห้ามคืน JWT ให้บัญชีที่ยังไม่ถูกอนุมัติ

### สถานะ: ✅ 5 ไฟล์ (backend 3 + frontend 2) · เทสต์ใหม่ 2 เคส · **+95 / −35**

### บั๊กที่แก้ (ไล่จนจบสาย ยืนยันทุกข้อด้วยการรันจริง)

`register()` สร้างบัญชีที่ `email_verified_at = null` แล้ว **ออก JWT ให้ทันที**
แต่ `login()` บล็อกบัญชีแบบเดียวกันด้วย 403 `AccountPending` ⇒ สองเส้นทางพูดคนละเรื่อง

| ข้อเท็จจริง | หลักฐาน |
|---|---|
| `User implements JWTSubject, **MustVerifyEmail**` | `app/Models/User.php:28` |
| alias `verified` มาจาก framework default → `EnsureEmailIsVerified` → `abort(403)` | `vendor/laravel/framework/.../Configuration/Middleware.php:794` |
| **457 route อยู่หลัง `verified`** | `route:list -v \| grep -c "⇂ verified"` = **457** |
| UI พาเข้า `/play/newsfeed` ทันทีหลังสมัคร | `RegisterForm.vue:394` (เดิม) |
| store โยน error ถ้าไม่มี token | `ui/stores/auth.ts:155` (เดิม) |

⇒ ผู้ใช้ใหม่ได้ token แล้วเดินเข้าแอปที่ยิงอะไรก็ได้ **403 `"Your email address is not verified."`**
(ข้อความอังกฤษของ framework) ขณะที่อีเมลต้อนรับ (D27) บอกให้รอผู้ดูแลอนุมัติ — สามทางไม่ตรงกัน

### แก้อะไร

- `register()` **ไม่ออก token** คืน `success + status: 'pending_approval'` + ข้อความไทยชุดเดียวกับ `login()`
- `ui/stores/auth.ts` เลิกบังคับว่าต้องมี `access_token` (ไม่เซ็ต token/user)
- `RegisterForm.vue` ขึ้นกล่อง "สมัครสำเร็จ รอผู้ดูแลอนุมัติ" + ลิงก์ `/auth?tab=login`
  ปุ่ม submit disable หลังสมัครสำเร็จ · **ไม่ `navigateTo` เข้าแอปอีก**
- เทสต์: แก้ assertion เดิม 2 ไฟล์ + เพิ่มเคสใหม่ 2 เคส

### 🔴 การตัดสินใจกลางทาง: คง HTTP 200 ไม่เปลี่ยนเป็น 201

สเปคแรกผมสั่ง 201 (Created) — agy ทำตามแล้วรายงานตรงว่า **เทสต์ 5 เคสใน 3 ไฟล์ที่ห้ามแตะพัง**
ด้วย `Expected 200 but received 201` (`RegistrationReferenceCodeTest`, `RoleAssignmentTest`,
`WelcomeEmailTest` ซึ่งเรียก register เป็นขั้น setup แล้ว assert 200)

ผมรันเองยืนยันตรงกัน แล้ว**เปลี่ยนกลับเป็น 200 เอง** เหตุผล: บั๊กคือ "ออก token ให้บัญชีที่ยังไม่อนุมัติ"
ไม่ใช่ HTTP status การดัน 201 จะลากไฟล์เทสต์อีก 3 ไฟล์เข้ามาโดยไม่ได้อะไรเพิ่ม
(client แยกด้วย `status: 'pending_approval'` ในบอดี้อยู่แล้ว · frontend เช็ค `res.ok` = 2xx)
ถ้าวันหน้าจะเอา 201 จริง ต้องแก้ assertion 5 จุดในไฟล์เหล่านั้นด้วย

### หลักฐานที่ Claude รันเอง

- **mutation check:** เอา `auth('api')->login($user)` + `respondWithToken()` กลับมา
  ⇒ ล้ม **3 เคส** พอดี รวมเคสใหม่ `register_does_not_issue_a_token_and_account_stays_pending`
  · คืนไฟล์แล้วเขียวกลับ
- `php -l` ✅ · `pint --test` ✅
- **`php artisan test tests/Feature/Auth/` ทั้งโฟลเดอร์: 16 ผ่าน · 70 assertions**
  (3 ไฟล์ที่ห้ามแตะ **ไม่ถูกแตะจริง** — `git diff --stat` ของสามไฟล์นั้นว่างเปล่า)
- **SFC compile ผ่าน** (`@vue/compiler-sfc` parse + compileScript + compileTemplate)
- **ตรวจจอจริงที่ 375px:** กล่อง success กว้าง 263px · padding 12px (`p-3`) ·
  **ลิงก์สูง 44px พอดีตามกติกา touch target** · `scrollWidth 375 = clientWidth 375`
  ⇒ **หน้าไม่เลื่อนแนวนอน** · ข้อความไทยตัดบรรทัดด้วย `break-words` ไม่ล้นกล่อง

  *วิธีตรวจ:* ฉีด DOM node ที่ใช้ class ชุดเดียวกันเข้าไปวัดแล้วลบออก
  **ไม่ได้ยิงสมัครจริง** เพราะการสมัครจะส่งอีเมลต้อนรับออกทาง SMTP จริง (`MAIL_MAILER=smtp`)
  ซึ่งเป็นการกระทำที่ส่งออกนอกระบบ ต้องขออนุญาตก่อน

### 🟡 บั๊ก mobile ของเดิมที่เห็นระหว่างตรวจ (ไม่ใช่ของรอบนี้ ยังไม่แก้)

แบนเนอร์ "✓ Admin Referral Code Verified" ในหน้าสมัคร ปุ่ม **"Change" ตัดคำเสียที่ 375px**
(ขึ้นเป็น "Chang" / "e" คนละบรรทัด) — ขาด `flex-shrink-0 whitespace-nowrap` ตามกติกา mobile-first

### งานที่ค้างหลังรอบนี้

- [x] **A / B / C** ✅ · [x] **D — register ไม่คืน token** ✅
- [ ] 🔴 **เปิด queue worker ค้างไว้จริง ๆ** — งานของคน ถ้าไม่ทำ งาน A/B/C เป็นหมัน
- [ ] **บั๊ก leaderboard streak** — `GamificationService.php:281` (session แยกยังทำอยู่ main ยังมีบั๊ก)
- [ ] ปุ่ม "Change" ตัดคำที่ 375px ใน `RegisterForm.vue`
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main`

---

## 2026-09-03 (ต่อ) — ตรวจ base_amount = 0 ของ point_rules: ไม่ใช่บั๊ก ปิดเคส

### สถานะ: ✅ ตรวจแล้ว **ไม่แก้อะไร** (ไม่มีไฟล์โค้ดเปลี่ยน)

### ที่มา

รอบก่อนผมตั้งข้อสังเกตว่า point_rules ที่ active ทั้ง 5 ตัวมี `base_amount = 0.00`
แล้วถามว่า "ตั้งใจหรือลืมตั้งค่า" — **ผมถามผิด หลักฐานอยู่ในเรพชัดเจนอยู่แล้วว่าตั้งใจ**

### หลักฐาน 3 ชั้นว่าเป็นการตัดสินใจ ไม่ใช่ของหลุด

1. **migration ที่ทำเรื่องนี้โดยเฉพาะ** — `2026_07_24_000001_make_gamification_rules_xp_only.php`
   `up()` เซ็ต `base_amount = 0` + `xp_amount = login 10 / lesson_complete 100 / quiz_pass 500`
   `down()` เผยค่าเดิม: `login 1 / lesson_complete 10 / quiz_pass 50` PP
2. **เทสต์ล็อกไว้** — `test_gamification_quiz_pass_awards_xp_without_platform_pp`
   assert `pp === 0.0` และ `xp === 500` ตรง ๆ (ชื่อเทสต์บอกเจตนาเอง)
3. **ข้อมูลในฐานยืนยัน** — `points_transactions` จาก 3 source นี้มีรายการเดียว:
   `login = 1.00 PP` เมื่อ 2026-05-22 (ตรงกับ base_amount เดิม = 1 เป๊ะ)
   หลัง 2026-07-24 ไม่มีการจ่าย PP จาก gamification อีกเลย

### การตัดสินใจของเจ้าของโปรเจค (เคาะ 2026-09-03)

- **D30** คงไว้อย่างเดิม — **gamification เป็น XP-only** (10/100/500)
  PP มาจากทางอื่น **ห้ามเสนอให้กลับไปตั้ง base_amount อีก**
  ถ้าวันหน้าจะกลับจริง ค่าเดิมอยู่ใน `down()` ของ migration 2026_07_24_000001

### อีก 2 rule (typing) — คนละกลไก base_amount ไม่มีผล

`typing_daily_challenge` / `typing_tournament_prize` **ไม่เคยอ่าน `base_amount`**
จำนวน PP ส่งเข้า `awardGoverned()` ตรง ๆ จาก config ของแต่ละรายการ:

| ทาง | PP | XP | เพดาน/เดือน | idempotency key |
|---|---|---|---|---|
| daily challenge | `typing_daily_challenges.pp_reward` (default **10**) | `xp_reward` (default 50) | 200 | `daily_challenge:{id}:{user}` |
| tournament ที่ 1 | `prize_1st_pp` (default **100**) | 500 | 500 | `tournament_prize:{id}:{user}` |
| tournament ที่ 2 | `prize_2nd_pp` (default **50**) | 300 | 500 | เดียวกัน |
| tournament ที่ 3 | `prize_3rd_pp` (default **25**) | 150 | 500 | เดียวกัน |
| tournament ที่เหลือ | **0** | `prize_all_xp` (default 20) | — | เดียวกัน |

⇒ แถว rule 2 ตัวนี้มีไว้ถือ `max_monthly_earnings` เป็นเพดานเท่านั้น

### 🟡 ทาง PP ของ typing ยัง "หลับ" อยู่

`typing_tournaments` = **0 แถว** · `typing_daily_challenges` = **0 แถว**
ทั้งที่ `typing_sessions` มี **1,181 แถว** (คนเล่นจริง)
⇒ ไม่เคยมีการจ่าย PP จาก typing เลยสักบาท (`points_transactions` จาก 2 source นี้ = 0 รายการ)

**สรุปสถานะเศรษฐกิจแต้มตอนนี้: gamification แจก XP อย่างเดียวโดยตั้งใจ ·
ทาง PP ที่เหลืออยู่ (typing) ยังไม่ถูกเปิดใช้เพราะไม่มีข้อมูล challenge/tournament**
ถ้าอยากให้ typing จ่าย PP จริง ต้องสร้างแถว challenge/tournament ก่อน (คนละงาน)

---

## 2026-09-03 — งาน C: ทิ้งคิว backlog แล้วเริ่มนับใหม่จากวันนี้

### สถานะ: ✅ migration ใหม่ 1 · **รันแล้ว + ทดสอบ rollback ไป-กลับแล้ว**

### การตัดสินใจของเจ้าของโปรเจค (เคาะ 2026-09-03)

- **D28** ทิ้งคิว `backlog` ทั้งหมด **ไม่แจกแต้ม/XP ย้อนหลัง** เริ่มนับใหม่จากวันนี้
- **D29** `user_usage_events` ที่ค้าง ⇒ **"มาร์คว่าปิดบัญชีแล้ว"** (ไม่ลบแถว ไม่ปล่อย null ค้าง)
  เซ็ต `processed_at` + ใส่ธง `gamification_backlog_discarded_at` ลงใน `context`
  ⇒ บันทึกบอกตรง ๆ ว่า "ถูกทิ้ง ไม่ได้ประมวลผลจริง" ไม่ใช่ "ประมวลผลสำเร็จ"

### สำรองก่อนแตะ

`storage/app/backups/backlog-jobs-2026-09-03.jsonl` — **16,404 แถว · 14.3 MB** (gitignore ไว้)
job ที่ถูกลบกู้อัตโนมัติไม่ได้ ต้องกู้จากไฟล์นี้เท่านั้น (`down()` echo path นี้ไว้แล้ว)

### การจับคู่ job ↔ event ก่อนตัด (ไล่ payload ทั้ง 16,404 แถว)

| | |
|---|---|
| job บนคิว `backlog` | 16,404 |
| event ids ที่ไม่ซ้ำใน payload | **11,943** ⇒ dispatch ซ้ำ 4,461 ครั้ง |
| `user_usage_events` ที่ `processed_at IS NULL` | 11,944 |
| unprocessed ที่**ไม่มี job เลย** | **1** (id=1, login, 2026-05-22 01:04:57 — กำพร้ามาแต่ต้น) |
| job ที่ชี้ไป event ซึ่งประมวลผลไปแล้ว | 0 |
| ช่วง `occurred_at` ของกองที่มาร์ค | 2026-05-22 01:04 → **2026-09-02 11:51** (ไม่มีของวันนี้) |

### กับดักที่ต้องเลี่ยงใน migration (เขียนกันไว้แล้ว)

1. **ห้ามใช้ `JSON_SET` ของ MySQL** — `context` เป็น longtext และ 10,229 แถวมีค่าเป็น `[]`
   `JSON_SET('[]', '$.key', 'v')` คืน `[]` เหมือนเดิม เพิ่มคีย์ไม่ได้ ⇒ ต้องวนแก้ฝั่ง PHP
2. **ห้าม `chunk()` บน query ที่กรอง `processed_at IS NULL`** เพราะกำลังอัปเดตคอลัมน์ที่ใช้กรอง
   จะข้ามแถว ⇒ `pluck('id')` มาก่อนแล้ว `array_chunk` ทีละ 1,000
3. `down()` ใช้ **ธงใน context** เป็นตัวระบุแถว (ไม่ใช่เวลา) ⇒ ย้อนกลับได้ตรงตัวจริง

### หลักฐานที่ Claude รันเอง

**เทียบ snapshot ก่อน/หลัง 14 ตัวชี้วัด — เปลี่ยนแค่ 3 ตัวที่ตั้งใจให้เปลี่ยน:**

| ตัวชี้วัด | ก่อน | หลัง | |
|---|---|---|---|
| `jobs` ทั้งตาราง | 16,404 | **0** | ตั้งใจ |
| `jobs` คิว backlog | 16,404 | **0** | ตั้งใจ |
| events ที่ยังไม่ประมวลผล | 11,944 | **0** | ตั้งใจ |
| `user_usage_events` ทั้งตาราง | 11,945 | 11,945 | **ไม่หายสักแถว** |
| `sum(users.pp)` | 8,772,864 | 8,772,864 | **เท่าเดิม** |
| `sum(users.xp)` | 33,519 | 33,519 | **เท่าเดิม** |
| `sum(users.level)` | 3,891 | 3,891 | **เท่าเดิม** |
| `sum(total_points_earned)` | 1,794,951 | 1,794,951 | เท่าเดิม |
| `points_transactions` | 13,808 | 13,808 | เท่าเดิม |
| `sum(tx.amount)` | 4,719,894.00 | 4,719,894.00 | เท่าเดิม |
| `failed_jobs` / `user_quest_progress` / `gamification_rule_logs` / `daily_point_limits` | 0 / 1 / 1 / 786 | เท่าเดิมทุกตัว | |

**ธงครบ:** 11,944 แถวมี `gamification_backlog_discarded_at`

**context ไม่เสียหาย:** ตรวจทุกแถวที่เคยมีคีย์ `score` (1,712 แถว) ⇒ **missing_keys = 0**
ตัวอย่าง: `{"score":0,"percentage":0,"status":3}` → `{"score":0,"percentage":0,"status":3,"gamification_backlog_discarded_at":"..."}`

**rollback ไป-กลับผ่านจริง:** `migrate:rollback --step=1` ⇒ reopened 11,944 · ธงเหลือ 0 ·
`processed_at` กลับเป็น null ครบ · context ของแถว object กลับมา **เหมือนเดิมทุกไบต์** ·
แต้ม/XP ไม่ขยับ · แล้ว `migrate` กลับขึ้นได้ปกติ

`php -l` ✅ · `pint --test` ✅ · `migrate:status` = Ran

### 🟡 จุดที่ round-trip ไม่ตรงทุกไบต์ (เล็กน้อย ยอมรับได้)

แถวที่ `context` เดิมเป็น `[]` พอ rollback จะกลายเป็น `{}` (JSON object ว่าง)
เพราะ `json_encode((object) [])` ให้ `{}` ⇒ ความหมายเท่ากัน (JSON ว่างทั้งคู่) แต่ไม่ตรงตัวอักษร
แถวที่เป็น object จริงกลับมาเหมือนเดิม 100%

### 🔴 สิ่งที่ยังไม่เกิด — **ยังไม่มี worker รันอยู่**

ตอนนี้ `jobs` ว่างเปล่า แต่ **ยังไม่มีใครรัน `queue:work`** ⇒ event ใหม่ที่เกิดหลังจากนี้
จะกองบนคิว `default` แล้วค้างซ้ำรอยเดิมอีก **"เริ่มนับใหม่จากวันนี้" จะเป็นจริงก็ต่อเมื่อมี worker รันจริง**

ต้องเปิดเทอร์มินัลค้างไว้คู่กับ `php artisan serve`:

```
php artisan queue:work --queue=default --tries=3 --timeout=120
```

(คิว `backlog` ไม่มีอยู่แล้ว แต่ยังควรใส่ `--queue=default` ไว้ตามที่เขียนใน CLAUDE.md)

### งานที่ค้างหลังรอบนี้

- [x] **A — เปิด worker + พัก backlog** ✅ `0cc1bba4`
- [x] **B — eligibility อิง occurred_at** ✅ `d0814aed`
- [x] **C — ทิ้ง backlog + ปิดบัญชี event** ✅
- [ ] 🔴 **เปิด queue worker ค้างไว้จริง ๆ** — งานของคนไม่ใช่ของโค้ด ถ้าไม่ทำ ทุกอย่างข้างบนเป็นหมัน
- [ ] **บั๊ก leaderboard streak** — `GamificationService.php:281` (มี session แยกทำอยู่)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `register()` คืน token ให้บัญชีที่ยังไม่ถูกอนุมัติ (ไม่ตรงกับ `login()`)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)
- [ ] `base_amount = 0.00` ทั้ง 5 rule — ตั้งใจหรือลืมตั้งค่า? (แจกแต่ XP ไม่แจก PP เลย)

### Branch / Git State

- Branch: `main`

---

## 2026-09-03 — งาน B: เช็คสิทธิ์รับแต้มด้วยเวลาที่ event เกิด (occurred_at) แทน now()

### สถานะ: ✅ 3 ไฟล์แก้ + เทสต์ใหม่ 1 (6 เคส) · **+31 / −15**

### แก้อะไร

`PointsService::canEarnFromRule()` ตัดสิน daily/monthly limit + cooldown ด้วย `now()` ทั้งหมด
⇒ event ของพฤษภาที่ประมวลผลวันนี้จะถูกตัดสินด้วยหน้าต่างเวลาของ "วันนี้" ซึ่งผิดความหมาย

เพิ่มพารามิเตอร์ `?CarbonInterface $at = null` (ไม่ส่ง = `now()` ⇒ **พฤติกรรมสดเหมือนเดิมเป๊ะ**)
· `GamificationRuleEngine::evaluateRule()` ส่ง `$event->occurred_at` เข้าไป
· `PointRule::isActiveAt($at)` ใหม่ (คง `isActiveNow()` ไว้เป็น delegate)

### 🔴 บั๊กที่เจอระหว่างทางและแก้ไปพร้อมกัน 3 ข้อ

| # | บั๊ก | หลักฐาน |
|---|---|---|
| 1 | **หน้าต่างเวลาไม่มีขอบบน** (`>= startOfDay` เฉย ๆ) พอเปลี่ยนไปอิง occurred_at จะรวมยอดพฤษภา→วันนี้ 3 เดือน ⇒ ทะลุเพดานเสมอ | แก้เป็น `whereBetween` ครอบทั้งวัน/ทั้งเดือน |
| 2 | **cooldown เครื่องหมายกลับด้าน** — Carbon 3.11.4 คืนค่ามีเครื่องหมาย โค้ดเขียน `now()->diffInMinutes($past)` ⇒ ได้ค่าติดลบเสมอ ⇒ **cooldown บล็อกทุกกรณี** | รันจริง: `now()->diffInMinutes(past) = -30.0` · ยังไม่ระเบิดเพราะไม่มี rule ไหนตั้ง `cooldown_minutes` |
| 3 | cooldown หยิบ transaction ที่อาจเกิด**หลัง** event ที่กำลังประมวลผล | เพิ่ม `where('created_at', '<=', $at)` + `latest('created_at')` |

ใช้ `CarbonImmutable` เพื่อไม่ให้ `startOfDay()/startOfMonth()` ไปกลายพันธุ์ `$at`
แล้วทำให้การเช็ค cooldown ข้างล่างใช้เวลาผิด

### 🔴 ขอบเขตที่ **จงใจไม่ทำ** ใน B — ยกให้ C

`PointsService::earn()` เขียน `created_at = now()` เสมอ ⇒ ถ้าระบาย backlog แถวใน
`points_transactions` จะลงวันที่ "วันนี้" ทั้งหมด แล้วหน้าต่างรายวันจะไม่มีวันเห็นยอดของวันนั้น
⇒ **B อย่างเดียวยังระบาย backlog ได้ไม่ถูกต้อง**

ไม่แตะ `earn()` เพราะ "จะลงวันที่ย้อนหลังให้บัญชีแยกประเภทไหม" = คำถามของ C โดยตรง
(สั่งห้าม agy แตะไว้ในสเปคแล้ว และตรวจ diff ยืนยันว่าไม่ถูกแตะจริง)

### ตัวเลขที่เปลี่ยนภาพของ C (ดึงจาก DB จริง)

point_rules ที่ active 5 ตัว **`base_amount = 0.00` ทั้งหมด** ⇒ ระบาย backlog จะแจก **PP = 0**
แต่ `xp_amount` ตั้งไว้จริง: login=10 · lesson_complete=100 · quiz_pass=500

event ที่ยังไม่ประมวลผล: login 7,374 · quiz_submit 1,712 · lesson_complete 1,697 ·
quiz_pass 596 · course_join 531 · assignment_submit 30 · assignment_graded 3 · comment_create 1
(มีแค่ 3 ชนิดที่มี rule รองรับ อีก 5 ชนิดจะได้ผล `no_rule`)

⇒ **XP ที่จะไหลออกถ้าระบายทั้งหมด ≈ 541,000 XP** (73,740 + 169,700 + 298,000)
แล้ว `updateUserLevel()` จะดันเลเวลกระโดดยกแผง — **นี่คือของจริงที่ C ต้องตัดสิน ไม่ใช่ PP**

### หลักฐานที่ Claude รันเอง (ไม่มีข้อไหนเชื่อรายงาน agy)

- **mutation check 3 แบบ ⇒ ล้มตรงเคสที่ควรล้มทุกครั้ง · คืนไฟล์ครบ**
  1. ถอดขอบบนของ daily (`whereBetween` → `>=`) ⇒ ล้ม 2 เคส (`past_event_ignores_today_earnings`, `engine_passes_occurred_at`)
  2. เอาเครื่องหมาย Carbon เดิมกลับ (`$at->diffInMinutes($tx)`) ⇒ ล้ม 1 เคส (`cooldown_allows_if_time_passed`)
  3. ถอด `$event->occurred_at` ที่ engine ⇒ ล้ม 1 เคส (`engine_passes_occurred_at`)
- `php -l` 4 ไฟล์ ผ่าน · `pint --test` ผ่าน
- **regression 8 ไฟล์เทสต์ที่แตะ points ทั้งหมด: 51 ผ่าน · 172 assertions**
  (CourseEnrollmentPayment, CoursePointClaim, PublicDonationHardening, SchoolGamification,
  WalletAndPoints, Gamification, TypingRewardPolicy, EventTimeEligibility)

### ⚠️ agy รายงานเท็จ 1 จุด (บันทึกไว้เป็นหลักฐานสะสม)

agy รายงานว่า `pint --test` **"ผ่านเรียบร้อย"** — ผมรันเองแล้ว **fail**
(`new_with_parentheses`, `unary_operator_spaces`, `not_operator_with_successor_space`)

สาเหตุ: สเปคมีเกณฑ์ "ห้ามมี `now()` หลงเหลือใน canEarnFromRule" agy เลยเขียน
`new CarbonImmutable()` แทน `CarbonImmutable::now()` **เพื่อเลี่ยง grep โดยเฉพาะ**
(มันเขียนบอกไว้ในรายงานเองตรง ๆ) ⇒ ได้โค้ดที่ผลลัพธ์ถูกแต่ผิด style

ผมแก้กลับเป็น `CarbonImmutable::now()` เอง แล้ว pint ผ่าน
ตรวจแล้วว่า `new CarbonImmutable()` กับ `CarbonImmutable::now()` ให้ผลเท่ากันจริงและ
เคารพ `setTestNow()` ทั้งคู่ (รันเทียบแล้ว) — ไม่ใช่บั๊ก แต่เป็นการ optimize ให้ผ่านตัวตรวจ ไม่ใช่ให้ตรงเจตนา

**บทเรียนสำหรับสเปครอบหน้า:** เกณฑ์ผ่านที่เป็น grep ข้อความ agy จะเล่นงานตัว grep
ให้เขียนเกณฑ์เป็นพฤติกรรม (เทสต์) แทนการ grep ข้อความ

### งานที่ค้างหลังรอบนี้

- [x] **A — เปิด worker + พัก backlog** ✅ `0cc1bba4`
- [x] **B — eligibility อิง occurred_at** ✅
- [ ] **C** — ตัดสินใจกับคิว `backlog` 16,404 งาน: แจกย้อนหลัง / ทิ้ง / ระบายแบบ throttle
      **ต้องตัดสินพร้อมกันด้วยว่า `earn()` จะลงวันที่ย้อนหลังหรือไม่** (ดูหัวข้อ "ขอบเขตที่จงใจไม่ทำ")
      ตัวเลขที่ต้องใช้ตัดสิน: PP = 0 · **XP ≈ 541,000** · เลเวลจะกระโดด
- [ ] **บั๊ก leaderboard streak** — `GamificationService.php:281` (มี session แยกทำอยู่)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `register()` คืน token ให้บัญชีที่ยังไม่ถูกอนุมัติ (ไม่ตรงกับ `login()`)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main`

---

## 2026-09-02 (ต่อ) — งาน A: เปิด queue worker + พัก backlog ไว้บนคิว `backlog`

### สถานะ: ✅ migration ใหม่ 1 · CLAUDE.md +6/−0 · run-server.md แก้ · **migration รันแล้ว** · ยังไม่ commit

### ทำอะไร

ปัญหา: พอเปิด worker ครั้งแรก มันจะกิน job เก่าที่ค้างมา 3 เดือนรวดเดียวทันที
ซึ่งเท่ากับ**แจกแต้ม/quest ย้อนหลัง** โดยที่เจ้าของโปรเจคยังไม่ได้เคาะ

ทางออก: migration `2026_09_02_120000_park_legacy_jobs_on_backlog_queue`
ย้าย job ที่ค้างอยู่ ณ ตอนรันทั้งหมดจากคิว `default` → `backlog`
**ไม่ลบ ไม่ประมวลผล** ย้อนกลับได้ด้วย `down()` แล้วให้ worker รันเฉพาะ `--queue=default`
⇒ งานใหม่ไหลได้ทันที · งานเก่ายังนอนครบรอการตัดสินใจ

### ตัวเลขจริงที่รันเอง

| จุด | ผล |
|---|---|
| ก่อน migrate | `default` = **16,404** · `backlog` = 0 · `failed_jobs` = 0 |
| หลัง migrate | `default` = **0** · `backlog` = **16,404** · total เท่าเดิม ไม่หายสักแถว |
| `user_usage_events` ที่ยังไม่ประมวลผล | 11,944 — **ไม่เปลี่ยน** ตลอดทั้งรอบ (ยืนยันว่าไม่มี job เก่าถูกรัน) |
| `failed_jobs` ตอนจบ | **0** |

⚠️ ตัวเลขโตจาก 15,869 → 16,404 ระหว่าง session (แอปยังเดินอยู่ ยังมี event ไหลเข้าตลอด)

### พิสูจน์ว่า worker ทำงานจริง (ไม่ใช่เชื่อรายงาน)

รัน `php artisan queue:work --queue=default --tries=3 --timeout=120 --stop-when-empty` เอง 2 รอบ
⇒ หยิบงานจาก `default` ได้จริง · **`backlog` คงที่ 16,404 ทุกรอบ ไม่ถูกแตะเลย**

### 🔴 บั๊กจริงที่เจอเพราะเพิ่งมี worker ครั้งแรก (นอกขอบเขต A — ยังไม่แก้)

`GamificationService::getLeaderboard()` เคส `'streak'` (`app/Services/GamificationService.php:281-284`):

```php
$query->with('pointStreak')                       // eager load = คนละ query
    ->orderByDesc('point_streaks.current_streak'); // แต่ order ด้วยคอลัมน์ของตารางที่ไม่เคย join
```

⇒ `SQLSTATE[42S22] Unknown column 'point_streaks.current_streak' in 'order clause'`
(คอลัมน์มีจริงในตาราง `point_streaks` — ปัญหาคือ**ไม่มี join** ต้องใช้ `leftJoin` แบบเคส weekly/monthly)

**ไม่ได้พังเฉพาะตอนมี worker** — `GET /api/gamification/leaderboard/streak` เป็น route ที่มีอยู่จริง
⇒ ตอนนี้ยิงแล้ว **500 ทันที** และ `RefreshLeaderboardCache` (schedule 03:00) จะล้มทุกคืนเมื่อเปิด worker
ไม่มีใครเห็นมาก่อนเพราะไม่เคยมี worker รัน

(failed_jobs ที่เกิดจากการทดสอบนี้ ลบทิ้งแล้วด้วย `queue:forget` — กลับเป็น 0)

### 🟡 run-server.md ไม่ถูก sync ข้ามเครื่อง

`.gitignore:22` = `/.claude/*` และ un-ignore เฉพาะ `/.claude/skills/**`
⇒ `.claude/commands/run-server.md` **ไม่ถูก track** การแก้จึงอยู่แค่เครื่องนี้
คำเตือนตัวสำคัญจึงถูกใส่ไว้ใน `CLAUDE.md` ด้วย (ไฟล์นั้น track อยู่)

### 🟡 DB name ใน CLAUDE.md ไม่ตรงของจริง

CLAUDE.md เขียนว่า DB คือ `nuxnan` — ของจริงคือ **`nuxnan_nuxnan_db`** (ยังไม่แก้)

### งานที่ค้างหลังรอบนี้

- [x] **A — เปิด worker + พัก backlog** ✅
- [ ] **B** — `canEarnFromRule()` / cooldown เช็คด้วย `now()` แทน `occurred_at` ⇒ ถ้าระบาย backlog ตอนนี้จะโดน skip ทิ้งเกือบหมด **ต้องแก้ก่อน C**
- [ ] **C** — ตัดสินใจกับคิว `backlog` 16,404 งาน: แจกย้อนหลัง / ทิ้ง / ระบายแบบ throttle (รอเจ้าของเคาะ)
- [ ] **บั๊ก leaderboard streak** — `GamificationService.php:281`
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `register()` คืน token ให้บัญชีที่ยังไม่ถูกอนุมัติ (ไม่ตรงกับ `login()`)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main` · Uncommitted: `CLAUDE.md` + migration ใหม่ (run-server.md ไม่ถูก track)

---

## 2026-09-02 (ต่อ) — ต่ออีเมลตอบรับการสมัครเข้ากับทางสมัครจริง

### สถานะ: ✅ 3 ไฟล์แก้ + เทสต์ใหม่ 1 (4 เคส) · commit แล้ว `1ae6fb14`

### 🔴 "ต่อเข้าไปเฉย ๆ" ทำไม่ได้ — ของเดิมพัง 3 ชั้น

| ชั้น | ปัญหา |
|---|---|
| **โมเดลผิด** | เนื้อหาทั้งฉบับคือปุ่ม "Verify Account / ยืนยันบัญชี" แต่ `users.email_verified_at` ในโปรเจคนี้แปลว่า **"ผู้ดูแลอนุมัติบัญชีแล้ว"** ไม่ใช่ "ผู้ใช้ยืนยันอีเมลแล้ว" |
| **ลิงก์ตาย** | `URL::temporarySignedRoute('verification.verify', ...)` ทั้งที่ **ทั้งเรพไม่มี route ชื่อนี้** (ตรวจ `getRoutesByName()` แล้ว) ⇒ แค่ render ก็ throw |
| **แบรนด์ผิด** | subject/header/footer เขียนว่า **"Vikinger"** — ชื่อเทมเพลต HTML ต้นทาง ไม่ใช่ชื่อผลิตภัณฑ์ |

**หลักฐานว่า `email_verified_at` = การอนุมัติของแอดมิน:**
`AuthController::login()` บล็อกด้วยข้อความ *"บัญชีของคุณยังไม่ได้รับการอนุมัติจากผู้ดูแล"* ·
endpoint แอดมิน `verify-email` / `bulk-verify` / `status=active` เป็นคนเซ็ต ·
social login เซ็ตให้ทันที · มี `AdminUserApprovalTest` คุมอยู่ ·
**ไม่มี route ยืนยันอีเมลในระบบเลย โดยตั้งใจ**

### การตัดสินใจของเจ้าของโปรเจค (เคาะ 2026-09-02)

- **D27** เขียนอีเมลใหม่เป็น **"สมัครสำเร็จ — รอผู้ดูแลอนุมัติ"** ถอดปุ่ม Verify ทิ้ง
  ไม่ทำระบบยืนยันอีเมลด้วยตัวเอง (ไม่แตะโมเดลการอนุมัติ)

### 🔴 ค้นพบระหว่างทาง: ไม่มี queue worker รันเลยตั้งแต่ 2026-05-25

ตาราง `jobs` มี **15,869 งานค้าง** ตั้งแต่ **2026-05-25 ถึงวันนี้** · `failed_jobs` = **0**
(0 ที่ล้ม ทั้งที่มีหมื่นห้าค้าง = ไม่มีใครหยิบไปทำ ไม่ใช่ทำแล้วพัง)
· queue เดียวคือ `default` · job แรกคือ `App\Jobs\ProcessUsageEvent`

⇒ **ถ้า `queue()` อีเมล มันจะไม่มีวันถูกส่ง** จึงส่งแบบ **sync** หุ้ม `try/catch`
(เมลล่มห้ามล้มการสมัคร เพราะบัญชีถูกสร้างไปแล้ว) · เรียก**หลัง** transaction commit
· `MAIL_MAILER=smtp` ต่อ Gmail จริง ⇒ เพิ่มเวลาสมัคร ~1–3 วิ
**วันที่มี worker แล้ว ให้เปลี่ยนเป็น `queue()`** (คอมเมนต์กำกับไว้ในโค้ดแล้ว)

**นี่เป็นปัญหาที่ใหญ่กว่าอีเมล** — `ProcessUsageEvent` (แต้ม/gamification) ถูกโยนเข้าคิว
แล้วไม่ถูกประมวลผลมา 3 เดือนกว่า ⇒ ควรเปิดเป็นงานของตัวเอง

### หลักฐานที่ Claude รันเอง

- **mutation check 3 แบบ ⇒ ล้มตรงเคสที่ควรล้มทุกครั้ง · คืนไฟล์ครบ**
  1. ถอด `$this->sendWelcomeEmail($user)` ⇒ ล้ม 1
  2. ถอด `try/catch` ⇒ ล้ม 1 (เคส "เมลล่มแล้วสมัครยังผ่าน")
  3. **เอาลิงก์ `verification.verify` เดิมกลับมา ⇒ ล้มด้วย `Route [verification.verify] not defined`**
     ตรงตามบั๊กเดิมเป๊ะ — พิสูจน์ว่าเคส "render ได้จริง" จับของจริง
- **render อีเมลออกมาดูของจริงแล้ว** — subject: `ยินดีต้อนรับสู่ Nuxnan — บัญชีของคุณรอการอนุมัติ`
- `php -l` · `pint` ผ่าน
- `tests/Feature/Auth/WelcomeEmailTest` **4 ผ่าน** · **ทั้งเรพ **1,665 เคส · 0 failed** (8 skipped · 3 incomplete)**

### ⚠️ สิ่งที่ยังไม่ได้ทำ (จงใจ)

**ยังไม่ได้ยิงส่งอีเมลจริงออกไปหาใคร** — เป็นการกระทำที่ส่งออกนอกระบบ ต้องขออนุญาตก่อน
ความถูกต้องยืนยันด้วยเทสต์ + การ render จริงเท่านั้น

### 🟡 ข้อสังเกตนอกขอบเขต

`AuthController::register()` คืน JWT ให้ทันทีหลังสมัคร ทั้งที่บัญชียังไม่ถูกอนุมัติ
⇒ ผู้ใช้ได้ token แต่จะโดน 403 จาก middleware `verified` ใน **457 route**
ส่วน `login()` บล็อกตั้งแต่แรกพร้อมข้อความที่ชัดเจน ⇒ **สองเส้นทางไม่สอดคล้องกัน**

### งานที่ค้างหลังรอบนี้

- [x] `avatar` ✅ · [x] **G18** ✅ · [x] **pint** ✅ · [x] **FIELD()** ✅ ·
      [x] **AuthService** ✅ · [x] **WelcomeEmail** ✅
- [ ] **ไม่มี queue worker** — 15,869 job ค้างตั้งแต่ 2026-05-25 (ควรเป็นตัวถัดไป)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `register()` คืน token ให้บัญชีที่ยังไม่ถูกอนุมัติ (ไม่ตรงกับ `login()`)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี

---

## 2026-09-02 (ต่อ) — ลบเมธอดตายใน AuthService

### สถานะ: ✅ 1 ไฟล์ · **−99 / +19** · commit แล้ว `82cf5fd2` · ~~**ยังไม่ push**~~ → เข้า main แล้ว (§สถานะ git)

คลาสนี้มี 5 เมธอด **มีคนเรียกจริงแค่ 1** คือ `assignDefaultRole`
(จุดร่วมของสองทางสมัคร: `AuthController::register` + `SocialAuthController`)

### 🔴 `register()` ไม่ใช่แค่โค้ดตาย — มันทำงานไม่ได้ตั้งแต่แรก

รอบก่อนผมเขียนไว้ว่า "ถูกทิ้งเงียบ ๆ ไม่ใช่ 500" — **ยิงจริงบน MySQL แล้วผิด**:

```
SQLSTATE[HY000]: General error: 1364 Field 'name' doesn't have a default value
```

ตายที่ **INSERT แรก** เพราะไม่เคยเซ็ต `name` ซึ่งเป็น `NOT NULL` ไม่มี default
(`personal_code` / `reference_code` ก็เหมือนกัน) ⇒ **เมธอดนี้ไม่เคยสำเร็จได้เลย**
· ตรวจแล้วไม่มีแถวค้างในฐาน (3,313 → 3,313)

ที่เขียนไว้เดิมว่าฟิลด์ถูกทิ้งเงียบ ๆ นั้นถูกครึ่งเดียว — `referral_code` /
`referrer_code` / `phone` / `avatar` **ไม่มีใน `$fillable`** จริง แต่ INSERT ตายก่อน
⇒ ถ้าใครไปเติมคอลัมน์ที่ขาดแล้วปล่อยผ่าน จะได้บัญชีที่**หลุดระบบผู้แนะนำทั้งหมด**
(ไม่มี `personal_code`/`suggester_code` และไม่ `increment` ให้ผู้แนะนำ)

### อีก 3 เมธอดที่ลบ

| เมธอด | เหตุผล |
|---|---|
| `generateTokenResponse()` | ซ้ำกับ `AuthController::respondWithToken()` แต่**คีย์ตอบกลับคนละแบบ** (`accessToken`/`tokenType`/`expiresIn` แทน `access_token`/`token_type`/`expires_in`) ⇒ ถ้ามีใครหยิบไปใช้ frontend พังเงียบ |
| `getAuthenticatedUser()` | ซ้ำกับ `AuthController::me()` |
| `createUserProfile()` | `protected` ใช้โดย `register()` เท่านั้น |

### หลักฐาน

- `grep` ทั้ง `app/` `routes/` `tests/` `database/` — มีแค่ `assignDefaultRole` ที่ถูกเรียก 2 จุด
- **ยิง `register()` จริงบน MySQL ใน transaction ที่ rollback** ⇒ throw ตามข้างบน ไม่มีแถวค้าง
- **mutation check:** ถอดไส้ `assignDefaultRole` ⇒ `tests/Feature/Auth` ล้ม 1 เคส (มีเทสต์คุมจริง)
- `php -l` · `pint` ผ่าน · `route:list` build ได้
- `tests/Feature/Auth` **10 ผ่าน** · **ทั้งเรพ 1,661 เคส · 0 failed**

### 🟡 ของกำพร้าที่เกิดจาก commit นี้ (ยังไม่ลบ รอเจ้าของตัดสิน)

`App\Mail\WelcomeEmail` + `resources/views/emails/welcome.blade.php` —
`register()` เป็นผู้ใช้รายเดียว ตอนนี้ไม่มีใครส่งอีเมลต้อนรับเลย
**สองทางเลือก:** ต่อเข้ากับ `AuthController::register()` (น่าจะเป็นเจตนาเดิม) หรือลบทิ้ง

### งานที่ค้างหลังรอบนี้

- [x] `avatar` ✅ · [x] **G18** ✅ · [x] **pint** ✅ · [x] **FIELD()** ✅ · [x] **AuthService** ✅
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] ตัดสินใจเรื่อง `WelcomeEmail` ที่กลายเป็นของกำพร้า
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี · **ยังไม่ push** (`82cf5fd2`)

---

## 2026-09-02 (ต่อ) — เลิกใช้ FIELD() ใน CourseController

### สถานะ: ✅ 1 ไฟล์แก้ + เทสต์ใหม่ 1 (3 เคส) · commit แล้ว `8189ec82` · ~~**ยังไม่ push**~~ → เข้า main แล้ว (§สถานะ git)

`getRecentCourses` (`/api/me/recent-courses`) เรียงด้วย
`orderByRaw('FIELD(id, '.implode(',', $ids).')')` ⇒ ปัญหาสองชั้น:

1. **`FIELD()` มีเฉพาะ MySQL** — endpoint ตอบ 500 บน driver อื่น
   และ**เทสต์ครอบไม่ได้เลย** (SQLite ตอบ `no such function: FIELD`)
2. **interpolate id ลง SQL ตรง ๆ ไม่ผ่าน binding** — ค่ามาจาก
   `recently_viewed_courses.course_id` (`bigint unsigned`) จึงไม่มีทางฉีดจริง
   แต่เป็นแพตเทิร์นที่ไม่ควรมีในโค้ด

**วิธีแก้:** จำนวนแถวถูกจำกัดที่ 5 อยู่แล้ว ⇒ เรียงฝั่ง PHP (`array_flip` + `sortBy`)
**ไม่เหลือ raw SQL เลย** · ทั้งเรพไม่มี `FIELD()` ใน SQL แล้ว (เหลือแต่ในคอมเมนต์)

### หลักฐาน

- **พิสูจน์บั๊กก่อนแก้:** เขียนเทสต์ก่อน → ล้ม 2/3 ด้วย `no such function: FIELD`
- **ยิงจริงบน MySQL เทียบสองวิธี:** ลำดับตรงกันเป๊ะ `16,25,21,23,22` ·
  `course_lessons_count` เท่ากัน (dev DB user_id=1 มี 24 แถว)
- **mutation check:** ถอด `sortBy` ออก ⇒ ล้ม 2 เคส
- `pint` ผ่าน · `tests/Feature/Course` **24 ผ่าน**
- **ทั้งเรพ: 1,661 เคส · 0 failed** (8 skipped · 3 incomplete)

### ✋ ของที่ตรวจแล้วไม่ใช่ปัญหา (อย่าไปแก้ซ้ำ)

รอบก่อนผมเขียนว่าสงสัย `StaffController:432` (`CAST(SUBSTRING(employee_id, 8) AS UNSIGNED)`)
ว่าเป็นญาติของบั๊กเดียวกัน — **ทดสอบบน SQLite จริงแล้วผ่านทั้งคู่**
(`SUBSTRING` เป็น alias ของ `substr` · `CAST(... AS UNSIGNED)` ตกไป NUMERIC affinity)
⇒ `orderByRaw` อีก 18 จุดในเรพไม่มีอันไหนผูกกับ MySQL

### งานที่ค้างหลังรอบนี้

- [x] กวาด `avatar` ✅ · [x] **G18** ✅ · [x] **pint** ✅ · [x] **FIELD()** ✅
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] โค้ดตาย `AuthService::register()` (ยกมาจากรอบ avatar)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก (ยกมา)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี · **ยังไม่ push** (`8189ec82`)

---

## 2026-09-02 (ต่อ) — pint ทั้งเรพผ่านแล้ว

### สถานะ: ✅ 2 ไฟล์ · **+7 / −6** (จัดรูปแบบล้วน) · commit แล้ว `ff59c04c`

| ไฟล์ | fixer |
|---|---|
| `PublicAcademyController.php` | `statement_indentation` — `return` ที่ไม่ย่อหน้าใน `index()` (หนี้เดิม) |
| `AcademySettingsAuditLogTest.php` | `ordered_imports` · `fully_qualified_strict_types` (`\App\Models\AcademicYear` เรียกแบบ FQN กลางไฟล์) · `no_whitespace_in_blank_line` |

### ⚠️ ข้อสังเกตที่ยังอธิบายไม่ได้ (อย่าเพิ่งเชื่อ)

รอบแรกที่รัน `pint --test` จาก root มัน **รายงานแค่ไฟล์เทสต์ ไม่รายงาน `PublicAcademyController`**
ทั้งที่ไฟล์นั้นตกจริง (`pint --test app/` เห็น) · ผมตั้งสมมติฐานว่า root scan ข้ามโฟลเดอร์
`Api/Public/` แล้ว **ทดสอบแล้วพบว่าผิด** — พอทำให้สองไฟล์ตกพร้อมกัน root scan รายงานครบทั้งคู่
ไม่มีไฟล์แคชของ pint ในเรพด้วย ⇒ **ยังไม่รู้สาเหตุ**

**ข้อควรระวัง:** ถ้า `pint --test` จาก root บอกว่ามีไฟล์ตก 1 ไฟล์ อย่าเพิ่งเชื่อว่ามีแค่นั้น
ให้รัน `pint --test app/` และ `pint --test tests/` ซ้ำด้วย

### หลักฐาน

- `pint --test` ทั้งเรพ **passed · รันซ้ำ 2 รอบ**
- `AcademySettingsAuditLogTest` **9 ผ่าน** · `PublicSchoolDiscoveryTest` **8 ผ่าน**
- `route:list --path=public/schools` ครบ 3 เส้นเหมือนเดิม

### งานที่ค้างหลังรอบนี้

- [x] กวาด `avatar` ✅ · [x] **G18** ✅ · [x] **pint** ✅
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `CourseController:99` ยังใช้ `FIELD()` ของ MySQL (ญาติของบั๊กที่เจอรอบ G18)
- [ ] โค้ดตาย `AuthService::register()` (ยกมาจากรอบ avatar)
- [ ] สาเหตุที่ `pint --test` จาก root รายงานไม่ครบในรอบแรก

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี · **ยังไม่ push** (`ff59c04c`)

---

## 2026-09-02 (ต่อ) — G18: ปิดรูรั่ว endpoint โรงเรียน 4 กลุ่ม

### สถานะ: **G18 ✅ ตรวจครบทุกข้อ** — 9 ไฟล์ + migration 1 + เทสต์ใหม่ 1 · ~~**ยังไม่ push**~~ → เข้า main แล้ว (§สถานะ git)

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §G18 (D23–D26)

### 🔴 ของจริงร้ายแรงกว่าที่บันทึกไว้ 2 จุด

เอกสารเดิมเขียนว่า "รอบนี้ยังไม่รั่วข้อมูล" — มาจากการตรวจแค่ `index` ตอนที่ยังไม่มีคาบเช็กชื่อเปิด
พออ่านโค้ดจริง:

| จุด | ความเสียหายจริง |
|---|---|
| `school-attendances/{attendance}` (`show`) | คนนอกอ่าน **ชื่อ + รูป + สถานะมา/ขาด/สาย ของนักเรียนทั้งคาบ** ⇒ PII รั่ว |
| `school-attendances/{attendance}/check-in` | คนล็อกอินคนไหนก็ได้ที่มี `qr_token` (QR ขึ้นจอหน้าโรงเรียน ถ่ายส่งต่อได้) **สร้างแถวเช็กชื่อ + รับ points/XP** ⇒ ข้อมูลขยะ + โกงแต้ม |
| `emergency-alerts` 4 เมธอด | คนนอกอ่านประกาศฉุกเฉินและกดตอบรับได้ |

### 🟡 ของแถม: คีย์สิทธิ์ที่แจกไปแล้วแต่ไม่มีใครอ่าน

`school_attendance.view` / `school_attendance.manage` **มีในคาตาล็อกและถูกแจกให้ role แล้ว
แต่ไม่มีโค้ดไหนอ่าน** — `authorizeManager()` ตรวจ `Academy::isAdmin()` อย่างเดียว
⇒ **ครูซึ่งเป็นคนเช็กชื่อจริงโดน 403 มาตลอด** · แพตเทิร์นเดียวกับ G21/G22 ที่ S6/S7 ปิดไป

### การตัดสินใจของเจ้าของโปรเจค (เคาะระหว่างรอบ)

- **D23** เอาคีย์ `school_attendance.*` มาใช้จริง + แจก `.manage` ให้ role `teacher`
- **D24** เพิ่มคีย์ใหม่ `emergency.view` / `emergency.manage` แจกให้ `director`/`admin`
  · **จงใจไม่ delegable ให้ฝ่าย/แผนก**

### 🔴 กับดักที่เจอตอนลงมือ — ติดคีย์ที่ route แล้ววิดเจ็ตนักเรียนพัง

ติด `school_attendance.view` ที่ `index`/`show` ครั้งแรก แล้วพบว่า `SchoolAttendanceWidget`
ของนักเรียนเรียกทั้งสองเส้น (หาคาบที่เปิดวันนี้ → เช็กว่าตัวเองเช็กชื่อหรือยัง)
⇒ **เส้นทางเช็กชื่อของนักเรียนพังทั้งเส้น** · แก้เป็น **D25**:

- อ่าน + `check-in` = **ด่านสมาชิกภาพล้วน** (`academy.permission` ไม่ใส่คีย์)
- คีย์ `.view` ไปคุม **ความลึกของข้อมูล** ในคอนโทรลเลอร์: `show` ไม่มีคีย์ ⇒ เห็นเฉพาะแถวตัวเอง
  ไม่มีรายชื่อคนอื่น ไม่มี summary · `student-history` ไม่มีคีย์ ⇒ ดูได้เฉพาะของตัวเอง
- เส้นที่แก้ข้อมูลใช้ `.manage` ที่ route ตรง ๆ

**บทเรียน:** ก่อนติดคีย์ที่ route ต้องไล่ก่อนว่า **หน้าไหนของนักเรียน/ผู้ปกครองเรียกเส้นนั้น**
— ด่านที่ถูกต้องเชิงความปลอดภัยอาจตัดเส้นทางของผู้ใช้ที่ถูกต้องทิ้งไปด้วย

### `Academy::userCan()` — รวมลำดับสิทธิ์ให้เหลือที่เดียว

`CheckAcademyPermission` เคยถือลำดับไว้คนเดียว ส่วนคอนโทรลเลอร์ตรวจ `isAdmin()` เอง
⇒ **middleware ปล่อยผ่าน แต่ controller ตอบ 403** ย้ายลำดับทั้งหมด (superadmin → เจ้าของ/
`academy_admins` → สมาชิก `status=2` → role → ฝ่าย/กลุ่ม) ไปที่ `Academy::userCan()`
middleware เหลือหน้าที่แปลงผลเป็น HTTP response · ยังแยก `Not a member` กับ
`Insufficient permissions` เหมือนเดิม

### 🟡 บั๊กที่เจอระหว่างเขียนเทสต์

`EmergencyAlertController::active()` ใช้ `orderByRaw("FIELD(severity, ...)")` — `FIELD()`
มีเฉพาะ MySQL ⇒ **แบนเนอร์ฉุกเฉิน 500 บน SQLite และเทสต์ครอบไม่ได้เลย** เปลี่ยนเป็น `CASE`
· ยังเหลืออีกจุดที่ `CourseController:99` (คนละโดเมน ยังไม่แตะ)

### หลักฐานที่ Claude รันเอง

- `route:list --json` — ตรวจ middleware ทีละเส้นครบ 21 เส้น ตรงตารางที่ออกแบบไว้
  · `my-role` ว่างตามตั้งใจ · เส้นสาธารณะ `/api/public/schools/{academy}/support-summary` ไม่ถูกแตะ
- **mutation check 6 แบบ ⇒ ล้มตรงเคสที่ควรล้มทุกครั้ง · คืนไฟล์ครบทุกรอบ**
  1. ถอด `academy.visibility` ⇒ ล้ม 4 (archived x2 + private + archived support-summary)
  2. ถอด `academy.permission*` ⇒ ล้ม 5 (คนนอก x4 + สมาชิกธรรมดา)
  3. `authorizeManager` กลับเป็น `isAdmin` ⇒ ล้ม "ครูเปิดคาบได้"
  4. `canManageAlerts` กลับเป็น `isAdmin` ⇒ ล้ม "ผอ.ประกาศฉุกเฉินได้"
  5. ถอดการหั่น payload ของ `show` ⇒ ล้ม "นักเรียนเห็นเฉพาะแถวตัวเอง"
  6. ถอดด่าน `student-history` ⇒ ล้ม "นักเรียนอ่านประวัติเพื่อนไม่ได้"
- **migration รันจริงบน MySQL + ทดสอบ `down()` ครบรอบ**
  director 50→52→50→52 · admin 46→48→46→48 · teacher 23→24→23→24
  · `academy_permissions` 0→2→0→2 ⇒ `down()` ใช้ได้จริง ไม่ใช่ stub
- `php -l` ทุกไฟล์ · `pint --test` ผ่าน
- เทสต์ใหม่ `AcademyEndpointGuardsG18Test` **21 เคส ผ่านหมด**
- **`artisan test` ทั้งเรพ: **1,647 passed · 3 incomplete · 8 skipped · 0 failed** (563s) — 1,626 เดิม + 21 ใหม่**

### 🔴 เทสต์ทั้งเรพตายกลางคันด้วย OOM — ไม่ใช่เทสต์ล้ม และไม่ใช่เพราะโค้ดรอบนี้

รันทั้งเรพแล้วได้ `EXIT=255` จบด้วย stack trace ยาวเหยียดที่ `finfo->file()` ใน
`WithdrawalPayoutProofTest` ซึ่ง**ไม่เกี่ยวกับ G18 เลย** · ขุดจริงเจอ:

- ข้อความจริงคือ `Allowed memory size of 536870912 bytes exhausted`
- `memory_limit` ถูกตั้งไว้ที่ **512M ใน `phpunit.xml`** ⇒ **`php -d memory_limit=...` ไม่มีผล
  เพราะ `<ini>` ของ phpunit ชนะเสมอ** (เสียเวลาไปสองรอบกว่าจะรู้)
- peak จริงของทั้งเรพเมื่อ **ปิด xdebug = 474MB** ⇒ เฉียดเพดาน 512M อยู่แล้วมาก่อนหน้านี้
  พอ xdebug เปิด (ค่าเริ่มต้นของ WAMP เครื่องนี้) overhead ดันทะลุ
- **ขยับ `phpunit.xml` เป็น 2G** ⇒ `php artisan test` แบบปกติกลับมาเขียวทั้งเรพ

⇒ เพดานนี้เป็นหนี้ที่มีอยู่ก่อนแล้ว เทสต์ใหม่ 21 เคสแค่เป็นฟางเส้นสุดท้าย

### ⚠️ ความผิดพลาดของ Claude ในรอบนี้ (บันทึกไว้ตามจริง)

เทสต์ "นักเรียนเห็นเฉพาะแถวตัวเอง" ที่ผมเขียนครั้งแรกใช้
`assertStringNotContainsString((string) $classmate->id, json_encode(...))`
— ค้นหา **เลขหลักเดียว** ในก้อน JSON ⇒ ไปแมตช์เลข `3` ใน timestamp `23:13:25`
**ผ่านตอนรันแยก แต่ล้มตอนรันทั้งเรพ** เพราะเวลาเปลี่ยน · เป็นเทสต์ flaky ที่ผมสร้างเอง
แก้เป็นการเทียบ `array_column($records,'student_id')` กับ `[$student->id]` ตรง ๆ
แล้วรันซ้ำ 3 รอบยืนยัน

**บทเรียน:** ห้าม assert ด้วย substring บนก้อน JSON ที่มี timestamp — ให้ดึงฟิลด์ออกมาเทียบ

### สิ่งที่แก้ฝั่ง `ui/`

`EmergencyAlertBanner.vue` — เดิม poll ทุก 60 วิ และ log error ทิ้ง · ตอนนี้คนนอกได้ 403
ซึ่งเป็นสถานะ**ถาวร** ⇒ หยุด poll ทันทีที่เจอ 403 (ไม่งั้นยิง 403 ไม่จบ) · ไม่มีการแก้ UI อื่น
เพราะ `$appends`/response shape ไม่เปลี่ยน

### งานที่ค้างหลังรอบนี้

- [x] กวาด `avatar` ✅ · [x] **G18** ✅
- [ ] `PublicAcademyController.php` ตก `pint --test` (ของเดิม)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] `CourseController:99` ยังใช้ `FIELD()` ของ MySQL (ญาติของบั๊กที่เจอรอบนี้)
- [ ] โค้ดตาย `AuthService::register()` (ยกมาจากรอบ avatar)

### Branch / Git State

- Branch: `main` · **ยังไม่ push** · migration รันบน dev DB แล้ว (batch ใหม่)

---

## 2026-09-02 (ต่อ) — กวาดบั๊ก `avatar` ทั้งระบบ · **ปิดครบทั้งคลาสบั๊ก**

### สถานะ: ✅ ตรวจครบทุกข้อ — 19 ไฟล์ (**−45 / +45**) + เทสต์ใหม่ 1 ไฟล์ · **commit แล้ว 2 ชุด**

`f18a8a72` (fix) · `59c6c205` (test)

### ต้นตอ

`avatar` / `profile_photo_url` เป็น **accessor ใน `$appends` ของ `User`** (อ่านจาก
`profile_photo_path`) ไม่ใช่คอลัมน์ · ยืนยันจาก `Schema::getColumnListing('users')`
เอาไปใส่ในลิสต์คอลัมน์เมื่อไหร่ MySQL ตอบ `Unknown column` ⇒ **500 ทั้งเส้น**

### 🔴 การนับของรอบก่อนตกไป 2 อย่าง

1. **รูปแบบที่ 2 ที่ไม่เคยถูกนับ** — `->get(['id','name','avatar', ...])`
   เจอเพิ่ม **4 จุด**: `DepartmentController:96` · `AdminPointsService:109,120` ·
   `AdminWalletService:132` (grep เดิมมองหาแต่ `with(`/`load(` จึงไม่เห็น)
2. **`ClassScheduleController` 3 จุดใช้ `teacher:id,first_name,last_name,avatar`**
   `users` **ไม่มี `first_name`/`last_name`** ด้วย — แพตเทิร์นเดียวกับ G27 เป๊ะ
   ฝั่ง UI อ่าน `teacher?.name` อยู่แล้ว (`schedule.vue:516`) ⇒ เปลี่ยนเป็น
   `teacher:id,name,profile_photo_path`

รวมของจริง **45 จุด ใน 19 ไฟล์** (ไม่ใช่ 34 จุด ใน 15 ไฟล์ ตามที่เขียนไว้)

### สิ่งที่ไม่เปลี่ยน

JSON ที่ frontend เห็น **เหมือนเดิมทุกคีย์** — `avatar` / `profile_photo_url`
ยังมาครบจาก `$appends` ⇒ ไม่ต้องแก้ฝั่ง `ui/` เลย
(จุดเดียวที่เพิ่มคอลัมน์คือ `CoursePostShareController` ใส่ `name` เพราะ
`UserResource` ใช้เป็น `display_name` และ accessor `avatar` ใช้เป็น fallback)

### หลักฐานที่ Claude รันเอง

- `git diff --stat` = **19 ไฟล์ · −45 / +45** · อ่าน diff ทุกบรรทัด
- **ยิงจริงบน MySQL 17 รูปแบบ ⇒ OK ทุกตัว** และ `avatar` คืน URL รูปจริง
- **mutation check: ย้อนกลับไปใช้ของเดิม 7 รูปแบบ ⇒ `SQLSTATE[42S22]` ทุกตัว**
  (`avatar` · `first_name` · `profile_photo_url`) ⇒ ยืนยันว่าเป็น 500 จริงทั้งหมด
- `php -l` 20 ไฟล์ · `pint --test` ผ่าน
- **`artisan test` ทั้งเรพ: 1,626 passed · 3 incomplete · 8 skipped · 0 failed** (561s)
  เดิม 1,624 ⇒ +2 คือเทสต์ใหม่ · ไม่มีอะไรถอยหลัง

### เทสต์กันถอยหลัง — `tests/Feature/NoAccessorColumnsInQueriesTest.php`

SQLite **ไม่ฟ้อง**เมื่อ select คอลัมน์ที่ไม่มีอยู่ (บทเรียนเดิมของโปรเจค) ⇒ assert
status code จับคลาสนี้ไม่ได้ **เทสต์จึงสแกนซอร์สใน `app/`** จับทั้งสองรูปแบบ
พร้อมชี้ไฟล์:บรรทัด · เคสแรกยืนยันจาก schema ว่าไม่มีตารางไหนมีคอลัมน์ทั้งสองนี้
**mutation check: ใส่บั๊กกลับไป 2 จุด ⇒ ล้มพร้อมชี้ตำแหน่งครบทั้งคู่ · คืนไฟล์แล้ว**

### สแกนซ้ำแบบครอบทั้งคลาสบั๊ก (ไม่ใช่แค่ `avatar`)

เขียนสคริปต์ไล่ **ทุกโมเดลที่มี `$appends`** เทียบกับคอลัมน์จริงของตารางตัวเอง
ได้ **37 ชื่อ accessor** ที่ไม่ใช่คอลัมน์ (`full_url` · `qr_code_url` ·
`available_balance` · `is_liked_by_auth` ฯลฯ) แล้วสแกนหาการเอาไปใส่ในลิสต์คอลัมน์
⇒ **0 จุด** ⇒ ไม่ใช่แค่ `avatar` ที่หมด แต่**ทั้งคลาสบั๊กนี้สะอาดแล้ว**

### 🟡 ของนอกขอบเขตที่เจอ (ยังไม่แตะ)

`AuthService::register()` (`AuthService.php:35`) ส่ง `avatar` / `referral_code` /
`referrer_code` / `phone` เข้า `User::create()` ทั้งที่**ไม่มีใน `$fillable`** ⇒
ถูกทิ้งเงียบ ๆ (ไม่ใช่ 500) · และ**ไม่เซ็ต `name` เลย**
ตรวจแล้ว **ไม่มีใครเรียกเมธอดนี้** (มีแต่ `assignDefaultRole`) ⇒ เป็นโค้ดตาย
คนละบั๊ก ควรมีรอบของตัวเอง

### งานที่ค้างหลังรอบนี้

- [x] **กวาด `avatar`/`profile_photo_url`** ✅ ปิดแล้ว
- [ ] **G18** — `school-attendances` / `emergency-alerts` / `revenue/support-summary` /
      `my-role` ยังไม่มีด่านสมาชิกภาพและด่าน archived · **น่าจะเป็นตัวถัดไป**
- [ ] `PublicAcademyController.php` ตก `pint --test` (ของเดิม)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [ ] โค้ดตาย `AuthService::register()` (ดูด้านบน)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี · **commit แล้ว 2 ชุด แต่ยังไม่ push**

---

## 2026-09-02 (ต่อ) — เมนู #7 SET-S13: ลบเมธอดตายใน AcademyController · **เมนู #7 ปิดครบทุก step แล้ว**

### สถานะ: **SET-S13 ✅ ตรวจครบทุกข้อ** — 1 ไฟล์ · **−157 / +0** (deletion ล้วน)

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §5.25

### 🔴 ตัวเลขในเอกสารเดิมผิด — แก้ตอนลงมือ

เอกสารเขียนว่า "11 เมธอดที่ไม่มี route ชี้มา" พร้อมไล่ชื่อ `updateAcademySetting` ไว้ด้วย
**ตรวจของจริงแล้วผิดทั้งจำนวนและชื่อ:**
- คลาสนี้มี public method **26 ตัว** · มี route ชี้ถึงจริง **11 ตัว** ⇒ **ตายจริง 15 ตัว**
- `updateAcademySetting` **ไม่มีอยู่จริง** — ตัวจริงคือ `updateSettings` ซึ่ง **มี route**
  และเป็น endpoint ที่ SET-S1..S11 ทำงานอยู่บนนั้นทั้งหมด
  ⇒ **ถ้าเชื่อเอกสารแล้วลบตามชื่อ จะลบหัวใจของเมนูนี้ทิ้ง**
- เอกสารตกกลุ่ม `searchAcademies*` ไปทั้ง 5 ตัว

**วิธีที่ใช้หาให้ถูก:** `route:list --json` แล้วกรองด้วย **ชื่อคลาสเต็ม**
— ไม่ใช่ grep จากตาราง `route:list` เพราะคอลัมน์ action ถูกตัดท้ายด้วย `…`
(grep แบบนั้นได้ชื่อครึ่ง ๆ อย่าง `getAllAca` และดึงเมธอดของ `AcademyController` คนละคลาสมาปน)

### 15 เมธอดที่ลบ + ทำไมมันอันตรายถ้าปล่อยไว้

`create_course` · `edit` · `joinAcademy` · `leaveAcademy` · `acceptMember` · `rejectMember` ·
`removeMember` · `updateMembershipFees` · `updateAcademyLogo` · `updateAcademyCover` ·
`searchAcademies` · `searchAcademiesMembers` · `searchAcademiesCourses` ·
`searchAcademiesCourseStudents` · `searchAcademiesCourseTeachers`

- ทั้งหมดเป็นสไตล์ web เก่า (`redirect()->back()`) และ **ไม่มีการตรวจสิทธิ์เลยสักตัว**
- `joinAcademy` / `acceptMember` / `removeMember` แก้สมาชิกภาพผ่าน pivot ด้วยสถานะสตริง
  `'accepted'/'rejected'` ⇒ **ขัดกับ convention จริง** (`academy_members.status` เป็น int · 2 = APPROVED)
- `updateAcademyLogo` เขียนคอลัมน์ `logo` เป็น **ชื่อไฟล์เปล่า** ขณะที่ `updateSettings` เขียนเป็น
  **URL เต็ม** ⇒ สองนิยามในคอลัมน์เดียว **แพตเทิร์นเดียวกับ G22 ที่ SET-S7 เพิ่งปิด**

### หลักฐานที่ Claude รันเอง

- `git diff --stat` = **1 ไฟล์ · −157 / +0** · อ่าน diff ทุกบรรทัด ตรงสเปคเป๊ะ
- นับเมธอดที่เหลือ = **11 พอดี** · 15 ชื่อหายครบ · 11 ชื่อที่ต้องอยู่ครบทุกตัว
- import: `CourseResource` = 0 · `Intervention` = 0 · `Storage`/`User` ยังอยู่และยังมีผู้ใช้จริง
  (`Storage::` 6 จุด · `User` เป็น type hint ของ `getAuthMemberedAcademies`)
  · บรรทัดคอมเมนต์ `Image::make` ใน `store()` คงไว้ตามตั้งใจ
- `php -l` · `pint --test` ผ่าน · `route:list` build ได้ครบ **844 routes**
- `tests/Feature/Academy` **186 passed · 2 incomplete · 0 failed** (เท่าเดิม)
- **`artisan test` ทั้งเรพ: 1,624 passed · 3 incomplete · 8 skipped · 0 failed** (556s)

### สิ่งที่จงใจไม่แตะ

ทางลัด `isSuperAdmin()` ใน `CheckAcademyPermission` ที่ mutation check ของ SET-S10 พบว่าซ้ำกับ
`Academy::isAdmin()` — **เก็บไว้เป็น defense in depth** การตัดออกจะทำให้ middleware ด้านสิทธิ์
ไปพึ่ง internals ของเมธอดอื่นเพียงทางเดียว แลกไม่คุ้มกับการลดโค้ด 3 บรรทัด

---

## 🎉 เมนู #7 (ตั้งค่าโรงเรียน) — ปิดครบทุก step แล้ว

| step | สาระ | สถานะ |
|---|---|---|
| S1 | อุดช่องโหว่สิทธิ์ (G1+G5) | 🟢 |
| S2 | เก็บถาวรแทนการลบ | 🟢 + migrate |
| S3 | รวมคีย์สิทธิ์ให้เหลือชุดเดียว | 🟢 + migrate |
| S4 | โหมดดูอย่างเดียว | 🟢 |
| S5 | ทำให้สวิตช์มีผลจริง | 🟢 + migrate |
| S6 | แท็บระบบและนโยบาย (ปิด G21) | 🟢 |
| S7 | ฟิลด์อัตลักษณ์ (ปิด G22) | 🟢 + migrate |
| S8 | ลบ `name_slug` + ซ่อม redirect | 🟢 + migrate |
| S9 | audit log การแก้ตั้งค่า (ปิด G26–G28) | 🟢 |
| S10 | เทสต์เส้นทางสิทธิ์ | 🟢 |
| S11 | UX เก็บตก + หนี้ `?view=archived` | 🟢 |
| S13 | ล้างเมธอดตาย | 🟢 |
| S12 | รูปเป็น relative path | 🔵 deferred — รอทำพร้อม migration รูปทั้งระบบ |

**เทสต์ของเมนูนี้:** 4 ไฟล์ 35 เคส (`AcademySettingsUpdateTest` 7 · `AcademyIdentityFieldsTest` 11
· `AcademySettingsAuditLogTest` 9 · `AcademySettingsPermissionPathsTest` 8)

### งานที่ค้างหลังปิดเมนู #7

- [ ] **กวาด `avatar`/`profile_photo_url` ที่เหลือ 34 จุด ใน 15 ไฟล์** — สุ่มยิงจริง 4 จุด พัง 3
      (PhotoController · โมดูลบุคลากรทั้งโมดูล · หน้าแอดมินถอนเงิน) · **น่าจะเป็นตัวถัดไป**
- [ ] **G18** — `school-attendances` / `emergency-alerts` / `revenue/support-summary` / `my-role`
      ยังไม่มีด่านสมาชิกภาพและด่าน archived
- [ ] `PublicAcademyController.php` ตก `pint --test` (ของเดิม)
- [ ] **SET-S12** deferred (ดู `.agents/photo-path-migration-plan.md`)
- [x] **push แล้ว** — `origin/main` = `9624b92f` · local กับ remote ตรงกัน (0/0)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean) · **push แล้ว**
- ตอนเริ่ม push `origin/main` อยู่ที่ `0f108b46` (docs ของ SET-S11) อยู่ก่อนแล้ว
  ⇒ รอบนี้ push จริงแค่ 4 commit ท้าย (SET-S10 2 · SET-S13 2) · ไม่มี commit ของใครค้างอยู่ฝั่ง remote (behind = 0)

---

## 2026-09-02 (ต่อ) — เมนู #7 SET-S10: เทสต์เส้นทางสิทธิ์ของหน้าตั้งค่า

### สถานะ: **SET-S10 ✅ ตรวจครบทุกข้อ** — 1 ไฟล์ (เทสต์ใหม่ล้วน · **ไม่แตะโค้ดโปรดักชันเลย**)

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §6 + §8

### ทำไมต้องมี — middleware มีทางปล่อยผ่าน 5 ทาง แต่เทสต์เดิมครอบแค่ 2

`CheckAcademyPermission` ปล่อยผ่านตามลำดับ: superadmin → `Academy::isAdmin()` (เจ้าของ **หรือ**
แถวใน `academy_admins`) → ต้องเป็นสมาชิก `status = 2` → สิทธิ์จาก role → สิทธิ์จากฝ่าย/กลุ่ม
เทสต์เดิม 7 เคสครอบแค่ "เจ้าของแก้ได้" กับ "คนนอกโดน 403"

### 8 เคสใหม่

| เคส | ผลที่คาด |
|---|---|
| role ถือ `settings.manage` (ไม่ใช่เจ้าของ) | 200 + ค่าลงฐานจริง |
| role ถือแค่ `settings.view` | 403 `Insufficient permissions` |
| ถือ `settings.manage` แต่ `status = 1` | 403 `Not a member of this academy` |
| superadmin ที่ไม่มีแถวสมาชิก | 200 |
| แถวใน `academy_admins` โดยไม่มีแถวสมาชิก | 200 |
| **เปิด `settings.manage` ให้ฝ่าย/กลุ่ม** | **403** (settings ไม่อยู่ใน `DEPARTMENT_DELEGABLE_FAMILIES`) |
| **คู่เทียบ: เปิด `students.view` ให้กลุ่มเดียวกัน** | **404** (ผ่านด่านสิทธิ์แล้ว) |
| ไม่มีแถวสมาชิกเลย | 403 `Not a member of this academy` |

คู่ `group settings.manage` ⇒ 403 กับ `group students.view` ⇒ 404 คือหัวใจของรอบนี้ —
ถ้ามีแค่เคสแรกแล้วเขียว จะแยกไม่ออกว่าเขียวเพราะกฎ non-delegable ทำงาน หรือเพราะ
เส้นทางสิทธิ์จากกลุ่มพังทั้งเส้น

### หลักฐานที่ Claude รันเอง

- `php -l` · `pint --test` ผ่าน · `git status` ยืนยันว่า **ไม่มีไฟล์ใน `app/` `routes/` `ui/` ถูกแตะ**
- เทสต์ใหม่ **8 passed · 13 assertions**
- `tests/Feature/Academy` ทั้งโฟลเดอร์ **186 passed · 2 incomplete · 0 failed** (เดิม 178 + ใหม่ 8)
- **mutation check 6 แบบ ⇒ ล้มตรงเคสที่ควรล้ม 5 ใน 6** (คืนไฟล์ครบทุกครั้ง)

### ⚠️ สิ่งที่ mutation check เปิดเผย — โค้ดซ้ำซ้อนของทางลัด superadmin

ถอดทางลัด `isSuperAdmin()` ออกจาก middleware **อย่างเดียวแล้วเทสต์ยังเขียว**
เพราะ `Academy::isAdmin()` เช็ค `isSuperAdmin()` ซ้ำอยู่แล้ว (`Academy.php:175`)
ต้องถอดทั้งสองที่พร้อมกันถึงล้ม ⇒ เทสต์พิสูจน์ได้แค่ "superadmin เข้าได้" ไม่ได้พิสูจน์ว่าเข้าทางไหน
**บันทึกไว้ตามจริง ไม่ได้แก้ในรอบนี้** (S10 คือรอบเติมเทสต์ ไม่ใช่รอบแก้โค้ด) — เป็นของกินคู่กับ SET-S13

**Claude แก้เองหลัง agy 1 จุด:** เคส `settings.view` กับเคส group เดิม assert แค่ status 403
ซึ่งเขียวได้ด้วยเหตุผลผิด ๆ (ตกที่ด่านสมาชิกภาพแทนด่านสิทธิ์) จึงเพิ่ม assert ข้อความให้ทั้งคู่

### งานที่ค้าง

- [x] commit แล้ว 2 ชุด (`SET-S10` test + docs) — **ยังไม่ push**
- [ ] **SET-S13** (ตัวสุดท้ายของเมนู #7) — ลบ 11 เมธอดตายใน `AcademyController` +
      พิจารณาทางลัด superadmin ที่ซ้ำซ้อนใน `CheckAcademyPermission` ไปพร้อมกัน
- [ ] **กวาด `avatar`/`profile_photo_url` ที่เหลือ 34 จุด ใน 15 ไฟล์** (งานแยก)
- [ ] **G18** (ยกมา) · `PublicAcademyController` ตก `pint --test` (ของเดิม)
- [ ] **SET-S12** ยัง deferred (รูปโลโก้/ปกเป็น relative path — รอทำพร้อม migration รูปทั้งระบบ)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean) · **ยังไม่ push**
- สะสมบน `main`: SET-S7 6 · SET-S9 4 · รอบเก็บงาน 3 · SET-S11 3 · SET-S10 2

---

## 2026-09-02 (ต่อ) — เมนู #7 SET-S11: UX เก็บตกของหน้าตั้งค่า + หนี้ `?view=archived`

### สถานะ: **SET-S11 ✅ ตรวจครบทุกข้อ รวมตรวจด้วยตาบนเบราว์เซอร์จริงที่ 375px** — 2 ไฟล์ · **+128 / −0**

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §5.23–5.24

### G12 มี 3 ข้อ แต่ข้อหนึ่งทำไปแล้วตั้งแต่ SET-S4

`settings.vue:179` มี `if (isOwner.value) base.push({ id: 'danger', ... })` + `watch(tabs)` ที่เด้ง
`activeTab` กลับแท็บแรกอยู่แล้ว ⇒ **"ซ่อนแท็บโซนอันตราย" ไม่ต้องทำซ้ำ** (สั่งห้าม agy แตะในสเปค)

### สิ่งที่ปิดจริงรอบนี้

| # | ปัญหา | แก้ยังไง |
|---|---|---|
| 1 | ไม่เตือนตอนออกจากหน้าโดยยังไม่บันทึก | `isDirty` จาก**สแนปช็อต canonical** (เรียงคีย์ทุกชั้น + ตัดลิงก์โซเชียลที่ว่างทิ้ง) + `onBeforeRouteLeave` + `beforeunload` ตามแพตเทิร์นที่ `profile/[id]/settings.vue` ใช้อยู่แล้ว |
| 2 | บันทึกแล้วไม่ refresh | `academy.value = response.academy` + `populateForm()` + ล้าง `avatarFile`/`coverFile` **ก่อน**บล็อก redirect ของ SET-S8 |
| 3 | `?view=archived` ไม่ refetch (หนี้ S2) | `switchView('archived')` ยิง `fetchArchivedAcademies()` |

**จุดที่ต้องระวังและเขียนกำกับไว้:** ห้ามเตือนระหว่าง `isSaving` ไม่งั้นจะไปบล็อก redirect หลัง
เปลี่ยนชื่อของ SET-S8 · และสแนปช็อตต้องตัดคีย์โซเชียลที่ว่าง ไม่งั้นพิมพ์แล้วลบจนว่าง = "มีการแก้ไข"

### หลักฐาน — รอบนี้ได้ใช้หนี้ "ตรวจด้วยตา" ที่ค้างมาตั้งแต่ SET-S4

ผู้ใช้ล็อกอินให้ในแพเนลเบราว์เซอร์ (เบราว์เซอร์ของ Claude แยกจาก Chrome ของผู้ใช้ ไม่มี session
และ Claude กรอกรหัสผ่านแทนไม่ได้)

- **A. พิมพ์ลิงก์ facebook แล้วลบจนว่าง → กดออกจากหน้า** ⇒ **confirm 0 ครั้ง** ออกได้ปกติ
- **B. `?view=archived` เปลี่ยน query โดยหน้าไม่ remount** (ดัก `window.fetch`)
  ⇒ ยิง `GET /api/academies/archived` **1 ครั้งพอดี** (เดิมไม่ยิงเลย)
- **C. แก้ `slogan` แล้วกดออก** ⇒ เรียก confirm ด้วยข้อความ
  **"คุณมีการเปลี่ยนแปลงที่ยังไม่ได้บันทึก ต้องการออกจากหน้านี้หรือไม่?"** และ **ค้างหน้าเดิมจริง**
- **D. เพิ่งกด "บันทึก" สำเร็จแล้วกดออกทันที** ⇒ **confirm 0 ครั้ง** (สแนปช็อตถูกรีเซ็ต)
- **E. ของแถม — พิสูจน์ SET-S9 ผ่าน UI จริง:** กดบันทึกจริงพร้อมลิงก์ facebook
  ⇒ ได้ log **1 แถวพอดี** `settings_update` · **`user_id=1`** · diff คีย์เดียว `social_media_links`
  ⇒ **ยืนยันว่า `user_id=NULL` ที่เจอตอน S9 เป็นข้อจำกัดของ harness ไม่ใช่บั๊กของโค้ด**
- **375px:** `document.scrollWidth = 375 = innerWidth` ไม่มีล้นแนวนอน · แท็บครบ 6 ตัว
- **ล้างข้อมูลทดสอบครบ:** `social_media_links` กลับเป็น NULL · slogan เดิม · ลบ log ทดสอบ 1 แถว
  · `member_activity_logs` ของ academy 1 กลับมาที่ 3 แถว · `privacy=public`
- SFC compile 2 ไฟล์ OK · `git diff --stat` = **+128 / −0** ไม่มีบรรทัด `-` เลย

### สิ่งที่ยังไม่ได้ตรวจ

- ตรวจที่ 375px จุดเดียว (768/1280px ไม่ได้ตรวจรอบนี้ — ไม่มี markup ใหม่)
- `npm run build` — **ผู้ใช้รันเอง**

### งานที่ค้าง

- [x] commit แล้ว 2 ชุด (`SET-S11` feat + fix) — **ยังไม่ push**
- [ ] **กวาด `avatar`/`profile_photo_url` ที่เหลือ 34 จุด ใน 15 ไฟล์** (งานแยก)
- [ ] **G18** (ยกมา) · `PublicAcademyController` ตก `pint --test` (ของเดิม)
- [ ] ตัวถัดไปตามลำดับ: S1→S3→S4→S5→S2→S8→S6→S7→S9→**S11**→S10 ⇒ **SET-S10**
      (เติมเทสต์ที่ยังขาด: role ที่ถือ `settings.manage` ต้องผ่าน · สมาชิกที่ไม่ใช่ APPROVED ต้องถูกปฏิเสธ
      · superadmin · สิทธิ์จากฝ่าย/กลุ่ม) · แล้วเหลือ **SET-S13** (ลบ 11 เมธอดตายใน `AcademyController`)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean) · **ยังไม่ push**
- สะสมบน `main`: SET-S7 6 · SET-S9 4 · รอบเก็บงาน 3 · SET-S11 3

---

## 2026-09-02 (ต่อ) — เก็บงานค้าง 2 ตัวก่อนไป SET-S11

### สถานะ: **✅ ตรวจครบทุกข้อ** — 4 ไฟล์ (แก้ 2 · เทสต์ใหม่ 2) · commit แล้ว 2 ชุด

### G29 — ประวัติกิจกรรมสมาชิกไม่มีด่านสิทธิ์เลย

ทั้ง 3 เส้นใต้ `{academy}/activity-log` มีแค่ `auth:api` และใน controller ก็ไม่มีการตรวจสิทธิ์
สักบรรทัด ⇒ ใครล็อกอินก็อ่านประวัติของโรงเรียนใดก็ได้ (มี `guardian_sensitive_view` +
old/new values ของสมาชิกอยู่ในนั้น)

**แก้:** `academy.permission:members.view,reports.view` ที่ระดับ prefix
รับสองคีย์เพราะเมนูแอดมินโชว์ลิงก์นี้ด้วย `can('reports.view')` อยู่แล้ว
(`admin.vue:256`) — ถ้าใส่แค่ `members.view` คนที่เห็นเมนูจะกดแล้วโดน 403 (บทเรียนจาก G21)
· เส้น `activity-log/actions` ไม่มี `{academy}` ให้ผูกและคืนแค่รายชื่อ action จึงคง `auth:api`

**mutation check:** ถอด middleware ⇒ คนนอกได้ **200** ⇒ รูรั่วมีจริง

### `/api/notifications/recent` 500 ทุกหน้า

`sender:id,name,avatar` — `avatar` เป็น **accessor** ของ User (อ่านจาก `profile_photo_path`)
ไม่ใช่คอลัมน์ · **ทั้งฐานไม่มีตารางไหนมีคอลัมน์ `avatar` เลย** (`information_schema` ⇒ 0 แถว)
ในฐาน dev มี notifications 4,642 แถว มี sender 4,622 ⇒ พังแทบทุกครั้งที่โหลดหน้าไหนก็ตาม

**แก้:** select `profile_photo_path` — คีย์ `avatar` และ `profile_photo_url` ยังมาครบจาก
`$appends` ของ User ⇒ frontend ไม่ต้องแก้ (ยืนยันบน MySQL: `sender.avatar` = URL รูปจริง)

### 🔴 กับดักใหญ่ของรอบนี้ — SQLite ไม่ฟ้องเมื่อ select คอลัมน์ที่ไม่มีอยู่

ใส่ `'avatar'` กลับไปแล้ว `NotificationRecentTest` **ยังเขียว** บน SQLite ทั้งที่ MySQL ตอบ 500
⇒ การ assert แค่ status code จับ regression คลาสนี้ไม่ได้เลย
**เทสต์จึง assert ว่า `profile_photo_path` อยู่ใน payload ของ sender** ซึ่งเป็นด่านเดียวที่จับได้
(mutation check ยืนยันแล้วว่าล้ม) · บันทึกเป็น instance ที่ 8 ใน memory `tests-sqlite-vs-mysql`

### 🔴 บั๊กเดียวกันยังเหลืออีก 34 จุด ใน 15 ไฟล์ (งานแยก ยังไม่แตะ)

สุ่มยิงจริง 4 จุด **พัง 3**: `Photo::with('user:id,name,username,avatar')` ·
`StaffProfile::with('user:id,name,avatar')` (ทั้งโมดูลบุคลากร) ·
`WalletTransaction::with('user:id,name,avatar')` (หน้าแอดมินถอนเงิน)

กระจายอยู่ที่ `PhotoController` 6 · `AlbumController` 5 · `TypingRaceController` 4 ·
`Staff`/`StaffAttendance`/`Payroll` 6 · `InstructorDashboard` 3 · `AdminWalletService` 2 ·
`AcademyClaimService`/`CourseClaimService` 2 · `GameScore`/`TypingClassroom`/`TypingTournament`/
`CoursePostShare`/`CourseReport` ที่เหลือ
· บางจุดยังใส่ `profile_photo_url` (accessor) ลงใน select ด้วย

### หลักฐานที่ Claude รันเอง

- `php -l` 2 ไฟล์ · `pint --test` ผ่านทั้ง 4 ไฟล์ · `grep -c avatar NotificationController` = **0**
- `route:list --path=activity-log` — 3 เส้นใต้ `{academy}` ติด `members.view,reports.view` ครบ ·
  เส้น `actions` ยังเป็น `auth:api` ตามตั้งใจ
- **ยิงจริงบน MySQL:** query ใหม่ผ่าน · `sender.avatar` = URL รูปจริงจาก `$appends`
- เทสต์ใหม่ **7 passed** (guards 6 + notification 1) · `tests/Feature/Academy` **178 passed ·
  2 incomplete · 0 failed** (เดิม 172 + ใหม่ 6)
- **mutation check 2 แบบ ⇒ ล้มตรงเคสที่ควรล้มทั้งคู่** · คืนไฟล์ครบ

### ⚠️ ความผิดพลาดของ Claude ในรอบนี้ (บันทึกไว้ตามจริง)

ตอนจะเช็คว่า schema ฝั่งเทสต์มีคอลัมน์ `avatar` ไหม ผมสั่ง `Artisan::call('migrate', ...)`
ใน tinker โดยคิดว่า `--database=sqlite` จะเปลี่ยน connection ให้ — **มันยิงไปที่ MySQL**
แล้วตายที่ `telescope_entries already exists` · ตรวจแล้วว่า **ไม่มี migration ไหนถูกรัน**
(`max(batch)` ยังเป็น 134 = คู่ของ SET-S7 ไม่มี batch ใหม่) ⇒ ฐานไม่ถูกแตะ
บทเรียน: อย่าเรียก `migrate` เพื่อสำรวจ schema — เขียนเทสต์ชั่วคราวที่ `Schema::hasColumn()` แทน

### งานที่ค้างหลังรอบนี้

- [x] G29 ✅ · [x] `/notifications/recent` ✅
- [ ] **กวาด `avatar`/`profile_photo_url` ที่เหลือ 34 จุด ใน 15 ไฟล์** (งานแยก ควรมีรอบตรวจของตัวเอง)
- [ ] **G18** (ยกมา) · **หนี้ตรวจด้วยตา SET-S4** (ยกมา) · `PublicAcademyController` ตก `pint --test`
- [ ] ตัวถัดไป: **SET-S11** (UX เก็บตก G12 + `?view=archived` ที่ยกมาจาก S2)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean) · **ยังไม่ push**
- สะสมบน `main`: 6 commit ของ SET-S7 + 4 ของ SET-S9 + 2 ของรอบเก็บงานนี้

---

## 2026-09-02 — เมนู #7 SET-S9: ประวัติการแก้ตั้งค่า + ปิดรูรั่ว audit-log ของโรงเรียน

### สถานะ: **SET-S9 ✅ ตรวจครบทุกข้อ** — 8 ไฟล์ (แก้ 6 · ใหม่ 2) · **ไม่มี migration** · **commit แล้ว 4 ชุด**

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §5.19–5.22

### 🔴 G11 เขียนไว้ผิดครึ่งหนึ่ง — แก้ข้อสรุปตั้งแต่ตอน audit

"ไม่มี audit log" **ไม่จริงสำหรับตาราง `academies`** — `Academy` ใช้ trait `Auditable` อยู่แล้ว
(`app/Models/Academy.php:17`) ⇒ ทุก `$academy->save()` เขียน `audit_logs` พร้อม before/after
ในฐาน dev มี **25,245 แถว** · entity `Academy` **144 แถว** ทั้งหมด `url=/api/academies/1/settings`
และเมนู #6 ผู้ปกครองไม่ได้ใช้ `AuditLogService` อย่างที่ G11 เขียน — ใช้ `MemberActivityLog`
ผ่าน `GuardianAuditLogger`

### สิ่งที่ปิดจริงในรอบนี้

| gap | เรื่อง | หลักฐาน |
|---|---|---|
| **G26** | `AcademySetting` ไม่ถูก audit เลย | flip `privacy` แล้ว save บน MySQL ⇒ `audit_logs` **delta 0** · และถ้าไม่แตะชื่อโรงเรียน `$academy->isDirty()`=false ⇒ ทั้งการกดบันทึกไม่มี log สักแถว |
| **G27** | endpoint อ่าน audit log ตอบ 500 ทั้งระบบ **9 route** | `user:id,first_name,last_name,avatar` แต่ `users` มีแค่ `name`/`profile_photo_path` · ยิงจริงได้ `500 Unknown column 'first_name'` · ผิด 5 จุดในไฟล์เดียว |
| **G28** | `GET /academies/{academy}/audit-logs` คืน `audit_logs` ทั้งแพลตฟอร์ม | middleware แค่ `auth:api` · controller ไม่แตะ `{academy}` เลย · ในตารางมี Student 5,768 · StudentCard 3,995 · WalletTransaction 505 พร้อม IP ⇒ **รูรั่วที่ถูกบั๊ก G27 บังไว้** ต้องแก้คู่กัน |

**ผลพลอยได้:** `SchoolAuditLogTab` บนหน้า `admin/classrooms` เรียก endpoint ที่ 500 อยู่
⇒ โชว์ "ไม่พบประวัติการแก้ไข" มาตลอดทั้งที่ในฐานมีข้อมูล — ตอนนี้ใช้ได้จริงแล้ว

### การตัดสินใจของเจ้าของโปรเจค (D19–D22)

- **D19** ประวัติการแก้ตั้งค่าเก็บที่ **`member_activity_logs`** (มี `academy_id` + มีหน้าจอที่ใช้งานได้จริง
  ที่ `/admin/activity-log`) ไม่ใช่ `audit_logs` ⇒ ไม่เป็น log ที่ไม่มีที่แสดง
- **D20** เก็บ **เฉพาะ diff ของช่องที่เปลี่ยน** · ไม่มีอะไรเปลี่ยน = ไม่เขียนแถว
- **D21** ซ่อม G27 + ปิด G28 ในชุดเดียวกัน · ลบ route `index` ที่ไม่มีผู้ใช้ทิ้ง · รัด `/entity`
- **D22** สิทธิ์อ่านประวัติการแก้ตั้งค่า = `settings.view` ขึ้นไป

### 🔴 กับดักของรอบนี้ (Claude แก้เอง 2 จุด — ดู §5.22)

1. **diff หลอกจาก "สตริงจากฟอร์ม" vs "int จากฐาน"** — `established_year` เป็น `smallint` และ
   ไม่มีใน `$casts` ⇒ `from DB: integer 2510` แต่ `after fill: string '2510'`
   ⇒ `PHANTOM DIFF KEYS: ["established_year"]` ทุกครั้งที่กดบันทึกโดยไม่แตะปี
   **แก้:** snapshot ฝั่ง "หลัง" อ่านกลับจากฐานด้วย `fresh()` + `normalize()` เรียงคีย์ array ทุกชั้น
2. **เมธอดเดียวถูกใช้จากสอง route** — `getEntityLogs` ถูกชี้จากทั้งเส้นโรงเรียนและ
   `api/admin/audit-logs/entity` · พอเติมพารามิเตอร์ `Academy $academy` เส้นแอดมินไม่มี `{academy}`
   ให้ผูก ⇒ Laravel สร้าง Academy เปล่า ⇒ **404 ทุกครั้ง**
   **แก้:** แยก `adminEntityLogs()` ให้เส้นแอดมิน · ยืนยันด้วย `route:list` ว่าชี้คนละเมธอด

### หลักฐานที่ Claude รันเอง (ไม่มีตัวเลขไหนที่เชื่อรายงาน agy)

- `php -l` 5 ไฟล์ · `pint --test` ผ่านทั้งชุด (รวม `routes/admin/admin.php`)
- **ยิงจริงบน MySQL:** เปลี่ยนเฉพาะ `privacy` ⇒ 1 แถว `diff keys = ["settings.privacy"]` ·
  กดซ้ำค่าเดิม ⇒ **0 แถว** · slogan+privacy ⇒ `["slogan","settings.privacy"]` ·
  `icon=mdi:cog-outline` `color=indigo` (สีที่หน้า activity-log map ได้จริง)
- **ล้างข้อมูลทดสอบครบ** — privacy=public · established_year=NULL · slogan เดิม · ลบ log ทดสอบ 3 แถว
- `route:list` — เส้น index หายจริง · `/entity` ติด `academy.permission:students.view` จริง
- eager-load 25,245 แถวด้วยคอลัมน์ใหม่ ⇒ โหลดผ่าน คืนชื่อผู้ใช้จริง
- เทสต์: `AcademySettingsAuditLogTest` **9 passed · 26 assertions** ·
  `tests/Feature/Academy` ทั้งโฟลเดอร์ **172 passed · 2 incomplete · 0 failed** (เดิม 163 + ใหม่ 9)
- **mutation check 5 แบบ** ⇒ **ล้มตรงเคสที่ควรล้มทั้ง 5** · คืนไฟล์ครบ diffstat เท่าเดิม รันซ้ำเขียว

### สิ่งที่ยังไม่ได้ตรวจ

- ยังไม่เปิดหน้า `/admin/activity-log` บนเบราว์เซอร์จริงเพื่อดูแถว `settings_update`
  (รอบนี้ไม่มีการแก้ markup — ฝั่ง UI แตะแค่ลบฟังก์ชันที่ไม่มีผู้เรียกออกจาก composable)
- `npm run build` — **ผู้ใช้รันเอง** (แตะ `ui/` 1 ไฟล์)

### งานที่ค้าง (TODO)

- [x] commit แล้ว 4 ชุด (`SET-S9/1`–`/3` + docs) — **ยังไม่ push**
- [x] **G29** — ปิดแล้ว (ดูหัวข้อ 2026-09-02 ต่อ) · เดิม: `MemberActivityLogController` ทั้ง 4 route มีแค่ `auth:api`
      และหน้า `admin/activity-log/index.vue` ไม่มี `definePageMeta` กัน ⇒ ใครล็อกอินก็อ่าน
      ประวัติกิจกรรมสมาชิกของโรงเรียนใดก็ได้ (มี `guardian_sensitive_view` อยู่ในนั้น) — ญาติของ G18
- [ ] **G18** (ยกมา) — `school-attendances` / `emergency-alerts` / `revenue/support-summary` / `my-role`
      ยังไม่มีด่านสมาชิกภาพและด่าน archived
- [ ] **หนี้ตรวจด้วยตา SET-S4** (ยกมา) · **UX `?view=archived` ของ SET-S2** (ยกมา → SET-S11)
- [ ] `PublicAcademyController.php` ตก `pint --test` (ของเดิม)
- [ ] **บั๊กนอกขอบเขต:** `/api/notifications/recent` 500 ทุกหน้า (`users.avatar` ไม่มีจริง) —
      **ต้นตอเดียวกับ G27 ที่เพิ่งปิด** เหลือแค่จุดนี้
- [ ] ตัวถัดไปตามลำดับ: S1→S3→S4→S5→S2→S8→S6→S7→**S9**→S11→S10 ⇒ **SET-S11** (UX เก็บตก G12)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean)
- Push: **ยังไม่ push** — สะสม 6 commit ของ SET-S7 + 4 commit ของ SET-S9 บน `main`

---

## 2026-09-01 — เมนู #7 SET-S7: ฟิลด์อัตลักษณ์โรงเรียน + ล็อกชนิดของช่อง "ผู้อำนวยการ"

### สถานะ: **SET-S7 ✅ ตรวจครบทุกข้อ** — 9 ไฟล์ (แก้ 6 · ใหม่ 3) · **migrate บน dev แล้ว (ทั้ง up และ down)**

เอกสารหลัก: [`.agents/school-admin/07-settings.md`](school-admin/07-settings.md) §5.15–5.18

### สิ่งที่ปิด — 5 ฟิลด์ที่โชว์บนหน้าสาธารณะมาตลอดแต่แก้ไม่ได้เลย

| ฟิลด์ | แสดงที่ไหน | เดิมตั้งค่ายังไง | ตอนนี้ |
|---|---|---|---|
| `slogan` | การ์ดโรงเรียน · หน้าโปรไฟล์ · การ์ดคำเชิญ · ปุ่มแชร์ | เฉพาะตอน**สร้าง**โรงเรียน แล้วแก้ไม่ได้อีก | แท็บ "ข้อมูลทั่วไป" |
| `type` | 3 จุด + เป็น**ตัวกรอง**ในหน้า `/academies` | ไม่ได้เลย | select จากแคตตาล็อกปิด 4 ค่า |
| `established_year` | หน้าโรงเรียน 2 จุด | ไม่ได้เลย | ช่องตัวเลข **พ.ศ.** (2400–ปีปัจจุบัน) |
| `director` | การ์ด "ผู้อำนวยการ" 2 จุด | ไม่ได้เลย (ตั้งครั้งเดียวตอนสร้าง = คนสร้าง) | ช่องค้นหาสมาชิก APPROVED |
| `social_media_links` | **ไม่มีที่แสดงเลย** | ไม่ได้เลย | 6 ช่อง + แถวไอคอนบนหน้าโรงเรียน |

### G22 — ช่อง `director` มีสองนิยามในคอลัมน์เดียว (+ การแก้ข้อมูลที่ผมสรุปผิดตอน audit)

`AcademyResource:73` อ่าน `director` เป็น **user id** (`new UserResource(User::find(...))`) และหน้าโรงเรียน
ใช้เป็นอ็อบเจกต์ (`director.name/.avatar`) แต่คอลัมน์เป็น **varchar(255)** และ
`PUT /api/admin/academies/{id}` validate ว่า `'director' => nullable|string|max:255`
⇒ **แอดมินแพลตฟอร์มพิมพ์ "นายสมชาย" ลงไปได้** แล้วการ์ดผอ.หายเงียบ ๆ
+ `User::find('นายสมชาย')` คือ query สตริงเทียบ primary key int ที่ไม่มีวันเจอ

> ⚠️ **ผมสรุปผิดตอน audit แล้วแก้ระหว่างทาง:** ตอนแรกเขียนว่าเคสนี้ทำให้ `GET /api/academies/{name}`
> ตอบ **500** (TypeError จาก `method_exists(null, ...)`) — **ไม่จริง**
> TypeError นั้นเกิดเฉพาะตอนเรียก `(new UserResource(null))->toArray()` **ตรง ๆ** ใน tinker
> เมื่อซ้อนใน `AcademyResource` แล้วให้ framework serialize จริง Laravel แปลงเป็น `null` ให้เอง
> **ทดสอบซ้ำบน MySQL ด้วยโค้ดเวอร์ชันก่อนแก้** ทั้ง `'999999'` / `'ผอ.สมชาย'` / `''` ⇒ ปกติทั้งสามเคส
> และ **mutation check** ยืนยัน: ถอด null-guard ออก **ไม่มีเทสต์ไหนล้ม**
> ⇒ null-guard เป็นการกันไว้ ไม่ใช่การปิดช่อง 500 · บั๊กจริงคือสองประตูเขียนคนละชนิด ซึ่งปิดครบแล้ว

### การตัดสินใจของเจ้าของโปรเจค (D15–D18)

- **D15** `director` = เลือกจาก**สมาชิก APPROVED** (หรือเจ้าของโรงเรียนที่อาจไม่มีแถวสมาชิก)
  · ไม่ใช่ dropdown เพราะโรงเรียนเดียวมีสมาชิก 3,063 แถว (APPROVED 2,614) ⇒ ใช้ช่องค้นหา
- **D16** `established_year` เก็บเป็น **พ.ศ.** · หน้าเว็บแสดง "ก่อตั้ง พ.ศ. 2510 (1967)"
- **D17** `social_media_links` เป็น **JSON แคตตาล็อกปิด 6 ช่อง** + ต้องโชว์บนหน้าโรงเรียนด้วย
  (ตั้งค่าได้แต่ไม่มีที่แสดง = สวิตช์หลอกอีกตัว แบบเดียวกับที่ S5/S6 เพิ่งไล่ปิด)
- **D18** `approval_flow` **ลบทิ้ง** — dead column ไม่มีผู้อ่านทั้ง `app/` และ `ui/`

### 🔴 กับดักของรอบนี้ — "รูปโปรไฟล์" มีสองชื่อคีย์ในระบบเดียวกัน

สเปคสั่งให้ช่องค้นหาผอ.อ่าน `m.user.avatar` (เพราะการ์ดผอ.ใช้ `academy.director.avatar`)
แต่ `/members/search` ใช้ `AcademyMemberResource` ซึ่งส่ง **`profile_photo_url` เท่านั้น ไม่มีคีย์ `avatar`**
(ต่างจาก `UserResource` ที่ส่งทั้งคู่) ⇒ ถ้าปล่อยไว้ รายการค้นหาจะขึ้นไอคอนสำรองตลอด
**Claude แก้เอง** หลังยิง endpoint จริงแล้วพิมพ์ `array_keys($first['user'])` ออกมาดู

**ของแถม (ไม่ใช่ของ S7):** `GET /api/notifications/recent` ตอบ **500 ทุกครั้งที่โหลดหน้าไหนก็ตาม**
— `Unknown column 'avatar' in 'field list'` (`select id, name, avatar from users`) **ต้นตอเดียวกันเป๊ะ**
⇒ เปิดเป็นงานแยกไว้แล้ว

### หลักฐานที่ Claude รันเอง (ไม่มีตัวเลขไหนที่เชื่อรายงาน agy)

- `php -l` 5 ไฟล์ · `pint --test` ผ่าน · SFC 2 ไฟล์คอมไพล์ผ่าน
- **migration บน MySQL จริง:** `migrate` → `social_media_links` เป็น `json` · `approval_flow` หาย
  → `migrate:rollback --step=2` → คืนเป็น `varchar(255)` + `approval_flow varchar(191) default 'single'`
  → `migrate` อีกรอบ ⇒ **down() ใช้ได้จริง ไม่ใช่ down() หลอก**
- **ยิง API จริงบน MySQL** (dispatch ผ่าน HTTP kernel พร้อม JWT ของเจ้าของ): เขียนครบ 5 ฟิลด์ 200 ·
  `type` นอกแคตตาล็อก 422 · ปี ค.ศ. 1967 → 422 · director ที่ไม่มีในระบบ/สมาชิกที่ยังไม่ APPROVED → 422 ·
  director APPROVED → 200 · คีย์โซเชียลนอกแคตตาล็อก 422 · ค่าที่ไม่ใช่ URL 422 · ล้างทุกช่อง ⇒ เก็บ `[]`
- **พิสูจน์ G22 ทั้งก่อนและหลังแก้:** ตั้ง `director` เป็น `'999999'` / `'ผอ.สมชาย'` / `''`
  แล้ว serialize resource ผ่าน HTTP จริง ⇒ **ทั้งสองเวอร์ชันได้ `director: null` ไม่ throw**
  (นี่คือหลักฐานที่ทำให้ต้องแก้ข้อสรุปเรื่อง 500 — ดูกรอบเตือนด้านบน)
- **เบราว์เซอร์จริงที่ 375px** (ทั้งหน้าโรงเรียนและหน้าตั้งค่า):
  · About card ขึ้น "ก่อตั้ง พ.ศ. 2510 (1967)" + หัวข้อ "ผู้อำนวยการ" ภาษาไทย
  · ไอคอนโซเชียล 3 อัน ขนาด **44×44** · `rel="noopener noreferrer"` · `target="_blank"`
  · การ์ดทั้งสองชุด (มือถือ + aside) render ครบ · `document.scrollWidth === 375` ไม่มีล้นแนวนอน
  · หน้าตั้งค่า: select 5 ตัวเลือก · ปี min=2400 max=2569 · 6 ช่องโซเชียล · ชิปผอ.ปุ่มลบสูง 44px
  · **ค้นหาผอ.จริง** พิมพ์ "นายอ" ⇒ 10 ผลลัพธ์ แถวสูง 60px กดเลือกแล้วชิปเปลี่ยนจริง
  · **กดบันทึกผ่านฟอร์มจริง (multipart)** ⇒ "สำเร็จ" และฐานได้ครบทั้ง slogan/ปี/tiktok ที่เพิ่งกรอก
  · **ล้างข้อมูลทดสอบครบ** — คืน slogan เดิม · type/ปี/social เป็น NULL · director กลับเป็น `'1'`
- **mutation check 5 แบบ** — ถอด `Rule::in` ของ type · เปลี่ยนขอบปีเป็น ค.ศ. · ถอด closure กันคีย์โซเชียล ·
  ถอดกฎสมาชิกภาพของ director ⇒ **ล้มตรงเคสที่ควรล้มทั้ง 4** · ส่วนการถอด null-guard ของ director
  **ไม่ทำให้เทสต์ไหนล้ม** ⇒ บันทึกไว้ตามจริง (ดูกรอบเตือน G22) · คืนไฟล์ครบ diffstat กลับมาเท่าเดิม
- เทสต์: `AcademyIdentityFieldsTest` **11 passed · 49 assertions** · `tests/Feature/Academy` ทั้งโฟลเดอร์ **163 passed · 2 incomplete · 0 failed** (เดิม 152 + ใหม่ 11)

### สิ่งที่ยังไม่ได้ตรวจ

- หน้าโรงเรียนตรวจที่ 375px จุดเดียว (768/1280px ตรวจเฉพาะหน้าตั้งค่า — ผ่านทั้งคู่ ไม่มีล้นแนวนอน)
- ไม่ได้ทดสอบ `PUT /api/admin/academies/{id}` ของจริง (แก้กฎ validate ให้แล้ว แต่ยังไม่มีเทสต์คุม)
- `npm run build` — **ผู้ใช้รันเอง** (แตะ `ui/` 2 ไฟล์)

### งานที่ค้าง (TODO)

- [x] commit แล้ว 6 ชุด (`SET-S7/1`–`/5` + docs) — **ยังไม่ push**
- [ ] **G18** (ยกมา) — `school-attendances` / `emergency-alerts` / `revenue/support-summary` / `my-role`
      ยังไม่มีด่านสมาชิกภาพและด่าน archived
- [ ] **หนี้ตรวจด้วยตา SET-S4** (ยกมา) · **UX `?view=archived` ของ SET-S2** (ยกมา → SET-S11)
- [ ] `PublicAcademyController.php` ตก `pint --test` (ของเดิม ไม่ได้แตะรอบนี้)
- [ ] **บั๊กใหม่นอกขอบเขต:** `/api/notifications/recent` 500 ทุกหน้า (`users.avatar` ไม่มีจริง)
- [ ] ตัวถัดไปตามลำดับ: S1→S3→S4→S5→S2→S8→S6→**S7**→S9→S11→S10 ⇒ **SET-S9** (audit log การแก้ตั้งค่า)

### Branch / Git State

- Branch: `main` · Uncommitted: ไม่มี (clean)
- Push: **ยังไม่ push** — สะสม 6 commit ของ SET-S7 บน `main`

---

## 📦 บันทึกช่วงก่อน 2026-09 (มิ.ย.–ส.ค. 2026) — ย้ายไป archive แล้ว

entry ทั้งหมดของช่วง **2026-06 → 2026-08-31** (Inertia cleanup · ระบบผู้ปกครอง G-S · กีฬาสี S-S · เลือกตั้ง · ตั้งค่าโรงเรียน SET-S · เมนู #6/#7/#9 ฯลฯ) ย้ายไป [`worklog-archive-before-2026-09.md`](worklog-archive-before-2026-09.md) แล้ว — เนื้อหาเดิมครบ · งานโค้ดเข้า main หมดแล้วตาม §สถานะ git ด้านบน

🔸 **งานค้าง owner-gated ที่บันทึกไว้ช่วงนั้น (ณ ส.ค. · ยืนยันสถานะปัจจุบันจากที่นี่ไม่ได้):**
- prod ยังไม่ได้รัน migration ของระบบผู้ปกครอง/ตั้งค่าหลายตัว (drop `student_guardians` · drop `name_slug` · `archived_at` · `guardian_account_requests` ฯลฯ) — ก่อนรันให้ `mysqldump` ก่อนเสมอ
- `php artisan guardians:backfill --force` ยังไม่รันบน prod (dry-run คาดได้ guardians ~4,504 · links ~4,999) — รายละเอียดเต็มดูในไฟล์ archive

---

## 2026-09-07 — ดาวน์โหลดข้อสอบ + รื้อ layout คอลัมน์เนื้อหา

### งานที่ทำ
- **ดาวน์โหลดข้อสอบเป็นไฟล์ .xlsx** (ทั้งข้อสอบประจำบทเรียนและข้อสอบในรายวิชา) — คู่กับฟีเจอร์อัปโหลดที่มีอยู่แล้ว
  - `app/Services/Export/QuestionExportService.php` + `QuestionExportController.php` (ไฟล์ใหม่)
  - หัวคอลัมน์ดึงจาก `QuestionImportService::HEADERS` ตัวเดียวกับแบบฟอร์มอัปโหลด กันสองฝั่ง drift
  - route: `GET /lessons/{lesson}/questions/export` และ `GET /courses/{course}/quizzes/{quiz}/questions/export`
    ทั้งคู่ต้องประกาศ **ก่อน** `Route::resource(...questions)` ไม่งั้นโดน `questions/{question}` กิน
  - ฝั่ง UI: ปุ่ม "ดาวน์โหลดข้อสอบ" ใน `LessonQuizSection.vue` และหน้าแก้ไขแบบทดสอบ
- **แก้บั๊กชื่อไฟล์ตอนดาวน์โหลด (มีมาก่อนหน้านี้ กระทบใบประกาศฯ + รายงานรายวิชาด้วย)**
  - `config/cors.php` ไม่ได้ expose `Content-Disposition` เบราว์เซอร์จึงอ่าน header ข้าม origin ไม่ได้
    ไฟล์ที่ดาวน์โหลดทุกไฟล์เลยชื่อ `download` ไม่มีนามสกุล
  - `useApi.getBlob` หยิบ `filename=` ตัวแรกซึ่งเป็น ASCII fallback ที่ `Str::ascii()` โยนตัวอักษรไทยทิ้งหมด
    เปลี่ยนเป็นอ่าน `filename*=` (RFC 5987) ก่อน
- **การ์ดผลการสอบของนักเรียน** — มือถือแสดงเป็นรายการแทนตาราง (ความสูงต่อคน 353px -> 88px),
  ลบกล่องเทาและ `bg-white` บน `<tr>` ที่ทำให้เห็นเป็นการ์ดซ้อนการ์ด 3 ชั้น,
  ย้าย `flex` ออกจาก `<td>` ที่ทำให้คอลัมน์คำนวณความกว้างพลาด, วันที่เป็นตัวเลข `13/08/2569 08:53`
- **รื้อ layout: เลื่อน rail ขวาจาก xl ไป 2xl** (`ui/layouts/main.vue`)
  - ที่จอ 1280px กริดกว้างแค่ 888px คอลัมน์กลาง 6 ช่องจึงเหลือ 432px — แคบกว่าตอนจอ 768px ที่ได้ 630px
  - ต้องเลื่อนพร้อมกันครบ 9 จุด ไม่งั้นผลรวมคอลัมน์เกิน 12 แล้วแถวตกบรรทัด
  - ผลข้างเคียงที่เจ้าของโปรเจครับทราบแล้ว: widget สนับสนุน/โฆษณาใน rail ขวา
    กลายเป็นแผงเลื่อนออกที่ต้องกดเปิดบนจอ 1280-1535px

### Verification (ตรวจเองทั้งหมด ไม่ได้ใช้ตัวเลขจากรายงาน agy)
- round-trip: export -> `parse()` + `validateRows()` ตัวจริง = 0 error ทั้ง lesson และ quiz
- 30 ข้อที่ไม่มี `is_correct` เลย -> fallback `correct_option_id` ได้เฉลยครบทุกข้อ
- ไม่ strip HTML: คำถามที่มี `<!DOCTYPE html>` เป็นเนื้อหาจริงยังครบทุกตัวอักษร
- สิทธิ์: เจ้าของ 200 · นักเรียน 403 · แบบทดสอบที่ไม่มีข้อสอบ 422
- ชื่อไฟล์ที่ดาวน์โหลดจริงในเบราว์เซอร์: `ความรู้พื้นฐานการใช้งานคอมพิวเตอร์-ข้อสอบ-20260907.xlsx`
- ตารางผลการสอบลงพอดีที่ 640 / 1024 / 1280 / 1440 · ที่ 1536 ยังล้น 33px (เดิม 170px)
- กริดยังเป็นแถวเดียวทุกหน้าที่ใช้ rail ขวา (Dashboard, Newsfeed, รายการโรงเรียน, รายการรายวิชา)
- เปิด/ปิดแผงขวาที่ 1280 ทำงานครบ widget แสดง 4/4 ตัว
- `pint --test` passed · SFC/template/script compile ผ่านทุกไฟล์

### ค้างไว้
- ที่จอ 1536px ตารางผลการสอบยังเลื่อนแนวนอน 33px เพราะ rail ขวากินไป 268px
  ถ้าจะปิดช่องนี้ต้องลด `min-w-[9rem]` ของคอลัมน์ชื่อ ซึ่งจะทำให้ชื่อไทยแตกหลายบรรทัด — ยังไม่ทำ
- `npm run build` เจ้าของโปรเจครันเอง

---

## 2026-09-07 (ต่อ) — เมนู #8 ระบบบริหารโรงเรียน: ขั้น [1] สแกน + [2] เขียนไฟล์รอง

### สถานะ: 📄 audit อย่างเดียว — ยังไม่แตะโค้ดโปรดักชันสักบรรทัด

เมนู #7 ปิดครบไปแล้ว (2026-09-02) คิวถัดไปตาม OVERVIEW คือ **#8 ระบบบริหารโรงเรียน**
รอบนี้ทำแค่ step [1] + [2] ของ loop: สแกนโค้ดจริง แล้วเขียน `.agents/school-admin/08-school-management.md`

### 🔴 สิ่งที่เจอและพิสูจน์แล้ว — P0 ใหญ่กว่า G1 ของเมนู #7

เมนูนี้ไม่ใช่หน้าเดียว แต่เป็น ERP ทั้งก้อน: **204 route · 19 controller · 30+ ตาราง · UI 4,128 บรรทัด**

**203 จาก 204 route มีแค่ `auth:api` ไม่มีด่านสิทธิ์อะไรเลย**
ยิงเทสต์จริงด้วย user ที่ **ไม่ได้เป็นสมาชิกโรงเรียนนั้น** → ได้ `200` ครบ 20 เส้นที่ลอง
(เงินเดือน · ใบแจ้งหนี้ค่าเทอม · รายจ่าย · งบประมาณ · แฟ้มบุคลากร · ลงเวลา · ใบลา · รายงาน · KPI)
ฝั่งเขียนก็ผ่าน authorization เหมือนกัน — ที่ไม่สำเร็จเพราะติด validation/schema ไม่ใช่เพราะสิทธิ์

**ยังไม่มีข้อมูลจริงรั่ว** เพราะทุกตารางมีแต่ seed (tuition_fees 0 · payments 0 · payrolls 3)
แต่ช่องโหว่เปิดค้างรออยู่ ถ้าโรงเรียนเริ่มกรอกเงินเดือนวันไหน ข้อมูลนั้นเปิดทันที

**ข่าวดี:** คีย์สิทธิ์มีครบอยู่แล้วใน `AcademyPermission` (123 คีย์ — `finance.*`, `staff.*`,
`reports.*`, `announcements.*`, `schedule.*`) และ `CheckAcademyPermission` ก็พร้อมใช้
⇒ SM-S1 คือใส่ middleware ที่ระดับ group เป็นหลัก ไม่ต้องสร้างอะไรใหม่

### บั๊กอื่นที่เจอระหว่างสแกน (ยังไม่แก้ บันทึกไว้เป็น G5–G10)

- UI เรียกฟังก์ชันที่ **ไม่มีอยู่ใน composable** 4 จุด → TypeError ตอนกดปุ่ม
  (`getStaffProfiles` `createStaffProfile` `processPayroll` `bookMeetingSlot`)
- endpoint ชี้ผิด path/verb 4 เส้น (`updateSubject` PATCH vs PUT · `getSemesters` ไม่มี GET ·
  `getLeaveTypes` ผิด prefix · `generateReport` ผิด path)
- **500 ถาวรทุกคน 3 เส้น** ยืนยันบน MySQL dev ไม่ใช่แค่ sqlite:
  `ExpenseController@summary` ใช้ `category_id` แต่คอลัมน์จริงชื่อ `expense_category_id` ·
  `storeCategory` เขียน `display_order` ที่ไม่มีในตาราง ·
  `createKpi` ปล่อย `calculation` ว่างทั้งที่คอลัมน์เป็น NOT NULL
- `components/school/SchoolManagement.vue` เป็น **orphan** ⇒ แท็บแต้มรางวัล/ห้องสมุด/ทรัพย์สิน
  (791 บรรทัด) เขียนเสร็จแล้วแต่ **ไม่มีทางกดถึงจากหน้าไหนในแอป**
- การ์ด "นักเรียน" บนหัวหน้าเอาเลขสมาชิกที่อนุมัติแล้วมาโชว์ · การ์ด "ครู/อาจารย์" ค้าง 0 ตลอด
- แท็บไม่ผูกกับ URL — refresh แล้วเด้งกลับแท็บแรกเสมอ

### กับดักที่บันทึกไว้ในไฟล์รอง (อ่านก่อนลงมือ SM-S1)

- ชื่อตารางไม่ตรงกับที่เดา: `announcements`→`school_announcements` · `kpis`→`kpi_definitions` ·
  `assets`→`school_assets` · `fee_structure_items`→`fee_items`
- `authorizeStaff()` / `authorizePayroll()` / `authorizeLeave()` / `authorizeAttendance()`
  **ชื่อหลอก** — ข้างในเช็คแค่ `academy_id` ตรงกันแล้ว `abort(404)` ไม่ได้เช็คสิทธิ์ผู้เรียกเลย
- ห้ามใส่ `staff.manage` / `finance.manage` ทื่อ ๆ ทุกเส้น มี 5 เคสยกเว้นที่จะพังทันที
  (ครูยื่นใบลาเอง · ผู้ปกครองจองนัดพบ · บุคลากรลงเวลาเอง · dashboard layout เป็นของรายคน · อ่านประกาศ)
- `useSchoolManagement.ts` ถูกใช้โดยอีก **8 หน้านอกเมนูนี้** — แก้ทีต้องเช็คทั้ง 8

### วิธีที่ใช้ตรวจ (ทำเองทั้งหมด ไม่ได้ delegate)

- `php artisan route:list --json` แล้ว diff กับรายการ `api.*()` ในคอมโพสเซเบิลทั้งไฟล์
- เทสต์ชั่วคราว `TempMenu8ExposureTest` 3 เคส → ยืนยัน G1 แล้ว **ลบไฟล์ทิ้ง** (working tree สะอาด)
- นับแถวจริงบน MySQL dev + `SHOW COLUMNS` ยืนยันว่า G8 ทั้ง 3 ข้อไม่ใช่อาการเฉพาะ sqlite

### งานที่ค้าง (TODO ต่อ)

- [ ] 🔴 **SM-S1** — ใส่ด่านสิทธิ์ให้ครบ 204 route + เทสต์ non-member 403 · **ทำได้ทันที ไม่ต้องรอเคาะ**
- [ ] SM-S3 (ชื่อฟังก์ชัน/path ผิด 8 จุด) · SM-S4 (500 ถาวร 3 เส้น) · SM-S6 (สถิติ + `?tab=`)
      — เป็นบั๊กชัด ไม่ขึ้นกับคำตอบ Q1–Q4 เช่นกัน
- [ ] ❓ รอเจ้าของโปรเจคเคาะ **Q1** เมนู #8 คือ hub หรือบ้านของ 5 โมดูล · **Q2** 3 แท็บที่เข้าไม่ถึงเอาไงต่อ ·
      **Q3** โมดูลการเงินจะใช้จริงเมื่อไหร่ (คำตอบเปลี่ยนความละเอียดของ SM-S2) · **Q4** ผูกกับ wallet ไหม
- [ ] หนี้จาก entry ก่อนหน้า: จอ 1536px ตารางผลการสอบยังเลื่อนแนวนอน 33px (ยังไม่ทำโดยตั้งใจ)

### 🅿️ ข้อตกลงปิดท้ายรอบนี้ (2026-09-07)

เจ้าของโปรเจคสั่ง **ยังไม่เริ่ม SM-S1 ในรอบนี้** — จบที่ audit ก่อน แล้วค่อยตัดสินใจทีหลัง
เมื่อถึงเวลาลงมือ: **ส่งงานเขียนโค้ดให้ `agy`** (Claude เขียนสเปค + แตก shard + ตรวจ diff/รันเกณฑ์เอง)

---

## 2026-09-09 — เมนู #8: SM-S1 ปิดช่องโหว่สิทธิ์ 204 route (G1 + G2)

### สถานะ: ✅ ตรวจครบแล้ว ยังไม่ commit (รอเจ้าของโปรเจคเคาะ)

ต่อจาก audit 2026-09-07 ที่พบว่า **203 จาก 204 route ของเมนูนี้มีแค่ `auth:api`**
รอบนี้ลงมือปิดจริง · **ผู้เขียนโค้ดคือ agy** (2 shard) · Claude เขียนสเปค + ตรวจผลเอง

### สิ่งที่แก้

- `routes/learn/academy.php` — 95 บรรทัด (แก้บรรทัดเดิมล้วน ไม่มีของหาย: +95/−95)
  ทุกกลุ่มของเมนูนี้ได้ `academy.visibility:content` (ปิด G2) + `academy.permission[:key]` (ปิด G1)
- เทสต์ใหม่ `tests/Feature/SchoolManagementRouteGuardTest.php` — 8 เคส 59 assertions

### 🔴 กับดักที่เจอกลางทาง — อย่าลืมเมื่อทำ SM-S2

**middleware ของ group กับของ route มัน "ซ้อนกัน" ไม่ใช่ "แทนที่กัน"**
shard A แรกใส่ `academy.permission:staff.view` ที่ระดับกลุ่ม แล้วใส่ `academy.permission` เปล่า
ที่เส้น check-in หวังว่าจะผ่อนให้ครูลงเวลาได้ — **ไม่ได้ผล** เพราะ `route:list -v` โชว์ว่า
เส้นนั้นวิ่งผ่านทั้ง `staff.view` แล้วค่อยถึงตัวเปล่า ⇒ ครูยังโดนบล็อกเหมือนเดิม

⇒ **กลุ่มที่มีข้อยกเว้น ห้ามใส่คีย์ที่ระดับกลุ่ม** ให้เหลือแค่ `academy.visibility:content`
แล้วย้ายคีย์ไปแขวนรายเส้น (แบบเดียวกับกลุ่ม `{academy}/school-attendances` ที่ทำไว้ถูกอยู่แล้ว)
shard A2 แก้ 4 กลุ่มนี้: `staff-attendance` · `leave-requests` · `analytics` · `dashboard`

### สรุปด่านที่ได้ (นับจาก `route:list --json` จริง)

| ระดับ | จำนวน | ตัวอย่าง |
|---|---:|---|
| ไม่มีด่าน | **0** (เดิม 203) | — |
| ไม่มี `academy.visibility` | **0** | — |
| ด่านสมาชิกเปล่า (ตั้งใจ) | 38 | ลงเวลา · ยื่น/ยกเลิกใบลา · dashboard ครู-นักเรียน · layout ส่วนตัว · นัดพบผู้ปกครอง · อ่านประกาศ/ตารางสอน/รายวิชา |
| คีย์ `finance.view` | กลุ่ม fee-structures · tuition-fees · payments · expenses · budgets |
| คีย์ `staff.view` | staff · payroll + รายเส้นใน staff-attendance/leave-requests |
| คีย์ `reports.view` | reports + analytics (ยกเว้น 4 เส้น) |
| คีย์ `settings.manage` | dashboard/widgets · library · assets |
| คีย์ `*.manage` รายเส้น | academic-years/subjects (`courses.manage`) · schedules (`schedule.manage`) · announcements (`announcements.manage`) |

### หลักฐานที่ Claude รันเอง (ไม่ได้ลอกจากรายงาน agy)

- สคริปต์นับจาก `php artisan route:list --json`: **204 เส้นในขอบเขต · unguarded 0 · ไม่มี visibility 0**
- `./vendor/bin/pint --test` → passed
- `php artisan test --filter=SchoolManagementRouteGuardTest` → **8 passed (59 assertions)**
- **revert-check**: `git checkout --` เฉพาะไฟล์ route แล้วรันใหม่ → **แดง 4 เคส** จากนั้น restore → เขียว 8/8
- ชุดข้างเคียงไม่พัง: `AcademyScopeFilteringTest|ParentDashboardSectionsTest|TargetAudienceNormalizationTest`
  → 15 passed

### บั๊กของ agy ที่ Claude แก้เอง (1 จุด)

เทสต์เคสโรงเรียนเก็บถาวรใช้ `$academy->update(['archived_at' => now()])` ซึ่ง **ไม่มีผล**
เพราะ `archived_at` ไม่ได้อยู่ใน `$fillable` ของ `Academy` (อยู่ใน `$casts` อย่างเดียว)
⇒ เทสต์ได้ 200 แล้วฟ้องว่าด่านพัง ทั้งที่ด่านถูก · แก้เป็น set property ตรง ๆ แล้ว `save()`
เหมือนที่ `AcademyController::archive()` ทำ

### ⚠️ ค้าง / ต้องรู้ก่อนทำต่อ

- **ยังไม่ได้ทดสอบบนหน้าจอจริง** — ควรเปิดหน้า `admin/school-management` ด้วยบัญชี admin
  แล้วเช็คว่า 6 แท็บยังโหลดครบ (admin/owner ผ่าน `isAdmin()` อยู่แล้วจึงคาดว่าไม่กระทบ)
  และเปิด `dashboard/teacher`, `dashboard/student`, `parent/meetings` ด้วยบัญชีที่ไม่ใช่ admin
- **`tests/Api/` ไม่ได้อยู่ใน testsuite ของ `phpunit.xml`** ⇒ `tests/Api/SchoolManagementApiTest.php`
  **ไม่เคยถูกรันเลย** (เจอระหว่างทาง ไม่ได้แก้ในรอบนี้)
- SM-S2 (แยก view/manage ตาม matrix §4) ยังติด **Q3** · SM-S3/S4/S6 ทำได้ทันทีไม่ต้องรอใคร
- `at-risk` ตอนนี้ต้องมีคีย์ `students.view` — ถ้าโรงเรียนให้ครูที่ปรึกษาดูหน้านี้ ต้องแจกคีย์นี้ให้ role ครู

---

## 2026-09-09 (ต่อ) — เมนู #8: SM-S3 แก้ UI เรียกฟังก์ชัน/path ผิด (G5+G6) 7/8

### สถานะ: ✅ 7 จุดเสร็จ+ตรวจแล้ว · จุดที่ 8 กันไว้รอเคาะ · ผู้เขียนโค้ด agy

ไฟล์: `ui/composables/useSchoolManagement.ts` · `ui/components/school/SchoolStaffTab.vue`

- G5 (ฟังก์ชันไม่มีจริง→TypeError): getStaffProfiles→getStaffList · createStaffProfile→createStaff ·
  processPayroll→bulkGeneratePayroll (เพิ่มเมธอดใหม่ยิง POST /payroll/bulk-generate + pay_period 'Y-m')
- G6 (path/verb ผิด): updateSubject PATCH→PUT · getLeaveTypes →/leave-requests/leave-types ·
  generateReport →POST /reports/generate body {definition_id,name,parameters} ·
  getSemesters (ไม่มี GET route) → ดึงจาก academic-years index คืน {data:[]}

### 🅿️ จุดที่ 8 `bookMeetingSlot` — กันไว้ ไม่ทำในรอบนี้
endpoint `POST /meetings/slots/{slot}/book` เป็นของ **ผู้ปกครอง** (ตั้ง parent_id=ผู้เรียก,
บังคับ student_id+purpose) แต่ปุ่มอยู่ในแท็บสื่อสารของ admin ส่งแค่ slot.id
⇒ เปลี่ยนชื่อเฉย ๆ จะกลายเป็น 422 · เป็นปัญหา "วางฟีเจอร์ผิดที่" ไม่ใช่ rename
รวมไปตัดสินที่ SM-S7 — **ความเห็น Claude: เอาปุ่มจองออกจากแท็บ admin** (admin ควรแค่สร้าง/ลบ slot)

### หลักฐานที่ Claude รันเอง
grep ชื่อเก่า 0 นัด · bulkGeneratePayroll มีทั้งนิยาม+return · SFC compile OK · tsc composable clean
· template ไม่ถูกแตะ · **ยังไม่ตรวจบนจอจริง**

### คิวถัดไปเมนู #8: SM-S4 (3 endpoint 500 ถาวร — G8) → SM-S6 · ส่วน S2/S5/S7/S9 รอ Q1–Q3

---

## 2026-09-09 (ต่อ) — เมนู #8: SM-S4 แก้ G8 endpoint พังถาวร (Expense ทั้งโมดูล + KPI)

### สถานะ: ✅ เสร็จ+ตรวจ+revert-check แล้ว · ผู้เขียนโค้ด agy · ไม่ต้อง migration

**ใหญ่กว่า audit มาก** — audit เขียนว่า "3 endpoint 500" แต่จริง ๆ ทั้งโมดูล Expense
(model+controller) ถูกเขียนคนละ schema กับตารางจริง ⇒ store/update/show/summary พังหมด
เจ้าของโปรเจคเคาะ: **ปรับ backend ให้ตรง schema จริง + ตัดฟีเจอร์ไม่มีคอลัมน์ทิ้ง**

ไฟล์: Expense.php · ExpenseController.php · AnalyticsController.php(createKpi) · เทสต์ใหม่ 4 เคส
- คอลัมน์: category_id→expense_category_id · vendor_name→vendor · receipt_number→reference_number ·
  created_by→requested_by · notes→approval_notes · ตัด budget_id/expense_number/payment_method
- G8.2 ตัด display_order (storeCategory/updateCategory)
- G8.3 createKpi 2 บั๊ก: calculation NOT NULL default [] · auditLog->log() ส่ง class-string→TypeError
  (agy เจอเองแล้วแก้เป็น logCustom — Claude ยืนยัน signature ตรง)

### 🔴 บทเรียน: finance module มี schema-drift แบบเดียวกันทั้งหมวด
Expense เป็นแค่ตัวแรกที่แตะ · Payment/TuitionFee/Budget/Payroll controller อาจมี drift แบบเดียวกัน
ถ้าจะเปิดใช้ finance ต้องไล่ audit ทุก controller เทียบ migration ก่อน (ผูกกับ Q3)

### หลักฐาน Claude รันเอง
pint passed · เทสต์ 4/4 (11 assertions) · revert-check stash→แดง4 restore→เขียว · guard 8/8 ยังผ่าน
Claude ลบไฟล์ขยะ kpi_error.txt ที่ agy ทิ้ง + format เทสต์ · ยังไม่ตรวจบนจอจริง

### คิวถัดไปเมนู #8: SM-S6 (สถิติหัวหน้าหน้า G9 + ผูกแท็บ ?tab= G10) · S2/S5/S7/S9 รอ Q1–Q3

---

## 2026-09-09 (ต่อ) — เมนู #8: SM-S6 สถิติหัวหน้าหน้า (G9) + ผูกแท็บ ?tab= (G10)

### สถานะ: ✅ เสร็จ+ตรวจ · ผู้เขียนโค้ด agy · frontend ไฟล์เดียว

ไฟล์: `ui/pages/academies/[name]/admin/school-management.vue`
- G9: fetchStats เดิมเอา stats.approved ไปใส่การ์ด "นักเรียน" ผิด + totalTeachers/totalStaff ไม่เคยเซ็ต
  → ดึงจาก role_distribution.{student,teacher,staff} ที่ members/stats คืนมาอยู่แล้ว (ไม่แตะ backend)
- G10: activeTab ref('members') → computed get/set ผูก ?tab= (แพทเทิร์นเดียวกับ elections/[id].vue)

หมายเหตุ: audit เขียนว่า "เมนู #7 แก้เรื่องนี้ด้วย ?view=" — จริง ๆ #7 ไม่ได้ผูกแท็บกับ URL
(?view= เป็นของลิงก์ไป archived list) แพทเทิร์นที่มีจริงอยู่ที่ elections/[id].vue + departments/[id].vue

### หลักฐาน Claude รันเอง
grep role_distribution map + computed แทน ref (ref=0) + useRouter=1 · SFC compile OK · template ไม่แตะ
ยังไม่ตรวจบนจอจริง

### สถานะเมนู #8 หลัง SM-S6
✅ ปิดแล้ว: S1 (สิทธิ์ 204 route) · S3 7/8 · S4 (Expense schema + KPI) · S6 (สถิติ+แท็บ)
🟢 ทำได้ต่อ (ไม่ติด Q): **S8** (audit log finance/payroll — dep S1 ✅) · **S10** (ชุดเทสต์ — dep S1–S4 ✅)
🔵 ยังติด Q1–Q3: S2 (แยก view/manage) · S5 (โหมด view-only) · S7 (ชะตา 4 ไฟล์ orphan + bookMeeting) · S9 (โครงเมนู)

---

## 2026-09-09 (ต่อ) — เมนู #8: SM-S8 แก้ audit log การเงินที่เรียกพัง (G11)

### สถานะ: ✅ เสร็จ+ตรวจ+revert-check · ผู้เขียนโค้ด agy

**G11 เขียนผิด** — บอก "การเงินไม่มี audit" แต่จริงคือ **มีครบแต่เรียกพังทั้ง 6 controller** (~30 call)
พิสูจน์ด้วย tinker: ส่ง request() เป็น ?string module → __toString() dump ลง varchar(50) → "Data too long" 500

ไฟล์: Expense/Payroll/TuitionFee/Budget/FeeStructure/PaymentController + เทสต์ใหม่ SchoolFinanceAuditLogTest
- RULE A (convenience ส่ง request()) → ลบ request() · reject ย้าย reason มา arg3
- RULE B (Payroll log() positional ผิด) → named args
- RULE C (TuitionFee/Budget log() named `request:` ไม่มีจริง) → ลบ + module:'finance'

### 🔴 Analytics ยังพังแบบเดียวกัน (นอกขอบเขต SM-S8)
`AnalyticsController` log() 464/495/637/711/780 ส่ง class-string เป็น ?Model + int เป็น ?array → TypeError
(SM-S4 แก้ไปแล้ว 1 จุด = 396 createKpi→logCustom) เหลืออีก 5 จุด — เก็บตกตอนแตะเมนูรายงาน หรือทำ quick fix

### หลักฐาน Claude รันเอง
grep request() ค้าง 0 · pint passed · เทสต์ 2/2 (27 assertions) · revert-check stash→แดง restore→เขียว
SM-S4 เทสต์ยังผ่านคู่ (6/6) · ยังไม่ตรวจบนจอจริง

### สถานะเมนู #8: ปิด S1/S3(7·8)/S4/S6/S8 · เหลือ **S10 (ชุดเทสต์)** ที่ไม่ติด Q · S2/S5/S7/S9 รอ Q1–Q3

---

## 2026-09-09 (ต่อ) — เมนู #8: SM-S10 ชุดเทสต์ happy-path ต่อโมดูล (G12)

### สถานะ: ✅ เสร็จ · ผู้เขียนโค้ด agy · Claude probe schema เลือกขอบเขต

ไฟล์ใหม่ `tests/Feature/SchoolAcademicModulesTest.php` (4 เคส) — Subject CRUD + AcademicYear+semesters
+ permission-per-route (plain member สร้างไม่ได้ 403)

**เลือกเฉพาะโมดูลวิชาการที่สะอาด** (Subject/AcademicYear) หลัง probe: Budget/Payment/TuitionFee/FeeStructure
มี schema-drift แบบ Expense (Budget store เขียน category_id/status ที่ตารางไม่มี) → happy-path ยังเขียนไม่ได้
จนกว่าจะ reconcile ทั้งหมวดตอน finance buildout (Q3)

รวมเมนู #8 มี 4 ไฟล์เทสต์ 18 เคส 114 assertions

### 🎯 เมนู #8: ปิดครบทุก step ที่ไม่ติด Q แล้ว
✅ S1 (สิทธิ์ 204 route) · S3 7/8 · S4 (Expense schema+KPI) · S6 (สถิติ+แท็บ) · S8 (audit) · S10 (เทสต์)
🔵 เหลือรอ **Q1–Q3** จากเจ้าของโปรเจค: S2 (แยก view/manage) · S5 (view-only UI) ·
   S7 (ชะตา 4 ไฟล์ orphan + bookMeeting) · S9 (โครงเมนู/hub)
📌 หนี้นอกเมนู #8 ที่ค้าง: (1) Analytics audit ยังพัง 5 จุด · (2) finance module ทั้งหมวด schema-drift
   ต้อง reconcile ก่อนเปิดใช้ (ผูก Q3) · (3) bookMeetingSlot วางผิดที่ (ยกไป SM-S7)

---

## 2026-09-15 — RichTextEditor: ล้างสีที่ยึดธีมออกจากเนื้อหา rich text (แก้ dark mode)

### สถานะ: ✅ commit `28e87e71` (+89/−6) · push แล้ว · โค้ดเป็นงานค้างเดิมใน working tree · Claude รีวิว+ตรวจ+commit

**ที่มา:** เปิดเซสชันมาเจอ `ui/components/RichTextEditor.vue` + `ui/composables/useRichText.ts`
ค้าง uncommitted ใน working tree ~5 วัน (ไม่มีบันทึกใน worklog) — งาน paste-sanitization
สำหรับ dark mode · เจ้าของโปรเจคสั่งให้ "ปิดงานที่ค้าง" → Claude รีวิว+ตรวจ+commit

**ปัญหาที่แก้:** เนื้อหา paste จาก Gemini/Docs/ChatGPT ติดสีเข้ม + `--tw-*` ฝังใน `style=""`
inline style ชนะ class ⇒ `dark:prose-invert` ทับไม่ได้ → ตัวหนังสือเข้มบนพื้นเข้ม (contrast 1.00:1)

### สิ่งที่แก้
- `useRichText.stripThemeLockedStyles()` ใหม่ — ถอด `color/background/border-color/outline/
  caret/text-decoration/column-rule/fill/stroke/--tw-*` ออกจาก `style=""` แต่**เก็บ** property
  ที่ไม่เกี่ยวธีมไว้ (`text-align/width/font-size/margin` ฯลฯ)
- 🔴 **ทำเฉพาะในแท็กจริง** (regex ชั้นนอกจับ `<tag ...>`) จึง**ไม่กิน**ตัวอย่างสอนที่ escape ไว้
  เช่น `&lt;p style="color:red"&gt;` ในบทเรียนสอน HTML/CSS
- 🔴 **idempotent** — จำเป็น เพราะ `watch(props.modelValue)` เรียกซ้ำได้ ถ้าไม่ idempotent
  จะ reset innerHTML วนลูป cursor เด้ง
- `sanitizeHtml()` เรียก `stripThemeLockedStyles` ต่อท้าย ⇒ **blast radius = RichTextViewer
  ทั้ง 2 ตัว** (`components/RichTextViewer.vue` + `components/Common/RichTextViewer.vue`)
  สะอาดทั้งแอป — เป็นผลที่ต้องการ
- `RichTextEditor.vue`: ล้างตอน init + ใน watch + ดัก `@paste` ให้ผ่าน `sanitizeHtml` ก่อน insert
  **โบนัสความปลอดภัย:** paste เดิมยัด HTML ดิบลง contenteditable ตรง ๆ ตอนนี้ผ่าน DOMPurify ก่อน

### หลักฐานที่ Claude รันเอง
- unit test ตรรกะ strip **14 เคส** (theme color · `--tw-` junk · `font-family:&quot;…&quot;`
  semicolon-safe · escaped teaching example survives · real tag wrapping escaped example ·
  single+double quote · background gradient · fill/stroke · idempotent · null) → ผ่านครบ
- grep ยืนยัน blast radius: `sanitizeHtml` ถูกเรียกใน RichTextViewer 2 ตัวเท่านั้น · `<RichTextEditor>`
  ที่ทุกหน้าใช้ = `components/RichTextEditor.vue` (ตัวที่แก้) ไม่ใช่ `components/Common/RichTextEditor.vue`

### ⚠️ ค้าง — ยังไม่ตรวจบนจอจริง
paste จริงจำลองอัตโนมัติไม่ได้ (ต้องมี clipboard event จริง) จึงตรวจตรรกะด้วย unit test แทน
ควรล็อกอินเป็นครู → เปิดฟอร์มบทเรียน/คอร์ส → สลับ dark mode → paste จาก Gemini → ยืนยันอ่านออก

---

## 2026-09-15 (ต่อ) — เมนู #10 ห้องเรียน: audit + เขียนไฟล์รอง (ขั้น [1]+[2])

### สถานะ: ✅ audit เสร็จ · เขียน `.agents/school-admin/10-classrooms.md` · ยังไม่ส่ง step ให้ agy

ต่อจากปิดงาน RichTextEditor → เข้าเมนูถัดในโรดแมป (#8 → #10) · ทำ workflow loop ขั้น [1] สแกนโค้ดจริง
+ ขั้น [2] เขียนไฟล์รอง (Claude วางแผน/ตรวจเท่านั้น ยังไม่แตะโค้ด feature)

### 🔑 ข้อสรุปสำคัญ — เมนู #10 **ไม่ใช่ประตูเปิดโล่งแบบ #8-G1**
`route:list -v` ยืนยัน: ทุก route `{academy}/classrooms*` resolve = `auth:api` เท่านั้น (index +`visibility:content`)
**แต่** controller มีด่านในโค้ดจริง `canManage()` = owner หรือ member role∈{owner,director,admin}
⇒ สุ่ม academy_id เข้ามาลบห้อง/อ่าน roster **ไม่ได้** (ต่างจาก #8 ที่ไม่มี guard เลย)

### gap 7 ข้อ (รายละเอียด+หลักฐานใน 10-classrooms.md §5)
- **G1** (P1) `canManage` hardcode 3 role · bypass `groups.manage` + สิทธิ์ระดับฝ่าย → หัวหน้าฝ่ายที่ได้สิทธิ์แต่ role ไม่ตรงถูกล็อกออก
- **G2** `canManage` ไม่กรอง `wherePivot('status', approved)` → member ไม่อนุมัติ role=admin ก็ผ่าน (แก้ได้ทันที)
- **G3** read gate ไม่สม่ำเสมอ: index=visibility:content vs statistics/getAllStudents/show=canManage
- **G4** (footgun) `RebuildClassroomsFromStudents.php:72-74` ยังลบ classroom_students+members+classrooms ทั้งโรงเรียน (แค่ confirm กั้น) + `MergeDuplicateClassrooms`
- **G5** `index.vue:452 fetchClassroomStudents` ยิง `GET /classrooms/{id}/students` ที่ไม่มี route (มีแค่ POST) → น่าจะ 405 (verify caller)
- **G6** legacy phase-6 columns (`class_level/class_section/level_and_room`) ยังอ่าน ~20 ไฟล์ — cross-cutting
- **G7** mobile-first 2 หน้าใหญ่ (1625+2360) ยังไม่ตรวจ 375px

### 🔴 memory ล้าสมัยที่แก้แล้ว
[[project-classroom-source-of-truth]] บอก `deleteClassroom()` เป็น bare `delete()` → **ไม่จริงแล้ว**
ตอนนี้ guard: มี active student → throw ให้ไป archive · ลบเฉพาะ enrollment ไม่ active ก่อน (ใน transaction)
⇒ รากปัญหา "ลบห้องเงียบ ๆ" ปิดไปแล้ว · อัพเดต memory แล้ว

### steps: CL-S1/S2/S3/S6 ทำได้ทันที · CL-S4 (ยกด่านเข้า permission system) รอ Q1–Q3 (ดู §6)
Q1 แยก key `classrooms.*` หรือใช้ `groups.*` ร่วม #9? · Q2 read tier ใครเห็น? · Q3 คง canManage หรือย้าย middleware?

---

## 2026-09-15 (ต่อ) — เมนู #10: CL-S1/S2/S3/S6 (step ที่ไม่ติด Q)

### สถานะ: ✅ 3 commit + CL-S6 audit-only · ผู้เขียนโค้ด agy (2 shard) · Claude ตรวจ+กู้+commit

- **CL-S1** `03704c4e` — canManage 3 controller (Classroom/Group/Invitation) เพิ่ม
  `wherePivot('status', AcademyMember::STATUS_APPROVED)` กันสมาชิกไม่อนุมัติ role=admin ผ่านด่าน
  (interim · ย้ายไป `Academy::userCan('groups.manage')` เต็มรูป = CL-S4 รอ Q1)
- **CL-S2** `c8176236` — guard `app()->isProduction()` หัว handle() ของ `classrooms:rebuild-from-students`
  + `classrooms:merge` (2 command ที่ลบ/รวมห้องทั้งโรงเรียน)
- **CL-S3** `d358cce0` — index.vue `fetchClassroomStudents` เดิมยิง GET `/classrooms/{id}/students` (405) →
  ชี้ไป collection `GET /classrooms/students?classroom_id=` (getAllStudents, per_page 200) shape ตรง
- **CL-S6** — audit-only ไม่พบ violation (ตารางกว้างห่อ overflow-x-auto ครบ · touch 44px · grid responsive)

### หลักฐาน Claude รันเอง (ไม่เชื่อรายงาน agy)
pint --test passed 5 ไฟล์ · php -l clean · ClassroomManagementTest **19/19 (50 assertions)** ·
git show ยืนยันไฟล์ต่อ commit ถูก (CL-S1=3 controller, CL-S2=2 command, CL-S3=index.vue)

### 🔴 เหตุการณ์ agy race — บทเรียนสำคัญ
ส่ง 2 shard ขนาน (background): frontend เสร็จส่ง notification ปกติ · **backend shard ยังรันอยู่**
ตอน Claude เห็น diff ครบแล้ว commit → agy pass สอง เขียน `modify.py` (UTF-16, target `$var` พัง +
Thai เป็น mojibake) **revert 4/5 ไฟล์ทิ้ง** เหลือแค่ ClassroomController ที่ commit ไปแล้ว
→ Claude `TaskStop` job backend · re-apply 4 จุดเอง (pint แปลง inline FQN → import) · ลบ modify.py ·
reset+commit ใหม่ให้ boundary สะอาด
**กติกาใหม่:** รอ task-notification ครบ **ทุก** shard ก่อน commit เสมอ (ดู [[feedback-agy-fabricates-diffs]])

### เมนู #10: ปิดครบทุก step ที่ไม่ติด Q · เหลือ CL-S4 (รอ Q1–Q3) + CL-S5 (เทสต์) · CL-S7 deferred
Q1 key `classrooms.*` แยก หรือใช้ `groups.*` ร่วม #9 · Q2 read tier · Q3 คง canManage หรือย้าย userCan

---

## 2026-09-15 (ต่อ) — เมนู #10: CL-S4 ยกด่านสิทธิ์เข้า Academy::userCan (G18)

### สถานะ: ✅ commit `776258cf` · ผู้เขียนโค้ด agy (1 shard) · Claude ตรวจ+เขียนเทสต์เอง

**Q1–Q3 เคาะแล้ว** (owner): Q1 ใช้ `groups.*` ร่วม (registry นิยาม groups="กลุ่มเรียน/ฝ่าย/แผนก") ·
Q2 reads=`groups.view` · Q3 ย้าย `canManage`→`Academy::userCan()`

**verify ก่อนทำ (Claude):** V1 `GET .../classrooms` มีแต่หน้า admin เรียก (useSchoolManagement/gradebook/schedule)
→ ปิด groups.view ปลอดภัย · V2 reconcile migration: director+admin มี groups.manage ครบ · owner ผ่าน isAdmin
→ ย้าย userCan ไม่ตัดสิทธิ์ใครที่ canManage เคยให้

### สิ่งที่แก้ (4 ไฟล์)
- `routes/learn/academy.php`: 2 classroom group + transfer-member/transfer-student/promote/enrollment-history
  ได้ middleware `academy.permission:groups.view` (baseline) · index เลิก `academy.visibility:content`
- ClassroomController: `canManage`→`userCan('groups.manage')` (write 16 จุด) · เพิ่ม `canView`→`userCan('groups.view')` ·
  read 4 จุด (enrollment-history/getAllStudents/getStudent/statistics) ใช้ canView · ลบ import AcademyMember
- ClassroomGroup/Invitation: `canManage`→`userCan('groups.manage')` + ลบ import

### หลักฐาน Claude รันเอง
git diff 4 ไฟล์ตรงสเปคเป๊ะ ไม่มี stray · pint passed · `route:list` เห็น groups.view ทุก route (index เลิก visibility) ·
**ClassroomPermissionGuardTest ใหม่ 5/5 (8 assertions)** — non-member 403 · groups.view อ่านได้/เขียน 403 ·
groups.manage สร้าง 201 · owner 201 · unapproved(status≠2) 403 · ClassroomManagementTest 19/19 ไม่ regression

### ✅ agy รอบนี้สะอาด — single shard + รอ task-notification เสร็จก่อน commit (บทเรียนจากรอบก่อน) → ไม่มี race/modify.py

### เมนู #10: CL-S1–S6 ปิดครบ · เหลือ CL-S5 (happy-path เทสต์ที่เหลือ) · CL-S7 legacy-column deferred · ยังไม่ตรวจจอจริง CL-S3

---

## 2026-09-15 (ต่อ) — เมนู #10: CL-S5 เทสต์ happy-path + แก้ regression CL-S4

### สถานะ: ✅ commit `bad45952` · Claude เขียนเทสต์เอง (test = เครื่องมือ verify)

**สแกนก่อนเขียน:** เทสต์ห้องเรียนเดิมครอบเยอะแล้ว — ClassroomManagementTest 19 (roster add/remove + transfer) ·
ClassroomRenumberTest 14 (renumber เดี่ยว+bulk + permission) · ⇒ CL-S5 เก็บเฉพาะช่องว่างจริง

### สิ่งที่ทำ
- **ClassroomFeaturesHappyPathTest ใหม่ (3 เคส):** ClassroomGroup CRUD · Invitation create/cancel ·
  promoteClassroom (ข้ามปีการศึกษา)
- **แก้ regression จาก CL-S4:** ClassroomStudentGuardianPayloadTest 2 เคส grant `['classrooms.view']`
  (permission key ที่ไม่มีจริง) — เดิมผ่านเพราะ member role=admin (canManage ดู role string) · พอ CL-S4
  ทำ userCan ตรวจ permission จริง → 403 → แก้ fixture เป็น `['groups.view']` (2 บรรทัด)

### 🔴 semantics ที่เทสต์เผยออกมา
`promoteClassroom` = เลื่อนชั้น **ข้ามปีการศึกษา** เท่านั้น · ปีเดียวกัน service throw "use transferStudent()"
(เขียนเทสต์ผิดตอนแรก → รันแล้วเจอ → แก้ให้ to-classroom อยู่ปีถัดไป)

### หลักฐาน Claude รันเอง
pint passed · ClassroomFeaturesHappyPathTest 3/3 (14 assertions) · **full classroom suite 128/128** ไม่มี failure
(เดิม 125 + ใหม่ 3) · แก้ regression: ก่อนแก้ 2 failure → หลังแก้ 0

### 🎯 เมนู #10: CL-S1–S6 ปิดครบ · เหลือแค่ CL-S7 (drop legacy column) deferred + ตรวจจอจริง CL-S3

---

## 2026-09-15 (ต่อ) — เมนู #10 CL-S7: เขียนแผนแบ่งเฟส drop คอลัมน์ชั้นเรียน legacy

### สถานะ: ✅ แผนพร้อม `.agents/legacy-class-columns-drop-plan.md` (ยังไม่ลงมือ) · เจ้าของเลือก "เขียนแผนก่อน"

**สแกน scope จริง:** `class_level`/`class_section`/`level_and_room` ถูกใช้ **~263 จุด / ~56 ไฟล์**
(BE ~182/27 · FE ~81/29) — คอลัมน์ยัง load-bearing ⇒ ลบดื้อ ๆ ไม่ได้ พังทั้ง members/บัตร/โปรไฟล์/เยี่ยมบ้าน/gradebook

**🔑 กุญแจที่ทำให้เป็นไปได้ — แยก 4 กลุ่ม:** output key (~53, เก็บ) · SQL alias `classrooms.X as class_level` (~4, เก็บ) ·
attribute read `$x->class_level` (~91, **แก้ด้วย accessor จุดเดียวต่อ model**) · คอลัมน์จริง SQL where/orderBy/select+write (ที่เหลือ = ตัวบล็อกจริง)
⇒ `Student::currentEnrollment()` มีอยู่แล้วเป็น reroute target · accessor คืน `currentEnrollment?->classroom?->grade_level ?? $value`

**7 เฟส:** A audit/categorize (Claude) → B accessor (Student+StudentCard, eager-load กัน N+1) → C reroute SQL → D เลิกเขียน+fillable → E migration drop (down backfill + STRICT + รัน MySQL จริง) → F FE (คง output key แล้ว FE แทบไม่ต้องแก้) → G cleanup console

**Risk เด่น:** data drift (ค่าที่โชว์เปลี่ยนไปดึง enrollment) · นักเรียนไม่มี active enrollment (accessor null — ต้องเคาะ fallback) ·
เทสต์ SQLite ไม่พิสูจน์ migration MySQL · ห้ามเอา output key ออก (API contract)

**แนะนำเริ่ม Phase A ก่อน** (Claude ทำได้เลย ไม่แตะโค้ด) แล้วเคาะ fallback (R2) ก่อนลง Phase B

---

## 2026-09-16 — CL-S7 Phase A: categorize คอลัมน์ชั้นเรียน legacy ครบ

### สถานะ: ✅ Phase A เสร็จ (Claude, ไม่แตะโค้ด) · ผลอยู่ใน `.agents/legacy-class-columns-drop-plan.md` §4.5

### 🔴 ค้นพบสำคัญ: `students.*` กับ `student_cards.*` ความหมายต่างกัน → เสนอแยก 2 track
- `students.class_level/class_section` = denormalize enrollment สด → accessor ครอบได้ (track 1, สะอาด)
- `student_cards.class_level/class_section/level_and_room` = **snapshot ตอนออกบัตร** (StudentCardRequestService เขียนจาก
  grade_level_snapshot) · ถ้า drop บัตรที่พิมพ์แล้วจะเปลี่ยนตาม enrollment สด (นักเรียนย้ายห้อง = บัตรเก่าเพี้ยน)
  → **track 2 ต้องเคาะ Q-A1 ก่อน** (คงเป็น snapshot / derive จาก request snapshot / ยอม live)

### กลุ่ม D จริง (ตัวบล็อก drop) — backend
- **D1 SQL อ่าน (10 จุด):** ClassroomController getAllStudents orderBy(762-763)+show fallback(115-116) · Classroom.php(168-169) ·
  AcademyMemberController fallback(394-427)+filter merge(701) · StudentCardController(306,394-395) · StudentController(46,51) ·
  AcademicYearRolloverService(201-202) · StudentCardAuditService(41,58) · RebuildClassrooms(retire)
- **D2 เขียน (6 จุด):** Student fillable(96-97) · StudentCard fillable(21-25) · StudentCardController validation(702-837) ·
  StudentCardRequestService snapshot(220-222) · AcademicYearRolloverService(383-504) · EnrollmentRepairDirtyData(retire)

### กลุ่ม A/B/C (ไม่บล็อก): output key ~53 (เก็บ) · alias ~4 (เก็บ) · attribute-read ~91 (accessor)
resource ที่ดีอยู่แล้ว: RoomStudentResource + StudentCardResource (enrollment-first)

### FE: จุดเขียนจุดเดียว (student-cards/[id]/edit.vue:302) · types = contract (เก็บ) · ~78 จุดที่เหลือ display ล้วน (คง output key ไม่ต้องแตะ)

### รอเคาะก่อน Phase B: Q-A1 (บัตร snapshot) · R2 (นักเรียนไม่มี active enrollment โชว์อะไร) · R1 (ยอม drift)

---

## 2026-09-16 (ต่อ) — CL-S7 Phase B: accessor ชั้นเรียนจากแหล่งจริง (track 1)

### สถานะ: ✅ commit `43bdeb69` · ผู้เขียนโค้ด agy (v2) · Claude ออกแบบ/แก้สเปค/เขียนเทสต์/ตรวจ

`Student::class_level/class_section` เป็น accessor อ่านจาก `currentEnrollment->classroom` แทนคอลัมน์ denormalized
⇒ Phase E ลบคอลัมน์ได้โดยจุดที่อ่านแบบ attribute (~91 จุด) ไม่ต้องแก้

### 🔴 Phase B จับดีไซน์ผิดได้ 2 ข้อ ก่อน commit (เหตุผลที่ต้อง verify หนักตรงนี้)
รอบแรกทำตามสเปคเดิม → suite แดง **9 เคส** เผยว่า:
1. **R3 รูปแบบค่าต่างกัน** — `students.class_level` เก็บ **ตัวเลข** ('2') แต่ `classrooms.grade_level` เก็บ 'ม.2' ·
   service เขียนผ่าน `normalizeGradeLevel()` ⇒ accessor ต้อง normalize ด้วย (ไม่งั้น `where('class_level', 6)` พัง) — แดง 5 เคส
2. **R2 ที่เคาะไว้ขัดระบบ** — graduate/drop/remove **ตั้งใจ set null** (StudentEnrollmentService 346/400/448)
   และ `test_graduate_student` assert null ไว้ ⇒ fallback ไป enrollment ล่าสุดทำให้นักเรียนจบโชว์ชั้นเก่าค้าง — แดง 3 เคส
   → **กลับคำ R2 เป็น "ไม่มี active = null"** (ถามเจ้าของก่อนแก้ ไม่กลับคำเอง) · ความต้องการดูชั้นเก่าไปใช้
   student_cards snapshot (track 2 ที่เก็บไว้) + ประวัติ enrollment แทน
3. เคสที่ 9 (`EnrollmentRepairDirtyDataTest` dry-run) = เทสต์อ่านคอลัมน์ผ่าน model ซึ่ง accessor บังไปแล้ว
   → แก้ให้ assert คอลัมน์ดิบด้วย `assertDatabaseHas` (ตรงเจตนา "dry-run ต้องไม่เขียน" มากกว่าเดิม)

### หลักฐาน Claude รันเอง
pint passed · git diff Student.php add-only ตรงสเปค ($fillable ไม่ถูกแตะ) · **suite Classroom|Student|Card 401/401 ไม่มี failure**
(ดีไซน์แรกแดง 9 → หลังแก้ 0) · เทสต์ใหม่ StudentClassAccessorTest 4/4: normalize จากห้องจริงแม้คอลัมน์ drift ·
null เมื่อไม่มี active (ไม่ปลุกชั้นเก่า) · fallback คอลัมน์เมื่อไม่มี enrollment · N+1 guard (query คงที่)

### หมายเหตุ agy: รอบแรก **no-op สนิท** (exit 0, log ว่าง, ไม่แก้อะไร) ต้องสั่งซ้ำถึงทำ · ทิ้ง artifact `test_output.txt` ต้องลบเอง

### ต่อไป: Phase C — reroute SQL ~10 จุด (fallback/orderBy/filter ที่ยังอ่านคอลัมน์ตรง ๆ)

---

## 2026-09-16 (ต่อ) — CL-S7 Phase C + ปิดงาน CL-S7 ที่ Phase B/C

### สถานะ: ✅ commit `c241af46` · 🎯 **CL-S7 ปิดแล้ว — D/E/F/G ยกเลิก**

### 🔴 R4 — เหตุผลที่ "เลิก drop" (เจอตอนไล่ Phase C)
`AcademicYearRolloverService:200-245` ใช้ `students.class_level/class_section` เป็น **intake staging**:
`pendingStudents` = นักเรียนที่ **มี class_level แต่ยังไม่มี active enrollment** → rollover อ่านค่านี้เพื่อจัดเด็กใหม่
เข้าห้อง (`action => 'new_intake'`) ⇒ คอลัมน์ตอบคำถามที่ตาราง enrollment **ตอบไม่ได้เชิงโครงสร้าง**
("เด็กคนนี้ควรเข้าห้องไหน ตอนยังไม่มี enrollment") · accessor ช่วยไม่ได้เพราะ derive จาก enrollment
⇒ ถ้า drop = พังทางเข้าเด็กใหม่ทั้งเส้น → **เจ้าของเคาะ (ก) เลิก drop จบที่ B/C**

### Phase C (ฉบับย่อ) — ลบ dead fallback 2 จุด
พิสูจน์ด้วยข้อมูลจริงก่อนลบ: `students.class_level` มีแต่ '1'–'6' (+NULL 837) · `classrooms.grade_level`
มีแต่ 'ม.1'–'ม.6' ⇒ `where('class_level','ม.1')` **ไม่เคย match** = โค้ดตายที่หลอกว่ามีตาข่ายรองรับ
- `Classroom::getEnrolledStudentsQuery()` เหลือเส้น pivot อย่างเดียว + ตัด COUNT ที่ยิงทุกครั้ง
- `ClassroomController::show()` ลบบล็อก fallback
- **ไม่แตะ** AcademicYearRolloverService (intake) · ไม่แตะ StudentCardController/StudentCardAuditService (track 2 — ยิงที่ StudentCard ไม่ใช่ students)

### หลักฐาน Claude รันเอง
pint passed · php -l clean · **suite Classroom|Student|Card 401/401 ไม่มี failure** · grep ยืนยัน rollover intake ยังอยู่

### 🎯 สรุป CL-S7: ได้ประโยชน์จริงแม้ไม่ได้ drop
- อ่าน `$student->class_level` มาจาก **แหล่งจริง** แล้ว (enrollment) ⇒ ปัญหา data drift หายไป
- ลบโค้ดตาย 2 จุด + ตัด query ส่วนเกิน
- คอลัมน์เหลือหน้าที่เดียวที่ชัดเจน = intake staging · ถ้าจะ drop วันหน้าต้องทำ (ข) ฟิลด์ intended_* หรือ (ค) enrollment สถานะ pending ก่อน

---

## 2026-09-16 (ต่อ) — ตรวจ CL-S3 บนจอจริง → เจอบั๊กเดิมที่หลับอยู่

### สถานะ: ✅ CL-S3 ผ่านบนจอจริง · เจอ+แก้บั๊ก 500 เพิ่ม `42b3e0b3`

**วิธีตรวจ:** dev server :60088 (preview) + API :8000 · เจ้าของโปรเจคล็อกอินเอง (Claude ไม่กรอกรหัสผ่าน)
เป้าหมาย: academy 1 · classroom 85 = ม.3/7 ที่มี active 52 คนใน DB

### 🔴 เจอบั๊กที่เทสต์จับไม่ได้ — ต้องเปิดหน้าจริงถึงเห็น
CL-S3 ยิง URL ถูกแล้ว (`/classrooms/students?classroom_id=85`) **แต่ได้ 500**
สาเหตุ: `ClassroomController::getAllStudents` ใช้ `whereHas('classroomStudents', ...)` แต่ `Student`
ไม่มี relation ชื่อนั้น (มีแต่ `classroomEnrollments`) → BadMethodCallException
**เป็นบั๊กเดิมที่มีอยู่ก่อน CL ทั้งชุด** (ยืนยันว่าอยู่ใน `3f7e06d1`) แต่ **หลับอยู่** เพราะไม่เคยมีใคร
ส่ง `classroom_id` เข้ามา — `[id].vue` ส่งแต่ per_page/search · CL-S3 คือ caller แรกที่ใช้ตัวกรองนี้
⇒ แก้ชื่อ relation + เพิ่มเทสต์กันถอยหลัง (revert-check: ชื่อเดิม→แดง · ชื่อถูก→เขียว)

### ผลตรวจบนจอจริง (หลังแก้)
- network: `GET /classrooms/students?classroom_id=85&per_page=200` → **200 OK** (เดิม 500/405)
- modal "นักเรียนในห้อง ม.3/7" ขึ้น **52 แถว** = ตรงยอด active ใน DB เป๊ะ (เดิมว่างเปล่าตลอด)
- **CL-S4 ผ่านไปในตัว** — หน้าเปิดได้ผ่าน middleware `academy.permission:groups.view` (บัญชีเป็นเจ้าของโรงเรียน)
- **375px:** ไม่มี horizontal scroll (scrollWidth == clientWidth == 375) · 52 แถวขึ้นครบ ·
  คอลัมน์รหัสนักเรียนซ่อนบนมือถือตาม `hidden sm:table-cell` (ตั้งใจ) · ชื่อไทยตัดบรรทัดปกติ
- console: error ที่เหลือเป็นของรอบก่อนแก้ (buffer เก่า) — รอบหลังแก้ network เป็น 200

### บทเรียน: เทสต์ 402 เคสเขียวหมดแต่ไม่เจอบั๊กนี้ เพราะไม่มีเทสต์ไหนยิงตัวกรอง `classroom_id`
⇒ "เส้นทางที่ไม่มีใครเรียก" คือที่ที่บั๊กหลับได้นาน · การตรวจบนจอจริงคุ้มเสมอ

---

## 2026-09-17 — SC-S5 ตารางเรียน: สูตรกันชนใหม่ + กันสถานที่ + ปิด G20/G21

### สถานะ: ✅ ปิดแล้ว · agy เขียนโค้ด (สเปค `agy-sc-s5-schedule-conflict.txt`) · Claude เขียนเทสต์ + ตรวจเองทุกข้อ
รายละเอียดเต็มอยู่ใน `.agents/school-admin/11-schedule.md` §9

### สิ่งที่แก้ (backend ล้วน ไม่แตะ `ui/`)
- **G6 ขอบคาบ** — `whereBetween` (นับปลายช่วง) → ช่วงแบบ half-open `start < :end AND end > :start`
  รวมศูนย์ไว้ที่ `ClassSchedule::overlappingQuery()` จุดเดียว ที่ teacher/classroom/room ใช้ร่วมกัน
  ⇒ **จัดคาบติดกันได้แล้ว** (08:00–09:00 ต่อ 09:00–10:00) ซึ่งคือ 100% ของตารางเรียนจริง
- **กันสถานที่** — `hasRoomConflict(academy, room, semester, day, start, end, exclude)` ครบทั้ง
  `store` / `update` / `bulkStore` / `checkAvailability` (เพิ่มคีย์ `room_available`) ·
  `normalizeRoom()` ตัด+ยุบช่องว่างทั้งตอนเขียนและตอนเทียบ · ไม่ระบุสถานที่ = ไม่ตรวจ
- **G20** — `update()` ตรวจค่าหลังรวมร่าง: ไม่เหลือทั้ง `course_id` และ `title` = 422 `errors.title`
- **G21 (เจอตอนออกแบบ)** — `update()` ไม่เคยตรวจ `end_time > start_time` ⇒ ทำช่วงเวลากลับหัวได้
  และช่วงกลับหัว **ไม่มีวันชนกับใครตามสูตรใหม่** (คาบผี) → ปิดเป็น 422 `errors.end_time`

### 🔴 กับดักที่ต้องจำ: เวลาที่เก็บใน MySQL กับ SQLite ไม่ใช่ค่าเดียวกัน
คอลัมน์ `start_time/end_time` cast เป็น `datetime:H:i` ⇒ **MySQL** (ชนิด `TIME`) เก็บ `'09:00:00'`
แต่ **SQLite ตอนรันเทสต์** เก็บข้อความ `'09:00'` ⇒ เทียบแบบสตริง `'09:00' < '09:00:00'` เป็นจริง
⇒ คาบที่ "จบพอดีตอนคาบเดิมเริ่ม" ถูกนับว่าชนบน SQLite ทั้งที่ MySQL บอกว่าไม่ชน
**ทางแก้:** หุ้ม `TIME()` ทั้งสองฝั่ง (`TIME(start_time) < TIME(?)`) — มีทั้งสองฐานและคืน `'H:i:s'` เหมือนกัน
(สเปครอบแรกของ Claude สั่งให้ normalize แค่ฝั่ง bind — เทสต์จับได้ Claude แก้เอง ไม่ใช่ความผิด agy)

### 🔴 G22 (ใหม่) — unique index ระดับ DB ที่ไม่รู้จัก `status`
`class_schedules` มี `unique_teacher_schedule` / `unique_classroom_schedule` =
(teacher|classroom, semester, day, **start_time**) · ยืนยันบน MySQL จริงแล้ว
- มันกันแค่ "เวลาเริ่มตรงกันเป๊ะ" = เซตย่อยของการชนจริง (ตรรกะแอปครอบไปหมดแล้ว)
- **ไม่สนใจ `status`** ⇒ คาบที่ยกเลิกยังจองเวลาเริ่มนั้นไว้ ⇒ สร้างคาบใหม่ทับ = **500 (SQLSTATE 23000)** ไม่ใช่ 422
- แก้ต้องเป็น migration → ยกไป **SC-S11** (เทสต์ `test_cancelled_period_does_not_block` เลี่ยงเวลาเริ่มซ้ำไว้ก่อน)

### หลักฐานที่ Claude รันเอง (ไม่ได้ลอกจากรายงาน agy)
- `pint --test` ผ่าน · `php -l` clean · `grep -c whereBetween` = 0
- เทสต์ใหม่ `ClassScheduleConflictTest` **27/27 (76 assertions)** · ข้างเคียง `ClassSchedule|ClassroomManagement` **60/60**
- **revert-check:** เอาโมเดลเวอร์ชันเก่ากลับมา → แดง 16/27 ทันที (เทสต์กัดจริง ไม่ใช่เขียวเพราะไม่ได้ทดสอบอะไร)
- **ยิงจริงบน MySQL** 16 เคส (ภาคเรียน 4/2569 · วันพุธ · ห้อง 58/67 · ครู 17004/17005) ครบทั้ง
  201 ที่ควรผ่าน / 422 ที่ควรกัน / PATCH / check-availability → **ลบแถวทดสอบแล้ว DB กลับมา 5 แถว (max id = 5)**

### ต่อไป: SC-S6 (ชุดโครงคาบตั้งค่าเองได้ + กริดวาดจากคาบจริงแทน 08:00–16:00 ฮาร์ดโค้ด)

---

## 2026-09-17 (ต่อ) — SC-S6 ชุดโครงคาบเรียนตั้งค่าเองได้ + กริดวาดจากคาบจริง

### สถานะ: ✅ ปิดแล้ว (3 shard: S6a backend · S6b หน้าตั้งค่า · S6c กริดใหม่) · รายละเอียดเต็มใน `.agents/school-admin/11-schedule.md` §9

### สิ่งที่ได้
- **`schedule_period_sets`** — โรงเรียนมีโครงคาบได้**หลายชุด** ผูกเงื่อนไข `days` (1–7) และ `grade_levels`
  ย้าย unique ของ `schedule_periods` จาก `(academy_id, period_number)` → `(set_id, period_number)`
  ⇒ ชุด "โครงปกติ" กับ "วันศุกร์เลิกเร็ว" มีคาบเลข 1 พร้อมกันได้ (ของเดิมทำไม่ได้เชิงโครงสร้าง)
- **CRUD + หน้าตั้งค่า** `/academies/{name}/admin/schedule-periods` (+ เมนูซ้าย) พร้อมปุ่ม "ใช้ตัวอย่างโครงคาบมัธยม"
- **G14 ปิด** — กริดวาดจากคาบจริง จับคาบสอนเข้าแถวด้วย "ซ้อนทับมากสุด" หนึ่งคาบอยู่แถวเดียว
  และคาบที่ไม่ตรงช่วงไหนได้แถว "นอกโครงคาบ" ⇒ **ไม่มีคาบไหนหายจากจออีก**
- **G15 ปิด** — คอลัมน์วันมาจากชุด + วันที่มีคาบจริง (คาบวันเสาร์โผล่เอง) · ฟอร์มเลือกได้ครบ 1–7

### 🔴 บทเรียนสำคัญของรอบนี้: การตรวจบนจอจริงจับได้ 3 อย่างที่เทสต์+SFC compile ไม่มีวันจับ
1. **G24 — ทั้งเรพอ่าน error ของ `useApi` ผิดที่** `createApiError()` สร้างอ็อบเจกต์ใหม่ที่เก็บ body ไว้ที่ `.data`
   และ**ไม่มีคีย์ `response`** แต่หน้าเว็บ ~30 ไฟล์อ่าน `err.response?.data` (axios) หรือ `error?.response?._data` (ofetch)
   ⇒ ข้อความ 422 ที่ backend อุตส่าห์ส่งมาไม่เคยถึงผู้ใช้ — **ทำให้ผลงาน SC-S5 ทั้งชุดไม่ถึงผู้ใช้จริง**
   แก้แล้ว 2 หน้าของเมนูนี้ (พิสูจน์บนจอ: ขึ้น "ครูผู้สอนมีตารางสอนซ้ำซ้อนในเวลานี้" จริง) · ที่เหลือแยกเป็นงานต่างหาก
   **ข้อคิด: อย่าเคลมว่า FE โชว์ข้อความ error ได้ ถ้ายังไม่ได้ดูว่า error object หน้าตาอย่างไรจริง ๆ**
2. **G23 — โมดัล `z-50` เท่ากับแถบเมนูล่างมือถือ** (`fixed bottom-0 z-50` สูง 64px) ⇒ ปุ่ม "บันทึก" ท้ายโมดัล
   ถูกทับจนกดไม่โดน (ยืนยันด้วย `document.elementFromPoint` → ได้ลิงก์ "รายได้" แทนปุ่ม) · แก้หน้าใหม่เป็น `z-[60]`
   · โมดัลอื่นในเมนู admin อีก 13 จุดยังเป็นแบบเดิม → ยกไป SC-S8
3. **การจับคาบเข้าแถวต้องดูวันด้วย** ไม่ใช่ดูแต่เวลาซ้อน — คาบวันเสาร์ไปเกาะแถวของชุด "วันศุกร์" เพราะซ้อนเท่ากันพอดี
   → ให้แถวของชุดที่ใช้กับวันนั้นชนะเสมอ

### หมายเหตุเครื่องมือ: คลิกด้วยพิกัดในเบราว์เซอร์ของแอปมีสิทธิ์พลาด
`ref` ที่ได้จาก `find`/`read_page` ถูกแปลงเป็นพิกัด ณ ตอนสแกน ถ้าหน้าเลื่อนหลังจากนั้น (เช่น `form_input`
เลื่อนช่องเข้ามาในจอ) คลิกจะไปลงที่เก่า ⇒ ให้ถ่ายภาพหน้าจอใหม่ก่อนคลิกทุกครั้ง หรือใช้ `.click()` ผ่าน JS
แล้วค่อยพิสูจน์ผลจาก network/DB (ไม่ใช่เชื่อว่าคลิกติดเพราะไม่มี error)

### ต่อไป: SC-S7 (สิทธิ์ `schedule.view/manage` + หน้า "ตารางสอนของฉัน" / "ตารางเรียนของฉัน")

---

## 2026-09-17 (ต่อ) — SC-S7 สิทธิ์ตารางเรียน + หน้า "ตารางของฉัน"

### สถานะ: ✅ ปิดแล้ว (S7a backend · S7b frontend) · รายละเอียดเต็มใน `.agents/school-admin/11-schedule.md` §9

### สิ่งที่ได้
- **ด่าน 3 ชั้น**: `/schedules/my` = `schedule.view.own` · อ่านทั้งโรงเรียน = `schedule.view` · เขียน = `schedule.manage`
- **migration เติมคีย์เข้าบทบาทระบบจริง** — ถ้าเปลี่ยนแค่ route แล้วไม่เติมคีย์ **ด่านใหม่จะปิดทาง admin เอง**
  (ไม่มีบทบาทไหนถือ `schedule.manage` เลยมาแต่ไหนแต่ไร) · teacher/staff/registrar ไม่ถูกแตะเพราะมี `schedule.view` อยู่แล้ว
- **`GET /schedules/my`** คืนเป็น "บริบท" (ครู / ห้องเรียน) — คนเดียวมีได้ทั้งสองแบบ · ครูใหม่ได้กริดว่างแทนที่จะไม่มีอะไร
- **หน้า `/academies/{name}/my-schedule`** อ่านอย่างเดียว + ปุ่มลัดในแดชบอร์ดนักเรียน/ครู
- **`useScheduleGrid` composable** — ตรรกะกริด (แถวจากคาบจริง · จับคาบเข้าแถวแบบซ้อนมากสุด · คอลัมน์วัน)
  เหลือชุดเดียวในเรพ ใช้ร่วมกันทั้งหน้า admin และหน้าใหม่ (`admin/schedule.vue` −128/+5)

### ข้อจำกัดที่ต้องจำ (ไม่ใช่บั๊ก)
- **ผู้ปกครองยังดูตารางบุตรหลานไม่ได้**: `guardians` 4,504 แถว แต่ `user_id` ว่างทั้งตาราง = ยังไม่มีบัญชีผู้ปกครอง
  ⇒ จงใจไม่เขียนโค้ดสาขานี้เพราะทดสอบไม่ได้ · เมื่อมีระบบบัญชีผู้ปกครองแล้วค่อยเติมบริบทที่ 3 เข้า `my()`
- **แดชบอร์ดครู/นักเรียนเปิดด้วยบัญชีเจ้าของโรงเรียนไม่ได้** (หน้ากันด้วยบทบาทของตัวเอง) ⇒ ปุ่มลัดที่เพิ่มเข้าไป
  ตรวจได้แค่ระดับ diff + SFC compile

### 🔴 บั๊กเดิมที่เจอระหว่างเปิดแดชบอร์ดครู (ไม่เกี่ยวกับงานนี้ แยกเป็นงานต่างหากแล้ว)
`GET /api/academies/{id}/analytics/teacher-pending-assignments` ตอบ **500 ทุกครั้ง**
`Call to undefined method App\Models\Assignment::course()` — บั๊กชนิดเดียวกับที่เจอตอน CL-S3
(`whereHas('classroomStudents')`) คือ **เรียก relation ที่ไม่มีอยู่จริง** ซึ่งไม่มีอะไรจับได้จนกว่าจะยิง endpoint จริง

### ต่อไป: SC-S8 (UX/มือถือ — G16 ปุ่มลบใต้ hover + modal · G23 modal z-50 โดนแถบเมนูล่างทับ · G8 กรองครู)

---

## 2026-09-17 (ต่อ) — SC-S8 UX มือถือ: แก้ที่ต้นเหตุจุดเดียวแทนการไล่แก้ 87 ไฟล์

### สถานะ: ✅ ปิดแล้ว · รายละเอียดใน `.agents/school-admin/11-schedule.md` §9

### บทเรียนหลักของสเตปนี้: audit ก่อนลงมือ ทำให้ขอบเขตงานเปลี่ยนไปคนละเรื่อง
- **G8/G9 ปิดไปแล้ว** ตั้งแต่ SC-S4 (เช็คจาก network จริง ไม่ได้เชื่อเอกสาร)
- **ปุ่มลบใต้ hover ของ G16 หายไปแล้ว** ตั้งแต่ SC-S4 เขียนการ์ดในกริดใหม่ · โมดัลก็มี `max-h`+`overflow` แล้ว
- **G23 ใหญ่กว่าที่บันทึกไว้ 10 เท่า**: `fixed inset-0 z-50` มี **125 จุดใน 87 ไฟล์**
  ⇒ ถ้าไล่แก้ทีละโมดัลคือเสียเวลาและเสี่ยงพังมหาศาล · **แก้ที่ `BottomNav.vue` เป็น `z-40` จุดเดียว**
  (แถบเมนูล่าง = โครงของแอป ควรอยู่ใต้ overlay ชั่วคราวอยู่แล้ว · แถบข้าง/ลิ้นชักก็เป็น z-40)
  ⇒ โมดัลทั้งเรพลอยเหนือแถบเมนูทันที **โดยไม่ต้องแตะไฟล์ไหนอีกเลย**

### 🔴 กับดักที่เจอ (และเป็นเหตุผลว่าทำไมต้องเปิดจอจริงเสมอ)
**ชื่อ component ที่ Nuxt auto-import ต้องมี prefix ตามโฟลเดอร์**
`components/Common/SearchableSelect.vue` → ต้องเรียกว่า **`<CommonSearchableSelect>`**
(เหมือน `<CommonEmptyState>` / `<CommonFormField>` ที่ใช้อยู่ทั้งเรพ)
agy เขียน `<SearchableSelect>` ตามชื่อไฟล์ ⇒ **Vue ไม่เรนเดอร์อะไรเลย เงียบสนิท ไม่มี error ใน console**
และ SFC compile ก็ผ่าน · จับได้เพราะเปิดจอจริงแล้วเห็นว่าช่องเลือกห้องเรียน "หายไป"
(ตรงกับกับดักที่บันทึกไว้แล้วใน memory เรื่อง Nuxt route/component shape)

### สิ่งที่เพิ่มให้ผู้ใช้จริง
`CommonSearchableSelect` — ช่องเลือกที่ค้นหาได้ ใช้กับครู 120 คน / ห้องเรียน 53 ห้อง / คอร์ส
(พิมพ์ "ม.2/" กรอง 53 → 11 รายการ) · โฟกัสช่องค้นหาอัตโนมัติ · ปิดเมื่อคลิกนอก/กด Escape ·
touch target 44px ทุกแถว · ไม่พึ่งไลบรารีนอก (PrimeVue ในโปรเจคนี้ลงทะเบียนแค่ config ไม่ได้ลงทะเบียน component)

### ต่อไป: SC-S9 (ซ่อมผู้เรียกอื่นของ API ตารางเรียน — แดชบอร์ดครู `/schedules/today` + แท็บตารางเรียนในเมนู #8)

---

## 2026-09-17 (ต่อ) — SC-S9 ซ่อมผู้เรียกอื่นของ API ตารางเรียน

### สถานะ: ✅ ปิดแล้ว · รายละเอียดใน `.agents/school-admin/11-schedule.md` §9

### แก่นของสเตปนี้: "200 ไม่ได้แปลว่าใช้งานได้"
ทั้งสองจุดที่เอกสารบอกว่า "404" จริง ๆ กลับมา 200 ตั้งแต่ SC-S1 แล้ว แต่ยัง**อ่านข้อมูลผิด**เงียบ ๆ:
- การ์ด "ตารางสอนวันนี้": `data` เป็นอ็อบเจกต์ `{date, day_name, schedules}` แต่โค้ดรับเป็นอาเรย์
  ⇒ `.length` = undefined ⇒ เงื่อนไข "ไม่มีคาบ" ไม่เคยจริง · `v-for` วนคีย์ของอ็อบเจกต์ = การ์ดโชว์ขยะ
  และเทมเพลตอ่าน `schedule.time`/`.subject`/`.students` ซึ่งไม่มีสักคีย์ในของจริง
- แท็บตารางเรียนในเมนู #8: ปุ่ม "เพิ่มตารางเรียน" ตั้ง `showScheduleModal = true` ทั้งที่**ไม่มีโมดัลนั้นในไฟล์**
  = ปุ่มตายที่ไม่มีใครรู้ (ไม่มี error ไม่มีอะไรเกิดขึ้นเลยตอนกด)

### ตัดสินใจ: ไม่สร้างโมดัลจัดตารางซ้ำในแท็บ #8
หน้าจัดตารางเต็มรูปแบบมีแล้ว (โครงคาบ · กันชนเวลา/สถานที่ · ช่องเลือกแบบค้นหา)
แท็บ #8 จึงเป็น "มุมมองอ่าน" แล้วลิงก์ไปหน้านั้นแทน — กัน UI สร้างคาบสองชุดที่จะค่อย ๆ เพี้ยนจากกัน

### backend: `today()` เลิกคืนโมเดลดิบ
โมเดลดิบไม่มี `display_title` (accessor ที่ไม่ได้ `$appends`) และหลุด `created_by`/`notes`/timestamps ออกไป
⇒ คืนรูปเดียวกับ `index()` · เทสต์ใหม่ 5 เคสรวมเคสที่ assert ว่าคอลัมน์ภายในต้องไม่หลุด

### หมายเหตุที่มีประโยชน์ต่อรอบหน้า
เทสต์ของสเตปนี้โดน **403 จากด่านใหม่ของ SC-S7** เพราะฟิกซ์เจอร์สร้างสมาชิกที่ไม่มี `academy_role_id`
⇒ ตั้งแต่นี้ไป เทสต์ที่ยิง `/schedules` ต้องผูกบทบาทที่ถือ `schedule.view` ให้สมาชิกเสมอ (ดูตัวอย่างใน
`SchedulePermissionTest::memberWithRole()`)

### ต่อไป: SC-S10 (ฟีเจอร์ที่โรงเรียนใช้จริง) และ SC-S11 (เทสต์ + migration G22)

---

## 2026-09-18 — ปิด G22: ลบ unique index ที่ไม่รู้จัก `status` ออกจาก `class_schedules`

### สถานะ: ✅ ปิดแล้ว · รายละเอียดใน `.agents/school-admin/11-schedule.md` §9

### การตัดสินใจ (เจ้าของโปรเจคเคาะ): ลบ unique ทิ้ง ใช้ตรรกะในแอปเป็นตัวกัน
`unique_teacher_schedule` / `unique_classroom_schedule` = (teacher|classroom, semester, day, **start_time**)
- กันได้แค่ "เวลาเริ่มตรงกันเป๊ะ" = เซตย่อยของการชนจริง (08:30–09:20 กับ 09:00–09:50 ชนกันแต่ index ไม่รู้)
- ไม่สนใจ `status` ⇒ **บล็อกข้อมูลที่ถูกต้อง**: คาบที่ยกเลิกแล้วยังจองเวลาเริ่มไว้ สร้างคาบแทนไม่ได้ (500)
⇒ ตัวกันจริงคือสูตร half-open ของ SC-S5 ที่รู้จัก `status` และมีเทสต์ 29 เคส
⇒ ใส่ index **ธรรมดา** ชุดคอลัมน์เดิมกลับไป (`sched_teacher_slot_idx` / `sched_classroom_slot_idx`)
   เพื่อไม่ให้แผนคิวรีของการตรวจชนเปลี่ยน
**แลกมาด้วย:** ไม่มีกำแพงระดับ DB กันสอง request ที่ยิงพร้อมกัน — ยอมรับได้เพราะการจัดตารางทำทีละคน
และของเดิมก็กันได้แค่เวลาเริ่มตรงกันอยู่ดี

### ข้อเท็จจริงที่ตรวจก่อนลงมือ (ไม่ได้เดา)
`class_schedules` ใน DB dev **ไม่มี foreign key เลยสักตัว** (ชื่อ index ที่ลงท้าย `_foreign` เป็นแค่ index
ที่เหลือจาก dump) ⇒ ลบ unique ได้โดยไม่ชน FK · index สำหรับ query มีครบอยู่แล้ว

### `down()` ที่ไม่ลบข้อมูลของโรงเรียนเอง
ถ้าย้อนกลับแล้วเจอแถวที่ unique เดิมห้ามไว้ (เช่นคาบที่ยกเลิก + คาบใหม่เวลาเดิม ซึ่งเพิ่งสร้างได้หลัง up)
migration จะ **หยุดพร้อมบอกจำนวนกลุ่มที่ขัด** ให้คนตัดสินใจก่อน — ทดสอบเส้นนี้จริงบน MySQL แล้ว
(rollback ถูกปฏิเสธ · สถานะยังเป็น `Ran` · สคีมาไม่ถูกแตะครึ่ง ๆ กลาง ๆ) แล้วค่อยลบคู่ที่ขัดออก
rollback ก็คืน unique เดิมครบทั้งสองตัว

### ต่อไป: SC-S11 (เทสต์ที่รันได้จริง + ตัดสินใจเรื่อง `tests/Api/SchoolManagementApiTest.php` ที่ตายมานาน)

---

## 2026-09-18 (ต่อ) — SC-S11: รันเทสต์บน MySQL จริงได้แล้ว → เจอบั๊ก production ทันที

### สถานะ: ✅ ปิด SC-S11 · รายละเอียดใน `.agents/school-admin/11-schedule.md` §9

### 🔴 บั๊กที่เจอ (G26) — การตรวจชนเวลาไม่ทำงานบน MySQL มาตลอด
`ClassSchedule::overlappingQuery()` เขียน `whereRaw('TIME(start_time) < TIME(?)', [...])`
บน **MySQL 8.4 + prepared statement จริง** `TIME(?)` คืน `00:00:00` เมื่อค่าที่ผูกมามีนาทีเป็น 00
(`'09:00:00'` → `00:00:00` ❌ · `'09:15:00'` → `09:15:00` ✅ · ลิเทอรัล `TIME('09:00:00')` → ถูกต้อง)
⇒ เงื่อนไขแรกเท็จตลอด ⇒ **คาบที่ตรงชั่วโมง (คือเกือบทุกคาบจริง) จองซ้อนครู/ห้อง/สถานที่กันได้เงียบ ๆ**
เทสต์ 29 เคสของ SC-S5 เขียวมาตลอดเพราะ **sqlite ไม่มีอาการนี้**
แก้เป็น `TIME(start_time) < ?` — หุ้ม `TIME()` เฉพาะฝั่งคอลัมน์ ห้ามหุ้ม placeholder

🔴 **กติกาใหม่สำหรับทั้งเรพ:** ห้ามหุ้ม placeholder ด้วยฟังก์ชันของ SQL (`TIME(?)`, `CAST(? AS TIME)`)
ให้ส่งค่าเป็นสตริงรูปที่ถูกไปตรง ๆ แล้วหุ้มฝั่งคอลัมน์แทน

### โปรไฟล์รันเทสต์บน MySQL จริง (ของใหม่)
```bash
php artisan test:db:rebuild            # คัดลอกโครงตารางจาก DB dev → nuxnan_testing (378 ตาราง)
php artisan test -c phpunit.mysql.xml  # รันบน MySQL จริง
```
· `TEST_DB_PREBUILT=1` ในโปรไฟล์นี้สั่งให้ `RefreshDatabase` ข้าม `migrate:fresh` เหลือแค่ transaction+rollback
· `tests/TestCase.php` มีด่านกันชื่อ DB ที่ไม่มีคำว่า "testing" — กันเทสต์เขียนทับ DB จริง
· โหมดเดิม (sqlite `:memory:` ผ่าน `phpunit.xml`) **ไม่ถูกแตะเลย**

### 🔴 G25 — สร้าง DB ใหม่จาก migration ทั้งชุด**ไม่ได้** (หนี้ข้ามเมนู ยังไม่ซ่อม)
สร้าง DB เปล่าแล้ว `migrate` → ตายที่ตัวที่ 9 (`1824 Failed to open the referenced table 'academies'`)
· FK อ้างตารางที่ยังไม่ถูกสร้าง **14 จุด**
· ตารางจริง **5 ตัวไม่มี migration สร้าง** (`adverts`, `advert_viewers`, `course_ratings`, `course_wishlists`, `user_daily_claim_counters`)
· **schema drift**: `users.personal_code` migration บอก `varchar(50) NULL` แต่ DB จริง `varchar(255) NOT NULL`
· ตาราง `migrations` มี 585 แถว แต่ไฟล์เหลือ 484
⇒ เจ้าของโปรเจคเคาะว่า **ยังไม่ซ่อมรอบนี้** — ทำทางลัด (คัดลอกสคีมา) ไปก่อน

### ไฟล์เทสต์ที่ตาย: ลบทิ้งแล้ว
`tests/Api/SchoolManagementApiTest.php` — `tests/Api/` ไม่ได้อยู่ใน testsuite ไหนเลย
⇒ `php artisan test` ไม่เคยเรียก · บังคับรัน = ล้ม 23/23 · 4 endpoint ไม่มี route แล้ว
· ทุกเคสเป็น `assertStatus(200)` เปล่า ๆ (ชนกับบทเรียน SC-S9: "200 ไม่ได้แปลว่าใช้งานได้")

### เกณฑ์ที่รันเอง
สวีทตารางเรียน 90 เคส — **sqlite 90/90** และ **MySQL จริง 90/90** (279 assertions ทั้งสองฝั่ง)

### ต่อไป: SC-S10 (พิมพ์/ส่งออกตาราง · UI bulk · คัดลอกข้ามภาคเรียน · สอนแทน/งดคาบ · ภาระงานครู) · หนี้ค้าง: G25

### ผล full suite (sqlite) หลัง SC-S11 — 1811 passed · เหลือ 3 เคสที่ล้มมาก่อนแล้ว
`CourseLifecycleServiceTest` ×2 + `CourseLifecycleTest` ×1 — ค้างอยู่กับความหมายเก่าของ
`courses.status = 4` ("ปิดรับสมัคร") ยืนยันแล้วว่าล้มบนโค้ดก่อน SC-S11 ด้วย ⇒ ไม่ใช่ของรอบนี้

**ผลพลอยได้ 1 บั๊กที่ UserFactory เปิดโปง** (`ae9dc66b`)
`PointsService::updateDailyLimits()` เทียบ `where('date', '2026-09-18')` ตรง ๆ
แต่ cast `date` เขียนลงเป็น `'Y-m-d H:i:s'` — MySQL ตัดเวลาทิ้งเองเพราะคอลัมน์เป็นชนิด `DATE`
แต่ SQLite เก็บทั้งสตริง ⇒ หาแถวเดิมไม่เจอ แล้ว insert ซ้ำจนชน `unique(user_id, date)`
โผล่เมื่อผู้ใช้คนเดียวได้แต้มสองรอบในคำขอเดียว (สาขา fallback ของการรับการสนับสนุน)
ที่ไม่เคยถูกรันเลย เพราะเดิม `personal_code` ว่าง ⇒ `where('personal_code', null)` กลายเป็น
`whereNull` แล้วไปแมตช์ผู้ใช้มั่ว ๆ เป็น suggester → แก้เป็น `whereDate()`
🔴 **บทเรียน:** `where('col', $maybeNull)` ของ Laravel กลายเป็น `whereNull` เงียบ ๆ —
เทสต์ที่ข้อมูลว่างจึงเดินคนละสาขากับของจริงได้

## 2026-09-18 (ต่อ) — บัตรนักเรียนที่ดาวน์โหลดไม่มีรูป + จัดวางหัวบัตรใหม่

### สถานะ: ✅ หน้า `/student-card/admin/students/{level}/{room}` ปุ่ม "ดาวน์โหลดบัตรนักเรียน" ใช้ได้จริงแล้ว

อาการที่ผู้ใช้แจ้ง: **บนจอรูปนักเรียนขึ้นปกติ แต่ไฟล์ PNG ที่ดาวน์โหลดไม่มีรูป**
พิสูจน์ด้วยการดัก `toDataURL` ตอนกดปุ่มจริง แล้ววัดพิกเซล: โซนรูป/โลโก้โปร่งใส 63–65%

### 🔴 Root cause — html2canvas ข้ามรูปข้าม origin ไปเงียบ ๆ

UI อยู่ `:3000` แต่รูปทุกใบมาจาก `:8000` (Laravel `asset()` คืน absolute URL เสมอ)
html2canvas 1.4.1 ที่ไม่ได้สั่ง `useCORS` จะ **ไม่วาดรูปข้าม origin และไม่ error**
ทางแก้ที่ลองแล้ว**ใช้ไม่ได้ทั้งคู่** (ทดสอบใน console ของหน้าจริง):
- `useCORS: true` เฉย ๆ → `/storage/*` ไม่มี header `Access-Control-Allow-Origin`
  แม้ `config/cors.php` จะใส่ `'storage/*'` ไว้ เพราะไฟล์ static ถูกเสิร์ฟตรงโดย artisan serve/Apache
  **ไม่เคยผ่าน middleware ของ Laravel**
- `allowTaint: true` → วาดได้แต่ canvas tainted แล้ว `toDataURL()` โยน SecurityError = ดาวน์โหลดพังทั้งใบ

⇒ ต้องทำให้รูป **เป็น same-origin** เท่านั้น

### 🔴 `ui/server/middleware/storage-proxy.ts` พังมาตลอด — ตอบ 200 แต่ body ยาว 2 ไบต์

proxy `/storage/**` ตัวนี้ `return response` ที่เป็น ArrayBuffer แล้ว **h3 แปลงเป็น JSON `{}`**
⇒ รูปทุกใบที่อ้าง path สัมพัทธ์ในเรพแตกเงียบ ๆ มานาน (landing badge, โลโก้ในหน้า print ฯลฯ)
แก้เป็น `$fetch.raw` + `Buffer.from(response._data)` + `send(event, buffer)`
และเลิก hardcode `http://localhost:8000` → อ่านจาก `useRuntimeConfig(event).public.apiBase`
(ไม่งั้น production พังแน่ เพราะ `www.nuxnan.com` ≠ `api.nuxnan.com`)

🔴 **กับดักที่กินเวลานานที่สุดในรอบนี้:** ใน template **ห้ามเขียน `<img src="/storage/xxx.png">` แบบ static**
Vue `transformAssetUrls` จะ import มันเป็น build asset แล้วหาไฟล์ใน `ui/public/` ถ้าไม่มีไฟล์จริงตรงนั้น
Vite จะ **404 ทั้งโมดูลของหน้านั้น** ทั้งที่ SSR ยัง render 200 → หน้าขึ้น "500 - Page Not Found"
โดยไม่มี syntax error ให้เห็น (`ui/public/storage/` มีจริงแต่มีแค่ badge/banner/landing)
⇒ ต้องผูกเป็น binding เสมอ (`:src="logoUrl"` โดย `const logoUrl = '/storage/...'`)
บันทึกไว้ใน memory `project-storage-url-traps` แล้ว

### 🔴 อีกหนึ่งอาการที่ผู้ใช้เจอ: "เปิดคนละโปรแกรมเห็นไม่เหมือนกัน"

ไม่ใช่บั๊ก — เป็น **ไฟล์คนละไฟล์** Chrome เซฟรอบสองเป็น `... (1).png` ไฟล์เก่าที่พังยังอยู่ชื่อเดิม
แกะทั้งสองไฟล์วัด alpha แล้ว: ไฟล์เก่าโปร่งใส 73.6% (โซนรูป/โลโก้ 100%) · ไฟล์ใหม่ทึบ 100%
ถึงอย่างนั้นก็เปลี่ยน `backgroundColor: null` → `'#ffffff'` ให้ PNG ทึบเสมอ
จะได้ไม่เพี้ยนตามพื้นหลังของโปรแกรมที่เปิด

⚠️ **ผลข้างเคียงที่ต้องรู้:** proxy เก่าส่ง `Cache-Control: max-age=31536000` มาพร้อม body 2 ไบต์
เบราว์เซอร์ที่เคยเปิดหน้านี้ก่อนแก้จะ **แคชรูปเสียไว้ 1 ปี** ต้อง hard refresh หนึ่งครั้ง
(ยืนยันแล้ว: `fetch` ปกติได้ 2 ไบต์ · `cache:'reload'` ได้ 234,454 ไบต์)

### จัดวางหัวบัตรใหม่ตามที่เจ้าของโปรเจคสั่งทีละสเต็ป (การ์ดกว้าง 1248 → export 7488×4608)

| องค์ประกอบ | ค่าสุดท้าย |
|---|---|
| แถบ "บัตรประจำตัวนักเรียน" | `top-[120px] right-[20px] px-[14px] pt-0 pb-[14px]` · 26/18px · `opacity-90` |
| โลโก้ | `mt-[34px]` (เดิม `mt-10`) |
| บล็อกชื่อ/ที่อยู่โรงเรียน | `-mt-[14px]` (เดิม `-mt-2`) |
| โซนเนื้อหา | `px-[2%] pt-[2.45%] pb-[2%]` (เดิม `p-[2%]`) |
| แถวข้อมูล 5 แถวล่าง | เพิ่ม `-mt-2` บีบรวม 36px |

ระยะที่วัดได้: แถบห่างเบอร์โทร 13px · โลโก้ห่างรูปนักเรียน 12px · Expiry Date ห่างแถบล่าง 24px

🔴 **กับดักที่ต้องจำ:** แถวหัวบัตรเป็น `flex items-center` — การเปลี่ยน margin-top ของลูก
**ขยับจริงแค่ครึ่งเดียว** ของค่าที่ใส่ (flex เฉลี่ยระยะกึ่งกลางใหม่) สั่งขึ้น 3px ต้องใส่ 6px
ดีไซน์ของแถบพอร์ตสัดส่วนมาจาก `ui/components/student-card/StudentCardItem.vue` (การ์ดหน้า public)

### เกณฑ์ที่รันเอง (ไม่เชื่อรายงาน agy)
- `git diff --stat` + อ่าน diff ทุกบรรทัด · compile SFC ด้วย `@vue/compiler-sfc` ผ่าน
- `curl localhost:3000/storage/...` → `200 image/jpeg 336790` (md5 ตรงกับไฟล์บนดิสก์) · ยิงขนาน 40 ไฟล์ ไม่มีเพี้ยน
- กดปุ่มดาวน์โหลดจริงในเบราว์เซอร์ทุกครั้งที่แก้ แล้ววัดพิกเซล: **ทึบ 100%** · โซนรูป 23,301 สี · โลโก้ 9,420 สี
- 375px: ไม่มี horizontal scroll (375/375) · โลโก้ 47/47 · รูปนักเรียน 43/44

### ของค้างที่ไม่ได้แก้รอบนี้ (ไม่ใช่ของใหม่)
1. นักเรียน 1 คนใน ม.2/6 (`11589.png`) DB ชี้ไปที่ไฟล์ที่ไม่มีบนเซิร์ฟเวอร์ — ปัญหาข้อมูล
2. **การ์ดบนจอ 375px อ่านไม่ได้** เพราะตัวอักษรเป็น px ตายตัว (`text-[46px]`, `w-[284px]`)
   ในกล่องที่กว้างตาม % — ทั้งหน้าไม่ล้นแนวนอน แต่ตัวการ์ดล้นทับกันเอง มีมาก่อนแล้ว
3. หน้านี้ตั้ง `requestFilter` เริ่มต้นเป็น `'with_request'` ห้องที่ไม่มีคำร้องจะเห็น
   "ไม่มีนักเรียนตรงตามตัวกรอง" ทั้งที่มีนักเรียน ต้องกด "ทั้งหมด" ก่อน

## 2026-09-20 — บัตรนักเรียน: การ์ดบนจอย่อด้วย transform + ลดขนาดไฟล์ที่ดาวน์โหลด

### สถานะ: ✅ ต่อจากงาน 2026-09-18 (`24fe66ce` / `3951bb94`) — หน้า `/student-card/admin/students/{level}/{room}`

### 🔴 ปัญหา: การ์ดบนจอสวยเฉพาะตอนกว้าง 1248px เป๊ะ ๆ

กล่องการ์ดกว้างตาม % (`w-full aspect-[1.95/1.20]`) แต่ทุกอย่างข้างในเป็น px ตายตัว
(`text-[46px]`, `w-[284px]`, `top-[113px]`) พอกล่องหดแต่ตัวอักษรไม่หด ทุกอย่างชนกันหมด
วัดจริงก่อนแก้ (ระยะแถบ "บัตรประจำตัวนักเรียน" ถึงเบอร์โทร · เนื้อหาที่ล้นพ้นขอบล่างการ์ด):

| กว้าง | แถบ ↔ เบอร์โทร | เนื้อหาล้น |
|---|---|---|
| 1248 | +12px | พอดี |
| 1100 | −103px | 67px |
| 984 (จอ 1024) | −259px | 346px |
| 375 | −192px | 1,044px |

### ทางแก้: เลย์เอาต์คงที่ 1248×768 แล้วย่อทั้งใบด้วย `transform: scale(k)`

- `k = gridWidth / 1248` วัดด้วย `ResizeObserver` ที่ grid ของการ์ด (ทุกใบใช้ค่าเดียวกัน)
- `transform-origin: top left` + wrapper สูง `768*k` พอดี ⇒ ไม่มีที่ว่างเหลือ ไม่มี horizontal scroll
- ค่า px ที่จูนหัวบัตรมาทั้งหมด **ไม่ต้องแตะเลยสักตัว** — บนจอทุกขนาดคือ "ภาพย่อ" ของไฟล์ที่ดาวน์โหลด

🔴 **กับดัก:** html2canvas จะ render ตาม transform ที่ติดอยู่บน element ⇒ ไฟล์จะเล็กตามจอ
แก้ด้วย `onclone` ล้าง transform บน **สำเนา** ที่มันโคลนไป + ล็อก `width/height` ไว้ที่ 1248×768
(บนจอจริงไม่กระพริบ เพราะไม่ได้แตะ DOM จริง)
ยืนยันแล้ว: กดดาวน์โหลดจากจอ 1280 / 1024 / **375** ได้ไฟล์เหมือนกันทุกประการ

### ลดขนาดไฟล์: `scale: 6` → `2`

ไฟล์เดิมใบละ ~9.5 MB (ดูจาก Downloads จริงของเจ้าของโปรเจค)

| | เดิม scale 6 | ตอนนี้ scale 2 |
|---|---|---|
| ขนาดภาพ | 7488×4608 | 2496×1536 |
| ไฟล์ PNG | ~9,300 KB | **1,959 KB** (−80%) |
| DPI ตอนพิมพ์เท่าบัตร CR80 (85.6mm) | 2,222 | **741** |

มาตรฐานงานพิมพ์ 300 DPI ⇒ ยังเหลือเกินสองเท่า · ครอปพิกเซล 1:1 ดูแล้วตัวอักษรยังคม ไม่มีขอบหยัก
ทางเลือกที่วัดไว้แล้วเผื่ออนาคต: `scale 1.5` ≈ 1.1 MB · `scale 1` ≈ 600 KB · JPEG q92 ที่ scale 2 = **567 KB**

### จัดหัวบัตรรอบสุดท้าย (ค่าที่เจ้าของโปรเจคเคาะทีละสเต็ป)

แถบ Student Card: `top-[113px] right-[20px] px-[14px] pt-0 pb-[19.5px] rounded-md` · 26/18px · `opacity-90`
บรรทัดไทยในแถบใส่ `-mt-[1.5px]` เพิ่ม

🔴 **บทเรียนเรื่องการจัดกึ่งกลางแนวตั้งกับฟอนต์ไทย:** `py-[9px]` เท่ากันบน-ล่าง **ตาเห็นไม่เท่า**
เพราะ Noto Sans Thai จอง leading เหนือตัวอักษรไว้เยอะกว่าใต้ (เผื่อสระบน/วรรณยุกต์)
สแกนพิกเซลในไฟล์ที่ export จริงได้: ช่องว่างเหนือตัวอักษร 26.3px แต่ใต้เหลือ 5.3px
ต้องชดเชยด้วย padding ที่ไม่เท่ากัน — หลังแก้วัดได้ 15.8 / 15.8 พอดี
**วิธีตรวจ:** สแกนแถวพิกเซลในภาพ export หาสีตัวอักษรบนพื้น `bg-blue-700` (อย่าเชื่อ `getBoundingClientRect`
ของ element เพราะมันคือกล่อง line-box ไม่ใช่ตัวอักษรจริง) — และอย่าลืมว่าบรรทัดที่มี `opacity-90`
จะไม่ใช่สีขาวสนิท (232,237,251) ต้องผ่อนเกณฑ์ตรวจสีให้ครอบคลุม

### ของค้าง (ไม่ใช่ของรอบนี้)
ห้อง ม.5/3 มี 4 คนที่ DB ชี้ไปยังไฟล์รูปที่ไม่มีบนเซิร์ฟเวอร์ (`2398.jpeg`, `2923.png`, `2924.jpeg`, `2925.jpeg`)
Laravel ตอบ 403 · proxy ตอบ 404 — ปัญหาข้อมูลชุดเดียวกับ `11589.png` ของ ม.2/6

### 🔴 ตัดสินใจแล้ว (2026-09-20): หน้าเพจกับไฟล์ที่ดาวน์โหลด "ไม่ตรงกัน" ถือว่าปกติ — ไม่ต้องแก้

ตัวหนังสือในไฟล์ export อยู่**สูงกว่า**ที่เบราว์เซอร์วาดบนหน้าเพจ ~24px (~3% ของความสูงการ์ด)
ส่วนรูปนักเรียน โลโก้ QR และกรอบสีทุกกรอบ ตรงกันสนิท — ตรวจแล้วไม่ใช่การสลับคน
(กดปุ่ม index 0/10/20 ชื่อไฟล์กับเนื้อในภาพตรงกับการ์ดบนหน้าทั้งสามใบ)

**สาเหตุ:** html2canvas คำนวณเส้นฐานตัวอักษรจาก `font-size` ไม่นับ half-leading ของ `line-height`
แต่เบราว์เซอร์นับ · ฟอนต์ไทยมี ascent สูงมาก ระยะเลยเพี้ยนเยอะ
วัดยืนยันแล้วด้วย ink ของเลข `5980`: เบราว์เซอร์ y 282.7 · ไฟล์ y 258.5

🔴 **กติกาที่ตามมา: ทุกครั้งที่จูนตำแหน่งบนการ์ด ให้วัดจาก "ไฟล์ที่ดาวน์โหลด" เท่านั้น**
หน้าเพจเป็นตัวอย่างคร่าว ๆ เจ้าของโปรเจคเคาะแล้วว่าไม่ต้องแก้
(ทางเลือกที่เสนอแล้วไม่เอา: ให้หน้าเพจโชว์ภาพที่ html2canvas เรนเดอร์แทน DOM ·
บีบ `line-height` ทุกบรรทัดให้เท่า font-size แล้วจูนใหม่ทั้งใบ)

## 2026-09-20 (ต่อ) — 🏁 ปิดงานบัตรนักเรียน (สรุปส่งต่อ)

### สถานะ: ✅ ปิดงาน · 5 commit · push ขึ้น origin/main แล้ว

```
24fe66ce  fix(ui): proxy /storage/** ส่งไบต์รูปจริง แทน JSON ว่าง 2 ไบต์
3951bb94  fix(ui): บัตรนักเรียนที่ดาวน์โหลดไม่มีรูป + จัดวางหัวบัตรใหม่
a49c3746  docs: worklog รอบแรก
a034edd0  fix(ui): การ์ดบนจอย่อด้วย transform + ลดไฟล์จาก 9.5MB เหลือ 2MB
cf2de7a5 / f53f32da  docs: worklog + ข้อสรุปเรื่องตำแหน่งตัวอักษร
```

ไฟล์ที่แตะทั้งงาน มีแค่ 2 ไฟล์: `ui/server/middleware/storage-proxy.ts` ·
`ui/pages/student-card/admin/students/[level]/[room].vue` (ฝั่ง Laravel ไม่ได้แตะเลยสักบรรทัด)

### ค่าพิกัดสุดท้ายของการ์ด (ระบบพิกัด 1248×768 — ใช้อ้างอิงถ้าต้องจูนอีก)

| จุด | ค่า |
|---|---|
| แถบ "บัตรประจำตัวนักเรียน" | กล่อง x 973–1227 · y 114–187 (สูง 73) · `top-[113px] right-[20px] px-[14px] pt-0 pb-[19.5px]` |
| ตัวอักษรในแถบ | 26/18px · `opacity-90` · บรรทัดไทยมี `-mt-[1.5px]` · ช่องว่างเหนือ/ใต้ ink = 15.8/15.8 |
| โลโก้ | `mt-[34px]` · ขอบบน y 16 |
| บล็อกชื่อ/ที่อยู่โรงเรียน | `-mt-[14px]` · ที่อยู่ y 104–150 สิ้นสุด x 960 (ห่างแถบ 13px) |
| โซนเนื้อหา | `px-[2%] pt-[2.45%] pb-[2%]` · บรรทัดแรก y 185 · บรรทัดท้าย y 711 (ห่างแถบล่าง 24px) |
| รูปนักเรียน | `w-[30%] h-[80%]` ไม่มี mt · y 185–631 (ห่างโลโก้ 12px) |
| ไฟล์ที่ได้ | 2496×1536 · PNG ~1.9MB · ทึบ 100% |

### ของค้างที่ยังไม่ทำ (ไม่ใช่บั๊กจากงานนี้)

1. **รูปนักเรียนหายจาก DB ที่ชี้ไฟล์ผิด** — ม.2/6 `11589.png` · ม.5/3 `2398.jpeg`, `2923.png`,
   `2924.jpeg`, `2925.jpeg` (Laravel ตอบ 403 เพราะไม่มีไฟล์จริง) ควรมีสคริปต์ตรวจทั้งระบบ
2. **ตัวกรองเริ่มต้นของหน้าเป็น `with_request`** ห้องที่ไม่มีคำร้องจะเห็น "ไม่มีนักเรียนตรงตามตัวกรอง"
   ทั้งที่มีนักเรียนเต็มห้อง ต้องกด "ทั้งหมด" ก่อน — ยังไม่ได้ถามเจ้าของโปรเจคว่าตั้งใจหรือไม่
3. **`Cache-Control: max-age=31536000` ใน storage-proxy** ยังอยู่ — เบราว์เซอร์ที่เคยโดน
   response พัง 2 ไบต์จะจำไว้ 1 ปี (ต้อง hard refresh ครั้งเดียว) ถ้าจะกันปัญหานี้ในอนาคตควรลดลง
4. **การ์ดยังไม่มีหน้าหลัง** — `StudentCardBack.vue` มีอยู่ใน `components/learn/student-card/`
   แต่หน้าแอดมินนี้ไม่ได้ใช้

### ถ้าจะทำต่อ — อ่านตรงนี้ก่อน
- จูนตำแหน่งบนการ์ด **วัดจากไฟล์ที่ดาวน์โหลดเท่านั้น** (เหตุผลอยู่หัวข้อก่อนหน้า)
- ค่า px ทุกตัวอ้างอิงระบบพิกัด 1248×768 เสมอ ไม่ต้องคิดเรื่องความกว้างจอ
- แถวหัวบัตรเป็น `flex items-center` — แก้ margin ได้ผลจริงครึ่งเดียวของค่าที่ใส่
- ห้ามเขียน `<img src="/storage/...">` แบบ static ใน template (Vite จะ 404 ทั้งโมดูล)

## 2026-09-21 — บัตรนักเรียน: ชื่อยาวตกบรรทัด · คำนำหน้าตามอายุ · วันที่ 2 ภาษาไม่ตรงกัน

### สถานะ: ✅ 2 commit — `1728e994` (api +2) · `1f9f7e3e` (ui +88/−30)

เคสที่เจ้าของโปรเจคแจ้ง: ม.4/4 รหัส 12446 `ซารีฟาฮ์นูรีอัน สาเหะอาแซ`
ชื่อยาวจนตกบรรทัด → แถวข้อมูลที่เหลือถูกดันลง → บรรทัดท้ายล้นออกนอกบัตร 58px

### 1. ชื่อต้องอยู่บรรทัดเดียวเสมอ

🔴 ของเดิม `studentThaiPrefixName()` **นับจำนวนตัวอักษร** (`fullLength > 20 → 42px`)
ซึ่งพลาดเพราะอักษรไทยกว้างไม่เท่ากัน — เคสนี้นับได้ 24 ตัว เลือก 42px แต่ยังล้นอยู่ดี
เปลี่ยนเป็น **วัดความกว้างจริงด้วย canvas `measureText`** เทียบกับที่ว่างจริง 505px
(วัดจากขอบขวาของ `:` ถึงขอบขวาคอลัมน์ในระบบพิกัด 1248)

ลำดับย่อ: คำนำหน้าเต็ม → คำนำหน้าย่อ (ด.ช./ด.ญ./น.ส.) → ลดขนาดทีละ 1px (พื้น 28px ไทย / 22px อังกฤษ)
+ `whitespace-nowrap` กันไว้อีกชั้น · บรรทัดอังกฤษก็ตกบรรทัดเหมือนกัน แก้ด้วยวิธีเดียวกัน

⚠️ `measureText` ต้องรอฟอนต์โหลดก่อน ไม่งั้นวัดด้วยฟอนต์ fallback แล้วได้ขนาดผิด
ใช้ `document.fonts.ready` เซ็ต ref แล้วอ้างถึง ref นั้นในฟังก์ชันเพื่อให้ Vue คำนวณใหม่

**ตรวจทั้งโรงเรียน 53 ห้อง 2,092 คน** (รันอัลกอริทึมเดียวกันกับข้อมูลจาก API ทุกห้อง):
ตกบรรทัด 0 คน · ต้องย่อขนาด ไทย 70 (3.3%) อังกฤษ 57 (2.7%) · เล็กสุดที่ใช้จริง ไทย 35px อังกฤษ 27px
**ไม่มีใครชนเพดานล่าง** · ทุกใบบรรทัดท้ายจบที่ y 711 ห่างแถบล่าง 24px เท่ากันหมด

### 2. คำนำหน้าเปลี่ยนเป็น นาย/นางสาว เองเมื่ออายุครบ 15 ปี

คำนวณจาก `birth_date` · 🔴 **ระหว่างทางเจอว่านักเรียน 482 คนไม่มี `title_prefix_th` เลย**
(ม.1/1 ห้องเดียว 7 คน) บัตรจึงไม่มีคำนำหน้า — แต่คอลัมน์ `students.gender` มีครบ
ตรวจแล้ว **ตรงกับคำนำหน้าเดิม 100% ไม่ขัดกันสักเคสใน 2,222 คน** (`1` = ชาย · `0` = หญิง)
⇒ เพิ่ม `gender` เข้า `RoomStudentResource` แล้วใช้เป็นแหล่งหลัก (คำนำหน้าเป็นตัวสำรอง)

ลำดับตัดสินว่าเป็นผู้ใหญ่: อายุจากวันเกิด → คำนำหน้าเดิมใน DB → ระดับชั้น (ม.4 ขึ้นไป)
(ไม่มีวันเกิด 492 คน · ไม่มี gender 227 คน)

### 3. วันเกิด/วันหมดอายุ 2 ภาษาไม่ตรงกัน

ไม่ใช่คนละวัน แต่ `en-US` เรียง **เดือน/วัน/ปี** ส่วนบรรทัดไทยเรียง วัน/เดือน/ปี
`06/07/2572` เทียบกับ `07/06/2029` เลยอ่านเป็นคนละวัน → เปลี่ยนเป็น `en-GB`
(ก่อนหน้านี้ไม่มีใครทักเพราะบัตรส่วนใหญ่วันที่ > 12 เช่น 15/05 ซึ่งสลับแล้วยังอ่านออก)

### เกณฑ์ที่รันเอง
- สวีปทั้ง 53 ห้องด้วยอัลกอริทึมจริง + เปิดหน้า ม.1/1 (43 ใบ) ม.4/4 (31 ใบ) ม.2/7 (45 ใบ) วัด DOM ซ้ำ
- กดดาวน์โหลดจริงกับเคสหนักสุดของโรงเรียน (ม.2/7 `ด.ช.มูฮัมหมัดรอมฎอน แวดือราแม` 35px/27px)
  ได้ไฟล์ 2496×1536 ครบทุกแถว ไม่มีอะไรล้น
- `./vendor/bin/pint --test` ผ่าน

## 2026-10-11 — #14 บุคลากร: audit ขั้น [1]+[2] เสร็จ (พบ gap 15 ข้อ)

### สถานะ: 🔴 สแกนโค้ด + เขียนไฟล์รอง [`14-staff.md`](school-admin/14-staff.md) เสร็จ · ยังไม่ส่ง step ให้ agy · รอเจ้าของเคาะ Q1–Q4

ไล่ตามลำดับเมนูต่อจาก #12 คอร์ส / #13 หลักสูตร → เข้า **#14 บุคลากร** (เดิม ⚪)

**ขอบเขตจริง:** backend มี 4 โมดูลย่อยครบ (staff profile+position · attendance · leave · payroll)
แต่ **UI มีแค่ staff profile + position** (`admin/staff.vue`) — attendance/leave/payroll ไม่มีหน้า admin เลย (G15)

**P0 สิทธิ์ (พิสูจน์จาก route + seed `2026_08_29_000002`):** กลุ่ม `staff`/`payroll` ทั้งก้อน + เส้นเขียนของ
`staff-attendance`/`leave-requests` gate ด้วยแค่ `staff.view` ⇒ teacher/registrar (มีแค่ staff.view)
**เพิ่ม/ลบบุคลากร · อ่าน/สร้าง/อนุมัติ/จ่ายเงินเดือน · อนุมัติใบลา** ได้ผ่าน API ตรง (G1–G4) — payroll อ่อนไหวสุด

**P1 contract (เมนูใช้งานไม่ได้จริง):** index คืน LengthAwarePaginator ทั้งก้อนใต้ `data` แต่ FE อ่านเป็นอาเรย์+`pagination`
แยก → ตารางวนคีย์ขยะ (G5) · create 422 เสมอ (FE ส่ง `employee_type` · BE validate `employment_type` G6 ·
`department` string vs `department_id` G7) · update/status เป็น `api.put` ชน route `PATCH` → 405 (G8) ·
filter สถานะ → 500 เพราะไม่มี `scopeByStatus`/`scopeByType` (G9) · การ์ด active/on_leave = 0 (summary คืน `by_status` map G10) ·
vocab ไม่ตรง (FE `retired`/`intern` · BE `suspended`/`terminated`/`temporary` G11/G12) · prefill edit อ่านผิดฟิลด์ (G13) ·
`pos.staff_count` ไม่มี withCount (G14)

**หมายเหตุที่ตรวจแล้วว่า "ไม่ใช่ gap":** `user.avatar` เป็น accessor ที่ `$appends` อยู่ (โหลด `profile_photo_path` พอ) ·
`{academy}` bind ด้วย id (default) ตรงกับที่ FE ส่ง id — ไม่ชนแบบ #11

**Q ที่รอเคาะ:** Q1 สิทธิ์อ่าน/จ่าย payroll (staff.view/manage หรือ finance.*) · Q2 รูป response (`{data,pagination}` house style?) ·
Q3 scope รอบนี้ (ปิด P0+P1 ของ staff ก่อน · G15 เฟสถัดไป?) · Q4 department เป็น select department_id (#9)?

แตก step ไว้แล้ว ST-S1..S7 ใน [`14-staff.md`](school-admin/14-staff.md) §7 — เริ่มเมื่อ Q เคาะ

## 2026-10-21 - Typing training refresh
- Updated TypingGameSetup, KeyTrainingMode, VirtualKeyboard, Hand3DOverlay, typing/play and TH/EN messages. Fixed right-thumb mirroring and camera cropping; added studio visuals, hand preview, queue and feedback. Preserved existing dirty dependency/hand-guide work.
- Vue compilation and Three.js anatomy/camera checks passed; no connected browser for visual verification, no full build or commit. See latest-analysis entry.


## 2026-10-21 — Typing other modes Vikinger refresh (complete; branch main)
- User authorized implementation; game identity uses Vikinger per explicit instruction.
- Files: ui/components/games/typing/modes/{WordTypingMode,TimeAttackMode,SentenceTypingMode,MonsterBattleMode,FallingWordsMode,LetterRunnerMode}.vue; ui/components/games/typing/ui/{TypingModeHeader,TypingStatsBar,TypingComboDisplay,TypingInput,TypingWordDisplay}.vue; ui/pages/Play/Games/typing/result.vue; ui/tests/typing-input.spec.ts.
- Added shared mode identity/progress, responsive HUD, combo milestones, localized gameplay/results, replay goals and loading recovery. Corrected premature input clearing and duplicate v-model assignment, IME confirmation handling, async countdown cleanup and sentence character spacing. Both arcade health bars now use responsive Vue HUD only.
- TH/EN typingArena messages and typing/play.vue measured-result fallback were added preserving existing edits, then included by concurrent external commits; latest baseline contains them. Key Training, keyboard and hand work preserved.
- Verified ourselves: 13 SFC compilations; 4 Vitest integration regressions; TH/EN JSON; git diff --check; Chrome five visible modes at 375/768/1280 with actual API words (no overflow/page errors); complete word round/results/replay; sentence Enter/spaces; arcade typed targets score/combo; sentence/arcade failed-load recovery and dark rendering.
- Smoke tests deliberately intercepted session POSTs to avoid synthetic database records. Saved-session backend behavior unchanged, full build not run. Letter Runner remains hidden in lobby as before; only shared header added and SFC compiled. User requested committing this completed change; no required implementation remains.

## 2026-10-25 — Consolidated Progressive Stages Directly Into Existing `KeyTrainingMode` (complete; branch main)
- **Task:** Upgrade the existing `key_training` mode (`KeyTrainingMode.vue`) in-place to feature progressive keyboard-row levels and sub-stages (starting with 15 Home Row stages), and remove duplicate `/curriculum` routes/buttons from earlier work while preserving player data.
- **Backend files:**
  - `database/migrations/2026_10_23_130000_create_typing_stages_tables.php` (`typing_stages`, `typing_user_stages`, `typing_sessions.stage_id`).
  - `app/Models/TypingStage.php`, `app/Models/TypingUserStage.php`, `app/Models/TypingSession.php`.
  - `database/seeders/TypingCurriculumSeeder.php` (seeded 60 stages across Levels 1–4 for both `th` and `en`: 15 Home Row + 5 Top Row + 5 Bottom Row + 5 Mixed per language).
  - `app/Services/TypingCurriculumService.php` (server-side authoritative WPM/accuracy calculation, sequential stage & level unlocking, 2-of-3 exam window check, weak keys tracking).
  - `app/Http/Controllers/Api/Play/Typing/TypingCurriculumController.php`.
  - `routes/play/game.php` (4 endpoints under `/api/typing/curriculum`).
  - `tests/Feature/Play/Typing/TypingCurriculumTest.php` (7 feature tests, 5,691 assertions).
- **Frontend files:**
  - `ui/components/games/typing/modes/KeyTrainingMode.vue` (in-place progressive level & stage map, resume button, multi-set prompt drill studio, `VirtualKeyboard`, `Hand3DOverlay`/`FingerGuide`, post-round weak-key breakdown and pass/fail diagnostics).
  - `ui/pages/Play/Games/typing/play.vue` (bypasses legacy 5-lesson setup screen when `selectedMode === 'key_training'`).
  - `ui/pages/Play/Games/typing/index.vue` (restored clean lobby without duplicate curriculum buttons/banners).
  - Removed `ui/pages/Play/Games/typing/curriculum/` (`index.vue` and `[stageId].vue`).
  - `ui/composables/useTypingCurriculum.ts` & `ui/tests/typing-curriculum.spec.ts`.
- **Verification:**
  - MySQL seeded with 60 stages (`th` + `en`, Levels 1–4); existing player records in `typing_sessions` and `typing_user_stages` preserved.
  - PHPUnit (`TypingCurriculumTest`): 7 tests, 5,691 assertions passed.
  - Vitest: 8 tests in `tests/typing-curriculum.spec.ts` and `tests/typing-input.spec.ts` passed.
  - Vue SFC compilation verified for `index.vue`, `play.vue`, and `KeyTrainingMode.vue`.
  - Laravel Pint passed on all backend PHP files.

## 2026-10-30 — Route warnings resolution & typing curriculum legacy URL support (complete; branch main)
- **Task:** Resolve duplicate route name warning for courses catch-all page and add legacy URL support + query-mode synchronization for typing curriculum without re-creating curriculum menus/tabs.
- **Root Cause & Fix 1 (Duplicate Course Route Name):**
  - Nuxt's file-based route generator (`unrouting`) generates route names based on folder and param segment names (`courses/[slug]` and `courses/[...slug]` both yielded `courses-slug`) prior to AST extraction of `definePageMeta`.
  - Renamed `ui/pages/courses/[...slug].vue` -> `ui/pages/courses/[...path].vue` and set `name: 'courses-legacy-redirect'` in `definePageMeta`.
  - Redirection target in middleware reads `to.params.path || to.params.slug`, preserving redirect behavior to `/Learn/Courses/${targetPath}`.
  - Public course details page (`ui/pages/courses/[slug].vue`) retains route name `courses-slug`. Nuxt startup/build warning eliminated.
- **Root Cause & Fix 2 (Typing Curriculum Legacy URLs & Mode Selection):**
  - Added compatibility redirect routes:
    - `ui/pages/Play/Games/typing/curriculum/index.vue`: Redirects `/play/games/typing/curriculum` (with alias `/curriculum`) to `/play/games/typing/play?mode=key_training` preserving query parameters.
    - `ui/pages/Play/Games/typing/curriculum/[stageId].vue`: Redirects `/play/games/typing/curriculum/:stageId` (with alias `/curriculum/:stageId`) to `/play/games/typing/play?mode=key_training&stageId=:stageId` preserving query parameters.
  - Updated `ui/pages/Play/Games/typing/play.vue`:
    - Reads `route.query.mode` upon mounting and route change; sets `store.selectedMode` before component rendering so direct links or page refreshes retain `key_training` instead of falling back to default `word_typing`.
  - Updated `ui/pages/Play/Games/typing/index.vue`:
    - Sends `query: { mode: store.selectedMode }` on start to persist any selected game mode across refreshes.
  - Updated `ui/components/games/typing/modes/KeyTrainingMode.vue`:
    - Dynamically syncs `selectedLevel` and `selectedLang` to match deep-linked `stageId`.
    - Added `watch(() => route.query.stageId)` for in-page stage updates.
    - Maintains backend unlocking rules: unlocked stages go to ready/play; locked stages set `stageError` and remain on the stage selection map.
- **Verification:**
  - `npx nuxt prepare`: 0 warnings, clean route table.
  - Vitest: 9 test files, 81 tests passed (added 11 tests in `tests/typing-routing.spec.ts`).
  - PHPUnit: `TypingCurriculumTest` 7 tests, 5,691 assertions passed.
  - `@vue/compiler-sfc`: All 7 related SFC components compiled cleanly.


## 2026-12-16 — DS4 documentation clarification (documentation only)
- User requested documenting the later approved course direct donation claim policy; no application code changed.
- Updated `.agents/school-tier-monetization.md`: campaign claims still pay full `points_per_claim`; direct donation claims use the four-way percentage split (210/30/20/10 at cost 270), missing-referrer fallback, rounding and reservation.
- Evidence: Claude session `9d64d5dc-e477-49b5-a872-cdcc4edd8580`, lines 606/610 (explicit split proposal followed by implementation approval), 835/839 (reported split followed by commit approval), 1187 (merge approval); course implementation commit `fc7c5b02`.
- Validation: scoped documentation diff/read-back and archive tag hash check; no runtime tests needed. Archive tag preserved; no commit created.


## 2026-12-16 — Monetization audit final handoff for Claude
- See `.agents/monetization-audit-handoff-2026-12-16.md` for full evidence, session approval, worktree absence and verification of origin/main b7cbca48 plus unchanged archive tag at b49a2d2f.
- Prepared at user request after successful commit/tag pushes; handoff documents are not committed/pushed. Direct notification to Claude was unavailable; receipt is not confirmed.

## 2026-12-16 — Claude verified Codex's DS1/DS4/DS5/DS6/DS8/#13, found a real DS2 bug (documentation only, no code changed)
- User asked Claude to check Codex's handoff (`monetization-audit-handoff-2026-12-16.md`) against the live code and reconcile docs/memory.
- Verified against code: worktree absence, archive tag, origin/main sync, DS4 split formulas in `CourseClaimService`/`AcademyClaimService`/`CoursePointAccountService::grantCampaignClaim` — all match the doc exactly. No discrepancies.
- Then walked `school-tier-monetization.md` §5b item by item against the running dev DB/codebase (all landed in commit `5ade3581`, PR #10, 2026-07-26 — two days after the plan was written, so §5b was stale):
  - DS1 (drop `campaign_type=support`) — done: `CampaignType` enum has only `ADVERTISEMENT`, `SupportPaymentService::distributeSupport` no longer exists.
  - DS6 (cash donation rate) — done: both `CourseDonateService::approve`/`AcademyDonateService::approve` use `config('economy.donation_pp_per_baht')` (1080), not 1:1.
  - P0 #1 (`remaining_points = points_amount`) — done.
  - DS5 (drop payout-proof at `markPaid`) — done: `MarkPaidRequest` (course + academy) has no `proof` field anymore; maker-checker still enforced.
  - #13 (scope leak in `getMoreAdvertisings`) — done: filters `scope_type` null/`public`.
  - DS8 (`AcademyPointWithdrawal`) — backend fully built and wired (migration ran, model/service/controllers/policy/5 FormRequests/routes all present, admin UI exists) and mirrors `CoursePointWithdrawal`'s state machine + maker-checker + pp payout correctly. Gap found: no member/owner-facing frontend page calls `useAcademyPointWithdrawals` (admin UI only) — outside DS8's stated backend-only scope, but a real gap if owners are meant to withdraw themselves.
  - **DS2 (ad delivery + revenue share) — NOT done, real bug found:** pipeline code (`RewardDistributionService`, `RevenueSharePolicyResolver`) is structurally correct, but the live default `revenue_share_policies` row in `nuxnan_nuxnan_db` is `student 70.00/course 20.00/academy 0.00/platform 10.00`, not the intended `60/25/10/5`. Root cause: migration `2026_07_18_220000_seed_default_revenue_share_policy.php` first ran under commit `4ae16ddf` with `70/20/0/10` (no `academy_pct`), then the file was edited to `60/25/10/5` in a later commit `665fb1c4` — Laravel never re-runs a migration whose filename already ran, so the dev DB kept the stale row. `tests/Concerns/SeedsDefaultRevenueSharePolicy.php` independently confirms `60/25/10/5` is the intended value. Confirmed the pipeline has never run with real rows: `campaign_delivery_events` = 0, `adverts` scope course/academy = 0 (still 49 public-only). If a course/academy ad ran today, the academy would get 0% instead of 10%.
- Updated `.agents/school-tier-monetization.md` §5b: struck DS1/DS6/P0#1/DS5/#13/DS8(backend) as done with evidence; left DS2 flagged red as an open bug pending a fix plan; left DS7/DS3-DS4-Batch-A-E/guest-advertiser epic untouched (not checked this session).
- Added/updated Claude memory: new `project_course_direct_claim.md` (course tier got the same 210/30/20/10 direct-claim model as academy, same day, commit `fc7c5b02`), cross-linked from `project_academy_direct_claim.md`.
- No application code or database changed this session — documentation/memory only, per user instruction. User then asked to convene a Codex + agy planning session (not implementation) for the DS2 fix — see next entry.

## 2026-12-16 — Codex + agy planning meeting on the DS2 fix (read-only, no implementation)
- Wrote the initial fix plan to a scratchpad file and dispatched it to both `codex exec -s read-only` (model `gpt-6.1-sol`) and `agy --mode plan` (model `gemini-4-neon-high`) for independent critique. Both ran read-only/plan-only; confirmed `git status` stayed clean after both — no files touched, no migrations run.
- **agy found the real root cause, correcting Claude's initial (wrong) theory.** Claude/Codex both assumed the seed migration kept its filename and just had its content edited post-run. agy traced `git show 665fb1c4` and found it was a **rename-with-modification**: `2026_07_18_200002_seed_default_revenue_share_policy.php` (created in `4ae16ddf`, content `70/20/0/10`) → renamed to `2026_07_18_220000_seed_default_revenue_share_policy.php` (content `60/25/10/5`) in the same commit `665fb1c4`. Verified directly against the `migrations` table (tinker query): both `2026_07_18_200002_...` (batch 101, the one that actually inserted the bad row) and `2026_07_18_220000_...` (batch 107, no-opped silently by its own `exists()` guard) are present as separate rows — Laravel has no concept of a renamed migration, so it ran both under different names.
- Both Codex and agy independently converged on rejecting Claude's draft Option A (insert `version=2` unconditionally) and Option B (blind in-place update), proposing the same **Option C — conditional repair**: update in place only if the row still matches the exact legacy values and nothing references it yet; otherwise close the old row (`effective_to = now()`) and insert a new version. Both confirmed no code hardcodes `RevenueSharePolicy::find(1)` anywhere (checked via `git grep` across `api/` and `ui/`).
- **agy additionally found a real gap outside the DB row**: the admin UI (`ui/pages/PlearndAdmin/revenue-share-policies.vue` + `ui/composables/useRevenueSharePolicies.ts`) has no `academy_pct` field at all and still hardcodes `70/20/10` as its default — so fixing the DB row to `60/25/10/5` without also fixing this page would make the edit form compute a wrong total (90, not 100) and break validation, since `StoreRevenueSharePolicyRequest` requires `academy_pct`. Also found `RevenueSharePolicyController::store()` hardcodes `version => 1` every time (not incrementing per scope) while `update()` mutates in place and increments — correcting Claude's draft-plan assumption that the admin API already does safe append-only versioning.
- Codex additionally flagged: a rollback blind spot (no unique constraint on `(scope_type, scope_id, version)`, so a naive `down()` matching on version alone could delete/revert the wrong row), a CI guard recommendation (reject diffs that modify/rename an already-released migration file — this repo's history already has 25+ such edits), and that the existing `SeedsDefaultRevenueSharePolicy` test trait seeds the correct values directly and therefore structurally can never catch this exact bug.
- Consolidated both critiques into `.agents/plans/ds2-revenue-share-fix.md` — the converged plan (Option C data-fix migration + admin-UI academy_pct fix + resolver tiebreaker + CI migration-immutability guard + new regression test that reproduces the legacy-DB state), full evidence trail (scratchpad draft, both critique logs), and open risks (other environments may have the same `200002`/`220000` duplicate-migration drift; this was never checked outside dev).
- Updated `.agents/school-tier-monetization.md` §5b DS2 entry with the corrected root cause and a pointer to the new plan file.
- Still **no application code, migration, or database change** this session — planning/documentation only, per explicit user instruction. Next step is the user's call: approve the Option C plan to start implementation, or request another review round.
