<?php

declare(strict_types=1);

namespace App\Services\CareRecords;

use App\Models\Dog;
use App\Models\DogVaccination;
use App\Models\Vaccine;
use Illuminate\Support\Carbon;

final class VaccinationDateWriter
{
    /**
     * A later date is a new shot. An earlier date can only be a correction of
     * the latest one.
     *
     * @param Dog    $dog
     * @param string $vaccineName Catalog name, such as Vaccine::RABIES.
     * @param mixed  $date        Date string or null.
     *
     * @return void
     */
    public function write(Dog $dog, string $vaccineName, mixed $date): void
    {
        if ($date === null) {
            $dog->vaccinations()->whereRelation('vaccine', 'name', $vaccineName)->delete();

            return;
        }

        $vaccine = Vaccine::firstOrCreate(['name' => $vaccineName]);
        $givenOn = Carbon::parse((string) $date)->startOfDay();

        /** @var DogVaccination|null $latest */
        $latest = $dog->vaccinations()
            ->where('vaccine_id', $vaccine->id)
            ->whereNotNull('given_on')
            ->orderByDesc('given_on')
            ->first();

        if ($latest === null || $givenOn->gt($latest->given_on)) {
            $dog->vaccinations()->create(['vaccine_id' => $vaccine->id, 'given_on' => $givenOn]);

            return;
        }

        if ($givenOn->lt($latest->given_on)) {
            $latest->update(['given_on' => $givenOn]);
        }
    }
}
