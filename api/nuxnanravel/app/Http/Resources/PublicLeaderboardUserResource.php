<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * ผู้ใช้บนลีดเดอร์บอร์ด/การ์ดผู้บริจาคหน้าแรก — หน้าเว็บโชว์รหัสประจำตัวและแต้มอยู่แล้ว
 * ยังคงห้าม email, phone, wallet
 *
 * ⚠️ `personal_code` ที่นี่เป็น **ข้อยกเว้นที่เจ้าของโปรเจคสั่งให้คงไว้** (2026-12-23)
 * ทั้งที่นโยบาย D9 กำหนดว่า personal_code ไม่เปิดเผยที่อื่นเลย เหตุผลคือหน้าแรก
 * (`ui/pages/index.vue:514`) แสดงรหัสนี้ให้คนที่ยังไม่ล็อกอินใช้สมัครต่อจากผู้บริจาคได้
 * ขอบเขตของข้อยกเว้นนี้คือ **หน้าแรกเท่านั้น** ห้ามขยายไปเรซอร์สอื่น
 * `PublicUserDataLeakTest` ล็อกไว้ว่าคีย์นี้ต้องมี — ถ้าจะเอาออกต้องให้เจ้าของเคาะก่อน
 * อย่าเข้าใจผิดว่าเป็นช่องโหว่ที่หลงเหลือ
 */
class PublicLeaderboardUserResource extends PublicUserResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'personal_code' => $this->personal_code,
            'points' => (int) ($this->pp ?? 0),
        ]);
    }
}
