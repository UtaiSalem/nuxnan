<?php

namespace App\Services\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Models\Advert;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use RuntimeException;

class SupportPaymentService
{
    public function __construct(private DatabaseManager $db, private WalletService $wallet) {}

    public function payWithWallet(Advert $campaign, User $payer): Advert
    {
        return $this->db->transaction(function () use ($campaign, $payer) {
            $locked = Advert::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $amount = (float) ($locked->budget_amount ?? $locked->amounts ?? 0);

            // ห้ามใส่ course_id ใน metadata: WalletService::hasPurchased() จะถือว่าผู้ลงโฆษณาซื้อรายวิชานั้นแล้ว
            $payment = $amount > 0 ? $this->wallet->deductForPurchase(
                $payer,
                number_format($amount, 2, '.', ''),
                'campaign_payment',
                'ค่าโฆษณา: '.Str::limit((string) $locked->title, 200),
                ['campaign_id' => $locked->id],
                allowSuspended: true,
            ) : null;

            if ($payment === null) {
                throw new RuntimeException('ยอดเงินใน Wallet ไม่เพียงพอ');
            }

            $locked->forceFill([
                'payment_status' => CampaignPaymentStatus::PAID,
            ])->save();

            return $locked->refresh();
        });
    }

    public function markSlipPending(Advert $campaign): Advert
    {
        $campaign->forceFill(['payment_status' => CampaignPaymentStatus::PENDING_SLIP])->save();

        return $campaign->refresh();
    }
}
