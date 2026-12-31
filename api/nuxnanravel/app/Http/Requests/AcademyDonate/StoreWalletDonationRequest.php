<?php

namespace App\Http\Requests\AcademyDonate;

use App\Policies\AcademyDonatePolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class StoreWalletDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(AcademyDonatePolicy::class)->donate($this->user(), $this->route('academy'));
    }

    protected function failedAuthorization()
    {
        throw new AuthorizationException('โรงเรียนนี้ยังไม่เปิดรับการสนับสนุน หรือคุณไม่มีสิทธิ์');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:1000000'],
            'purpose' => 'nullable|string|max:500',
            'anonymous' => 'boolean',
            'donor_display_name' => 'nullable|string|max:255',
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.decimal' => 'จำนวนเงินต้องมีทศนิยมไม่เกิน 2 ตำแหน่ง',
            'amount.min' => 'จำนวนเงินขั้นต่ำ 1 บาท',
            'amount.max' => 'จำนวนเงินสูงสุด 1,000,000 บาท',
            'idempotency_key.required' => 'กรุณาระบุ Idempotency-Key',
        ];
    }
}
