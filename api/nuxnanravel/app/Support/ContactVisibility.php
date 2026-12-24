<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * D9 ชาร์ด G2 — ประตูเดียวที่เปิดสี่ฟิลด์ที่ User::$hidden ปิดไว้กลับมา
 *
 * ใช้เฉพาะเส้นทางที่หน้าเว็บของผู้ดูแลแพลตฟอร์มอ่านโมเดลดิบจริง ๆ เท่านั้น
 * ห้ามเรียกจากที่อื่นโดยไม่ได้รับอนุญาตจากเจ้าของสเปค
 */
final class ContactVisibility
{
    /** สี่ฟิลด์ที่ User::$hidden ปิดไว้ */
    public const FIELDS = ['email', 'phone_number', 'personal_code', 'wallet'];

    /**
     * ผู้ชมปัจจุบันเป็นผู้ดูแลแพลตฟอร์มหรือไม่ (plearnd admin หรือ super admin)
     *
     * 🔴 ต้องถาม auth('api') เป็นทางสำรอง — config/auth.php:19 ตั้ง default guard เป็น web
     * request()->user() จึงได้ null บนเส้นที่ไม่ผ่าน middleware auth:api
     * (บทเรียนชาร์ด A — ตอนนั้นเมนูผู้ดูแลหายไปทั้งเมนูเพราะข้อนี้)
     */
    public static function viewerIsPlatformAdmin(): bool
    {
        $viewer = request()->user();

        if (! $viewer) {
            try {
                $viewer = auth('api')->user();
            } catch (\Throwable) {
                $viewer = null;
            }
        }

        return $viewer instanceof User && $viewer->isPlatformAdmin();
    }

    /**
     * เปิดสี่ฟิลด์บน relation ชื่อ $relation ของทุกแถวที่ส่งเข้ามา
     * เฉพาะเมื่อผู้ชมเป็นผู้ดูแลแพลตฟอร์ม · คืนค่าเดิมกลับไปเสมอเพื่อให้ต่อ chain ได้
     *
     * @param  Model|iterable|null  $rows
     */
    public static function revealOn(mixed $rows, string $relation = 'user'): mixed
    {
        if ($rows === null || ! self::viewerIsPlatformAdmin()) {
            return $rows;
        }

        $items = $rows instanceof Model ? [$rows] : $rows;

        foreach ($items as $row) {
            $target = $row?->{$relation} ?? null;

            if ($target instanceof User) {
                $target->makeVisible(self::FIELDS);
            } elseif ($target instanceof EloquentCollection) {
                $target->each->makeVisible(self::FIELDS);
            }
        }

        return $rows;
    }
}
