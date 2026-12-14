# แผน — แท็บรายวิชามุมนักเรียน: "ผลการเรียน" + ข้อมูลส่วนตัวในรายวิชา

> สั่งโดยเจ้าของโปรเจค 2026-12-14 · ต่อยอดจาก `.agents/plans/student-learning-ux.md` ข้อ 5.2 (P1-c)
> ฐานโค้ด: `main` @ `15ad9ebe` · ผ่านการวิจารณ์โดยผู้ช่วยตรวจ 2026-12-14 (แก้แล้ว 12 ข้อ)

## สถานะ (2026-12-14) · สาขา `feat/course-tab-own-profile`
- ✅ **P2-b1 แท็บ** (commit `93f83b42`) — agy (gemini-4-neon-high) · ตรวจแล้ว: 4 ไฟล์ +5/-5 · เกณฑ์ grep 6 ข้อผ่าน · `[id].vue` ไม่ถูกแตะ (D-D)
- ✅ **P2-b2.1 ปิดช่องโหว่ backend** (commit `220af751`) — codex (`task-mxmf9lgq-p6t8ta`) · ตรวจแล้ว: controller +40/-8 · เทสต์ใหม่ `CourseMemberOwnProfileTest` 9/9 ผ่านบน MySQL จริง · กันถอยหลัง `CourseMemberRemovalTest` 7/7 + `CourseGroup*` 17/17 ผ่าน · pint สะอาด (6 ไฟล์ที่ pint ตีกลับเป็นหนี้เดิม ไม่ใช่ของงานนี้)
- ✅ **P2-b2 กติกาล็อก + `own-profile`** — codex (`task-mxmgc2u4-3zahre`) · ตรวจแล้ว: 3 ไฟล์ `+111/-7` + เทสต์ใหม่ `CourseMemberIdentityLockTest` 14/14 · `CourseMemberOwnProfileTest` 9/9 ยังเขียว · กันถอยหลัง `CourseGroupClassroomImportTest` 11/11 + `ClassroomStudent*` 10/10 · pint สะอาด (Claude แก้ line ending ของ `routes/learn/course.php` ที่ codex เขียนเป็น CRLF ทั้งไฟล์ — git normalize ให้อยู่แล้ว diff จึงเหลือ 1 บรรทัด) · commit `ba6e0bf4`
- ✅ **P2-b3 การ์ดในแท็บข้อมูล** — codex (`task-mxmh435j-p12owl`) · ตรวจแล้ว: 4 ไฟล์ `+48/-122` (ลบการ์ดเก่า+ฟอร์ม ไม่แตะส่วนคะแนน) · เกณฑ์ 7 ข้อผ่าน · SFC ทั้ง 4 ไฟล์ parse + compileTemplate ผ่าน · **ยังไม่ commit**
  - ⚠️ **ยังไม่ได้ตรวจจอจริง** — ต้องล็อกอินเป็นนักเรียน (user 2) ซึ่งเจ้าของทำเอง · สิ่งที่ต้องดู: การ์ดอยู่เหนือพับที่ 375px หรือไม่ (ถ้าไม่ ให้ส่ง `compact` ให้ `CourseHero` ของแท็บนี้ตาม P2-b3 ข้อ 4) · ความกว้างแท็บ "ผลการเรียน" · ฟิลด์ที่ล็อกต้องเป็นกล่องอ่านอย่างเดียวไม่ใช่ input

## 0. โจทย์ (คำสั่งเจ้าของ)
1. นักเรียนคุ้นกับคำว่า **"ผลการเรียน"** มากกว่า "ภาพรวม" → เปลี่ยนชื่อแท็บ
2. **สลับตำแหน่ง** เมนู "ข้อมูล" กับ "ผลการเรียน"
3. นักเรียนต้อง **เห็นและแก้ไขข้อมูลส่วนตัวในรายวิชา** ได้โดยสะดวก

## 1. สิ่งที่เคาะแล้ว (2026-12-14)
- **D-A สลับตรง ๆ ตามที่สั่ง** — "ข้อมูล" ขึ้นแท็บแรก · "ผลการเรียน" ตกไปลำดับที่ 9
- **D-B การ์ดข้อมูลส่วนตัวไปไว้บนสุดของแท็บ "ข้อมูล"** (ย้าย ไม่ใช่ทำซ้ำสองที่)
- **D-C ล็อกฟิลด์ที่มาจากทะเบียน** — ค่าที่โรงเรียนเป็นเจ้าของให้แสดงอย่างเดียว แก้เองไม่ได้
- **D-D หน้าแรกของนักเรียนคง "ผลการเรียน"** — `handleRedirect` **ไม่แตะ** · `defaultTab` ของนักเรียนยังเป็น 9 (`my-progress`) · การสลับลำดับ (D-A) เปลี่ยนแค่ตำแหน่งในแถบแท็บ ไม่เปลี่ยนหน้าที่เปิดขึ้นมา

## 2. สภาพปัจจุบัน (ตรวจจากโค้ดแล้ว 2 รอบ)

### 2.1 แท็บ
`ui/components/learn/course/v2/CourseTabBar.vue:71-95`
- id 9 = `ภาพรวม` → `/my-progress` · แสดงเมื่อ `!isAdmin && isMember` · id 10 ของครู = `ผลเรียน` (`show: isAdmin`) ไม่มีทางโผล่พร้อมกัน
- id 12 = `ข้อมูล` (คนนอกเห็นเป็น `ภาพรวม`) → หน้าหลักรายวิชา
- ลำดับนักเรียน: `[9, 1, 3, 2, 7, 11, 5, 4, 12, 16]`
- **map เลขแท็บมี 3 ที่** (ไม่ใช่ 2): `[id].vue:66-71` (tab→route) · `CourseTabBar.vue:43-63` (path→tab) · `CourseTabBar.vue:71-87` (tab→href)
- `ui/pages/Learn/Courses/[id].vue:64` — `defaultTab` นักเรียน = 9 (`my-progress`) เมื่อยังไม่เคยเปิดแท็บไหน

### 2.2 การ์ดข้อมูลส่วนตัว — **มีอยู่แล้วและแก้ได้จริง แต่ถูกฝังลึก**
`ui/components/learn/course/MyProgressDetails.vue:507-566` (เลขที่ · รหัสประจำตัว · ชื่อ-นามสกุล · กลุ่มเรียน)
เส้นทางกว่าจะเจอ: `แท็บภาพรวม` → เลื่อนล่างสุด → กดพับ `รายละเอียดเพิ่มเติม · ข้อมูลของฉันในรายวิชา` (`MyLearningOverview.vue:530-562`) → การ์ดอยู่บนสุดของ `MyProgressDetails`
- บันทึกผ่าน `PATCH /api/courses/{course}/members/{member}/update-own-profile` (`CourseMemberController.php:1678`)
- `MyProgressDetails` ขอข้อมูลผ่าน `GET .../members/{member}/progress` = endpoint หนัก (โหลดบทเรียน · งาน · ข้อสอบ · คำตอบทั้งวิชา) — เอามาเรนเดอร์แค่การ์ดไม่คุ้ม
- **`MyProgressDetails` ถูกเรนเดอร์ให้ครูดูของนักเรียนด้วย** (`ProgressList.vue:1091` → `/my-progress?member_id=` · `my-progress.vue:20-26`) → การ์ดเดิมในมุมครูคือ "ฟอร์มที่กดบันทึกแล้วได้ 403 เสมอ"

### 2.3 ทะเบียนเป็นเจ้าของข้อมูลจริงแค่ไหน
`app/Services/LearnerIdentityService.php`
- fallback: `member_name → users.name` · `member_code → academy_members.member_code` · `order_number → classroom_students.student_number` (ปีที่ `is_current`)
- `autoPopulate()` **คัดลอกค่าทะเบียนลง `course_members` ตอนสร้างสมาชิก** (`CourseMemberController:472`, `CourseClassroomRosterService:470`) → `source` กลายเป็น `course_override` เสมอ
  **⚠️ "ล็อกเมื่อ `identity_source === 'classroom'`" ใช้ไม่ได้** — ต้องล็อกจาก "ทะเบียนมีค่าให้หรือไม่"
- `app/Services/Course/CourseClassroomRosterService.php:472-474` ทับ `order_number` ทุกครั้งที่ซิงก์ · `:467` กำหนด `group_id` จากห้องเรียน · `:456-458` **ข้าม `role == 4`**
- service อ่านตาราง `students` แค่เพื่อเอา `id` ไปหา `classroom_students` (`:66-68`) — **ไม่เคยอ่านคอลัมน์ `student_id` / `first_name_th` / `last_name_th`** ทั้งที่เป็นชื่อและรหัสตามทะเบียนจริง
- **แหล่งความจริงสองชุดไม่ตรงกัน:**

  | | `LearnerIdentityService::resolve():60-82` (ฐานของกติกาล็อก) | `CourseClassroomRosterService::roster():170-184` (ตัวที่ทับค่าจริง) |
  |---|---|---|
  | ปีการศึกษา | บังคับ `is_current = true` | **ไม่กรองปีเลย** |
  | สถานะแถว | **ไม่กรอง `status`** | `status = 'active'` |
  | หลายแถว | `->first()` ไม่มี `orderBy` | เรียงตาม student_number |

  `classroom_students` UNIQUE เป็น `(classroom_id, student_id)` + มี `promoted/repeating/superseded` จาก rollover → **มีหลายแถวต่อ student ในปีเดียวกันได้** (ย้ายห้องกลางปี)

### 2.4 ช่องโหว่/บั๊กที่เจอระหว่างสำรวจ (ยืนยันทุกข้อ)
1. `updateOwnProfile:1706-1710` **เขียนทับทั้ง 3 ฟิลด์โดยไม่ดูว่าคีย์ถูกส่งมาหรือไม่** → ไม่ส่ง = `null` (endpoint ครู `update():571-579` ใช้ `$request->has()` กั้นไว้)
2. `updateOwnProfile:1681-1683` **ไม่ตรวจ `$member->course_id === $course->id`** และ route group (`routes/learn/course.php:317`) ไม่มี `->scopeBindings()` → ยิงข้ามคอร์สได้
3. `group_id` validate แค่ `exists:course_groups,id` (`:1694` และของครู `:561`) **ไม่ผูกกับคอร์สนี้** → ตั้งเป็นกลุ่มของคอร์สอื่นได้ (กระทบเช็คชื่อที่ไล่สมาชิกตามกลุ่ม `AttendanceSimulatorController:43`)
4. `setActiveTab:543-548` **ไม่ตรวจ `auth()->id()` ไม่ตรวจคอร์ส ไม่ validate `tab`** → ใครก็เขียน `last_accessed_tab` ของคนอื่นได้
5. ทางเขียน `group_id` ของตัวเองมีอีก 3 ทางนอกจาก `updateOwnProfile`: `storemember:398-410` (สมาชิกเดิม POST `/members` พร้อม `group_id` · ไม่ validate เลย · UI ยิงจริงที่ `[id].vue:183`, `[id]/index.vue:196`) · `POST /groups/{group}/members/join` · `/leave`
   และ `updateOwnProfile → moveMemberToGroup:1446` **ข้ามกติกา `privacy === 'private'`** ที่ `CourseGroupMemberController::store:59-62` บังคับให้รออนุมัติ
6. `show():130-143` ไม่เซ็ต `$member->identity_data` (ต่างจาก `index():103`) → `identity_source = 'unknown'` → ป้าย `sourceBadge` (`MyProgressDetails:157-164`) ไม่เคยแสดง · **มีอีก 7 เมธอดที่คืน `CourseMemberResource` โดยไม่เซ็ต**: `memberProgress():1099` `showV2():1174` `updateStatusV2():1201` `updateProgressV2():1234` `approveRequest():777` `memberSettings():891` `getMembersRequesters():733`
   (ผลกระทบจริงมีแค่ป้าย badge — `effective_*` ยังคืนค่าถูกเพราะ `autoPopulate` เติมค่าลงแถวไปแล้ว)
7. `index():101-104` เรียก `resolve()` ต่อสมาชิก 1 ครั้ง = ~4-5 query/คน (paginate 20 → ~100 query) — **ห้ามเอา `lockedFields()` ไปใส่ลูปนี้เพิ่ม**

## 3. งานที่ต้องทำ (3 shard)

### P2-b1 — แท็บ (UI อย่างเดียว · เล็ก · revert ง่าย)
ไฟล์: `CourseTabBar.vue` · `pages/Learn/Courses/[id]/my-progress.vue` · `CourseProgressWidget.vue` · `lesson/LessonInteractionTabs.vue`
- **ห้ามเปลี่ยนเลข `id`** (เก็บใน `course_members.last_accessed_tab`, tinyInteger)
- id 9: `ภาพรวม` → **`ผลการเรียน`** (ไอคอนเดิม)
- ลำดับนักเรียนใหม่: `[12, 1, 3, 2, 7, 11, 5, 4, 9, 16]`
- ลำดับครูและคนนอก **ไม่แตะ** · เงื่อนไข `show` เดิมทุกตัว
- ข้อความให้ตรงกัน: `my-progress.vue:35` `ภาพรวมการเรียน` → `ผลการเรียน` · `CourseProgressWidget:151,159` และ `LessonInteractionTabs:1061` `ดูภาพรวมการเรียน` → `ดูผลการเรียน`
- อัปเดตตาราง D1 (`student-learning-ux.md` ข้อ 4) และข้อ 5.2 ให้ตรงกับของจริง
- `handleRedirect` (`[id].vue:53-80`) **ไม่แตะ** (D-D) — นักเรียนที่ยังไม่เคยเปิดแท็บไหนยังเข้า `my-progress` เหมือนเดิม และ `scrollActiveTabIntoView()` (`CourseTabBar:105-121`) จะเลื่อนแท็บที่ 9 เข้ามาให้เอง

### P2-b2 — backend: กติกาล็อก + endpoint เบา + ปิดช่องโหว่ (codex)
ไฟล์: `LearnerIdentityService.php` · `CourseMemberController.php` · `routes/learn/course.php` · เทสต์ (ตอนนี้ **ไม่มีเทสต์ของ `update-own-profile` เลยทั้ง repo** → ชุดนี้คือชุดแรก ถือเป็นงานหลัก)

1. **ปิดช่องโหว่ก่อน** (ทำแยก commit ได้ · ไม่ขึ้นกับ D-C)
   - `updateOwnProfile`: เพิ่ม guard `$member->course_id !== $course->id → 404` (เหมือน `show():133-135`) · build payload ด้วย `$request->has()` เหมือน `update():569-586` **ห้ามเขียนทับฟิลด์ที่ไม่ได้ส่งมาให้เป็น `null`**
   - `group_id`: `Rule::exists('course_groups','id')->where('course_id', $course->id)` ทั้งของนักเรียน (`:1694`) และของครู (`:561`)
   - `setActiveTab`: ตรวจ `$member->user_id === auth()->id()` + `$member->course_id === $course->id` + `validate(['tab' => 'required|integer|between:0,20'])`
   - `moveMemberToGroup` ที่เรียกจาก `updateOwnProfile`: เคารพ `privacy === 'private'` → `pending` เหมือน `CourseGroupMemberController::store:59-62`
2. **`LearnerIdentityService::lockedFields(CourseMember $member): array`** — แหล่งความจริงเดียวของกติกาล็อก
   - **รับ `CourseMember` ไม่ใช่ `(User, Course)`** — ดึง course/user จากแถวเอง ไม่งั้นถูก bypass ด้วยการยิง `{course}` อื่น (ข้อ 2.4.2)
   - ไม่ล็อกเลยเมื่อ: วิชาไม่มี `academy_id` · `$member->role == 4` หรือ `$course->isAdmin($member->user)` (roster ก็ข้าม role 4 อยู่แล้ว)
   - `order_number` ล็อก ⟺ มี `classroom_students.student_number` ไม่ว่าง **และ `status = 'active'`** ของปีที่ `is_current` ในสถาบันของวิชานี้ (ใส่ `orderBy` ให้ผลคงที่ — index `cs_student_year_status_idx` รองรับแล้ว ไม่ต้องมี migration)
   - `member_code` ล็อก ⟺ มี `academy_members.member_code` ไม่ว่าง **และสถานะ = 2 (approved)**
   - `member_name` — **ไม่ล็อกในรอบนี้** (เหตุผลในข้อ 6 ข้อ 2)
   - `group_id` ล็อก ⟺ **กลุ่มปัจจุบันของสมาชิก** มี `classroom_synced_at` ไม่เป็น null — ห้ามใช้ "กลุ่มใดก็ตามของวิชา" ไม่งั้นคนที่ยังไม่มีกลุ่มจะเลือกกลุ่มไม่ได้ตลอดกาล (roster เพิ่มให้เฉพาะคนใน roster)
   - **ห้ามล็อกเมื่อค่าปัจจุบันในแถวว่าง** — `autoPopulate` ทำงานแค่ตอนสมัคร/ซิงก์ ถ้านักเรียนสมัครก่อนทะเบียนมีเลขที่ แถวจะว่าง แล้วถูกล็อกไม่ให้กรอก + `canShowScore` (`MyProgressDetails:298-306` อ่าน `order_number` ดิบ) ไม่ยอมแสดงคะแนน = ตันถาวร
   - คืนเหตุผลเป็นข้อความไทยต่อฟิลด์ (เช่น "ข้อมูลจากทะเบียนห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข") · **`reason` ห้ามสะท้อนข้อมูลของนักเรียนคนอื่น**
   - ใช้เฉพาะ endpoint เดี่ยว · **ห้ามเรียกในลูปของ `index()`** (ข้อ 2.4.7)
3. **บังคับใช้ใน `updateOwnProfile`**: ฟิลด์ที่ล็อก → ถ้าส่งค่าที่ต่างจากค่าปัจจุบัน ตอบ **422 พร้อมรายชื่อฟิลด์ที่ล็อก** · ถ้าส่งค่าเท่าเดิมหรือไม่ส่ง → ผ่าน (ค่าเดิมต้องไม่ถูกแตะ) · `group_id` ที่ล็อก ห้ามเรียก `moveMemberToGroup`/`removeMemberFromGroup`
   - endpoint ของครู (`update`, `updateOrderNumber`, `updateMemberCode`) **ไม่ล็อก** — ครูคือทางออกเดียวในการแก้
   - **ยังเปิดอยู่หลังรอบนี้ (ประกาศไว้ให้รู้):** `storemember:398-410` · `/groups/{group}/members/join` · `/leave` ยังเขียน `group_id` ของตัวเองได้โดยไม่ผ่านกติกาล็อก → ถ้าจะปิดครบต้องยก guard ขึ้นชั้น service แล้วเรียกจากทั้ง 4 ทาง (งานแยก)
4. **`GET /api/courses/{course}/members/{member}/own-profile`** (เจ้าของแถวเท่านั้น + guard คอร์ส · ครูใช้ของเดิม)
   คืน: ค่าปัจจุบัน 4 ฟิลด์ · `effective_*` · `identity_source` · `locked` (ฟิลด์ → `{locked, reason}`) · รายชื่อกลุ่ม (`id`, `name`) เท่าที่ select ต้องใช้
   - **ห้ามคืน `CourseMemberResource`** — มันฝัง `UserResource` ที่รั่ว email/เบอร์/wallet (memory `UserResource leaks PII`) และลากเกรด/eligibility มาด้วย → ประกอบ array เอง
   - **ห้ามใช้ `/progress` endpoint มาเรนเดอร์การ์ด** (ข้อ 2.2)
5. แก้บั๊กข้อ 2.4.6: เซ็ต `identity_data` ใน `show()` **และอีก 7 เมธอด** (ไม่งั้นป้ายยังผิดในหน้าครู `/{member}/admin/progress`) — ความสำคัญต่ำ ทำพ่วงได้
6. **เทสต์ (`php artisan test -c phpunit.mysql.xml` — sqlite โกหกได้ · `php artisan test:db:rebuild --force` ก่อน)**
   - ส่งเฉพาะ `group_id` → อีก 3 ฟิลด์ **ต้องไม่กลายเป็น `null`** ← เทสต์สำคัญที่สุด
   - นักเรียนโรงเรียนที่มี `student_number` → แก้ `order_number` ไม่ได้ (422) ค่าใน DB ไม่เปลี่ยน
   - นักเรียนที่แถวมี `order_number` ว่าง → **ต้องกรอกได้** แม้ทะเบียนจะมีค่า
   - วิชาที่ไม่มี academy → แก้ได้ครบ · `role = 4` → ไม่ล็อก
   - ยิงด้วย `{course}` ที่ไม่ใช่คอร์สของ `{member}` → 404 · ของสมาชิกคนอื่น → 403
   - `group_id` ของคอร์สอื่น → 422 · `group_id` ที่ล็อก → ไม่มีการย้ายกลุ่มเกิดขึ้น
   - `setActiveTab` ของคนอื่น → 403
   - ปีที่ไม่มี `is_current` → นิยามพฤติกรรมให้ชัดแล้วล็อกด้วยเทสต์ (ดูข้อ 6 ข้อ 3)

### P2-b3 — UI: การ์ด "ข้อมูลของฉันในรายวิชา" บนสุดของแท็บ "ข้อมูล" (agy · รอ P2-b2)
ไฟล์: `components/learn/course/members/MyCourseProfileCard.vue` (ใหม่) · `pages/Learn/Courses/[id]/index.vue` · `MyProgressDetails.vue` · `MyLearningOverview.vue`
1. แยกการ์ดเป็น component ใหม่ (`<script setup lang="ts">` · ยิง `own-profile` ผ่าน `useApi`)
   - ฟิลด์ที่ล็อก: **ค่าอ่านอย่างเดียว + ป้ายเหตุผลจาก backend** · ห้ามแค่ `disabled` ที่ input แล้วยังส่งค่าไป
   - ส่งเฉพาะฟิลด์ที่แก้ได้ และ **ต้องแน่ใจว่า backend ข้อ 3/P2-b2.1 ลงแล้ว** ไม่งั้นฟิลด์ที่ไม่ส่งจะกลายเป็น null
   - error shape: `useApi` → `err.data` / `err.status` (ไม่ใช่ `err.response.data` — ของเดิมที่ `MyProgressDetails:236` อ่านผิดมาตลอด) · 422 ต้องแสดงรายชื่อฟิลด์ที่ล็อกจริง
2. ติดตั้งบนสุดของ body แท็บ "ข้อมูล" (`index.vue`) · แสดงเมื่อ `courseMemberOfAuth` มีค่าเท่านั้น · `id="my-course-profile"` + `scroll-mt-20`
3. เอาการ์ดเดิมออกจาก `MyProgressDetails.vue:507-566` + `form`/`saveProfile` ที่ไม่ได้ใช้แล้ว
   - **แทนที่ด้วยบล็อกอ่านอย่างเดียว** (เลขที่ · รหัส · ชื่อ · กลุ่ม) เพราะครูใช้หน้านี้ดูของนักเรียน (`ProgressList.vue:1091`) — ถ้าเอาออกเฉย ๆ ครูจะไม่เห็นข้อมูลพวกนี้อีก
   - กล่องเตือน "ยังไม่มีเลขที่" (`:569-576`) → ลิงก์ไป `/Learn/Courses/{id}#my-course-profile`
   - ชื่อ accordion → `รายละเอียดคะแนนรายข้อ`
4. **เกณฑ์มือถือ:** วัดที่ 375×812 — การ์ดต้องอยู่สูงกว่า ~900px จากบนสุด ถ้าเกิน ให้ส่ง `compact` ให้ `CourseHero` ของแท็บนี้เมื่อผู้ดูเป็นนักเรียนที่ใช้งานแล้ว (`CoursePageShell.vue:159` ตอนนี้ตั้งใจไม่ compact เฉพาะแท็บข้อมูล ตาม P1-c ข้อ 3) — ตรวจแล้วทำได้: compact ซ่อน hero เต็มเฉพาะ `<md` และปุ่ม "ออกจากรายวิชา" ถูกซ่อนบนมือถืออยู่แล้ว (`CourseHero.vue:181-213`)

## 4. ลำดับและการตรวจ
1. **P2-b2.1 (ปิดช่องโหว่) ต้องลงก่อน** — P2-b3 จะทำข้อมูลหายถ้ายังไม่ลง
2. P2-b1 (แท็บ) → ตรวจที่ 375px: นักเรียนเห็น ข้อมูล/บทเรียน/ข้อสอบ ในจอแรก · เปิด `/my-progress` แล้วแถบเลื่อนไปที่ "ผลการเรียน" เอง · `last_accessed_tab` เดิมยังพาไปหน้าเดิม
3. P2-b2 ที่เหลือ → `./vendor/bin/pint` + เทสต์บน MySQL จริง + ยิง endpoint ด้วยบัญชี user 2
4. P2-b3 (UI) → เปิดหน้าจริงที่ 375px ด้วย user 2 ทั้งในวิชาของโรงเรียน (ต้องเห็นฟิลด์ล็อก) และวิชาที่ไม่มี academy (ต้องแก้ได้ครบ)
- **deploy: backend ก่อน ui เสมอ** ไม่งั้นการ์ดใหม่ยิง `own-profile` ได้ 404
- ทุก shard: `git diff --stat` (อ่านเลข deletion) + `git diff` เต็ม ก่อนเชื่อรายงานของผู้ช่วย

## 5. ความเสี่ยง
- **คะแนนหาย** — มี 2 ทาง: (ก) `updateOwnProfile` เขียนทับเป็น `null` (ข้อ 2.4.1) (ข) ล็อกฟิลด์ที่ค่ายังว่าง · ทั้งสองทางทำให้ `canShowScore` เป็น false ทันที · ป้องกันด้วย P2-b2.1 + กติกา "ห้ามล็อกเมื่อค่าว่าง" + เทสต์
- **เลขที่ซ้ำ** — ไม่มีใครกันทั้งระบบ และ **นำเข้าคะแนนภายนอกจับคู่ด้วยเลขที่** (`app/Services/Import/ExternalScoreImportService.php:43,49,159,188`) → เลขซ้ำทำให้คะแนนเข้าผิดคน · การล็อกช่วยลดในวิชาโรงเรียน แต่ฝั่งครูยังแก้ซ้ำได้อิสระ (`ProgressList.vue:890-911`, `groups/[groupId]/index.vue:286`) — ไม่อยู่ในขอบเขตรอบนี้
- **ปีที่ไม่มี `is_current`** → `lockedFields` คืน "ไม่ล็อก" ทั้งโรงเรียน แต่ roster ยังทับ `order_number` ทุกรอบซิงก์ → นักเรียนยังเจอ "แก้แล้วถูกทับเงียบ ๆ" · D-C ไม่ได้แก้ปัญหานี้
- **ผู้ใช้เดิมสับสน** — นักเรียนที่ปักใจว่าแท็บแรก = ผลการเรียน จะเจอแท็บข้อมูลแทน (บรรเทาด้วย D-D: หน้าที่เปิดขึ้นมายังเป็นผลการเรียนเหมือนเดิม)
- **แท็บ "ข้อมูล" ยังต้องกดเอง (ผลของ D-D)** — เพราะ `handleRedirect` เด้งไป `last_accessed_tab` ทุกครั้ง นักเรียนจะเห็นการ์ดข้อมูลส่วนตัวก็ต่อเมื่อกดแท็บแรกเอง · ชดเชยด้วย: แท็บ "ข้อมูล" อยู่ซ้ายสุดเห็นตลอดที่ 375px + ลิงก์จากกล่องเตือน "ยังไม่มีเลขที่" ไป `#my-course-profile` (P2-b3 ข้อ 3)

## 6. รอเจ้าของเคาะ
1. **`member_name`** — แผนรอบแรกจะล็อกด้วย แต่ค่าที่ถูกล็อกคือ `users.name` (ชื่อบัญชี) ไม่ใช่ชื่อตามทะเบียน เพราะ service ไม่เคยอ่าน `students.first_name_th` → นักเรียนที่ชื่อในระบบผิดจะถูกล็อกกับชื่อผิดถาวร · **รอบนี้จึงไม่ล็อก** · ถ้าจะล็อกจริงต้องขยาย chain ให้อ่าน `students` ก่อน (งานแยก กระทบเช็คชื่อ/บัตรนักเรียน/สรุปคะแนน)
2. **กติกาปีการศึกษา** — `resolve()` บังคับ `is_current` แต่ roster ไม่กรองปีเลย ต้องเคาะว่ายึดแบบไหนให้ตรงกันทั้งสองที่
3. **`academy_members` ที่ยังไม่อนุมัติ** — ถ้ามี `member_code` ค้างอยู่ จะถูกล็อก `member_code` แต่ไม่ถูกล็อก `order_number` (ครึ่ง ๆ กลาง ๆ) · แผนนี้กรอง `status = 2` ไว้แล้ว ยืนยันว่าถูกต้องหรือไม่
