<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EventRegistration Model - การลงทะเบียนกิจกรรม
 */
class EventRegistration extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'user_id',
        'status',
        'guests',
        'guest_names',
        'notes',
        'payment_required',
        'payment_completed',
        'payment_id',
        'confirmed_at',
        'cancelled_at',
        'attended_at',
    ];

    protected $casts = [
        'guest_names' => 'array',
        'payment_required' => 'boolean',
        'payment_completed' => 'boolean',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'attended_at' => 'datetime',
    ];

    /**
     * cache ต่อ request: user_id => [event_id => status]
     *
     * @var array<int, array<int, string>>
     */
    protected static array $userStatusMap = [];

    // Status constants
    const STATUS_PENDING = 'pending';

    const STATUS_CONFIRMED = 'confirmed';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_ATTENDED = 'attended';

    const STATUS_NO_SHOW = 'no_show';

    const STATUSES = [
        self::STATUS_PENDING => 'รอยืนยัน',
        self::STATUS_CONFIRMED => 'ยืนยันแล้ว',
        self::STATUS_CANCELLED => 'ยกเลิก',
        self::STATUS_ATTENDED => 'เข้าร่วมแล้ว',
        self::STATUS_NO_SHOW => 'ไม่มา',
    ];

    protected static function booted(): void
    {
        // แถวเปลี่ยน = cache ของเจ้าของแถวนั้นหมดอายุทันที
        static::saved(fn (self $registration) => static::forgetUserStatusMap($registration->user_id));
        static::deleted(fn (self $registration) => static::forgetUserStatusMap($registration->user_id));
    }

    // Relationships
    public function event(): BelongsTo
    {
        return $this->belongsTo(SchoolEvent::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    // Accessors
    public function getStatusNameAttribute(): string
    {
        return self::STATUSES[$this->status] ?? '';
    }

    public function getTotalParticipantsAttribute(): int
    {
        return 1 + $this->guests;
    }

    // Methods
    public function confirm(): void
    {
        $this->update([
            'status' => self::STATUS_CONFIRMED,
            'confirmed_at' => now(),
        ]);
    }

    public function cancel(): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);
    }

    public function markAsAttended(): void
    {
        $this->update([
            'status' => self::STATUS_ATTENDED,
            'attended_at' => now(),
        ]);
    }

    public function markAsNoShow(): void
    {
        $this->update(['status' => self::STATUS_NO_SHOW]);
    }

    /**
     * สถานะการลงทะเบียนของผู้ใช้คนหนึ่ง สำหรับทุกกิจกรรม (event_id => status)
     *
     * โหลดครั้งเดียวต่อ request แล้วจำไว้ เพื่อไม่ให้ฟีดยิง query ต่อโพสต์ (N+1)
     *
     * @return array<int, string>
     */
    public static function statusMapForUser(int $userId): array
    {
        if (! array_key_exists($userId, static::$userStatusMap)) {
            static::$userStatusMap[$userId] = static::query()
                ->where('user_id', $userId)
                ->orderBy('id')
                ->pluck('status', 'event_id')
                ->all();
        }

        return static::$userStatusMap[$userId];
    }

    /**
     * สถานะการลงทะเบียนของผู้ใช้ในกิจกรรมหนึ่ง (null = ไม่มีแถว)
     */
    public static function statusForUserEvent(int $userId, int $eventId): ?string
    {
        return static::statusMapForUser($userId)[$eventId] ?? null;
    }

    /**
     * ผู้ใช้ถือว่า "ลงทะเบียนแล้ว" ไหม
     *
     * ยกเลิกแล้ว (cancelled) ถือว่ายังไม่ได้ลงทะเบียน เพราะ SchoolEventController::register
     * ยอมให้สมัครใหม่ได้
     */
    public static function isUserRegistered(int $userId, int $eventId): bool
    {
        $status = static::statusForUserEvent($userId, $eventId);

        return $status !== null && $status !== self::STATUS_CANCELLED;
    }

    /**
     * ล้าง cache (ใช้ในเทสต์ หรือหลังเขียนแถวใหม่ภายใน request เดียวกัน)
     */
    public static function forgetUserStatusMap(?int $userId = null): void
    {
        if ($userId === null) {
            static::$userStatusMap = [];

            return;
        }

        unset(static::$userStatusMap[$userId]);
    }

    // Scopes
    public function scopeByEvent($query, $eventId)
    {
        return $query->where('event_id', $eventId);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
