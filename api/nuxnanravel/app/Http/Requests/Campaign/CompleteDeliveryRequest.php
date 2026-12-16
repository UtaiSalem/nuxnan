<?php

namespace App\Http\Requests\Campaign;

use Illuminate\Foundation\Http\FormRequest;

class CompleteDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (int) $this->route('delivery')->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:512']];
    }
}
