# สเปค P1-d — วิดเจ็ตความคืบหน้าข้างจอใช้ข้อมูลชุดเดียวกับหน้าภาพรวม

> แผนแม่: `.agents/plans/student-learning-ux.md` ข้อ 5.2 (บรรทัด "วิดเจ็ตในลิ้นชักข้างจอไม่ต้องรื้อ — ใช้เลขชุดเดียวกัน และ เรียนต่อจากเดิม ไปที่ `next_step.url`") · ข้อ 3.5 (สถานะ 5 แบบ) · ข้อ 4 (คำศัพท์ D1)
> ฐานโค้ด: `main` @ `4041bcd5` (มี P1-a API · P1-b หน้าภาพรวม · P1-c แท็บ)
> API: `GET /api/courses/{course}/my-learning` — ดู `ui/composables/useMyLearning.ts` (type `MyLearning*`) และ `api/nuxnanravel/app/Services/MyLearningService.php`
> **ไม่อยู่ใน shard นี้:** backend · คะแนนรายบท (P1-j) · เมนูบทเรียน `CourseLessonsMenu` (ยังใช้ endpoint เดิมผ่าน `progressByLessonId` — ห้ามแตะ) · ครู/วิดเจ็ตอื่น

## ปัญหาที่แก้
วิดเจ็ตข้างจอ 4 ตัว (`CourseProgressWidget` · `CourseLessonProgressWidget` · `CourseAssignmentProgressWidget` · `CourseQuizProgressWidget`) ใช้ `GET /members/{id}/progress` ตัวเก่า ผ่าน `useCourseLearningProgress` → ตัวเลข/สถานะไม่ตรงกับหน้าภาพรวม · ปุ่ม "เรียนต่อจากเดิม" ไปหน้ารายการบทเรียนเสมอ · หัวยังเขียน "ภาระงาน" · ใช้สีแดง/ชมพูกับของที่ยังไม่เสร็จ

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · แตะ `.env` · แตะ `api/`
- แก้ได้เฉพาะไฟล์ในรายการ · **ห้ามลบ** `composables/useCourseLearningProgress.ts` (ยังใช้กับเมนูบทเรียน)
- รายงานกลับ: `git status --short` + `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- แถวที่กดได้ต้อง touch target >= 44px (`min-h-[44px]`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words` (ชื่อไทยยาวให้ `line-clamp-2` ได้ ห้าม `truncate` จนอ่านไม่ออกบรรทัดเดียวสั้น ๆ)
- `<script setup lang="ts">` · API ผ่าน `useApi` / `useMyLearning` เท่านั้น ห้าม `$fetch`
- ไอคอน `import { Icon } from '@iconify/vue'` → `<Icon icon="..." />` · component ย่อย import ตรงด้วย path
- dark mode ครบ · **ห้ามสีแดง/ชมพู (`red-`, `rose-`, `#f43f5e`)** กับสถานะการเรียน — ของที่เลยกำหนดใช้ส้ม
- คำต้องห้าม: "ภาระงาน" · "เสร็จสิ้น" · "หมดเขต" · "Complete"

## ไฟล์ที่แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. `composables/useMyLearning.ts` — เพิ่ม helper สถานะที่ใช้ร่วม + กันยิงซ้ำ
2. `components/learn/course/progress/MyLearningOverview.vue` — เปลี่ยนไปใช้ helper ที่ย้ายออก (**ผลบนจอต้องเหมือนเดิมทุกตัวอักษร**)
3. `components/learn/course/v2/CoursePageShell.vue` — ส่งข้อมูล my-learning ให้วิดเจ็ต
4. `components/learn/course/CourseProgressWidget.vue`
5. `components/learn/course/CourseLessonProgressWidget.vue`
6. `components/learn/course/CourseAssignmentProgressWidget.vue`
7. `components/learn/course/CourseQuizProgressWidget.vue`
(ตรวจด้วย grep ก่อนว่าวิดเจ็ต 4 ตัวนี้ไม่มีคนอื่นใช้นอกจาก `CoursePageShell.vue` — ถ้ามี ให้หยุดและรายงาน)

## 1. `useMyLearning.ts`
### 1.1 ย้าย helper สถานะจาก `MyLearningOverview.vue` มา export ที่นี่ (ตรรกะเดิมทุกบรรทัด)
```ts
export type MyLearningStatusKind = 'done' | 'actionable' | 'pending' | 'locked' | 'overdue'
export interface MyLearningBadge { kind: MyLearningStatusKind; text: string }
export function lessonStatus(lesson: MyLearningLesson): MyLearningStatusKind
export function lessonReadBadge(lesson: MyLearningLesson): MyLearningBadge
export function lessonQuizBadge(lesson: MyLearningLesson): MyLearningBadge
export function quizBadge(q: MyLearningQuiz): MyLearningBadge
export function assignmentBadge(a: MyLearningAssignment, isLessonLevel: boolean, canAnswer: boolean): MyLearningBadge
export const STATUS_STYLE: Record<MyLearningStatusKind, { icon: string; color: string }>   // ไอคอน/สีตามตาราง 2.7 ของสเปค P1-b
```
- `assignmentBadge` เดิมอ่าน `data.value?.can_answer` → เปลี่ยนเป็นพารามิเตอร์ `canAnswer` · **ต้องแก้จุดเรียกทั้ง 2 ใน Overview** (`assignmentBadge(item, true)` ใน `lessonAssignmentBadge` และ `assignmentBadge(item, false)` ในการ์ดงาน) ให้ส่ง `data.value?.can_answer !== false` · `lessonAssignmentBadge` (ตัวที่ต่อ "งาน {title} · ") คงไว้ใน Overview
- `overdueText`/`dueText`/`quizLockText` ย้ายมาเป็นฟังก์ชันภายใน (export ได้)
- `MyLearningOverview.vue` ลบสำเนาในไฟล์แล้ว import จากที่นี่ · `MyLearningStatusBadge.vue` ถ้ามีแผนที่ไอคอนของตัวเองให้ใช้ `STATUS_STYLE` แทนได้ (ไม่บังคับ)

### 1.2 กันยิงซ้ำ
ตอนนี้ทุก component ที่เรียก `useMyLearning` ด้วย key เดียวกันจะยิง API ตอน mount ของตัวเอง (หน้าภาพรวม + ข้างจอ = 2 ครั้ง)
- การเรียกอัตโนมัติจาก `watch(key, …, { immediate: true })` ให้ **ข้ามเฉพาะเมื่อก้อนของ key นั้น `loading === true` อยู่แล้ว** · **ไม่มี cache ตามเวลา** — ถ้าโหลดเสร็จแล้ว component ใหม่ที่ mount ยิงใหม่ได้ (หลังอ่านบท/ส่งงานแล้วกลับมาหน้าภาพรวมต้องเห็นของใหม่)
- **คำตอบต้องเขียนลงก้อนของ key ที่ยิงไป (`k`) เสมอเมื่อ `req` ตรงกับคำขอล่าสุดของก้อนนั้น** — ลบเงื่อนไขเดิม `if (key.value !== k) return null` ใน `isLatest` ออก (เดิม: component ที่ยิงเปลี่ยนรายวิชาไปแล้วจะทิ้งคำตอบ ทำให้อีก component ที่ใช้ key เดิมและข้ามการยิงไปแล้วค้างไม่มีข้อมูล) · การแสดงผลแยกด้วย computed key อยู่แล้ว ข้อมูลจึงไม่ปนข้ามรายวิชา
- `refresh()` ที่เรียกตรง ๆ ยิงเสมอ (เหมือนเดิม)

## 2. `CoursePageShell.vue`
- คง `useCourseLearningProgress(...)` และ `progressByLessonId` ไว้ — ใช้กับ `CourseLessonsMenu` เท่านั้น
- เพิ่ม:
  ```ts
  // เปิดเฉพาะเมื่อ course ที่โหลดอยู่ตรงกับ route แล้ว (ตอนเปลี่ยนรายวิชา parent ยังถือ course/สิทธิ์ของรายวิชาเก่าระหว่างโหลด)
  const learningCourseId = computed(() => {
    const id = Number(courseId.value)
    if (!props.course || Number(props.course.id) !== id) return undefined
    return props.courseMemberOfAuth && !props.isCourseAdmin ? id : undefined
  })
  const { data: myLearning, loading: myLearningLoading, errorCode: myLearningError } =
    useMyLearning(learningCourseId, ref(null))
  const widgetsLoading = computed(() => myLearningLoading.value && !myLearning.value)
  ```
  (memberId = `null` → key `my-learning:{id}:me` **ก้อนเดียวกับหน้าภาพรวม** — หน้าภาพรวม refresh แล้ววิดเจ็ตเปลี่ยนตาม)
- **วิดเจ็ตมี 6 จุดใน `CoursePageShell.vue`** (ช่องซ้ายบนหน้ารายการบทเรียน: Progress + LessonProgress · ช่องขวา: Progress + LessonProgress + Assignment + Quiz) — แก้ครบทั้ง 6 จุด เปลี่ยน props เป็นข้อมูลจาก `myLearning` ตามข้อ 3 · คงเงื่อนไข `v-if` เรื่อง route/บทบาทเดิม
  - งาน: `v-if="widgetsLoading || !!myLearningError || allAssignments.length > 0"` · ข้อสอบ: `v-if="widgetsLoading || !!myLearningError || (myLearning?.quizzes.length ?? 0) > 0"` (โหลดพลาดต้องยังเห็นข้อความ error)
  - `allAssignments` = งานรายวิชา + งานของทุกบท (ข้อ 3.3)
- ข้อความ error ส่งให้วิดเจ็ต: `myLearningError ? 'โหลดข้อมูลไม่สำเร็จ' : null`

## 3. วิดเจ็ต (คงกรอบการ์ดและหัวการ์ดเดิม — เปลี่ยนแหล่งข้อมูล ชื่อ และสถานะ)
ทุกตัวรับ `isLoading?: boolean` · `error?: string | null` เหมือนเดิม · แถวรายการทุกแถวเป็น `NuxtLink :to="item.url"` สูง ≥ 44px · ไอคอน/สีของแถวมาจาก `STATUS_STYLE[badge.kind]`

### 3.1 `CourseProgressWidget.vue`
- props: `data: MyLearning | null` · `courseId` · `isLoading`
- วงกลม: `percentage = total > 0 ? Math.round(done / total * 100) : 0` (อัตราส่วนความคืบหน้า ไม่ใช่คะแนน) · ข้อความใต้ตัวเลข **"เรียนไปแล้ว"** (แทน "Complete") · สีวง: 100% เขียว `#10b981` · นอกนั้นฟ้า `#3b82f6` (เลิกใช้แดง/ชมพู/อำพันตามช่วง)
- ป้ายหัวการ์ด: `next_step.type === 'done'` → "เรียนครบแล้ว" · `progress.done === 0` → "ยังไม่เริ่ม" · นอกนั้น "กำลังเรียน"
- ใต้วง: "เรียนไปแล้ว {done} จาก {total} ขั้น" · "คะแนนสะสม {formatScore(earned)} / {formatScore(max)}" (จาก API ห้ามบวก)
- ปุ่มหลัก (`min-h-[44px]`):
  - มี `next_step.url` และ type ไม่ใช่ `done`/`exam_locked` → **"เรียนต่อจากเดิม"** → `next_step.url` + บรรทัดเล็กใต้ปุ่มเป็น `next_step.title` (`line-clamp-2`)
  - นอกนั้น → **"ดูภาพรวมการเรียน"** → `/Learn/Courses/{id}/my-progress`
- ลิงก์ล่าง: "ดูภาพรวมการเรียน" → `/my-progress` (ซ่อนเมื่อปุ่มหลักไปที่เดียวกันแล้ว)
- `total === 0` → วง 0% + "ยังไม่มีเนื้อหาให้เรียน"

### 3.2 `CourseLessonProgressWidget.vue`
- props: `lessons: MyLearningLesson[]`
- หัว: "ความก้าวหน้าบทเรียน" + `{จำนวนบทที่ lessonStatus === 'done'}/{ทั้งหมด}` + แถบเล็ก
- แถว: ไอคอนตาม `lessonStatus` · "บทที่ {order} {title}" (`line-clamp-2`) · บรรทัดล่าง `lessonReadBadge(l).text` และถ้า `quiz.total > 0` ต่อด้วย " · ท้ายบท {answered}/{total}" (ถ้า `quiz.locked` ใช้ `lessonQuizBadge(l).text`)
- ไม่มีบท → "ยังไม่มีบทเรียน" · เลิกแสดงคะแนนรายบท (ข้อมูลนี้มาใน P1-j)

### 3.3 `CourseAssignmentProgressWidget.vue`
- props: `items: Array<{ assignment: MyLearningAssignment; lessonTitle: string | null }>` · `canAnswer: boolean`
  (Shell สร้าง: งานรายวิชา `lessonTitle: null` ตามด้วยงานของแต่ละบท `lessonTitle: "บทที่ {order}"`)
- หัว: **"งาน"** + `{จำนวนที่ state !== 'not_submitted'}/{ทั้งหมด}` (นับ "ส่งแล้ว" ไม่ใช่ "ตรวจแล้ว")
- แถว: ไอคอนตาม `assignmentBadge(a, lessonTitle !== null, canAnswer).kind` · ชื่องาน (`line-clamp-2`) · บรรทัดล่าง `[lessonTitle · ]badge.text`
- ว่าง → "ยังไม่มีงานในรายวิชานี้"

### 3.4 `CourseQuizProgressWidget.vue`
- props: `quizzes: MyLearningQuiz[]`
- หัว: **"ข้อสอบรายวิชา"** + `{จำนวน state === 'submitted'}/{ทั้งหมด}`
- แถว: ไอคอนตาม `quizBadge(q).kind` · ชื่อ (`line-clamp-2`) · บรรทัดล่าง `quizBadge(q).text`
- ว่าง → "ยังไม่มีข้อสอบรายวิชา"

## เกณฑ์ผ่าน (Claude รันเอง + เปิดจอจริง)
```bash
cd C:/wamp64/www/nuxnan/ui
W="components/learn/course/CourseProgressWidget.vue components/learn/course/CourseLessonProgressWidget.vue components/learn/course/CourseAssignmentProgressWidget.vue components/learn/course/CourseQuizProgressWidget.vue"
grep -rln "CourseProgressWidget\|CourseLessonProgressWidget\|CourseAssignmentProgressWidget\|CourseQuizProgressWidget" components pages layouts   # เฉพาะไฟล์วิดเจ็ตเอง + CoursePageShell.vue
grep -n "ภาระงาน\|เสร็จสิ้น\|หมดเขต\|Complete\|red-\|rose-\|f43f5e" $W                       # ไม่มี
grep -c "\$fetch\|axios" $W components/learn/course/v2/CoursePageShell.vue                     # 0
grep -n "next_step" components/learn/course/CourseProgressWidget.vue                            # มี
grep -n "function lessonStatus\|function quizBadge\|function assignmentBadge" components/learn/course/progress/MyLearningOverview.vue   # ไม่มี (ย้ายไป composable แล้ว)
grep -n "useCourseLearningProgress\|progressByLessonId" components/learn/course/v2/CoursePageShell.vue   # ยังอยู่
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $W components/learn/course/v2/CoursePageShell.vue components/learn/course/progress/MyLearningOverview.vue
npx vue-tsc --noEmit 2>&1 | grep -E "ProgressWidget|CoursePageShell|MyLearning|useMyLearning" ; echo tsc-filtered-done
git status --short
```
ตรวจจอจริง (บัญชีนักเรียน รายวิชา 25):
- 1280px (ช่องขวาเป็นลิ้นชักจนถึง 2xl — ต้องเปิดลิ้นชักขวาก่อน) หน้าบทเรียน/งาน: วิดเจ็ตโชว์ "เรียนไปแล้ว 6 จาก 11 ขั้น" และคะแนนสะสมเท่ากับหน้าภาพรวมทุกตัว · ปุ่ม "เรียนต่อจากเดิม" ไป `next_step.url`
- หน้าภาพรวม: ยิง `my-learning` แค่ 1 ครั้งตอนโหลด (ไม่ใช่ 2) · ข้อความบนหน้าภาพรวมเหมือนก่อนแก้
- 375px: เปิดลิ้นชักซ้ายและขวาแยกกัน วิดเจ็ตไม่ล้น ชื่อไทยไม่แตกแนวตั้ง · dark mode
