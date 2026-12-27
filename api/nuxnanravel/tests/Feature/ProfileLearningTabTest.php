<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.1 — แท็บ "การเรียน" ของโปรไฟล์
 * D1 = เห็นได้ตาม learning_visibility (ค่าเริ่ม friends) · D8 = เรียนจบคือ completion_status completed
 */
class ProfileLearningTabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $friend;

    private User $stranger;

    private UserProfile $ownerProfile;

    private Academy $academy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->friend = User::factory()->create();
        $this->stranger = User::factory()->create();

        $this->ownerProfile = UserProfile::create([
            'user_id' => $this->owner->id,
            'privacy_settings' => 'public',
        ]);
        UserProfile::create(['user_id' => $this->friend->id]);
        UserProfile::create(['user_id' => $this->stranger->id]);

        $this->owner->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->owner);

        $this->academy = Academy::create([
            'name' => uniqid('LearningAcademy_'),
            'user_id' => $this->owner->id,
        ]);
    }

    private function course(string $name): Course
    {
        return Course::create([
            'user_id' => $this->owner->id,
            'instructor_id' => $this->owner->id,
            'academy_id' => $this->academy->id,
            'name' => $name,
            'status' => 1,
        ]);
    }

    private function enroll(Course $course, array $attrs = []): CourseMember
    {
        return CourseMember::create(array_merge([
            'course_id' => $course->id,
            'user_id' => $this->owner->id,
            'role' => 1,
            'status' => 1,
            'completion_status' => 'in_progress',
        ], $attrs));
    }

    private function learning(?User $viewer, string $query = ''): TestResponse
    {
        $url = "/api/users/{$this->owner->id}/learning".$query;

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    public function test_default_visibility_is_friends_so_a_stranger_is_refused(): void
    {
        $this->enroll($this->course('Thai'));

        // ไม่ได้ตั้งค่าอะไรเลย → ต้องได้ friends ตาม D1 ไม่ใช่ public
        $this->assertSame('friends', $this->ownerProfile->fresh()->learning_visibility);

        $this->learning($this->stranger)->assertStatus(403)->assertJsonPath('code', 'LEARNING_HIDDEN');

        $this->learning($this->friend)->assertStatus(200);
        $this->learning($this->owner)->assertStatus(200);
    }

    public function test_a_guest_must_log_in_first_per_d5(): void
    {
        $this->enroll($this->course('Thai'));
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        // D5: ต้องล็อกอินก่อนถึงเปิดโปรไฟล์ได้ — แม้การเรียนจะตั้งเป็น public ก็ยังต้อง 401
        // (actingAs ค้างทั้งเทสต์ เคสนี้จึงต้องแยกออกมา ห้ามปนกับเคสที่ยิงแบบล็อกอินแล้ว)
        $this->learning(null)->assertStatus(401);
    }

    public function test_public_learning_visibility_lets_a_stranger_see_it(): void
    {
        $this->enroll($this->course('Thai'));
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $this->learning($this->stranger)->assertStatus(200)->assertJsonPath('learning.data.0.course.name', 'Thai');
    }

    public function test_private_learning_hides_it_from_friends_too(): void
    {
        $this->enroll($this->course('Thai'));
        $this->ownerProfile->update(['learning_visibility' => 'private']);

        $this->learning($this->friend)->assertStatus(403);
        $this->learning($this->owner)->assertStatus(200);
    }

    public function test_overall_private_profile_wins_over_public_learning(): void
    {
        $this->enroll($this->course('Thai'));
        $this->ownerProfile->update([
            'privacy_settings' => 'private',
            'learning_visibility' => 'public',
        ]);

        // ตั้งทั้งโปรไฟล์เป็น private แล้วการเรียนต้องไม่หลุด แม้ตั้ง learning เป็น public
        $this->learning($this->stranger)->assertStatus(403);
        $this->learning($this->friend)->assertStatus(403);
        $this->learning($this->owner)->assertStatus(200);
    }

    public function test_completed_filter_follows_d8_and_excludes_failed_grades(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $done = $this->enroll($this->course('Done'), [
            'completion_status' => 'completed',
            'grade_accepted_at' => now(),
            'completed_at' => now(),
        ]);
        // ตก F: กดรับเกรดแล้ว (มี grade_accepted_at) แต่ไม่ใช่เรียนจบ และไม่มี completed_at
        $failed = $this->enroll($this->course('Failed'), [
            'completion_status' => 'failed',
            'grade_accepted_at' => now(),
        ]);
        $going = $this->enroll($this->course('Going'));

        $completed = $this->learning($this->stranger, '?status=completed')->assertStatus(200);
        $names = array_column(array_column($completed->json('learning.data'), 'course'), 'name');
        $this->assertSame(['Done'], $names);
        $this->assertSame(now()->toDateString(), $completed->json('learning.data.0.completed_at'));

        $inProgress = $this->learning($this->stranger, '?status=in_progress')->assertStatus(200);
        $names = array_column(array_column($inProgress->json('learning.data'), 'course'), 'name');
        sort($names);
        $this->assertSame(['Failed', 'Going'], $names);

        $this->assertCount(3, $this->learning($this->stranger)->json('learning.data'));
    }

    public function test_pending_membership_and_teaching_rows_are_left_out(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $this->enroll($this->course('Enrolled'));
        $this->enroll($this->course('Pending'), ['status' => 0]);   // คำขอยังไม่อนุมัติ
        $this->enroll($this->course('Teaching'), ['role' => 3]);    // เป็นครูในคอร์สนี้

        $data = $this->learning($this->stranger)->json('learning.data');
        $this->assertSame(['Enrolled'], array_column(array_column($data, 'course'), 'name'));
    }

    public function test_response_carries_no_score_or_grade_even_for_the_owner(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);
        $this->enroll($this->course('Thai'), ['achieved_score' => 88.5, 'edited_grade' => 4]);

        $body = $this->learning($this->owner)->assertStatus(200)->getContent();

        foreach (['achieved_score', 'edited_grade', 'draft_grade', 'grade_progress', '88.5'] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
    }

    public function test_it_does_not_run_a_query_per_course(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        foreach (range(1, 3) as $i) {
            $this->enroll($this->course("C{$i}"));
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->learning($this->stranger)->assertStatus(200);
        $forThree = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(4, 9) as $i) {
            $this->enroll($this->course("C{$i}"));
        }

        // DB::enableQueryLog() ไม่ล้าง log เดิม ถ้าไม่ flush จะได้ยอดสะสมแล้วเข้าใจผิดว่าเป็น N+1
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->learning($this->stranger)->assertStatus(200);
        $forNine = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($forThree, $forNine, 'จำนวน query ต้องไม่โตตามจำนวนคอร์ส');
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/does-not-exist-xyz/learning')
            ->assertStatus(404);
    }
}
