<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\FeedingLog;
use App\Services\DaySchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class UpdateFeedingLogRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'food_id'     => ['sometimes', 'nullable', 'exists:foods,id'],
            'amount'      => ['sometimes', 'required', 'numeric', 'min:0'],
            'unit'        => ['sometimes', 'required', 'string', 'max:50'],
            'fed_at'      => ['sometimes', 'nullable', 'date'],
            'feed_time'   => ['sometimes', 'nullable', 'string', 'date_format:H:i'],
            'was_skipped' => ['sometimes', 'boolean'],
            'skip_reason' => ['nullable', 'string', 'max:255', 'required_if:was_skipped,true'],
            'notes'       => ['sometimes', 'nullable', 'string'],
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
            if ($this->has('amount') && (float) $this->input('amount') === 0.0 && ! $this->filled('skip_reason')) {
                $validator->errors()->add('skip_reason', 'The skip reason field is required when amount is 0.');
            }

            if (! $this->has('feed_time')) {
                return;
            }

            $feedTime = $this->input('feed_time');

            if ($feedTime === null) {
                return;
            }

            /** @var FeedingLog $feedingLog */
            $feedingLog = $this->route('feeding_log');

            // Resubmitting the stored time must not block other edits to a log
            // whose time has since left the schedule.
            if ($feedTime === $feedingLog->feed_time) {
                return;
            }

            $fedAt = Carbon::parse($this->input('fed_at') ?? $feedingLog->fed_at)->setTimezone(config('app.timezone'));
            $times = app(DaySchedule::class)->timesOn($feedingLog->dog->feedTimeSlots()->withTrashed()->get(), $fedAt);

            if (! in_array($feedTime, $times, true)) {
                $validator->errors()->add('feed_time', 'That meal time was not on this dog\'s schedule that day.');
            }
        });
    }
}
