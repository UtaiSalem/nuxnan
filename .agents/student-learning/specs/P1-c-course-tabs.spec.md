# สเปค P1-c — แท็บรายวิชา (เรียงใหม่/ชื่อใหม่) · หน้าแรก = ภาพรวม · ปกย่อบนมือถือ

> แผนแม่: `.agents/plans/student-learning-ux.md` ข้อ 3.6 (ปุ่มขั้นต่อไปในจอแรก 375×812) · ข้อ 4 (คำศัพท์ D1) · ข้อ 5.1 · ข้อ 5.2 · D2 · D8 (ใช้ตัวเลือก ก = คง "รายได้" ไว้ ย้ายไปท้ายสุด)
> ฐานโค้ด: `main` @ `5871f090` (มีหน้าภาพรวม P1-b แล้ว)
> **ไม่อยู่ใน shard นี้:** วิดเจ็ตข้างจอ (P1-d) · หน้ารายการบทเรียน (P1-e) · backend ทุกไฟล์ · หน้า `my-progress.vue` / `MyLearningOverview.vue`

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · แตะ `.env` · แตะ `api/`
- แก้ได้เฉพาะ 4 ไฟล์ในรายการ · รายงานกลับ: `git status --short` + `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- ออกแบบจากจอ 375px ขึ้นไป: class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg:
  ห้ามเขียน desktop-first เช่น `flex-row md:flex-col` — ต้องเป็น `flex-col md:flex-row`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ (ข้อยกเว้นเดียวในงานนี้อยู่ในข้อ 3 พร้อมเหตุผล)
- ปุ่ม/ลิงก์ที่กดได้ต้อง touch target >= 44px บนมือถือ (`min-h-[44px]` หรือ `p-3`) แล้วค่อยลดที่ sm:
- แถว flex: ฝั่งที่ห้ามถูกบีบใส่ `flex-shrink-0 whitespace-nowrap`, ฝั่งข้อความใส่ `min-w-0 flex-1 break-words`
- ทั้งหน้าห้ามเลื่อนแนวนอน · `<script setup lang="ts">` · เรียก API ผ่าน `useApi` เท่านั้น
- ไอคอน `import { Icon } from '@iconify/vue'` → `<Icon icon="..." />` · component ย่อย import ตรงด้วย path
- dark mode ทุกส่วนที่เพิ่มใหม่

## ไฟล์ที่แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. `components/learn/course/v2/CourseTabBar.vue`
2. `pages/Learn/Courses/[id].vue` (เฉพาะ `handleRedirect`)
3. `components/learn/course/v2/CourseHero.vue`
4. `components/learn/course/v2/CoursePageShell.vue` (เฉพาะส่ง prop `compact` ให้ `CourseHero`)

## 1. `CourseTabBar.vue` — ลำดับและชื่อแท็บ
**ห้ามเปลี่ยนเลข `id` ของแท็บใด ๆ** (เลขเก็บใน DB `course_members.last_accessed_tab`) — เปลี่ยนแค่ `name`, `icon`, ลำดับ
- ชื่อใหม่ (D1 — ใช้กับทุกบทบาท): id 2 `ภาระงาน` → **`งาน`** · id 3 `ทดสอบ` → **`ข้อสอบ`** · id 9 (ของนักเรียน) `ผลเรียน` → **`ภาพรวม`** ไอคอน `fluent:compass-northwest-24-regular` · id 10 ของครูคงชื่อ "ผลเรียน"
- **id 12 (`/Learn/Courses/{id}` หน้าข้อมูลรายวิชา)**: ชื่อ **`ภาพรวม`** เมื่อผู้ดูไม่ใช่สมาชิกและไม่ใช่ครู (เป็นหน้าแนะนำ + ปุ่มสมัคร — D2) · นอกนั้นคงชื่อ "ข้อมูล"
- ลำดับแยก 3 กลุ่ม (สร้าง list ตามกลุ่ม แทนการเรียงตายตัวชุดเดียว):
  - **นักเรียน** (`courseMemberOfAuth && !isCourseAdmin`): ภาพรวม(9) · บทเรียน(1) · ข้อสอบ(3) · งาน(2) · เข้าเรียน(7) · กระดาน(11) · กลุ่ม(5) · สมาชิก(4) · ข้อมูล(12) · รายได้(16)
  - **ไม่ใช่สมาชิก** (`!courseMemberOfAuth && !isCourseAdmin`): ภาพรวม(12) · บทเรียน(1) · งาน(2) · กระดาน(11) · กลุ่ม(5) · รายได้(16)
  - **ครู** (`isCourseAdmin`): ลำดับเดิมทุกตัว (ข้อมูล · ตั้งค่า · กระดาน · เข้าเรียน · บทเรียน · งาน · ข้อสอบ · สมาชิก · ผู้ดูแล · กลุ่ม · ผลเรียน(10) · คะแนนภายนอก · สรุปคะแนน · รายได้) — ต่างแค่ชื่อ งาน/ข้อสอบ
  - เงื่อนไข `show` ของแต่ละแท็บให้คงผลเดิม (ใครเห็นแท็บไหนต้องเหมือนเดิมทุกบทบาท)
- `activeTab` และ watcher ที่บันทึกแท็บล่าสุด **ไม่ต้องแก้**

## 2. `pages/Learn/Courses/[id].vue` — `handleRedirect` (D2)
เข้าหน้าหลักรายวิชา (`/Learn/Courses/{id}` หรือมี `/` ท้าย):
- **ไม่ใช่สมาชิก** → อยู่หน้าเดิม (= "ภาพรวม" ของคนนอก) — ไม่ redirect (เหมือนเดิม)
- **นักเรียน** (`courseMemberOfAuth && !isCourseAdmin`):
  - `last_accessed_tab` ว่าง/0 → `my-progress` (เดิมไป `feeds`)
  - เป็นแท็บเฉพาะครู (8, 10, 13, 14, 15) → `my-progress` (เดิมไป `feeds`)
  - 12 → อยู่หน้าเดิม · อื่น ๆ → แท็บนั้น
- **ครู** (`isCourseAdmin`): พฤติกรรมเดิม (ว่าง/0 → `feeds`)
- เพิ่ม `16: 'support'` ใน `tabRoutes` (เดิมขาด ทำให้คนที่เข้า "รายได้" ล่าสุดค้างที่หน้าข้อมูล)
- ใช้ `navigateTo(..., { replace: true })` เพื่อไม่ให้ปุ่มย้อนกลับเด้งกลับมาหน้าหลักแล้ว redirect วน
- **redirect ครั้งเดียวต่อการเข้ารายวิชา:** ตอนนี้ `fetchCourse()` เรียก `handleRedirect()` ทุกครั้งที่โหลดสำเร็จ รวมถึง `refreshCourse` ที่หน้าลูกเรียก — ถ้านักเรียนกดแท็บ "ข้อมูล" แล้วมีการ refresh ก่อนบันทึกแท็บล่าสุด (debounce 1 วิ) จะถูกดีดออกจากหน้าข้อมูล · แก้: เก็บ `const redirectedCourseId = ref<string | null>(null)` · `handleRedirect` ทำงานเฉพาะเมื่อ `redirectedCourseId.value !== courseId.value` และเมื่อทำแล้ว (มี `courseMemberOfAuth` — ประเมินแล้วจะไปหรือไม่ไปก็ตาม) ให้ตั้ง `redirectedCourseId.value = courseId.value` · คนนอกไม่ตั้ง flag (สมัครเสร็จแล้ว `fetchCourse(true)` จะพาไปภาพรวมได้)

## 3. ปกรายวิชาแบบย่อบนมือถือ (`CourseHero.vue` + `CoursePageShell.vue`)
ปัญหาที่วัดจริง (P1-b, 375×812): หัวรายวิชาสูง ~760px ปุ่มขั้นต่อไปของหน้าภาพรวมไปอยู่ที่ ~894px — **ต้องอยู่ในจอแรก**
- `CourseHero.vue` เพิ่ม prop `compact: { type: Boolean, default: false }`
- `CoursePageShell.vue` ส่ง `:compact="isActiveStudent && !isCourseInfoRoute"` (ทุกแท็บยกเว้นหน้าข้อมูล)
  - `isActiveStudent` = `!isCourseAdmin && courseMemberOfAuth?.course_member_status === 1 && !(courseMemberOfAuth?.status === 0 && Number(course?.tuition_fees ?? 0) > 0)` — เงื่อนไขเดียวกับ `CourseActionButton.vue:20-25`
  - **สมาชิกที่รออนุมัติ (`course_member_status === 0`) หรือยังไม่ชำระเงิน ห้ามใช้ compact** เพราะปุ่ม "รอการตอบรับ/ยกเลิกคำขอ" และ "ชำระเงินเพื่อเริ่มเรียน" อยู่ใน `CourseActionButton` และต้องเห็นทุกแท็บ
  - สมาชิกที่ใช้งานแล้ว: "ออกจากรายวิชา" ยังอยู่ในแท็บ "ข้อมูล" และจอ ≥ md
- เมื่อ `compact`:
  - **ใต้ `md` (มือถือ/แท็บเล็ตเล็ก)** แสดงแถวเดียว: โลโก้ `h-10 w-10 rounded-xl` (`flex-shrink-0`) · คอลัมน์ข้อความ `min-w-0 flex-1`: ชื่อรายวิชา `text-sm leading-5 font-black line-clamp-2 break-words` + รหัส `#code` บรรทัดเดียว `text-xs leading-4 truncate` (ถ้ามี) · ปุ่มไอคอนสนับสนุน `mdi:hand-heart` สีอำพัน 44×44 (`flex-shrink-0`, `aria-label="สนับสนุนแต้ม"`, emit `support-course` เหมือนปุ่มเดิม, แสดงเฉพาะ `course?.donation_enabled !== false`) · padding `px-3 py-2.5` · ความสูงรวม ≤ 80px (20+20+16+20 = 76)
  - ส่วนที่ไม่แสดงใต้ `md`: ป้ายภาคเรียน/ปี/ระดับชั้น · สถิติ (แต้มรายวิชา/บทเรียน/ผู้เรียน/กลุ่ม) · ปุ่มสนับสนุนตัวใหญ่ · ปุ่มสถานะสมาชิก (`CourseActionButton`) · ชื่อผู้สอน/โรงเรียน
    **ข้อยกเว้นเรื่อง `hidden`:** ทุกอย่างนี้ยังอยู่ครบในแท็บ "ข้อมูล" (หน้านั้น `compact = false`) และบนจอ ≥ `md` — จึงใช้ `hidden md:...` กับบล็อกเต็มได้ · ห้ามซ่อนอย่างอื่น
  - **≥ `md`**: หน้าตาเดิมทุกอย่าง (บล็อกเต็มเดิม) — desktop ไม่เปลี่ยน
  - ทำได้ด้วยการมี 2 บล็อก: บล็อกย่อ `md:hidden` (render เมื่อ `compact`) + บล็อกเต็มเดิมใส่ `:class="compact ? 'hidden md:block' : ''"` · ห้าม copy ตรรกะ (ใช้ computed เดิม เช่น `logoUrl`)
- ไม่ `compact` → หน้าตาเดิม 100%

## เกณฑ์ผ่าน (Claude รันเอง + เปิดจอจริง)
```bash
cd C:/wamp64/www/nuxnan/ui
grep -n "ภาระงาน\|'ทดสอบ'" components/learn/course/v2/CourseTabBar.vue          # ไม่มี
grep -c "id: 9\|id: 12\|id: 16" components/learn/course/v2/CourseTabBar.vue     # มี (เลข id คงเดิม)
grep -n "16: 'support'\|replace: true\|my-progress" "pages/Learn/Courses/[id].vue"
grep -n "compact" components/learn/course/v2/CourseHero.vue components/learn/course/v2/CoursePageShell.vue
grep -c "\$fetch\|axios" components/learn/course/v2/CourseTabBar.vue components/learn/course/v2/CourseHero.vue   # 0
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" components/learn/course/v2/CourseTabBar.vue components/learn/course/v2/CourseHero.vue components/learn/course/v2/CoursePageShell.vue "pages/Learn/Courses/[id].vue"
npx vue-tsc --noEmit 2>&1 | grep -E "CourseTabBar|CourseHero|CoursePageShell|Courses/\[id\]\.vue" ; echo tsc-filtered-done
git status --short   # เฉพาะ 4 ไฟล์
```
ตรวจจอจริง (บัญชีนักเรียน, 375×812):
- เปิด `/Learn/Courses/25/my-progress` → ปุ่มขั้นต่อไป (`getBoundingClientRect().bottom`) ≤ 812 ที่ scroll 0
- แถบแท็บเห็น ภาพรวม · บทเรียน · ข้อสอบ ครบ 3 ตัวโดยไม่เลื่อนแถบ
- ไม่เลื่อนแนวนอน · ชื่อรายวิชาไทยยาวไม่แตกแนวตั้ง · dark mode
- แท็บ "ข้อมูล" ยังเห็นปกเต็ม · ที่ 1280px หน้าตาเหมือนเดิมทุกแท็บ
