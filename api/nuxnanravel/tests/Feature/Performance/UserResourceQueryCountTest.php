<?php

namespace Tests\Feature\Performance;

use App\Http\Resources\UserResource;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * กัน N+1 ถอยในลิสต์ผู้ใช้: หลักคือ "จำนวน query ต้องไม่โตตามจำนวนผู้ใช้"
 * ครอบ 2 ชั้น — (1) scope+UserResource ระดับ unit, (2) endpoint /api/newsfeed ที่ใช้ scope จริง
 */
class UserResourceQueryCountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * UserResource บน collection ที่ผ่าน withCardCounts() ต้องใช้ query คงที่
     * ไม่ว่าจะมีผู้ใช้กี่คน (ถ้ามีใครเพิ่ม lazy call ราย user ใน UserResource เคสนี้จะแดง)
     */
    public function test_userresource_collection_over_scope_uses_constant_queries(): void
    {
        $measure = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $users = User::withCardCounts()->get();
            UserResource::collection($users)->toArray(request());

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        User::factory()->count(3)->create();
        $small = $measure();

        User::factory()->count(9)->create();
        $big = $measure();

        $this->assertSame(
            $small,
            $big,
            "query count ต้องไม่โตตามจำนวนผู้ใช้ (3 คน=$small, 12 คน=$big) — N+1 อาจกลับมา"
        );
        $this->assertLessThanOrEqual(5, $big, 'preload ควรใช้ query คงที่ไม่กี่ตัว');
    }

    /**
     * posts_count นับโพสต์ในกระดานวิชาตามสิทธิ์ของผู้ชมที่ล็อกอิน
     * จำนวน query ต้องไม่โตตามจำนวนผู้ใช้ จำนวนวิชาของผู้ชม หรือจำนวนโพสต์
     */
    public function test_counting_course_posts_for_a_viewer_uses_constant_queries(): void
    {
        $viewer = User::factory()->create();
        $this->actingAs($viewer);
        $counted = 0;

        $measure = function () use (&$counted): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $counted = collect(UserResource::collection(User::withCardCounts()->get())->resolve(request()))->sum('posts_count');

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $small = $measure();

        foreach (Course::factory()->count(6)->create() as $course) {
            CourseMember::create([
                'course_id' => $course->id, 'user_id' => $viewer->id,
                'course_member_status' => 1, 'role' => 1, 'status' => 1,
            ]);
            CoursePost::create(['course_id' => $course->id, 'user_id' => $course->user_id, 'content' => 'ข้อความ', 'privacy_settings' => 3])
                ->activity()->create(['user_id' => $course->user_id, 'activity_type' => 'create_post']);
        }
        $big = $measure();

        $this->assertSame(6, $counted, 'ต้องนับโพสต์ของทุกวิชาที่ผู้ชมเป็นสมาชิก ไม่งั้นตัวเลข query ข้างล่างไม่ได้พิสูจน์อะไร');
        $this->assertSame($small, $big, "query count ต้องไม่โตตามจำนวนผู้ใช้หรือวิชาของผู้ชม (ก่อน=$small, หลัง=$big)");
        $this->assertLessThanOrEqual(5, $big, 'นับโพสต์วิชาด้วย subquery ในคิวรีเดิม ไม่ใช่ดึงวิชาของผู้ชมมาก่อน');
    }

    /**
     * endpoint /api/newsfeed (peopleMayKnow) ต้อง preload ผู้ใช้ด้วย scope
     * เพิ่มผู้ใช้ 10 คน จำนวน query ต้องแทบไม่ขยับ (ถ้า controller ถอด withCardCounts ออกจะแดง)
     */
    public function test_newsfeed_people_may_know_does_not_scale_with_user_count(): void
    {
        $viewer = User::factory()->create();

        $measure = function () use ($viewer): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($viewer, 'api')->getJson('/api/newsfeed')->assertOk();

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        User::factory()->count(3)->create();
        $small = $measure();

        User::factory()->count(10)->create();
        $big = $measure();

        // ถ้าไม่ preload: ผู้ใช้เพิ่ม 10 คน จะเพิ่ม query ~50-80 ตัว
        // slack 5 พอกันความแปรผันเล็กน้อย แต่ยังจับ regression ที่เพิ่มเป็นสิบ ๆ ได้
        $this->assertLessThanOrEqual(
            $small + 5,
            $big,
            "newsfeed query โตตามจำนวนผู้ใช้ (ผู้ใช้น้อย=$small, ผู้ใช้มาก=$big) — peopleMayKnow อาจหลุด preload"
        );
    }
}
