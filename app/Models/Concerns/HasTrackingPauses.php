<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Dog;
use App\Models\DogTrackingPause;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hiding and archiving both pause a dog's tracking. Each pause is kept, so past
 * days inside one are never read as missed.
 */
trait HasTrackingPauses
{
    /**
     * @return HasMany<DogTrackingPause, $this>
     */
    public function trackingPauses(): HasMany
    {
        return $this->hasMany(DogTrackingPause::class);
    }

    /**
     * @param string               $kind
     * @param CarbonInterface|null $at   Start of the pause instead of now.
     *
     * @return void
     */
    public function pauseTracking(string $kind, ?CarbonInterface $at = null): void
    {
        if ($this->openPauseStart($kind) !== null) {
            return;
        }

        $this->trackingPauses()->create(['kind' => $kind, 'started_at' => $at ?? now()]);
        $this->unsetRelation('trackingPauses');
    }

    /**
     * @param string $kind
     *
     * @return void
     */
    public function resumeTracking(string $kind): void
    {
        $this->trackingPauses()->where('kind', $kind)->whereNull('ended_at')->update(['ended_at' => now()]);
        $this->unsetRelation('trackingPauses');
    }

    /**
     * @param CarbonInterface $at
     *
     * @return boolean
     */
    public function wasPausedAt(CarbonInterface $at): bool
    {
        return $this->wasPausedDuring($at, $at);
    }

    /**
     * @param CarbonInterface $from
     * @param CarbonInterface $to
     *
     * @return boolean
     */
    public function wasPausedDuring(CarbonInterface $from, CarbonInterface $to): bool
    {
        return $this->trackingPauses->contains(
            fn (DogTrackingPause $pause): bool => $pause->started_at->lte($to)
                && ($pause->ended_at === null || $pause->ended_at->gte($from)),
        );
    }

    /**
     * @param Builder<Dog> $query
     *
     * @return Builder<Dog>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereDoesntHave('trackingPauses', $this->openPause(DogTrackingPause::KIND_ARCHIVED));
    }

    /**
     * @param Builder<Dog> $query
     *
     * @return Builder<Dog>
     */
    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereHas('trackingPauses', $this->openPause(DogTrackingPause::KIND_ARCHIVED));
    }

    /**
     * @param Builder<Dog> $query
     *
     * @return Builder<Dog>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereDoesntHave('trackingPauses', $this->openPause(DogTrackingPause::KIND_HIDDEN));
    }

    /**
     * @return Attribute<Carbon|null, never>
     */
    protected function archivedAt(): Attribute
    {
        return Attribute::get(fn (): ?Carbon => $this->openPauseStart(DogTrackingPause::KIND_ARCHIVED))
            ->withoutObjectCaching();
    }

    /**
     * @return Attribute<Carbon|null, never>
     */
    protected function hiddenAt(): Attribute
    {
        return Attribute::get(fn (): ?Carbon => $this->openPauseStart(DogTrackingPause::KIND_HIDDEN))
            ->withoutObjectCaching();
    }

    /**
     * @param string $kind
     *
     * @return Carbon|null
     */
    private function openPauseStart(string $kind): ?Carbon
    {
        return $this->trackingPauses
            ->first(fn (DogTrackingPause $pause): bool => $pause->kind === $kind && $pause->ended_at === null)
            ?->started_at;
    }

    /**
     * @param string $kind
     *
     * @return Closure(Builder<DogTrackingPause>): Builder<DogTrackingPause>
     */
    private function openPause(string $kind): Closure
    {
        return fn (Builder $pauses): Builder => $pauses->where('kind', $kind)->whereNull('ended_at');
    }
}
