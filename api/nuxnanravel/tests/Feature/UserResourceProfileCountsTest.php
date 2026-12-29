<?php

namespace Tests\Feature;

use App\Http\Resources\UserProfileResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserResourceProfileCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_direction_friendships_count_people_in_both_resources(): void
    {
        $owner = User::factory()->create();
        $profile = UserProfile::create(['user_id' => $owner->id, 'visits' => 23]);
        $friends = User::factory()->count(3)->create();
        // ผสมทั้งฝั่งส่งคำขอและฝั่งรับคำขอ (คู่ละแถวเดียวตาม unique index)
        foreach ($friends as $index => $friend) {
            if ($index % 2 === 0) {
                $this->friendship($owner, $friend);
            } else {
                $this->friendship($friend, $owner);
            }
        }
        $this->friendship($owner, User::factory()->create(), 'pending');
        $this->friendship($owner, User::factory()->create(), 'denied');
        $this->friendship(User::factory()->create(), $owner, 'pending');
        $this->friendship(User::factory()->create(), $owner, 'denied');
        $request = $this->ownerRequest($owner);
        $header = (new UserProfileResource($profile))->resolve($request);
        $plain = (new UserResource($owner))->resolve($request);
        $preloaded = (new UserResource(User::withCardCounts()->findOrFail($owner->id)))->resolve($request);

        fwrite(STDOUT, "\nFriend counts: profile={$header['friends_count']}, fallback={$plain['friends_count']}, preload={$preloaded['friends_count']}, expected=3\n");
        $this->assertSame(3, $header['friends_count']);
        $this->assertSame($header['friends_count'], $plain['friends_count']);
        $this->assertSame($header['friends_count'], $preloaded['friends_count']);
        $this->assertSame(3, $preloaded['friends']);
    }

    public function test_scope_matches_friend_builder_for_nonfriends_self_and_deleted_users(): void
    {
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $this->friendship($owner, $friend);
        $this->friendship($owner, $owner);
        $this->friendship($owner, User::factory()->create(), 'pending');
        $this->friendship(User::factory()->create(), $owner, 'denied');
        $deleted = User::factory()->create();
        $this->friendship($owner, $deleted);
        $deleted->delete();
        $this->friendship(User::factory()->create(), User::factory()->create());

        $expected = $owner->getFriendsQueryBuilder()->count();
        $this->assertSame(1, $expected);
        $this->assertSame($expected, (int) User::withCardCounts()->findOrFail($owner->id)->friends_count);
    }

    public function test_fallback_friend_count_is_memoized_across_both_aliases(): void
    {
        $owner = User::factory()->create();
        $this->friendship($owner, User::factory()->create());
        $resource = new UserResource($owner->load('profile', 'roles', 'plearndAdmin')->loadCount(['posts', 'followers', 'following']));
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $data = $resource->resolve($this->ownerRequest($owner));
            $resource->resolve($this->ownerRequest($owner));
            $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'friendships'));
        } finally {
            DB::disableQueryLog();
        }
        fwrite(STDOUT, "\nFallback friendship reads across two serializations: {$queries->count()}, expected=1\n");
        $this->assertSame(1, $data['friends_count']);
        $this->assertSame(1, $data['friends']);
        $this->assertCount(1, $queries);
    }

    public function test_visits_use_profile_for_fallback_and_preloaded_resources(): void
    {
        $owner = User::factory()->create();
        $profile = UserProfile::create(['user_id' => $owner->id, 'visits' => 23]);
        $request = $this->ownerRequest($owner);
        $header = (new UserProfileResource($profile))->resolve($request);
        foreach ([$owner, User::withCardCounts()->findOrFail($owner->id)] as $user) {
            $user->setAttribute('visits_count', 999);
            $user->setAttribute('visits', 999);
            $data = (new UserResource($user))->resolve($request);
            fwrite(STDOUT, "\nVisits: profile={$header['visits_count']}, user={$data['visits_count']}, expected=23\n");
            $this->assertSame(23, $data['visits_count']);
            $this->assertSame((int) $header['visits_count'], $data['visits']);
        }
    }

    public function test_missing_profile_visits_are_null_but_real_zero_is_preserved(): void
    {
        $owner = User::factory()->create();
        $request = $this->ownerRequest($owner);
        $data = (new UserResource(User::withCardCounts()->findOrFail($owner->id)))->resolve($request);
        $this->assertNull($data['visits_count']);
        $this->assertNull($data['visits']);
        UserProfile::create(['user_id' => $owner->id, 'visits' => 0]);
        $data = (new UserResource(User::withCardCounts()->findOrFail($owner->id)))->resolve($request);
        $this->assertSame(0, $data['visits_count']);
        $this->assertSame(0, $data['visits']);
    }

    private function ownerRequest(User $owner): Request
    {
        return Request::create('/api/profile')->setUserResolver(fn () => $owner);
    }

    private function friendship(User $sender, User $recipient, string $status = 'accepted'): void
    {
        DB::table('friendships')->insert([
            'sender_type' => $sender->getMorphClass(),
            'sender_id' => $sender->id,
            'recipient_type' => $recipient->getMorphClass(),
            'recipient_id' => $recipient->id,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_posts_count_uses_the_same_definition_as_the_profile_header(): void
    {
        $owner = User::factory()->create();
        $profile = UserProfile::create(['user_id' => $owner->id]);
        // เลียนแบบ user 2 บน dev: ไม่มีแถวในตาราง posts เลย มีแต่โพสต์ในคอร์ส
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 3);
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 3);
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 2);
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 1);
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 3);
        // กิจกรรมที่ไม่ใช่โพสต์ต้องไม่ถูกนับ (สูตรของ /api/profile/stats นับรวมพวกนี้ = 261)
        DB::table('activities')->insert([
            'user_id' => $owner->id,
            'activityable_type' => 'App\\Models\\Donate',
            'activityable_id' => 999,
            'activity_type' => 'donate',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // นิยามเดิม (relation posts) ให้ 1 ส่วนนิยามของหน้าโปรไฟล์ให้ 5 — นี่คือช่องว่างที่ทำให้แถบข้างกับหัวโปรไฟล์ไม่ตรงกัน
        $this->assertSame(1, $owner->posts()->count(), 'นิยามเดิมนับได้แค่แถวในตาราง posts');

        $this->actingAs($owner);
        $request = $this->ownerRequest($owner);
        $header = (new UserProfileResource($profile))->resolve($request);
        $plain = (new UserResource($owner))->resolve($request);
        $preloaded = (new UserResource(User::withCardCounts()->findOrFail($owner->id)))->resolve($request);

        fwrite(STDOUT, "\nPost counts (owner): profile={$header['posts_count']}, fallback={$plain['posts_count']}, preload={$preloaded['posts_count']}, expected=5\n");
        $this->assertSame(5, $header['posts_count']);
        $this->assertSame($header['posts_count'], $plain['posts_count']);
        $this->assertSame($header['posts_count'], $preloaded['posts_count']);
        $this->assertSame(5, $preloaded['posts']);
    }

    public function test_posts_count_shows_only_public_posts_to_other_people(): void
    {
        $owner = User::factory()->create();
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 3);
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 3);
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 2);
        // โพสต์ส่วนตัวในตาราง posts: นิยามเดิมนับให้ 1 ทั้งที่คนนอกไม่ควรเห็น
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 1);
        // โพสต์ในกระดานวิชาบันทึกเป็น 3 เสมอ แต่คนนอกวิชาเปิดอ่านไม่ได้ จึงต้องไม่ถูกนับ (ดู ProfileCoursePostsTest)
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 3);

        $stranger = User::factory()->create();
        $this->actingAs($stranger);
        $request = $this->ownerRequest($stranger);

        $plain = (new UserResource($owner))->resolve($request);
        $preloaded = (new UserResource(User::withCardCounts()->findOrFail($owner->id)))->resolve($request);

        fwrite(STDOUT, "\nPost counts (stranger): fallback={$plain['posts_count']}, preload={$preloaded['posts_count']}, expected=2\n");
        $this->assertSame(2, $plain['posts_count']);
        $this->assertSame(2, $preloaded['posts_count']);
    }

    /** ล็อกอินเป็นเส้นทางสาธารณะ เจ้าของบัญชีต้องไม่ถูกนับแบบคนนอก เพราะแถบข้างอ่านเลขนี้ทันทีหลังล็อกอิน */
    public function test_the_login_response_counts_every_post_of_the_account_owner(): void
    {
        $owner = User::factory()->create();
        $this->activityFor($owner, 'course_posts', 'App\\Models\\CoursePost', 3);
        $this->activityFor($owner, 'posts', 'App\\Models\\Post', 1);

        $this->postJson('/api/login', ['login' => $owner->email, 'password' => 'password'])->assertOk()
            ->assertJsonPath('user.posts_count', 2);
    }

    private function activityFor(User $user, string $table, string $morphType, int $privacy): void
    {
        $row = ['user_id' => $user->id, 'privacy_settings' => $privacy, 'created_at' => now(), 'updated_at' => now()];

        if ($table === 'posts') {
            $row['content'] = 'เนื้อหาทดสอบ';
        }

        $id = DB::table($table)->insertGetId($row);

        DB::table('activities')->insert([
            'user_id' => $user->id,
            'activityable_type' => $morphType,
            'activityable_id' => $id,
            'activity_type' => 'post',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
