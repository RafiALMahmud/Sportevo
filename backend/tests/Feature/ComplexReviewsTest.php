<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Role;
use App\Models\Turf;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ComplexReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role_id' => Role::where('name', $role)->value('id')]);
    }

    private function listing(): Turf
    {
        return Turf::create(['name' => 'Corner Turf', 'location' => 'Chattogram', 'email' => null, 'turf_manager_id' => null,
            'is_approved' => true, 'price_per_slot' => 0, 'commission_rate' => 10])->fresh();
    }

    private function owned(): Turf
    {
        $owner = $this->user('turf');
        $turf = Turf::create(['name' => 'Kick Arena', 'location' => 'Dhaka', 'email' => $owner->email, 'turf_manager_id' => $owner->id,
            'is_approved' => true, 'price_per_slot' => 500, 'commission_rate' => 10]);
        $turf->fields()->create(['name' => 'Main field', 'price_per_slot' => 500]);

        return $turf->fresh();
    }

    public function test_any_signed_in_customer_can_rate_and_review_a_listing_once(): void
    {
        $listing = $this->listing();
        $customer = $this->user('user');
        $this->actingAs($customer)->getJson("/api/turfs/{$listing->id}/review-status")->assertOk()
            ->assertJsonPath('can_review', true)->assertJsonPath('needs_booking', false);
        $this->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 4, 'comment' => 'Good floodlights'])->assertCreated();
        $this->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 5, 'comment' => 'Even better'])->assertOk();
        $this->assertSame(1, $listing->reviews()->count(), 'One review per customer; posting again edits it.');

        $profile = $this->getJson('/api/complexes/corner-turf')->assertOk();
        $profile->assertJsonPath('profile.rating', 5)->assertJsonPath('profile.reviews_count', 1)
            ->assertJsonPath('profile.reviews.0.comment', 'Even better')->assertJsonPath('profile.reviews.0.verified_booking', false)
            ->assertJsonMissingPath('profile.reviews.0.user_id');
        $this->assertEquals(5, $this->getJson('/api/turfs?search=Corner')->json('data.0.reviews_avg_rating'));
    }

    public function test_listing_reviews_need_a_verified_customer_and_valid_rating(): void
    {
        $listing = $this->listing();
        $this->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 5])->assertUnauthorized();
        $this->actingAs($this->user('turf'))->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 5])->assertForbidden();
        $this->actingAs($this->user('user', ['email_verified_at' => null]))->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 5])->assertForbidden();
        $this->actingAs($this->user('user'))->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 6])->assertUnprocessable();
    }

    public function test_bookable_complexes_still_require_a_finished_booking_and_mark_reviews_verified(): void
    {
        $turf = $this->owned();
        $customer = $this->user('user');
        $this->actingAs($customer)->getJson("/api/turfs/{$turf->id}/review-status")->assertOk()
            ->assertJsonPath('can_review', false)->assertJsonPath('needs_booking', true);
        $this->postJson("/api/turfs/{$turf->id}/reviews", ['rating' => 5])->assertUnprocessable();

        $booking = Booking::create(['turf_id' => $turf->id, 'field_id' => $turf->fields->first()->id, 'user_id' => $customer->id,
            'start_time' => now()->subHours(3), 'end_time' => now()->subHours(2), 'status' => 'completed', 'price' => 500, 'commission_rate' => 10]);
        $this->getJson("/api/turfs/{$turf->id}/review-status")->assertJsonPath('can_review', true)->assertJsonPath('eligible_bookings.0.id', $booking->id);
        $this->postJson("/api/turfs/{$turf->id}/reviews", ['rating' => 4, 'booking_id' => $booking->id])->assertCreated();
        $this->getJson('/api/complexes/kick-arena')->assertJsonPath('profile.reviews.0.verified_booking', true);
    }

    public function test_only_admins_moderate_listing_reviews_and_hidden_ones_disappear(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->user('user'))->postJson("/api/turfs/{$listing->id}/reviews", ['rating' => 1, 'comment' => 'spam'])->assertCreated();
        $review = $listing->reviews()->firstOrFail();
        $this->actingAs($this->user('turf'))->patchJson("/api/reviews/{$review->id}", ['is_hidden' => true])->assertForbidden();
        $this->actingAs($this->user('admin'))->patchJson("/api/reviews/{$review->id}", ['is_hidden' => true])->assertOk();
        $this->getJson('/api/complexes/corner-turf')->assertJsonPath('profile.reviews_count', 0)->assertJsonCount(0, 'profile.reviews');
    }
}
