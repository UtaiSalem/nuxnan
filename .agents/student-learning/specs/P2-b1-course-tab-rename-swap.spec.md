# สเปค P2-b1 — แท็บรายวิชา: เปลี่ยนชื่อ "ภาพรวม" เป็น "ผลการเรียน" + สลับลำดับกับ "ข้อมูล"

> แผนแม่: `.agents/plans/course-own-profile-tab.md` (D-A, D-D)
> ฐานโค้ด: `main` @ `15ad9ebe`
> **ไม่อยู่ใน shard นี้:** ไฟล์ใด ๆ ใน `api/` · การ์ดข้อมูลส่วนตัว (P2-b3) · `[id].vue` (ห้ามแตะ — D-D สั่งว่า `handleRedirect` คงเดิม)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `npm run build` · `php artisan migrate` · แตะ `.env` · แตะ `api/`
- แก้ได้เฉพาะ 4 ไฟล์ในรายการข้างล่าง · ไฟล์อื่นโผล่ใน `git status` = ไม่ผ่าน
- **งานนี้เป็นการแก้ข้อความและลำดับ array เท่านั้น** — ถ้ามีบรรทัด `-` ใน `git diff` เกิน 6 บรรทัด = ไม่ผ่าน

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- ออกแบบจากจอ 375px ขึ้นไป: class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg:
  ห้ามเขียน desktop-first เช่น `flex-row md:flex-col` — ต้องเป็น `flex-col md:flex-row`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ ให้จัดวางใหม่แทน
- ปุ่ม/ลิงก์ที่กดได้ต้อง touch target >= 44px บนมือถือ (`min-h-[44px]` หรือ `p-3`)
- แถว flex: ฝั่งที่ห้ามถูกบีบใส่ `flex-shrink-0 whitespace-nowrap`, ฝั่งข้อความใส่ `min-w-0 flex-1 break-words`
- ทั้งหน้าห้ามเลื่อนแนวนอน · `<script setup lang="ts">` · เรียก API ผ่าน `useApi` เท่านั้น
- **งานนี้ไม่ต้องเพิ่ม class ใหม่เลย** — แค่อย่าทำของเดิมพัง

## บริบท (วิเคราะห์จบแล้ว ไม่ต้องคิดเอง)
เจ้าของโปรเจคสั่ง: นักเรียนคุ้นคำว่า "ผลการเรียน" มากกว่า "ภาพรวม" และให้สลับตำแหน่งแท็บ "ข้อมูล" กับ "ผลการเรียน"
- แท็บ id 9 = หน้า `/my-progress` ของนักเรียน ตอนนี้ชื่อ "ภาพรวม" และอยู่ตำแหน่งแรก
- แท็บ id 12 = หน้าหลักรายวิชา ชื่อ "ข้อมูล" (สำหรับสมาชิก) อยู่ตำแหน่งที่ 9
- **ห้ามเปลี่ยนเลข `id` ของแท็บใด ๆ** เด็ดขาด — เลขนี้ถูกเก็บลง DB คอลัมน์ `course_members.last_accessed_tab`
- **ห้ามแตะลำดับของครู (`isAdmin`) และของคนนอก (`isGuest`)**
- **ห้ามแตะ `activeTab`, `handleRedirect`, watcher ที่บันทึกแท็บล่าสุด, หรือเงื่อนไข `show` ของแท็บใด ๆ**

## ไฟล์ที่แก้ได้ (path เต็ม)

### 1. `C:\wamp64\www\nuxnan\ui\components\learn\course\v2\CourseTabBar.vue`

**แก้ที่ 1 — บรรทัด 82 ชื่อแท็บ id 9**

ของเดิม:
```
    { id: 9, name: 'ภาพรวม', icon: 'fluent:compass-northwest-24-regular', href: `${base}/my-progress`, show: !isAdmin && isMember },
```
ต้องเป็น:
```
    { id: 9, name: 'ผลการเรียน', icon: 'fluent:compass-northwest-24-regular', href: `${base}/my-progress`, show: !isAdmin && isMember },
```
(เปลี่ยนแค่ `name` — `id`, `icon`, `href`, `show` ต้องเหมือนเดิมทุกตัวอักษร)

**แก้ที่ 2 — บรรทัด 91-95 ลำดับของนักเรียน**

ของเดิม:
```
  const order = isAdmin
    ? [12, 8, 11, 7, 1, 2, 3, 4, 13, 5, 10, 14, 15, 16]
    : isMember
      ? [9, 1, 3, 2, 7, 11, 5, 4, 12, 16]
      : [12, 1, 2, 11, 5, 16]
```
ต้องเป็น:
```
  const order = isAdmin
    ? [12, 8, 11, 7, 1, 2, 3, 4, 13, 5, 10, 14, 15, 16]
    : isMember
      ? [12, 1, 3, 2, 7, 11, 5, 4, 9, 16]
      : [12, 1, 2, 11, 5, 16]
```
(สลับแค่ตัวแรกกับตัวที่เก้าของบรรทัด `isMember` — อีกสองบรรทัดห้ามแตะ)

**ห้ามแตะบรรทัด 72** (`{ id: 12, name: isGuest ? 'ภาพรวม' : 'ข้อมูล', ... }`) — คนนอกยังต้องเห็นคำว่า "ภาพรวม" ตามเดิม

### 2. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\my-progress.vue`

บรรทัด 35 ของเดิม:
```
        <span class="min-w-0 flex-1 break-words">ภาพรวมการเรียน</span>
```
ต้องเป็น:
```
        <span class="min-w-0 flex-1 break-words">ผลการเรียน</span>
```

### 3. `C:\wamp64\www\nuxnan\ui\components\learn\course\CourseProgressWidget.vue`

บรรทัด 151 ของเดิม:
```
              ดูภาพรวมการเรียน
```
ต้องเป็น:
```
              ดูผลการเรียน
```

บรรทัด 159 ของเดิม:
```
            <span class="whitespace-nowrap">ดูภาพรวมการเรียน</span>
```
ต้องเป็น:
```
            <span class="whitespace-nowrap">ดูผลการเรียน</span>
```

### 4. `C:\wamp64\www\nuxnan\ui\components\learn\course\lesson\LessonInteractionTabs.vue`

บรรทัด 1061 ของเดิม:
```
            <span class="min-w-0 text-center break-words">ทำครบทุกขั้นที่เปิดอยู่แล้ว · ดูภาพรวมการเรียน</span>
```
ต้องเป็น:
```
            <span class="min-w-0 text-center break-words">ทำครบทุกขั้นที่เปิดอยู่แล้ว · ดูผลการเรียน</span>
```

## เกณฑ์ผ่าน (รันจริงแล้วแปะผลดิบมาในรายงาน)

```bash
cd /c/wamp64/www/nuxnan

# 1. ต้องไม่เหลือคำว่า "ภาพรวมการเรียน" ในไฟล์ทั้ง 4 (ที่อื่นในเรพไม่เกี่ยว)
grep -n "ภาพรวมการเรียน" ui/components/learn/course/v2/CourseTabBar.vue "ui/pages/Learn/Courses/[id]/my-progress.vue" ui/components/learn/course/CourseProgressWidget.vue ui/components/learn/course/lesson/LessonInteractionTabs.vue
# ต้องไม่มีผลลัพธ์ (exit 1)

# 2. ชื่อแท็บ id 9 ต้องเป็น "ผลการเรียน"
grep -n "id: 9, name: 'ผลการเรียน'" ui/components/learn/course/v2/CourseTabBar.vue
# ต้องเจอ 1 บรรทัด

# 3. ลำดับนักเรียนต้องขึ้นต้นด้วย 12 และลงท้ายด้วย 9, 16
grep -n "\[12, 1, 3, 2, 7, 11, 5, 4, 9, 16\]" ui/components/learn/course/v2/CourseTabBar.vue
# ต้องเจอ 1 บรรทัด

# 4. ลำดับครูและคนนอกต้องไม่ถูกแตะ
grep -n "\[12, 8, 11, 7, 1, 2, 3, 4, 13, 5, 10, 14, 15, 16\]" ui/components/learn/course/v2/CourseTabBar.vue
grep -n "\[12, 1, 2, 11, 5, 16\]" ui/components/learn/course/v2/CourseTabBar.vue
# ต้องเจออย่างละ 1 บรรทัด

# 5. บรรทัด 72 (คนนอกเห็น "ภาพรวม") ต้องยังอยู่เหมือนเดิม
grep -n "isGuest ? 'ภาพรวม' : 'ข้อมูล'" ui/components/learn/course/v2/CourseTabBar.vue
# ต้องเจอ 1 บรรทัด

# 6. ต้องไม่มีไฟล์อื่นถูกแตะ และ deletion ต้องน้อย
git status --short
git diff --stat
# ต้องมีแค่ 4 ไฟล์ (บวกไฟล์ .md ของแผนที่ยังไม่ commit ซึ่งไม่ใช่ของคุณ ห้ามแตะ)
```

## รายงานกลับ
แปะ `git status --short`, `git diff --stat`, `git diff` เต็มของทั้ง 4 ไฟล์ และผลดิบของเกณฑ์ข้อ 1-6 ทุกข้อ
