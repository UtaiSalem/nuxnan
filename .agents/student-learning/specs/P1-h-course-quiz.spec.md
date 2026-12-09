# P1-h — ข้อสอบรายวิชา: การ์ดเตี้ยตามสถานะ + บอกสิทธิ์สอบก่อนกด (F26) · แผงเลขข้อ

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.6 · ก่อนหน้า: P1-g (#84)

## ขอบเขต (ตรวจแล้วว่าส่วนอื่นของ 5.6 เสร็จไปใน P0-b2)
- ✅ ไม่ต้องทำ: กล่อง "ก่อนเริ่ม" ในหน้ารายละเอียด (`quizzes/[quizId]/index.vue:449-473`) · หัวติดจอ "บันทึกแล้ว x/y" · เวลาแนะนำ/เกินแล้วสีส้ม · ป้าย "ยังไม่บันทึก" · แผ่นยืนยันก่อนส่ง `QuizSubmitSheet.vue` · `goToQuestion(n)` ใน `attempt.vue`
- ❌ ไม่ทำในนี้: ค่าทำหลังกำหนด (D4.2 = งาน P2-a ยังไม่มี backend)
- ✅ ทำ: **A.** การ์ดข้อสอบในหน้ารวม (มุมนักเรียน) · **B.** แผงเลขข้อในหน้าทำข้อสอบ

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- ปุ่ม ≥ 44px (`min-h-[44px]`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-5`, `text-sm sm:text-base` · ทั้งหน้าห้ามเลื่อนแนวนอนที่ 375px
- `<script setup lang="ts">` · API ผ่าน `useApi`/`useMyLearning` เท่านั้น ห้าม `$fetch` · ไอคอน `<Icon icon>` จาก `@iconify/vue` · component ใหม่ import ตรงด้วย path
- dark mode ครบ · ห้ามสีแดง/ชมพูกับสถานะการเรียน (ไม่ผ่าน/เลยกำหนด = เทา/ส้ม/อำพัน)
- คำต้องห้าม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · "ปิดแล้ว" (D4: ข้อสอบไม่มีสถานะปิด)

## ไฟล์ที่สร้าง/แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. แก้ `components/learn/course/quiz/QuizPost.vue` — เฉพาะมุมนักเรียน (`!isAdmin`) · มุมครูต้องเหมือนเดิมทุกพิกเซล
2. แก้ `pages/Learn/Courses/[id]/quizzes/index.vue` — โหลด my-learning แล้วส่ง prop ให้การ์ด
3. สร้าง `components/learn/course/quiz/QuizQuestionNavigator.vue`
4. แก้ `pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue` — เฉพาะปุ่มเปิดแผง + วางแผง

ห้ามแตะ api/ · `useMyLearning.ts` (import ได้ ห้ามแก้) · `QuizSubmitSheet.vue` · `stores/questionAnswers.ts` · หน้า `[quizId]/index.vue`

---

## A. การ์ดข้อสอบ (มุมนักเรียน)

### A1. ข้อมูลจาก my-learning (`quizzes/index.vue`)
- `const courseMemberOfAuth = inject<Ref<any>>('courseMemberOfAuth', ref(null))`
- `learningCourseId = computed(() => (courseMemberOfAuth.value && !isCourseAdmin?.value && Number(course?.value?.id) > 0) ? Number(course.value.id) : undefined)` (แบบเดียวกับ `lessons.vue` ของ P1-e)
- `const { data: myLearning, loading: learningLoading, refresh: refreshMyLearning } = useMyLearning(learningCourseId, ref(null))`
- `memberStatus = computed(() => !courseMemberOfAuth.value ? 'none' : Number(courseMemberOfAuth.value.course_member_status) === 1 ? 'approved' : 'pending')`
- `learningQuizById = computed(() => new Map((myLearning.value?.quizzes ?? []).map(q => [Number(q.id), q])))` — รับ null ได้
- ส่งให้ `<QuizPost>`: `:learning="learningQuizById.get(Number(quiz.id)) ?? null"` · `:eligibility="myLearning?.exam_eligibility ?? null"` · `:member-status="memberStatus"` · `:learning-loading="learningLoading && !myLearning"`
- กลับมาหน้ารวม (`watch(isRoot)` เป็น true) → โหลด**ทั้งสองชุด**ใหม่: `refreshMyLearning()` (ถ้ามี `learningCourseId`) และ `fetchQuizzes({ silent: true })` — ผลสอบ/`current_result`/`is_open` เพิ่งเปลี่ยน
- `fetchQuizzes` เพิ่มพารามิเตอร์ `{ silent?: boolean }`: silent = ไม่ตั้ง `isLoading` (ไม่ให้ ContentLoader กระพริบ) และพลาดก็ไม่ตั้ง `error` (เก็บรายการเดิม + `console.error`) · เรียกแบบเดิมเหมือนเดิมทุกอย่าง
- handler อื่นห้ามเปลี่ยน

### A2. props ใหม่ของ `QuizPost.vue`
```ts
learning?: MyLearningQuiz | null   // default null
eligibility?: MyLearning['exam_eligibility'] | null   // default null — type `MyLearning` export จาก useMyLearning.ts
memberStatus?: 'none' | 'pending' | 'approved'   // default 'approved' (ครูไม่ใช้)
learningLoading?: boolean   // default false
```

### A3. เลย์เอาต์การ์ดนักเรียน (แทนหัวไล่สีสูง 192px + บับเบิลคะแนน + กริด 2 ช่อง — เฉพาะ `!isAdmin`)
การ์ดเดียว `bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-3 sm:p-5 mb-4 sm:mb-6` (ไม่มี blob/ไล่สี/`shadow-xl`)
1. **แถวหัว:** ชื่อชุด (`text-base sm:text-lg font-bold line-clamp-2 min-w-0 flex-1 break-words`, กดได้ → `handleView`) · ขวาเป็นป้ายสถานะ (`flex-shrink-0`)
2. **แถวข้อมูล** (`text-xs sm:text-sm text-gray-500 dark:text-gray-400 flex flex-wrap gap-x-2 gap-y-0.5`): "ชุดที่ {quizIndex} · {questionsCount} ข้อ · {totalScore} คะแนน · แนะนำ {time_limit} นาที (ถ้ามี) · ผ่าน {passingScore}%" (ใช้ `·` คั่น)
3. **แถววันที่** (ภาษาคน · ใช้ helper จาก `useMyLearning`):
   - `due = learning?.due_at ?? quiz.end_date` · `opens = learning?.opens_at ?? quiz.start_date`
   - ยังไม่เปิด → "เปิดให้ทำ {formatThaiDateTime(opens)}" (เทา)
   - ส่งแล้ว → ไม่ต้องแสดงกำหนดส่ง
   - เลยกำหนด (ยังไม่ส่ง) → `overdueText(due)` สีส้ม (`text-orange-600 dark:text-orange-400`) — "เลยกำหนดส่ง N วัน · ยังทำได้"
   - มีกำหนด → `dueText(due)` ("กำหนดส่ง 30 ก.ย. (อีก 2 วัน)")
4. **แถวผล** (ถ้าเคยส่ง หรือทำค้าง):
   - มี `learning` → `<MyLearningStatusBadge v-bind="quizBadge(learning)" />` (ให้ข้อความเช่น "18/30 · ผ่าน" / "ทำค้าง · สอบแก้อยู่ คะแนนที่นับตอนนี้ 12")
   - ไม่มี `learning` (คนนอก/โหลดไม่สำเร็จ) → ใช้ข้อมูลเดิม: ส่งแล้ว "{attemptScore}/{totalScore} คะแนน · ผ่าน|ไม่ผ่าน" · ทำค้าง "ทำค้าง · บันทึกแล้ว {attempted}/{questionsCount} ข้อ"
   - ทำค้างทุกกรณี → ต่อท้าย "กำลังทำ/แก้คำตอบ ยังไม่ได้ส่ง" (ข้อความกลาง — ระบบไม่มีประวัติว่าเคยส่งมาก่อนหรือไม่ จึงห้ามเดาว่าเป็นสอบแก้)
   - "ไม่ผ่าน" ห้ามสีแดง (เทา)
5. **ปุ่มเดียวตามสถานะ** (เต็มกว้าง `min-h-[44px] rounded-xl`)
   - **ค่าสถานะ:** ถ้ามี `learning` ให้ใช้ `learning.state` / `learning.lock_reason` / `learning.opens_at` เป็นหลัก (สดกว่า) · ข้อมูลเดิมของการ์ด (`notOpen`, `inProgress`, `hasAttempted`) ใช้**เฉพาะตอนไม่มี `learning`** — ห้าม OR สองแหล่ง
   - ลำดับตัดสิน (บนสุดชนะ):
   | เงื่อนไข | ปุ่ม | สไตล์ | กด |
   |---|---|---|---|
   | `memberStatus === 'none'` | "สมัครเข้ารายวิชาก่อนจึงจะทำได้" | เทา ไม่ใช่ปุ่ม (`aria-disabled`) | — |
   | `memberStatus === 'pending'` หรือ `learning?.lock_reason === 'not_approved'` | "รออนุมัติเข้ารายวิชา" | เทา ไม่ใช่ปุ่ม | — |
   | ยังไม่เปิด: (`learning` ? `lock_reason === 'not_open_yet'` : `notOpen`) | "เปิดให้ทำ {วันเวลา}" + กุญแจ | เทา ไม่ใช่ปุ่ม | — |
   | ไม่มีสิทธิ์สอบ: (`learning` ? `lock_reason === 'not_eligible'` : (`eligibility?.can_take_exam === false && eligibility.status !== 'unlocked'`)) | "ยังไม่มีสิทธิ์สอบ{เหตุ} · ดูวิธีปลด" | เทา แต่**เป็นปุ่ม** | `handleView` (หน้ารายละเอียดมี `ExamEligibilityPanel`) |
   | `learningLoading` (ยังไม่มีข้อมูล my-learning เลย) | "กำลังโหลด…" + spinner | เทา ไม่ใช่ปุ่ม | — |
   | ทำค้าง: (`learning` ? `state === 'in_progress'` : `inProgress`) | "ทำต่อ" | indigo | `handleStart` |
   | ส่งแล้ว: (`learning` ? `state === 'submitted'` : `hasAttempted`) | "ดูผล" | ขอบ indigo พื้นขาว | `handleView` (สอบแก้อยู่ในหน้ารายละเอียด) |
   | นอกนั้น (รวมเลยกำหนด) | "เริ่มทำ" | indigo | `handleStart` |
   - backend ใส่ `lock_reason` ตามลำดับ not_approved → not_open_yet → not_eligible และถือ `status === 'unlocked'` ว่าสอบได้ (`MyLearningService.php:114`) — ห้ามตัดสินสิทธิ์จาก `eligibility` เมื่อมี `learning` แล้ว
   - `{เหตุ}` = ถ้า `eligibility.status === 'ineligible'` และ `absence_percent` มีค่า → " (ขาดเรียน {formatScore(absence_percent)}%)" ไม่งั้นว่าง
   - ไม่มีปุ่ม "รายละเอียด" แยกอีก (ชื่อชุดกดเข้าได้)
6. ไม่โชว์ "เผยแพร่แล้ว"/"ฉบับร่าง" ให้นักเรียน (เดิมก็ไม่โชว์ — ห้ามถอย)

### A4. ป้ายสถานะ (ขวาบน)
- มี `learning` → `quizBadge(learning)` แต่แสดงข้อความสั้น: done → "ส่งแล้ว" · pending → "ทำค้าง" · locked → "ยังทำไม่ได้" · overdue → "เลยกำหนด" · actionable → "ทำได้" — ใช้ `MyLearningStatusBadge` ด้วย `kind` จาก `quizBadge` และ `text` สั้นนี้ (รายละเอียดอยู่ในแถววันที่/แถวผลแล้ว)
- ไม่มี `learning` → `studentState` เดิม (ห้ามมี "ปิดแล้ว")

---

## B. แผงเลขข้อ `QuizQuestionNavigator.vue` (ใหม่)

### B1. props / emit
```ts
props: { open: boolean; items: Array<{ n: number; status: 'saved' | 'pending' | 'empty' }> }
emit: { close: []; 'go-to': [n: number] }
```
- `saved` = บันทึกแล้วและไม่มีคำตอบแก้ค้าง · `pending` = เลือกค้างยังไม่บันทึก (ตอบครั้งแรก หรือแก้ค้าง) · `empty` = ยังไม่ได้ตอบ

### B2. หน้าตา
- bottom sheet: ฉากหลัง `fixed inset-0 z-[60] bg-black/40` (กดปิด) + แผ่น `fixed inset-x-0 bottom-0 z-[61] rounded-t-2xl bg-white dark:bg-gray-800 max-h-[70vh] overflow-y-auto p-4 pb-[max(1rem,env(safe-area-inset-bottom))]` — แถบล่างของแอปคือ `z-50` ต้องอยู่เหนือ
- จอ `sm:` ขึ้นไป: แผ่นอยู่กลางจอ `sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:bottom-6 sm:w-[28rem] sm:rounded-2xl`
- หัว: "เลือกข้อ" + สรุป "บันทึกแล้ว {saved} · ยังไม่บันทึก {pending} · ยังไม่ตอบ {empty}" + ปุ่มปิด (44px)
- กริดเลข `grid grid-cols-6 sm:grid-cols-8 gap-2` · แต่ละเลขเป็นปุ่ม `min-h-[44px] rounded-lg font-semibold text-sm`:
  - saved: `bg-green-50 text-green-700 border border-green-200 dark:bg-green-900/20 dark:text-green-300 dark:border-green-800`
  - pending: `bg-amber-50 text-amber-800 border-2 border-amber-400 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-600`
  - empty: `bg-white text-gray-600 border border-gray-300 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600`
  - `aria-label="ข้อ {n} {บันทึกแล้ว|ยังไม่บันทึก|ยังไม่ตอบ}"`
- คำอธิบายสีใต้กริด (3 จุดสี + คำ)
- กดเลข → `emit('go-to', n)` แล้ว `emit('close')` · Escape ปิด · ล็อกการเลื่อน body ตอนเปิด (แบบเดียวกับ `QuizSubmitSheet.vue` — อ่านไฟล์นั้นเป็นต้นแบบ)
- **ต้องห่อทั้งแผงด้วย `<Teleport to="body">`** (เหมือน `QuizSubmitSheet.vue:58`) — หัวติดจอของ `attempt.vue` มี `z-20` + `backdrop-blur` ทำให้ z ของลูกหนีออกไม่ได้

### B3. วางใน `attempt.vue`
- `showNavigator = ref(false)` · `navigatorItems = computed(...)` จาก `normalizedQuestions` + `answersStore` (getter ที่มีอยู่แล้ว: `isQuestionAnswered(quizId, qid)` · `getTemporaryAnswer(quizId, qid)` · `pendingEditIds(quizId)`):
  - `const editSet = new Set(answersStore.pendingEditIds(qz).map(String))` (getter คืน **string** จาก `Object.keys` — ต้องเทียบด้วย `String(q.id)`)
  - `editSet.has(String(q.id))` หรือ (ไม่ `isQuestionAnswered` และมี `getTemporaryAnswer`) → `pending` (เช็คก่อน saved)
  - `isQuestionAnswered` → `saved`
  - นอกนั้น → `empty`
- ปุ่มเปิดแผงในหัวติดจอ วางก่อนปุ่ม "ส่งข้อสอบ": ไอคอน `fluent:grid-24-regular` + ตัวหนังสือ "ข้อ" (`min-h-[44px] min-w-[44px] px-2.5 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 flex-shrink-0`) · disabled เมื่อ `isSubmitting || submitResult` · แสดงเฉพาะเมื่อ `normalizedQuestions.length > 0`
- บนมือถือปุ่มนี้เป็นไอคอนอย่างเดียว 44×44 (`aria-label="เลือกข้อ"`) แล้วค่อยมีตัวหนังสือ "ข้อ" ที่ `sm:` — **ห้ามย่อนาฬิกา** (`w-[136px]` เดิม เนื้อในต้องการ ~127px) · ปุ่ม "ส่งข้อสอบ" ต้องมีตัวหนังสือทุกจอเหมือนเดิม · ตรวจที่ 375px ว่าสามชิ้นอยู่แถวเดียวไม่ล้น
- เปิดแผงเลขข้อได้เฉพาะตอน `showSubmitSheet` เป็น false และ `openSubmitSheet` ต้องตั้ง `showNavigator = false` ก่อน (ห้ามเปิดซ้อนกัน — แต่ละแผงคืน `overflow` ของ body เอง)
- `<QuizQuestionNavigator :open="showNavigator" :items="navigatorItems" @close="showNavigator = false" @go-to="goToQuestion" />` · ใช้ `goToQuestion` เดิม ห้ามเขียนใหม่

## ห้าม
- ห้ามเปลี่ยนมุมครูของ `QuizPost` · ห้ามเปลี่ยน logic การเริ่ม/ส่ง/บันทึกคำตอบ ใน `attempt.vue`
- ห้าม commit / push / `npm run build`

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
```bash
QP=components/learn/course/quiz/QuizPost.vue; L="pages/Learn/Courses/[id]/quizzes/index.vue"; N=components/learn/course/quiz/QuizQuestionNavigator.vue; A="pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue"
grep -n "useMyLearning\|exam_eligibility\|:learning=" "$L"            # มี
grep -n "quizBadge\|dueText\|overdueText\|not_eligible\|ดูวิธีปลด" $QP | head   # มี
grep -n "ปิดแล้ว\|ภาระงาน\|แบบฝึกหัด\|เสร็จสิ้น\|หมดเขต" $QP $N           # ว่าง
grep -c "dark:" $N                                                     # ≥ 8
grep -n "z-\[60\]\|z-\[61\]" $N                                        # มี
grep -n "QuizQuestionNavigator\|navigatorItems\|showNavigator" "$A"   # มี
git diff "$A" | grep '^-' | grep -v '^---' | wc -l                     # ≤ 6 (แทบไม่ลบของเดิม)
grep -n "Teleport" $N                                                  # มี
grep -n "new Set(.*pendingEditIds" "$A"                                # มี
grep -n "memberStatus\|learningLoading" $QP "$L" | head               # มี
grep -n "silent" "$L"                                                  # มี
grep -c '\$fetch' $QP "$L" $N "$A"                                     # 0
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $QP "$L" $N "$A"
```
