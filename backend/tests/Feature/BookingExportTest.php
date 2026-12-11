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
use ZipArchive;

class BookingExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Turf $turf;

    private int $fieldId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
        $this->owner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $this->turf = Turf::create(['name' => 'Export arena', 'location' => 'Dhaka', 'email' => $this->owner->email,
            'turf_manager_id' => $this->owner->id, 'is_approved' => true, 'price_per_slot' => 800, 'commission_rate' => 10]);
        $this->fieldId = $this->turf->fields()->create(['name' => 'Pitch A', 'price_per_slot' => 800])->id;
    }

    private function booking(array $attributes): Booking
    {
        return Booking::create($attributes + ['turf_id' => $this->turf->id, 'field_id' => $this->fieldId,
            'start_time' => now()->addDay(), 'end_time' => now()->addDay()->addHour(), 'price' => 800, 'commission_rate' => 10]);
    }

    private function sheet($response): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $response->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Export must be a valid xlsx zip.');
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }

    public function test_owner_downloads_last_seven_days_with_privacy_rules(): void
    {
        $accepted = User::factory()->create(['name' => 'Accepted Rahim', 'phone' => '01711111111', 'role_id' => Role::where('name', 'user')->value('id')]);
        $pending = User::factory()->create(['name' => 'Pending Karim', 'phone' => '01722222222', 'role_id' => Role::where('name', 'user')->value('id')]);
        $this->booking(['user_id' => $accepted->id, 'status' => 'booked', 'requested_at' => now()->subDays(2), 'decided_at' => now()->subDay(),
            'commission_amount' => 80, 'payment_reference' => 'TRX-<&>-1']);
        $this->booking(['user_id' => $pending->id, 'status' => 'pending', 'requested_at' => now()->subHour()]);
        $this->booking(['user_id' => $accepted->id, 'status' => 'booked', 'requested_at' => now()->subDays(9), 'commission_amount' => 80, 'payment_reference' => 'OLD-REF']);
        $this->booking(['status' => 'unavailable', 'unavailable_type' => 'offline_booking', 'unavailable_reason' => 'Phone booking', 'unavailable_at' => now()]);
        $this->booking(['status' => 'available']);

        $response = $this->actingAs($this->owner)->get('/api/my-turf/bookings-export')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xml = $this->sheet($response);

        $this->assertStringContainsString('Accepted Rahim', $xml);
        $this->assertStringContainsString('TRX-&lt;&amp;&gt;-1', $xml);
        $this->assertStringContainsString('Hidden until accepted', $xml);
        $this->assertStringNotContainsString('Pending Karim', $xml);
        $this->assertStringNotContainsString('01722222222', $xml);
        $this->assertStringNotContainsString('OLD-REF', $xml);
        $this->assertStringContainsString('Phone booking', $xml);
        $this->assertSame(4 + 1 + 9, substr_count($xml, '<row '), 'Header, three bookings from the last 7 days, the Summary heading and nine totals.');
    }

    public function test_summary_totals_show_confirmed_value_advance_received_and_balance(): void
    {
        $customer = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id')]);
        $recent = ['user_id' => $customer->id, 'requested_at' => now()->subDay()];
        // Confirmed: no advance needed (800) and advance paid 500 of 1200.
        $this->booking($recent + ['status' => 'completed', 'price' => 800, 'commission_amount' => 80]);
        $this->booking($recent + ['status' => 'booked', 'price' => 1200, 'advance_required' => true, 'advance_status' => 'confirmed', 'advance_amount' => 500, 'commission_amount' => 120]);
        // Waiting for its advance: not confirmed yet.
        $this->booking($recent + ['status' => 'booked', 'price' => 1000, 'advance_required' => true, 'advance_status' => 'awaiting_payment', 'advance_amount' => 500]);
        // Cancelled after the owner received a 300 advance: money was received, booking is not confirmed.
        $this->booking($recent + ['status' => 'cancelled', 'price' => 900, 'advance_required' => true, 'advance_status' => 'confirmed', 'advance_amount' => 300, 'commission_amount' => 90]);
        // Pending and rejected requests never count.
        $this->booking($recent + ['status' => 'pending', 'price' => 700]);
        $this->booking($recent + ['status' => 'rejected', 'price' => 600]);
        // Offline booking for 650.
        $this->booking(['status' => 'unavailable', 'unavailable_type' => 'offline_booking', 'price' => 650, 'unavailable_at' => now()]);

        $xml = $this->sheet($this->actingAs($this->owner)->get('/api/my-turf/bookings-export')->assertOk());
        $value = function (string $label) use ($xml) {
            $this->assertMatchesRegularExpression('#<t xml:space="preserve">'.preg_quote($label, '#').'</t></is></c>(?:<c r="[B-D]\d+" s="2"/>)*<c r="E\d+" s="[23]"><v>([\d.]+)</v>#', $xml, $label);
            preg_match('#<t xml:space="preserve">'.preg_quote($label, '#').'</t></is></c>(?:<c r="[B-D]\d+" s="2"/>)*<c r="E\d+" s="[23]"><v>([\d.]+)</v>#', $xml, $m);

            return (float) $m[1];
        };
        $this->assertSame(2.0, $value('Confirmed online bookings'));
        $this->assertSame(2000.0, $value('Confirmed online bookings value (BDT)'));
        $this->assertSame(1.0, $value('Offline bookings'));
        $this->assertSame(650.0, $value('Offline bookings value (BDT)'));
        $this->assertSame(2650.0, $value('Total confirmed bookings value (BDT)'));
        $this->assertSame(800.0, $value('Advance payments received (BDT)'));
        $this->assertSame(1500.0, $value('Balance to collect at the venue (BDT)'));
        $this->assertSame(1.0, $value('Awaiting advance payment: bookings'));
        $this->assertSame(1000.0, $value('Awaiting advance payment: value (BDT)'));
        $this->assertStringContainsString('<autoFilter ref="A1:U8"/>', $xml, 'Filter covers only the booking table, not the summary.');
    }

    public function test_rows_carry_day_and_date_oldest_first(): void
    {
        $this->travelTo(now()->timezone(config('app.timezone'))->setTime(15, 0));
        $customer = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id')]);
        $made = fn ($when, $price) => $this->booking(['user_id' => $customer->id, 'status' => 'booked', 'commission_amount' => 10,
            'requested_at' => $when, 'price' => $price]);
        $made(now(), 111);                                   // today -> Day 7
        $made(now()->subDays(6)->setTime(0, 5), 222);        // six days ago, just after midnight -> Day 1
        $made(now()->subDays(3), 333);                       // -> Day 4
        $made(now()->subDays(7)->setTime(23, 55), 444);      // seven days ago -> outside the 7-day window

        $xml = $this->sheet($this->actingAs($this->owner)->get('/api/my-turf/bookings-export')->assertOk());
        $this->assertStringContainsString('<t xml:space="preserve">Day</t>', $xml);
        $this->assertStringContainsString('<t xml:space="preserve">Date</t>', $xml);
        $this->assertStringNotContainsString('<v>444</v>', $xml);
        $rows = [];
        preg_match_all('#<row r="(\d+)">(.*?)</row>#', $xml, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $number, $cells]) {
            if (preg_match('#<c r="A\d+" t="inlineStr"><is><t xml:space="preserve">(Day \d)</t></is></c><c r="B\d+" t="inlineStr"><is><t xml:space="preserve">([\d/]+)</t>#', $cells, $m)) {
                $rows[] = [$m[1], $m[2]];
            }
        }
        $date = fn ($daysAgo) => now()->subDays($daysAgo)->format('d/m/Y');
        $this->assertSame([['Day 1', $date(6)], ['Day 4', $date(3)], ['Day 7', $date(0)]], $rows, 'Oldest first, dates as day/month/year.');
    }

    public function test_only_complex_owners_can_export_their_own_bookings(): void
    {
        $customer = User::factory()->create(['role_id' => Role::where('name', 'user')->value('id')]);
        $this->actingAs($customer)->getJson('/api/my-turf/bookings-export')->assertForbidden();
        $otherOwner = User::factory()->create(['role_id' => Role::where('name', 'turf')->value('id')]);
        $this->actingAs($otherOwner)->getJson('/api/my-turf/bookings-export')->assertNotFound();
    }

    public function test_admins_and_superadmins_export_any_complex_including_pending_customers(): void
    {
        $pending = User::factory()->create(['name' => 'Pending Karim', 'role_id' => Role::where('name', 'user')->value('id')]);
        $this->booking(['user_id' => $pending->id, 'status' => 'pending', 'requested_at' => now()->subHour()]);
        foreach (['admin', 'superadmin'] as $role) {
            $admin = User::factory()->create(['role_id' => Role::where('name', $role)->value('id')]);
            $response = $this->actingAs($admin)->get("/api/admin/turfs/{$this->turf->id}/bookings-export")->assertOk();
            $this->assertStringContainsString('Pending Karim', $this->sheet($response));
        }
        $this->actingAs($this->owner)->getJson("/api/admin/turfs/{$this->turf->id}/bookings-export")->assertForbidden();
        $this->turf->delete();
        $this->actingAs($admin)->get("/api/admin/turfs/{$this->turf->id}/bookings-export")->assertOk();
    }

    public function test_customer_request_records_when_it_was_sent(): void
    {
        $this->travelTo(now()->startOfMinute());
        $customer = User::factory()->create(['phone' => '01733333333', 'role_id' => Role::where('name', 'user')->value('id')]);
        $slot = $this->booking(['status' => 'available', 'start_time' => now()->addDays(2), 'end_time' => now()->addDays(2)->addHour()]);
        $this->actingAs($customer)->postJson('/api/bookings', ['turf_id' => $this->turf->id, 'field_id' => $this->fieldId,
            'start_time' => $slot->start_time->toIso8601String(), 'end_time' => $slot->end_time->toIso8601String()])->assertCreated();
        $this->assertTrue($slot->fresh()->requested_at->equalTo(now()));
    }
}
