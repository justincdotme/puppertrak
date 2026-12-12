<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogVet;
use App\Models\Vet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DogVetTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
     */
    public static function detailsWithoutAVet(): array
    {
        return [
            'create with a phone and no name'           => ['POST', ['name' => 'Rex', 'primary_vet_phone' => '555-0101'], 'primary_vet_name'],
            'create with an address and an empty name'  => ['POST', ['name' => 'Rex', 'emergency_vet_name' => null, 'emergency_vet_address' => '1 Main St'], 'emergency_vet_name'],
            'update with a phone when the dog has none' => ['PUT', ['emergency_vet_phone' => '555-0101'], 'emergency_vet_name'],
            'update with a phone and an emptied name'   => ['PUT', ['primary_vet_name' => null, 'primary_vet_phone' => '555-0101'], 'primary_vet_name'],
        ];
    }

    /**
     * @return void
     */
    public function test_dogs_with_the_same_vet_share_one_row_and_see_each_others_edits(): void
    {
        $first  = Dog::factory()->create(['primary_vet_name' => 'Oak Street Vet', 'primary_vet_phone' => '555-0101']);
        $second = Dog::factory()->create(['primary_vet_name' => ' oak street vet ']);

        $this->putJson("/api/dogs/{$second->id}", ['primary_vet_phone' => '555-0202'])->assertOk();

        $this->assertSame(1, Vet::count());
        $this->getJson("/api/dogs/{$first->id}")->assertOk()->assertJsonPath('data.primary_vet_phone', '555-0202');
    }

    /**
     * @return void
     */
    public function test_joining_an_existing_vet_without_details_keeps_the_details_it_has(): void
    {
        $first = Dog::factory()->create([
            'primary_vet_name'    => 'Oak Street Vet',
            'primary_vet_phone'   => '555-0101',
            'primary_vet_address' => '1 Main St',
        ]);

        $this->postJson('/api/dogs', ['name' => 'Rex', 'primary_vet_name' => 'Oak Street Vet', 'primary_vet_phone' => null])
            ->assertCreated();

        $this->assertSame(1, Vet::count());
        $this->getJson("/api/dogs/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.primary_vet_phone', '555-0101')
            ->assertJsonPath('data.primary_vet_address', '1 Main St');
    }

    /**
     * @return void
     */
    public function test_changing_the_vet_name_moves_the_dog_to_another_vet_without_renaming_the_first(): void
    {
        $first  = Dog::factory()->create(['primary_vet_name' => 'Oak Street Vet']);
        $second = Dog::factory()->create(['primary_vet_name' => 'Oak Street Vet']);

        $this->putJson("/api/dogs/{$second->id}", ['primary_vet_name' => 'Elm Street Vet'])
            ->assertOk()
            ->assertJsonPath('data.primary_vet_name', 'Elm Street Vet');

        $this->getJson("/api/dogs/{$first->id}")->assertOk()->assertJsonPath('data.primary_vet_name', 'Oak Street Vet');
        $this->assertSame(1, DogVet::where('dog_id', $second->id)->count());
    }

    /**
     * @return void
     */
    public function test_clearing_the_vet_name_removes_the_link_and_keeps_the_vet(): void
    {
        $dog = Dog::factory()->create(['emergency_vet_name' => 'City ER', 'emergency_vet_phone' => '555-0199']);

        $this->putJson("/api/dogs/{$dog->id}", ['emergency_vet_name' => null])
            ->assertOk()
            ->assertJsonPath('data.emergency_vet_name', null)
            ->assertJsonPath('data.emergency_vet_phone', null);

        $this->assertSame(0, DogVet::where('dog_id', $dog->id)->count());
        $this->assertSame(1, Vet::where('name', 'City ER')->count());
    }

    /**
     * @param string               $method     HTTP method.
     * @param array<string, mixed> $payload    Fields submitted.
     * @param string               $errorField Expected validation error key.
     *
     * @return void
     */
    #[DataProvider('detailsWithoutAVet')]
    public function test_a_phone_or_address_needs_a_vet_to_belong_to(string $method, array $payload, string $errorField): void
    {
        $dog = Dog::factory()->create(['primary_vet_name' => 'Oak Street Vet']);
        $uri = $method === 'POST' ? '/api/dogs' : "/api/dogs/{$dog->id}";

        $this->json($method, $uri, $payload)->assertUnprocessable()->assertJsonValidationErrors($errorField);
    }
}
