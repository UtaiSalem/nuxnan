<?php

namespace App\Http\Resources\Earn;

use App\Http\Resources\PublicLeaderboardUserResource;
use App\Http\Resources\PublicUserResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Number;

class DonateResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // D9: รายละเอียดการบริจาคส่วนตัวเห็นได้เฉพาะผู้บริจาคเองกับผู้ดูแลแพลตฟอร์ม
        $viewer = $request->user();
        $isPrivateViewer = $viewer !== null && (
            $viewer->isPlatformAdmin()
            || ($this->donor_id !== null && (int) $viewer->id === (int) $this->donor_id)
        );

        // personal_code ของผู้บริจาคเปิดเผยได้เฉพาะหน้าแรก (มติเจ้าของโปรเจค 2026-12-23)
        // WelcomeController เป็นที่เดียวที่ตั้งธงนี้ — เอนด์พอยต์อื่นได้เรซอร์สสาธารณะที่ไม่มีรหัส
        $showPersonalCode = (bool) $request->attributes->get('donate_show_personal_code', false);

        return [
            'id' => $this->id,
            'donor' => $this->relationLoaded('donor') && $this->donor
                ? ($isPrivateViewer
                    ? new UserResource($this->donor)
                    : ($showPersonalCode
                        ? new PublicLeaderboardUserResource($this->donor)
                        : new PublicUserResource($this->donor)))
                : null,
            'donor_name' => $this->donor_name ?? 'ไม่ประสงค์ออกนาม',
            'amounts' => $this->amounts !== null ? Number::currency($this->amounts, 'THB', 'th_TH') : '฿0.00',
            'total_points' => $this->total_points ?? 0,
            'transfer_date' => $this->transfer_date,
            'transfer_time' => $this->transfer_time,
            'donation_purpose' => $this->donation_purpose,
            'payment_method' => $this->when($isPrivateViewer, $this->payment_method),
            'transaction_id' => $this->when($isPrivateViewer, $this->transaction_id),
            'donor_address' => $this->when($isPrivateViewer, $this->donor_address),
            'status' => $this->status ?? 0,
            'privacy_settings' => $this->privacy_settings,
            'remaining_points' => $this->remaining_points ?? 0,
            'approved_by' => $this->when($isPrivateViewer, $this->approved_by),
            'notes' => $this->when($isPrivateViewer, $this->notes),
            'reviewed_at' => $this->reviewed_at,
            'review_note' => $this->when($isPrivateViewer, $this->review_note),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'diff_humans_created_at' => $this->created_at ? $this->created_at->diffForHumans() : null,
        ];
    }
}
