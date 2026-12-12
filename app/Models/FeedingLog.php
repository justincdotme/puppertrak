<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\AppLocalDatetime;
use App\Models\Concerns\DefersRelatedWrites;
use Database\Factories\FeedingLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dog_id', 'dog_feed_time_id', 'food_id', 'amount', 'unit', 'fed_at', 'feed_time', 'was_skipped', 'skip_reason', 'notes'])]
class FeedingLog extends Model
{
    use DefersRelatedWrites;
    /** @use HasFactory<FeedingLogFactory> */
    use HasFactory;

    /**
     * @return void
     */
    protected static function booted(): void
    {
        // The dog is not known while attributes are being filled through a
        // relation, so the time is turned into a slot only when saving.
        static::saving(function (FeedingLog $log): void {
            $writes = $log->pullDeferredWrites();

            if (! array_key_exists('feed_time', $writes)) {
                return;
            }

            $time = $writes['feed_time'];

            $log->dog_feed_time_id = $time === null
                ? null
                : DogFeedTime::resolveFor((int) $log->dog_id, (string) $time, $log->fed_at ?? now())->id;

            $log->unsetRelation('feedTimeSlot');
        });
    }

    /**
     * @return BelongsTo<Dog, $this>
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }

    /**
     * Soft-deleted foods still resolve here so log history keeps showing the
     * food's name.
     *
     * @return BelongsTo<Food, $this>
     */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class)->withTrashed();
    }

    /**
     * Soft-deleted slots still resolve here so a log keeps its meal time after
     * the time leaves the schedule.
     *
     * @return BelongsTo<DogFeedTime, $this>
     */
    public function feedTimeSlot(): BelongsTo
    {
        return $this->belongsTo(DogFeedTime::class, 'dog_feed_time_id')->withTrashed();
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function feedTime(): Attribute
    {
        return $this->deferredAttribute('feed_time', fn (): ?string => $this->feedTimeSlot?->label());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount'      => 'decimal:2',
            'fed_at'      => AppLocalDatetime::class,
            'was_skipped' => 'boolean',
        ];
    }
}
