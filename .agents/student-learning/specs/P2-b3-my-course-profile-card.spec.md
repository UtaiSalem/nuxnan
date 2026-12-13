# สเปค P2-b3 — ย้ายการ์ด "ข้อมูลส่วนตัวในรายวิชา" ขึ้นบนสุดของแท็บ "ข้อมูล"

> แผนแม่: `.agents/plans/course-own-profile-tab.md` (D-B) · ต่อจาก P2-b2 ที่ `ba6e0bf4`
> ฐานโค้ด: สาขา `feat/course-tab-own-profile`
> **ไม่อยู่ใน shard นี้:** ไฟล์ใด ๆ ใน `api/` (backend เสร็จแล้ว) · `CourseTabBar.vue` · `[id].vue`

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · `php artisan migrate` · แตะ `.env` · แตะ `api/`
- แก้ได้เฉพาะ 4 ไฟล์ในรายการ · ไฟล์อื่นโผล่ใน `git status` = ไม่ผ่าน
- **ห้ามประดิษฐ์ดีไซน์ใหม่** — งานนี้คือ "ย้าย" markup ที่มีอยู่แล้ว ไม่ใช่ออกแบบใหม่

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- ออกแบบจากจอ 375px ขึ้นไป: class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg:
  ห้ามเขียน desktop-first เช่น `flex-row md:flex-col` — ต้องเป็น `flex-col md:flex-row`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ ให้จัดวางใหม่แทน (ซ้อนเป็นแถว/ย้ายลงล่าง)
- ปุ่ม/ลิงก์/ช่องกรอกที่กดได้ต้อง touch target >= 44px บนมือถือ (`min-h-[44px]` หรือ `p-3`) แล้วค่อยลดที่ sm:
- แถว flex: ฝั่งที่ห้ามถูกบีบใส่ `flex-shrink-0 whitespace-nowrap`, ฝั่งข้อความใส่ `min-w-0 flex-1 break-words`
  (ภาษาไทยไม่มีช่องว่าง จะแตกเป็นแนวตั้งถ้าโดนบีบ)
- ทั้งหน้าห้ามเลื่อนแนวนอน · padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-6`, `text-sm sm:text-base`
- `<script setup lang="ts">` · เรียก API ผ่าน `useApi` เท่านั้น **ห้าม `$fetch` / `axios` ตรง ๆ**
- ไอคอน `import { Icon } from '@iconify/vue'` → `<Icon icon="..." />` · component ย่อย import ด้วย path เต็ม
- dark mode ทุกส่วนที่เพิ่มใหม่ · ห้าม import อะไรจาก `@inertiajs/*`

## บริบทที่วิเคราะห์จบแล้ว
การ์ด "ข้อมูลส่วนตัว" (เลขที่ · รหัสประจำตัว · ชื่อ-นามสกุล · กลุ่มเรียน) **มีอยู่แล้วและใช้งานได้จริง** แต่ฝังอยู่ที่
`ui/components/learn/course/MyProgressDetails.vue` บรรทัด **507-566** ซึ่งนักเรียนต้องเดิน
แท็บผลการเรียน → เลื่อนล่างสุด → กดพับ "รายละเอียดเพิ่มเติม · ข้อมูลของฉันในรายวิชา" กว่าจะเจอ
เจ้าของสั่งให้ย้ายไปไว้ **บนสุดของแท็บ "ข้อมูล"** ซึ่งตอนนี้เป็นแท็บแรกของนักเรียนแล้ว

**backend พร้อมแล้ว** (อย่าแก้ ใช้ตามนี้):
- `GET /api/courses/{courseId}/members/{memberId}/own-profile` → 200
  ```json
  { "success": true, "data": {
      "member_id": 12,
      "values":    { "member_name": "...", "member_code": "...", "order_number": 7, "group_id": null },
      "effective": { "member_name": "...", "member_code": "...", "order_number": 7 },
      "identity_source": "course_override",
      "locked": {
        "member_name":  { "locked": false, "reason": null },
        "member_code":  { "locked": true,  "reason": "รหัสประจำตัวมาจากทะเบียนสถาบัน · แจ้งครูผู้สอนเพื่อแก้ไข" },
        "order_number": { "locked": true,  "reason": "เลขที่มาจากทะเบียนห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข" },
        "group_id":     { "locked": true,  "reason": "กลุ่มเรียนกำหนดจากห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข" }
      },
      "groups": [ { "id": 1, "name": "ห้อง 1" } ]
  } }
  ```
  403 เมื่อไม่ใช่เจ้าของแถว · 404 เมื่อ member ไม่ได้อยู่ในคอร์สนั้น
- `PATCH /api/courses/{courseId}/members/{memberId}/update-own-profile` — รับ `member_name`, `member_code`, `order_number`, `group_id`
  - **ส่งเฉพาะคีย์ที่ต้องการเปลี่ยน** คีย์ที่ไม่ส่งจะไม่ถูกแตะ (backend ใช้ `$request->has()` แล้ว)
  - ถ้าส่งฟิลด์ที่ `locked = true` ด้วยค่าที่ต่างจากเดิม → **422** พร้อม
    `{ "success": false, "message": "...", "locked_fields": ["order_number"], "locked": {...} }`
  - ถ้าเลือกกลุ่มที่ `privacy = 'private'` → **422** พร้อม `message` บอกให้ไปขอเข้าร่วมที่หน้ากลุ่ม
- 🔴 **error shape ของ `useApi` คือ `err.data` และ `err.status`** ไม่ใช่ `err.response.data`
  โค้ดเดิมที่ `MyProgressDetails.vue:236` อ่าน `e.response?.status` ซึ่งผิดมาตลอด — **ห้ามลอกของเดิม**

## ไฟล์ที่แก้ได้ (path เต็ม)

### 1. สร้างใหม่: `C:\wamp64\www\nuxnan\ui\components\learn\course\members\MyCourseProfileCard.vue`

**ให้เปิดอ่าน `MyProgressDetails.vue` บรรทัด 497-580 ก่อน แล้วยก markup ของการ์ด (507-566) มาเป็นฐาน** ปรับตามนี้:
- props: `courseId: string | number` · `memberId: string | number` (ทั้งคู่ required)
- `onMounted` → `useApi().get('/api/courses/{courseId}/members/{memberId}/own-profile')` เก็บลง state
  - `watch` prop ทั้งสองด้วย ถ้าเปลี่ยนให้โหลดใหม่
  - ระหว่างโหลดแสดง skeleton/spinner แบบเดียวกับของเดิม (`Icon icon="eos-icons:loading"`)
  - โหลดไม่สำเร็จ → กล่องข้อความสั้น + ปุ่ม "ลองใหม่" (`min-h-[44px]`)
- หัวการ์ด: ไอคอน `fluent:person-edit-24-filled` + หัวข้อ **"ข้อมูลของฉันในรายวิชา"** + คำอธิบายสั้น
  "แก้ไขข้อมูลของคุณในรายวิชานี้ · ข้อมูลที่มาจากทะเบียนโรงเรียนแก้ไขได้โดยครูผู้สอนเท่านั้น"
- 4 ฟิลด์ เรียงตามนี้: **เลขที่ · รหัสประจำตัว · ชื่อ-นามสกุล · กลุ่มเรียน**
  - **ถ้า `locked[field].locked === true`** → แสดงเป็น **ค่าอ่านอย่างเดียว** (ข้อความธรรมดาในกล่องสีจาง ไม่ใช่ `<input disabled>`)
    พร้อมป้ายเหตุผลจาก `locked[field].reason` ใต้ค่า (`text-xs` สีเทา + ไอคอน `fluent:lock-closed-24-regular`)
    ค่าที่แสดงเอาจาก `values[field]` ถ้าว่างให้ fallback เป็น `effective[field]` · กลุ่มให้แสดง `name` ของกลุ่มที่ `id` ตรงกับ `values.group_id`
  - **ถ้าไม่ล็อก** → input ปกติ (`order_number` เป็น `type="number"`, `member_code`/`member_name` เป็น `type="text"`, `group_id` เป็น `<select>` จาก `data.groups` + ตัวเลือก `-- ไม่ระบุกลุ่ม --` ค่า `null`)
    placeholder ใช้ `effective[field]` เหมือนของเดิม
  - layout: `grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6` (มือถือเรียงลงมาทีละช่อง)
- ปุ่มบันทึก: แสดง **เฉพาะเมื่อมีอย่างน้อยหนึ่งฟิลด์ที่ไม่ล็อก** · `min-h-[44px]` · disabled ระหว่างบันทึก
  - ถ้าล็อกครบทุกฟิลด์ ให้แสดงข้อความแทนปุ่ม: "ข้อมูลทั้งหมดมาจากทะเบียนโรงเรียน · ติดต่อครูผู้สอนหากต้องการแก้ไข"
- `saveProfile()`:
  - สร้าง payload **เฉพาะฟิลด์ที่ `locked === false`** เท่านั้น (ห้ามส่งฟิลด์ที่ล็อกไปเลย แม้ค่าจะเท่าเดิม)
  - `order_number`: ส่งเป็น number ถ้ากรอก · ส่ง `null` ถ้าเว้นว่าง · `group_id`: ส่ง `null` เมื่อไม่ระบุ
  - สำเร็จ → `useSweetAlert().success('บันทึกข้อมูลเรียบร้อย')` แล้ว **โหลด `own-profile` ใหม่** (เพราะการแก้อาจทำให้สถานะล็อกเปลี่ยน)
  - ล้มเหลว → อ่าน `err.data` · ถ้า `err.status === 422` และมี `err.data.locked_fields` ให้แสดงข้อความจาก `err.data.message`
    และอัปเดต state `locked` จาก `err.data.locked` ทันที (จอจะได้เปลี่ยนช่องนั้นเป็นอ่านอย่างเดียวเอง)
    · 403 → "คุณไม่มีสิทธิ์แก้ไขข้อมูลนี้" · อื่น ๆ → `err.data?.message` หรือข้อความสำรอง
- **ห้ามใส่** ป้าย "นักเรียน (Student)" / "ผู้ดูแลระบบ (Admin)" / `sourceBadge` ในการ์ดนี้ (ข้อมูลนั้นอยู่ในหน้าผลการเรียน)

### 2. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\index.vue`
- import component ใหม่ด้วย path เต็ม (`~/components/learn/course/members/MyCourseProfileCard.vue`)
- วางเป็น **ลูกตัวแรกสุด** ของ `<div v-if="course" class="flex flex-col gap-6">` (บรรทัด 331) คือ**ก่อน** "Invitation Alert Card"
  ```
  <MyCourseProfileCard
    v-if="courseMemberOfAuth?.id"
    id="my-course-profile"
    class="scroll-mt-20"
    :course-id="course.id"
    :member-id="courseMemberOfAuth.id"
  />
  ```
- `courseMemberOfAuth` ในไฟล์นี้มาจาก `inject('courseMemberOfAuth')` อยู่แล้ว (ดูบรรทัด ~17) — ถ้ายังไม่มี computed ให้ใช้ ให้เพิ่ม computed สั้น ๆ **ห้ามยิง API ซ้ำเพื่อหา member**
- **ห้ามแตะส่วนอื่นของหน้านี้**

### 3. `C:\wamp64\www\nuxnan\ui\components\learn\course\MyProgressDetails.vue`
- **ลบการ์ดแก้ไข (บรรทัด 507-566) ออก** พร้อม state ที่ไม่ได้ใช้แล้ว: `form`, `isSaving`, `saveSuccess`, `saveProfile` และการ populate `form` ใน `fetchData`
- **แทนที่ด้วยบล็อกอ่านอย่างเดียว** (จำเป็น — ครูเปิดหน้านี้ดูของนักเรียนผ่าน `ProgressList.vue:1091` → `/my-progress?member_id=`
  ถ้าเอาออกเฉย ๆ ครูจะไม่เห็นเลขที่/รหัส/ชื่อ/กลุ่มของนักเรียนอีกเลย):
  - หัวข้อ "ข้อมูลในรายวิชา" + ป้าย role เดิม (`ผู้ดูแลระบบ (Admin)` / `นักเรียน (Student)`) + `sourceBadge` เดิม (ตอนนี้ backend เซ็ต `identity_source` ให้แล้ว ป้ายจึงแสดงได้จริง)
  - แสดง 4 ค่าเป็นข้อความ: เลขที่ · รหัสประจำตัว · ชื่อ-นามสกุล · กลุ่มเรียน (ใช้ `data.member.effective_*` และ `stats.groupName` ที่มีอยู่แล้ว)
  - layout `grid grid-cols-1 sm:grid-cols-2 gap-3`
  - **เฉพาะเมื่อ `!isCourseAdmin`** ให้มีลิงก์ท้ายบล็อก: `แก้ไขข้อมูลของฉัน →` ไปที่ `/Learn/Courses/{props.courseId}#my-course-profile` (`min-h-[44px]`)
- กล่องเตือน "ยังไม่มีเลขที่ (Order Number)" (บรรทัด ~569-576): เปลี่ยนข้อความให้ชี้ทางแทนการบอกให้กรอกตรงนั้น
  และเพิ่มลิงก์ `ไปกรอกเลขที่` → `/Learn/Courses/{props.courseId}#my-course-profile` (`min-h-[44px]`)
- **ห้ามแตะ** ส่วนคะแนน/แท็บย่อย/`fetchEligibilityStatus`/Echo listener/`canShowScore`

### 4. `C:\wamp64\www\nuxnan\ui\components\learn\course\progress\MyLearningOverview.vue`
- บรรทัด ~542 เปลี่ยนข้อความหัวข้อพับจาก
  `รายละเอียดเพิ่มเติม · ข้อมูลของฉันในรายวิชา` → **`รายละเอียดคะแนนรายข้อ`**
  (ไม่มีฟอร์มข้อมูลส่วนตัวอยู่ในนั้นแล้ว)
- **ห้ามแตะอย่างอื่นในไฟล์นี้**

## เกณฑ์ผ่าน (รันจริงแล้วแปะผลดิบ)
```bash
cd /c/wamp64/www/nuxnan

# 1. ห้ามมี $fetch / axios ตรง ๆ ในไฟล์ใหม่
grep -nE "\\\$fetch|axios" ui/components/learn/course/members/MyCourseProfileCard.vue
# ต้องไม่มีผลลัพธ์

# 2. ต้องใช้ script setup lang="ts"
grep -n '<script setup lang="ts">' ui/components/learn/course/members/MyCourseProfileCard.vue
# ต้องเจอ 1 บรรทัด

# 3. ห้ามมี template หลาย root — ต้องมี root เดียว
# (ตรวจด้วยตา: ใต้ <template> ต้องมี element เดียวครอบทั้งหมด)

# 4. ต้องไม่เหลือ saveProfile / update-own-profile ใน MyProgressDetails
grep -n "saveProfile\|update-own-profile" ui/components/learn/course/MyProgressDetails.vue
# ต้องไม่มีผลลัพธ์

# 5. accordion เปลี่ยนชื่อแล้ว
grep -n "รายละเอียดคะแนนรายข้อ" ui/components/learn/course/progress/MyLearningOverview.vue
grep -n "ข้อมูลของฉันในรายวิชา" ui/components/learn/course/progress/MyLearningOverview.vue
# ข้อแรกต้องเจอ · ข้อสองต้องไม่เจอ

# 6. การ์ดถูกติดตั้งในแท็บข้อมูลแล้ว
grep -n "MyCourseProfileCard\|my-course-profile" "ui/pages/Learn/Courses/[id]/index.vue"
# ต้องเจอ

# 7. ไฟล์ที่แตะต้องมีแค่ 4 ไฟล์
git status --short
git diff --stat
```

## รายงานกลับ
`git status --short` · `git diff --stat` · `git diff` เต็มของทั้ง 4 ไฟล์ · เนื้อไฟล์ใหม่ทั้งไฟล์ · ผลดิบของเกณฑ์ข้อ 1-7
