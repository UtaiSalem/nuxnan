<?php

namespace App\Http\Controllers\Api\Learn\Course\members;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\MyLearningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyLearningController extends Controller
{
    public function show(Request $request, Course $course, MyLearningService $learning): JsonResponse
    {
        $ownMember = $course->courseMembers()->where('user_id', $request->user()->id)->first();
        $member = $ownMember;
        if ($request->has('member_id')) {
            if (! $ownMember || (string) $request->query('member_id') !== (string) $ownMember->id) {
                if (! $course->isAdmin($request->user())) {
                    return response()->json(['success' => false, 'code' => 'FORBIDDEN'], 403);
                }
                $member = $course->courseMembers()->where('id', $request->query('member_id'))->first();
                if (! $member) {
                    return response()->json(['success' => false, 'code' => 'MEMBER_NOT_FOUND'], 404);
                }
            }
        }
        if (! $member) {
            return response()->json(['success' => false, 'code' => 'NOT_MEMBER', 'message' => 'ข้อมูลการเรียนดูได้เฉพาะสมาชิกรายวิชา'], 403);
        }

        return response()->json($learning->build($course, $member));
    }
}
