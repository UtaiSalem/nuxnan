<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Models\Advert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdvertTransferDateTest extends TestCase
{
    use RefreshDatabase;

    private function createAdvert(array $attributes = []): Advert
    {
        $user = User::factory()->create();

        return Advert::create(array_merge([
            'user_id' => $user->id,
            'campaign_type' => CampaignType::ADVERTISEMENT,
            'scope_type' => CampaignScopeType::PUBLIC,
            'amounts' => 100,
            'budget_amount' => 100.00,
            'duration' => 10,
            'total_views' => 100,
            'remaining_views' => 100,
            'slip' => '',
            'media_image' => '',
            'status' => 0,
            'exchange_points' => 0,
            'transfer_date' => '2026-01-05 00:00:00',
            'transfer_time' => '09:15',
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP,
            'review_status' => CampaignReviewStatus::PENDING,
        ], $attributes));
    }

    /**
     * บน sqlite ผ่านเสมอ ความหมายจริงอยู่ที่ phpunit.mysql.xml
     */
    #[Test]
    public function updating_an_advert_keeps_its_transfer_date(): void
    {
        $advert = $this->createAdvert();

        $this->travel(3)->days();

        DB::table('adverts')
            ->where('id', $advert->id)
            ->update(['remaining_views' => 99]);

        $transferDate = (string) DB::table('adverts')
            ->where('id', $advert->id)
            ->value('transfer_date');

        $this->assertStringStartsWith('2026-01-05', $transferDate);
    }

    #[Test]
    public function transfer_date_column_has_no_on_update_clause_on_mysql(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MySQL only');
        }

        $extra = (string) DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'adverts')
            ->where('COLUMN_NAME', 'transfer_date')
            ->value('EXTRA');

        $this->assertStringNotContainsStringIgnoringCase('on update', $extra);
    }
}
