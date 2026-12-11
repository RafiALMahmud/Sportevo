<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Turf;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ComplexProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    private function owned(string $name, bool $approved = true): Turf
    {
        $owner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $turf = Turf::create(['name' => $name, 'location' => 'Dhaka', 'phone' => '01700000001', 'email' => $owner->email,
            'turf_manager_id' => $owner->id, 'is_approved' => $approved, 'price_per_slot' => 500, 'commission_rate' => 10]);
        $turf->fields()->create(['name' => 'Main field', 'price_per_slot' => 500]);

        return $turf;
    }

    public function test_every_new_complex_gets_a_unique_stable_profile_link(): void
    {
        $first = $this->owned('StarBreaker\'s Sports Arena');
        $second = $this->owned('StarBreaker\'s Sports Arena');
        $bangla = $this->owned('খেলার মাঠ');
        $this->assertSame('starbreakers-sports-arena', $first->fresh()->slug);
        $this->assertSame('starbreakers-sports-arena-'.$second->id, $second->fresh()->slug);
        $this->assertSame('khelar-math', $bangla->fresh()->slug, 'Bangla names transliterate to readable links.');
        $symbols = $this->owned('★★★');
        $this->assertSame('complex-'.$symbols->id, $symbols->fresh()->slug);
        $first->update(['name' => 'Renamed Arena']);
        $this->assertSame('starbreakers-sports-arena', $first->fresh()->slug, 'Renaming must not break shared links.');
        $this->assertStringEndsWith('/c/starbreakers-sports-arena', $first->fresh()->profile_url);
    }

    public function test_migration_backfills_profile_links_for_already_created_complexes(): void
    {
        $existing = $this->owned('Old Arena');
        $listing = Turf::create(['name' => 'Old Listing', 'location' => 'Chattogram', 'email' => null, 'turf_manager_id' => null,
            'is_approved' => true, 'price_per_slot' => 0, 'commission_rate' => 10]);
        DB::table('turfs')->update(['slug' => null]);

        $migration = require database_path('migrations/2026_12_06_000003_add_profile_slugs_to_turfs.php');
        $migration->down();
        $migration->up();

        $this->assertSame('old-arena', $existing->fresh()->slug);
        $this->assertSame('old-listing', $listing->fresh()->slug);
        $this->assertSame(0, DB::table('turfs')->whereNull('slug')->count());
    }

    public function test_profile_page_and_api_for_owned_and_listing_complexes(): void
    {
        $owned = $this->owned('Kick Arena')->fresh();
        $listing = Turf::create(['name' => 'Corner Turf', 'location' => 'Halishahar, Chattogram', 'phone' => '+880 1711-000000',
            'email' => null, 'turf_manager_id' => null, 'is_approved' => true, 'price_per_slot' => 0, 'commission_rate' => 10])->fresh();

        $this->getJson('/api/complexes/kick-arena')->assertOk()->assertJsonPath('profile.book_path', '/turfs/'.$owned->id)
            ->assertJsonPath('profile.listing_only', false)->assertJsonMissingPath('profile.turf_manager_id')->assertJsonMissingPath('profile.email');
        $this->getJson('/api/complexes/corner-turf')->assertOk()->assertJsonPath('profile.book_path', null)
            ->assertJsonPath('profile.phone', '+880 1711-000000');

        $this->get('/c/kick-arena')->assertOk()->assertSee('<title data-rh="true">Kick Arena | SportEvo</title>', false)
            ->assertSee('property="og:url" content="'.$owned->profile_url.'"', false)->assertSee('index, follow', false);
        $this->get('/c/corner-turf')->assertOk()->assertSee('Corner Turf | SportEvo', false);
        $this->get('/sitemap.xml')->assertSee('/c/kick-arena', false)->assertSee('/c/corner-turf', false);

        $this->actingAs($owned->manager)->getJson('/api/dashboard/turf')->assertOk()
            ->assertJsonPath('turf.profile_url', $owned->profile_url)->assertJsonPath('turf.is_approved', true);
        $this->actingAs($owned->manager)->getJson('/api/my-turf')->assertOk()->assertJsonPath('turf.profile_url', $owned->profile_url);
        $pending = $this->owned('Pending Arena', false)->fresh();
        $this->getJson('/api/complexes/'.$pending->slug)->assertNotFound();
        $this->get('/c/'.$pending->slug)->assertNotFound();
        $this->getJson('/api/complexes/no-such-place')->assertNotFound();
    }
}
