<?php

namespace App\Http\Requests\Lab;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DailySalesRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->from()->diffInDays($this->to()) > self::MAX_DAYS) {
                $validator->errors()->add('from', 'La période est limitée à un an.');
            }
        }];
    }

    public function from(): CarbonImmutable
    {
        $from = $this->input('from');

        return $from ? CarbonImmutable::parse($from)->startOfDay() : CarbonImmutable::now()->subDays(30);
    }

    /** Le jour de fin est inclus en entier (l'ancienne version s'arrêtait à minuit). */
    public function to(): CarbonImmutable
    {
        $to = $this->input('to');

        return $to ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now();
    }
}
