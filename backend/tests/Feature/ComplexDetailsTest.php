<?php

namespace Tests\Feature;

use App\Jobs\TranslateComplexDescription;
use App\Models\{Role, Sport, Turf, User};
use Database\Seeders\{RoleSeeder, SportSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Queue};
use Tests\TestCase;

class ComplexDetailsTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed([RoleSeeder::class, SportSeeder::class]); Queue::fake(); Http::preventStrayRequests(); config(['services.translation.provider' => 'google']); }
    private function owner(): User { return User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]); }
    public function test_single_description_detects_language_preserves_ready_translation_and_clears_stale_versions(): void
    {
        config(['services.translation.provider' => 'mymemory', 'services.translation.key' => null]);
        $owner = $this->owner(); $t = $this->venue($owner);
        $source = 'আমাদের complex-এ স্বাগতম';
        $this->actingAs($owner)->putJson('/api/my-turf', ['description' => $source])->assertOk();
        $this->assertSame($source, $t->fresh()->description_bn);
        $this->assertNull($t->fresh()->description_en);
        Queue::assertPushed(TranslateComplexDescription::class);
        $t->updateQuietly(['description_en' => 'Welcome to our complex', 'description_translation_status' => 'translated']);
        Queue::fake();
        $this->putJson('/api/my-turf', ['description' => $source, 'facilities' => ['Gallery']])->assertOk();
        $this->assertSame('Welcome to our complex', $t->fresh()->description_en);
        Queue::assertNotPushed(TranslateComplexDescription::class);
        $this->putJson('/api/my-turf', ['description' => 'English description'])->assertOk();
        $this->assertNull($t->fresh()->description_bn);
        $this->assertSame('English description', $t->fresh()->description_en);
        $this->assertFalse($t->fresh()->description_auto_translate);
        $this->assertNull($t->fresh()->description_translation_status);
        (new TranslateComplexDescription($t->id, $source))->handle();
        $this->assertSame('English description', $t->fresh()->description_en);
        Http::assertNothingSent();
        $this->putJson('/api/my-turf', ['description' => ''])->assertOk();
        $this->assertNull($t->fresh()->description_en);
        $this->assertNull($t->fresh()->description_bn);
        $this->putJson('/api/my-turf', ['description' => str_repeat('a', 5001)])->assertUnprocessable();
    }
    private function venue(User $owner): Turf
    {
        $t = Turf::create(['name' => 'Details Arena', 'email' => $owner->email, 'location' => 'Bangladesh', 'is_approved' => true, 'turf_manager_id' => $owner->id, 'price_per_slot' => 1000]);
        $t->fields()->create(['name' => 'Main field', 'price_per_slot' => 1000]); return $t;
    }
    public function test_owner_saves_separate_descriptions_and_default_or_custom_facilities_without_translation_credentials(): void
    {
        config(['services.translation.key' => null]); $owner = $this->owner(); $t = $this->venue($owner);
        $bn = 'আমাদের কমপ্লেক্সে স্বাগতম।';
        $this->actingAs($owner)->putJson('/api/my-turf', ['description_bn' => $bn, 'facilities' => ['Parking', 'Changing Room', 'Gallery', 'বিশ্রামের কক্ষ']])->assertOk();
        $this->assertSame('not_configured', $t->fresh()->description_translation_status);
        $this->assertSame($bn, $t->fresh()->description_bn);
        $this->getJson('/api/turfs/'.$t->id)->assertOk()->assertJsonPath('turf.facilities.3', 'বিশ্রামের কক্ষ');
        Queue::assertNotPushed(TranslateComplexDescription::class); Http::assertNothingSent();
        $this->putJson('/api/my-turf', ['description_auto_translate' => false, 'description_en' => 'Welcome to our complex.'])->assertOk();
        $this->assertSame('Welcome to our complex.', $t->fresh()->description_en);
        $this->putJson('/api/my-turf', ['facilities' => []])->assertOk();
        $this->assertSame([], $t->fresh()->facilities);
        $this->assertSame('Welcome to our complex.', $t->fresh()->description_en);
        $this->putJson('/api/my-turf', ['description_bn' => str_repeat('a', 5001)])->assertUnprocessable();
        $this->putJson('/api/my-turf', ['facilities' => ['Parking', 'parking']])->assertUnprocessable();
        $this->putJson('/api/my-turf', ['facilities' => [['invalid']]])->assertUnprocessable();
    }
    public function test_registration_queues_translation_and_updates_are_scoped_to_owner(): void
    {
        config(['services.translation.key' => 'test-key']); $owner = $this->owner();
        $this->actingAs($owner)->postJson('/api/turfs', ['name' => 'New Arena', 'email' => $owner->email, 'phone' => '01712345678', 'location' => 'Bangladesh',
            'price_per_slot' => 1000, 'sports' => [Sport::first()->id], 'payment_provider' => 'bKash', 'payment_number' => '01712345678',
            'description_bn' => 'খেলার মাঠ', 'facilities' => ['Washroom']])->assertCreated();
        $t = Turf::where('turf_manager_id', $owner->id)->first();
        Queue::assertPushed(TranslateComplexDescription::class, fn ($job) => $job->turfId === $t->id && $job->source === 'খেলার মাঠ');
        $this->assertSame('queued', $t->description_translation_status);
        $other = $this->owner(); $otherTurf = $this->venue($other);
        $this->actingAs($other)->putJson('/api/my-turf', ['turf_id' => $t->id, 'description_en' => 'Other owner', 'description_auto_translate' => false])->assertOk();
        $this->assertNull($t->fresh()->description_en);
        $this->assertSame('Other owner', $otherTurf->fresh()->description_en);
    }
    public function test_translation_sends_only_description_and_stale_jobs_cannot_replace_new_text(): void
    {
        config(['services.translation.key' => 'test-private-key']); $t = $this->venue($this->owner());
        $t->update(['description_bn' => 'খেলার মাঠ', 'description_translation_status' => 'queued']);
        Http::fake(['translation.googleapis.com/*' => Http::response(['data' => ['translations' => [['translatedText' => 'Sports ground']]]])]);
        (new TranslateComplexDescription($t->id, 'খেলার মাঠ'))->handle();
        $this->assertSame('Sports ground', $t->fresh()->description_en);
        Http::assertSent(fn ($r) => $r->hasHeader('X-Goog-Api-Key', 'test-private-key') && $r['q'] === 'খেলার মাঠ' && $r['source'] === 'bn' && $r['target'] === 'en' && !isset($r['email']));
        $t->update(['description_bn' => 'নতুন বিবরণ', 'description_en' => 'New text']);
        (new TranslateComplexDescription($t->id, 'খেলার মাঠ'))->handle();
        $this->assertSame('New text', $t->fresh()->description_en);
        $t->update(['description_auto_translate' => false]);
        (new TranslateComplexDescription($t->id, 'নতুন বিবরণ'))->handle();
        $this->assertSame('New text', $t->fresh()->description_en);
    }
    public function test_failed_translation_preserves_bangla_and_returns_no_provider_error_details(): void
    {
        config(['services.translation.key' => 'test-private-key']); $t = $this->venue($this->owner());
        $t->update(['description_bn' => 'বাংলা বিবরণ', 'description_translation_status' => 'queued']);
        Http::fake(['translation.googleapis.com/*' => Http::response(['error' => 'private-provider-error'], 500)]);
        $job = new TranslateComplexDescription($t->id, 'বাংলা বিবরণ');
        try { $job->handle(); $this->fail('Expected safe translation error'); }
        catch (\RuntimeException $e) { $this->assertSame('Complex description translation is temporarily unavailable.', $e->getMessage()); }
        $job->failed(null);
        $this->assertSame('failed', $t->fresh()->description_translation_status);
        $this->assertSame('বাংলা বিবরণ', $t->fresh()->description_bn);
        $this->assertNull($t->fresh()->description_en);
    }
    public function test_free_translation_needs_no_key_and_splits_long_unicode_text_into_short_jobs(): void
    {
        config(['services.translation.provider' => 'mymemory', 'services.translation.key' => null]);
        $owner = $this->owner(); $t = $this->venue($owner);
        $source = str_repeat('বাংলা বিবরণ ', 40);
        $this->actingAs($owner)->putJson('/api/my-turf', ['description_bn' => $source])->assertOk();
        $this->assertSame('queued', $t->fresh()->description_translation_status);
        Http::fake(['api.mymemory.translated.net/*' => Http::response(['responseStatus' => 200, 'quotaFinished' => false, 'responseData' => ['translatedText' => 'Translated description.']])]);
        $job = new TranslateComplexDescription($t->id, trim($source));
        $jobs = 0;
        while ($job) {
            Queue::fake(); $job->handle(); $jobs++;
            $job = Queue::pushed(TranslateComplexDescription::class)->first();
            $this->assertLessThan(20, $jobs);
        }
        $this->assertGreaterThan(1, $jobs);
        $this->assertSame('translated', $t->fresh()->description_translation_status);
        $this->assertStringContainsString('Translated description.', $t->fresh()->description_en);
        Http::assertSent(fn ($r) => strlen($r['q']) <= 500 && mb_check_encoding($r['q'], 'UTF-8') && $r['langpair'] === 'bn|en' && !isset($r['key']) && !isset($r['de']));
    }
}
