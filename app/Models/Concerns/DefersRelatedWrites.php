<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Lets a model keep an attribute whose value lives in related rows. Rows cannot
 * be written before the model has a key, so an assigned value is held until the
 * model saves.
 */
trait DefersRelatedWrites
{
    /** @var array<string, mixed> */
    private array $deferredWrites = [];

    /**
     * @param string           $key  Attribute name.
     * @param Closure(): mixed $read Builds the value from related rows.
     *
     * @return Attribute<mixed, mixed>
     */
    protected function deferredAttribute(string $key, Closure $read): Attribute
    {
        return Attribute::make(
            get: fn (): mixed => $read(),
            set: function (mixed $value) use ($key): array {
                $this->deferredWrites[$key] = $value;

                return [];
            },
        )->withoutObjectCaching();
    }

    /**
     * @return array<string, mixed>
     */
    protected function pullDeferredWrites(): array
    {
        $writes               = $this->deferredWrites;
        $this->deferredWrites = [];

        return $writes;
    }
}
