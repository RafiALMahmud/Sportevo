<?php

namespace Tests\Feature;

use App\Models\{AccountNotification, Booking, IssueReport, Role, Turf, User};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AccountNotificationsTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RoleSeeder::class); Queue::fake(); }
    private function person($role) { return User::factory()->create(['role_id' => Role::where('name', $role)->value('id')]); }

    public function test_booking_transitions_notify_only_related_accounts_and_staff_without_contact_data(): void
    {
        $owner = $this->person('turf'); $customer = $this->person('user'); $other = $this->person('user');
        $admin = $this->person('admin'); $super = $this->person('superadmin');
        $turf = Turf::create(['name' => 'Test', 'location' => 'Bangladesh', 'email' => $owner->email, 'turf_manager_id' => $owner->id, 'is_approved' => true, 'price_per_slot' => 500]);
        $field = $turf->fields()->create(['name' => 'Main', 'price_per_slot' => 500]);
        AccountNotification::query()->delete();
        $booking = Booking::create(['turf_id' => $turf->id, 'field_id' => $field->id, 'user_id' => $customer->id,
            'status' => 'pending', 'start_time' => now()->addDay(), 'end_time' => now()->addDay()->addHour(), 'price' => 500]);
        $this->assertSame(4, AccountNotification::count());
        $booking->update(['status' => 'booked', 'advance_required' => true, 'advance_status' => 'awaiting_payment']);
        $this->assertSame(['Booking accepted', 'Advance payment required'], AccountNotification::where('user_id', $customer->id)->orderBy('id')->get()->pluck('payload.title')->take(-2)->values()->all());
        $booking->update(['advance_status' => 'confirmed']);
        $this->assertSame('Booking confirmed', AccountNotification::where('user_id', $customer->id)->latest('id')->first()->payload['title']);
        $before = AccountNotification::count(); $booking->update(['price' => 600]); $this->assertSame($before, AccountNotification::count());
        $booking->update(['status' => 'cancelled']);
        foreach ([$customer, $owner, $admin, $super] as $person) {
            $expected = in_array($person->id, [$customer->id, $owner->id]) ? 5 : 6;
            $response = $this->actingAs($person)->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', $expected)->assertJsonPath('items.0.payload.title', 'Booking cancelled');
            $this->assertStringNotContainsString($customer->email, $response->getContent());
            $id = $response->json('items.0.id');
            $this->postJson('/api/notifications/'.$id.'/read')->assertOk();
            $this->getJson('/api/notifications')->assertJsonPath('unread', $expected - 1);
            $this->postJson('/api/notifications/read')->assertOk();
            $this->getJson('/api/notifications')->assertJsonPath('unread', 0);
        }
        $this->actingAs($other)->getJson('/api/notifications')->assertOk()->assertJsonPath('items', []);
        $this->postJson('/api/notifications/'.$id.'/read')->assertNotFound();
        $raw = DB::table('account_notifications')->first()->payload;
        $this->assertStringNotContainsString('New booking request', $raw);
    }

    public function test_support_replies_are_private_and_notifications_rollback_with_the_action(): void
    {
        $customer = $this->person('user'); $other = $this->person('user'); $this->person('admin');
        $report = IssueReport::create(['user_id' => $customer->id, 'subject' => 'Private', 'message' => 'Help please', 'status' => 'open']);
        $report->update(['admin_reply' => 'We can help', 'status' => 'resolved']);
        $this->actingAs($customer)->getJson('/api/notifications')->assertOk()->assertJsonPath('items.0.payload.title', 'Support report updated')->assertJsonPath('items.0.payload.url', '/reports');
        $this->actingAs($other)->getJson('/api/notifications')->assertJsonPath('items', []);
        $before = AccountNotification::count();
        DB::beginTransaction();
        $report->update(['status' => 'in_progress']);
        DB::rollBack();
        $this->assertSame($before, AccountNotification::count());
    }

    public function test_guests_cannot_read_notifications(): void { $this->getJson('/api/notifications')->assertUnauthorized(); }

    private function advanceBooking(): array
    {
        $owner = $this->person('turf'); $customer = $this->person('user');
        $turf = Turf::create(['name' => 'Notification Arena', 'location' => 'Bangladesh', 'email' => $owner->email,
            'turf_manager_id' => $owner->id, 'is_approved' => true, 'price_per_slot' => 1000, 'commission_rate' => 10]);
        $field = $turf->fields()->create(['name' => 'Main field', 'price_per_slot' => 1000]);
        AccountNotification::query()->delete();
        $booking = Booking::create(['turf_id' => $turf->id, 'field_id' => $field->id, 'user_id' => $customer->id,
            'status' => 'pending', 'start_time' => now()->addDays(2), 'end_time' => now()->addDays(2)->addHour(),
            'price' => 1000, 'commission_rate' => 10, 'advance_required' => true, 'advance_status' => 'awaiting_acceptance',
            'advance_amount' => 500, 'advance_window_minutes' => 60, 'payment_provider' => 'bKash', 'payment_number' => '01712345678']);
        return [$booking, $owner, $customer];
    }

    private function titles(User $user): array
    {
        return AccountNotification::where('user_id', $user->id)->orderBy('id')->get()->pluck('payload.title')->all();
    }

    private function lastTitle(User $user): string { return collect($this->titles($user))->last(); }

    public function test_real_advance_workflow_uses_customer_and_owner_wording_and_verifies_receipt_before_confirmation(): void
    {
        [$booking, $owner, $customer] = $this->advanceBooking();
        $this->assertSame(['Booking request sent'], $this->titles($customer));
        $this->assertSame(['New booking request'], $this->titles($owner));
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/accept')->assertOk();
        $this->assertSame(['Booking request sent', 'Booking accepted', 'Advance payment required'], $this->titles($customer));
        $this->assertSame(['New booking request', 'Advance payment requested'], $this->titles($owner));
        $this->actingAs($customer)->postJson('/api/bookings/'.$booking->id.'/advance/reference', ['reference' => 'TEST-REFERENCE'])->assertOk();
        $this->assertSame('Advance payment sent', $this->lastTitle($customer));
        $this->assertSame('Payment reference received', $this->lastTitle($owner));
        $this->assertNotContains('Advance payment received', $this->titles($owner));
        $this->assertNotContains('Booking confirmed', $this->titles($customer));
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/advance/confirm')->assertOk();
        $this->assertSame(['New booking request', 'Advance payment requested', 'Payment reference received', 'Advance payment received', 'Booking confirmed'], $this->titles($owner));
        $this->assertSame(['Booking request sent', 'Booking accepted', 'Advance payment required', 'Advance payment sent', 'Booking confirmed'], $this->titles($customer));
        $before = AccountNotification::count();
        $this->postJson('/api/bookings/'.$booking->id.'/advance/confirm')->assertStatus(409);
        $this->assertSame($before, AccountNotification::count());
        foreach (AccountNotification::all() as $notification) {
            $this->assertStringNotContainsString('TEST-REFERENCE', json_encode($notification->payload));
            $this->assertStringNotContainsString('01712345678', json_encode($notification->payload));
        }
    }

    public function test_direct_receipt_waiver_rejected_reference_and_booking_rejection_have_correct_notifications(): void
    {
        [$booking, $owner, $customer] = $this->advanceBooking();
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/accept')->assertOk();
        $this->postJson('/api/bookings/'.$booking->id.'/advance/confirm')->assertOk();
        $this->assertContains('Advance payment received', $this->titles($owner));
        $this->assertNotContains('Advance payment sent', $this->titles($customer));

        [$booking, $owner, $customer] = $this->advanceBooking();
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/accept')->assertOk();
        $this->postJson('/api/bookings/'.$booking->id.'/advance/waive')->assertOk();
        $this->assertSame('Booking confirmed', $this->lastTitle($customer));
        $this->assertNotContains('Advance payment received', $this->titles($owner));

        [$booking, $owner, $customer] = $this->advanceBooking();
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/accept')->assertOk();
        $this->actingAs($customer)->postJson('/api/bookings/'.$booking->id.'/advance/reference', ['reference' => 'WRONG-REFERENCE'])->assertOk();
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/advance/reject', ['reason' => 'Not received'])->assertOk();
        $this->assertSame('Payment reference needs correction', $this->lastTitle($customer));
        $this->assertNotContains('Booking confirmed', $this->titles($customer));
        $this->assertNotContains('Advance payment received', $this->titles($owner));

        [$booking, $owner, $customer] = $this->advanceBooking();
        $this->actingAs($owner)->postJson('/api/bookings/'.$booking->id.'/reject')->assertOk();
        $this->assertSame('Booking rejected', $this->lastTitle($customer));
        $this->assertNotContains('Advance payment required', $this->titles($customer));
    }
}
