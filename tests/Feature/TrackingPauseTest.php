<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingPauseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return void
     */
    public function test_hiding_twice_keeps_both_periods(): void
    {
        $dog = Dog::factory()->create();

        $this->at('2026-10-01 08:00', "/api/dogs/{$dog->id}/hide");
        $this->at('2026-10-03 08:00', "/api/dogs/{$dog->id}/unhide");
        $this->at('2026-10-10 08:00', "/api/dogs/{$dog->id}/hide");
        $this->at('2026-10-12 08:00', "/api/dogs/{$dog->id}/unhide");

        $dog = Dog::findOrFail($dog->id);

        $this->assertTrue($dog->wasPausedAt(Carbon::parse('2026-10-02 12:00')));
        $this->assertFalse($dog->wasPausedAt(Carbon::parse('2026-10-05 12:00')));
        $this->assertTrue($dog->wasPausedAt(Carbon::parse('2026-10-11 12:00')));
        $this->assertNull($dog->hidden_at);
    }

    /**
     * @return void
     */
    public function test_archiving_an_archived_dog_keeps_the_first_date(): void
    {
        $dog = Dog::factory()->create();

        $this->at('2026-10-01 08:00', "/api/dogs/{$dog->id}/archive");
        $this->at('2026-10-05 08:00', "/api/dogs/{$dog->id}/archive");

        $this->assertTrue(Dog::findOrFail($dog->id)->archived_at?->equalTo(Carbon::parse('2026-10-01 08:00')));
        $this->assertDatabaseCount('dog_tracking_pauses', 1);
    }

    /**
     * Unhiding an archived dog must not bring it back into tracking.
     *
     * @return void
     */
    public function test_a_dog_can_be_hidden_and_archived_at_once(): void
    {
        $dog = Dog::factory()->create();

        $this->at('2026-10-01 08:00', "/api/dogs/{$dog->id}/hide");
        $this->at('2026-10-02 08:00', "/api/dogs/{$dog->id}/archive");
        $this->at('2026-10-03 08:00', "/api/dogs/{$dog->id}/unhide");

        $dog = Dog::findOrFail($dog->id);

        $this->assertNull($dog->hidden_at);
        $this->assertTrue($dog->archived_at?->equalTo(Carbon::parse('2026-10-02 08:00')));
        $this->assertTrue($dog->wasPausedAt(Carbon::parse('2026-10-04 08:00')));
    }

    /**
     * @param string $time Clock time for the request.
     * @param string $uri
     *
     * @return void
     */
    private function at(string $time, string $uri): void
    {
        Carbon::setTestNow(Carbon::parse($time));
        $this->postJson($uri)->assertOk();
    }
}
