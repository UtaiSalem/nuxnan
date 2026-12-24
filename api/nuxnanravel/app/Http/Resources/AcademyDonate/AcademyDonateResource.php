<?php

namespace App\Http\Resources\AcademyDonate;

use Illuminate\Http\Resources\Json\JsonResource;

class AcademyDonateResource extends JsonResource
{
    public function toArray($request): array
    {
        // D9: อีเมลผู้บริจาคส่งให้ได้เฉพาะผู้บริจาคเองกับผู้ดูแลแพลตฟอร์ม
        // เจ้าของโรงเรียนไม่เข้าข่าย — การปิดบังบางส่วนถือว่ายังเป็นการเปิดเผย
        $viewer = $request->user();
        $canSeeDonorEmail = $viewer !== null && (
            $viewer->isPlatformAdmin()
            || ($this->donor_id !== null && (int) $viewer->id === (int) $this->donor_id)
        );

        return ['id' => $this->id, 'academy_id' => $this->academy_id, 'academy' => ['id' => $this->academy?->id, 'name' => $this->academy?->name], 'donation_type' => $this->donation_type, 'points_amount' => $this->points_amount, 'cash_amount' => $this->cash_amount, 'currency' => $this->currency, 'status' => $this->status, 'purpose' => $this->purpose, 'anonymous' => $this->anonymous, 'donor_display_name' => $this->anonymous ? 'ผู้ไม่ประสงค์ออกนาม' : ($this->donor_display_name ?: $this->donor?->name), 'donor' => ['id' => $this->anonymous ? null : $this->donor_id, 'email' => $canSeeDonorEmail ? $this->donor?->email : null], 'created_at' => $this->created_at, 'reviewed_at' => $this->reviewed_at, 'academy_point_transaction_id' => $this->academy_point_transaction_id];
    }
}
