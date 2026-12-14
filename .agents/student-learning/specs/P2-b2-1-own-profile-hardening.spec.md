# สเปค P2-b2.1 — ปิดช่องโหว่ `update-own-profile` / `set-active-tab` (ก่อนทำกติกาล็อก)

> แผนแม่: `.agents/plans/course-own-profile-tab.md` ข้อ 3 / P2-b2 ข้อ 1
> ฐานโค้ด: `main` @ `15ad9ebe`
> **ทำไมต้องทำก่อน:** รอบถัดไป (P2-b3) จะย้ายฟอร์มข้อมูลส่วนตัวขึ้นแท็บแรกของนักเรียน ถ้ายังไม่ปิด 4 ช่องนี้ก่อน การกดบันทึกจะลบข้อมูลของนักเรียนทิ้ง
> **ไม่อยู่ใน shard นี้:** กติกาล็อกฟิลด์ (`lockedFields`) · endpoint `own-profile` ใหม่ · ไฟล์ใด ๆ ใน `ui/`

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (งานนี้ **ไม่มี migration**) · แตะ `.env` · แตะ `ui/`
- ห้ามแตะ endpoint ของครู `updateOrderNumber`, `updateMemberCode`, `storemember`, `CourseGroupMemberController`
- รัน `./vendor/bin/pint` ก่อนรายงาน

## บริบทที่วิเคราะห์จบแล้ว (ไม่ต้องสืบเอง)
`app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php` มี 2 เมธอดที่นักเรียนเรียกเองได้ และทั้งคู่หละหลวม

### ช่องที่ 1 — `updateOwnProfile` เขียนทับฟิลด์เป็น `null` (ร้ายแรงที่สุด)
บรรทัด 1706-1710 ปัจจุบัน:
```php
$member->update([
    'member_name' => $request->member_name,
    'order_number' => $request->filled('order_number') ? (int) $request->order_number : null,
    'member_code' => $request->member_code,
]);
```
ไม่ดูเลยว่าคีย์ถูกส่งมาหรือไม่ → ส่งมาแค่ `group_id` ก็ล้าง 3 ฟิลด์ที่เหลือเป็น `null`
ผลลัพธ์จริง: `order_number` หาย → `canShowScore` ฝั่งหน้าเว็บเป็น false → นักเรียนมองไม่เห็นคะแนนตัวเอง

เมธอดของครู `update()` บรรทัด 569-586 ทำถูกอยู่แล้ว **ใช้เป็นต้นแบบ**:
```php
$data = [];

if ($request->has('member_name')) {
    $data['member_name'] = $request->member_name;
}
if ($request->has('order_number')) {
    $data['order_number'] = $request->filled('order_number') ? (int) $request->order_number : null;
}
if ($request->has('member_code')) {
    $data['member_code'] = $request->member_code;
}
```

### ช่องที่ 2 — `updateOwnProfile` ไม่ตรวจว่า member อยู่ในคอร์สที่ยิงมา
บรรทัด 1681-1683 ตรวจแค่:
```php
if ($member->user_id !== auth()->id()) {
    return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
}
```
route group `routes/learn/course.php:317` **ไม่มี `->scopeBindings()`** → `PATCH /api/courses/{คอร์สอะไรก็ได้}/members/{member ของตัวเองในคอร์สอื่น}/update-own-profile` ผ่านฉลุย
เมธอด `show()` บรรทัด 133-135 ตรวจถูกอยู่แล้ว **ใช้เป็นต้นแบบ**:
```php
if ($member->course_id !== $course->id) {
    return response()->json(['success' => false, 'message' => 'ไม่พบข้อมูลสมาชิก'], 404);
}
```
(ข้อนี้สำคัญเพราะรอบหน้ากติกาล็อกจะอ่านค่าจากสถาบันของ `$course` — ถ้ายิงข้ามคอร์สได้ กติกาล็อกจะถูกปลดทั้งหมด)

### ช่องที่ 3 — `group_id` ไม่ผูกกับคอร์ส (IDOR ข้ามคอร์ส)
`updateOwnProfile:1694` และ `update():561` ใช้แค่:
```php
'group_id' => 'nullable|exists:course_groups,id',
```
→ ตั้งเป็นกลุ่มของ **คอร์สอื่น** ได้ แล้ว `moveMemberToGroup:1446` เขียนลง `course_members.group_id` + `course_group_members` ตรง ๆ
กระทบหน้าเช็คชื่อที่ไล่สมาชิกตามกลุ่ม (`app/Http/Controllers/.../AttendanceSimulatorController.php:43`)

### ช่องที่ 4 — `setActiveTab` ไม่มีการตรวจอะไรเลย
บรรทัด 543-548 ปัจจุบัน:
```php
public function setActiveTab(Course $course, CourseMember $member, Request $request)
{
    $member->update([
        'last_accessed_tab' => $request->tab,
    ]);
}
```
ไม่ตรวจเจ้าของ ไม่ตรวจคอร์ส ไม่ validate ไม่คืน response → ผู้ใช้ที่ล็อกอินคนใดก็ได้เขียน `last_accessed_tab` ของสมาชิกคนอื่น (คอลัมน์เป็น tinyInteger) ทำให้คนอื่นถูกเด้งไปแท็บแปลก ๆ หรือค่าล้น

### ช่องที่ 5 — นักเรียนเข้ากลุ่มปิดได้โดยไม่ต้องรออนุมัติ
`updateOwnProfile → moveMemberToGroup:1446` เขียน `group_id` ทันที ข้ามกติกาที่ `app/Http/Controllers/Api/Learn/Course/groups/CourseGroupMemberController.php:55-63` บังคับไว้:
```php
if ($group->privacy === 'private') {
    $requestStatus = 'pending';
    $status = 0;
}
```
**ห้ามไปแก้ `moveMemberToGroup` เอง** (ครูใช้ร่วมกัน และครูต้องจัดคนเข้ากลุ่มปิดได้) — ให้กั้นที่ `updateOwnProfile` ก่อนเรียกแทน

## สิ่งที่ต้องทำ

ไฟล์ที่แก้ได้ (path เต็ม):
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\members\CourseMemberController.php`
2. `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\CourseMemberOwnProfileTest.php` (สร้างใหม่)

### งานที่ 1 — `updateOwnProfile`
ตามลำดับนี้:
1. เพิ่ม guard คอร์ส **ก่อน** guard เจ้าของ: `$member->course_id !== $course->id` → 404 `['success' => false, 'message' => 'ไม่พบข้อมูลสมาชิก']`
2. guard เจ้าของเดิมคงไว้ (403)
3. validate: เปลี่ยน `group_id` เป็น
   ```php
   'group_id' => ['nullable', Rule::exists('course_groups', 'id')->where('course_id', $course->id)],
   ```
   (import `Illuminate\Validation\Rule`) · ฟิลด์อื่นคงกติกาเดิม
4. ถ้าส่ง `group_id` มาและต่างจากของเดิม และกลุ่มปลายทาง `privacy === 'private'` → ตอบ **422**
   `['success' => false, 'message' => 'กลุ่มนี้เป็นกลุ่มปิด ต้องส่งคำขอเข้าร่วมจากหน้ากลุ่ม']`
   (ไม่ต้องสร้าง pending ให้ — แค่ปฏิเสธ)
5. การย้ายกลุ่มคงตรรกะเดิม (`moveMemberToGroup` / `removeMemberFromGroup`) แต่ต้องอยู่หลังข้อ 4
6. **เปลี่ยน `$member->update([...])` เป็น build `$data` ด้วย `$request->has()`** แบบเดียวกับ `update():569-586` เป๊ะ ๆ
   - ถ้า `$data` ว่างและไม่มีการย้ายกลุ่ม ก็ยังตอบ 200 ได้ (ไม่ต้อง error)
7. response คงรูปเดิม (`success`, `message`, `data`)

### งานที่ 2 — `update()` ของครู
แก้บรรทัด 561 ให้ `group_id` ผูกกับคอร์สเดียวกัน (Rule::exists เหมือนข้างบน) — **ห้ามแตะอย่างอื่นในเมธอดนี้**

### งานที่ 3 — `setActiveTab`
```php
public function setActiveTab(Course $course, CourseMember $member, Request $request)
{
    if ($member->course_id !== $course->id) {
        return response()->json(['success' => false, 'message' => 'ไม่พบข้อมูลสมาชิก'], 404);
    }

    if ($member->user_id !== auth()->id()) {
        return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
    }

    $request->validate([
        'tab' => 'required|integer|between:0,20',
    ]);

    $member->update([
        'last_accessed_tab' => (int) $request->tab,
    ]);

    return response()->json(['success' => true], 200);
}
```
หมายเหตุ: หน้าเว็บ (`ui/components/learn/course/v2/CourseTabBar.vue:149`) ยิง endpoint นี้แล้วไม่ได้อ่าน response — การเพิ่ม response ไม่ทำให้ของเดิมพัง

### งานที่ 4 — เทสต์ใหม่ `tests/Feature/CourseMemberOwnProfileTest.php`
`namespace Tests\Feature;` · `use RefreshDatabase;` · ยึดสไตล์เดียวกับ `tests/Feature/QuizLateFeeTest.php`
**ไม่ต้อง**มี `beforeRefreshingDatabase()` เพราะงานนี้ไม่มี migration ใหม่

เคสที่ต้องมีครบ (ชื่อเมธอดสื่อความหมาย):
1. **`test_partial_update_does_not_null_other_fields`** ← เคสสำคัญที่สุด
   สมาชิกมี `member_name`, `member_code`, `order_number` ครบ → ยิง PATCH ด้วย body ที่มีแค่ `group_id`
   → 200 และทั้ง 3 ฟิลด์ใน DB **ต้องมีค่าเดิมทุกตัว** (assert ทีละฟิลด์ด้วยค่าจริง ไม่ใช่ assertNotNull)
2. `test_member_can_update_own_fields` — ส่งครบ 4 ฟิลด์ → 200 และค่าใน DB เปลี่ยนตามที่ส่ง
3. `test_cannot_update_other_members_profile` — user อื่นยิง → 403 และค่าใน DB ไม่เปลี่ยน
4. `test_cannot_update_through_another_course` — สร้าง 2 คอร์ส สมาชิกอยู่คอร์ส A → ยิง `/api/courses/{B}/members/{memberA}/update-own-profile` → **404** และค่าใน DB ไม่เปลี่ยน
5. `test_group_from_another_course_is_rejected` — `group_id` เป็นกลุ่มของคอร์สอื่น → 422 และ `course_members.group_id` ไม่เปลี่ยน
6. `test_private_group_is_rejected` — กลุ่มปลายทาง `privacy = 'private'` → 422 และไม่มีแถว `course_group_members` ถูกสร้าง
7. `test_set_active_tab_requires_ownership` — user อื่นยิง `set-active-tab` → 403 และ `last_accessed_tab` ไม่เปลี่ยน
8. `test_set_active_tab_validates_tab` — ส่ง `tab = 999` → 422
9. `test_set_active_tab_updates_own_row` — เจ้าของยิง `tab = 12` → 200 และ DB เป็น 12

ตรวจค่า `course_groups.privacy` ในโค้ดจริงก่อนเขียนเทสต์ว่าคอลัมน์เก็บอะไร (ดู `CourseGroupMemberController:60`) แล้วใช้ค่านั้น

## เกณฑ์ผ่าน (รันจริงแล้วแปะผลดิบ)

```bash
cd /c/wamp64/www/nuxnan/api/nuxnanravel

./vendor/bin/pint --test
php artisan test:db:rebuild --force
php artisan test -c phpunit.mysql.xml --filter CourseMemberOwnProfileTest
```
- เทสต์ใหม่ต้องผ่านครบ 9 เคส **บน MySQL จริง** (sqlite โกหกได้)
- แล้วรันเทสต์ที่อาจกระทบ ไม่ให้แดงเพิ่ม:
```bash
php artisan test -c phpunit.mysql.xml --filter CourseMemberRemovalTest
php artisan test -c phpunit.mysql.xml --filter CourseGroup
```
- `git status --short` ต้องมีแค่ 2 ไฟล์ (controller + เทสต์ใหม่)
- `git diff --stat` — deletion ใน controller ควรอยู่ราว ๆ 10-20 บรรทัด ถ้าเกิน 40 = ทำเกินสเปค

## รายงานกลับ
`git status --short` · `git diff --stat` · `git diff` เต็มของ controller · ผลดิบของ pint และของเทสต์ทุกคำสั่งข้างบน (ห้ามสรุปเอง แปะ output จริง)
