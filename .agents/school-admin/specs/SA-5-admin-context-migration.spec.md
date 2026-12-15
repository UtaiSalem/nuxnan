# สเปค SA-5 — หน้าในแอดมินใช้ context เดียว · เลิกดึงโรงเรียน/สิทธิ์ซ้ำ · ด่านมาจาก registry · แดชบอร์ดไม่ยิงสิ่งที่ไม่มีสิทธิ์

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\school-admin-improvement.md` (เฟส 2 · SA-5) · ต่อจาก #58 #60 #66 ที่ merge แล้ว
> Worktree: **`C:\wamp64\www\nuxnan\.claude\worktrees\school-admin-sa5`** (branch `feat/school-admin-sa5` จาก `origin/main` `52a8eadb`)
> **ห้ามแตะ `C:\wamp64\www\nuxnan` (checkout หลัก)** — มีงานอื่นค้างอยู่บน branch อื่น
> ฉบับที่ 2 (2026-12-13) — แก้ตามข้อวิจารณ์ Codex รอบ 1 ครบ 10 ข้อ (ดูภาคผนวก)
> 8 shard ไฟล์ไม่ทับกัน · path นับจาก `ui\pages\academies\[name]\admin\` ของ worktree เว้นแต่บอกไว้ · **ลำดับ: SA-5f ก่อน** (เปลือกต้องรับประกันความพร้อม) แล้ว 5a–5e2 ขนานกันได้

## 0. ข้อห้ามประจำ (ทุก shard)

- ห้าม `git commit` · `git push` · `git stash` · `git checkout` · `npm run build` · `php artisan migrate` · แตะ `.env`
- ห้ามแตะไฟล์นอกรายการของ shard · ห้ามแตะ `ui\components\**` · `ui\composables\**` · `api\**`
- ห้ามเปลี่ยนข้อความภาษาไทยบนหน้าจอ · ห้ามลบ `<style scoped>` / Transition / ฟีเจอร์เล็ก ๆ ที่ไม่ได้สั่ง · ห้ามจัดรูปแบบไฟล์ใหม่ทั้งไฟล์
- template ห้ามแก้ ยกเว้นข้อที่สั่งชัด — งาน 5a–5e2 เป็นงาน `<script setup>` เกือบทั้งหมด
- รายงานกลับ: `git -C <worktree> diff --stat` + ผลรันเกณฑ์แบบดิบ + ตาราง "ด่านที่ลบ/คงไว้" และ "watch ที่เปลี่ยนเป็น onMounted" ต่อไฟล์

## 1. บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)

- เปลือก `admin.vue` โหลด `GET /api/academies/{name}` + `/my-role` แล้ว `provideAcademyAdminContext({ academy, academyId, academyName, role, can, isAdmin, refreshRole })`
  (`ui\composables\useAcademyAdminContext.ts`) · `academy` คือ ref ตัวเดียวกับหัวการ์ด — กำหนดค่าใหม่ได้และหัวการ์ดเปลี่ยนตาม
- **ตอนนี้** เปลือก render `<NuxtPage />` เมื่อ `isLoading` เป็น false และ registry ปล่อย section — แต่บนทางล้ม (หาโรงเรียนไม่เจอ / `/my-role` พัง)
  `isLoading` ก็เป็น false ได้โดย `academyId` ยังว่าง ⇒ **SA-5f ต้องเพิ่มเงื่อนไขความพร้อมก่อน** แล้วหน้าลูกจึงพึ่งได้ว่า `academyId.value` มีค่าเสมอ
- 58 หน้ายังดึงโรงเรียนเอง · 54 หน้าเรียก `useAcademyRole()` + `fetchMyRole()` · 13 หน้า `inject('academyId'…)` · 2 หน้าประกาศ `academyName` เองจาก route
  ไม่มีหน้าไหนใช้ฟิลด์อื่นของ response นั้น (`isAcademyAdmin`/`myRole`/`membership`) — ตรวจแล้ว
- cache สิทธิ์ใน `useAcademyRole` หมดอายุ 60 วินาที — เดิมหน้าลูกที่เรียก `fetchMyRole()` ช่วยต่ออายุตอนเปลี่ยนหน้า เมื่อเลิกเรียกต้องให้เปลือกทำแทน (SA-5f)
- provide เดิม 3 ตัวในเปลือก (`academyId`/`academyName`/`academy`) **ต้องคงไว้** — `ImportWizard.vue` · `IntakeWizard.vue` · `StepIdentity.vue` ยังใช้
- `schedule-print.vue` อยู่นอกเปลือก — **ไม่อยู่ในงานนี้**

## 2. กฎแปลงต่อหน้า (SA-5a–5e2)

**ก่อน** (รูปทั่วไป):
```ts
const academyName = computed(() => route.params.name as string)
const academy = ref<any>(null)
const academyId = ref<number | null>(null)
const { can, isAdmin, isOwner, fetchMyRole } = useAcademyRole(academyId)
onMounted(async () => {
  try {
    const response: any = await api.get(`/api/academies/${academyName.value}`)
    if (response.success) {
      academy.value = response.academy
      academyId.value = response.academy.id
      await fetchMyRole()
      if (!isAdmin.value && !can('x.view')) { navigateTo(`/academies/${academyName.value}`); return }
      await loadData()
    }
  } catch (err) { console.error('Failed to load:', err) } finally { isLoading.value = false }
})
```
**หลัง:**
```ts
import { useAcademyAdminContext } from '~/composables/useAcademyAdminContext'
const { academy, academyId, academyName, can, isAdmin, role } = useAcademyAdminContext()  // เฉพาะตัวที่ใช้
const { isOwner } = role  // เฉพาะฟิลด์บทบาทอื่นที่ใช้จริง
onMounted(async () => {
  try {
    await loadData()
  } catch (err) { console.error('Failed to load:', err) } finally { isLoading.value = false }
})
```
ข้อบังคับ:
1. ลบการประกาศ `academy` / `academyId` / `academyName` ในหน้า → ใช้จาก context · `academyName` เป็น `ComputedRef` — ใน `<script>` ต้องมี `.value`
   (หน้าที่เคยใช้เป็น string เปล่า เช่น `members/invitations.vue` ต้องเติม `.value` ไม่งั้น URL เป็น `[object Object]` โดยไม่มี error)
2. ลบ `useAcademyRole(...)` และ `fetchMyRole()` ทุกจุด · `can`/`isAdmin` จาก context · ฟิลด์อื่นจาก `role` ของ context
3. ลบการเรียก "หาโรงเรียนด้วยชื่อ" ทุกรูป (`` `/api/academies/${academyName.value}` `` · `'/api/academies/' + academyName.value` · `useApi().get(...)`)
   **ถ้าการหานั้นอยู่ในฟังก์ชันโหลดที่ถูกเรียกซ้ำหลังบันทึก** (เช่น `loadClassroom()` ใน `classrooms\[id].vue:195`) ให้ลบเฉพาะบรรทัดหาโรงเรียน
   และคงฟังก์ชัน/จุดเรียกเดิมทั้งหมด · **ห้ามลบ** การเรียก API อื่นที่ใช้ `academyId.value` / `academy.value.id`
4. ด่านในหน้า: ทำตามตารางข้อ 3 — **ลบ** ด่านที่ซ้ำ registry หรือที่ตั้งใจให้ตรง registry (ข้อ 3.0) · **คง** ด่านที่เข้มกว่า เขียนใหม่เป็น
   `if (!(<เงื่อนไข>)) { await navigateTo(\`/academies/${academyName.value}/admin/<section>\`); return }`
5. **`watch(academyId, …, { immediate: true })` ทุกตัวในหน้าลูก → เปลี่ยนเป็น `onMounted(...)`** ที่เรียกงานเดิม
   (เหตุ: เดิม `await fetchMyRole()` ทำให้งานจริงเลื่อนไปหลัง setup เสร็จ — พอลบ await ออก watcher แบบ immediate จะเรียกฟังก์ชันที่ประกาศ
   ทีหลังระหว่าง setup → `ReferenceError` (TDZ) โดย compile ผ่าน — Codex จำลองแล้วกับ `index.vue`) · `onMounted` วางไว้ **ท้าย** `<script setup>`
   - **ข้อยกเว้น `student-cards\index.vue:90-99`:** บล็อกนี้มี `onMounted(initializePage)` อยู่แล้ว + watcher สำรองแบบ **ไม่ immediate** ที่เรียก `stop()` ของตัวเอง
     → แทน **ทั้งบล็อกบรรทัด 90–99** ด้วย `onMounted(initializePage)` บรรทัดเดียวท้าย script (ลบ watcher และ handle `stop` ทิ้ง)
   - watcher อื่นที่ไม่ได้ watch `academyId` (เช่น ตัวกรอง/ค้นหา) **คงไว้**
6. `computed` อย่าง `canView` / `canManage` / `canManageAll` ที่ใช้ซ่อนปุ่ม **คงไว้** (เปลี่ยนแหล่ง `can`/`isAdmin`) — ลบเฉพาะการใช้เป็นด่าน `navigateTo`
7. หลังแปลง ถ้ามีตัวแปร/import ที่ไม่ใช้แล้ว (`ref`, `computed`, `watch`, `useRoute`, `Ref` type) ให้ลบ · ห้ามเพิ่ม `watch` ใหม่
8. `settings.vue`: บรรทัดหลังบันทึก `academy.value = response.academy` **คงไว้** — ตอนนี้จะอัปเดตหัวการ์ดของเปลือกด้วย (ตั้งใจ)
9. หน้าที่ใช้แค่ชื่อโรงเรียน (`students\import.vue` · `courses\[id]\edit.vue`) — เปลี่ยน `academyName` มาจาก context เท่านั้น
10. ระวังชื่อชน: หน้าที่ใช้ชื่อ `academy` เป็นตัวแปรอื่น (เช่น `const academy: any = await api.get(...)` ใน `members/invitations.vue`) — ลบ/เปลี่ยนชื่อ อย่าให้ชนกับของ context

## 3. Shard และตารางด่าน

**3.0 การขยายสิทธิ์ที่ตั้งใจ (ให้ตรง registry = แหล่งเดียว):** ลบด่านต่อไปนี้แม้จะ "ต่างคีย์" จาก registry
- `member-tags\index.vue:174` เช็ค `members.view` ขณะที่ registry ใช้ `members.manage` → บทบาทที่มี manage แต่ไม่มี view จะเข้าได้
- `schedule-periods.vue:60` เช็ค `schedule.view || academy.view` ขณะที่ registry ใช้ `schedule.manage`
- ด่านที่ไม่มีทางผ่านของ `isAdmin` (`members\index.vue:284` · `members\[memberId].vue:55` · `members\invitations.vue:32` · `requests.vue:30` ·
  `invite-links\index.vue:472` · `roles.vue:82` · `settings.vue:201`) → registry ปล่อย `isAdmin` เสมอ ตรงกับ backend `Academy::userCan()`
  (ในข้อมูลจริงไม่มีผล: เจ้าของ/super admin มี `*` · ตาราง `academy_admins` ว่าง)

### SA-5a — สมาชิกและสิทธิ์ (8 ไฟล์)
| ไฟล์ | ด่าน |
|---|---|
| `members\index.vue` · `members\[memberId].vue` · `requests.vue` · `invite-links\index.vue` | ลบ |
| `members\invitations.vue` | ลบ (รวม `!academyId.value`) แล้วเรียก `load()` ตรง ๆ · ข้อ 2.1 + 2.10 |
| `roles.vue` | ลบ · **เพิ่ม** `await refreshRole()` (จาก context) หลังบันทึก/ลบบทบาทสำเร็จ ถัดจาก `await fetchRoles()` ทั้ง 2 จุด (บรรทัด ~185, ~212) — บทบาทของผู้ใช้เองอาจเปลี่ยน |
| `member-tags\index.vue` | ลบ (ข้อ 3.0) |
| `guardians\index.vue` | — |

### SA-5b1 — โครงสร้างการสอน (9 ไฟล์)
`courses\index.vue` · `courses\create.vue` · `courses\[id]\edit.vue` (ข้อ 2.9) · `allocations.vue` · `curriculums.vue` · `classrooms\index.vue` · `classrooms\[id].vue` (ข้อ 2.3 — loader ถูกเรียกซ้ำ) ·
`departments\index.vue` · `departments\[id].vue` — ด่าน: — ทุกไฟล์

### SA-5b2 — ตารางเรียน (4 ไฟล์)
| ไฟล์ | ด่าน |
|---|---|
| `schedule.vue` · `schedule-workload.vue` · `schedule-exceptions.vue` | ลบด่าน `!canView` · **คง** `canManage` · `canView` ถ้าไม่ใช้แล้วให้ลบ |
| `schedule-periods.vue` | ลบ (ข้อ 3.0) · ใช้รูป `'/api/academies/' + academyName.value` |

### SA-5c — ข้อมูลนักเรียน (20 ไฟล์)
| ไฟล์ | ด่าน |
|---|---|
| `students\index.vue` · `students\intake.vue` · `students\import-history.vue` (inject อยู่แล้ว · มี watch immediate) | — · ข้อ 2.5 |
| `students\import.vue` | — · ข้อ 2.9 |
| `student-cards\index.vue` (inject · watch) | ลบด่าน `students.view` · ข้อ 2.5 |
| `student-cards\[id]\index.vue` · `student-cards\print.vue` | ลบ |
| `student-cards\[id]\edit.vue` · `student-cards\import.vue` | **คง** `isAdmin \|\| can('students.manage')` → `/admin/student-cards` |
| `student-cards\requests\index.vue` · `student-cards\requests\[id].vue` (inject · watch) | — · ข้อ 2.5 |
| `school-attendance\index.vue` | ลบ |
| `school-attendance\[id].vue` · `at-risk.vue` | — |
| `home-visits\index.vue` · `home-visits\[id]\index.vue` · `home-visits\export.vue` | ลบ |
| `home-visits\[id]\edit.vue` · `home-visits\zones.vue` | **คง** `isAdmin \|\| can('home_visits.manage')` → `/admin/home-visits` |
| `home-visits\create.vue` | **คง แต่แก้** เป็น `isAdmin \|\| can('home_visits.create') \|\| can('home_visits.manage')` (backend รับตั้งแต่ HV-S7) → `/admin/home-visits` |

### SA-5d — ผลการเรียน (11 ไฟล์)
`gradebook\index.vue` · `gradebook\academic-years.vue` · `gradebook\classrooms\index.vue` · `gradebook\classrooms\[id].vue` · `gradebook\grade-scales.vue` ·
`gradebook\rollover\index.vue` (ลบ `loadAcademy()` ทั้งฟังก์ชันและจุดเรียก) · `gradebook\rollover\history.vue` · `gradebook\students\index.vue` ·
`gradebook\students\[studentId]\transcript.vue` · `gradebook\subjects.vue` · `gradebook\transcripts\index.vue` — ด่าน: — ทุกไฟล์

### SA-5e1 — กิจกรรม (8 ไฟล์)
| ไฟล์ | ด่าน |
|---|---|
| `announcements.vue` | ลบด่าน `!canManageAll && !canCreateOwn` · **คง** สอง computed |
| `events\index.vue` · `house-assignments\index.vue` · `sports-scores\index.vue` | ลบ |
| `events\[id]\sessions\index.vue` · `events\[id]\sessions\[sessionId].vue` | — |
| `elections\index.vue` · `elections\[id].vue` (inject อยู่แล้ว) | ลบ |

### SA-5e2 — ร้านค้า · รายงาน · ตั้งค่า · บุคลากร (11 ไฟล์)
| ไฟล์ | ด่าน |
|---|---|
| `store\index.vue` · `store\categories.vue` · `store\orders.vue` · `store\products.vue` · `store\settings.vue` | — |
| `reports.vue` · `activity-log\index.vue` (inject · watch) | ลบด่านถ้ามี · ข้อ 2.5 |
| `revenue.vue` (inject · watch) | ลบด่าน `finance.view` · **คง** `canManageRevenue` / `visibleTabs` · ข้อ 2.5 |
| `school-management.vue` · `staff.vue` | ลบ |
| `settings.vue` | ลบด่านเข้า (ข้อ 3.0) · **คง** `canManage` · ข้อ 2.8 |

### SA-5f — เปลือก + แดชบอร์ด + helper (4 ไฟล์ · **ทำก่อน**)
ไฟล์: `C:\wamp64\www\nuxnan\.claude\worktrees\school-admin-sa5\ui\pages\academies\[name]\admin.vue` ·
`index.vue` (แดชบอร์ด) · `ui\utils\academyAdminNav.ts` (**add-only**) · `ui\tests\academyAdminNav.spec.ts`

1. **`admin.vue` — ความพร้อมก่อน render หน้าลูก**
   - ย้ายการโหลดใน `onMounted` ไปเป็นฟังก์ชัน `loadShell()` ที่เรียกซ้ำได้ (ตั้ง `isLoading = true` · `loadFailed = false` ตอนเริ่ม) แล้ว `onMounted(loadShell)`
   - เพิ่ม `const loadFailed = ref(false)` · ใน `loadShell()`:
     - response โรงเรียนไม่ `success` หรือ throw → `loadFailed = true`
     - หลัง `await fetchMyRole()`: ถ้า `academyRole.error.value` มีค่า (`useAcademyRole.ts:159` กลืน exception ไว้ตรงนี้) → `loadFailed = true` (**ไม่ใช่** redirect)
     - ไม่ล้มแต่ประตูไม่ผ่าน → `await navigateTo(\`/academies/${academyName.value}\`)` (เดิมไม่มี await)
   - `const isReady = computed(() => !isLoading.value && !loadFailed.value && academyId.value !== null && canEnterAcademyAdmin(permissionCtx.value))`
   - template: ส่วนเนื้อหา (`AcademyAdminForbidden` / `<NuxtPage />`) render เฉพาะเมื่อ `isReady` ·
     ถ้า `loadFailed`: `<AcademyAdminState state="error" title="โหลดหน้าจัดการโรงเรียนไม่สำเร็จ" @retry="loadShell">` และใส่ลิงก์ "กลับหน้าโรงเรียน" (`min-h-[44px]`) ใน slot `#action`
     (props จริงของ `AcademyAdminState.vue:4`: `state: 'loading' | 'empty' | 'error'` · `title?` · `message?` · emit `retry` · slot `action`)
   - **สิทธิ์ถูกถอนกลางทาง:** เพิ่ม `watch(() => canEnterAcademyAdmin(permissionCtx.value), ok => { if (!ok && !isLoading.value && !loadFailed.value && academyId.value !== null) navigateTo(\`/academies/${academyName.value}\`) })`
     (เช่น TTL refresh หรือแก้บทบาทตัวเองแล้วเสีย `admin.access` — ไม่งั้นพื้นที่เนื้อหาว่างเปล่าโดยไม่มีอะไรบอก)
   - **ห้ามลบ** provide เดิม 3 ตัว
2. **`admin.vue` — สิทธิ์ไม่ค้าง:** ใน `watch(() => route.fullPath, …)` ที่มีอยู่ ปิด drawer ก่อน (คงลำดับเดิม) แล้วเรียก `fetchMyRole()` แบบไม่ force
   (cache 60 วินาที + in-flight ร่วมกันใน `useAcademyRole.ts:125` — ไม่รีเซ็ตสิทธิ์ระหว่างโหลด จึงไม่ทำให้เมนูกะพริบ)
3. **`academyAdminNav.ts`** เพิ่มท้ายไฟล์ (ห้ามแก้ของเดิม):
   ```ts
   /** ตัดสินลิงก์ภายในแอดมิน (ปุ่มลัด/การ์ด) ด้วยกฎเดียวกับเมนู: path ต่อจาก /admin */
   export function canOpenAdminPath(relativePath: string, ctx: PermissionContext): boolean {
     const section = findAdminSection(relativePath)
     return section ? canViewSection(section, ctx) : ctx.isAdmin
   }
   ```
4. **`academyAdminNav.spec.ts`** เพิ่มเคส: `canOpenAdminPath('classrooms', staff)` = false · `('students', staff)` = true · `('nope', staff)` = false · `('nope', owner)` = true ·
   `('gradebook', teacher)` = false (ครูมีแค่ `grades.view`) · `('school-attendance', teacher)` = true · ctx `{ isAdmin: true, can: () => false }` เปิด `members` · `roles` · `settings` ได้
5. **`index.vue` (แดชบอร์ด)**
   - ใช้ `useAcademyAdminContext()` (ข้อ 2) · **ลบ** `watch(academyId, …, { immediate: true })` แล้วเรียก `loadDashboard()` ใน `onMounted` ที่วางท้าย script (ข้อ 2.5 — นี่คือจุดที่ Codex จำลองแล้วพัง)
   - helper ในไฟล์: `const canOpen = (path: string) => canOpenAdminPath(path, { isAdmin: isAdmin.value, can })`
   - **การ์ดสถิติ: แสดงทุกใบพร้อมตัวเลขเหมือนเดิม** · เฉพาะปุ่ม "ดู" แสดงเมื่อ `canOpen(<path>)`
   - `quickActions[].show` → `canOpen(<path>)` (ยกเว้น "สร้างรายวิชา" = `can('courses.create') && canOpen('courses')`)
   - ปุ่ม "สร้างประกาศ" บนแบนเนอร์ → `v-if="canOpen('announcements')"`
   - การ์ดสัญญาณ (บริจาครอตรวจ → `revenue` · เข้าเรียนวันนี้ → `school-attendance` · คะแนนรอตรวจ → `gradebook`): ตัวเลขแสดงตามเดิม · ถ้า `canOpen` ไม่ผ่าน ให้ render เป็น `<div>` ที่หน้าตาเดิมแทน `<NuxtLink>`
   - แผง "กิจกรรมล่าสุด": ลิงก์ "ดูทั้งหมด" แสดงเมื่อ `canOpen('activity-log')`
   - แผง "คำขอเข้าร่วม": ทั้งแผง `v-if="can('members.manage')"` · ไม่เรียก `fetchPendingRequests()` ถ้าไม่มีสิทธิ์ · ลิงก์ "ดูทั้งหมด" ชี้ `/admin/requests`
   - `fetchStats()`: เรียก `members/stats` เฉพาะเมื่อ `can('members.view')` · ห้ามเปลี่ยนตัวเลข/แหล่งข้อมูลของการ์ด (งาน SA-8)

## 4. เกณฑ์ผ่าน (Claude รันเองทุกข้อ)

สคริปต์ `sa5_criteria.sh` (Claude ถือไว้ · รันจาก `ui/pages/academies/[name]/admin`) — ค่าตั้งต้นวัด 2026-12-13:

| ตัววัด | ก่อน | หลังครบ |
|---|---:|---:|
| ไฟล์ที่ `.get('/api/academies/' + ชื่อโรงเรียน)` | 58 | **0** |
| ไฟล์ที่เรียก `fetchMyRole()` | 54 | **0** |
| ไฟล์ที่เรียก `useAcademyRole(` | 54 | **0** |
| ไฟล์ที่ `inject('academyId'/'academyName'/'academy')` | 13 | **0** |
| ไฟล์ที่มี `watch(academyId` | 9 | **0** |
| ไฟล์ที่ใช้ `useAcademyAdminContext()` | 0 | **72** (73 ไฟล์ ยกเว้น `students.vue` ที่เป็นแค่ wrapper) |

- ด่านที่ **คง** 5 ไฟล์ Claude อ่านเงื่อนไขเองทีละไฟล์
- compile ทุกไฟล์ที่แตะด้วย `@vue/compiler-sfc` (`parse` + `compileScript`) · `npx vitest run tests/academyAdminNav.spec.ts`
- `git diff --stat` ต่อ shard: ไฟล์นอกรายการ = ไม่ผ่าน · ส่วนใหญ่ deletion > insertion
- **จอจริง (Claude · browser pane · 375px ก่อนแล้ว 1280)** — เพราะ compile ไม่จับ TDZ:
  - เจ้าของ: เปิด **ทุก section ใน registry (35)** + หน้าย่อยที่มีลิงก์จากหน้าแรกของ section · console ไม่มี error · ข้อมูลขึ้น
  - user 2 (`staff`): เมนู 9 · ทุกหน้าโหลดได้ · แดชบอร์ดไม่มี 403 ใน network และไม่มีลิงก์ที่พาไปหน้า "ไม่มีสิทธิ์"
  - บัญชีครู (ถ้าเจ้าของสลับให้ได้): แดชบอร์ดการ์ด "คะแนนรอตรวจ" ต้องไม่เป็นลิงก์ · "สร้างเยี่ยมบ้าน" เปิดได้
  - network ตอนกดเมนูถัดไป: ไม่มี `GET /api/academies/<ชื่อ>` · `/my-role` ไม่ถี่กว่า 1 ครั้งต่อ 60 วินาที
    (ยกเว้นการ refresh ที่ตั้งใจ: หลังแก้บทบาทใน `roles.vue` และปุ่ม "ลองใหม่")
  - หน้า "ตั้งค่า" บันทึกชื่อแล้วหัวการ์ดเปลี่ยนทันที · เปิด `/academies/<ชื่อที่ไม่มี>/admin` แล้วไม่มี error จากหน้าลูก
- **อ่านโค้ด (Claude):** ทาง `/my-role` ล้ม → ขึ้นสถานะ error + ลองใหม่ได้ (ไม่ redirect) · สิทธิ์ถูกถอนกลางทาง → redirect ·
  การสลับโรงเรียน A→B ในแอดมิน **ไม่อยู่ในขอบเขต** (Codex ตรวจแล้วไม่มีลิงก์ที่พาไปแบบนั้น — บันทึกเป็นความเสี่ยงที่ยอมรับ)
- worktree ไม่มี `node_modules` — Claude ทำ junction `ui\node_modules` → checkout หลักก่อนรัน vitest/compile

## ภาคผนวก — ข้อวิจารณ์ Codex รอบ 1 และการแก้
| # | ข้อ | แก้ที่ |
|---|---|---|
| 1 | BLOCKER: ลบ `fetchMyRole()` แล้ว watcher immediate ใน `index.vue` เรียก `fetchStats` ก่อนประกาศ (TDZ) | ข้อ 2.5 · SA-5f ข้อ 5 · เกณฑ์ `watch(academyId` = 0 + เปิดจอทุก section |
| 2 | member-tags / schedule-periods ไม่ใช่ "หลวมกว่า" | ข้อ 3.0 ระบุเป็นการขยายสิทธิ์ที่ตั้งใจ |
| 3 | ด่านไม่มี isAdmin bypass | ข้อ 3.0 + เทสต์ `isAdmin:true, can:()=>false` |
| 4 | ลิงก์แดชบอร์ดที่ยังพาไปหน้าไม่มีสิทธิ์ (กิจกรรมล่าสุด · การ์ดสัญญาณ) | SA-5f ข้อ 5 ทุกลิงก์ผ่าน `canOpen` |
| 5 | สิทธิ์ค้างเมื่อหน้าลูกเลิก `fetchMyRole()` | SA-5f ข้อ 2 · `roles.vue` เรียก `refreshRole()` |
| 6 | เปลือกไม่รับประกันความพร้อมบนทางล้ม | SA-5f ข้อ 1 (`isReady` · `loadFailed`) |
| 7 | ตกหล่น `students\import.vue` · จำนวนไม่ตรง | ข้อ 2.9 · รายการ 72 ไฟล์ |
| 8 | การ์ดสถิติสั่งขัดกันเอง | SA-5f ข้อ 5: แสดงทุกใบ ซ่อนแค่ปุ่ม "ดู" |
| 9 | เกณฑ์จับ TDZ/สิทธิ์ไม่ได้ | ข้อ 4 จอจริงทุก section + บัญชีหลายบทบาท |
| 10 | 5b/5e ใหญ่เกิน | แยก 5b1/5b2 · 5e1/5e2 · ข้อ 2.3 คง loader ที่เรียกซ้ำ |

**รอบ 2** (Codex ยืนยัน RESOLVED 8/10 · manifest 72 ไฟล์ไม่ทับกันตรวจด้วย filesystem แล้ว):
| # | ข้อ | แก้ที่ |
|---|---|---|
| 11 | สิทธิ์ถูกถอนหลังโหลด → `isReady` false แต่ไม่มีอะไร render/redirect | SA-5f ข้อ 1 watcher ประตู |
| 12 | error ของ `/my-role` ถูกกลืนใน `useAcademyRole` · ปุ่มลองใหม่ไม่ทำงาน | SA-5f ข้อ 1 `loadShell()` + `academyRole.error` + props จริงของ `AcademyAdminState` |
| 13 | `student-cards\index.vue:90-99` เป็น watcher ไม่ immediate + `stop()` | ข้อยกเว้นใต้ข้อ 2.5 |
| 9 | เกณฑ์ยังขาดทางล้ม/TTL | ข้อ 4 อ่านโค้ด + ข้อยกเว้น refresh ที่ตั้งใจ |
