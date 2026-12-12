<?php

declare(strict_types=1);

namespace App\Services\CareRecords;

use App\Models\Dog;

final class WeightWriter
{
    /**
     * A changed weight or unit is a new measurement. The earlier reading stays
     * as it was taken.
     *
     * @param Dog                  $dog
     * @param array<string, mixed> $writes Assigned attributes, keyed by name.
     *
     * @return void
     */
    public function write(Dog $dog, array $writes): void
    {
        $hasWeight = array_key_exists('weight', $writes);
        $unit      = $writes['weight_unit'] ?? null;

        if (! $hasWeight && $unit === null) {
            return;
        }

        if ($hasWeight && $writes['weight'] === null) {
            $dog->weights()->delete();

            return;
        }

        $current = $dog->currentWeight();
        $weight  = $hasWeight ? number_format((float) $writes['weight'], 2, '.', '') : $current?->weight;

        if ($weight === null) {
            return;
        }

        $unit ??= $current->unit ?? 'lb';

        if ($current !== null && $current->weight === $weight && $current->unit === $unit) {
            return;
        }

        $dog->weights()->create(['weight' => $weight, 'unit' => $unit, 'measured_on' => today()]);
    }
}
