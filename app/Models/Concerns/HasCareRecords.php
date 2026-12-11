<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\DogTreatment;
use App\Models\DogVaccination;
use App\Models\DogVet;
use App\Models\DogWeight;
use App\Models\Vaccine;
use App\Models\Vet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Health records kept as rows, read and assigned through the flat attribute
 * names the API has always used.
 */
trait HasCareRecords
{
    /**
     * @return HasMany<DogWeight, $this>
     */
    public function weights(): HasMany
    {
        return $this->hasMany(DogWeight::class);
    }

    /**
     * @return HasMany<DogVaccination, $this>
     */
    public function vaccinations(): HasMany
    {
        return $this->hasMany(DogVaccination::class);
    }

    /**
     * @return HasMany<DogTreatment, $this>
     */
    public function treatments(): HasMany
    {
        return $this->hasMany(DogTreatment::class);
    }

    /**
     * @return HasMany<DogVet, $this>
     */
    public function vetLinks(): HasMany
    {
        return $this->hasMany(DogVet::class);
    }

    /**
     * Undated measurements rank last so a reading of unknown age never hides a
     * dated one.
     *
     * @return DogWeight|null
     */
    public function currentWeight(): ?DogWeight
    {
        return $this->weights
            ->sort(fn (DogWeight $a, DogWeight $b): int => [$b->measured_on?->getTimestamp() ?? PHP_INT_MIN, $b->id]
                <=> [$a->measured_on?->getTimestamp() ?? PHP_INT_MIN, $a->id])
            ->first();
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function weight(): Attribute
    {
        return $this->deferredAttribute('weight', fn (): ?string => $this->currentWeight()?->weight);
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function weightUnit(): Attribute
    {
        return $this->deferredAttribute('weight_unit', fn (): string => $this->currentWeight()->unit ?? 'lb');
    }

    /**
     * @return Attribute<Carbon|null, mixed>
     */
    protected function rabiesVaccineDate(): Attribute
    {
        return $this->deferredAttribute('rabies_vaccine_date', fn (): ?Carbon => $this->latestVaccinationDate(Vaccine::RABIES));
    }

    /**
     * @return Attribute<Carbon|null, mixed>
     */
    protected function da2ppVaccineDate(): Attribute
    {
        return $this->deferredAttribute('da2pp_vaccine_date', fn (): ?Carbon => $this->latestVaccinationDate(Vaccine::DA2PP));
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function primaryVetName(): Attribute
    {
        return $this->deferredAttribute('primary_vet_name', fn (): ?string => $this->vetInRole(DogVet::ROLE_PRIMARY)?->name);
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function primaryVetPhone(): Attribute
    {
        return $this->deferredAttribute('primary_vet_phone', fn (): ?string => $this->vetInRole(DogVet::ROLE_PRIMARY)?->phone);
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function primaryVetAddress(): Attribute
    {
        return $this->deferredAttribute('primary_vet_address', fn (): ?string => $this->vetInRole(DogVet::ROLE_PRIMARY)?->address);
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function emergencyVetName(): Attribute
    {
        return $this->deferredAttribute('emergency_vet_name', fn (): ?string => $this->vetInRole(DogVet::ROLE_EMERGENCY)?->name);
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function emergencyVetPhone(): Attribute
    {
        return $this->deferredAttribute('emergency_vet_phone', fn (): ?string => $this->vetInRole(DogVet::ROLE_EMERGENCY)?->phone);
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function emergencyVetAddress(): Attribute
    {
        return $this->deferredAttribute('emergency_vet_address', fn (): ?string => $this->vetInRole(DogVet::ROLE_EMERGENCY)?->address);
    }

    /**
     * @param string $role
     *
     * @return Vet|null
     */
    private function vetInRole(string $role): ?Vet
    {
        return $this->vetLinks->firstWhere('role', $role)?->vet;
    }

    /**
     * @param string $vaccineName
     *
     * @return Carbon|null
     */
    private function latestVaccinationDate(string $vaccineName): ?Carbon
    {
        return $this->vaccinations
            ->filter(fn (DogVaccination $vaccination): bool => $vaccination->given_on !== null
                && $vaccination->vaccine?->name === $vaccineName)
            ->sortByDesc('given_on')
            ->first()
            ?->given_on;
    }
}
