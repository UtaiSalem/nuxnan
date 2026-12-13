# สเปค P2-b2 — กติกาล็อกฟิลด์จากทะเบียน + endpoint `own-profile` (หัวใจของ D-C)

> แผนแม่: `.agents/plans/course-own-profile-tab.md` ข้อ 3 / P2-b2 ข้อ 2-6
> ฐานโค้ด: สาขา `feat/course-tab-own-profile` @ `93f83b42` (ต่อจาก P2-b2.1 ที่ปิดช่องโหว่ไปแล้ว — **อ่าน `updateOwnProfile` ตัวปัจจุบันก่อน ห้ามเขียนทับงานนั้น**)
> **ไม่อยู่ใน shard นี้:** ไฟล์ใด ๆ ใน `ui/` · การขยาย fallback chain ให้อ่าน `students.first_name_th` (งานแยก)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (**งานนี้ไม่มี migration** index ที่ต้องใช้มีครบแล้ว) · แตะ `.env` · แตะ `ui/`
- ห้ามแตะ endpoint ของครู: `update`, `updateOrderNumber`, `updateMemberCode`, `storemember`, `CourseGroupMemberController`
- ห้ามแตะ `moveMemberToGroup` / `removeMemberFromGroup`
- รัน `./vendor/bin/pint` เฉพาะไฟล์ที่คุณแก้ (`./vendor/bin/pint app/Services/LearnerIdentityService.php app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php tests/Feature/CourseMemberIdentityLockTest.php`) — **ห้ามรัน pint ทั้งโปรเจค** มี 6 ไฟล์ที่ค้างหนี้สไตล์อยู่ก่อนแล้วและไม่ใช่ของงานนี้

## บริบทที่วิเคราะห์จบแล้ว (ห้ามออกแบบใหม่)

เจ้าของเคาะว่า **ค่าที่ทะเบียนโรงเรียนเป็นเจ้าของ นักเรียนต้องแก้เองไม่ได้** (D-C) โดยครูเป็นทางออกเดียว

### ทำไมห้ามใช้ `identity_source` ตัดสิน
`app/Services/LearnerIdentityService.php::resolve()` คืน `source` ได้ 4 ค่า (`user` / `academy` / `classroom` / `course_override`) แต่ `autoPopulate()` **คัดลอกค่าทะเบียนลงแถว `course_members` ตั้งแต่ตอนสร้างสมาชิก** (`CourseMemberController` ~บรรทัด 472 และ `app/Services/Course/CourseClassroomRosterService.php:470`)
พอแถวมีค่าแล้ว `resolve()` จะตีเป็น `course_override` เสมอ → **`identity_source` บอกไม่ได้ว่าค่ามาจากไหนจริง ๆ**
กติกาล็อกจึงต้องถามว่า **"ทะเบียนมีค่าให้หรือไม่"** โดยค้นจากตารางทะเบียนตรง ๆ

### ตารางที่เกี่ยวข้อง (ตรวจ schema จริงแล้ว)
- `students`: `id, academy_id, user_id, student_id, title_prefix_th, first_name_th, last_name_th, ...`
- `classroom_students`: `id, academy_id, academic_year_id, classroom_id, student_id, student_number, status, ...`
  - `status` เป็น varchar — มีค่า `active` และค่าจาก rollover เช่น `promoted/repeating/superseded`
  - UNIQUE เป็น `(classroom_id, student_id)` → **มีได้หลายแถวต่อ student ในปีเดียวกัน** (ย้ายห้องกลางปี) ต้อง `orderBy` ให้ผลคงที่
- `academic_years`: `id, academy_id, name, start_date, end_date, is_current, ...`
- `academy_members`: `id, academy_id, user_id, student_id, education_level, member_code, status, ...` — **`status = 2` คือ approved**
- `course_groups`: มี `classroom_synced_at` (ไม่เป็น null = กลุ่มนี้ถูกซิงก์มาจากห้องเรียน) และ `privacy`

### ความไม่ตรงกันที่ต้องแก้ไปด้วย
`resolve()` บรรทัด 60-82 หา `classroom_students` โดย **ไม่กรอง `status`** และ **ไม่ `orderBy`** ต่างจาก `CourseClassroomRosterService::roster()` ที่กรอง `status = 'active'` → ต้องทำให้ `resolve()` กรอง `status = 'active'` และ `orderBy('id')` ด้วย เพื่อให้แหล่งความจริงชุดเดียวกัน

## ไฟล์ที่แก้ได้ (path เต็ม)
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Services\LearnerIdentityService.php`
2. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\members\CourseMemberController.php`
3. `C:\wamp64\www\nuxnan\api\nuxnanravel\routes\learn\course.php`
4. `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\CourseMemberIdentityLockTest.php` (สร้างใหม่)

---

## งานที่ 1 — `LearnerIdentityService::lockedFields(CourseMember $member): array`

**ลายเซ็นต้องรับ `CourseMember` เท่านั้น** ห้ามรับ `(User, Course)` — ถ้ารับคอร์สจากภายนอก จะถูกปลดล็อกด้วยการยิงข้ามคอร์ส (ช่องนี้เพิ่งปิดไปใน P2-b2.1 ด้วย guard 404 อย่าเปิดกลับทางอ้อม)

ภายในเมธอดให้ดึงเอง: `$course = $member->course` · `$user = $member->user`

### ไม่ล็อกอะไรเลย (คืนทุกฟิลด์เป็น `locked => false`) เมื่อ
- `$course->academy_id` ว่าง (วิชาส่วนตัว ไม่ใช่ของโรงเรียน) **หรือ**
- `(int) $member->role === 4` (ผู้ดูแล/ครูในวิชา — `CourseClassroomRosterService:456-458` ก็ข้าม role 4 อยู่แล้ว) **หรือ**
- `$course->isAdmin($user)` คืน true

### กติกาต่อฟิลด์ (ทุกข้อต้องเป็นจริงพร้อมกันถึงจะล็อก)

| ฟิลด์ | ล็อกเมื่อ |
|---|---|
| `order_number` | ค่าปัจจุบัน `$member->order_number` **ไม่ว่าง** และมีแถว `classroom_students` ที่ `student_id` = id ของ `students` row (ของ `$user` ใน academy นี้) · `academic_year_id` = ปีที่ `is_current` ของ academy นี้ · `status = 'active'` · `student_number` ไม่ว่าง |
| `member_code` | ค่าปัจจุบัน `$member->member_code` **ไม่ว่าง** และมีแถว `academy_members` ของ `(academy_id, user_id)` ที่ `status = 2` และ `member_code` ไม่ว่าง |
| `member_name` | **ไม่ล็อกเด็ดขาดในรอบนี้** — คืน `false` เสมอ (เหตุผล: fallback chain ยังไม่อ่าน `students.first_name_th` ค่าที่จะล็อกคือ `users.name` ซึ่งไม่ใช่ชื่อตามทะเบียน ดูแผนข้อ 6) |
| `group_id` | `$member->group_id` **ไม่ว่าง** และกลุ่ม**ปัจจุบัน**ของสมาชิกนั้นมี `classroom_synced_at` ไม่เป็น null |

**กติกา "ค่าปัจจุบันต้องไม่ว่าง" สำคัญมาก** — `autoPopulate()` ทำงานแค่ตอนสมัคร/ตอนซิงก์ ถ้านักเรียนสมัครก่อนทะเบียนมีเลขที่ แถวจะว่าง ถ้าล็อกตอนนั้นนักเรียนจะกรอกเองไม่ได้ และหน้าเว็บจะไม่ยอมแสดงคะแนนให้ (ตันถาวร)

**ห้ามล็อก `group_id` ด้วยเงื่อนไข "มีกลุ่มใดก็ตามของวิชาที่ซิงก์แล้ว"** — นักเรียนที่สมัครเองและยังไม่มีกลุ่ม จะเลือกกลุ่มไม่ได้ตลอดกาล เพราะการซิงก์เพิ่มกลุ่มให้เฉพาะคนที่อยู่ใน roster

### รูปแบบที่คืน
```php
[
    'member_name'  => ['locked' => false, 'reason' => null],
    'member_code'  => ['locked' => true,  'reason' => 'รหัสประจำตัวมาจากทะเบียนสถาบัน · แจ้งครูผู้สอนเพื่อแก้ไข'],
    'order_number' => ['locked' => true,  'reason' => 'เลขที่มาจากทะเบียนห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข'],
    'group_id'     => ['locked' => true,  'reason' => 'กลุ่มเรียนกำหนดจากห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข'],
]
```
- คีย์ต้องครบ 4 ตัวเสมอ · `reason` เป็น `null` เมื่อไม่ล็อก
- **`reason` ห้ามมีข้อมูลของนักเรียนคนอื่น ชื่อห้อง หรือเลขที่ของใคร** — เป็นข้อความคงที่เท่านั้น
- เมธอดนี้ยิง query ได้หลายครั้ง **ห้ามเรียกจากลูป** โดยเฉพาะใน `index()` ที่ paginate ทีละ 20 คน

## งานที่ 2 — `resolve()` ให้ตรงกับ roster
ในบล็อกที่หา `ClassroomStudent` (ราวบรรทัด 71-74) เพิ่ม `->where('status', 'active')` และ `->orderBy('id')` ก่อน `->first()`
**ห้ามแตะลอจิกอื่นใน `resolve()`** — `effective_*` ของทั้งระบบพึ่งมันอยู่

## งานที่ 3 — บังคับใช้ใน `updateOwnProfile`
หลัง `$request->validate([...])` และหลังด่านกลุ่มปิดที่มีอยู่แล้ว เพิ่ม:
- เรียก `lockedFields($member)` หนึ่งครั้ง
- สำหรับทุกฟิลด์ที่ `locked === true` **และ** request ส่งคีย์นั้นมา **และ** ค่าที่ส่งต่างจากค่าปัจจุบันในแถว (เทียบแบบหลวม `!=` พอ เพราะ `order_number` มาเป็น string ได้) → เก็บชื่อฟิลด์ไว้
- ถ้ามีอย่างน้อยหนึ่งฟิลด์ → ตอบ **422**
  ```php
  return response()->json([
      'success' => false,
      'message' => 'ข้อมูลบางรายการมาจากทะเบียนของโรงเรียน แก้ไขเองไม่ได้',
      'locked_fields' => $lockedNames,   // array ของชื่อฟิลด์
      'locked' => $locked,               // map เต็มพร้อม reason ให้หน้าเว็บแสดงได้ทันที
  ], 422);
  ```
- ถ้าส่งค่า **เท่าเดิม** หรือไม่ส่งคีย์นั้นเลย → ผ่านตามปกติ (หน้าเว็บอาจส่งค่าทั้งฟอร์มกลับมา ห้ามทำให้พัง)
- ด่านนี้ต้องอยู่ **ก่อน** การย้ายกลุ่มและก่อน `$member->update($data)` — ห้ามให้ `group_id` ที่ล็อกไปถึง `moveMemberToGroup`

## งานที่ 4 — `GET /api/courses/{course}/members/{member}/own-profile`
เพิ่ม route ในกลุ่ม `Route::middleware(['auth:api', 'verified'])->prefix('/courses/{course}/members')` ที่ `routes/learn/course.php` (วางถัดจากบรรทัด `update-own-profile`)
```php
Route::get('/{member}/own-profile', [CourseMemberController::class, 'ownProfile'])->name('course.member.own-profile');
```

เมธอด `ownProfile(Course $course, CourseMember $member)`:
1. guard `$member->course_id !== $course->id` → 404 (ข้อความเดียวกับที่ `updateOwnProfile` ใช้)
2. guard `$member->user_id !== auth()->id()` → 403 (ครูใช้ endpoint เดิมของตัวเอง ไม่ต้องรองรับที่นี่)
3. คืน array ที่ **ประกอบเอง** รูปนี้เป๊ะ ๆ:
```php
[
    'success' => true,
    'data' => [
        'member_id' => $member->id,
        'values' => [
            'member_name' => $member->member_name,
            'member_code' => $member->member_code,
            'order_number' => $member->order_number,
            'group_id' => $member->group_id,
        ],
        'effective' => [
            'member_name' => ...,   // จาก resolve()
            'member_code' => ...,
            'order_number' => ...,
        ],
        'identity_source' => ...,   // จาก resolve()['source']
        'locked' => $this->identityService->lockedFields($member),
        'groups' => [ ['id' => .., 'name' => ..], ... ],  // กลุ่มของคอร์สนี้ เรียงตาม sort_order แล้ว name
    ],
]
```
🔴 **ห้ามคืน `CourseMemberResource` หรือ `UserResource` ที่ endpoint นี้** — `UserResource` ส่ง email / เบอร์โทร / wallet ออกไปด้วย และ `CourseMemberResource` ลากเกรดกับ eligibility มาทั้งก้อน หน้าเว็บต้องการแค่ 4 ฟิลด์กับสถานะล็อก
- `groups` ส่งแค่ `id` กับ `name` เท่านั้น ห้ามส่งฟิลด์อื่นของกลุ่ม

## งานที่ 5 — เซ็ต `identity_data` ที่ยังขาด (บั๊กป้ายแสดงแหล่งข้อมูล)
`CourseMemberResource:58-61` อ่าน `$this->identity_data` แต่มีแค่ `index()` (บรรทัด 104) ที่เซ็ตให้
ตรวจแล้วมี **8 จุดที่คืน `CourseMemberResource` โดยไม่เซ็ต** → `identity_source` กลายเป็น `'unknown'` และป้ายแหล่งข้อมูลไม่เคยแสดง
จุดเหล่านั้น (ยืนยันด้วย `grep -n "new CourseMemberResource(\|CourseMemberResource::collection(" <controller>` ก่อนลงมือ เพราะเลขบรรทัดขยับหลัง P2-b2.1):
`377`, `748` (collection), `792`, `906`, `1114`, `1189`, `1216`, `1249`

ให้เพิ่ม private helper ในคอนโทรลเลอร์ แล้วเรียกก่อนสร้าง resource ทุกจุด:
```php
private function attachIdentity(CourseMember $member): CourseMember
{
    $member->identity_data = $this->identityService->resolve($member->user, $member->course);

    return $member;
}
```
- จุดที่เป็น collection (`748`) ให้วนเซ็ตทีละแถวแบบเดียวกับ `index()` — รายการนี้เป็นคำขอเข้าร่วมที่ค้างอยู่ จำนวนน้อย
- **ห้ามเพิ่มการเรียก `resolve()` หรือ `lockedFields()` ลงในลูปของ `index()`** (ตอนนี้ `index()` เรียก `resolve()` อยู่แล้ว ~4-5 query ต่อคน ต่อหน้า 20 คน อย่าทำให้แย่ลง)

---

## งานที่ 6 — เทสต์ `tests/Feature/CourseMemberIdentityLockTest.php`
`namespace Tests\Feature;` · `use RefreshDatabase;` · สไตล์เดียวกับ `tests/Feature/CourseMemberOwnProfileTest.php` ที่เพิ่งเพิ่มไป (อ่านไฟล์นั้นก่อนเพื่อเอารูปแบบ `setUp`/`url()` helper มาใช้ซ้ำ)
**ไม่ต้อง**มี `beforeRefreshingDatabase()` เพราะไม่มี migration ใหม่

เคสที่ต้องมีครบ:
1. `test_order_number_is_locked_when_classroom_has_active_number` — สร้าง academy + `academic_years.is_current = true` + `students` + `classroom_students(status='active', student_number=7)` + `course_members.order_number = 7` → PATCH `order_number = 99` ได้ **422** และ `locked_fields` มี `order_number` และค่าใน DB ยังเป็น 7
2. `test_locked_field_accepts_unchanged_value` — เงื่อนไขเดียวกับข้อ 1 → PATCH `order_number = 7` (ค่าเดิม) พร้อม `member_name` ใหม่ → **200** และ `member_name` เปลี่ยนจริง
3. `test_order_number_is_not_locked_when_member_value_is_empty` — ทะเบียนมี `student_number` แต่ `course_members.order_number` เป็น null → PATCH `order_number = 12` ได้ **200** และ DB เป็น 12
4. `test_order_number_is_not_locked_when_classroom_row_is_not_active` — `classroom_students.status = 'superseded'` → PATCH แก้ได้ **200**
5. `test_nothing_is_locked_without_academy` — คอร์สที่ `academy_id` เป็น null → แก้ได้ครบทุกฟิลด์ **200**
6. `test_member_code_is_locked_from_approved_academy_member` — `academy_members(status=2, member_code='A01')` + `course_members.member_code = 'A01'` → แก้ **422**
7. `test_member_code_is_not_locked_when_academy_member_not_approved` — `academy_members.status = 0` → แก้ได้ **200**
8. `test_member_name_is_never_locked` — มีทั้ง `students` และทะเบียนครบ → PATCH `member_name` ใหม่ ได้ **200** และค่าเปลี่ยนจริง
9. `test_group_is_locked_when_current_group_is_classroom_synced` — กลุ่มปัจจุบันมี `classroom_synced_at` → PATCH `group_id` เป็นกลุ่มอื่น ได้ **422** และ `course_members.group_id` ไม่เปลี่ยน
10. `test_group_is_not_locked_when_member_has_no_group` — `group_id` เป็น null แม้วิชามีกลุ่มที่ซิงก์แล้ว → เลือกกลุ่มที่ยังไม่ซิงก์ได้ **200**
11. `test_role_4_member_is_never_locked` — `course_members.role = 4` พร้อมทะเบียนครบ → แก้ได้ **200**
12. `test_own_profile_endpoint_returns_values_locks_and_groups` — GET `own-profile` → 200 และ JSON มีคีย์ `data.values`, `data.effective`, `data.identity_source`, `data.locked` (ครบ 4 ฟิลด์ แต่ละตัวมี `locked` กับ `reason`), `data.groups`
13. `test_own_profile_endpoint_does_not_leak_pii` — GET `own-profile` แล้ว **assert ว่า response ไม่มีคำว่า `email`, `phone`, `wallet`** (`assertJsonMissingPath` หรือ assert บน `getContent()` ตรง ๆ)
14. `test_own_profile_endpoint_rejects_other_member_and_other_course` — คนอื่น → 403 · ยิงผ่านคอร์สอื่น → 404

## เกณฑ์ผ่าน (รันจริงแล้วแปะผลดิบ ห้ามสรุปเอง)
```bash
cd /c/wamp64/www/nuxnan/api/nuxnanravel

./vendor/bin/pint --test app/Services/LearnerIdentityService.php app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php tests/Feature/CourseMemberIdentityLockTest.php

php artisan test:db:rebuild --force
php artisan test -c phpunit.mysql.xml --filter CourseMemberIdentityLockTest
php artisan test -c phpunit.mysql.xml --filter CourseMemberOwnProfileTest
php artisan test -c phpunit.mysql.xml --filter CourseGroupClassroomImportTest
php artisan test -c phpunit.mysql.xml --filter ClassroomStudent
```
- เทสต์ใหม่ต้องผ่านครบทุกเคส · `CourseMemberOwnProfileTest` (9 เคสของ P2-b2.1) **ต้องยังเขียวทั้งหมด**
- งานที่ 2 แตะ `resolve()` ซึ่งทั้งระบบใช้ → `CourseGroupClassroomImportTest` และเทสต์ที่ชื่อมี `ClassroomStudent` ต้องไม่แดงเพิ่ม
- `git status --short` ต้องมีแค่ 4 ไฟล์ตามรายการ · `git diff --stat` deletion ใน `LearnerIdentityService.php` ควรไม่เกิน 5 บรรทัด (งานเพิ่มเมธอด ไม่ใช่เขียนใหม่)

## รายงานกลับ
`git status --short` · `git diff --stat` · `git diff` เต็มของ `LearnerIdentityService.php` และของ `routes/learn/course.php` · ผลดิบของ pint และของเทสต์ทุกคำสั่งข้างบน
