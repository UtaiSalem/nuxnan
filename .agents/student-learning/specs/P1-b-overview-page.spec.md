# สเปค P1-b — หน้าเว็บ "ภาพรวมการเรียน" (`/Learn/Courses/{id}/my-progress`)

> แผนแม่: `.agents/plans/student-learning-ux.md` ข้อ 3 (หลักการ) · ข้อ 4 (คำศัพท์ D1) · ข้อ 5.1 · ข้อ 5.7 · ข้อ 6 แถว P1-b
> ฐานโค้ด: `main` @ `ce04b5fb` (2026-12-09 · มี API P1-a แล้ว)
> API: `GET /api/courses/{course}/my-learning[?member_id=]` — รูปคำตอบเต็มอยู่ใน `.agents/student-learning/specs/P1-a-my-learning-api.spec.md` และโค้ดจริง `api/nuxnanravel/app/Services/MyLearningService.php` **(อ่านทั้งสองก่อนเริ่ม)**
> **ไม่อยู่ใน shard นี้:** แท็บรายวิชา/ชื่อแท็บ/หน้าแรก (P1-c) · วิดเจ็ตข้างจอ (P1-d) · แถบลำดับขั้นวงกลม (P1-k) · แก้ `MyProgressDetails.vue` · backend ทุกไฟล์

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · `php artisan migrate` · แตะ `.env` · แตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · **ห้ามแก้ `components/learn/course/MyProgressDetails.vue`**
- รายงานกลับ: `git status --short` + `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- ออกแบบจากจอ 375px ขึ้นไป: class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg:
  ห้ามเขียน desktop-first เช่น `flex-row md:flex-col` — ต้องเป็น `flex-col md:flex-row`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ ให้จัดวางใหม่แทน (ซ้อนเป็นแถว/ย้ายลงล่าง)
- ปุ่ม/ลิงก์ที่กดได้ต้อง touch target >= 44px บนมือถือ (`min-h-[44px]` หรือ `p-3`) แล้วค่อยลดที่ sm:
- แถว flex: ฝั่งที่ห้ามถูกบีบใส่ `flex-shrink-0 whitespace-nowrap`,
  ฝั่งข้อความใส่ `min-w-0 flex-1 break-words` (ภาษาไทยไม่มีช่องว่าง จะแตกแนวตั้งถ้าโดนบีบ)
- ตาราง/โค้ด/ไดอะแกรมกว้าง ต้องอยู่ในกล่อง `overflow-x-auto` ของตัวเอง — ทั้งหน้าห้ามเลื่อนแนวนอน
- padding/font ไล่เล็กไปใหญ่: `p-3 sm:p-6`, `text-sm sm:text-base`
- `<script setup lang="ts">` เป็นค่าเริ่มต้น · เรียก API ผ่าน `useApi` เท่านั้น ห้าม `$fetch`/`axios` ตรง ๆ
- ห้าม import อะไรจาก `@inertiajs/*` ในโค้ดใหม่

## กติกาเฉพาะเรพนี้ (บั๊กที่ผู้ช่วยทำบ่อย)
- `useApi()` **ไม่รับอาร์กิวเมนต์** คืน `{ get, post, ... }` → `const api = useApi()` แล้ว `await api.get(url)` · error ของ `useApi` อ่าน body ที่ `err.data` (เช่น `err.data?.code === 'NOT_MEMBER'`) — ไม่ใช่ `err.response.data`
- ไอคอน: `import { Icon } from '@iconify/vue'` แล้ว `<Icon icon="fluent:..." />` (prop ชื่อ `icon` ไม่ใช่ `name`)
- component ในโฟลเดอร์ย่อย **ต้อง import ตรง ๆ** ด้วย path (ชื่อสั้นจะหายเงียบ ไม่มี error)
- page ต้องมี **root element เดียว** (ห้าม comment หรือ element ที่ระดับ root คู่กัน)
- dark mode ครบทุกส่วน (`dark:` ≥ 20 บรรทัดในไฟล์ component หลัก) · ใช้โทนการ์ดเดียวกับหน้าเดิม: `bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700`
- ต้นแบบ HopeUI: ค้นแล้วไม่มีการ์ดความคืบหน้า/รายการที่ตรง — **ใช้โทนการ์ดของ nuxnan ข้างบนแทน** ไม่ต้องไปหาใน `TemplateAndTheme/hopa/`

## ไฟล์ที่สร้าง/แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. สร้าง `composables/useMyLearning.ts`
2. สร้าง `components/learn/course/progress/MyLearningOverview.vue` (component หลัก)
3. สร้างได้ถ้าต้องการแยก (ไม่บังคับ): `components/learn/course/progress/MyLearningStatusBadge.vue`
4. แก้ `pages/Learn/Courses/[id]/my-progress.vue`

## 1. `composables/useMyLearning.ts`
```ts
export function useMyLearning(courseId: Ref<number | undefined>, memberId: Ref<number | null | undefined>)
// คืน { data, loading, error, errorCode, refresh }
```
- `data` = คำตอบ API ทั้งก้อน (type ตามสเปค P1-a — เขียน interface ไว้ในไฟล์นี้: `MyLearning`, `MyLearningLesson`, `MyLearningQuiz`, `MyLearningAssignment`, `MyLearningNextStep`)
- URL: `/api/courses/${courseId}/my-learning` + `?member_id=${memberId}` เมื่อมี memberId
- เก็บสถานะด้วย `useState` ที่ key คิดจาก**ค่า** (unwrap แล้ว) `` `my-learning:${unref(courseId)}:${unref(memberId) ?? 'me'}` `` — ห้ามใส่ Ref ลงใน template string · ใช้ `computed` ของ key แล้วสลับก้อนสถานะเมื่อ key เปลี่ยน (เช่นเก็บ map ของ key → ก้อน หรือ `useState` ใหม่ต่อ key) เพื่อให้หน้าอื่น (P1-d, P1-l) ใช้ก้อนเดียวกัน
- `refresh()` ยิงใหม่ทุกครั้ง · **ทิ้งคำตอบเก่า**: จำเลขคำขอล่าสุด ถ้าคำตอบที่กลับมาไม่ใช่คำขอล่าสุด (key เปลี่ยนไปแล้ว) ห้ามเขียนทับ · เรียกอัตโนมัติเมื่อ key เปลี่ยน (watch immediate) และฝั่ง client เท่านั้น (`if (import.meta.server) return`)
- `errorCode`: `'NOT_MEMBER' | 'FORBIDDEN' | 'MEMBER_NOT_FOUND' | 'UNKNOWN' | null` จาก `err.data?.code`
- helper ที่ export ด้วย (ใช้ทั้งในหน้านี้และหน้าต่อไป):
  - `formatScore(n: number): string` — ทศนิยมสูงสุด 2 ตำแหน่ง ตัด 0 ท้าย (54.50 → "54.5", 18 → "18")
  - `formatThaiDate(iso: string): string` — `Intl.DateTimeFormat('th-TH', { day: 'numeric', month: 'short', timeZone: 'Asia/Bangkok' })` → "30 ก.ย."
  - `formatThaiDateTime(iso)` — เพิ่ม `hour: '2-digit', minute: '2-digit'` → "5 ธ.ค. 09:00"
  - `daysUntil(iso): number` — `Math.ceil((due - now) / 86400000)` · `daysOverdue(iso): number` — `Math.floor((now - due) / 86400000)`
- **ห้ามมีฟังก์ชันบวก/คิดคะแนนใด ๆ** — คะแนนทุกตัวมาจาก API

## 2. หน้าจอ — ลำดับบนจอ 375px (บนลงล่าง)
การ์ดทุกใบเว้นกัน `space-y-3 sm:space-y-4` · ข้อความไทยทุกบรรทัดใช้คำตามข้อ 4 ของแผน (ห้าม "หมดเขต" · ห้าม "เสร็จสิ้น" · ห้าม "ภาระงาน")

### 2.0 สถานะพิเศษ (แสดงแทนทั้งหน้า)
- กำลังโหลดครั้งแรก: โครงเทา (skeleton) 3 การ์ด `animate-pulse`
- `errorCode === 'NOT_MEMBER'`: การ์ดเดียว ไอคอนกุญแจ "ข้อมูลการเรียนดูได้เฉพาะสมาชิกรายวิชา" + ปุ่ม "ไปหน้ารายวิชา" → `/Learn/Courses/{id}`
- ครู/admin ที่เปิดโดยไม่มี `member_id` และไม่มีแถวสมาชิก (ได้ NOT_MEMBER เหมือนกัน): ถ้า `isCourseAdmin` ให้เขียน "เลือกนักเรียนจากหน้าสมาชิกเพื่อดูผลการเรียน" + ปุ่ม "ไปหน้าสมาชิก" → `/Learn/Courses/{id}/members`
- error อื่น: "โหลดข้อมูลไม่สำเร็จ" + ปุ่ม "ลองใหม่" → `refresh()`

### 2.1 แถบรออนุมัติ (เฉพาะ `can_answer === false`)
แถบสีฟ้าอ่อน: "รอผู้สอนอนุมัติการเป็นสมาชิก · อ่านบทเรียนได้ระหว่างรอ"

### 2.2 การ์ด "ขั้นต่อไปของคุณ" (ต้องอยู่ในจอแรกที่ 375×812 โดยไม่ต้องเลื่อน)
- หัวเล็ก "ขั้นต่อไปของคุณ" · ไอคอนตาม `next_step.type` + `title` (ตัวหนา) + `detail` (บรรทัดล่าง)
- ปุ่มเต็มกว้าง `w-full min-h-[44px]` (`NuxtLink :to="next_step.url"`) ข้อความตาม type:
  | type | ปุ่ม | หมายเหตุ |
  |---|---|---|
  | `course_quiz_continue` | ทำข้อสอบต่อ | |
  | `overdue` / `due_soon` | ไปทำเลย | detail มาจาก API (มีคำว่า "ยังทำได้" อยู่แล้ว) · การ์ดขอบส้มสำหรับ overdue — **ห้ามแดง** |
  | `lesson_read` | อ่านบทเรียน | |
  | `lesson_quiz` | ทำแบบทดสอบท้ายบท | |
  | `lesson_assignment` / `course_assignment` | ไปทำงาน | |
  | `course_quiz` | เริ่มทำข้อสอบ | |
  | `exam_locked` | ดูวิธีปลดล็อกสิทธิ์สอบ | ปุ่มนี้**ไม่ไป url** — เปิดส่วน 2.8 และเลื่อนไปที่นั่น |
  | `waiting_open` | (ไม่มีปุ่ม) | ข้อความเทา |
  | `awaiting_approval` | (ไม่มีปุ่ม) | |
  | `done` | (ไม่มีปุ่ม) | ไอคอนถ้วย/เช็ค สีเขียว "เรียนครบทุกอย่างแล้ว" |
- ถ้า `backlog_count >= 2`: บรรทัดใต้ปุ่ม "เลยกำหนดส่งแล้ว {n} ชิ้น" (**ไม่เขียน "ยังทำได้ทั้งหมด"** — บางชิ้นอาจล็อกอยู่) + ลิงก์ "ดูรายการ" เลื่อนไปการ์ดที่มีชิ้น overdue ชิ้นแรก (ข้อสอบ → `#my-learning-quizzes` · งานรายวิชา → `#my-learning-assignments` · งานของบท → `#my-learning-lessons`) · สีส้มอ่อน/เทา ไม่ใช่แดง

### 2.3 การ์ดสรุป
- "เรียนไปแล้ว {progress.done} จาก {progress.total} ขั้น" + แถบ progress (`h-2 rounded-full`, ความกว้าง = `total > 0 ? done/total*100 : 0` %) · `total === 0` → เขียน "ยังไม่มีเนื้อหาให้เรียน" แทนตัวเลข
- "คะแนนสะสม {formatScore(score.earned)} / {formatScore(score.max)}" + "({score.percentage}%)" + ถ้ามี `grade_name` แสดงเป็นป้ายเล็ก
- บนจอ ≥ sm สองส่วนนี้วางคู่กันได้ (`flex-col sm:flex-row`)

### 2.4 การ์ด "บทเรียน" (`id="my-learning-lessons"`)
แถวละบท เป็น `NuxtLink` ไป `lesson.url` (`min-h-[44px]`, ทั้งแถวกดได้):
- บรรทัด 1: "บทที่ {order}" + `title` (`min-w-0 flex-1 break-words`) + ไอคอนสถานะบท (ขวา `flex-shrink-0`)
- บรรทัด 2 (ป้ายเล็ก `flex flex-wrap gap-x-3 gap-y-1 text-xs`):
  - การอ่าน: `read.done` → "อ่านจบแล้ว" · มี topic → "อ่านแล้ว {topics_done}/{topics_total} หัวข้อ" · ไม่งั้น "ยังไม่ได้อ่าน"
  - ท้ายบท (เฉพาะ `quiz.total > 0`): "แบบทดสอบท้ายบท {answered}/{total}" · ถ้า `quiz.locked`: `read_first` → "อ่านให้จบก่อน" · `not_approved` → "รออนุมัติ" (ไอคอนกุญแจ)
  - งานของบท (ถ้ามี): ทีละชิ้นตามสถานะงาน (ข้อ 3)
- สถานะบท (คิดจากข้อมูล ไม่ใช่คะแนน): ครบ = `read.done` และ (`quiz.total === 0` หรือ `answered === total`) และงานของบททุกชิ้น ≠ `not_submitted` → ✅ · เริ่มแล้วบางส่วน (อ่านบางหัวข้อ/ตอบบางข้อ/ส่งบางงาน) → ⏳ · นอกนั้น → ▶️
- ไม่มีบท → "ยังไม่มีบทเรียน"

### 2.5 การ์ด "ข้อสอบรายวิชา" (`id="my-learning-quizzes"`) และ "งาน" (`id="my-learning-assignments"`)
- ซ่อนการ์ดที่ไม่มีรายการ
- แถวละชิ้น `NuxtLink` ไป `url` · ชื่อซ้าย (`min-w-0 flex-1 break-words`) · ป้ายสถานะขวา/ล่าง (บน 375px ป้ายลงบรรทัดใหม่ได้ แต่ห้ามบีบชื่อ)
- ป้ายข้อสอบ (เช็คตามลำดับ):
  1. `state === 'submitted'` → ✅ "{score}/{max}" + "· ผ่าน" ถ้า `passed === true` / "· ไม่ผ่าน" ถ้า `false` · ถ้า `counted_score !== score` ต่อท้าย "· คะแนนที่นับเกรด {counted_score}"
  2. `state === 'in_progress'` → ⏳ "ทำค้าง" · ถ้า `counted_score > 0` ต่อท้าย "· สอบแก้อยู่ คะแนนที่นับตอนนี้ {counted_score}" · **ถ้า `!actionable` ต่อท้ายเหตุผลล็อกตามข้อ 3 ด้วย** (เช่น "ทำค้าง · รออนุมัติ") — ห้ามให้ดูเหมือนกดทำต่อได้
  3. `!actionable` (และยังไม่ส่ง/ไม่ทำค้าง) → 🔒 `not_open_yet`: "เปิดให้ทำ {formatThaiDateTime(opens_at)}" · `not_eligible`: "ยังไม่มีสิทธิ์สอบ" · `not_approved`: "รออนุมัติ"
  4. `overdue` → ⚠️ ส้ม "เลยกำหนดส่ง {daysOverdue} วัน · ยังทำได้" (0 วัน → "เลยกำหนดส่งวันนี้ · ยังทำได้")
  5. มี `due_at` → ▶️ "กำหนดส่ง {formatThaiDate(due_at)} (อีก {daysUntil} วัน)" (0/1 → "กำหนดส่งวันนี้")
  6. นอกนั้น → ▶️ "ทำได้"
  + ถ้ามี `suggested_minutes` แสดง "แนะนำ {n} นาที" เป็นข้อความเทาเล็ก
- ป้ายงาน (เช็คตามลำดับ): `graded` → ✅ "{score}/{max}" · `submitted` → ⏳ "ส่งแล้ว · รอตรวจ" · **ล็อก** → 🔒: งานของบทใช้ `locked`/`lock_reason` (`read_first` → "อ่านบทให้จบก่อน" · `not_approved` → "รออนุมัติ") · งานรายวิชาเมื่อ `can_answer === false` → "รออนุมัติ" · `not_submitted` + `overdue` → ⚠️ เหมือนข้อสอบ · มี `due_at` → ▶️ กำหนดส่ง… · นอกนั้น ▶️ "ยังไม่ส่ง"
- กล่องสิทธิ์สอบบนหัวการ์ดข้อสอบ: `exam_eligibility.status === 'ineligible'` และ `!can_take_exam` → กล่องส้ม "ยังไม่มีสิทธิ์สอบ · ขาดเรียน {absence_percent}%" + ปุ่ม "ดูวิธีปลดล็อก" (เปิด 2.8) — **ปุ่มนี้แสดงเฉพาะเมื่อดูของตัวเอง** (ไม่มี `memberId` prop) · ครูดูของนักเรียนเห็นแค่ข้อความ (ข้อมูลปลดล็อกใน `MyProgressDetails` เป็นของผู้ล็อกอิน ไม่ใช่ของนักเรียน) · `at_risk` → กล่องเหลืองอ่อน "ใกล้หมดสิทธิ์สอบ · ขาดเรียน {absence_percent}%"

### 2.6 การ์ด "คะแนนของฉัน แยกตามที่มา"
- แถวละที่มา `ชื่อ ……… earned / max` (formatScore): แบบทดสอบท้ายบท (`lesson_quiz`) · งาน (`assignment`) · ข้อสอบรายวิชา (`course_quiz`) · คะแนนที่ครูกรอก (`external`) — **ซ่อนแถวที่ max = 0** · โบนัส แสดงเมื่อ ≠ 0 (มีเครื่องหมาย +/−)
- บรรทัดล่าง "รวม {earned} / {max}" — ใช้ `score.earned`/`score.max` จาก API **ห้ามบวกเอง**
- "ยังขาด:" รายการจาก `score.missing` — งาน: "งาน {n} ชิ้น" · ข้อสอบ: ชื่อชุดจาก `quizzes` ที่ id ตรง (ถ้าหาไม่เจอข้าม) · ไม่มีอะไรขาด → ไม่แสดงบรรทัดนี้
- ข้อความเทาเล็กท้ายการ์ด: "คะแนนชุดเดียวกับที่ผู้สอนใช้คิดเกรด"

### 2.7 ไอคอน/สีสถานะ (ใช้ชุดเดียวทั้งหน้า — แผนข้อ 3.5)
| สถานะ | ไอคอน | สี |
|---|---|---|
| ✅ เสร็จ | `fluent:checkmark-circle-24-filled` | เขียว `text-green-600 dark:text-green-400` |
| ▶️ ทำได้ | `fluent:play-circle-24-regular` | สีหลัก `text-primary-600 dark:text-primary-400` (ถ้า primary ไม่มีใน tailwind config ใช้ `blue`) |
| ⏳ ทำค้าง/รอตรวจ | `fluent:clock-24-regular` | `text-amber-600 dark:text-amber-400` |
| 🔒 ยังทำไม่ได้ | `fluent:lock-closed-24-regular` | `text-gray-400 dark:text-gray-500` |
| ⚠️ เลยกำหนด ยังทำได้ | `fluent:warning-24-regular` | ส้ม `text-orange-600 dark:text-orange-400` — **ห้าม red** |

### 2.8 ส่วน "รายละเอียดเพิ่มเติม · ข้อมูลของฉันในรายวิชา" (พับไว้)
- ปุ่มหัวส่วน (`min-h-[44px]` เต็มกว้าง มีลูกศร) เปิด/ปิด · ข้างในคือ `<MyProgressDetails :key="`${courseId}:${data.member_id}`" :courseId="courseId" :memberId="data.member_id" />` **ตัวเดิม ไม่แก้**
  - `memberId` ต้องเป็น **`data.member_id` จากคำตอบ API** (นักเรียนทั่วไปไม่มี `targetMemberId` — ส่ง null ไปจะยิง URL พัง) · render เฉพาะเมื่อมี `data`
  - `:key` บังคับ mount ใหม่เมื่อเปลี่ยนนักเรียน (ตัวเดิมไม่มี watcher ของ props)
  - **ให้ภาพรวมโหลดใหม่ (`refresh()`) ทุกครั้งที่พับส่วนนี้** และเมื่อแท็บเบราว์เซอร์กลับมา focus (`visibilitychange` → visible) — เพราะการกดในส่วนนี้ (ให้คะแนน ยืนยันผล ปลดล็อก) ไม่แจ้งออกมา
  (ข้างในมี: ฟอร์มข้อมูลส่วนตัว · ยืนยันรับผล/อุทธรณ์เกรด · ปลดล็อกสิทธิ์สอบ · รายการเดิม · เครื่องมือให้คะแนนของครู — ยังต้องใช้ จนกว่า shard หลังจะย้ายทีละส่วน)
- mount `MyProgressDetails` ครั้งแรกเมื่อเปิด (`v-if` ด้วยตัวแปร "เคยเปิดแล้ว") แล้วใช้ `v-show` ตอนพับ (ไม่ยิง API ซ้ำทุกครั้ง)
- **เปิดอัตโนมัติ** เมื่อ: `courseMemberOfAuth?.completion_status === 'pending_acceptance'` (นักเรียนต้องยืนยันรับผล) หรือ ครูเปิดดูของนักเรียน (`isCourseAdmin && member_id`)
- ปุ่ม "ดูวิธีปลดล็อก..." (2.2 / 2.5 · เฉพาะดูของตัวเอง — ครูเห็นปุ่ม `exam_locked` เป็นข้อความเฉย ๆ) → เปิดส่วนนี้แล้ว `scrollIntoView({ behavior: 'smooth' })` ไปที่ `id="my-learning-details"`

## 3. `pages/Learn/Courses/[id]/my-progress.vue`
- คง inject `course`, `courseMemberOfAuth`, `isCourseAdmin` และตรรกะ `targetMemberId` เดิม
- หัวการ์ด: เปลี่ยนชื่อเป็น **"ภาพรวมการเรียน"** · ถ้าครูดูของนักเรียน ต่อท้าย "· {ชื่อนักเรียน}" ถ้าหาได้จาก data (ไม่มีก็ไม่ต้อง)
- เนื้อหา = `<MyLearningOverview :course-id="course.id" :member-id="targetMemberId" :is-course-admin="isCourseAdmin" :course-member-of-auth="courseMemberOfAuth" />` (import ตรงด้วย path)
- **ลบ** เงื่อนไข `v-if="course?.id && (targetMemberId || courseMemberOfAuth?.id)"` และกล่อง "ไม่พบข้อมูลรายวิชาหรือสมาชิก" — สถานะเหล่านี้ย้ายไป 2.0
- root element เดียว

## เกณฑ์ผ่าน (Claude จะรันเองทุกข้อ + เปิดจอจริง)
```bash
cd C:/wamp64/www/nuxnan/ui
F=components/learn/course/progress/MyLearningOverview.vue
grep -c "const api = useApi()" composables/useMyLearning.ts          # ≥ 1
grep -c "await useApi(\|\$fetch\|axios" composables/useMyLearning.ts $F   # 0 ทุกไฟล์
grep -c "from '@iconify/vue'" $F                                      # ≥ 1
grep -c "dark:" $F                                                    # ≥ 20
grep -n "หมดเขต\|เสร็จสิ้น\|ภาระงาน\|text-red-\|bg-red-" $F             # ไม่มี
grep -n "reduce(\|+= *.*score\|\.score *+" $F composables/useMyLearning.ts   # ไม่มีการบวกคะแนน
grep -n "MyProgressDetails" $F                                        # มี import แบบ path
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $F "pages/Learn/Courses/[id]/my-progress.vue"
npx vue-tsc --noEmit 2>&1 | grep -E "useMyLearning|MyLearningOverview|my-progress" ; echo "tsc-filtered-done"   # ไม่มี error ของไฟล์เรา
git status --short   # เฉพาะไฟล์ในรายการ
```
ตรวจจอจริง (Claude ทำเอง): บัญชีนักเรียน ที่ 375×812 → ปุ่มขั้นต่อไปอยู่ในจอแรก · ทั้งหน้าไม่เลื่อนแนวนอน · ข้อความไทยไม่แตกแนวตั้ง · dark mode · ครูเปิด `?member_id=` เห็นของนักเรียนและส่วน 2.8 เปิดเอง · 768 / 1280px
