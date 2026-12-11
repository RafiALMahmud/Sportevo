<?php

namespace Tests\Feature;

use App\Models\Turf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitySpellingSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_chattogram_chittagong_and_chottogram_find_the_same_complexes(): void
    {
        $listing = fn ($name, $location) => Turf::create(['name' => $name, 'location' => $location, 'email' => null, 'turf_manager_id' => null,
            'is_approved' => true, 'price_per_slot' => 0, 'commission_rate' => 10]);
        $ctg = $listing('Riverview Arena', 'Bridge Ghat, Chattogram 3000');
        $old = $listing('Port Turf', 'Agrabad, Chittagong');
        $listing('Dhaka Arena', 'Mirpur, Dhaka');

        foreach (['Chattogram', 'chittagong', 'CHOTTOGRAM', 'Agrabad, Chattogram'] as $term) {
            $ids = collect($this->getJson('/api/turfs?search='.urlencode($term))->assertOk()->json('data'))->pluck('id');
            $expected = $term === 'Agrabad, Chattogram' ? [$old->id] : [$ctg->id, $old->id];
            $this->assertEqualsCanonicalizing($expected, $ids->all(), "search=$term");
        }
        $ids = collect($this->getJson('/api/turfs?location=Chittagong')->assertOk()->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([$ctg->id, $old->id], $ids->all());
        $this->assertCount(1, $this->getJson('/api/turfs?search=Dhaka')->json('data'), 'Other searches are unchanged.');
    }
}
