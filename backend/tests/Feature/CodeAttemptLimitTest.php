<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CodeAttemptLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    private function wrongCode(string $right): string
    {
        return $right === '111111' ? '222222' : '111111';
    }

    public function test_reset_code_is_cancelled_after_five_wrong_guesses_from_any_ip(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'password_reset_code' => Hash::make('654321'),
            'password_reset_code_expires_at' => now()->addMinutes(10)]);
        $payload = fn ($code) => ['email' => $user->email, 'code' => $code, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];

        // Each guess comes from a different IP, so the per-IP throttle never helps the attacker.
        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->postJson('/api/reset-password', $payload('111111'))
                ->assertUnprocessable()->assertJsonPath('message', 'Invalid or expired reset code.');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->postJson('/api/reset-password', $payload('111111'))
            ->assertUnprocessable()->assertJsonPath('message', 'Too many wrong codes. Request a new reset code.');
        $this->assertNull($user->fresh()->password_reset_code, 'The fifth wrong guess cancels the code.');

        // Even the correct code no longer works.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.6'])->postJson('/api/reset-password', $payload('654321'))->assertUnprocessable();
        $this->assertFalse(Hash::check('NewPassword123', $user->fresh()->password));
    }

    public function test_correct_reset_code_within_the_limit_works_and_clears_the_count(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'password_reset_code' => Hash::make('654321'),
            'password_reset_code_expires_at' => now()->addMinutes(10)]);
        $payload = fn ($code) => ['email' => $user->email, 'code' => $code, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];
        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.$i"])->postJson('/api/reset-password', $payload('111111'))->assertUnprocessable();
        }
        $this->assertSame(4, $user->fresh()->password_reset_code_attempts);
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.9'])->postJson('/api/reset-password', $payload('654321'))->assertOk();
        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
        $this->assertSame(0, $user->fresh()->password_reset_code_attempts);
    }

    public function test_verification_code_is_cancelled_after_five_wrong_guesses(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'email_verified_at' => null,
            'verification_code' => Hash::make('123123'), 'verification_code_expires_at' => now()->addMinutes(15)]);
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.2.0.$i"])->postJson('/api/verify-email', ['email' => $user->email, 'code' => '999999'])->assertUnprocessable();
        }
        $this->assertNull($user->fresh()->verification_code);
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.9'])->postJson('/api/verify-email', ['email' => $user->email, 'code' => '123123'])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_new_code_resets_the_count_but_only_five_codes_per_hour_are_sent(): void
    {
        $user = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'password_reset_code_attempts' => 5]);
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.3.0.$i"])->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
            $this->assertSame(0, $user->fresh()->password_reset_code_attempts);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.3.0.9'])->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertStatus(429)->assertJsonPath('message', fn ($message) => str_starts_with($message, 'Too many codes requested.'));

        $unverified = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id'), 'email_verified_at' => null]);
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.4.0.$i"])->postJson('/api/resend-code', ['email' => $unverified->email])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.4.0.9'])->postJson('/api/resend-code', ['email' => $unverified->email])->assertStatus(429);

        $this->travel(61)->minutes();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
    }
}
