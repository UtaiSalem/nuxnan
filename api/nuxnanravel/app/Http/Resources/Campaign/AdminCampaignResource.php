<?php

namespace App\Http\Resources\Campaign;

use Illuminate\Http\Request;

/**
 * ใช้เฉพาะ GET /api/campaigns/admin (แอดมินแพลตฟอร์ม) — มีข้อมูลติดต่อของผู้ลงโฆษณาที่ไม่ใช่สมาชิก
 * ห้ามนำไปใช้กับ endpoint อื่น
 */
class AdminCampaignResource extends CampaignResource
{
    public function toArray(Request $request): array
    {
        $advert = $this->resource;

        return parent::toArray($request) + [
            'guest' => $advert->isGuest() ? [
                'name' => $advert->guest_name,
                'email' => $advert->guest_email,
                'phone' => $advert->guest_phone,
                'transfer_ref' => $advert->guest_transfer_ref,
                'tracking_path' => filled($advert->tracking_token) ? '/advertise/track/'.$advert->tracking_token : null,
            ] : null,
        ];
    }
}
