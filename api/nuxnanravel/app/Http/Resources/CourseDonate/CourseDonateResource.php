<?php

namespace App\Http\Resources\CourseDonate;

use Illuminate\Http\Resources\Json\JsonResource;

class CourseDonateResource extends JsonResource
{
    public function toArray($request): array
    {
        // D9: อีเมลผู้บริจาคส่งให้ได้เฉพาะผู้บริจาคเองกับผู้ดูแลแพลตฟอร์ม
        // เจ้าของคอร์สไม่เข้าข่าย — การปิดบังบางส่วนถือว่ายังเป็นการเปิดเผย
        $viewer = $request->user();
        $canSeeDonorEmail = $viewer !== null && (
            $viewer->isPlatformAdmin()
            || ($this->donor_id !== null && (int) $viewer->id === (int) $this->donor_id)
        );
        $displayName = $this->anonymous ? 'ผู้ไม่ประสงค์ออกนาม' : ($this->donor_display_name ?: $this->donor?->name);

        return ['id' => $this->id, 'course_id' => $this->course_id, 'donation_type' => $this->donation_type, 'points_amount' => $this->points_amount, 'cash_amount' => $this->cash_amount, 'currency' => $this->currency, 'status' => $this->status, 'purpose' => $this->purpose, 'anonymous' => $this->anonymous, 'donor_display_name' => $displayName, 'donor' => ['id' => $this->anonymous ? null : $this->donor_id, 'display_name' => $displayName, 'email' => $canSeeDonorEmail ? $this->donor?->email : null], 'created_at' => $this->created_at, 'reviewed_at' => $this->reviewed_at, 'course_point_transaction_id' => $this->course_point_transaction_id];
    }
}
