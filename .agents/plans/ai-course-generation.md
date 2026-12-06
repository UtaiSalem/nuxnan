# แผน: สร้างรายวิชา · บทเรียน · ข้อสอบ ด้วย AI

> สถานะ: **วางแผน — ยังไม่เริ่มเขียนโค้ด** (2026-11-13) · รอเจ้าของเคาะ "การตัดสินใจที่ต้องเคาะ" ด้านล่างก่อน

## 1. สภาพปัจจุบัน (สำรวจแล้ว)

- **ยังไม่มี LLM ในระบบเลย** — ไม่มี SDK, ไม่มี key ใน `.env.example` · ที่มีคือ `useRichText.ts` ล้างสีของเนื้อหาที่ครู paste มาจาก Gemini/ChatGPT
  → แปลว่าครู**ใช้ AI ภายนอกอยู่แล้ว** แล้วก๊อปมาวาง — ฟีเจอร์นี้คือการเอาขั้นตอนนั้นเข้ามาในระบบ
- **มีท่อ "พรีวิว → ครูแก้ → บันทึก" อยู่แล้ว 2 ท่อ** ที่ AI ใช้ต่อได้เลย:
  | ท่อ | Backend | รูปข้อมูลขาเข้า | หน้าจอ |
  |---|---|---|---|
  | บทเรียนจาก .docx | `LessonImportService::preview(html)` → `commit()` (`LessonImportController`) | HTML ก้อนเดียว → แตกเป็น lesson + topics ≤10, ล้าง HTML ให้แล้ว | `ui/pages/Learn/Courses/[id]/lessons/import.vue` |
  | ข้อสอบจาก xlsx | `QuestionImportService::validateRows()` · `QuestionImportController::importResponse` รับ `rows[]` JSON (text, options 2–6, correct index, points, explanation) | rows ≤200 | หน้า import ข้อสอบของ lesson และของ quiz |
- สร้างรายวิชา: `CourseController::store` (มีเกณฑ์แต้มขั้นต่ำก่อนสร้าง) · queue `database` + worker `--queue=default` รันอยู่แล้ว

**ข้อสรุปหลัก:** AI = "แหล่งข้อมูลขาเข้าแหล่งที่ 3" ที่ผลิตข้อมูล**รูปเดียวกับไฟล์ import** แล้วส่งเข้าพรีวิวเดิม
ไม่ต้องสร้าง flow บันทึกใหม่ ได้การล้าง HTML + validation + จอแก้ไขของเดิมมาฟรี และ**ครูต้องตรวจก่อนบันทึกเสมอ**

## 2. สถาปัตยกรรม

```
ครูกรอกโจทย์ (หน้า UI)
  → POST /ai/generations  {type, course_id, lesson_id?, params}
  → สร้างแถว ai_generations (status=queued) + เช็คโควตา → dispatch GenerateContentJob (queue: ai)
  → Job เรียก Claude API (PHP SDK, ฝั่ง server เท่านั้น — key ไม่ออก browser)
       ใช้ structured outputs (output_config.format = JSON schema) ให้ได้ JSON ตรงสเปคทุกครั้ง
  → ผล JSON → แปลงเป็นรูปของท่อ import → เก็บใน ai_generations.output (status=done)
  → UI poll GET /ai/generations/{id} (หรือ push ผ่าน Reverb ภายหลัง)
  → แสดงในจอพรีวิวเดิม → ครูแก้ → กดบันทึกผ่าน endpoint import เดิม
```

- **ทำไมเป็น Job ไม่ใช่ request ตรง:** บทเรียน 1 บทอาจใช้ 30–120 วินาที เกิน timeout ของ Apache/PHP · Job retry ได้ · นับ token/ค่าใช้จ่ายได้ที่เดียว
- **queue แยก `ai`** เพื่อไม่ให้งาน AI ที่ช้าไปบังแต้ม/gamification ในคิว `default` → ต้องเพิ่ม worker `--queue=ai,default` หรือ worker ตัวที่สอง (อัพเดท CLAUDE.md ส่วนคำสั่ง) · ⚠️ `--timeout` ต้อง > เวลาเรียก API และ < `retry_after` ของ connection → ตั้ง connection แยกที่ `retry_after` สูงกว่า
- **ไม่ใช้ agent/tool use** — งานนี้คือ "สร้างข้อมูลตามโครง" เรียกครั้งเดียวต่อชิ้น (single call + structured output) ง่ายและคุมค่าใช้จ่ายได้
- ก่อนเขียนโค้ดต้องดึงเอกสาร PHP SDK ตัวจริง (ชื่อแพ็กเกจ composer, ชื่อ class, รูปพารามิเตอร์ camelCase) — **ห้ามเดา**

### ตารางใหม่ `ai_generations` (migration — ตามกติกา DB changes as migration)
`id, user_id, course_id, lesson_id?, type (course_outline|lesson|questions|quiz), params json, status (queued|running|done|failed|refused), output json?, error?, model, input_tokens, output_tokens, cost_usd decimal, consumed_at? (ตอนครูกดบันทึกจริง), created_ids json?, timestamps`
→ ใช้ทำ: โควตา, ดูค่าใช้จ่าย, audit ว่าเนื้อหาไหนมาจาก AI, วัดอัตรา "สร้างแล้วเอาไปใช้จริง"

### กันพัง / ความปลอดภัย
- `stop_reason`: `refusal` → status=refused + ข้อความไทยบอกครู · `max_tokens` → failed (อย่าส่ง JSON ครึ่งก้อนเข้าพรีวิว)
- ผล HTML ของบทเรียน**ต้องผ่าน `LessonImportService::preview()`** (ตัวล้าง HTML) เสมอ — ห้าม bypass
- ห้าม AI ใส่ YouTube URL/ลิงก์/รูป (มั่วลิงก์ได้) → schema ไม่มีช่องนี้ และล้างทิ้งอีกชั้น
- **ไม่ส่งข้อมูลนักเรียนไป AI เด็ดขาด** — ส่งเฉพาะชื่อวิชา/ระดับชั้น/เนื้อหาบทเรียนที่ครูเขียน
- ทุกชิ้นที่สร้างบันทึกเป็น **draft** เป็นค่าเริ่มต้น + ป้าย "สร้างด้วย AI — ตรวจความถูกต้องก่อนเผยแพร่"
- สิทธิ์: `Gate::authorize('manage', $course)` แบบเดียวกับ import · feature flag `ai.enabled` (แบบ `economy.p2p_transfers_enabled`) + `NUXT_PUBLIC_AI_ENABLED` ฝั่ง UI
- rate limit: โควตาต่อผู้ใช้/ต่อวัน + ต่อโรงเรียน/ต่อเดือน (ค่าใน config) · throttle middleware บน POST

## 3. แผนงานเป็นเฟส (เรียงตามคุ้มค่า/ความเสี่ยงต่ำก่อน)

### เฟส 0 — ฐานราก (backend ล้วน)
1. ติดตั้ง Anthropic PHP SDK (composer) + `config/services.php` (`anthropic.key`, `anthropic.model`) + `config/ai.php` (flag, โควตา, ราคา/token สำหรับคำนวณ cost)
2. migration `ai_generations` + model `AiGeneration`
3. `app/Services/Ai/ClaudeClient.php` — ห่อการเรียก: structured output, จัดการ refusal/max_tokens, คืน usage
4. `GenerateContentJob` + `AiGenerationController` (store / show) + route `routes/learn/ai.php`
5. เทสต์: mock client (ห้ามยิง API จริงในเทสต์) · รันบน MySQL (`-c phpunit.mysql.xml`)
- **เกณฑ์ผ่าน:** สร้าง generation แบบ fake ได้ครบวงจร queued→done, โควตาเต็มได้ 429, flag ปิดได้ 404/403

### เฟส 1 — ข้อสอบจากบทเรียน ⭐ เริ่มที่นี่
ขอบเขตเล็กสุด คุ้มสุด (ครูเสียเวลาออกข้อสอบมากที่สุด) และมีเนื้อหาจริงให้ AI อ้างอิง → มั่วน้อย
- ขาเข้า: `lesson_id` (ระบบดึง content + topics เอง), จำนวนข้อ (5–30), ความยาก (ง่าย/กลาง/ยาก/คละ), จำนวนตัวเลือก (4 ค่าเริ่มต้น, 2–6), คะแนนต่อข้อ
- schema ขาออก = `rows[]` เดียวกับ `importResponse` (`text, options[], correct, points, explanation`) → ผ่าน `validateRows()` เดิม
- prompt: ภาษาไทย, ถามเฉพาะสิ่งที่อยู่ในเนื้อหา, ตัวเลือกหลอกต้องสมเหตุสมผล, ถูกข้อเดียว, ห้าม "ถูกทุกข้อ/ผิดทุกข้อ", กระจายตำแหน่งข้อถูก (ตรวจซ้ำฝั่ง server แล้ว shuffle ถ้าเอียง)
- UI: ปุ่ม "สร้างข้อสอบด้วย AI" ในหน้า import ข้อสอบของบทเรียน → ผลไปลงตารางพรีวิวเดิม → ครูลบ/แก้ข้อ → บันทึก (append-only ตามของเดิม)
- ⚠️ คะแนน: validation ของ import รับ `points` เป็น integer แต่ข้อสอบรองรับ 0.5 แล้ว (ดู memory quiz half-point) — ตัดสินว่าจะขยายหรือคง int
- **เกณฑ์ผ่าน:** บทเรียนจริง 3 บท × 10 ข้อ ครูตรวจแล้ว ≥80% ใช้ได้โดยแก้ไม่เกินเล็กน้อย

### เฟส 2 — แบบทดสอบรวม (CourseQuiz) จากหลายบทเรียน
- เลือกบทเรียน 1..n → AI กระจายข้อตามสัดส่วน → ลงพรีวิวของ quiz import เดิม (`/courses/{course}/quizzes/{quiz}/questions/import`)
- เนื้อหาหลายบทยาว → ใช้ prompt caching กับก้อนเนื้อหา (ถ้าสร้างซ้ำ/เพิ่มข้อ)

### เฟส 3 — ร่างบทเรียน
- ขาเข้า: ชื่อบท, ระดับชั้น, จุดประสงค์การเรียนรู้, ความยาว (สั้น/กลาง/ยาว), จำนวนหัวข้อย่อย (≤10), ตัวเลือก "แนบเอกสารอ้างอิง" (ข้อความ/PDF — เฟสหลัง)
- schema ขาออก: `{title, description, intro_html, topics:[{title, html}]}` → ประกอบเป็น HTML (h1/h2 ตามรูปแบบที่ `preview()` แตกหัวข้อ) → `LessonImportService::preview()` → ได้ `import_id` → **เปิดหน้า `lessons/import.vue` เดิม** ในโหมดพรีวิว → `commit()` เป็น draft
- HTML ที่อนุญาต: p, h3, ul/ol/li, strong/em, table, blockquote — ให้ตรงกับที่ TipTap + ตัวล้าง HTML รองรับ (ตรวจรายการ tag ใน LessonImportService ก่อนเขียนสเปค)

### เฟส 4 — โครงรายวิชาทั้งวิชา
- ขาเข้า: ชื่อวิชา, ระดับชั้น, ภาคเรียน, ชั่วโมง/สัปดาห์, จำนวนบท, (ตัวเลือก) มาตรฐาน/ตัวชี้วัดที่ครูวางเอง
- ขาออก: คำอธิบายรายวิชา + รายการบท (ชื่อ, จุดประสงค์, หัวข้อย่อย) → จอแก้โครงแบบลากเรียงได้
- กดยืนยัน → สร้างวิชาผ่าน logic เดิมของ `CourseController::store` (เคารพเกณฑ์แต้ม) + สร้าง lesson ว่างเป็น draft → เลือกบทที่จะ "สร้างเนื้อหาด้วย AI" ทีละบท/ทั้งหมด (dispatch เฟส 3 หลาย job, แสดงความคืบหน้า)
- ⚠️ อย่าให้ AI อ้างรหัสตัวชี้วัดหลักสูตรแกนกลางเอง (มั่วรหัสได้) — ให้ครูใส่เอง หรือทำตารางตัวชี้วัดในระบบภายหลัง

### เฟส 5 — ตัวช่วยในตัวแก้ไข (ทำเมื่อเฟสก่อนนิ่ง)
- ใน TipTap: เลือกข้อความ → "เขียนให้ง่ายขึ้น / ขยายความ / สรุป / ทำเป็นตาราง"
- ในตารางพรีวิวข้อสอบ: "สร้างข้อนี้ใหม่" ทีละข้อ
- ตัวนี้เหมาะกับ streaming (ข้อความสั้น ตอบไว) — endpoint SSE แยก

## 4. Frontend (ทุกเฟส)
- เรียกผ่าน `useApi` เท่านั้น (error shape = `err.data`) · composable ใหม่ `useAiGeneration.ts` (start, poll ทุก 2–3 วิ, cancel, timeout)
- สถานะระหว่างรอ: ขั้นตอน + เวลาโดยประมาณ, ปิดหน้าได้แล้วกลับมาดูต่อ (generation เก็บใน DB)
- **mobile-first** ตามนโยบาย · ฟอร์มโจทย์ใช้ hopeui-port เป็นต้นแบบ · touch target 44px · ตารางพรีวิวอยู่ใน `overflow-x-auto`
- แสดงโควตาที่เหลือ + ป้ายเตือน "ตรวจก่อนเผยแพร่"

## 5. ค่าใช้จ่ายโดยประมาณ (ต่อ 1 ชิ้น, ราคา API ณ 2026-11)
| งาน | token ขาเข้า/ขาออก โดยประมาณ | Opus 5.5 ($4/$20 ต่อ 1M) | Sonnet 5.5 ($2/$10) | Haiku 5.5 ($0.10/$0.50) |
|---|---|---|---|---|
| ข้อสอบ 20 ข้อจาก 1 บท | 5K / 5K | ~$0.12 | ~$0.06 | ~$0.003 |
| ร่างบทเรียน 1 บท | 1K / 8K | ~$0.17 | ~$0.08 | ~$0.004 |
| โครงวิชา | 1K / 3K | ~$0.06 | ~$0.03 | ~$0.002 |
(ยังไม่รวม thinking token — วัดจริงจาก `usage` ใน `ai_generations` หลังเฟส 1)

## 6. การตัดสินใจที่ต้องเคาะ (เจ้าของโปรเจค)
1. **ผู้ให้บริการ AI** — แผนนี้เขียนบน Claude API (key ฝั่ง server) · ยืนยันหรือจะใช้เจ้าอื่น
2. **รุ่นโมเดล** — คุณภาพภาษาไทย vs ค่าใช้จ่าย (ตารางข้อ 5) · อาจแยกรุ่นต่องาน (ข้อสอบ/บทเรียนรุ่นใหญ่, ตัวช่วยในตัวแก้ไขรุ่นเล็ก)
3. **ใครจ่าย** — แพลตฟอร์มจ่ายฟรีมีโควตา / ตัดแต้ม (PP) ต่อครั้ง / เฉพาะโรงเรียนที่จ่ายแพ็กเกจ (ผูกกับ school-tier monetization)
4. **โควตาเริ่มต้น** — เช่น 20 ครั้ง/ครู/วัน, งบ $X/โรงเรียน/เดือน
5. **เริ่มเฟสไหน** — แนะนำเฟส 0 + 1 (ข้อสอบจากบทเรียน) เป็นก้อนแรก
6. คะแนนข้อสอบจาก AI: คง integer หรือรองรับ 0.5
7. การยินยอม/นโยบาย: แจ้งครูว่าเนื้อหาบทเรียนถูกส่งไปประมวลผลภายนอก (ข้อความในหน้าจอ + นโยบายความเป็นส่วนตัว)

## 7. ความเสี่ยงหลัก
| ความเสี่ยง | ทางกัน |
|---|---|
| เนื้อหา/เฉลยผิด (hallucination) | ยึดเนื้อหาบทเรียนเป็นแหล่งอ้างอิง (เฟส 1–2 ก่อน), บันทึกเป็น draft, ครูตรวจในพรีวิวเสมอ |
| ค่าใช้จ่ายบานปลาย | โควตา + flag + บันทึก cost ทุกครั้ง + max_tokens ต่องาน |
| worker ไม่รัน → งานค้างเงียบ | status `queued` เกิน N นาทีให้ UI แจ้ง "ระบบประมวลผลไม่ทำงาน" + ใส่ใน CLAUDE.md |
| HTML อันตรายจากผล AI | บังคับผ่านตัวล้างของ LessonImportService |
| JSON ไม่ครบ | structured outputs + เช็ค stop_reason + validateRows เดิม |
