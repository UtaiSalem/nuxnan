# สเปค P1-e — หน้ารายการบทเรียนแบบสั้น (มุมนักเรียน)

> แผนแม่: `.agents/plans/student-learning-ux.md` ข้อ 5.3 · ข้อ 3.5 (สถานะ 5 แบบ) · ข้อ 4 (คำศัพท์ D1)
> ฐานโค้ด: `main` @ `c9e952ce` (มี P1-a…P1-d แล้ว · helper สถานะอยู่ใน `ui/composables/useMyLearning.ts`)
> **ไม่อยู่ใน shard นี้:** หน้าบทเรียนเดี่ยว `lessons/[lessonId].vue` (P1-f) · มุมครู · backend · `LessonPost.vue` (ห้ามแก้)

## ปัญหาที่แก้
หน้า `/Learn/Courses/{id}/lessons` แสดง `LessonPost` เต็มทุกบท (เนื้อหา · หัวข้อ · กล่องท้ายบท) เรียงยาว — มือถือต้องเลื่อนหลายจอกว่าจะเจอบทที่ต้องทำ และไม่มีสถานะว่าบทไหนทำถึงไหน

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · แตะ `.env` · แตะ `api/`
- แก้ได้เฉพาะไฟล์ในรายการ · รายงานกลับ: `git status --short` + `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first เช่น `flex-row md:flex-col`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ — จัดวางใหม่ (ซ้อนบรรทัด) แทน
- ทั้งแถวกดได้ สูง ≥ 44px (`min-h-[44px]`) · ปุ่มในแถว ≥ 44px
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-4`, `text-sm sm:text-base` · ทั้งหน้าห้ามเลื่อนแนวนอน
- `<script setup lang="ts">` · API ผ่าน `useApi`/`useMyLearning` เท่านั้น ห้าม `$fetch`
- ไอคอน `import { Icon } from '@iconify/vue'` → `<Icon icon="..." />` · component ใหม่ import ตรงด้วย path
- dark mode ครบ (`dark:` ≥ 15 บรรทัดใน `LessonListRow.vue`) · โทนการ์ด `bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700`
- ห้ามสีแดง/ชมพูกับสถานะการเรียน · คำต้องห้าม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต"
- ต้นแบบ HopeUI: ใช้โทนรายการของหน้าภาพรวม (`MyLearningOverview.vue` การ์ด "บทเรียน") เป็นต้นแบบ ไม่ต้องไปหาใน `hopa/`

## ไฟล์ที่สร้าง/แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. สร้าง `components/learn/course/lesson/LessonListRow.vue`
2. แก้ `pages/Learn/Courses/[id]/lessons.vue` (เฉพาะส่วนรายการเมื่อ `isRoot`)

## 1. `lessons.vue`
- **ครู (`isCourseAdmin`)**: ทุกอย่างเดิม 100% (หัวสีไล่ · ปุ่มเพิ่มบทเรียน · `LessonOrderWidget` · ฟีด `LessonPost` + handler ทั้งหมด)
- **คนอื่นทั้งหมด** (นักเรียน · สมาชิกรออนุมัติ · คนนอก — บทเรียนอ่านฟรีทุกคน): แทนฟีด `LessonPost` ด้วยการ์ดเดียว
  - หัวการ์ด: "บทเรียน" + "{n} บท" · ถ้ามีข้อมูลการเรียน ต่อท้าย "· เรียนจบแล้ว {จำนวนบทที่ `lessonStatus === 'done'`} บท"
  - เนื้อการ์ด: `<ul class="divide-y …">` แถวละ `<LessonListRow>` ตามลำดับ `courseStore.lessons` (ลำดับเดิมของหน้า)
- ข้อมูลการเรียน: `const { data: myLearning } = useMyLearning(learningCourseId, ref(null))`
  - `learningCourseId` = `courseMemberOfAuth && !isCourseAdmin ? Number(course.id) : undefined` (inject `courseMemberOfAuth` เพิ่ม) — คนนอกไม่ยิง (API ตอบ 403)
  - ก้อนเดียวกับหน้าภาพรวม/วิดเจ็ตข้างจอ (key `my-learning:{id}:me`) — ไม่ยิงซ้ำถ้ากำลังโหลด
  - `learningById = new Map(myLearning.lessons.map(l => [l.id, l]))`
- ตอนกลับมาหน้ารายการ (`watch(isRoot)` เดิมที่ `fetchLessons()`) ให้เรียก `refresh()` ของ `useMyLearning` ด้วย (กลับจากหน้าบทเรียนต้องเห็นสถานะใหม่) — เฉพาะเมื่อมี `learningCourseId`
- สถานะโหลด/ผิดพลาด/ว่าง ของเดิมคงไว้ (ข้อความว่างของนักเรียน "อาจารย์กำลังเตรียมบทเรียนอยู่")
- ⚠️ ผลข้างเคียงที่แผนยอมรับแล้ว: เลิก render `LessonPost` ในหน้ารายการของนักเรียน → เวลาอ่านนับเฉพาะในหน้าบทเรียน (`useLessonReadTimer` ไม่ทำงานในหน้ารายการอีกต่อไป)

## 2. `LessonListRow.vue`
```ts
props: {
  lesson: any                       // แถวจาก courseStore.lessons (id, title, description, topics_count, questions_count, min_read, is_locked, price_label)
  index: number                     // ลำดับในรายการ (0-based)
  courseId: number | string
  learning?: MyLearningLesson | null // จาก my-learning (ไม่มี = คนนอก/ยังไม่โหลด)
  canAnswer?: boolean               // myLearning.can_answer !== false
}
```
- ทั้งแถวเป็น `NuxtLink :to="learning?.url ?? `/Learn/Courses/${courseId}/lessons/${lesson.id}`"` · `min-h-[44px] p-3 sm:p-4` · hover พื้นเทาอ่อน
- **ซ้าย** (`flex-shrink-0`): วงกลมเลขบท `w-9 h-9` — ถ้า `learning` ใช้ไอคอน `STATUS_STYLE[lessonStatus(learning)]` แทนเลข แล้วเลขบทย้ายไปบรรทัดชื่อ
- **กลาง** (`min-w-0 flex-1`):
  - บรรทัด 1: "บทที่ {learning?.order ?? index + 1}" (เล็ก เทา) + ชื่อบท `font-semibold text-sm sm:text-base break-words line-clamp-2`
  - บรรทัด 2 ป้าย (`flex flex-wrap gap-x-3 gap-y-1 text-xs`):
    - มี `learning`: `lessonReadBadge(learning)` · ถ้า `learning.quiz.total > 0` → `lessonQuizBadge(learning)` · งานของบท: ถ้ามี 1 ชิ้นแสดง `assignmentBadge(a, true, canAnswer)` พร้อมคำนำ "งาน" · ถ้ามีหลายชิ้นแสดง "งาน {ส่งแล้ว}/{ทั้งหมด}" (นับ `state !== 'not_submitted'`) — ใช้ `MyLearningStatusBadge.vue` ที่มีอยู่แล้ว (import ตรง path) ถ้า props เข้ากัน
    - ไม่มี `learning`: ข้อมูลจากแถวบทเรียน — "{topics_count} หัวข้อ" (ถ้า > 0) · "แบบทดสอบท้ายบท {questions_count} ข้อ" (ถ้า > 0) · "อ่านราว {min_read} นาที" (ถ้า > 0) ไอคอนเทา
    - `lesson.is_locked`: ป้าย 🔒 `lesson.price_label ?? 'ล็อกอยู่'` (เทา)
- **ขวา** (`flex-shrink-0 whitespace-nowrap`): ป้ายการกระทำ (ไม่ใช่ปุ่มแยก — ทั้งแถวกดได้อยู่แล้ว) สีหลักอ่อน `px-3 py-1.5 rounded-lg text-xs font-bold`
  - `lessonStatus` = `done` → "ทบทวน" (เทา) · `pending` → "ทำต่อ" · `actionable` หรือไม่มี `learning` → "อ่าน"
- ห้ามบวก/คำนวณคะแนน · ห้ามคัดลอกตรรกะสถานะ — import `lessonStatus`, `lessonReadBadge`, `lessonQuizBadge`, `assignmentBadge`, `STATUS_STYLE`, type `MyLearningLesson` จาก `~/composables/useMyLearning`

## เกณฑ์ผ่าน (Claude รันเอง + เปิดจอจริง)
```bash
cd C:/wamp64/www/nuxnan/ui
R=components/learn/course/lesson/LessonListRow.vue
P="pages/Learn/Courses/[id]/lessons.vue"
grep -c "dark:" $R                                                         # ≥ 15
grep -c "from '@iconify/vue'" $R                                           # ≥ 1
grep -c "\$fetch\|axios" $R "$P"                                           # 0
grep -n "ภาระงาน\|แบบฝึกหัด\|เสร็จสิ้น\|หมดเขต\|red-\|rose-" $R               # ไม่มี
grep -n "function lessonStatus\|function lessonReadBadge" $R               # ไม่มี (import จาก composable)
grep -n "LessonListRow\|useMyLearning\|LessonPost" "$P"                    # มีทั้ง 3 (LessonPost ยังอยู่สำหรับครู)
git diff --stat -- components/learn/course/lesson/LessonPost.vue           # ว่าง
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $R "$P"
npx vue-tsc --noEmit 2>&1 | grep -E "LessonListRow|Courses/\[id\]/lessons\.vue" ; echo tsc-filtered-done
git status --short
```
ตรวจจอจริง (บัญชีนักเรียน รายวิชา 25, 375×812):
- 4 บทอยู่ในจอแรก/เกือบจอแรก · แต่ละแถวขึ้น "อ่านจบแล้ว · แบบทดสอบท้ายบท x/y" ตรงกับหน้าภาพรวม · ป้ายขวา "ทำต่อ"
- แตะแถว → ไปหน้าบทเรียนนั้น · ย้อนกลับ → รายการยังอยู่และสถานะโหลดใหม่
- ไม่เลื่อนแนวนอน · ชื่อบทไทยยาวไม่แตกแนวตั้ง · dark mode · 768 / 1280px
- (ถ้าเจ้าของสลับบัญชีให้) ครู: หน้าเดิมทุกอย่าง
