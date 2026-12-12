<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class HistoryRequest extends FormRequest
{
    private const int DEFAULT_DAYS = 7;

    private const int MAX_DAYS = 366;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d'],
            'dog'  => ['nullable', 'integer'],
        ];
    }

    /**
     * @param Validator $validator
     *
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->firstDay()->gt($this->lastDay())) {
                $validator->errors()->add('to', 'The start date cannot be after the end date or today.');
            }

            if ($this->firstDay()->lt($this->lastDay()->subDays(self::MAX_DAYS - 1))) {
                $validator->errors()->add('to', 'The range cannot be longer than 366 days.');
            }
        });
    }

    /**
     * @return Carbon
     */
    public function firstDay(): Carbon
    {
        return $this->filled('from')
            ? Carbon::parse($this->string('from')->toString())->startOfDay()
            : $this->lastDay()->subDays(self::DEFAULT_DAYS - 1);
    }

    /**
     * Nothing can be missed after today, so a later end date stops there.
     *
     * @return Carbon
     */
    public function lastDay(): Carbon
    {
        return $this->filled('to')
            ? Carbon::parse($this->string('to')->toString())->startOfDay()->min(today())
            : today();
    }
}
