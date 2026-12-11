<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const META_KEYS = [
        'vet_providers',
        'emergency_vet_note',
        'weights',
        'vaccines',
        'rabies_tag',
        'treatments',
        'date_of_birth_estimated',
    ];

    private const VACCINE_ALIASES = ['DHPP' => 'DA2PP'];

    /**
     * Stops on anything it cannot place, so no value is dropped silently. The
     * old columns are still present when it stops.
     *
     * @return void
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('dogs')->orderBy('id')->get() as $dog) {
                $meta = $this->decodeMeta($dog);

                $this->copyFeedTimes($dog);
                $this->copyVets($dog, $meta);
                $this->copyVaccinations($dog, $meta);
                $this->copyWeights($dog, $meta);
                $this->copyTreatments($dog, $meta);

                if (($meta['date_of_birth_estimated'] ?? false) === true) {
                    DB::table('dogs')->where('id', $dog->id)->update(['date_of_birth_is_estimated' => true]);
                }
            }

            $this->copyFeedingLogSlots();
            $this->copySupplementTimes();
        });
    }

    /**
     * The copied rows go away when the tables are dropped.
     *
     * @return void
     */
    public function down(): void {}

    /**
     * @param object $dog
     *
     * @return array<string, mixed>
     */
    private function decodeMeta(object $dog): array
    {
        if ($dog->meta === null) {
            return [];
        }

        $meta = json_decode((string) $dog->meta, true);

        if (! is_array($meta)) {
            $this->stop($dog, 'meta is not a JSON object');
        }

        $this->assertKeys($dog, 'meta', $meta, self::META_KEYS);

        return $meta;
    }

    /**
     * @param object $dog
     *
     * @return void
     */
    private function copyFeedTimes(object $dog): void
    {
        $times = json_decode((string) $dog->feed_times, true);

        if (! is_array($times)) {
            return;
        }

        $stamp = $this->scheduleStamp($dog);

        foreach (array_unique(array_map($this->storageTime(...), $times)) as $time) {
            DB::table('dog_feed_times')->insert([
                'dog_id'     => $dog->id,
                'time'       => $time,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    /**
     * A log whose time is no longer scheduled gets a slot that is already
     * removed. Its timestamps match the last schedule change so the dashboard
     * does not read the migration as a new one.
     *
     * @return void
     */
    private function copyFeedingLogSlots(): void
    {
        $logs = DB::table('feeding_logs')->whereNotNull('feed_time')->orderBy('id')->get(['id', 'dog_id', 'feed_time']);

        foreach ($logs as $log) {
            if (trim((string) $log->feed_time) === '') {
                continue;
            }

            $time   = $this->storageTime((string) $log->feed_time);
            $slotId = DB::table('dog_feed_times')->where('dog_id', $log->dog_id)->where('time', $time)->value('id');

            if ($slotId === null) {
                $dog   = DB::table('dogs')->where('id', $log->dog_id)->first();
                $stamp = $this->scheduleStamp($dog);

                $slotId = DB::table('dog_feed_times')->insertGetId([
                    'dog_id'     => $log->dog_id,
                    'time'       => $time,
                    'created_at' => $dog->created_at ?? $stamp,
                    'updated_at' => $stamp,
                    'deleted_at' => $stamp,
                ]);
            }

            DB::table('feeding_logs')->where('id', $log->id)->update(['dog_feed_time_id' => $slotId]);
        }
    }

    /**
     * @return void
     */
    private function copySupplementTimes(): void
    {
        foreach (DB::table('dog_supplements')->whereNotNull('times')->orderBy('id')->get() as $assignment) {
            $times = json_decode((string) $assignment->times, true);

            if (! is_array($times)) {
                continue;
            }

            foreach (array_unique(array_map($this->storageTime(...), $times)) as $time) {
                DB::table('dog_supplement_times')->insert([
                    'dog_supplement_id' => $assignment->id,
                    'time'              => $time,
                    'created_at'        => $assignment->created_at ?? now(),
                    'updated_at'        => $assignment->updated_at ?? now(),
                ]);
            }
        }
    }

    /**
     * @param object               $dog
     * @param array<string, mixed> $meta
     *
     * @return void
     */
    private function copyVets(object $dog, array $meta): void
    {
        foreach (['primary', 'emergency'] as $role) {
            $name    = $this->text($dog->{"{$role}_vet_name"});
            $phone   = $this->text($dog->{"{$role}_vet_phone"});
            $address = $this->text($dog->{"{$role}_vet_address"});

            if ($name === null) {
                if ($phone !== null || $address !== null) {
                    $this->stop($dog, "{$role} vet phone or address with no name");
                }

                continue;
            }

            $this->linkVet($dog, $this->vetId($dog, $name, $phone, $address), $role, null);
        }

        foreach ($meta['vet_providers'] ?? [] as $provider) {
            $this->assertKeys($dog, 'meta.vet_providers', $provider, ['name', 'phone', 'address', 'used_for']);

            $name = $this->text($provider['name'] ?? null);

            if ($name === null) {
                $this->stop($dog, 'vet provider with no name');
            }

            $vetId = $this->vetId($dog, $name, $this->text($provider['phone'] ?? null), $this->text($provider['address'] ?? null));

            $this->linkVet($dog, $vetId, 'other', $this->text($provider['used_for'] ?? null));
        }

        if (! isset($meta['emergency_vet_note'])) {
            return;
        }

        $note = $meta['emergency_vet_note'];
        $this->assertKeys($dog, 'meta.emergency_vet_note', $note, ['scope', 'reason', 'valid_through']);

        $links = DB::table('dog_vet')
            ->where('dog_id', $dog->id)
            ->where('role', 'other')
            ->where('used_for', 'like', '%emergency%')
            ->pluck('id');

        if ($links->count() !== 1) {
            $this->stop($dog, "emergency vet note needs exactly one vet used for emergencies, found {$links->count()}");
        }

        DB::table('dog_vet')->where('id', $links->first())->update([
            'notes'         => implode('; ', array_filter([$this->text($note['scope'] ?? null), $this->text($note['reason'] ?? null)])),
            'valid_through' => $note['valid_through'] ?? null,
        ]);
    }

    /**
     * @param object      $dog
     * @param string      $name
     * @param string|null $phone
     * @param string|null $address
     *
     * @return integer
     */
    private function vetId(object $dog, string $name, ?string $phone, ?string $address): int
    {
        $vet = DB::table('vets')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        if ($vet === null) {
            return (int) DB::table('vets')->insertGetId([
                'name'       => $name,
                'phone'      => $phone,
                'address'    => $address,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['phone' => $phone, 'address' => $address] as $field => $value) {
            if ($value === null) {
                continue;
            }

            if ($vet->{$field} !== null && $vet->{$field} !== $value) {
                $this->stop($dog, "vet '{$vet->name}' has two different {$field} values");
            }

            DB::table('vets')->where('id', $vet->id)->update([$field => $value]);
        }

        return (int) $vet->id;
    }

    /**
     * @param object      $dog
     * @param integer     $vetId
     * @param string      $role
     * @param string|null $usedFor
     *
     * @return void
     */
    private function linkVet(object $dog, int $vetId, string $role, ?string $usedFor): void
    {
        DB::table('dog_vet')->insert([
            'dog_id'     => $dog->id,
            'vet_id'     => $vetId,
            'role'       => $role,
            'used_for'   => $usedFor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param object               $dog
     * @param array<string, mixed> $meta
     *
     * @return void
     */
    private function copyVaccinations(object $dog, array $meta): void
    {
        $rows = [];

        foreach ($meta['vaccines'] ?? [] as $entry) {
            $this->assertKeys($dog, 'meta.vaccines', $entry, ['name', 'given', 'due', 'interval', 'note']);

            $name = $this->text($entry['name'] ?? null);

            if ($name === null) {
                $this->stop($dog, 'vaccine with no name');
            }

            $notes = $this->text($entry['note'] ?? null);

            if (isset(self::VACCINE_ALIASES[$name])) {
                $notes = "Listed as {$name}" . ($notes === null ? '' : "; {$notes}");
                $name  = self::VACCINE_ALIASES[$name];
            }

            $givenOn  = isset($entry['given']) ? substr((string) $entry['given'], 0, 10) : null;
            $interval = $this->intervalMonths($dog, $entry['interval'] ?? null);

            if (isset($entry['due'])) {
                $due      = substr((string) $entry['due'], 0, 10);
                $computed = $givenOn !== null && $interval !== null
                    ? Carbon::parse($givenOn)->addMonthsNoOverflow($interval)->toDateString()
                    : null;

                if ($computed !== $due) {
                    $this->stop($dog, "due date {$due} for {$name} does not equal the given date plus the interval");
                }
            }

            $rows[] = ['vaccine' => $name, 'given_on' => $givenOn, 'interval_months' => $interval, 'tag_number' => null, 'notes' => $notes];
        }

        foreach (['Rabies' => $dog->rabies_vaccine_date, 'DA2PP' => $dog->da2pp_vaccine_date] as $name => $date) {
            if ($date === null) {
                continue;
            }

            $givenOn = substr((string) $date, 0, 10);

            foreach ($rows as $row) {
                if ($row['vaccine'] === $name && $row['given_on'] === $givenOn) {
                    continue 2;
                }
            }

            $rows[] = ['vaccine' => $name, 'given_on' => $givenOn, 'interval_months' => null, 'tag_number' => null, 'notes' => null];
        }

        $tag = $this->text($meta['rabies_tag'] ?? null);

        if ($tag !== null) {
            $latest = null;

            foreach ($rows as $index => $row) {
                if ($row['vaccine'] !== 'Rabies' || $row['given_on'] === null) {
                    continue;
                }

                if ($latest === null || $row['given_on'] > $rows[$latest]['given_on']) {
                    $latest = $index;
                }
            }

            if ($latest === null) {
                $this->stop($dog, "rabies tag {$tag} has no Rabies vaccination to belong to");
            }

            $rows[$latest]['tag_number'] = $tag;
        }

        foreach ($rows as $row) {
            $vaccineId = DB::table('vaccines')->where('name', $row['vaccine'])->value('id')
                ?? DB::table('vaccines')->insertGetId(['name' => $row['vaccine'], 'created_at' => now(), 'updated_at' => now()]);

            DB::table('dog_vaccinations')->insert([
                'dog_id'          => $dog->id,
                'vaccine_id'      => $vaccineId,
                'given_on'        => $row['given_on'],
                'interval_months' => $row['interval_months'],
                'tag_number'      => $row['tag_number'],
                'notes'           => $row['notes'],
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    }

    /**
     * @param object $dog
     * @param mixed  $interval
     *
     * @return integer|null
     */
    private function intervalMonths(object $dog, mixed $interval): ?int
    {
        if ($interval === null) {
            return null;
        }

        if (preg_match('/^(\d+) years?$/', trim((string) $interval), $matches) !== 1) {
            $this->stop($dog, "interval '{$interval}' is not a number of years");
        }

        return (int) $matches[1] * 12;
    }

    /**
     * @param object               $dog
     * @param array<string, mixed> $meta
     *
     * @return void
     */
    private function copyWeights(object $dog, array $meta): void
    {
        $latest = null;

        foreach ($meta['weights'] ?? [] as $entry) {
            $this->assertKeys($dog, 'meta.weights', $entry, ['weight', 'unit', 'measured_on', 'estimated']);

            if (! isset($entry['weight'])) {
                $this->stop($dog, 'weight entry with no weight');
            }

            $row = [
                'weight'       => $this->decimal($entry['weight']),
                'unit'         => $this->text($entry['unit'] ?? null) ?? $dog->weight_unit,
                'measured_on'  => isset($entry['measured_on']) ? substr((string) $entry['measured_on'], 0, 10) : null,
                'is_estimated' => ($entry['estimated'] ?? false) === true,
            ];

            DB::table('dog_weights')->insert($row + ['dog_id' => $dog->id, 'created_at' => now(), 'updated_at' => now()]);

            if ($latest === null || (string) $row['measured_on'] >= (string) $latest['measured_on']) {
                $latest = $row;
            }
        }

        if ($dog->weight === null) {
            return;
        }

        $flat = $this->decimal($dog->weight);

        if ($latest === null) {
            DB::table('dog_weights')->insert([
                'dog_id'     => $dog->id,
                'weight'     => $flat,
                'unit'       => $dog->weight_unit,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        if ($latest['weight'] !== $flat || $latest['unit'] !== $dog->weight_unit) {
            $this->stop($dog, "flat weight {$flat} {$dog->weight_unit} differs from the latest measurement {$latest['weight']} {$latest['unit']}");
        }
    }

    /**
     * @param object               $dog
     * @param array<string, mixed> $meta
     *
     * @return void
     */
    private function copyTreatments(object $dog, array $meta): void
    {
        foreach ($meta['treatments'] ?? [] as $entry) {
            $this->assertKeys($dog, 'meta.treatments', $entry, ['name', 'date']);

            $name = $this->text($entry['name'] ?? null);

            if ($name === null) {
                $this->stop($dog, 'treatment with no name');
            }

            DB::table('dog_treatments')->insert([
                'dog_id'     => $dog->id,
                'name'       => $name,
                'treated_on' => isset($entry['date']) ? substr((string) $entry['date'], 0, 10) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param object        $dog
     * @param string        $where   Location of the entry, for the message.
     * @param mixed         $entry
     * @param array<string> $allowed
     *
     * @return void
     */
    private function assertKeys(object $dog, string $where, mixed $entry, array $allowed): void
    {
        if (! is_array($entry)) {
            $this->stop($dog, "{$where} holds a value that is not an object");
        }

        $unknown = array_diff(array_keys($entry), $allowed);

        if ($unknown !== []) {
            $this->stop($dog, "unknown key '" . implode("', '", $unknown) . "' in {$where}");
        }
    }

    /**
     * @param object $dog
     *
     * @return string
     */
    private function scheduleStamp(object $dog): string
    {
        return (string) ($dog->feed_times_set_at ?? $dog->created_at ?? now()->toDateTimeString());
    }

    /**
     * @param string $time HH:MM or HH:MM:SS.
     *
     * @return string HH:MM:SS.
     */
    private function storageTime(string $time): string
    {
        return substr($time, 0, 5) . ':00';
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    private function decimal(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @param mixed $value
     *
     * @return string|null
     */
    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * @param object $dog
     * @param string $reason
     *
     * @return never
     */
    private function stop(object $dog, string $reason): never
    {
        throw new RuntimeException("PUP-27 data copy stopped at dog {$dog->id}: {$reason}");
    }
};
