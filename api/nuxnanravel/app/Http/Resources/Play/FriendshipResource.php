<?php

namespace App\Http\Resources\Play;

use App\Http\Resources\PublicUserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FriendshipResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // return parent::toArray($request);
        return [
            'id' => $this->id,
            'sender' => new PublicUserResource($this->sender),
            'recipient' => new PublicUserResource($this->recipient),
            'sender_type' => $this->sender_type,
            'sender_id' => $this->sender_id,
            'recipient_type' => $this->recipient_type,
            'recipient_id' => $this->recipient_id,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
