<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Turf;
use App\Models\TurfPhoto;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DisplayPictureTest extends TestCase
{
    use RefreshDatabase;

    public function test_display_picture_is_always_the_first_photo_of_the_first_field(): void
    {
        $this->seed(RoleSeeder::class);
        Queue::fake();
        $owner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $turf = Turf::create(['name' => 'Photo Arena', 'location' => 'Dhaka', 'email' => $owner->email, 'turf_manager_id' => $owner->id,
            'is_approved' => true, 'price_per_slot' => 500, 'commission_rate' => 10]);
        $first = $turf->fields()->create(['name' => 'Pitch A', 'price_per_slot' => 500]);
        $second = $turf->fields()->create(['name' => 'Pitch B', 'price_per_slot' => 500]);
        // Uploaded in an order that previously let another photo win: field B first, field A's second photo before its first.
        TurfPhoto::create(['turf_id' => $turf->id, 'field_id' => $second->id, 'path' => 'b-1.jpg', 'sort_order' => 1]);
        TurfPhoto::create(['turf_id' => $turf->id, 'field_id' => $first->id, 'path' => 'a-2.jpg', 'sort_order' => 2]);
        TurfPhoto::create(['turf_id' => $turf->id, 'field_id' => $first->id, 'path' => 'a-1.jpg', 'sort_order' => 1]);

        $this->assertStringEndsWith('a-1.jpg', $this->getJson('/api/turfs?search=Photo')->json('data.0.photos.0.url'));
        $this->assertStringEndsWith('a-1.jpg', $this->getJson('/api/complexes/photo-arena')->json('profile.photo'));
        $this->assertStringEndsWith('a-1.jpg', $this->getJson('/api/featured-complexes')->json('data.0.photos.0.url'));
        $this->get('/c/photo-arena')->assertSee('a-1.jpg', false);
        $this->assertStringEndsWith('a-1.jpg', $this->getJson("/api/turfs/{$turf->id}")->json('turf.fields.0.photos.0.url'));
        $this->assertStringEndsWith('b-1.jpg', $this->getJson("/api/turfs/{$turf->id}")->json('turf.fields.1.photos.0.url'));
    }
}
