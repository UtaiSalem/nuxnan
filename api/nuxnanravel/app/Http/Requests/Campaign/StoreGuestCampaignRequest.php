<?php

namespace App\Http\Requests\Campaign;

use App\Models\Course;
use App\Services\Campaign\CampaignPricingService;
use App\Services\Campaign\GuestCampaignEligibility;
use App\Services\Campaign\GuestTransferAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGuestCampaignRequest extends FormRequest
{
    public const DURATIONS = [5, 10, 15, 30, 60];

    public const MIN_VIEWS = 100;

    public const MAX_VIEWS = 100000;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'media_link' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'media_image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'duration' => ['required', 'integer', Rule::in(self::DURATIONS)],
            'total_views' => ['required', 'integer', 'min:'.self::MIN_VIEWS, 'max:'.self::MAX_VIEWS],
            'budget_amount' => ['required', 'numeric', 'min:0.01'],
            'slip' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif', 'max:2048'],
            'transfer_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:tomorrow'],
            'transfer_time' => ['required', 'date_format:H:i'],
            'guest_name' => ['required', 'string', 'max:150'],
            'guest_email' => ['nullable', 'string', 'email', 'max:255', 'required_without:guest_phone'],
            'guest_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/', 'required_without:guest_email'],
            'guest_transfer_ref' => ['nullable', 'string', 'max:100'],
            'submission_key' => ['nullable', 'uuid'],
            'hp_website' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (GuestTransferAccount::get() === null) {
                $v->errors()->add('transfer_account', 'ระบบยังไม่เปิดรับโฆษณาจากบุคคลทั่วไป');
            }

            if ($this->filled('guest_phone') && ! $v->errors()->has('guest_phone')) {
                $digits = preg_replace('/\D/', '', $this->input('guest_phone'));
                if (strlen($digits) < 9 || strlen($digits) > 15) {
                    $v->errors()->add('guest_phone', 'เบอร์โทรศัพท์ต้องมีตัวเลข 9–15 หลัก');
                }
            }

            if (! $v->errors()->hasAny(['duration', 'total_views', 'budget_amount'])) {
                $expected = app(CampaignPricingService::class)->advertisement((int) $this->input('total_views'), (int) $this->input('duration'));
                if (abs((float) $this->input('budget_amount') - $expected) > 0.01) {
                    $v->errors()->add('budget_amount', 'งบประมาณไม่ตรงกับราคาที่ระบบคำนวณ ('.$expected.')');
                }
            }

            if (! $v->errors()->has('course_id')) {
                $course = Course::with('academy')->find($this->input('course_id'));
                if (! GuestCampaignEligibility::courseAcceptsAds($course)) {
                    $v->errors()->add('course_id', 'รายวิชานี้ไม่เปิดรับโฆษณา');
                }
            }
        });
    }
}
