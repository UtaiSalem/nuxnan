<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CourseDateInput
{
    public static function normalize(Request $request, ?Course $course = null): array
    {
        $dates = [];
        foreach (['start_date', 'end_date'] as $field) {
            if ($course && ! $request->exists($field)) {
                continue;
            }

            $value = $request->input($field);
            if (in_array($value, [null, '', 'null', 'undefined'], true)) {
                $dates[$field] = null;

                continue;
            }

            Validator::make([$field => $value], [$field => 'nullable|date'])->validate();
            try {
                $date = Carbon::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'));
                if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $date = $field === 'start_date' ? $date->startOfDay() : $date->endOfDay();
                }
                $dates[$field] = $date;
            } catch (\Throwable $exception) {
                throw ValidationException::withMessages([$field => ['วันที่ไม่ถูกต้อง']]);
            }
        }

        $start = array_key_exists('start_date', $dates) ? $dates['start_date'] : $course?->start_date;
        $end = array_key_exists('end_date', $dates) ? $dates['end_date'] : $course?->end_date;
        if ($start !== null && $end !== null && Carbon::parse($end, config('app.timezone'))->lt(Carbon::parse($start, config('app.timezone')))) {
            $message = 'วันสิ้นสุดต้องไม่ก่อนวันเริ่มต้น';
            throw new ValidationException(Validator::make([], []), response()->json([
                'success' => false,
                'message' => $message,
                'msg' => $message,
                'errors' => ['end_date' => [$message]],
            ], 422));
        }

        return $dates;
    }
}
