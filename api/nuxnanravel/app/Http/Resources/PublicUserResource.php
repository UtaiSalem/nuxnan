<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ข้อมูลผู้ใช้แบบสาธารณะ — ใช้ทุกครั้งที่ส่งข้อมูลของ "คนอื่น" ให้ผู้ชม
 *
 * ห้ามเพิ่ม email, phone, phone_number, pp/points, wallet, locked_balance, personal_code
 * หรือคอลัมน์การเงิน/ความปลอดภัยใด ๆ ลงในไฟล์นี้
 */
class PublicUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->name,
            'username' => $this->username ?? $this->name,
            'avatar' => $this->profile_photo_url,
            'profile_photo_url' => $this->profile_photo_url,
            'reference_code' => $this->reference_code,
            // `level` กับ `xp_level` ควรเป็นกระจกของกันและกัน — `PointsService::updateUserLevel()`
            // เขียนพร้อมกัน — แต่ `level` เคยถูกสูตรเก่า (คิดจาก pp) เขียนไว้คนเดียวจนเพี้ยน
            // (เช่น เลเวล 61 ทั้งที่ `level_definitions` มีถึง 50) migration
            // 2026_12_28_000000_repair_users_level_out_of_sync_with_xp_level ซ่อมข้อมูลแล้ว
            // แต่ยังอ่าน `xp_level` ก่อนไว้ กันไม่ให้ค่าที่ดริฟต์หลุดออก API อีก · คีย์ยังอยู่ครบ
            'xp_level' => (int) ($this->xp_level ?? $this->level ?? 1),
            'level' => (int) ($this->xp_level ?? $this->level ?? 1),
        ];
    }
}
