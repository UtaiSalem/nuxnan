<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseMember;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.2 — แท็บ "ใบประกาศ" ของโปรไฟล์
 * ใช้ประตูเดียวกับแท็บการเรียนตาม D1 · ส่งเฉพาะใบที่ status = issued
 */
class ProfileCertificatesTabTest extends TestCase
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
            'name' => uniqid('CertAcademy_'),
            'user_id' => $this->owner->id,
        ]);
    }

    private function certificate(string $courseName, array $attrs = []): CourseCertificate
    {
        $course = Course::create([
            'user_id' => $this->owner->id,
            'instructor_id' => $this->owner->id,
            'academy_id' => $this->academy->id,
            'name' => $courseName,
            'status' => 1,
        ]);

        $member = CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $this->owner->id,
            'role' => 1,
            'status' => 1,
            'completion_status' => 'completed',
        ]);

        return CourseCertificate::create(array_merge([
            'certificate_number' => uniqid('CERT-'),
            'course_member_id' => $member->id,
            'course_id' => $course->id,
            'student_id' => $this->owner->id,
            'type' => CourseCertificate::TYPE_COMPLETION,
            'grade' => 'A',
            'student_name' => 'นักเรียนทดสอบ',
            'course_title' => $courseName,
            'completion_date' => now()->subDay(),
            'issue_date' => now(),
            'verification_code' => uniqid('VC'),
            'status' => CourseCertificate::STATUS_ISSUED,
        ], $attrs));
    }

    private function certificates(?User $viewer, string $query = ''): TestResponse
    {
        $url = "/api/users/{$this->owner->id}/certificates".$query;

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    public function test_it_uses_the_same_gate_as_the_learning_tab(): void
    {
        $this->certificate('Thai');

        // ค่าเริ่มต้นคือ friends ตาม D1 — ใบประกาศถือเป็นส่วนหนึ่งของข้อมูลการเรียน
        $this->certificates($this->stranger)->assertStatus(403)->assertJsonPath('code', 'LEARNING_HIDDEN');
        $this->certificates($this->friend)->assertStatus(200);
        $this->certificates($this->owner)->assertStatus(200);
    }

    public function test_a_guest_must_log_in_first(): void
    {
        $this->certificate('Thai');
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $this->certificates(null)->assertStatus(401);
    }

    public function test_private_learning_hides_certificates_from_friends_too(): void
    {
        $this->certificate('Thai');
        $this->ownerProfile->update(['learning_visibility' => 'private']);

        $this->certificates($this->friend)->assertStatus(403);
        $this->certificates($this->owner)->assertStatus(200);
    }

    public function test_only_issued_certificates_are_listed(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $this->certificate('Issued');
        $this->certificate('Draft', ['status' => CourseCertificate::STATUS_DRAFT]);
        $this->certificate('Revoked', [
            'status' => CourseCertificate::STATUS_REVOKED,
            'revoked_at' => now(),
            'revocation_reason' => 'ออกผิดคน',
        ]);
        $this->certificate('Expired', ['status' => CourseCertificate::STATUS_EXPIRED]);

        $titles = array_column(
            $this->certificates($this->stranger)->assertStatus(200)->json('certificates.data'),
            'course_title'
        );

        $this->assertSame(['Issued'], $titles);
    }

    public function test_it_sends_the_verification_code_but_no_grade_even_to_the_owner(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);
        $certificate = $this->certificate('Thai', ['score' => 91.5, 'grade_point' => 4]);

        $response = $this->certificates($this->owner)->assertStatus(200);
        $body = $response->getContent();

        // รหัสยืนยันต้องส่งไป เพื่อให้กดไปหน้าตรวจสอบสาธารณะได้
        $response->assertJsonPath('certificates.data.0.verification_code', $certificate->verification_code);
        $response->assertJsonPath('certificates.data.0.is_valid', true);

        foreach (['grade_point', 'score', '91.5', '"grade"'] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
    }

    public function test_an_expiry_date_in_the_past_marks_the_certificate_invalid(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);
        $this->certificate('Thai', ['expires_at' => now()->subDay()]);

        // ยัง status = issued อยู่ จึงยังอยู่ในรายการ แต่ต้องบอกว่าใช้รับรองไม่ได้แล้ว
        $this->certificates($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('certificates.data.0.is_valid', false);
    }

    public function test_certificates_of_other_people_are_not_leaked(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);
        $this->certificate('Mine');

        $other = $this->certificate('SomeoneElse', ['student_id' => $this->stranger->id]);

        $titles = array_column($this->certificates($this->stranger)->json('certificates.data'), 'course_title');
        $this->assertSame(['Mine'], $titles);
        $this->assertNotNull($other->fresh());
    }

    public function test_it_does_not_run_a_query_per_certificate(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        foreach (range(1, 3) as $i) {
            $this->certificate("C{$i}");
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->certificates($this->stranger)->assertStatus(200);
        $forThree = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(4, 9) as $i) {
            $this->certificate("C{$i}");
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->certificates($this->stranger)->assertStatus(200);
        $forNine = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($forThree, $forNine, 'จำนวน query ต้องไม่โตตามจำนวนใบประกาศ');
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/no-such-user-xyz/certificates')
            ->assertStatus(404);
    }

    public function test_empty_state_is_an_empty_list_not_an_error(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        // ยังไม่มีใครเรียนจบเลยบน prod — แท็บนี้จะว่างทั้งหมดตอนเปิดใช้
        $this->certificates($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'certificates.data');
    }
}
