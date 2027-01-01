<?php

namespace Tests\Feature\Feed;

use App\Models\AcademyPost;
use App\Models\Activity;
use App\Models\CoursePost;
use App\Models\Donate;
use App\Models\DonateRecipient;
use App\Models\Post;
use App\Models\Role;
use App\Models\Share;
use App\Models\Support;
use App\Models\SupportViewer;
use App\Models\User;
use App\Services\Feed\FeedAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeedVisibilityScopeTest extends TestCase
{
    use RefreshDatabase;

    private array $users;

    private int $course;

    private int $otherCourse;

    private int $academy;

    private int $group1;

    private int $group2;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['V', 'F', 'C', 'S', 'X', 'B', 'T', 'P', 'Q'] as $name) {
            $this->users[$name] = User::factory()->create();
        }
        $this->users['V']->befriend($this->users['F']);
        $this->users['F']->acceptFriendRequest($this->users['V']);
        $this->friendship($this->users['B'], $this->users['V'], 'blocked');
        $this->course = $this->course($this->users['T']);
        $this->otherCourse = $this->course($this->users['X']);
        foreach (['V', 'C', 'B'] as $name) {
            $this->member($this->users[$name], $this->course);
        }
        $this->group1 = $this->group($this->course);
        $this->group2 = $this->group($this->course);
        $this->insert('course_group_members', [
            'course_id' => $this->course, 'group_id' => $this->group1,
            'user_id' => $this->users['V']->id, 'request_status' => 'approved',
        ]);
        $this->academy = $this->academy($this->users['T']);
        foreach (['V' => 2, 'S' => 2, 'P' => 1, 'Q' => 5] as $name => $status) {
            $this->schoolMember($this->users[$name], $this->academy, $status);
        }
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function friendship(User $sender, User $recipient, string $status): void
    {
        $this->insert('friendships', [
            'sender_type' => User::class, 'sender_id' => $sender->id,
            'recipient_type' => User::class, 'recipient_id' => $recipient->id, 'status' => $status,
        ]);
    }

    private function course(User $owner, ?User $instructor = null): int
    {
        return $this->insert('courses', [
            'user_id' => $owner->id, 'instructor_id' => ($instructor ?? $owner)->id, 'name' => fake()->uuid(),
        ]);
    }

    private function group(int $course): int
    {
        return $this->insert('course_groups', ['course_id' => $course, 'name' => fake()->uuid()]);
    }

    private function member(User $user, int $course, array $attributes = []): void
    {
        $this->insert('course_members', $attributes + [
            'user_id' => $user->id, 'course_id' => $course, 'course_member_status' => 1, 'status' => 0, 'role' => 1,
        ]);
    }

    private function academy(User $owner, array $attributes = []): int
    {
        return $this->insert('academies', $attributes + ['user_id' => $owner->id, 'name' => fake()->uuid()]);
    }

    private function schoolMember(User $user, int $academy, int $status = 2): void
    {
        $this->insert('academy_members', ['user_id' => $user->id, 'academy_id' => $academy, 'status' => $status]);
    }

    private function academyPost(User $user, int $academy, array $attributes = []): int
    {
        return $this->insert('academy_posts', $attributes + [
            'user_id' => $user->id,
            'academy_id' => $academy,
            'content' => 'academy fixture',
            'scope_type' => 'academy',
            'status' => '1',
        ]);
    }

    private function fixturePost(User $user, string $privacy = '3', int $published = 1): int
    {
        return $this->insert('posts', [
            'user_id' => $user->id, 'content' => 'visibility fixture',
            'privacy_settings' => $privacy, 'is_published' => $published,
        ]);
    }

    private function coursePost(User $user, int $course, ?int $group = null): int
    {
        return $this->insert('course_posts', [
            'user_id' => $user->id, 'course_id' => $course, 'group_id' => $group, 'content' => 'course fixture',
        ]);
    }

    private function donate(User $user, int $status = 1): int
    {
        return $this->insert('donates', [
            'user_id' => $user->id, 'amounts' => 10, 'slip' => 'fixture.png',
            'transfer_date' => '2026-12-01', 'status' => $status,
        ]);
    }

    private function share(User $user, string $type, int $id, string $privacy = 'public'): int
    {
        return $this->insert('shares', [
            'user_id' => $user->id, 'shareable_type' => $type, 'shareable_id' => $id, 'privacy' => $privacy,
        ]);
    }

    private function activity(User $user, string $type, int $id): int
    {
        return $this->insert('activities', [
            'user_id' => $user->id, 'activityable_type' => $type, 'activityable_id' => $id, 'activity_type' => 'fixture',
        ]);
    }

    private function assertFeed(User $viewer, array $expected): void
    {
        sort($expected);
        $this->assertSame($expected, Activity::forNewsfeed($viewer)->orderBy('activities.id')->pluck('activities.id')->all());
    }

    public function test_post_newsfeed_privacy_membership_publication_and_blocking(): void
    {
        $expected = [];
        foreach ([
            ['V', '1', 0, true], ['F', '2', 1, true], ['F', '3', 1, true], ['F', '1', 1, false],
            ['C', '3', 1, false], ['C', '2', 1, false], ['S', '3', 1, false],
            ['X', '3', 1, false], ['P', '3', 1, false], ['Q', '3', 1, false],
            ['B', '3', 1, false], ['F', '3', 0, false], ['T', '3', 1, false],
        ] as [$name, $privacy, $published, $visible]) {
            $user = $this->users[$name];
            $activity = $this->activity($user, Post::class, $this->fixturePost($user, $privacy, $published));
            if ($visible) {
                $expected[] = $activity;
            }
        }
        $this->assertFeed($this->users['V'], $expected);
        $this->assertSame([], Activity::forNewsfeed($this->users['V'])->where('activities.user_id', $this->users['X']->id)->pluck('activities.id')->all());
    }

    public function test_course_posts_require_approved_membership_and_group_access(): void
    {
        $v = $this->users['V'];
        $author = $this->users['C'];
        $expected = [];
        foreach ([null, $this->group1, $this->group2] as $group) {
            $id = $this->activity($author, CoursePost::class, $this->coursePost($author, $this->course, $group));
            if ($group !== $this->group2) {
                $expected[] = $id;
            }
        }
        $this->activity($author, CoursePost::class, $this->coursePost($author, $this->otherCourse));
        $pendingCourse = $this->course($this->users['X']);
        $this->member($v, $pendingCourse, ['course_member_status' => 0]);
        $this->activity($author, CoursePost::class, $this->coursePost($author, $pendingCourse));
        $own = $this->activity($v, CoursePost::class, $this->coursePost($v, $this->otherCourse, $this->group2));
        $this->assertFeed($v, [...$expected, $own]);
        $this->assertSame(3, CoursePost::visibleTo($this->users['T'])->where('course_id', $this->course)->count());
    }

    public function test_donations_use_activity_actor_and_approved_status_and_exclude_other_types(): void
    {
        $expected = [];
        foreach ([['V', 1, true], ['F', 1, true], ['X', 1, false], ['F', 0, false]] as [$name, $status, $visible]) {
            // The donor field is intentionally different from the activity actor.
            $id = $this->activity($this->users[$name], Donate::class, $this->donate($this->users['X'], $status));
            if ($visible) {
                $expected[] = $id;
            }
        }
        $this->activity($this->users['V'], DonateRecipient::class, $this->insert('donate_recipients', ['user_id' => $this->users['V']->id]));
        $expected[] = $this->activity($this->users['V'], AcademyPost::class, $this->insert('academy_posts', [
            'user_id' => $this->users['V']->id, 'academy_id' => $this->academy, 'content' => 'included academy post',
        ]));
        $this->activity($this->users['V'], User::class, $this->users['V']->id);
        $this->activity($this->users['V'], Support::class, 1);
        $this->activity($this->users['V'], SupportViewer::class, 1);
        $this->assertFeed($this->users['V'], $expected);
    }

    public function test_shares_require_both_author_audience_and_visible_supported_shareable(): void
    {
        $public = $this->fixturePost($this->users['X']);
        $private = $this->fixturePost($this->users['X'], '1');
        $restricted = $this->coursePost($this->users['C'], $this->course, $this->group2);
        $visibleCourse = $this->coursePost($this->users['C'], $this->course, $this->group1);
        $deleted = $this->fixturePost($this->users['X']);
        $deletedShare = $this->share($this->users['F'], Post::class, $deleted);
        DB::table('posts')->where('id', $deleted)->delete();
        $this->activity($this->users['F'], Share::class, $deletedShare);
        $expected = [];
        foreach ([
            ['F', 'friends', Post::class, $public, true],
            ['F', 'public', Post::class, $public, true],
            ['X', 'public', Post::class, $public, false],
            ['F', 'public', Post::class, $private, false],
            ['V', 'private', Post::class, $private, false],
            ['F', 'private', Post::class, $public, false],
            ['F', 'public', CoursePost::class, $restricted, false],
            ['F', 'public', CoursePost::class, $visibleCourse, true],
            ['F', 'public', User::class, $this->users['V']->id, false],
            ['C', 'public', Post::class, $public, false],
            ['C', 'friends', Post::class, $public, false],
            ['S', 'public', Post::class, $public, false],
            ['V', 'private', Post::class, $public, true],
        ] as [$name, $privacy, $type, $id, $visible]) {
            $user = $this->users[$name];
            $activity = $this->activity($user, Share::class, $this->share($user, $type, $id, $privacy));
            if ($visible) {
                $expected[] = $activity;
            }
        }
        $this->assertFeed($this->users['V'], $expected);
    }

    public function test_lenient_post_scope_accepts_public_strangers_and_null_viewers(): void
    {
        $v = $this->users['V'];
        $public = $this->fixturePost($this->users['X']);
        $this->fixturePost($this->users['X'], '2');
        $this->fixturePost($this->users['X'], '1');
        $own = $this->fixturePost($v, '1', 0);
        $friend = $this->fixturePost($this->users['F'], '2');
        $this->assertEqualsCanonicalizing([$public, $own, $friend], Post::visibleTo($v)->pluck('id')->all());
        $audience = FeedAudience::for($v);
        $this->assertEqualsCanonicalizing([$public, $own, $friend], Post::visibleTo($v, $audience)->pluck('id')->all());
        $this->assertSame([$public], Post::visibleTo(null)->pluck('id')->all());
    }

    public function test_academy_owner_and_non_friend_schoolmates_do_not_see_each_others_public_posts(): void
    {
        $v = User::factory()->create();
        $schoolmate = User::factory()->create();
        $academy = $this->academy($v);
        $this->schoolMember($schoolmate, $academy);
        $this->assertDatabaseMissing('academy_members', ['user_id' => $v->id]);
        $schoolmateActivity = $this->activity($schoolmate, Post::class, $this->fixturePost($schoolmate));
        $ownerActivity = $this->activity($v, Post::class, $this->fixturePost($v));
        $this->assertFeed($v, [$ownerActivity]);
        $this->assertFeed($schoolmate, [$schoolmateActivity]);
    }

    public function test_course_instructor_and_role_four_admin_sources_independently_grant_group_access(): void
    {
        foreach (['instructor', 'admin', 'inactive_admin'] as $source) {
            $v = User::factory()->create();
            $course = $this->course($this->users['X'], $source === 'instructor' ? $v : null);
            if ($source !== 'instructor') {
                $this->member($v, $course, ['course_member_status' => 0, 'role' => 4, 'status' => $source === 'admin' ? 1 : 0]);
            }
            $group = $this->group($course);
            $activity = $this->activity($this->users['X'], CoursePost::class, $this->coursePost($this->users['X'], $course, $group));
            $this->assertFeed($v, $source === 'inactive_admin' ? [] : [$activity]);
            $audience = FeedAudience::for($v);
            $this->assertSame($source === 'inactive_admin' ? [] : [$course], $audience->adminCourseIds);
        }
    }

    public function test_non_friend_instructor_public_posts_are_excluded_from_course_member_newsfeed(): void
    {
        $instructor = User::factory()->create();
        $course = $this->course($this->users['X'], $instructor);
        $this->member($this->users['V'], $course);
        $this->activity($instructor, Post::class, $this->fixturePost($instructor));
        $this->assertDatabaseMissing('course_members', ['user_id' => $instructor->id]);
        $this->assertFeed($this->users['V'], []);
    }

    public function test_accepted_friends_are_user_ids_in_either_direction(): void
    {
        $v = User::factory()->create();
        $outgoing = User::factory()->create();
        $incoming = User::factory()->create();
        $pending = User::factory()->create();
        $this->friendship($v, $outgoing, 'accepted');
        $this->friendship($incoming, $v, 'accepted');
        $this->friendship($pending, $v, 'pending');
        $this->assertEqualsCanonicalizing([$outgoing->id, $incoming->id], FeedAudience::for($v)->friendIds);
        $expected = [];
        foreach ([$outgoing, $incoming, $pending] as $user) {
            $activity = $this->activity($user, Post::class, $this->fixturePost($user, '2'));
            if ($user->id !== $pending->id) {
                $expected[] = $activity;
            }
        }
        $this->assertFeed($v, $expected);
    }

    public function test_course_member_group_id_alone_grants_group_access(): void
    {
        $v = User::factory()->create();
        $this->member($v, $this->course, ['group_id' => $this->group2]);
        $this->assertDatabaseMissing('course_group_members', ['user_id' => $v->id]);
        $activity = $this->activity($this->users['C'], CoursePost::class, $this->coursePost($this->users['C'], $this->course, $this->group2));
        $this->assertFeed($v, [$activity]);
    }

    public function test_unapproved_group_requests_do_not_grant_group_access(): void
    {
        $this->coursePost($this->users['C'], $this->course, $this->group2);
        foreach (['pending', 'rejected'] as $status) {
            $v = User::factory()->create();
            $this->member($v, $this->course);
            $this->insert('course_group_members', [
                'user_id' => $v->id, 'course_id' => $this->course, 'group_id' => $this->group2, 'request_status' => $status,
            ]);
            $this->assertSame([], FeedAudience::for($v)->groupIds);
            $this->assertSame(0, CoursePost::visibleTo($v)->where('group_id', $this->group2)->count());
        }
    }

    public function test_both_block_directions_override_all_four_allowed_activity_types(): void
    {
        $v = $this->users['V'];
        $public = $this->fixturePost($v);
        foreach ([true, false] as $viewerIsSender) {
            $blocked = User::factory()->create();
            $this->friendship($viewerIsSender ? $v : $blocked, $viewerIsSender ? $blocked : $v, 'blocked');
            $this->member($blocked, $this->course);
            $blockedPost = $this->fixturePost($blocked);
            $blockedCoursePost = $this->coursePost($blocked, $this->course);
            $this->activity($blocked, Post::class, $blockedPost);
            $this->activity($blocked, CoursePost::class, $blockedCoursePost);
            $this->activity($blocked, Donate::class, $this->donate($blocked));
            $this->activity($blocked, Share::class, $this->share($blocked, Post::class, $public));
            $this->activity($this->users['F'], Share::class, $this->share($this->users['F'], Post::class, $blockedPost));
            $this->activity($this->users['F'], Share::class, $this->share($this->users['F'], CoursePost::class, $blockedCoursePost));
            $audience = FeedAudience::for($v);
            $this->assertNotContains($blocked->id, $audience->friendIds);
            $this->assertContains($blocked->id, $audience->blockedIds);
            $this->assertSame(0, Post::inNewsfeedOf($v, $audience)->where('posts.user_id', $blocked->id)->count());
            $this->assertSame(1, CoursePost::visibleTo($v, $audience)->where('course_posts.user_id', $blocked->id)->count());
            $this->assertSame(1, Post::visibleTo($v, $audience)->where('posts.user_id', $blocked->id)->count());
            $this->assertSame(0, Share::inNewsfeedOf($v, $audience)->where('shares.user_id', $this->users['F']->id)->count());
        }
        $this->assertFeed($v, []);
    }

    public function test_super_admin_gets_no_implicit_audience(): void
    {
        $v = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin']);
        $v->roles()->attach($role->id);
        $this->assertTrue($v->isSuperAdmin());
        $this->activity($this->users['C'], CoursePost::class, $this->coursePost($this->users['C'], $this->course));
        $this->activity($this->users['X'], Post::class, $this->fixturePost($this->users['X']));
        $this->assertFeed($v, []);
    }

    public function test_empty_audience_sees_only_eligible_own_activities(): void
    {
        $v = User::factory()->create();
        $public = $this->fixturePost($this->users['X']);
        $expected = [
            $this->activity($v, Post::class, $this->fixturePost($v, '1', 0)),
            $this->activity($v, CoursePost::class, $this->coursePost($v, $this->otherCourse)),
            $this->activity($v, Donate::class, $this->donate($v)),
            $this->activity($v, Share::class, $this->share($v, Post::class, $public, 'private')),
        ];
        $this->activity($this->users['X'], Post::class, $public);
        $this->activity($this->users['X'], CoursePost::class, $this->coursePost($this->users['X'], $this->otherCourse));
        $this->activity($this->users['X'], Donate::class, $this->donate($this->users['X']));
        $this->activity($this->users['X'], Share::class, $this->share($this->users['X'], Post::class, $public));
        $audience = FeedAudience::for($v);
        foreach (['friendIds', 'blockedIds', 'courseIds', 'adminCourseIds', 'groupIds', 'academyIds'] as $property) {
            $this->assertSame([], $audience->$property);
        }
        $this->assertFeed($v, $expected);
    }

    public function test_audience_query_count_is_bounded_and_constant_for_two_and_six_courses(): void
    {
        $v = User::factory()->create();
        $counts = [];
        for ($i = 1; $i <= 6; $i++) {
            $course = $this->course($this->users['T']);
            $this->member($v, $course);
            if (! in_array($i, [2, 6], true)) {
                continue;
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $audience = FeedAudience::for($v);
                $counts[] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
            $this->assertCount($i, $audience->courseIds);
            $this->assertLessThanOrEqual(10, end($counts));
        }
        $this->assertSame($counts[0], $counts[1]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            Activity::forNewsfeed($v, $audience)->pluck('activities.id');
            $this->assertCount(1, DB::getQueryLog(), 'Passing an audience must not reload any audience sources.');
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_posts_index_preserves_publication_and_user_filters(): void
    {
        $v = $this->users['V'];
        $unpublished = $this->fixturePost($v, '1', 0);
        $own = $this->fixturePost($v, '1');
        $friend = $this->fixturePost($this->users['F'], '2');
        $stranger = $this->fixturePost($this->users['X']);
        $response = $this->actingAs($v, 'api')->getJson('/api/posts')->assertOk();
        $ids = collect($response->json('posts'))->pluck('id')->all();
        $this->assertNotContains($unpublished, $ids);
        $this->assertEqualsCanonicalizing([$own, $friend, $stranger], $ids);
        $response = $this->actingAs($v, 'api')->getJson('/api/posts?user_id='.$this->users['F']->id)->assertOk();
        $this->assertSame([$friend], collect($response->json('posts'))->pluck('id')->all());
    }

    public function test_academy_posts_visible_to_approved_members_non_friend_schoolmates_and_owners(): void
    {
        $v = $this->users['V'];
        $t = $this->users['T'];
        $s = $this->users['S'];

        $this->assertNotContains($s->id, FeedAudience::for($v)->friendIds);

        $ownerPost = $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy));
        $schoolmatePost = $this->activity($s, AcademyPost::class, $this->academyPost($s, $this->academy));
        // privacy_settings ต้องไม่ถูกกรองบน academy_posts
        $nonPublicPrivacyPost = $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, [
            'privacy_settings' => '1',
        ]));

        // โรงเรียนที่ V เป็นเจ้าของเอง (ไม่มีแถวใน academy_members)
        $ownedAcademy = $this->academy($v);
        $this->assertDatabaseMissing('academy_members', ['user_id' => $v->id, 'academy_id' => $ownedAcademy]);
        $ownedAcademyPost = $this->activity($v, AcademyPost::class, $this->academyPost($v, $ownedAcademy));

        $this->assertFeed($v, [$ownerPost, $schoolmatePost, $nonPublicPrivacyPost, $ownedAcademyPost]);
    }

    public function test_academy_posts_exclude_other_academies_non_academy_scopes_inactive_archived_and_muted_groups(): void
    {
        $v = $this->users['V'];
        $t = $this->users['T'];
        $x = $this->users['X'];

        $visible = $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy));

        // 1. โรงเรียนอื่นที่ V ไม่ได้สังกัด
        $otherAcademy = $this->academy($x);
        $this->activity($x, AcademyPost::class, $this->academyPost($x, $otherAcademy));

        // 2. scope_type ที่ไม่ใช่ 'academy' (department / classroom)
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, [
            'scope_type' => 'department',
            'scope_id' => 10,
        ]));
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, [
            'scope_type' => 'classroom',
            'scope_id' => 20,
        ]));

        // 3. status ที่ไม่ใช่ '1'
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, ['status' => '0']));
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, ['status' => 'draft']));

        // 4. โรงเรียนที่ถูกเก็บถาวร (archived_at ไม่เป็น null) ทั้งแบบสมาชิกและแบบเจ้าของ
        $archivedMemberAcademy = $this->academy($t, ['archived_at' => now()->subDay()]);
        $this->schoolMember($v, $archivedMemberAcademy, 2);
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $archivedMemberAcademy));

        $archivedOwnedAcademy = $this->academy($v, ['archived_at' => now()->subDay()]);
        $this->activity($v, AcademyPost::class, $this->academyPost($v, $archivedOwnedAcademy));

        // 5. กลุ่มที่ V กด mute ไว้ต้องไม่เห็น ส่วนกลุ่มที่ไม่ได้ mute ต้องยังเห็น
        $mutedGroup = $this->insert('academy_groups', [
            'academy_id' => $this->academy,
            'name' => 'ฝ่ายที่ถูกปิดเสียง',
            'type' => 'department',
        ]);
        $unmutedGroup = $this->insert('academy_groups', [
            'academy_id' => $this->academy,
            'name' => 'ฝ่ายปกติ',
            'type' => 'department',
        ]);
        $this->insert('user_muted_groups', [
            'user_id' => $v->id,
            'academy_group_id' => $mutedGroup,
        ]);

        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, [
            'posted_as_group_id' => $mutedGroup,
        ]));
        $unmutedGroupPost = $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy, [
            'posted_as_group_id' => $unmutedGroup,
        ]));

        // 6. ผู้โพสต์ที่ถูกบล็อกต้องถูกตัดออกโดยตัวกรอง blockedIds
        $this->schoolMember($this->users['B'], $this->academy, 2);
        $this->activity($this->users['B'], AcademyPost::class, $this->academyPost($this->users['B'], $this->academy));

        $this->assertFeed($v, [$visible, $unmutedGroupPost]);
    }

    public function test_academy_posts_exclude_unapproved_members_and_users_with_empty_academy_ids(): void
    {
        $t = $this->users['T'];
        $this->activity($t, AcademyPost::class, $this->academyPost($t, $this->academy));

        // P (status = 1 ยังไม่อนุมัติ) และ Q (status = 5) ต้องไม่เห็นข่าวโรงเรียนเลย
        $this->assertSame([], FeedAudience::for($this->users['P'])->academyIds);
        $this->assertSame([], FeedAudience::for($this->users['Q'])->academyIds);
        $this->assertFeed($this->users['P'], []);
        $this->assertFeed($this->users['Q'], []);

        // คนที่ไม่ได้สังกัดโรงเรียนไหนเลย (academyIds ว่าง) ต้องไม่คืนแถวใด ๆ
        $outsider = User::factory()->create();
        $audience = FeedAudience::for($outsider);
        $this->assertSame([], $audience->academyIds);
        $this->assertSame(0, AcademyPost::inNewsfeedOf($outsider, $audience)->count());
        $this->assertFeed($outsider, []);
    }
}
