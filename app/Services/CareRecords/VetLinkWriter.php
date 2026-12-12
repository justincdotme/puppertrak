<?php

declare(strict_types=1);

namespace App\Services\CareRecords;

use App\Models\Dog;
use App\Models\DogVet;
use App\Models\Vet;

final class VetLinkWriter
{
    /**
     * Vets are shared between dogs, so a name selects a vet and a phone or
     * address edits that vet for every dog linked to it.
     *
     * @param Dog                  $dog
     * @param string               $role   DogVet::ROLE_PRIMARY or DogVet::ROLE_EMERGENCY.
     * @param array<string, mixed> $writes Assigned attributes, keyed by name.
     *
     * @return void
     */
    public function write(Dog $dog, string $role, array $writes): void
    {
        $details = [];

        foreach (['phone', 'address'] as $field) {
            $key = "{$role}_vet_{$field}";

            if (array_key_exists($key, $writes)) {
                $details[$field] = $writes[$key];
            }
        }

        /** @var DogVet|null $link */
        $link    = $dog->vetLinks()->where('role', $role)->first();
        $nameKey = "{$role}_vet_name";

        if (! array_key_exists($nameKey, $writes)) {
            if ($details !== []) {
                $link?->vet?->update($details);
            }

            return;
        }

        $name = trim((string) $writes[$nameKey]);

        if ($name === '') {
            $link?->delete();

            return;
        }

        $vet = Vet::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? Vet::create(['name' => $name]);

        if ($link?->vet_id === $vet->id) {
            $vet->update($details);

            return;
        }

        // Joining a vet other dogs already use must not blank out its details
        // because this dog's form left them empty.
        $vet->update(array_filter($details, fn (mixed $value): bool => $value !== null && $value !== ''));

        $link?->delete();
        $dog->vetLinks()->create(['vet_id' => $vet->id, 'role' => $role]);
    }
}
