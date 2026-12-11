<?php

namespace Tests\Feature;

use App\Models\AccountNotification;
use App\Models\Booking;
use App\Models\Role;
use App\Models\Turf;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OwnerUxFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    public function test_new_booking_request_notification_links_to_the_exact_slot(): void
    {
        $owner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $turf = Turf::create(['name' => 'Arena', 'location' => 'Dhaka', 'email' => $owner->email, 'turf_manager_id' => $owner->id,
            'is_approved' => true, 'price_per_slot' => 400, 'commission_rate' => 10]);
        $field = $turf->fields()->create(['name' => 'Pitch', 'price_per_slot' => 400]);
        $slot = Booking::create(['turf_id' => $turf->id, 'field_id' => $field->id, 'status' => 'available',
            'start_time' => now()->addDays(2)->setTime(18, 0), 'end_time' => now()->addDays(2)->setTime(19, 0)]);
        $customer = User::factory()->create(['phone' => '01700000000', 'role_id' => Role::where('name', 'user')->value('id')]);

        $this->actingAs($customer)->postJson('/api/bookings', ['turf_id' => $turf->id, 'field_id' => $field->id,
            'start_time' => $slot->start_time->toIso8601String(), 'end_time' => $slot->end_time->toIso8601String()])->assertCreated();

        $notice = AccountNotification::where('user_id', $owner->id)->get()->first(fn ($n) => $n->payload['title'] === 'New booking request');
        $this->assertNotNull($notice);
        $this->assertSame('/dashboard/turf/schedule?field_id='.$field->id.'&date='.$slot->start_time->format('Y-m-d').'&booking='.$slot->id, $notice->payload['url']);
    }

    public function test_first_sign_in_is_flagged_once_and_later_sign_ins_are_not(): void
    {
        // A browser (stateful) session, as the SPA uses: the flag lives in the session.
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'password' => Hash::make('Password123'), 'last_login_at' => null]);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])->assertOk()->assertJsonPath('first_login', true);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('first_login', true, 'A refresh in the same session keeps the greeting.');
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])->assertOk()->assertJsonPath('first_login', false);
    }

    public function test_email_verification_counts_as_the_first_sign_in(): void
    {
        // A browser (stateful) session, as the SPA uses: the flag lives in the session.
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'email_verified_at' => null, 'last_login_at' => null,
            'verification_code' => Hash::make('123456'), 'verification_code_expires_at' => now()->addMinutes(10)]);
        $this->postJson('/api/verify-email', ['email' => $user->email, 'code' => '123456'])->assertOk()->assertJsonPath('first_login', true);
    }
}
