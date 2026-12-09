# P1-i2 — ใช้คำศัพท์กลางในมุมครู (แก้ข้อความอย่างเดียว)

แผน: `.agents/plans/student-learning-ux.md` ข้อ 4 (ตารางคำศัพท์) · ต่อจาก P1-i (#86) ที่แก้มุมนักเรียนไปแล้ว
ปัญหาที่แก้: ครูสร้าง "แบบฝึกหัด" แต่นักเรียนเห็นเป็น "งาน" · ครูสร้าง "แบบทดสอบ" แต่นักเรียนเห็นเป็น "ข้อสอบ"

## ขอบเขต
- แก้**เฉพาะสตริงในตารางด้านล่าง** — ห้ามแก้ logic, class, โครง template, ชื่อตัวแปร, คอมเมนต์ · ห้ามแตะ api/
- ทุกการแก้เป็นการแทนข้อความ**ภายในบรรทัดเดิม** → จำนวนบรรทัดเพิ่ม = ลบ ทุกไฟล์
- คำที่ห้ามแตะ: "ภาระงานสอน" (ตารางสอน), "ปิดรับสมัคร"/"เปิดรับสมัคร" (การสมัครรายวิชา), "เสร็จสิ้น" นอกโดเมนเรียน · "เรียนจบแล้ว" ที่ ProgressList.vue บรรทัด 613 (การ์ดสถิติจำนวนคนเรียนจบรายวิชา) ห้ามแตะ — แก้เฉพาะบรรทัด 1337
- ไฟล์อยู่ใต้ `C:\wamp64\www\nuxnan\.claude\worktrees\sweet-saha-d8ec27\ui\` · เลขบรรทัดคือของ commit `02f0a79a`
- คอลัมน์ "เดิม" คือ substring ที่ต้องหาในบรรทัดนั้น · ถ้าบรรทัดเดียวมีหลายตำแหน่ง ให้แทน**ทุกตำแหน่งในบรรทัดนั้น** (ระบุด้วย `×2`)

ศัพท์: `assignments` → **งาน** · `course_quizzes` → **ข้อสอบ** · คำถามของบทเรียน → **แบบทดสอบท้ายบท** ·
`start_date` → **เปิดให้ทำ** · `end_date` → **กำหนดส่ง** · `time_limit` → **เวลาแนะนำ**

## ตารางแทนที่

<!-- TABLE-START -->
| ไฟล์ | บรรทัด | เดิม | ใหม่ |
|---|---|---|---|
| components/learn/course/quiz/QuizCreateModal.vue | 114 | `คัดลอกแบบทดสอบ` | `คัดลอกข้อสอบ` |
| components/learn/course/quiz/QuizCreateModal.vue | 117 | `ชื่อแบบทดสอบใหม่` | `ชื่อข้อสอบใหม่` |
| components/learn/course/quiz/QuizCreateModal.vue | 127 | `กรุณาระบุชื่อแบบทดสอบ` | `กรุณาระบุชื่อข้อสอบ` |
| components/learn/course/quiz/QuizCreateModal.vue | 146 | `แบบทดสอบถูกคัดลอก` | `ข้อสอบถูกคัดลอก` |
| components/learn/course/quiz/QuizCreateModal.vue | 160 | `ไม่สามารถคัดลอกแบบทดสอบได้` | `ไม่สามารถคัดลอกข้อสอบได้` |
| components/learn/course/quiz/QuizCreateModal.vue | 201 | `สร้างแบบทดสอบสำเร็จ` ×2 | `สร้างข้อสอบสำเร็จ` ×2 |
| components/learn/course/quiz/QuizCreateModal.vue | 217 | `ในการสร้างแบบทดสอบ` | `ในการสร้างข้อสอบ` |
| components/learn/course/quiz/QuizCreateModal.vue | 287 | `สร้างแบบทดสอบใหม่` | `สร้างข้อสอบใหม่` |
| components/learn/course/quiz/QuizCreateModal.vue | 288 | `เพื่อสร้างแบบทดสอบ` | `เพื่อสร้างข้อสอบ` |
| components/learn/course/quiz/QuizCreateModal.vue | 305 | `ชื่อแบบทดสอบ` | `ชื่อข้อสอบ` |
| components/learn/course/quiz/QuizCreateModal.vue | 312 | `เช่น แบบทดสอบบทที่ 1` | `เช่น ข้อสอบบทที่ 1` |
| components/learn/course/quiz/QuizCreateModal.vue | 339 | `แบบทดสอบที่คุณเคยสร้าง` | `ข้อสอบที่คุณเคยสร้าง` |
| components/learn/course/quiz/QuizCreateModal.vue | 408 | `เวลา (นาที)` | `เวลาแนะนำ (นาที)` |
| components/learn/course/quiz/QuizCreateModal.vue | 438 | `เริ่มทำได้ตั้งแต่` | `เปิดให้ทำ` |
| components/learn/course/quiz/QuizCreateModal.vue | 449 | `สิ้นสุดเมื่อ` | `กำหนดส่ง` |
| components/learn/course/quiz/QuizCreateModal.vue | 495 | `'สร้างแบบทดสอบ'` | `'สร้างข้อสอบ'` |
| components/learn/course/quiz/QuizCreateModal.vue | 517 | `กำลังคัดลอกแบบทดสอบ` | `กำลังคัดลอกข้อสอบ` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 98 | `กรุณาระบุชื่อแบบทดสอบใหม่` | `กรุณาระบุชื่อข้อสอบใหม่` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 130 | `แบบทดสอบ "` | `ข้อสอบ "` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 143 | `ไม่สามารถคัดลอกแบบทดสอบได้` | `ไม่สามารถคัดลอกข้อสอบได้` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 193 | `คัดลอกแบบทดสอบ` | `คัดลอกข้อสอบ` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 212 | `ชื่อแบบทดสอบใหม่` | `ชื่อข้อสอบใหม่` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 218 | `ระบุชื่อแบบทดสอบ...` | `ระบุชื่อข้อสอบ...` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 364 | `ข้อมูลแบบทดสอบทั้งหมด` | `ข้อมูลข้อสอบทั้งหมด` |
| components/learn/course/quiz/QuizDuplicateModal.vue | 393 | `'คัดลอกแบบทดสอบ'` | `'คัดลอกข้อสอบ'` |
| components/learn/course/quiz/QuizPost.vue | 25 | `>แบบทดสอบ<` | `>ข้อสอบ<` |
| components/learn/course/quiz/QuizPost.vue | 561 | `'ทดสอบ (Admin)'` | `'ลองทำ (Admin)'` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 131 | `คัดลอกแบบทดสอบ` | `คัดลอกข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 134 | `ชื่อแบบทดสอบใหม่` | `ชื่อข้อสอบใหม่` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 144 | `กรุณาระบุชื่อแบบทดสอบ` | `กรุณาระบุชื่อข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 163 | `แบบทดสอบถูกคัดลอก` | `ข้อสอบถูกคัดลอก` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 174 | `ไม่สามารถคัดลอกแบบทดสอบได้` | `ไม่สามารถคัดลอกข้อสอบได้` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 216 | `สร้างแบบทดสอบสำเร็จ` ×2 | `สร้างข้อสอบสำเร็จ` ×2 |
| pages/Learn/Courses/[id]/quizzes/create.vue | 228 | `ในการสร้างแบบทดสอบ` | `ในการสร้างข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 252 | `สร้างแบบทดสอบใหม่` | `สร้างข้อสอบใหม่` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 253 | `เพื่อสร้างแบบทดสอบ` | `เพื่อสร้างข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 265 | `ชื่อแบบทดสอบ` | `ชื่อข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 272 | `เช่น แบบทดสอบบทที่ 1` | `เช่น ข้อสอบบทที่ 1` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 299 | `แบบทดสอบที่คุณเคยสร้าง` | `ข้อสอบที่คุณเคยสร้าง` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 344 | `คัดลอกแบบทดสอบ` | `คัดลอกข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 511 | `'สร้างแบบทดสอบ'` | `'สร้างข้อสอบ'` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 525 | `'สร้างแบบทดสอบ'` | `'สร้างข้อสอบ'` |
| pages/Learn/Courses/[id]/quizzes/create.vue | 548 | `กำลังคัดลอกแบบทดสอบ` | `กำลังคัดลอกข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue | 128 | `ข้อมูลแบบทดสอบ` | `ข้อมูลข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue | 142 | `กรุณากรอกชื่อแบบทดสอบ` | `กรุณากรอกชื่อข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue | 556 | `แก้ไขแบบทดสอบ` | `แก้ไขข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue | 595 | `ชื่อแบบทดสอบ` | `ชื่อข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue | 597 | `กรุณากรอกชื่อแบบทดสอบ` | `กรุณากรอกชื่อข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 109 | `แบบทดสอบ "` | `ข้อสอบ "` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 114 | `กำลังลบแบบทดสอบ` | `กำลังลบข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 118 | `ลบแบบทดสอบเรียบร้อย` | `ลบข้อสอบเรียบร้อย` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 122 | `ไม่สามารถลบแบบทดสอบได้` | `ไม่สามารถลบข้อสอบได้` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 210 | `เพิ่มแบบทดสอบ` | `เพิ่มข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 228 | `เริ่มสร้างแบบทดสอบแรกของคุณ` | `เริ่มสร้างข้อสอบชุดแรกของคุณ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 108 | `แบบทดสอบ "` | `ข้อสอบ "` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 113 | `กำลังลบแบบทดสอบ` | `กำลังลบข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 117 | `ลบแบบทดสอบเรียบร้อย` | `ลบข้อสอบเรียบร้อย` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 121 | `ไม่สามารถลบแบบทดสอบได้` | `ไม่สามารถลบข้อสอบได้` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 391 | `ผลการทดสอบของคุณ` | `ผลสอบของคุณ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 523 | `ที่ทำแบบทดสอบ'` | `ที่ทำข้อสอบ'` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 523 | `ยังไม่มีใครทำแบบทดสอบนี้นะ` | `ยังไม่มีใครทำข้อสอบชุดนี้` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 622 | `แก้ไขแบบทดสอบ` | `แก้ไขข้อสอบ` |
| components/learn/course/CourseAssignmentFormModal.vue | 149 | `กรุณาระบุหัวข้อแบบฝึกหัด` | `กรุณาระบุหัวข้องาน` |
| components/learn/course/CourseAssignmentFormModal.vue | 189 | `แก้ไขแบบฝึกหัดสำเร็จ` | `แก้ไขงานสำเร็จ` |
| components/learn/course/CourseAssignmentFormModal.vue | 189 | `สร้างแบบฝึกหัดสำเร็จ` | `มอบหมายงานสำเร็จ` |
| components/learn/course/CourseAssignmentFormModal.vue | 217 | `'แก้ไขแบบฝึกหัด'` | `'แก้ไขงาน'` |
| components/learn/course/CourseAssignmentFormModal.vue | 217 | `'สร้างแบบฝึกหัดใหม่'` | `'มอบหมายงานใหม่'` |
| components/learn/course/CourseAssignmentFormModal.vue | 230 | `หัวข้อแบบฝึกหัด` | `หัวข้องาน` |
| components/learn/course/CourseAssignmentFormModal.vue | 236 | `Ex. แบบฝึกหัดทบทวนบทที่ 1` | `Ex. งานทบทวนบทที่ 1` |
| components/learn/course/CourseAssignmentFormModal.vue | 290 | `วันที่เริ่มต้น (Start Date)` | `เปิดให้ทำ (Start Date)` |
| components/learn/course/CourseAssignmentFormModal.vue | 416 | `'สร้างแบบฝึกหัด'` | `'มอบหมายงาน'` |
| components/learn/course/lesson/AssignmentFormModal.vue | 136 | `กรุณาระบุหัวข้อแบบฝึกหัด` | `กรุณาระบุหัวข้องาน` |
| components/learn/course/lesson/AssignmentFormModal.vue | 170 | `แก้ไขแบบฝึกหัดสำเร็จ` | `แก้ไขงานสำเร็จ` |
| components/learn/course/lesson/AssignmentFormModal.vue | 170 | `สร้างแบบฝึกหัดสำเร็จ` | `มอบหมายงานสำเร็จ` |
| components/learn/course/lesson/AssignmentFormModal.vue | 198 | `'แก้ไขแบบฝึกหัด'` | `'แก้ไขงาน'` |
| components/learn/course/lesson/AssignmentFormModal.vue | 198 | `'สร้างแบบฝึกหัดใหม่'` | `'มอบหมายงานใหม่'` |
| components/learn/course/lesson/AssignmentFormModal.vue | 210 | `หัวข้อแบบฝึกหัด` | `หัวข้องาน` |
| components/learn/course/lesson/AssignmentFormModal.vue | 216 | `Ex. แบบฝึกหัดทบทวนบทที่ 1` | `Ex. งานทบทวนบทที่ 1` |
| components/learn/course/lesson/AssignmentFormModal.vue | 236 | `วันที่เริ่มต้น (Start Date)` | `เปิดให้ทำ (Start Date)` |
| components/learn/course/lesson/AssignmentFormModal.vue | 330 | `'สร้างแบบฝึกหัด'` | `'มอบหมายงาน'` |
| components/learn/course/lesson/LessonForm.vue | 504 | `บังคับอ่านบทเรียนให้จบก่อนทำแบบฝึกหัด` | `บังคับอ่านบทเรียนให้จบก่อนส่งงานหรือทำแบบทดสอบท้ายบท` |
| components/learn/course/lesson/LessonForm.vue | 507 | `ตอบคำถามท้ายบทได้` | `ทำแบบทดสอบท้ายบทได้` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 168 | `แบบฝึกหัด "` | `งาน "` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 173 | `กำลังลบแบบฝึกหัด` | `กำลังลบงาน` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 181 | `ลบแบบฝึกหัดสำเร็จ` | `ลบงานสำเร็จ` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 184 | `ไม่สามารถลบแบบฝึกหัดได้` | `ไม่สามารถลบงานได้` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 1490 | `เพิ่มแบบฝึกหัด` | `เพิ่มงาน` |
| components/learn/course/AssignmentsList.vue | 54 | `ภาระงาน "` | `งาน "` |
| components/learn/course/AssignmentsList.vue | 60 | `กำลังลบภาระงาน` | `กำลังลบงาน` |
| components/learn/course/AssignmentsList.vue | 64 | `ลบภาระงานเรียบร้อย` | `ลบงานเรียบร้อย` |
| components/learn/course/AssignmentsList.vue | 68 | `ไม่สามารถลบภาระงานได้` | `ไม่สามารถลบงานได้` |
| components/learn/course/AssignmentsList.vue | 135 | `สร้างภาระงานแรก` | `มอบหมายงานแรก` |
| components/learn/course/ProgressList.vue | 219 | `'ไม่มีแบบฝึกหัด'` | `'ไม่มีงาน'` |
| components/learn/course/ProgressList.vue | 219 | `'ไม่มีแบบทดสอบ'` | `'ไม่มีแบบทดสอบท้ายบท'` |
| components/learn/course/ProgressList.vue | 871 | `>ทดสอบบทเรียน<` | `>แบบทดสอบท้ายบท<` |
| components/learn/course/ProgressList.vue | 873 | `>ทดสอบรายวิชา<` | `>ข้อสอบรายวิชา<` |
| components/learn/course/ProgressList.vue | 1259 | `ทดสอบ` | `ข้อสอบ` |
| components/learn/course/ProgressList.vue | 1288 | `>ทดสอบบทเรียน<` | `>แบบทดสอบท้ายบท<` |
| components/learn/course/ProgressList.vue | 1300 | `>ทดสอบรายวิชา<` | `>ข้อสอบรายวิชา<` |
| components/learn/course/ProgressList.vue | 1337 | `'เรียนจบแล้ว'` | `'อ่านจบแล้ว'` |
| components/learn/course/ProgressList.vue | 1360 | `'คะแนนแบบฝึกหัด'` | `'คะแนนงาน'` |
| components/learn/course/ProgressList.vue | 1361 | `'คะแนนแบบทดสอบ'` | `'คะแนนแบบทดสอบท้ายบท'` |
| components/learn/course/ProgressList.vue | 1458 | `แบบทดสอบ` | `ข้อสอบ · แบบทดสอบท้ายบท` |
| components/learn/course/ProgressList.vue | 1498 | `รีเซ็ตคะแนนแบบทดสอบ (` | `รีเซ็ตคะแนนแบบทดสอบท้ายบท (` |
| components/learn/course/ProgressList.vue | 1507 | `ไม่มีข้อมูลแบบทดสอบ` | `ไม่มีข้อมูลข้อสอบ` |
| components/learn/course/ProgressCard.vue | 222 | `แบบทดสอบ` | `ข้อสอบ` |
| components/learn/course/progress/MembersProgress.vue | 12 | `>แบบทดสอบ<` | `>ข้อสอบ<` |
| components/learn/course/gradebook/MissingSourcesModal.vue | 44 | `แบบทดสอบ (` | `ข้อสอบ (` |
| components/learn/course/gradebook/MissingSourcesModal.vue | 57 | `ภาระงานในรายวิชา (` | `งานรายวิชา (` |
| components/learn/course/gradebook/MissingSourcesModal.vue | 70 | `ภาระงานในบทเรียน (` | `งานบทเรียน (` |
| pages/Learn/Courses/[id]/gradebook/remediation.vue | 25 | `การทำแบบทดสอบในรายวิชา` | `การทำข้อสอบรายวิชา` |
| pages/Learn/Courses/[id]/gradebook/remediation.vue | 41 | `ภาระงาน` | `งาน` |
| pages/Learn/Courses/[id]/gradebook/remediation.vue | 48 | `แบบทดสอบ` | `ข้อสอบ` |
| pages/Learn/Courses/[id]/members/index.vue | 332 | `ผลการทดสอบ:` | `ผลข้อสอบ:` |
| pages/Learn/Courses/[id]/members/index.vue | 333 | `คำตอบแบบฝึกหัด:` | `คำตอบแบบทดสอบท้ายบท:` |
| components/learn/course/MyProgressDetails.vue | 264 | `'ไม่มีข้อสอบ'` | `'ไม่มีแบบทดสอบท้ายบท'` |
| components/learn/course/MyProgressDetails.vue | 933 | `'คะแนนข้อสอบ'` | `'คะแนนแบบทดสอบท้ายบท'` |
<!-- TABLE-END -->

หมายเหตุ
- `QuizDuplicateModal.vue:130`, `quizzes/index.vue:109`, `[quizId]/index.vue:108`, `LessonInteractionTabs.vue:168`, `AssignmentsList.vue:54` — คำอยู่ต้น template literal เช่น `` `แบบทดสอบ "${quiz.title}"` `` ให้แทนแค่คำ
- บรรทัดที่เป็นข้อความเดี่ยวในแท็ก (เช่น `ProgressList.vue:1259`, `:1458`, `ProgressCard.vue:222`, `remediation.vue:41`, `:48`) — แทนเฉพาะข้อความ คงช่องว่างนำหน้าไว้เท่าเดิม
- `[quizId]/index.vue:391` เป็นข้อความฝั่งนักเรียนที่ P1-i หลุดไป แก้รวมในชุดนี้
- `MyProgressDetails.vue:264`, `:933` (มุมนักเรียน · เพิ่มรอบ 2) — คะแนนรายบทใน `lesson.activity_progress.quizzes` คือคำถามท้ายบท ให้ตรงกับ `ProgressList.vue` ฝั่งครู
- `members/index.vue:333` — `question_answers` คือคำตอบของคำถามท้ายบท จึงใช้ "แบบทดสอบท้ายบท"

## ห้าม
- ห้ามแก้ข้อความที่ไม่อยู่ในตาราง แม้จะเป็นคำเก่า · ห้ามเปลี่ยนอย่างอื่นนอกจากสตริงในตาราง
- ห้าม `git commit` / `git push` / `npm run build` / `php artisan migrate` · ห้ามแตะ `.env`
- ถ้าข้อความเดิมหาไม่เจอในบรรทัดที่ระบุ ให้ค้นในไฟล์เดียวกัน ±5 บรรทัด ถ้ายังไม่เจอให้ข้ามและรายงาน ห้ามเดาแก้ที่อื่น

## เกณฑ์ผ่าน (รันจาก root ของ worktree)
```bash
git diff --stat                                              # เฉพาะ 18 ไฟล์ในตาราง
git diff --numstat | awk '$1!=$2{print "MISMATCH",$0}'       # ว่าง
cd ui && grep -nE "แบบฝึกหัด|ภาระงาน" components/learn/course/CourseAssignmentFormModal.vue components/learn/course/lesson/AssignmentFormModal.vue components/learn/course/AssignmentsList.vue components/learn/course/lesson/LessonInteractionTabs.vue components/learn/course/gradebook/MissingSourcesModal.vue "pages/Learn/Courses/[id]/gradebook/remediation.vue"   # ว่าง (ยกเว้นคอมเมนต์)
grep -n "แบบทดสอบ" components/learn/course/quiz/QuizCreateModal.vue components/learn/course/quiz/QuizDuplicateModal.vue "pages/Learn/Courses/[id]/quizzes/create.vue" "pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue" "pages/Learn/Courses/[id]/quizzes/index.vue"   # ว่าง
node -e "const {parse}=require('@vue/compiler-sfc');const fs=require('fs');const cp=require('child_process');const fsx=cp.execSync('git diff --name-only',{cwd:'..'}).toString().trim().split('\n').filter(f=>f.endsWith('.vue'));for(const f of fsx){const r=parse(fs.readFileSync('../'+f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok',fsx.length)"
```
ผู้ตรวจ (Claude) จะเทียบทุกบรรทัด `-`/`+` ใน diff กับตารางนี้ด้วยสคริปต์ — บรรทัดที่เปลี่ยนนอกตาราง = ไม่ผ่าน
