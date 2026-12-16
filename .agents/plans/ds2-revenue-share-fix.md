# DS2 — แก้ default RevenueSharePolicy ที่ค้างค่าผิด (แผนหลังที่ประชุม Claude + Codex + agy, 2026-12-16)

> สถานะ: **แผนยังไม่ implement** — รอ user อนุมัติก่อนลงมือ (ตามคำสั่ง "แค่บันทึกไว้ในเอกสารก่อน ยังไม่ต้องแก้โค้ด")
> อ้างอิง: `.agents/school-tier-monetization.md` §4b DS2, §5b ข้อ 5

## สรุปบั๊ก

Default revenue-share policy (`scope_type=platform`, `scope_id=null`) ในฐานข้อมูล dev (`nuxnan_nuxnan_db`) เป็น
`student 70.00 / course 20.00 / academy 0.00 / platform 10.00` แทนที่จะเป็น `60/25/10/5` ตามมติที่ user ล็อคไว้ 2026-07-24
→ ถ้ามีแคมเปญโฆษณาระดับ course/academy เกิดขึ้นตอนนี้ **โรงเรียนจะได้ 0% ไม่ใช่ 10%**

## Root cause ที่แท้จริง (แก้ไขจากที่ Claude เข้าใจผิดตอนแรก — agy เป็นคนเจอ, ยืนยันด้วย query จริงแล้ว)

ไฟล์ `2026_07_18_220000_seed_default_revenue_share_policy.php` ไม่ได้ถูก "แก้เนื้อหาในชื่อไฟล์เดิม" ตามที่ Claude เข้าใจตอนแรก
แต่เป็นการ **rename พร้อมแก้เนื้อหาในคอมมิตเดียว** (`665fb1c4`, 76% similarity):
- ไฟล์เดิมชื่อ `2026_07_18_200002_seed_default_revenue_share_policy.php` (สร้างใน `4ae16ddf`, เนื้อหา `70/20/0/10`)
- ถูก rename → `2026_07_18_220000_seed_default_revenue_share_policy.php` พร้อมแก้เนื้อหาเป็น `60/25/10/5` ในคอมมิตเดียวกัน (`665fb1c4`)

ตาราง `migrations` จริง (ตรวจด้วย tinker 2026-12-16) มีทั้งสองแถว:
```
id=559  2026_07_18_200002_seed_default_revenue_share_policy   batch=101   (รันจริง ก่อน rename, insert 70/20/0/10)
id=571  2026_07_18_220000_seed_default_revenue_share_policy   batch=107   (รันทีหลัง หลัง rename, แต่ exists()-guard เจอแถวเดิมจาก 200002 แล้ว เลย no-op เงียบๆ)
```
→ Laravel ไม่รู้จักการ rename ไฟล์ migration ถือเป็นไฟล์ใหม่คนละตัว ทั้งสองแถวจึงถูกบันทึกว่า "Ran" พร้อมกัน แถวเก่า (`200002`, ค่าผิด) ชนะเพราะรันก่อน

## สิ่งที่ตรวจยืนยันแล้ว (ไม่ต้องตรวจซ้ำ)
- ไม่มีจุดไหน hardcode `RevenueSharePolicy::find(1)` — ทุกจุดอ้างผ่าน resolver/route-model-binding/`policy_id` ใน metadata (Codex + agy ตรวจตรงกัน)
- `php artisan migrate:status` บน dev: **0 pending** (ล่าสุด `2026_12_10_000000_add_late_pp_fine_to_course_quizzes`, batch 144) — data-fix migration ใหม่ไม่ชนกับอะไรที่ค้างอยู่
- `campaign_delivery_events` = 0 แถว, `adverts` scope course/academy = 0 แถว — ยังไม่เคยมีการจ่ายเงินจริงอิงกับ policy ที่ผิดนี้ (บน dev DB เท่านั้น — ห้ามสรุปว่า staging/prod เหมือนกัน)

## บั๊ก/gap เพิ่มเติมที่พบระหว่างวิจารณ์แผน (agy เจอ, Codex ยืนยันบางส่วน) — **นอกเหนือจาก DB row**

1. **Admin UI ไม่รองรับ `academy_pct` เลย** — `ui/pages/PlearndAdmin/revenue-share-policies.vue` + `ui/composables/useRevenueSharePolicies.ts` ไม่มีช่องกรอก `academy_pct`, ยัง hardcode default `70/20/10`
   → ถ้าแก้ DB เป็น `60/25/10/5` แล้ว แอดมินเปิดหน้า Edit จะเห็นผลรวมผิด (`60+25+5=90`) กดบันทึกไม่ผ่าน, หน้า Create จะโดน validation reject เพราะ `StoreRevenueSharePolicyRequest` บังคับ `academy_pct required` แต่ฟอร์มไม่มีช่องให้กรอก
2. **`RevenueSharePolicyController::store()` hardcode `version => 1` เสมอ** ไม่ increment ตาม scope เดิมที่มีอยู่แล้ว (สร้างซ้ำ scope เดียวกันจะได้ `version=1` สองแถว ชนกัน) — `update()` ต่างหากที่ mutate แถวเดิม + `version+1`
   → แผนเดิมที่ Claude ร่างไว้ "เข้าใจผิดว่า admin API เป็น append-only version ที่ปลอดภัยอยู่แล้ว" ต้องแก้ความเข้าใจตรงนี้
3. **`RevenueSharePolicyResolver::resolve()` ไม่มี tiebreaker และตารางไม่มี unique constraint** บน `(scope_type, scope_id, version)` — ถ้าเกิด version ซ้ำ (เช่นจาก bug ข้อ 2) ผลลัพธ์ที่ resolver คืนจะไม่แน่นอน (`orderByDesc('version')->first()` เท่านั้น ไม่มี `orderByDesc('id')` เสริม)
4. **เทสต์ที่มีอยู่จับบั๊กนี้ไม่ได้โดยธรรมชาติ** — `tests/Concerns/SeedsDefaultRevenueSharePolicy.php` seed ค่า `60/25/10/5` ตรงๆ เอง (ไม่ได้พึ่ง migration) จึงปิดบังบั๊กนี้ไว้ตลอด; ต้องมี test แยกที่จำลอง "DB ค้างค่า legacy" โดยเฉพาะ

## มติร่วมจากที่ประชุม (Claude + Codex + agy เห็นตรงกัน) — ปฏิเสธทั้ง Option A และ B แบบตรงๆ

**เลือก Option C — Conditional repair, idempotent ทุก env:**

```
ถ้าแถว scope=platform, scope_id=null, version=1 ยังมีค่าตรงกับ legacy seed เป๊ะ (70.00/20.00/0.00/10.00)
  และไม่มี CampaignDeliveryEvent ใดอ้างอิง policy_id นี้ผ่าน metadata:
    → UPDATE ในที่เดิมเป็น 60.00/25.00/10.00/5.00 (ใส่ marker ใน notes ระบุว่าถูกแก้โดย migration ไหน วันที่เท่าไหร่)
ถ้ามี CampaignDeliveryEvent อ้างอิงอยู่แล้ว (กันไว้สำหรับ staging/prod ที่อาจมีข้อมูลจริง):
    → ปิด effective_to = now() ของแถวเดิม แล้ว INSERT แถวใหม่ version = (max(version)+1) ด้วยค่า 60/25/10/5
ถ้าแถวไม่ตรงกับ legacy seed ที่คาดไว้ (เช่นแอดมินเคยแก้เองแล้ว เป็นค่าอื่น):
    → ไม่แตะอะไร (no-op) — log ด้วย note ว่า "ข้ามเพราะพบค่าที่ต่างจาก legacy baseline"
ถ้าไม่มีแถวนี้เลย (fresh DB ที่ seed ถูกตั้งแต่แรกเป็น 60/25/10/5):
    → no-op โดยธรรมชาติ (เงื่อนไขแรกไม่ match)
```

**ทำไมไม่เอา Option A (insert version=2 แบบไม่มีเงื่อนไข):**
- ทำให้เทสต์พังบน SQLite `RefreshDatabase` — migration เดิมสร้าง v1 (60/25/10/5 อยู่แล้วบน fresh schema) ซ้อนกับ v2 ใหม่จาก migration แก้บั๊ก → ได้ 2 แถวซ้ำโดยไม่จำเป็นบน fresh install
- `RevenueSharePolicyResolverTest.php` มีเทสต์ที่สร้าง version=2 เองเพื่อทดสอบ "ผลรวมไม่ครบ 100 ต้อง throw" — resolver ไม่มี tiebreaker บน id จึงเสี่ยงชนกับ version ใหม่ที่ migration เราจะ insert

**ทำไมไม่เอา Option B (update ตรงๆ แบบไม่มีเงื่อนไข):**
- ไม่ปลอดภัยถ้า env นั้นมี `CampaignDeliveryEvent` อ้างอิง policy_id นี้อยู่แล้วจริง (ไม่ใช่กรณี dev ตอนนี้ แต่ dev snapshot ไม่ใช่หลักฐานสำหรับ staging/prod)
- ไม่มีการยืนยันว่าค่าปัจจุบันตรงกับ legacy baseline ก่อนเขียนทับ — เสี่ยงทับค่าที่แอดมินตั้งเองไว้โดยไม่รู้ตัว

## down() ที่ปลอดภัย
- ต้อง revert เฉพาะกรณีที่ migration ตัวนี้เป็นคนแก้จริง (เช็คจาก marker ใน `notes` ที่ migration ใส่ไว้ตอน up() ไม่ใช่เช็คแค่ `version=1`) — ป้องกัน down() บน fresh DB ที่ไม่เคยมีบั๊กนี้ไปทำให้ข้อมูลที่ถูกต้องอยู่แล้วพังย้อนหลัง

## สิ่งที่ต้องทำคู่กับ data-fix migration (ถ้าจะปิดเคสนี้ให้ครบ ไม่ใช่แค่แก้แถวเดียว)
1. Data-fix migration ตามตัวเลือก C ข้างต้น (ของหลัก)
2. Feature test ใหม่จำลอง "DB ค้างค่า legacy 70/20/0/10" แล้ว assert migration แก้เป็น 60/25/10/5 ถูกต้อง + no-op เมื่อ DB สะอาดอยู่แล้ว + no-op เมื่อแอดมินแก้เองไว้แล้ว + revert-check ของ `down()`
3. แก้ `ui/pages/PlearndAdmin/revenue-share-policies.vue` + `useRevenueSharePolicies.ts` ให้มีช่อง `academy_pct` และ default ที่ตรงกับ backend (ไม่งั้นแอดมินแก้ policy ผ่านหน้าเว็บไม่ได้เลยหลังแก้ DB)
4. แก้ `RevenueSharePolicyController::store()` ให้ increment version ตาม scope เดิมแทนที่จะ hardcode `version=1` เสมอ (กันชนกับ scope ที่มีอยู่แล้ว)
5. เพิ่ม `orderByDesc('id')` เป็น tiebreaker รองใน `RevenueSharePolicyResolver::resolve()` + พิจารณาเพิ่ม unique index บน `(scope_type, scope_id, version)`
6. CI/git guard: ห้าม `M`/`R` (modify/rename) ไฟล์ migration ที่เคย merge เข้า main แล้ว — ป้องกันเหตุการณ์แบบนี้ซ้ำ (ประวัติ git ของ repo นี้มีการแก้ไฟล์ migration เดิมไปแล้ว >25 ไฟล์ ไม่ใช่กรณีเดียว)
7. หลังแก้ data แล้ว verify ด้วยแคมเปญทดสอบจริง scope=course และ scope=academy (ไม่ใช่แค่ unit test) เพราะ pipeline นี้ยังไม่เคยมี row จริงเลย

## Known risk ที่ยังไม่ได้แก้ในแผนนี้ (ยกเป็น follow-up แยก ไม่บล็อก DS2)
- `RewardDistributionService::distribute()` resolve policy ที่ "เวลาจ่ายจริง" ไม่ใช่ตอนสร้างแคมเปญ — ถ้ามีแคมเปญที่เริ่มก่อน cutover แล้วมาจ่ายทีหลัง cutover จะได้ policy ใหม่ (ไม่ใช่ policy ตอนสร้าง) ยอมรับได้เพราะยังไม่มีแคมเปญจริงเลย แต่ควรรู้ไว้
- Drift บน environment อื่น (staging/prod ถ้ามี) อาจมีอาการเดียวกัน + แถว orphan `200002` ค้างในตาราง `migrations` — ต้อง re-run การตรวจนี้แยกต่างหากก่อน deploy จริง ห้ามสมมติว่า dev DB ตรงกับที่อื่น

## หลักฐานที่ประชุม
- ร่างแผนเริ่มต้น: `C:/Users/Bhupha/AppData/Local/Temp/claude/s/466614574607/scratchpad/ds2-revenue-share-fix-plan.md`
- Codex critique เต็ม (`codex exec -s read-only`, model `gpt-6.1-sol`): `.agents/codex-ds2-critique.log`
- agy critique เต็ม (`agy --mode plan`, model `gemini-4-neon-high`): brain session `0e546510-a7b1-4baa-8482-0a61d6ac6ff8` (`--mode plan` ไม่ print คำตอบลง stdout จริงๆ — ต้องไปอ่านจาก transcript ของ brain session) คัดลอกคำตอบจริงไว้ที่ `.agents/agy-ds2-critique.json`
- ทั้งสองไม่ได้แก้ไฟล์/รัน migration ใดๆ — เป็นโหมด read-only/plan ล้วน ตรวจแล้วว่า `git status` สะอาดหลังรันทั้งคู่

## ขั้นต่อไป (รอ user)
แผนนี้ยังไม่ implement ตามคำสั่ง — รอ user ตัดสินใจว่าจะให้เริ่มเขียน migration + test ตามแผน C เลย หรือต้องการวิจารณ์เพิ่มรอบใดก่อน

---

# บันทึกการประชุมรอบปิดข้อตกลง (2026-12-16, Claude เป็นประธาน)

ผู้เข้าร่วม: Claude (ประธาน/ผู้ตรวจ) · Codex `gpt-6.1-sol` (read-only) · agy `gemini-4-neon-high` (plan mode)
Claude ตรวจโค้ดยืนยันข้ออ้างของทั้งสองเองแล้ว (resolver, controller store/update, split, trait เทสต์)

## ข้อตกลงที่ปิดแล้ว (ทั้งสามเห็นตรงกัน)

- **ตกลงว่า** แก้ด้วย data-fix migration แบบ **conditional** เท่านั้น: แตะเฉพาะแถวที่ค่าตรงกับ legacy seed เป๊ะ `70.00/20.00/0.00/10.00` เท่านั้น
- **ตกลงว่า** DB ที่ถูกอยู่แล้ว (`60/25/10/5`) หรือที่แอดมินเคยแก้เองเป็นค่าอื่น → **no-op** ไม่แตะ
- **ตกลงว่า** ห้าม hardcode `version = 2` — ต้องใช้ `max(version) + 1` ของ scope นั้น
- **ตกลงว่า** `down()` ต้องผูกกับ marker ที่ migration เขียนไว้เองใน `notes` เท่านั้น · up() ที่ no-op ต้องได้ down() ที่ no-op ด้วย · ถ้ามีการแก้ทับทีหลังหรือมี delivery event อ้างอิง → down() ต้องปฏิเสธ ไม่ใช่ลบ
- **ตกลงว่า** ทุกขั้นอยู่ใน transaction เดียว และปิดแถวเก่า/เปิดแถวใหม่ที่ timestamp เดียวกัน (ไม่ให้มีช่วงที่ resolver หาไม่เจอ)
- **ตกลงว่า** ต้องมีเทสต์ใหม่เฉพาะ migration นี้ ครอบ 5 เคส: legacy→แก้ถูก · fresh (ถูกอยู่แล้ว) no-op · แอดมินแก้เอง no-op · `down()` · ขอบเขตเวลา `effective_from/effective_to`
  (เทสต์เดิมจับไม่ได้เพราะ trait `SeedsDefaultRevenueSharePolicy` seed `60/25/10/5` เองอยู่แล้ว)
- **ตกลงว่า** ตัวเลขที่ใช้ตรวจ E2E ต้องเป็น gross = **100** พอดี (ต่ำกว่านั้น `split()` ปัดลงแล้วเศษตกไปที่ platform จะอ่านผลไม่ชัด)
- **ตกลงว่า** `migrate:status` บน dev (0 pending) และ `campaign_delivery_events` = 0 **ไม่ใช่หลักฐานของ staging/prod** ต้องตรวจซ้ำที่ปลายทางก่อน deploy

## ข้อค้นพบเพิ่มของ Claude ระหว่างปิดประชุม

- `RevenueSharePolicyController::update()` **mutate แถวเดิมในที่** แล้ว `version + 1` → ระบบนี้**ไม่เคยมี audit trail จริง**อยู่แล้ว
  → ข้อโต้แย้งของ Codex ที่ว่า "ต้อง close+insert เพื่อรักษาประวัติ" อ่อนลง เพราะประวัติถูกทับได้อยู่แล้วทุกครั้งที่แอดมินกดบันทึก
- `resolve()` ยืนยันแล้วว่ามีแค่ `orderByDesc('version')->first()` ไม่มี tiebreaker บน `id` จริง (agy ถูก)
- `split()` floor ทุกขา แล้วเศษทั้งหมดตกที่ platform จริง (Codex ถูก)

## ประเด็นที่ยังไม่ปิด — ต้องให้เจ้าของโปรเจคเคาะ

**D1 — วิธีซ่อมเมื่อเจอแถว legacy ที่ยังไม่เคยถูกใช้จ่ายจริง**
- agy/แผนเดิม: `UPDATE` ในที่เดิม (แถวเดียว สะอาด แต่ทับค่าเก่าหาย)
- Codex: ปิดแถวเก่า + insert แถวใหม่ `max(version)+1` **เสมอ** ไม่ว่าจะเคยถูกใช้หรือไม่ (เก็บร่องรอยไว้ แต่ได้ 2 แถวบน dev)
- (กรณี "เคยถูกใช้จ่ายจริง" ทั้งสองเห็นตรงกันว่าต้อง close+insert อยู่แล้ว — ไม่ใช่ประเด็น)

**D2 — ขอบเขต DS2 ว่ารวมงานพ่วงข้อไหนบ้าง** (ข้อ 1 = ของหลัก, ข้อ 2 = เทสต์ ปิดแล้วว่าต้องมี)
- ข้อ 3 Admin UI `academy_pct` — agy เสนอแยกเป็น ticket ใหม่, แต่ถ้าไม่แก้ **แอดมินจะแก้ policy ผ่านหน้าเว็บไม่ได้เลยหลัง data-fix** (ผลรวมโชว์ 90 ปุ่ม Save ล็อก)
- ข้อ 4 `store()` increment version ตาม scope
- ข้อ 5 tiebreaker `orderByDesc('id')` + unique index `(scope_type, scope_id, version)`
- ข้อ 6 CI guard ห้ามแก้/rename migration ที่ merge แล้ว
- ข้อ 7 ตรวจ E2E ด้วยแคมเปญจริง scope=course/academy

**D3 — ปลายทาง deploy**
ตอนนี้มี staging/prod ที่รัน DB ชุดนี้อยู่จริงไหม — ถ้ามี ต้องเพิ่มขั้น "ตรวจแถว policy + `campaign_delivery_events` ที่ปลายทาง" ก่อน deploy และกันเคส "เคยถูกใช้จ่ายจริง" แบบจริงจัง · ถ้ายังไม่มี (dev เครื่องเดียว) เคสนั้นเป็นแค่โค้ดกันเหนียว

## ✅ มติเจ้าของโปรเจค (2026-12-16) — ปิดครบทุกประเด็น

- **D1 = UPDATE ในที่เดิม (ข้อเสนอ agy)** — เมื่อเจอแถว legacy ที่ยังไม่เคยถูกใช้จ่ายจริง ให้แก้ในที่เดิมเป็น `60/25/10/5` พร้อม marker ใน `notes`
  (สาขา close+insert ยังต้องเขียนไว้เป็นโค้ดกันเหนียวสำหรับกรณีมี delivery event อ้างอิง แต่จะไม่ถูกใช้บน dev)
- **D2 = รวมงานพ่วงทั้งหมด** ข้อ 1–7 อยู่ในขอบเขต DS2 รอบนี้ (migration, เทสต์, Admin UI `academy_pct`, `store()` increment version, tiebreaker + unique index, CI guard, E2E จริง)
- **D3 = มีแค่ dev เครื่องนี้** ไม่มี staging/prod → ไม่ต้องเพิ่มขั้นตรวจปลายทาง, เคส "เคยถูกใช้จ่ายจริง" เป็นโค้ดกันเหนียวล้วน

**สถานะ: ปิดประชุมแล้ว พร้อมแตก shard แบ่งงาน**
