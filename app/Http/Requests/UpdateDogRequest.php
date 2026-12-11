<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Dog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDogRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'                  => ['sometimes', 'required', 'string', 'max:255'],
            'breed'                 => ['sometimes', 'nullable', 'string', 'max:255'],
            'date_of_birth'         => ['sometimes', 'nullable', 'date'],
            'age_years'             => ['sometimes', 'nullable', 'integer', 'between:0,30'],
            'sex'                   => ['sometimes', 'nullable', 'in:male,female'],
            'is_neutered_or_spayed' => ['sometimes', 'boolean'],
            'weight'                => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'weight_unit'           => ['sometimes', 'nullable', 'in:lb,kg'],
            'color_markings'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'microchip_number'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'rabies_vaccine_date'   => ['sometimes', 'nullable', 'date'],
            'da2pp_vaccine_date'    => ['sometimes', 'nullable', 'date'],
            'other_vaccines'        => ['sometimes', 'nullable', 'string'],
            'allergies'             => ['sometimes', 'nullable', 'string'],
            'medical_conditions'    => ['sometimes', 'nullable', 'string'],
            'current_medications'   => ['sometimes', 'nullable', 'string'],
            'primary_vet_name'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'primary_vet_phone'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'primary_vet_address'   => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_vet_name'    => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_vet_phone'   => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_vet_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'owner_name'            => ['sometimes', 'nullable', 'string', 'max:255'],
            'owner_phone'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes'                 => ['sometimes', 'nullable', 'string'],
            'feed_times'            => ['sometimes', 'nullable', 'array', 'max:10'],
            'feed_times.*'          => ['date_format:H:i', 'distinct'],
            'feeding_instructions'  => ['sometimes', 'nullable', 'string'],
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
            /** @var Dog $dog */
            $dog = $this->route('dog');

            foreach (['primary', 'emergency'] as $role) {
                if (! $this->filled("{$role}_vet_phone") && ! $this->filled("{$role}_vet_address")) {
                    continue;
                }

                // An omitted name means "the vet this dog already has", so the
                // details are only homeless when there is no such vet.
                $hasVet = $this->has("{$role}_vet_name")
                    ? $this->filled("{$role}_vet_name")
                    : $dog->vetLinks()->where('role', $role)->exists();

                if (! $hasVet) {
                    $validator->errors()->add("{$role}_vet_name", 'A vet name is required when a phone or address is given.');
                }
            }
        });
    }
}
