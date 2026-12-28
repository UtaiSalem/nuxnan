<?php

namespace App\Http\Controllers\Api\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Campaign\GuestCampaignTrackResource;
use App\Models\Advert;
use App\Models\AuditLog;
use App\Models\Course;
use App\Services\Campaign\GuestCampaignEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

final class GuestCampaignTrackController extends Controller
{
    private function find(string $token): ?Advert
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        return Advert::guestTracked($token)->with(['course.academy'])->first();
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'ไม่พบรายการโฆษณานี้'], 404);
    }

    public function show(string $token): JsonResponse
    {
        $campaign = $this->find($token);

        return $campaign === null ? $this->notFound() : response()->json([
            'success' => true, 'campaign' => new GuestCampaignTrackResource($campaign),
        ]);
    }

    public function resubmit(Request $request, string $token): JsonResponse
    {
        $campaign = $this->find($token);
        if ($campaign === null) {
            return $this->notFound();
        }

        $key = 'guest-campaign-resubmit|'.$request->ip();
        $max = (int) config('campaign.guest.rate_limits.resubmit_per_hour', 5);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return response()->json([
                'success' => false,
                'message' => 'ส่งโฆษณาใหม่ได้ไม่เกิน '.$max.' ครั้งต่อชั่วโมง กรุณาลองใหม่ภายหลัง',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $reason = GuestCampaignEligibility::resubmitBlockedReason($campaign, $campaign->course);
        if ($reason !== null) {
            return response()->json(['success' => false, 'message' => 'รายการนี้ยังไม่สามารถส่งตรวจใหม่ได้', 'reason' => $reason], 422);
        }

        $requiresSlip = $campaign->payment_status === CampaignPaymentStatus::PENDING_SLIP;
        $rules = [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'media_link' => ['sometimes', 'nullable', 'string', 'url:http,https', 'max:255'],
            'media_image' => ['sometimes', 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hp_website' => ['prohibited'],
            'slip' => $requiresSlip ? ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif', 'max:2048'] : ['prohibited'],
            'transfer_date' => $requiresSlip ? ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:tomorrow'] : ['prohibited'],
            'transfer_time' => $requiresSlip ? ['required', 'date_format:H:i'] : ['prohibited'],
            'guest_transfer_ref' => $requiresSlip ? ['nullable', 'string', 'max:100'] : ['prohibited'],
        ];
        $validator = Validator::make($request->all(), $rules);
        if (! $requiresSlip) {
            $validator->after(function ($validator) use ($request) {
                if (array_intersect(['title', 'description', 'media_link', 'media_image'], array_keys($request->all())) === []) {
                    $validator->errors()->add('title', 'ต้องแก้ไขเนื้อหาอย่างน้อย 1 อย่าง');
                }
            });
        }
        $data = $validator->validate();

        $stored = [];
        try {
            $mediaPath = null;
            $slipPath = null;
            if ($request->hasFile('media_image')) {
                $mediaPath = $request->file('media_image')->store('images/adverts/medias', 'public');
                if ($mediaPath === false) {
                    throw new \RuntimeException('media store failed');
                }
                $stored[] = ['public', $mediaPath];
            }
            if ($requiresSlip) {
                $slipPath = $request->file('slip')->store('images/adverts/slips', 'local');
                if ($slipPath === false) {
                    throw new \RuntimeException('slip store failed');
                }
                $stored[] = ['local', $slipPath];
            }

            $result = DB::transaction(function () use ($campaign, $request, $data, $requiresSlip, $mediaPath, $slipPath) {
                $locked = Advert::whereKey($campaign->id)->lockForUpdate()->first();
                if ($locked === null) {
                    return 'not_rejected';
                }
                $course = Course::with('academy')->find($locked->course_id);
                $reason = GuestCampaignEligibility::resubmitBlockedReason($locked, $course);
                if ($reason !== null || $locked->payment_status !== $campaign->payment_status) {
                    return $reason ?? 'payment_unavailable';
                }

                $changes = [
                    'review_status' => CampaignReviewStatus::PENDING,
                    'status' => 0,
                    'rejection_reason' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'resubmitted_at' => now(),
                ];
                foreach (['title', 'description', 'media_link'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $changes[$field] = $data[$field];
                    }
                }
                if ($mediaPath !== null) {
                    $changes['media_image'] = basename($mediaPath);
                }
                if ($requiresSlip) {
                    $changes['slip'] = basename($slipPath);
                    $changes['transfer_date'] = $data['transfer_date'];
                    $changes['transfer_time'] = $data['transfer_time'];
                    $changes['guest_transfer_ref'] = $data['guest_transfer_ref'] ?? null;
                }

                // Raw values preserve private filenames rather than the model's accessors.
                $before = $locked->getRawOriginal();
                $locked->forceFill($changes)->save();
                $fields = array_unique(array_merge(array_keys($locked->getChanges()), [
                    'rejection_reason', 'reviewed_by', 'reviewed_at', 'guest_transfer_ref', 'payment_status',
                ]));
                $oldValues = $newValues = [];
                foreach ($fields as $field) {
                    $oldValues[$field] = $before[$field] ?? null;
                    $newValues[$field] = $locked->getRawOriginal($field);
                }
                foreach (['guest_transfer_ref'] as $private) {
                    if (array_key_exists($private, $oldValues)) {
                        $oldValues[$private] = filled($oldValues[$private]) ? '[redacted]' : null;
                    }
                    if (array_key_exists($private, $newValues)) {
                        $newValues[$private] = filled($newValues[$private]) ? '[redacted]' : null;
                    }
                }
                AuditLog::create([
                    'user_id' => null, 'academy_id' => null,
                    'action' => 'advert.guest_resubmitted', 'entity_type' => Advert::class, 'entity_id' => $locked->id,
                    'module' => 'earn', 'old_values' => $oldValues, 'new_values' => $newValues,
                    'metadata' => null, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
                    'url' => '/api/campaigns/track/[token]/resubmit', 'method' => 'POST', 'created_at' => now(),
                ]);

                return $locked;
            });
        } catch (\Throwable $e) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            throw $e;
        }

        if (! $result instanceof Advert) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }

            return response()->json([
                'success' => false, 'message' => 'สถานะรายการเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่', 'reason' => $result,
            ], 422);
        }

        // Committed files must survive any subsequent limiter or response failure.
        RateLimiter::hit($key, 3600);

        return response()->json([
            'success' => true,
            'campaign' => new GuestCampaignTrackResource($result->refresh()->load('course.academy')),
        ]);
    }
}
