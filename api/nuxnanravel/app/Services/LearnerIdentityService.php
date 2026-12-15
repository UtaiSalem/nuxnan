<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AcademyMember;
use App\Models\ClassroomStudent;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Student;
use App\Models\User;

class LearnerIdentityService
{
    /**
     * Resolve effective identity for a user in a course
     *
     * Fallback Chain:
     * - Name: course_member.member_name -> user.name
     * - Code: course_member.member_code -> academy_member.member_code
     * - Order: course_member.order_number -> classroom_student.student_number
     */
    public function resolve(User $user, Course $course): array
    {
        $member = CourseMember::where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->first();

        $identity = [
            'member_name' => $member?->member_name,
            'member_code' => $member?->member_code,
            'order_number' => $member?->order_number,
            'source' => 'user',
        ];

        // 1. Resolve Name fallback
        if (empty($identity['member_name'])) {
            $identity['member_name'] = $user->name;
        } else {
            $identity['source'] = 'course_override';
        }

        // 2. Resolve Academy-level data (member_code)
        if ($course->academy_id && empty($identity['member_code'])) {
            $academyMember = AcademyMember::where('academy_id', $course->academy_id)
                ->where('user_id', $user->id)
                ->first();

            if ($academyMember && ! empty($academyMember->member_code)) {
                $identity['member_code'] = $academyMember->member_code;
                if ($identity['source'] === 'user') {
                    $identity['source'] = 'academy';
                }
            }
        } elseif (! empty($identity['member_code']) && $identity['source'] === 'user') {
            $identity['source'] = 'course_override';
        }

        // 3. Resolve Classroom-level data (order_number)
        if ($course->academy_id && empty($identity['order_number'])) {
            $currentYear = AcademicYear::where('academy_id', $course->academy_id)
                ->where('is_current', true)
                ->first();

            if ($currentYear) {
                $student = Student::where('user_id', $user->id)
                    ->where('academy_id', $course->academy_id)
                    ->first();

                if ($student) {
                    $classroomStudent = ClassroomStudent::where('student_id', $student->id)
                        ->where('academic_year_id', $currentYear->id)
                        ->where('status', 'active')
                        ->orderBy('id')
                        ->first();

                    if ($classroomStudent && ! empty($classroomStudent->student_number)) {
                        $identity['order_number'] = $classroomStudent->student_number;
                        if ($identity['source'] === 'user' || $identity['source'] === 'academy') {
                            $identity['source'] = 'classroom';
                        }
                    }
                }
            }
        } elseif (! empty($identity['order_number']) && $identity['source'] !== 'course_override') {
            $identity['source'] = 'course_override';
        }

        return $identity;
    }

    public function lockedFields(CourseMember $member): array
    {
        $course = $member->course;
        $user = $member->user;
        $locked = array_fill_keys(['member_name', 'member_code', 'order_number', 'group_id'], [
            'locked' => false, 'reason' => null,
        ]);

        if (! $course->academy_id || (int) $member->role === 4 || $course->isAdmin($user)) {
            return $locked;
        }

        if (! empty($member->order_number)) {
            $currentYear = AcademicYear::where('academy_id', $course->academy_id)
                ->where('is_current', true)->first();
            $student = Student::where('user_id', $user->id)
                ->where('academy_id', $course->academy_id)->first();

            if ($currentYear && $student && ClassroomStudent::where('student_id', $student->id)
                ->where('academic_year_id', $currentYear->id)
                ->where('status', 'active')
                ->whereNotNull('student_number')->where('student_number', '!=', 0)->exists()) {
                $locked['order_number'] = ['locked' => true, 'reason' => 'เลขที่มาจากทะเบียนห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข'];
            }
        }

        if (! empty($member->member_code) && AcademyMember::where('academy_id', $course->academy_id)
            ->where('user_id', $user->id)->where('status', 2)
            ->whereNotNull('member_code')->whereNotIn('member_code', ['', '0'])->exists()) {
            $locked['member_code'] = ['locked' => true, 'reason' => 'รหัสประจำตัวมาจากทะเบียนสถาบัน · แจ้งครูผู้สอนเพื่อแก้ไข'];
        }

        if (! empty($member->group_id) && $member->group?->classroom_synced_at !== null) {
            $locked['group_id'] = ['locked' => true, 'reason' => 'กลุ่มเรียนกำหนดจากห้องเรียน · แจ้งครูผู้สอนเพื่อแก้ไข'];
        }

        return $locked;
    }

    /**
     * Rejection payload for a learner changing their OWN group, or null when they
     * are free to move.
     *
     * The lock follows the member's CURRENT group: once the school registry owns
     * it (course_groups.classroom_synced_at), only a teacher may move them. Every
     * self-service path that writes course_members.group_id asks this method, so
     * the rule and its wording stay in one place. Teachers are exempt through
     * lockedFields() — no academy, role 4, or Course::isAdmin() locks nothing.
     */
    public function groupLockPayload(CourseMember $member): ?array
    {
        $state = $this->lockedFields($member)['group_id'];

        if ($state['locked'] !== true) {
            return null;
        }

        return [
            'success' => false,
            'message' => $state['reason'],
            'locked_fields' => ['group_id'],
            'locked' => ['group_id' => $state],
        ];
    }

    /**
     * Auto-populate course member identity fields if they are empty
     */
    public function autoPopulate(CourseMember $member): void
    {
        $identity = $this->resolve($member->user, $member->course);

        if (empty($member->member_name)) {
            $member->member_name = $identity['member_name'];
        }
        if (empty($member->member_code)) {
            $member->member_code = $identity['member_code'];
        }
        if (empty($member->order_number)) {
            $member->order_number = $identity['order_number'];
        }
    }
}
