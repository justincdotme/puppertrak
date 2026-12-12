<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\DaySchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreFeedingLogRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'food_id'     => ['nullable', 'exists:foods,id'],
            'amount'      => ['required', 'numeric', 'min:0'],
            'unit'        => ['required', 'string', 'max:50'],
            'fed_at'      => ['nullable', 'date'],
            'feed_time'   => ['nullable', 'string', 'date_format:H:i'],
            'was_skipped' => ['boolean'],
            'skip_reason' => ['nullable', 'string', 'max:255', 'required_if:was_skipped,true'],
            'notes'       => ['nullable', 'string'],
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

            // A zero-amount log means "didn't eat"; require the reason even
            // when the caller forgot to flip the was_skipped switch.
            if ((float) $this->input('amount') === 0.0 && ! $this->filled('skip_reason')) {
                $validator->errors()->add('skip_reason', 'The skip reason field is required when amount is 0.');
            }

            $feedTime = $this->input('feed_time');

            if ($feedTime === null) {
                return;
            }

            /** @var \App\Models\Dog $dog */
            $dog   = $this->route('dog');
            $fedAt = Carbon::parse($this->input('fed_at') ?? now())->setTimezone(config('app.timezone'));
            $times = app(DaySchedule::class)->timesOn($dog->feedTimeSlots()->withTrashed()->get(), $fedAt);

            if (! in_array($feedTime, $times, true)) {
                $validator->errors()->add('feed_time', 'That meal time was not on this dog\'s schedule that day.');
            }
        });
    }
}
