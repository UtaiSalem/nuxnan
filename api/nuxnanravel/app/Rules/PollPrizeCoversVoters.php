<?php

namespace App\Rules;

use App\Models\Poll;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * แต้มรางวัลของโพลต้องพอให้คนโหวตทุกคนได้อย่างน้อยคนละ 1 แต้ม
 *
 * แต้มต่อโหวต = แต้มรางวัลหารจำนวนคนโหวตสูงสุดแล้วปัดเศษทิ้ง ถ้าแต้มน้อยกว่าจำนวนคน
 * เจ้าของโพลจะถูกหักแต้มเต็มจำนวนโดยที่ผู้โหวตได้คนละ 0
 */
class PollPrizeCoversVoters implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private string $votersField) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $voters = $this->data[$this->votersField] ?? Poll::DEFAULT_MAX_VOTES;

        // ค่าที่ไม่ใช่ตัวเลข กฎ integer ของช่องนั้นแจ้งเองแล้ว
        if (! is_numeric($value) || ! is_numeric($voters)) {
            return;
        }

        if ($value > 0 && $value < $voters) {
            $fail("แต้มรางวัล {$value} แต้มไม่พอแจกคนโหวต {$voters} คน กรุณาเพิ่มแต้มรางวัลหรือลดจำนวนคนโหวต / A prize of {$value} points cannot cover {$voters} voters. Add points or lower the voter limit");
        }
    }
}
