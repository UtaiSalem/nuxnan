<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * แต้มของปุ่มถูกใจ/ไม่ถูกใจนอกฟีดหลัก: รายวิชา บทเรียน โรงเรียน โพล แชร์ และความคิดเห็น
 * (ฟีดหลักใช้ราคาใน config/economy.php ผ่าน FeedPointsService โดยตรง)
 *
 * ถูกใจ       ผู้กดเสีย 24 · เจ้าของได้ 12 · ระบบได้ 12
 * ไม่ถูกใจ     ผู้กดเสีย 12 · เจ้าของเสีย 12 ถ้ามีพอ · ระบบได้ทั้งหมด
 * ยกเลิกปุ่มใด  ผู้กดเสีย 12 · ระบบได้ 12
 */
class ReactionPointsService
{
    private const LIKE_COST = 24;

    private const LIKE_OWNER_SHARE = 12;

    private const DISLIKE_COST = 12;

    private const DISLIKE_OWNER_FINE = 12;

    private const UNDO_COST = 12;

    private const PLATFORM_USER_ID = 1;

    private const SUBJECTS = [
        'course_post' => 'โพสต์ในรายวิชา',
        'course_post_comment' => 'ความคิดเห็นในรายวิชา',
        'course_post_image' => 'รูปในรายวิชา',
        'course_post_image_comment' => 'ความคิดเห็นใต้รูปในรายวิชา',
        'lesson' => 'บทเรียน',
        'lesson_comment' => 'ความคิดเห็นในบทเรียน',
        'academy_post' => 'โพสต์ในโรงเรียน',
        'post_comment' => 'ความคิดเห็นในโพสต์',
        'post_image_comment' => 'ความคิดเห็นใต้รูปในโพสต์',
        'poll' => 'โพล',
        'share' => 'โพสต์ที่แชร์',
    ];

    private const ACTIONS = [
        'like' => 'ถูกใจ',
        'unlike' => 'ยกเลิกถูกใจ',
        'dislike' => 'ไม่ถูกใจ',
        'undislike' => 'ยกเลิกไม่ถูกใจ',
    ];

    public function __construct(private FeedPointsService $feedPoints, private PointsService $points) {}

    /**
     * สลับปุ่มแล้วเคลื่อนแต้มพร้อมแถวประวัติใน transaction เดียว
     *
     * @param  'like'|'dislike'  $reaction
     * @param  callable(): bool  $isReacted  กดปุ่มนี้ไว้แล้วหรือยัง (เรียกหลังล็อกบัญชี กันการกดซ้ำพร้อมกัน)
     * @param  callable(bool): mixed  $apply  บันทึกปุ่มและตัวนับ รับ true เมื่อเป็นการยกเลิก
     * @param  int  $minimumBalance  แต้มขั้นต่ำของหน้าที่บังคับไว้สูงกว่าราคา
     * @param  (callable(): int)|null  $switchFee  ค่าสลับจากปุ่มตรงข้าม เข้าระบบ
     * @return array{ok: bool, undo: bool, required: int}
     */
    public function toggle(
        string $reaction,
        User $payer,
        ?User $owner,
        string $subject,
        int $subjectId,
        callable $isReacted,
        callable $apply,
        int $minimumBalance = 0,
        ?callable $switchFee = null,
        bool $creditPlatform = true,
        bool $platformKeepsFine = true,
    ): array {
        $platform = $creditPlatform ? User::find(self::PLATFORM_USER_ID) : null;

        return DB::transaction(function () use ($reaction, $payer, $owner, $platform, $subject, $subjectId, $isReacted, $apply, $minimumBalance, $switchFee, $platformKeepsFine) {
            // ต้องล็อกเป็นคำสั่งแรก: MySQL ตรึงภาพข้อมูลไว้ที่การอ่านครั้งแรก ถ้าอ่านก่อนล็อกจะเห็นปุ่มเป็นสถานะเก่า
            $payer = $this->feedPoints->lockUsers($payer, $owner, $platform)->find($payer->id) ?? User::findOrFail($payer->id);

            $undo = $isReacted();
            $action = $undo ? "un{$reaction}" : $reaction;
            $cost = match ($action) {
                'like' => self::LIKE_COST,
                'dislike' => self::DISLIKE_COST,
                'unlike', 'undislike' => self::UNDO_COST,
            } + ($switchFee ? $switchFee() : 0);
            $result = ['ok' => false, 'undo' => $undo, 'required' => $cost];

            if ($payer->pp < max($cost, $minimumBalance)) {
                return $result;
            }

            $ownerShare = $action === 'like' ? self::LIKE_OWNER_SHARE : 0;
            $label = self::ACTIONS[$action].self::SUBJECTS[$subject];
            $charge = $this->feedPoints->charge(
                $payer,
                $cost,
                "{$subject}_{$action}",
                $subjectId,
                $label,
                [
                    ['user' => $owner, 'amount' => $ownerShare, 'sourceType' => "{$subject}_like_reward", 'description' => 'มีผู้'.$label.'ของคุณ'],
                    ['user' => $platform, 'amount' => $cost - $ownerShare, 'sourceType' => 'feed_platform_fee', 'description' => 'ส่วนแบ่งระบบจากการ'.$label],
                ],
                function () use ($apply, $undo, $action, $owner, $subject, $subjectId, $label, $platform, $platformKeepsFine) {
                    $apply($undo);

                    if ($action === 'dislike' && $owner) {
                        $fine = $this->feedPoints->fineIfAffordable($owner, self::DISLIKE_OWNER_FINE, "{$subject}_dislike_fine", $subjectId, 'มีผู้'.$label.'ของคุณ', allowSuspended: true);
                        if ($fine > 0 && $platform && $platformKeepsFine) {
                            $this->points->earn($platform, $fine, 'feed_platform_fee', $subjectId, 'ค่าปรับเจ้าของจากการ'.$label, allowSuspended: true);
                        }
                    }

                    return [];
                },
                allowSuspended: true,
            );

            return ['ok' => $charge['ok']] + $result;
        });
    }
}
