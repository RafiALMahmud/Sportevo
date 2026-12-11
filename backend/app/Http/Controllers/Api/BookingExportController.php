<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Turf;
use App\Services\ActivityLog;
use App\Services\XlsxWriter;
use Illuminate\Http\Request;

/**
 * Owner order log: every booking the complex received in the last 7 days, as an Excel file.
 * Files are generated on demand and never stored; the booking records themselves are kept.
 */
class BookingExportController extends Controller
{
    public const DAYS = 7;

    private const HEADERS = ['Day', 'Date', 'Booking #', 'Status', 'Source', 'Field', 'Play date', 'Start', 'End',
        'Customer name', 'Customer phone', 'Requested at', 'Accepted at', 'Price (BDT)',
        'Advance (BDT)', 'Advance status', 'Advance received (BDT)', 'Payment reference', 'Payment submitted at', 'Payment confirmed at', 'Offline note'];

    private const WIDTHS = [8, 12, 10, 14, 9, 16, 12, 8, 8, 22, 16, 18, 18, 11, 12, 16, 14, 20, 20, 20, 28];

    // Summary labels start in column A and spill across the empty cells up to their value in column E.
    private const SUMMARY_VALUE_COLUMN = 4;

    public function owner(Request $request)
    {
        return $this->export(Turf::withTrashed()->where('turf_manager_id', $request->user()->id)->firstOrFail(), false);
    }

    public function admin(Turf $turf)
    {
        // Admins already see customer details on the platform dashboard.
        return $this->export($turf, true);
    }

    private static function advanceReceived(Booking $b): float
    {
        return $b->advance_status === 'confirmed' ? (float) $b->advance_amount : 0.0;
    }

    /**
     * Totals under the table. "Confirmed" = accepted/completed online bookings whose advance is paid,
     * waived or not required; bookings still waiting for their advance are totalled separately.
     */
    private static function summary($bookings): array
    {
        $online = $bookings->reject->isOfflineBooking();
        $confirmed = $online->filter(fn (Booking $b) => in_array($b->status, ['booked', 'completed'], true)
            && (! $b->advance_required || $b->advance_status === 'confirmed'));
        $awaiting = $online->filter(fn (Booking $b) => $b->status === 'booked' && in_array($b->advance_status, ['awaiting_payment', 'submitted'], true));
        $offline = $bookings->filter->isOfflineBooking();
        $sum = fn ($rows) => round((float) $rows->sum(fn (Booking $b) => (float) $b->price), 2);
        $confirmedValue = $sum($confirmed);
        $offlineValue = $sum($offline);

        return [
            ['Confirmed online bookings', $confirmed->count()],
            ['Confirmed online bookings value (BDT)', $confirmedValue],
            ['Offline bookings', $offline->count()],
            ['Offline bookings value (BDT)', $offlineValue],
            ['Total confirmed bookings value (BDT)', round($confirmedValue + $offlineValue, 2)],
            ['Advance payments received (BDT)', round((float) $online->sum(fn (Booking $b) => self::advanceReceived($b)), 2)],
            ['Balance to collect at the venue (BDT)', round($confirmedValue - (float) $confirmed->sum(fn (Booking $b) => self::advanceReceived($b)), 2)],
            ['Awaiting advance payment: bookings', $awaiting->count()],
            ['Awaiting advance payment: value (BDT)', $sum($awaiting)],
        ];
    }

    private function export(Turf $turf, bool $revealCustomers)
    {
        // The last 7 calendar days including today: Day 1 is six days ago, Day 7 is today.
        $firstDay = now()->timezone(config('app.timezone'))->startOfDay()->subDays(self::DAYS - 1);
        $since = $firstDay->copy();

        $bookings = Booking::with('user:id,name,phone', 'field:id,name', 'cancellationRequest')->where('turf_id', $turf->id)
            ->where(fn ($q) => $q->where(fn ($online) => $online->whereNotNull('user_id')->whereNotIn('status', ['available', 'unavailable']))
                ->orWhere(fn ($offline) => $offline->where('status', 'unavailable')->where('unavailable_type', 'offline_booking')))
            // Received in the window; older rows without requested_at fall back to their last change.
            ->where(fn ($q) => $q->where('requested_at', '>=', $since)
                ->orWhere(fn ($legacy) => $legacy->whereNull('requested_at')->where('updated_at', '>=', $since)))
            ->orderByRaw('COALESCE(requested_at, unavailable_at, updated_at) ASC')->orderBy('id')->get();

        $tz = config('app.timezone');
        $time = fn ($value) => $value?->timezone($tz)->format('d/m/Y H:i');
        $rows = $bookings->map(function (Booking $b) use ($time, $revealCustomers, $firstDay, $tz) {
            $offline = $b->isOfflineBooking();
            // The day the booking came in: request time, offline-entry time, or (older rows) last change.
            $received = ($b->requested_at ?? ($offline ? $b->unavailable_at : null) ?? $b->updated_at)->copy()->timezone($tz);
            $day = (int) $firstDay->diffInDays($received->copy()->startOfDay()) + 1;
            // Same privacy rule as the dashboard: customers stay anonymous until acceptance.
            // Cancelled rows count as accepted only with proof: a cancellation request or an expired advance hold.
            $showCustomer = ! $offline && ($revealCustomers || $b->commission_amount !== null || in_array($b->status, ['booked', 'completed'], true)
                || ($b->status === 'cancelled' && ($b->cancellationRequest !== null || $b->advance_status === 'expired')));
            $accepted = in_array($b->status, ['booked', 'completed'], true) || ($b->status === 'cancelled' && $showCustomer);

            return ['Day '.$day, $received->format('d/m/Y'), $b->id, $offline ? 'offline booking' : $b->status, $offline ? 'Offline' : 'Online', $b->field?->name,
                $b->start_time->timezone($tz)->format('d/m/Y'),
                $b->start_time->timezone($tz)->format('H:i'), $b->end_time->timezone($tz)->format('H:i'),
                $showCustomer ? $b->user?->name : ($offline ? '' : 'Hidden until accepted'), $showCustomer ? $b->user?->phone : '',
                $time($b->requested_at ?? ($offline ? $b->unavailable_at : null)), $accepted ? $time($b->decided_at) : '',
                (float) $b->price, $b->advance_required ? (float) $b->advance_amount : 0.0,
                $b->advance_required ? str_replace('_', ' ', (string) $b->advance_status) : ($b->advance_status === 'waived' ? 'waived' : 'not required'),
                self::advanceReceived($b),
                $showCustomer ? $b->payment_reference : '', $time($b->payment_submitted_at), $time($b->payment_confirmed_at),
                $offline ? $b->unavailable_reason : ''];
        });

        $path = XlsxWriter::build('Bookings', self::HEADERS, $rows, self::WIDTHS, self::summary($bookings), self::SUMMARY_VALUE_COLUMN);
        ActivityLog::record('complex.bookings_exported', ['turf_id' => $turf->id, 'rows' => $rows->count()]);
        $name = 'sportevo-bookings-'.($revealCustomers ? 'complex-'.$turf->id.'-' : '').now()->timezone(config('app.timezone'))->format('Y-m-d').'.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
