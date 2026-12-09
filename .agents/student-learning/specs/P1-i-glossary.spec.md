# P1-i — ใช้คำศัพท์กลางในมุมนักเรียน (แก้ข้อความอย่างเดียว)

แผน: `.agents/plans/student-learning-ux.md` ข้อ 4 (ตารางคำศัพท์) · แถว P1-i ในเฟส 1 · D1 = (ก) ตามตารางข้อ 4

## ขอบเขต
- แก้**เฉพาะข้อความที่นักเรียนเห็น** ในหน้าเรียน/ข้อสอบ/งาน/ความคืบหน้า ตามตารางด้านล่าง
- ห้ามแก้ logic, class, โครง template, ชื่อตัวแปร, คอมเมนต์ · ห้ามแตะ api/
- ไม่อยู่ในขอบเขต (ห้ามแก้): ฟอร์ม/modal ของครู (`QuizCreateModal`, `QuizDuplicateModal`, `quizzes/create.vue`, `quizzes/[quizId]/edit.vue`, `CourseAssignmentFormModal`, `lesson/AssignmentFormModal`, `LessonForm`), toast ลบของครู, `ProgressList.vue`, `ProgressCard.vue`, `MembersProgress.vue`, `gradebook/*`, `members/index.vue`, หัวการ์ดครูใน `QuizPost.vue` · คำที่ความหมายต่างกัน: "ภาระงานสอน" (ตารางสอน), "ปิดรับสมัคร"/"เปิดรับสมัคร" (การสมัครรายวิชา), "เสร็จสิ้น" นอกโดเมนเรียน · `LessonStepBar.vue` (ป้าย "แบบทดสอบ a/t" ตั้งใจให้สั้น — อยู่ในหน้าบทเรียนอยู่แล้ว)

## ตารางแทนที่ (ข้อความเดิม → ข้อความใหม่ · เทียบให้ตรงทั้งสตริง แทนเฉพาะตำแหน่งที่ระบุ)
ไฟล์อยู่ใต้ `C:\wamp64\www\nuxnan\ui\` · เลขบรรทัดคือของ commit `8c4616e3` (ใช้ประกอบ ถ้าเลื่อนให้ค้นจากข้อความ)

### งานที่มอบหมาย ("ภาระงาน" / "แบบฝึกหัด" → "งาน")
| ไฟล์ | บรรทัด | เดิม | ใหม่ |
|---|---|---|---|
| components/learn/course/AssignmentsList.vue | 89 | `ภาระงานทั้งหมด` | `งานทั้งหมด` |
| components/learn/course/AssignmentsList.vue | 125 | `ยังไม่มีภาระงาน` | `ยังไม่มีงาน` |
| components/learn/course/AssignmentsList.vue | 127 | `เริ่มต้นสร้างภาระงานให้นักเรียนของคุณ` | `เริ่มต้นมอบหมายงานให้นักเรียนของคุณ` |
| pages/Learn/Courses/[id]/assignments/[assignmentId].vue | 54 | `ไม่สามารถโหลดข้อมูลภาระงานได้` | `ไม่สามารถโหลดข้อมูลงานได้` |
| pages/Learn/Courses/[id]/assignments/[assignmentId].vue | 229 | `กลับไปหน้ารวมภาระงาน` | `กลับไปหน้ารวมงาน` |
| pages/Learn/Courses/[id]/assignments/[assignmentId].vue | 347 | `ไม่พบข้อมูลภาระงาน` | `ไม่พบข้อมูลงาน` |
| components/learn/course/lesson/LessonAssignmentSection.vue | 297 | `แบบฝึกหัดประจำบทเรียน` | `งานประจำบทเรียน` |
| components/learn/course/lesson/LessonAssignmentSection.vue | 690 | `ไม่มีแบบฝึกหัดในบทเรียนนี้` | `ไม่มีงานในบทเรียนนี้` |
| components/learn/course/lesson/TopicAccordion.vue | 260 | `แบบฝึกหัดในหัวข้อนี้` | `งานในหัวข้อนี้` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 1498 | `จึงจะสามารถทำแบบฝึกหัดได้` | `จึงจะส่งงานได้` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 1537 | `ยังไม่มีแบบฝึกหัด` | `ยังไม่มีงาน` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 1540 | `บทเรียนนี้ยังไม่มีแบบฝึกหัดให้ทำ` · `คุณสามารถเพิ่มแบบฝึกหัดได้โดยคลิกที่ปุ่มด้านบน` · `กรุณารอผู้สอนเพิ่มแบบฝึกหัด` | `บทเรียนนี้ยังไม่มีงาน` · `คุณสามารถเพิ่มงานได้โดยคลิกที่ปุ่มด้านบน` · `กรุณารอผู้สอนมอบหมายงาน` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 241 | `ส่งคำตอบเรียบร้อยแล้ว` | `ส่งงานเรียบร้อยแล้ว` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 245 | `ไม่สามารถส่งคำตอบได้` | `ส่งงานไม่สำเร็จ` |
| components/learn/course/MyProgressDetails.vue | 264 | `ไม่มีแบบฝึกหัด` | `ไม่มีงาน` |
| components/learn/course/MyProgressDetails.vue | 932 | `คะแนนแบบฝึกหัด` | `คะแนนงาน` |

### ข้อสอบรายวิชา (`course_quizzes`: "แบบทดสอบ" → "ข้อสอบ")
| ไฟล์ | บรรทัด | เดิม | ใหม่ |
|---|---|---|---|
| pages/Learn/Courses/[id]/quizzes/index.vue | 76 | `ไม่สามารถโหลดแบบทดสอบได้` | `ไม่สามารถโหลดข้อสอบได้` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 201 | `แบบทดสอบทั้งหมด` | `ข้อสอบทั้งหมด` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 225 | `ยังไม่มีแบบทดสอบในรายวิชานี้` | `ยังไม่มีข้อสอบในรายวิชานี้` |
| pages/Learn/Courses/[id]/quizzes/index.vue | 228 | `อาจารย์กำลังเตรียมแบบทดสอบอยู่` | `อาจารย์กำลังเตรียมข้อสอบอยู่` (ส่วน `เริ่มสร้างแบบทดสอบแรกของคุณ` ของครู ไม่ต้องแก้) |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 90 | `กรุณาดำเนินการคืนสิทธิ์สอบก่อนเริ่มทำแบบทดสอบ` | `กรุณาดำเนินการคืนสิทธิ์สอบก่อนเริ่มทำข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 223 | `กลับไปหน้ารวมแบบทดสอบ` | `กลับไปหน้ารวมข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue | 634 | `ไม่พบข้อมูลแบบทดสอบ` | `ไม่พบข้อมูลข้อสอบ` |
| pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue | 552 | `ยังไม่มีคำถามในแบบทดสอบนี้` | `ยังไม่มีคำถามในข้อสอบชุดนี้` |
| components/learn/course/ExamEligibilityPanel.vue | 192 | `คุณไม่มีสิทธิ์ทำแบบทดสอบนี้เนื่องจาก:` | `คุณยังไม่มีสิทธิ์สอบชุดนี้ เพราะ:` |
| components/learn/course/MyProgressDetails.vue | 313 | `label: 'คะแนนจากแบบทดสอบ', shortLabel: 'ทดสอบ'` | `label: 'คะแนนจากข้อสอบ', shortLabel: 'ข้อสอบ'` |
| components/learn/course/MyProgressDetails.vue | 933 | `คะแนนแบบทดสอบ` | `คะแนนข้อสอบ` |
| components/learn/course/MyProgressDetails.vue | 1118 | `รายการแบบทดสอบ` | `รายการข้อสอบ` |
| components/learn/course/MyProgressDetails.vue | 1124 | `ไม่มีแบบทดสอบในรายวิชานี้` | `ไม่มีข้อสอบในรายวิชานี้` |
| components/learn/course/MyProgressDetails.vue | 264 | (ส่วน quiz ของบรรทัดเดียวกัน) `ไม่มีแบบทดสอบ` | `ไม่มีข้อสอบ` — อ่านบรรทัดให้แน่ใจว่าเป็นของ quizzes |

### แบบทดสอบท้ายบท (คำถามของบทเรียน)
| ไฟล์ | บรรทัด | เดิม | ใหม่ |
|---|---|---|---|
| components/learn/course/lesson/LessonQuizSection.vue | 542 | หัวข้อ `แบบทดสอบ` (ข้อความเดี่ยวใน `<h3>`) | `แบบทดสอบท้ายบท` |
| components/learn/course/lesson/LessonQuizSection.vue | 424 | `ส่งคำตอบไม่สำเร็จ` | `ตรวจคำตอบไม่สำเร็จ` |
| components/learn/course/lesson/LessonInteractionTabs.vue | 1551 | `แบบทดสอบถูกล็อกอยู่` | `แบบทดสอบท้ายบทยังล็อกอยู่` |
| components/learn/course/lesson/QuizPreview.vue | 23 | `แบบทดสอบประจำบทเรียน` | `แบบทดสอบท้ายบท` |
| components/learn/course/lesson/QuizPreview.vue | 53 | `'ทำแบบทดสอบอีกครั้ง'` · `'เริ่มทำแบบทดสอบ'` | `'ทบทวนคำตอบ'` · `'เริ่มทำแบบทดสอบท้ายบท'` |
| components/learn/course/lesson/LessonQuizCompletionCard.vue | 125 | `ทำแบบทดสอบครบแล้ว` | `ทำแบบทดสอบท้ายบทครบแล้ว` |

### อ่านจบแล้ว
| ไฟล์ | บรรทัด | เดิม | ใหม่ |
|---|---|---|---|
| components/learn/course/MyProgressDetails.vue | 908 | `'เรียนแล้ว' : 'ยังไม่เรียน'` | `'อ่านจบแล้ว' : 'ยังไม่ได้อ่าน'` |

## ห้าม
- ห้ามแก้ข้อความที่ไม่อยู่ในตาราง แม้จะเป็นคำเก่า · ห้ามเปลี่ยนอย่างอื่นนอกจากสตริงในตาราง
- ห้าม commit / push / `npm run build`
- ถ้าข้อความเดิมหาไม่เจอ ให้ข้ามและรายงาน ห้ามเดาแก้ที่อื่น

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan`)
```bash
git diff --stat                                                    # เฉพาะ 13 ไฟล์ในตาราง
git diff | grep '^[-+]' | grep -v '^---\|^+++' | wc -l             # เลขคู่ · ทุก - มีคู่ + (แก้ในบรรทัด)
git diff --numstat | awk '$1!=$2{print "MISMATCH",$0}'             # ว่าง (จำนวนบรรทัดเพิ่ม = ลบ ทุกไฟล์)
cd ui && grep -n "ภาระงาน\|แบบฝึกหัด" components/learn/course/AssignmentsList.vue "pages/Learn/Courses/[id]/assignments/[assignmentId].vue" components/learn/course/lesson/LessonAssignmentSection.vue components/learn/course/lesson/TopicAccordion.vue | grep -v "swal\|confirmDelete\|showLoading\|สร้างภาระงานแรก"   # ว่าง (ที่เหลือคือของครู)
grep -n "แบบทดสอบ" "pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue" components/learn/course/ExamEligibilityPanel.vue components/learn/course/MyProgressDetails.vue   # ว่าง
node -e "const {parse}=require('@vue/compiler-sfc');const fs=require('fs');const cp=require('child_process');const fsx=cp.execSync('git diff --name-only',{cwd:'..'}).toString().trim().split('\n').filter(f=>f.endsWith('.vue'));for(const f of fsx){const r=parse(fs.readFileSync('../'+f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok',fsx.length)"
```
