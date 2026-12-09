<?php

namespace App\Http\Controllers\Api\Learn\Course\members;

use App\Http\Controllers\Controller;
use App\Http\Resources\Learn\Course\assignments\AssignmentAnswerResource;
use App\Http\Resources\Learn\Course\groups\CourseGroupResource;
use App\Http\Resources\Learn\Course\info\CourseResource;
use App\Http\Resources\Learn\Course\lessons\LessonResource;
use App\Http\Resources\Learn\Course\members\CourseMemberResource;
use App\Http\Resources\Learn\Course\quizzes\CourseQuizResultResource;
use App\Models\AssignmentAnswer;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuizResult;
use Illuminate\Http\Request;

class CourseMemberGradeProgressController extends Controller
{
    public function memberGradeProgress(Course $course, CourseMember $member)
    {
        $member->load('course');
        $courseAssignments = $course->courseAssignments;

        $user_assignments_answers = AssignmentAnswer::with([
            'user',
            'assignment.assignmentable',
        ])
            ->whereIn('assignment_id', $courseAssignments->pluck('id'))
            ->where('user_id', $member->user_id)
            ->get();

        $user_quizes_results = CourseQuizResult::with('user')
            ->where('course_id', $course->id)
            ->where('user_id', $member->user_id)
            ->get();

        return response()->json([
            'isCourseAdmin' => $course->isAdmin(auth()->user()),
            'course' => new CourseResource($course),
            // 'lessons'                   => LessonResource::collection($course->courseLessons),
            // 'groups'                    => CourseGroupResource::collection($course->courseGroups),
            'course_assignments' => $course->courseAssignments,
            'course_quizzes' => $course->courseQuizzes,
            'member' => new CourseMemberResource($member),
            'member_assignments_answers' => AssignmentAnswerResource::collection($user_assignments_answers),
            'member_quizes_results' => CourseQuizResultResource::collection($user_quizes_results),
        ]);
    }

    public function updateEditedGrade(Course $course, CourseMember $member, Request $request)
    {
        if (! $course->hasPermission(auth()->user(), 'edit_grades')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'edited_grade' => 'nullable|numeric|between:0,4',
        ]);

        $member->update([
            'edited_grade' => $request->edited_grade,
        ]);

        return response()->json([
            'success' => true,
            'edited_grade' => $member->edited_grade,
            'grade_name' => $member->getGradeName(), // This should ideally reflect the edited grade if we update logic
        ]);
    }
}
