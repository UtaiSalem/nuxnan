<?php

namespace App\Http\Resources\Earn;

use App\Http\Resources\PublicUserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DonateRecipientResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'donate_id' => $this->donate_id,
            'user_id' => $this->user_id,
            'points_received' => 240, // แต้มที่ได้รับต่อครั้ง

            'donation' => new DonateResource($this->donation),
            'user' => new PublicUserResource($this->reciever), // เพิ่ม user สำหรับ FeedPost
            'reciever' => new PublicUserResource($this->reciever),
        ];
    }
}
