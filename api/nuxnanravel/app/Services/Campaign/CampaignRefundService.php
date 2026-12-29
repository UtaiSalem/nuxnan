<?php

namespace App\Services\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Models\Advert;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;

class CampaignRefundService
{
    public function __construct(private DatabaseManager $db, private WalletService $wallet) {}

    public function refundWallet(Advert $campaign): Advert
    {
        return $this->db->transaction(function () use ($campaign) {
            $locked = Advert::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status?->value !== CampaignPaymentStatus::PAID->value || $locked->refunded_at) {
                return $locked;
            }

            // ผู้ลงที่ไม่ใช่สมาชิกไม่มี wallet — มติ 2026-12-28: ปฏิเสธแล้วไม่คืนเงิน ให้แก้แล้วส่งใหม่
            if ($locked->user_id === null) {
                return $locked;
            }

            $amount = (float) ($locked->budget_amount ?? $locked->amounts ?? 0);
            $owner = User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            if ($amount > 0) {
                $this->wallet->refundPurchase(
                    $owner,
                    number_format($amount, 2, '.', ''),
                    'campaign_refund',
                    'คืนค่าโฆษณา: '.Str::limit((string) $locked->title, 200),
                    ['campaign_id' => $locked->id],
                );
            }
            $locked->forceFill([
                'payment_status' => CampaignPaymentStatus::REFUNDED,
                'refunded_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }
}
