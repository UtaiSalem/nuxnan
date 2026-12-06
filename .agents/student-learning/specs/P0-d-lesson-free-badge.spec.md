# สเปค P0-d — หน้าบทเรียน: เอาป้าย "ฟรี" ออก

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F17 · ข้อ 5.4 · ข้อ 6 แถว P0-d)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28
> หมายเหตุ: ป้ายของครูฝั่งข้อสอบ ("เผยแพร่แล้ว/ฉบับร่าง") ย้ายไปอยู่ใน P0-a (การ์ด) และ P0-c (หน้ารายละเอียด) แล้ว — shard นี้เหลือแค่หน้าบทเรียน
> ป้ายแต้มในรายการคำถาม ("ค่าแก้คำตอบ") อยู่ใน P0-b1
> **ไม่อยู่ใน shard นี้:** ตัดหน้าปก/ป้ายอื่นของบทเรียน (= P1-f)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแตะบรรทัดอื่นในไฟล์ (ไฟล์ยาว 1,077 บรรทัด)
- รายงานกลับ: `git diff --stat` + ผลรันเกณฑ์แบบดิบ

```
กติกา UI บังคับ (mobile-first — ห้ามละเมิด):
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
```

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- นโยบายเจ้าของ (2026-11-15): **บทเรียนอ่านฟรีทุกคนเสมอ** — `access_type` ถูกบังคับเป็น `free` ทั้งระบบ
- ป้าย "ฟรี" (`LessonPost.vue:607-613` กิ่ง `v-else` ของป้ายราคา) จึงขึ้นทุกบท ไม่บอกอะไร และชวนให้สงสัยว่ามีบทที่ต้องจ่าย
- ป้ายสถานะเผยแพร่ (บรรทัด 555–562) โชว์เฉพาะครูหรือบทที่ยังไม่เผยแพร่อยู่แล้ว — **ไม่ต้องแก้**
- กิ่ง `points` / `money` (บรรทัด 593–606) เกิดขึ้นไม่ได้แล้ว แต่ **คงไว้** (ไม่ใช่งานของ shard นี้)

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\components\learn\course\lesson\LessonPost.vue` — เฉพาะบรรทัด 607–613

## การแก้
ลบ `<span v-else ...>` ทั้งก้อนนี้ (7 บรรทัด) ออก:
```html
          <span
            v-else
            class="inline-flex items-center gap-1 sm:gap-2 px-2.5 py-1 sm:px-4 sm:py-2 rounded-full whitespace-nowrap bg-blue-500/90 backdrop-blur-md text-white text-[11px] sm:text-sm font-bold shadow-lg ring-1 ring-white/20 transition-transform hover:scale-105"
          >
            <Icon icon="fluent:lock-open-24-filled" class="w-3.5 h-3.5 sm:w-4 sm:h-4 flex-shrink-0" />
            ฟรี
          </span>
```
ห้ามแก้อย่างอื่น — diff ต้องเป็น **−7 +0**

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
git diff --stat -- components/learn/course/lesson/LessonPost.vue    # 7 deletions(-), 0 insertions
grep -c "fluent:lock-open-24-filled" components/learn/course/lesson/LessonPost.vue   # = 0
compile SFC (@vue/compiler-sfc compileScript inlineTemplate)
```
**Claude เปิดจอจริงที่ 375:** หน้าบทเรียนไม่มีป้าย "ฟรี" · ปุ่มแก้ไข/ลบของครูยังอยู่มุมขวาบน (กลุ่มขวาไม่ล้มเมื่อเหลือแต่ปุ่มของครู) · บัญชีนักเรียนมุมขวาบนว่าง ป้ายซ้ายไม่เลื่อนตำแหน่ง
