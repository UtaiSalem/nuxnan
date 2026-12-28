<?php

namespace Tests\Feature\Campaign;

use App\Models\Academy;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestCampaignOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'campaign.transfer_account' => ['bank_name' => ' Test Bank ', 'account_number' => ' test-account ', 'account_name' => ' Test Account '],
            'campaign.ad_price_per_view_second' => 0.125,
            'campaign.guest.rate_limits.options_per_minute' => 60,
        ]);
    }

    private function course(): Course
    {
        return Course::factory()->create(['status' => 1, 'end_date' => null, 'academy_id' => Academy::factory()->create()->id]);
    }

    private function url(mixed $id): string
    {
        return '/api/campaigns/guest/options?'.http_build_query(['course_id' => $id]);
    }

    public function test_options_include_trimmed_account_course_name_and_configured_pricing(): void
    {
        $course = $this->course();
        $this->withToken('invalid.jwt.token')->getJson($this->url($course->id))->assertOk()->assertExactJson([
            'success' => true, 'accepting' => true, 'blocked_reason' => null,
            'course' => ['id' => $course->id, 'title' => $course->name],
            'pricing' => ['price_per_view_second' => 0.125, 'durations' => [5, 10, 15, 30, 60], 'min_views' => 100, 'max_views' => 100000],
            'transfer_account' => ['bank_name' => 'Test Bank', 'account_number' => 'test-account', 'account_name' => 'Test Account'],
        ]);
    }

    public static function incompleteAccounts(): array
    {
        return [
            ['bank_name', null], ['account_number', null], ['account_name', null],
            ['bank_name', '   '], ['account_number', '   '], ['account_name', " \t\n "],
        ];
    }

    #[DataProvider('incompleteAccounts')]
    public function test_incomplete_account_blocks_acceptance(string $field, ?string $value): void
    {
        config(['campaign.transfer_account.'.$field => $value]);
        $course = $this->course();
        $this->getJson($this->url($course->id))->assertOk()
            ->assertJsonPath('accepting', false)->assertJsonPath('blocked_reason', 'transfer_account_unavailable')
            ->assertJsonPath('transfer_account', null)->assertJsonPath('course.title', $course->name);
    }

    public function test_unavailable_courses_have_identical_bodies(): void
    {
        $missing = $this->getJson($this->url('999999999999999999'))->assertOk()
            ->assertJsonPath('accepting', false)->assertJsonPath('blocked_reason', 'course_unavailable')
            ->assertJsonPath('course', null)->assertJsonPath('transfer_account', null)->json();
        foreach ([['status' => 2], ['finalization_status' => 'finalized'], ['finalization_status' => 'archived']] as $state) {
            $course = $this->course();
            $course->update($state);
            $this->getJson($this->url($course->id))->assertOk()->assertExactJson($missing);
        }
        $course = $this->course();
        $course->academy->forceFill(['archived_at' => now()])->save();
        $this->getJson($this->url($course->id))->assertOk()->assertExactJson($missing);
    }

    public static function invalidIds(): array
    {
        return [[null], [''], ['abc'], ['0'], ['-1'], ['1.0'], ['1e2'], ['+1'], [str_repeat('9', 19)], [['1']], [['id' => '1']]];
    }

    #[DataProvider('invalidIds')]
    public function test_invalid_ids_are_indistinguishable_from_missing_course(mixed $id): void
    {
        $missing = $this->getJson($this->url('999999999999999999'))->assertOk()->json();
        $this->getJson($this->url($id))->assertOk()->assertExactJson($missing);
    }

    public function test_options_headers_rate_limit_and_independence_from_create_quota(): void
    {
        $this->freezeTime();
        config(['campaign.guest.rate_limits.options_per_minute' => 1]);
        $url = $this->url($this->course()->id);
        foreach ([$this->getJson($url)->assertOk(), $this->getJson($url)->assertStatus(429)] as $response) {
            $response->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
        $this->postJson('/api/campaigns/guest', [])->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->getJson($url)->assertOk();
        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->getJson($url)->assertOk();
    }
}
