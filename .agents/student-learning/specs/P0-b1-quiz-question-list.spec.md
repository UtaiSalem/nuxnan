# สเปค P0-b1 — รายการคำถามข้อสอบรายวิชา: เห็นชัดว่าข้อไหน "ยังไม่บันทึก" · ปุ่ม "บันทึกคำตอบ" · เปิดทางให้บันทึกข้อที่เลือกค้างตอนส่ง

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F10 F11 · ข้อ 5.6 · ข้อ 6 แถว P0-b)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ต้องเสร็จก่อน P0-b2** (P0-b2 เรียก `savePendingFirstAnswers()` และ getter ใหม่ของ store)
> **ไม่อยู่ใน shard นี้:** หน้า `attempt.vue` และแผ่นยืนยันก่อนส่ง (= P0-b2) · เปลี่ยนกติกาค่าแก้คำตอบ (= D6 ยังไม่เคาะ — ห้ามแตะตรรกะ pp_fine)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · template ต้องมี root element เดียว (`<div class="space-y-6">` เดิม)
- `<Icon` ต้อง `import { Icon } from '@iconify/vue'` (มีอยู่แล้ว ห้ามลบ) · เรียก API ผ่าน `useApi` เดิม
- **ห้ามเปลี่ยนชื่อหรือลบ** action/getter เดิมของ store (มีที่อื่นใช้) — เพิ่มได้อย่างเดียว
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
(ข้อยกเว้น: `QuestionsListViewer.vue` เป็น `<script setup>` JS อยู่เดิม — **คงเป็น JS** ห้ามแปลงทั้งไฟล์เป็น TS ใน shard นี้)

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- store `useQuestionAnswersStore` เก็บ 2 ชุด: `answeredQuestions` = **บันทึกแล้ว** · `temporaryAnswers` = **เลือกไว้บนจอ** (ตอนเปิดหน้า ข้อที่เคยตอบจะถูกใส่ทั้งสองชุดด้วยค่าเดียวกัน — `QuestionsListViewer.vue:210-232`)
- **ต้นเหตุหลักของการส่งทั้งที่มีข้อว่าง (198/2,164 ครั้ง):** getter `answeredQuestionsCount` (`questionAnswers.ts:133-142`) นับ "บันทึกแล้ว + เลือกค้าง" รวมกัน → หัวหน้าสอบขึ้น "ตอบแล้ว 30/30" ทั้งที่บางข้อยังไม่ถูกบันทึก
  (ตัวนับนั้นใช้ที่ `attempt.vue` ที่เดียว — P0-b2 จะเปลี่ยนไปใช้ getter ใหม่ · ห้ามแก้ getter เดิมใน shard นี้)
- ข้อที่เลือกแต่ไม่ได้กด "ยืนยันคำตอบ" **ไม่มีอะไรบอก** และไม่ถูกบันทึก
- ป้าย "0 แต้ม" (บรรทัด 22–25) โชว์ทุกข้อแม้ค่าแก้เป็น 0 · ป้าย "แต้ม" ลอย ๆ อ่านแล้วนึกว่าได้แต้มจากข้อนั้น
- ตอบครั้งแรกฟรี (POST) · แก้คำตอบที่บันทึกแล้วจ่าย `pp_fine` (PUT ผ่านปุ่ม "แก้ไขคำตอบ") — **ห้ามบันทึกการแก้ให้อัตโนมัติ**

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\stores\questionAnswers.ts` — เพิ่ม getter 3 ตัว
2. `C:\wamp64\www\nuxnan\ui\components\learn\course\questions\QuestionsListViewer.vue`
3. สร้างใหม่: `C:\wamp64\www\nuxnan\ui\tests\questionAnswers.spec.ts`

## การแก้

### 1) `stores/questionAnswers.ts` — เพิ่มใน `getters` (ต่อท้าย ห้ามแตะของเดิม)
```ts
        // จำนวนข้อที่บันทึกแล้วจริง (ไม่นับข้อที่เลือกค้างไว้)
        savedQuestionsCount: (state) => (quizId: number | string) =>
            state.answeredQuestions[quizId] ? Object.keys(state.answeredQuestions[quizId]).length : 0,

        // ข้อที่เลือกไว้แต่ยังไม่เคยบันทึก = ตอบครั้งแรก (บันทึกฟรี)
        pendingFirstAnswerIds: (state) => (quizId: number | string): string[] => {
            const temp = state.temporaryAnswers[quizId] || {}
            return Object.keys(temp).filter(
                (qid) => !!temp[qid] && !state.answeredQuestions[quizId]?.hasOwnProperty(qid),
            )
        },

        // ข้อที่บันทึกแล้วแต่เลือกคำตอบใหม่ค้างไว้ = การแก้ (มีค่าแก้ — ห้ามบันทึกให้เอง)
        pendingEditIds: (state) => (quizId: number | string): string[] => {
            const temp = state.temporaryAnswers[quizId] || {}
            const saved = state.answeredQuestions[quizId] || {}
            return Object.keys(temp).filter(
                (qid) => saved.hasOwnProperty(qid) && !!temp[qid] && temp[qid] !== saved[qid],
            )
        },
```

### 2) `QuestionsListViewer.vue`
**template**
- การ์ดคำถาม (บรรทัด 3): เพิ่ม `:id="`quiz-q-${q.id}`"` · เพิ่ม class `scroll-mt-40`
  · `:class="hasUnconfirmedChanges(q.id) ? 'ring-2 ring-amber-400 dark:ring-amber-500' : ''"`
- แถวป้าย (บรรทัด 16): เปลี่ยนเป็น `flex flex-wrap items-center gap-2 sm:flex-shrink-0`
  - **ป้ายใหม่ตัวแรก** `v-if="hasUnconfirmedChanges(q.id)"`:
    `<span class="whitespace-nowrap rounded-md bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">ยังไม่บันทึก</span>`
  - ป้ายคะแนน (บรรทัด 18–20) คงเดิม + `whitespace-nowrap`
  - ป้ายแต้ม (บรรทัด 22–25): `v-if="(q.pp_fine || 0) > 0 && isAnswered(q.id)"` · ข้อความ `ค่าแก้คำตอบ {{ q.pp_fine }} แต้ม` · `whitespace-nowrap`
- ปุ่มแก้ไข (บรรทัด 104): `<span>` "(-X แต้ม)" → `<span v-if="(q.pp_fine || 0) > 0" class="text-xs opacity-75">(ค่าแก้ {{ q.pp_fine }} แต้ม)</span>`
- ปุ่มยืนยัน (บรรทัด 125): `'ยืนยันคำตอบ'` → `'บันทึกคำตอบ'` (คง `'กำลังบันทึก...'`)
- ข้อความ case 1b (บรรทัด 113) คงเดิม

**script**
- `confirmAnswer` (บรรทัด 327) เปลี่ยน signature เป็น `async (question, { silent = false } = {})` และ **คืน boolean**:
  - ไม่มีตัวเลือก → `return false`
  - กิ่งแต้มไม่พอ (บรรทัด 337–345): ถ้า `!silent` ค่อยเด้ง Swal เดิม แล้ว `return false`
  - ทุกทางที่สำเร็จ (เรียก `handleSuccess` บรรทัด 380 และ 394) → `await handleSuccess(..., { silent })` แล้ว `return true`
  - ทางผิดพลาด (บรรทัด 402–407): ถ้า `!silent` ค่อยเด้ง Swal error เดิม · แล้ว `return false`
  - `finally` เดิมคงไว้ · ต่อท้ายฟังก์ชัน (หลัง `try/catch/finally`) ใส่ `return false` สำหรับกรณี response ไม่มี `authAnswerQuestion`
- `handleSuccess` (บรรทัด 413) เพิ่มพารามิเตอร์ตัวที่ 6 `{ silent = false } = {}` · toast "บันทึกคำตอบสำเร็จ" (433–440) ทำเฉพาะ `!silent`
- เพิ่มต่อท้าย script:
```js
// ใช้ตอนกด "ส่งข้อสอบ" (attempt.vue): บันทึกข้อที่เลือกค้างไว้แต่ยังไม่เคยบันทึก (ตอบครั้งแรก = ฟรี)
// ข้อที่กำลังแก้ (มีค่าแก้) ไม่แตะเด็ดขาด · บันทึกทีละข้อตามลำดับ (ห้ามยิงพร้อมกัน — แถวผลสร้างด้วย firstOrCreate)
const savePendingFirstAnswers = async () => {
    const saved = []
    const failed = []
    for (const q of props.questions) {
        if (store.isQuestionAnswered(props.quizId, q.id)) continue
        if (!store.getTemporaryAnswer(props.quizId, q.id)) continue
        const ok = await confirmAnswer(q, { silent: true })
        ;(ok ? saved : failed).push(q.id)
    }
    return { saved, failed }
}

defineExpose({ savePendingFirstAnswers })
```
- การเรียกเดิมใน template `@click.stop="confirmAnswer(q)"` ใช้ได้เหมือนเดิม (ไม่ต้องแก้)

### 3) เทสต์ใหม่ `ui/tests/questionAnswers.spec.ts` (vitest)
- `import { setActivePinia, createPinia } from 'pinia'` · `import { useQuestionAnswersStore } from '../stores/questionAnswers'` · `beforeEach(() => setActivePinia(createPinia()))`
- เคส:
  1. บันทึกข้อ 1 (ตั้งทั้ง answered + temporary ค่าเดียวกัน) · เลือกข้อ 2 ค้าง → `savedQuestionsCount = 1` · `pendingFirstAnswerIds = ['2']` · `pendingEditIds = []` · และ `answeredQuestionsCount` (ตัวเดิม) = 2 — ยืนยันว่าตัวเดิมนับรวมจริง
  2. ข้อ 1 ที่บันทึกแล้ว เลือกตัวเลือกใหม่ค้าง → `pendingEditIds = ['1']` · `pendingFirstAnswerIds = []`
  3. `setAnsweredQuestion` ข้อ 2 → ข้อ 2 หายจาก pending ทั้งสองชุด · `savedQuestionsCount = 2`
  4. quiz อื่นไม่ปนกัน (quizId 5 กับ 6)

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
V=components/learn/course/questions/QuestionsListViewer.vue
npx vitest run tests/questionAnswers.spec.ts            # ผ่านทั้งหมด
git diff --stat -- stores/questionAnswers.ts            # deletion = 0
grep -c "ยืนยันคำตอบ" $V                                # = 0
grep -c "ยังไม่บันทึก" $V                                # ≥ 1
grep -c "ค่าแก้คำตอบ" $V                                 # ≥ 1
grep -c "defineExpose" $V                               # = 1
grep -c "quiz-q-" $V                                    # ≥ 1
grep -o "dark:" $V | wc -l                              # ≥ 27 (ก่อนแก้ = 25)
compile SFC (@vue/compiler-sfc compileScript inlineTemplate) ของ $V
```
ดูจอจริงพร้อม P0-b2 (shard นี้คนเดียวยังมองเห็นแค่ป้ายและกรอบ): เลือกตัวเลือกโดยไม่บันทึก → กรอบส้ม + ป้าย "ยังไม่บันทึก" · กดบันทึก → ป้ายหาย มีป้าย "ค่าแก้คำตอบ N แต้ม" (เฉพาะข้อที่ครูตั้งค่าแก้) · ที่ 375px ป้ายขึ้นบรรทัดใหม่ได้ ไม่ดันจนจอล้น
