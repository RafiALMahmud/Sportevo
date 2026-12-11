<?php

namespace Tests\Feature;

use App\Models\AccountNotification;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Turf;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SportSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VenueListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SportSeeder::class]);
        Queue::fake();
    }

    private function role(string $name): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $name)->value('id')]);
    }

    private function listing(array $attributes = []): Turf
    {
        $turf = Turf::create($attributes + ['name' => 'Kick Arena', 'location' => 'Mirpur, Dhaka', 'phone' => '+880 1711-000000',
            'email' => null, 'turf_manager_id' => null, 'is_approved' => true, 'price_per_slot' => 0, 'commission_rate' => 10,
            'latitude' => 23.80, 'longitude' => 90.36]);
        $turf->sports()->sync([Sport::where('name', 'Football')->value('id')]);

        return $turf;
    }

    public function test_admins_add_listings_with_only_name_and_location(): void
    {
        foreach (['admin', 'superadmin'] as $i => $role) {
            $this->actingAs($this->role($role))->postJson('/api/admin/listings', ['name' => "Venue $i", 'location' => 'Halishahar, Chattogram'])
                ->assertCreated()->assertJsonPath('turf.listing_only', true)->assertJsonPath('turf.is_approved', true);
        }
        $this->actingAs($this->role('turf'))->postJson('/api/admin/listings', ['name' => 'X', 'location' => 'Y'])->assertForbidden();
        $this->actingAs($this->role('admin'))->postJson('/api/admin/listings', ['name' => 'Only name'])->assertUnprocessable();
        $this->assertSame(0, AccountNotification::count(), 'Listings must not raise approval alerts.');
    }

    public function test_listings_show_in_search_and_near_me_with_phone_but_have_no_profile(): void
    {
        $listing = $this->listing();
        $this->getJson('/api/turfs?search=Kick')->assertOk()->assertJsonPath('data.0.listing_only', true)->assertJsonPath('data.0.phone', '+880 1711-000000');
        $this->getJson('/api/turfs?sport=football')->assertOk()->assertJsonPath('data.0.id', $listing->id);
        $this->getJson('/api/turfs/map?lat=23.81&lng=90.36&radius_km=5')->assertOk()
            ->assertJsonPath('data.0.id', $listing->id)->assertJsonPath('data.0.phone', '+880 1711-000000');
        $this->getJson('/api/turfs/map?lat=22.35&lng=91.83&radius_km=5')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/turfs/{$listing->id}")->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/turfs/'.$listing->id.'<', false);
    }

    public function test_bookable_complexes_come_first_and_can_be_filtered(): void
    {
        $this->listing(['name' => 'Listing A']);
        $this->listing(['name' => 'Listing B']);
        $owner = $this->role('turf');
        $owned = Turf::create(['name' => 'Bookable Arena', 'location' => 'Dhaka', 'email' => $owner->email, 'turf_manager_id' => $owner->id,
            'is_approved' => true, 'price_per_slot' => 500, 'commission_rate' => 10]);
        $owned->fields()->create(['name' => 'Main field', 'price_per_slot' => 500]);

        $names = collect($this->getJson('/api/turfs')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame('Bookable Arena', $names[0], 'Created last, but bookable complexes are listed first.');
        $this->assertCount(3, $names);
        $this->getJson('/api/turfs?bookable=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bookable Arena');
        $this->get('/turfs')->assertOk()->assertSeeInOrder(['Bookable Arena', 'Listing A'], false);
        // Near-me stays ordered by distance alone.
        $owned->update(['latitude' => 23.90, 'longitude' => 90.36]);
        $this->getJson('/api/turfs/map?lat=23.80&lng=90.36&radius_km=20')->assertOk()->assertJsonPath('data.0.name', 'Listing A');
    }

        public function test_listings_cannot_be_booked_or_featured(): void
    {
        $listing = $this->listing();
        $customer = $this->role('user');
        $customer->update(['phone' => '01700000000']);
        $this->actingAs($customer)->postJson('/api/bookings', ['turf_id' => $listing->id, 'field_id' => 999999,
            'start_time' => now()->addDay()->toIso8601String(), 'end_time' => now()->addDay()->addHour()->toIso8601String()])->assertUnprocessable();
        $this->assertFalse(\App\Services\FeaturedComplexes::eligible()->whereKey($listing->id)->exists());
    }

    public function test_admin_links_a_registered_owner_who_then_manages_the_complex(): void
    {
        $listing = $this->listing();
        $admin = $this->role('admin');
        $owner = $this->role('turf');
        $this->actingAs($admin)->postJson("/api/admin/turfs/{$listing->id}/owner", ['owner_email' => 'nobody@example.com'])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/turfs/{$listing->id}/owner", ['owner_email' => $owner->email])->assertOk()
            ->assertJsonPath('turf.listing_only', false);
        $listing->refresh();
        $this->assertSame($owner->id, $listing->turf_manager_id);
        $this->assertSame($owner->email, $listing->email);
        $this->assertSame(1, $listing->fields()->count());
        $this->assertSame(['Football'], $listing->fields()->first()->sports()->pluck('name')->all());
        $this->actingAs($admin)->postJson("/api/admin/turfs/{$listing->id}/owner", ['owner_email' => $owner->email])->assertConflict();
        $this->actingAs($owner)->getJson('/api/my-turf')->assertOk()->assertJsonPath('turf.id', $listing->id);
        $second = $this->listing(['name' => 'Second']);
        $this->actingAs($admin)->postJson("/api/admin/turfs/{$second->id}/owner", ['owner_email' => $owner->email])->assertConflict();
    }

    public function test_csv_import_creates_listings_once(): void
    {
        $csv = tempnam(base_path('storage/framework/testing'), 'csv');
        file_put_contents($csv, "city,name,area,address,phone,sports,latitude,longitude,precision\n"
            ."Dhaka,Arena One,Uttara,\"Sector 4, Uttara, Dhaka\",+880 1711-375161,Football|Cricket,23.86,90.40,area\n"
            ."Dhaka,No Phone Turf,Ashulia,\"Ashulia, Dhaka\",,Football,23.9,90.3,area\n");
        $relative = ltrim(str_replace(base_path(), '', $csv), '\\/');
        $this->artisan('listings:import', ['path' => $relative])->expectsOutputToContain('2 listings created')->assertSuccessful();
        $this->artisan('listings:import', ['path' => $relative])->expectsOutputToContain('0 listings created, 2 skipped')->assertSuccessful();
        unlink($csv);
        $arena = Turf::where('name', 'Arena One')->firstOrFail();
        $this->assertTrue($arena->listing_only);
        $this->assertSame('+880 1711-375161', $arena->phone);
        $this->assertEqualsCanonicalizing(['Football', 'Cricket'], $arena->sports()->pluck('name')->all());
        $this->assertNull(Turf::where('name', 'No Phone Turf')->value('phone'));
        $this->assertSame(0, AccountNotification::count());
    }
}
