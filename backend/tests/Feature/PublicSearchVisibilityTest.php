<?php

namespace Tests\Feature;

use App\Models\{Role, Turf, User};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSearchVisibilityTest extends TestCase
{
    use RefreshDatabase;
    public function test_google_verification_file_is_public_and_exact(): void
    {
        $response = $this->get('/googlea4f684d707a64533.html')->assertOk();
        $this->assertSame('google-site-verification: googlea4f684d707a64533.html', trim(file_get_contents($response->baseResponse->getFile()->getPathname())));
        $this->assertFalse($response->baseResponse->isRedirect());
    }
    public function test_directory_bootstrap_contains_only_public_data_and_respects_query_state(): void
    {
        $turf = $this->complex();
        $turf->update(['payment_number' => '01999999999', 'phone' => '01888888888']);
        $response = $this->get('/turfs')->assertOk()->assertSee('id="public-directory-data"', false)->assertSee('Public Test Arena');
        $response->assertDontSee($turf->email)->assertDontSee('01999999999')->assertDontSee('01888888888');
        preg_match('#<script id="public-directory-data"[^>]*>(.*?)</script>#s', $response->getContent(), $matches);
        $data = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($turf->id, $data['data'][0]['id']);
        $this->assertArrayNotHasKey('turf_manager_id', $data['data'][0]);
        $this->get('/turfs?search=another')->assertDontSee('id="public-directory-data"', false);
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /api/')->assertSee('Allow: /api/turfs?')
            ->assertSee('Allow: /api/sports$')->assertSee('Allow: /api/turfs/'.$turf->id.'$')->assertDontSee('Allow: /api/my-turf');
        $turf->update(['is_approved' => false]);
        $this->get('/robots.txt')->assertDontSee('Allow: /api/turfs/'.$turf->id.'$');
        $this->get('/turfs')->assertDontSee('Public Test Arena');
    }
    private function complex(bool $approved = true): Turf
    {
        $this->seed(RoleSeeder::class);
        $owner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $turf = Turf::create(['name' => 'Public Test Arena', 'location' => 'Bangladesh', 'email' => $owner->email,
            'turf_manager_id' => $owner->id, 'is_approved' => $approved, 'price_per_slot' => 500]);
        $turf->fields()->create(['name' => 'Main field', 'price_per_slot' => 500]);
        return $turf;
    }
    public function test_public_listing_content_and_metadata_exist_without_javascript_and_do_not_expose_contacts(): void
    {
        $turf = $this->complex();
        $response = $this->get('/turfs/'.$turf->id)->assertOk()->assertSee('Public Test Arena')->assertSee('Main field')->assertSee('name="description"', false)->assertSee('index, follow');
        $response->assertDontSee($turf->email);
        $this->get('/')->assertOk()->assertSee('/turfs/'.$turf->id, false);
        $this->get('/turfs/'.$turf->id.'/fields/'.$turf->fields->first()->id)->assertOk()->assertSee('Main field at Public Test Arena');
        $this->get('/login')->assertOk()->assertSee('noindex, follow')->assertDontSee('Public Test Arena');
    }
    public function test_unapproved_archived_and_mismatched_fields_are_not_indexable(): void
    {
        $turf = $this->complex(false);
        $this->get('/turfs/'.$turf->id)->assertNotFound()->assertDontSee('Public Test Arena')->assertSee('noindex, follow');
        $turf->update(['is_approved' => true]);
        $this->get('/turfs/'.$turf->id.'/fields/99999')->assertNotFound();
        $turf->fields()->first()->delete();
        $this->get('/turfs/'.$turf->id)->assertNotFound();
    }
    public function test_sitemap_tracks_public_fields_and_real_changes_without_auth_pages_or_fabricated_lastmod(): void
    {
        $turf = $this->complex();
        $field = $turf->fields->first();
        $before = $this->get('/sitemap.xml')->assertOk()->assertDontSee('/login')->assertDontSee('/register')->assertSee('/turfs/'.$turf->id.'/fields/'.$field->id)->getContent();
        $this->travel(2)->hours();
        $this->assertSame($before, $this->get('/sitemap.xml')->getContent());
        $turf->update(['is_approved' => false]);
        $this->get('/sitemap.xml')->assertDontSee('/turfs/'.$turf->id.'</loc>', false);
    }
    public function test_listing_text_is_escaped_and_canonical_uses_configured_origin(): void
    {
        $turf = $this->complex();
        $turf->update(['name' => '<script>alert(1)</script>']);
        config(['app.url' => 'https://sportevo.games']);
        $this->get('/turfs/'.$turf->id.'?utm_source=test')->assertOk()->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('href="https://sportevo.games/turfs/'.$turf->id.'"', false);
    }
}
