<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Models\Academy;
use App\Models\Advert;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestCampaignTrackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        config([
            'campaign.guest.rate_limits.track_per_minute' => 60,
            'campaign.guest.rate_limits.requests_per_hour' => 20,
            'campaign.guest.rate_limits.resubmit_per_hour' => 5,
        ]);
        foreach (['SUPER_ADMIN', 'ADMIN', 'PLEARND_ADMIN', 'MEMBER'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    private function campaign(array $overrides = []): Advert
    {
        $course = Course::factory()->create([
            'status' => 1, 'end_date' => null, 'academy_id' => Academy::factory()->create()->id,
        ]);
        $campaign = Advert::factory()->create(array_merge([
            'user_id' => null, 'advertiser_id' => null, 'scope_type' => 'course', 'campaign_type' => 'advertisement',
            'course_id' => $course->id, 'academy_id' => $course->academy_id,
            'tracking_token' => bin2hex(random_bytes(32)),
            'review_status' => 'rejected', 'payment_status' => 'pending_slip', 'status' => 2,
            'rejection_reason' => 'แก้ไขสลิป', 'reviewed_by' => User::factory()->create()->id, 'reviewed_at' => now()->subDay(),
            'guest_name' => 'ร้านทดสอบ', 'guest_email' => 'private@example.test', 'guest_phone' => '0812345678',
            'guest_transfer_ref' => 'private-ref', 'slip' => 'old-slip.png', 'media_image' => 'old-media.png',
            'description' => 'รายละเอียดเดิม', 'media_link' => 'https://example.test/original',
            'remaining_views' => 80, 'total_views' => 100, 'active_from' => null, 'active_until' => null,
            'transfer_date' => '2026-01-01', 'transfer_time' => '09:00',
        ], $overrides));
        Storage::disk('local')->put('images/adverts/slips/old-slip.png', 'old slip');
        Storage::disk('public')->put('images/adverts/medias/old-media.png', 'old media');

        return $campaign;
    }

    private function url(Advert $campaign): string
    {
        return '/api/campaigns/track/'.$campaign->tracking_token;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'slip' => UploadedFile::fake()->image('new-slip.png'),
            'transfer_date' => today()->toDateString(), 'transfer_time' => '12:34',
        ], $overrides);
    }

    private function authenticate(string $role = 'MEMBER'): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));
    }

    private function assertTrackingHeaders($response): void
    {
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    private function assertOnlyOldFiles(): void
    {
        $this->assertSame(['images/adverts/slips/old-slip.png'], Storage::disk('local')->allFiles());
        $this->assertSame(['images/adverts/medias/old-media.png'], Storage::disk('public')->allFiles());
    }

    public function test_tracking_is_private_and_identical_with_another_users_jwt(): void
    {
        $campaign = $this->campaign();
        $response = $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('campaign.can_resubmit', true)->assertJsonPath('campaign.requires_slip', true)
            ->assertJsonPath('campaign.course.title', $campaign->course->name);
        $this->assertTrackingHeaders($response);
        foreach (['id', 'user_id', 'advertiser_id', 'guest_name', 'guest_email', 'guest_phone', 'guest_transfer_ref',
            'tracking_token', 'slip', 'has_slip', 'transfer_date', 'transfer_time', 'reviewer', 'reviewed_by', 'viewers', 'delivery_events'] as $field) {
            $this->assertArrayNotHasKey($field, $response->json('campaign'));
        }
        foreach (['old-slip.png', $campaign->guest_email, $campaign->guest_phone, $campaign->guest_transfer_ref, $campaign->tracking_token] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
        $this->authenticate();
        $this->assertSame($response->json(), $this->getJson($this->url($campaign))->assertOk()->json());
    }

    public static function missingTokens(): array
    {
        return [['abc'], [str_repeat('a', 63)], [str_repeat('A', 64)], [str_repeat('f', 64)]];
    }

    #[DataProvider('missingTokens')]
    public function test_missing_tokens_return_private_404_before_validation(string $token): void
    {
        $url = '/api/campaigns/track/'.$token;
        foreach ([$this->getJson($url), $this->postJson($url.'/resubmit', []), $this->postJson($url.'/resubmit', ['hp_website' => 'x'])] as $response) {
            $response->assertNotFound()->assertExactJson(['success' => false, 'message' => 'ไม่พบรายการโฆษณานี้']);
            $this->assertTrackingHeaders($response);
        }
    }

    public static function nonGuestRows(): array
    {
        return [['user_id'], ['advertiser_id'], ['scope_type'], ['campaign_type']];
    }

    #[DataProvider('nonGuestRows')]
    public function test_scope_excludes_non_guest_course_advertisements(string $field): void
    {
        $value = match ($field) {
            'scope_type' => 'public', 'campaign_type' => 'support', default => User::factory()->create()->id,
        };
        $campaign = $this->campaign($field === 'campaign_type' ? [] : [$field => $value]);
        if ($field === 'campaign_type') {
            DB::table('adverts')->where('id', $campaign->id)->update(['campaign_type' => $value]);
        }
        $this->getJson($this->url($campaign))->assertNotFound();
        $this->postJson($this->url($campaign).'/resubmit', $this->payload())->assertNotFound();
    }

    public static function states(): array
    {
        return [
            'rejected' => [[], 'rejected'],
            'pending' => [['review_status' => 'pending'], 'pending_review'],
            'approved awaiting payment' => [['review_status' => 'approved'], 'pending_review'],
            'exhausted' => [['review_status' => 'approved', 'payment_status' => 'paid', 'remaining_views' => 0], 'completed'],
            'expired' => [['review_status' => 'approved', 'payment_status' => 'paid', 'active_until' => 'past'], 'completed'],
            'scheduled' => [['review_status' => 'approved', 'payment_status' => 'paid', 'active_from' => 'future'], 'scheduled'],
            'live' => [['review_status' => 'approved', 'payment_status' => 'paid'], 'live'],
        ];
    }

    #[DataProvider('states')]
    public function test_state_and_rejection_reason(array $overrides, string $state): void
    {
        if (isset($overrides['active_until'])) {
            $overrides['active_until'] = now()->subMinute();
        }
        if (isset($overrides['active_from'])) {
            $overrides['active_from'] = now()->addDay();
        }
        $campaign = $this->campaign($overrides);
        $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.state', $state)
            ->assertJsonPath('campaign.rejection_reason', $state === 'rejected' ? 'แก้ไขสลิป' : null);
    }

    public function test_get_throttle_headers_and_expiry(): void
    {
        $this->freezeTime();
        $campaign = $this->campaign();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson($this->url($campaign))->assertOk();
        }
        $this->assertTrackingHeaders($this->getJson($this->url($campaign))->assertStatus(429));
        $this->travel(61)->seconds();
        $this->getJson($this->url($campaign))->assertOk();
    }

    public function test_resubmit_replaces_slip_keeps_old_files_and_writes_private_audit_with_jwt(): void
    {
        $campaign = $this->campaign();
        $this->authenticate();
        $this->assertTrackingHeaders($this->postJson($this->url($campaign).'/resubmit', $this->payload())->assertOk()
            ->assertJsonPath('campaign.state', 'pending_review'));
        $campaign->refresh();
        $this->assertSame(CampaignReviewStatus::PENDING, $campaign->review_status);
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $campaign->payment_status);
        $this->assertEquals(0, $campaign->status);
        foreach (['rejection_reason', 'reviewed_by', 'reviewed_at', 'guest_transfer_ref', 'user_id', 'advertiser_id'] as $field) {
            $this->assertNull($campaign->$field);
        }
        $this->assertNotNull($campaign->resubmitted_at);
        $this->assertSame(today()->toDateString(), substr((string) $campaign->getRawOriginal('transfer_date'), 0, 10));
        $this->assertStringStartsWith('12:34', $campaign->transfer_time);
        $this->assertNotSame('old-slip.png', $campaign->getRawOriginal('slip'));
        Storage::disk('local')->assertExists('images/adverts/slips/'.$campaign->getRawOriginal('slip'));
        Storage::disk('local')->assertExists('images/adverts/slips/old-slip.png');
        $audit = AuditLog::where('action', 'advert.guest_resubmitted')
            ->where('entity_type', Advert::class)
            ->where('entity_id', $campaign->id)
            ->sole();
        $this->assertNull($audit->user_id);
        $this->assertNull($audit->academy_id);
        $this->assertNull($audit->metadata);
        $this->assertNotNull($audit->created_at);
        $this->assertSame('/api/campaigns/track/[token]/resubmit', $audit->url);
        $this->assertStringNotContainsString($campaign->tracking_token, $audit->toJson());
        $this->assertSame('old-slip.png', $audit->old_values['slip']);
        $this->assertSame('แก้ไขสลิป', $audit->old_values['rejection_reason']);
        $this->assertSame(array_keys($audit->old_values), array_keys($audit->new_values));
        $this->assertSame($campaign->getRawOriginal('slip'), $audit->new_values['slip']);
        $this->assertArrayHasKey('slip', $audit->changed_fields);
        $this->assertFalse(AuditLog::forAcademy($campaign->academy_id)->whereKey($audit->id)->exists());
        $this->authenticate('SUPER_ADMIN');
        $this->patchJson('/api/campaigns/'.$campaign->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
    }

    public function test_content_edits_preserve_omitted_fields_and_ignore_forged_package_and_identity(): void
    {
        $campaign = $this->campaign();
        $before = $campaign->fresh()->getRawOriginal();
        $forged = ['budget_amount' => 1, 'total_views' => 900, 'duration' => 60, 'course_id' => 999,
            'tracking_token' => str_repeat('e', 64), 'guest_email' => 'evil@example.test', 'remaining_views' => 999,
            'user_id' => 999, 'advertiser_id' => 999, 'academy_id' => 999, 'amounts' => 999, 'guest_name' => 'evil', 'guest_phone' => '999'];
        $this->postJson($this->url($campaign).'/resubmit', $this->payload(array_merge($forged, [
            'title' => 'ชื่อใหม่', 'media_image' => UploadedFile::fake()->image('new-media.webp'),
        ])))->assertOk();
        $campaign->refresh();
        foreach (array_keys($forged) as $field) {
            $this->assertSame($before[$field], $campaign->getRawOriginal($field), $field);
        }
        $this->assertSame('ชื่อใหม่', $campaign->title);
        $this->assertSame($before['description'], $campaign->description);
        $this->assertSame($before['media_link'], $campaign->media_link);
        Storage::disk('public')->assertExists('images/adverts/medias/old-media.png');
        Storage::disk('public')->assertExists('images/adverts/medias/'.$campaign->getRawOriginal('media_image'));
        $audit = AuditLog::where('action', 'advert.guest_resubmitted')
            ->where('entity_type', Advert::class)
            ->where('entity_id', $campaign->id)
            ->sole();
        $this->assertSame('old-media.png', $audit->old_values['media_image']);
    }

    public function test_paid_resubmit_requires_content_and_prohibits_payment_fields(): void
    {
        $campaign = $this->campaign(['payment_status' => 'paid']);
        $url = $this->url($campaign).'/resubmit';
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('title');
        foreach (['slip' => UploadedFile::fake()->image('slip.png'), 'transfer_date' => '2026-01-02',
            'transfer_time' => '10:00', 'guest_transfer_ref' => 'new'] as $field => $value) {
            $this->postJson($url, ['title' => 'ใหม่', $field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($url, ['title' => 'ใหม่'])->assertOk()->assertJsonPath('campaign.requires_slip', false);
        $campaign->refresh();
        $this->assertSame(CampaignPaymentStatus::PAID, $campaign->payment_status);
        $this->assertEquals(80, $campaign->remaining_views);
        $this->assertSame('old-slip.png', $campaign->getRawOriginal('slip'));
        $this->assertSame('2026-01-01', substr((string) $campaign->getRawOriginal('transfer_date'), 0, 10));
        $this->assertSame('private-ref', $campaign->guest_transfer_ref);
        $this->assertOnlyOldFiles();
    }

    public function test_m2_approve_consume_pause_reject_resubmit_approve_preserves_payment_and_views(): void
    {
        $campaign = $this->campaign(['review_status' => 'pending']);
        $date = substr((string) $campaign->getRawOriginal('transfer_date'), 0, 10);
        $this->authenticate('SUPER_ADMIN');
        $url = '/api/campaigns/'.$campaign->id.'/review';
        $this->patchJson($url, [
            'action' => 'approve',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
        $campaign->refresh()->update(['remaining_views' => 37]);
        $this->patchJson($url, ['action' => 'pause'])->assertOk();
        $this->patchJson($url, [
            'action' => 'reject',
            'rejection_reason' => 'แก้ข้อความ',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
        $this->postJson($this->url($campaign).'/resubmit', ['title' => 'แก้แล้ว'])->assertOk();
        $this->patchJson($url, [
            'action' => 'approve',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
        $campaign->refresh();
        $this->assertSame(CampaignPaymentStatus::PAID, $campaign->payment_status);
        $this->assertSame(CampaignReviewStatus::APPROVED, $campaign->review_status);
        $this->assertEquals(37, $campaign->remaining_views);
        $this->assertSame($date, substr((string) $campaign->getRawOriginal('transfer_date'), 0, 10));
        $this->assertNull($campaign->refunded_at);
    }

    public static function blockedRows(): array
    {
        return [
            [['payment_status' => 'paid', 'remaining_views' => 0], 'no_remaining_views'],
            [['payment_status' => 'unpaid'], 'payment_unavailable'],
            [['review_status' => 'pending', 'payment_status' => 'unpaid'], 'not_rejected'],
            [['review_status' => 'approved'], 'not_rejected'],
        ];
    }

    #[DataProvider('blockedRows')]
    public function test_blocked_reasons_precede_validation_and_file_storage(array $overrides, string $reason): void
    {
        $campaign = $this->campaign($overrides);
        $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.can_resubmit', false)
            ->assertJsonPath('campaign.resubmit_blocked_reason', $reason);
        $this->assertTrackingHeaders($this->postJson($this->url($campaign).'/resubmit', $this->payload([
            'media_image' => UploadedFile::fake()->image('new.png'),
        ]))->assertUnprocessable()->assertJsonPath('reason', $reason));
        $this->assertOnlyOldFiles();
    }

    public static function unavailableCourses(): array
    {
        return [['draft'], ['archived'], ['finalized'], ['academy'], ['missing']];
    }

    #[DataProvider('unavailableCourses')]
    public function test_course_eligibility(string $state): void
    {
        $campaign = $this->campaign(['payment_status' => 'paid', 'remaining_views' => 0]);
        if ($state === 'academy') {
            $campaign->course->academy->forceFill(['archived_at' => now()])->save();
            $this->assertNotNull($campaign->course->academy->fresh()->archived_at);
        } elseif ($state === 'missing') {
            $campaign->update(['course_id' => null]);
        } else {
            $campaign->course->update($state === 'draft' ? ['status' => 2] : ['finalization_status' => $state]);
        }
        $this->postJson($this->url($campaign).'/resubmit', ['title' => 'ใหม่'])->assertUnprocessable()
            ->assertJsonPath('reason', 'course_unavailable');
        $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.resubmit_blocked_reason', 'course_unavailable');
        $this->assertOnlyOldFiles();
    }

    public static function invalidPayloads(): array
    {
        return [
            [['hp_website' => 'x'], 'hp_website'], [['slip' => null], 'slip'],
            [['title' => ''], 'title'], [['title' => str_repeat('x', 256)], 'title'],
            [['description' => str_repeat('x', 5001)], 'description'], [['media_link' => 'ftp://example.test'], 'media_link'],
            [['transfer_date' => '2019-12-31'], 'transfer_date'], [['transfer_time' => '25:00'], 'transfer_time'],
            [['guest_transfer_ref' => str_repeat('x', 101)], 'guest_transfer_ref'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_validation_does_not_store_files_or_consume_success_quota(array $overrides, string $field): void
    {
        $campaign = $this->campaign();
        $this->assertTrackingHeaders($this->postJson($this->url($campaign).'/resubmit', $this->payload($overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field));
        $this->assertOnlyOldFiles();
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-resubmit|127.0.0.1'));
    }

    public function test_transaction_failure_rolls_back_and_cleans_only_new_files(): void
    {
        $campaign = $this->campaign();
        $before = $campaign->fresh()->getRawOriginal();
        ksort($before);
        $dispatcher = AuditLog::getEventDispatcher();
        AuditLog::setEventDispatcher(clone $dispatcher);
        try {
            AuditLog::creating(fn () => throw new \RuntimeException('audit insert failed'));
            $this->postJson($this->url($campaign).'/resubmit', $this->payload([
                'media_image' => UploadedFile::fake()->image('new.png'),
            ]))->assertStatus(500);
        } finally {
            AuditLog::setEventDispatcher($dispatcher);
        }
        $after = $campaign->fresh()->getRawOriginal();
        ksort($after);
        $this->assertSame($before, $after);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'advert.guest_resubmitted']);
        $this->assertOnlyOldFiles();
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-resubmit|127.0.0.1'));
    }

    public static function racingChanges(): array
    {
        return [
            [['review_status' => 'pending'], 'not_rejected'],
            [['payment_status' => 'paid'], 'payment_unavailable'],
            [['course_archived' => true], 'course_unavailable'],
        ];
    }

    #[DataProvider('racingChanges')]
    public function test_locked_recheck_rejects_changes_after_precheck_and_cleans_uploads(array $change, string $reason): void
    {
        $campaign = $this->campaign();
        $fired = false;
        // The second Advert retrieval is the locked reload, after uploads and precheck.
        // Change the DB after the initial model has been hydrated, leaving it stale.
        $dispatcher = Advert::getEventDispatcher();
        Advert::setEventDispatcher(clone $dispatcher);
        try {
            Advert::retrieved(function (Advert $row) use ($campaign, $change, &$fired) {
                if ($fired || $row->id !== $campaign->id) {
                    return;
                }
                $fired = true;
                if (isset($change['course_archived'])) {
                    DB::table('courses')->where('id', $campaign->course_id)->update(['finalization_status' => 'archived']);
                } else {
                    DB::table('adverts')->where('id', $row->id)->update($change);
                }
            });
            if (isset($change['course_archived'])) {
                // Mutate after the initial academy relation was loaded, so the precheck sees the old course.
                Advert::setEventDispatcher(clone $dispatcher);
                $fired = false;
                Academy::retrieved(function (Academy $academy) use ($campaign, &$fired) {
                    if (! $fired && $academy->id === $campaign->academy_id) {
                        $fired = true;
                        DB::table('courses')->where('id', $campaign->course_id)->update(['finalization_status' => 'archived']);
                    }
                });
            }
            $this->postJson($this->url($campaign).'/resubmit', $this->payload([
                'media_image' => UploadedFile::fake()->image('new.png'),
            ]))->assertUnprocessable()->assertJsonPath('reason', $reason)
                ->assertJsonPath('message', 'สถานะรายการเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
        } finally {
            Advert::setEventDispatcher($dispatcher);
        }
        $this->assertTrue($fired);
        $this->assertOnlyOldFiles();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'advert.guest_resubmitted']);
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-resubmit|127.0.0.1'));
    }

    public function test_success_limit_counts_only_commits_and_expires(): void
    {
        $this->freezeTime();
        $first = $this->campaign();
        $this->postJson($this->url($first).'/resubmit', [])->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $campaign = $i === 0 ? $first : $this->campaign();
            $this->postJson($this->url($campaign).'/resubmit', $this->payload())->assertOk();
        }
        $sixth = $this->campaign();
        $response = $this->postJson($this->url($sixth).'/resubmit', $this->payload())->assertStatus(429)
            ->assertJsonPath('retry_after', 3600)->assertHeader('Retry-After', '3600');
        $this->assertTrackingHeaders($response);
        $this->travel(61)->minutes();
        $this->postJson($this->url($sixth).'/resubmit', $this->payload())->assertOk();
    }

    public function test_outer_limit_is_twenty_requests_and_independent_of_create(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/campaigns/guest', [])->assertUnprocessable();
        }
        $this->postJson('/api/campaigns/guest', [])->assertStatus(429);
        $campaign = $this->campaign();
        for ($i = 0; $i < 20; $i++) {
            $this->postJson($this->url($campaign).'/resubmit', [])->assertUnprocessable();
        }
        $this->assertTrackingHeaders($this->postJson($this->url($campaign).'/resubmit', [])->assertStatus(429));
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-resubmit|127.0.0.1'));
        $this->travel(61)->minutes();
        $this->postJson($this->url($campaign).'/resubmit', $this->payload())->assertOk();
    }

    public function test_transfer_account_is_only_exposed_when_resubmission_needs_a_slip(): void
    {
        $account = ['bank_name' => 'Test Bank', 'account_number' => 'test-account', 'account_name' => 'Test Account'];
        config(['campaign.transfer_account' => $account]);
        foreach ([
            [[], $account],
            [['payment_status' => 'paid'], null],
            [['payment_status' => 'unpaid'], null],
            [['review_status' => 'pending'], null],
            [['review_status' => 'approved'], null],
        ] as [$attributes, $expected]) {
            $campaign = $this->campaign($attributes);
            $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.transfer_account', $expected);
        }
        $campaign = $this->campaign();
        $campaign->course->update(['finalization_status' => 'archived']);
        $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.transfer_account', null);
    }

    public function test_resubmit_succeeds_without_configured_transfer_account(): void
    {
        config(['campaign.transfer_account' => ['bank_name' => null, 'account_number' => null, 'account_name' => null]]);
        $campaign = $this->campaign();
        $this->getJson($this->url($campaign))->assertOk()->assertJsonPath('campaign.transfer_account', null)
            ->assertJsonPath('campaign.can_resubmit', true)->assertJsonPath('campaign.requires_slip', true);
        $this->postJson($this->url($campaign).'/resubmit', $this->payload())->assertOk()
            ->assertJsonPath('campaign.transfer_account', null);
        $this->assertSame(CampaignReviewStatus::PENDING, $campaign->fresh()->review_status);
    }
}
