<?php

namespace App\Observers;

use App\Models\{AccountNotification, Booking, CancellationRequest, ContactMessage, FeaturedRequest, IssueReport, Review, Turf, User};
use Illuminate\Database\Eloquent\Model;

class AccountNotificationObserver
{
    public function created(Model $model): void { $this->record($model, true); }
    public function updated(Model $model): void { $this->record($model, false); }

    private function record(Model $m, bool $created): void
    {
        $recipients = [];
        $title = null;
        $staff = false;
        $booking = null;
        if ($m instanceof Booking) {
            if (!$m->user_id || (!$created && !$m->wasChanged(['status', 'advance_status', 'payment_submitted_at']))) return;
            $title = 'Booking update';
            $booking = $m;
            $staff = true;
        } elseif ($m instanceof CancellationRequest) {
            if (!$created && !$m->wasChanged(['owner_status', 'refund_status'])) return;
            $title = $created ? 'Cancellation requested' : 'Cancellation decision updated';
            $booking = $m->booking;
            $staff = true;
        } elseif ($m instanceof IssueReport) {
            if (!$created && !$m->wasChanged(['admin_reply', 'status'])) return;
            $title = $created ? 'New issue report' : 'Support report updated';
            $recipients[] = $m->user_id;
            $staff = true;
        } elseif ($m instanceof ContactMessage) {
            if (!$created) return;
            $title = 'New message or complaint'; $staff = true;
        } elseif ($m instanceof Review) {
            if (!$created && !$m->wasChanged(['rating', 'comment'])) return;
            $title = 'New customer review'; $recipients[] = $m->turf?->turf_manager_id; $staff = true;
        } elseif ($m instanceof Turf) {
            if (!$created && !$m->wasChanged('is_approved')) return;
            // Admin-added listings are approved on creation; nobody needs an approval alert.
            if ($m->turf_manager_id === null) return;
            $title = $created ? 'Complex awaiting approval' : ($m->is_approved ? 'Complex approved' : 'Complex approval removed');
            $recipients[] = $m->turf_manager_id; $staff = true;
        } elseif ($m instanceof FeaturedRequest) {
            if (!$created && !$m->wasChanged(['status', 'payment_reference'])) return;
            $title = 'Featured placement updated'; $recipients[] = $m->owner_id; $staff = true;
        }
        if (!$title) return;
        if ($booking) { $recipients[] = $booking->user_id; $recipients[] = $booking->turf?->turf_manager_id; }
        if ($staff) $recipients = array_merge($recipients, User::whereHas('role', fn ($q) => $q->whereIn('name', ['admin', 'superadmin']))->pluck('id')->all());
        foreach (User::with('role')->whereIn('id', array_unique(array_filter($recipients)))->get() as $user) {
            $role = $user->role->name;
            $url = in_array($role, ['admin', 'superadmin'], true) ? '/dashboard/platform' : ($role === 'turf' ? '/dashboard/turf' : '/bookings');
            if (in_array($role, ['admin', 'superadmin'], true)) {
                $tab = match (true) {
                    $m instanceof Booking => 'requests', $m instanceof ContactMessage => 'messages',
                    $m instanceof FeaturedRequest => 'featured', $m instanceof Turf => 'turfs',
                    $m instanceof CancellationRequest, $m instanceof Review => 'operations', default => 'overview',
                };
                $url .= '?tab='.$tab;
            }
            if ($m instanceof IssueReport) $url = '/reports';
            if ($m instanceof FeaturedRequest && $role === 'turf') $url = '/dashboard/turf/featured';
            if ($booking && $role === 'turf') $url = '/dashboard/turf/schedule?field_id='.$booking->field_id.'&date='.$booking->start_time->format('Y-m-d').'&booking='.$booking->id;
            $titles = $m instanceof Booking ? $this->bookingTitles($m, $created, $role) : [$title];
            foreach ($titles as $eventTitle) {
                $message = match ($eventTitle) {
                    'Advance payment sent' => 'Your payment reference was sent to the owner. Receipt still needs to be verified.',
                    'Payment reference received' => 'Check your receiving account before confirming payment. A reference alone does not prove receipt.',
                    'Advance payment required' => 'Check My Bookings for the advance amount, receiving account and payment deadline.',
                    'Advance payment requested' => 'The customer has been asked to pay the advance within the booking deadline.',
                    'Advance payment received' => 'Receipt of the advance has been verified.',
                    default => null,
                };
                AccountNotification::create(['user_id' => $user->id, 'payload' => ['title' => $eventTitle, 'message' => $message, 'url' => $url,
                    'reference' => '#'.$m->id, 'status' => $m instanceof Booking ? $m->advance_status : null]]);
            }
        }
    }

    private function bookingTitles(Booking $booking, bool $created, string $role): array
    {
        $customer = $role === 'user';
        $owner = $role === 'turf';
        $statusChanged = $created || $booking->wasChanged('status');
        if ($statusChanged && $booking->status !== 'booked') {
            return match ($booking->status) {
                'pending' => [$customer ? 'Booking request sent' : 'New booking request'],
                'rejected' => ['Booking rejected'], 'cancelled' => ['Booking cancelled'],
                'completed' => ['Booking completed'], default => [],
            };
        }
        if ($booking->status !== 'booked') return [];
        $advanceChanged = $created || $booking->wasChanged('advance_status');
        if ($advanceChanged && $booking->advance_status === 'confirmed') {
            return $customer ? ['Booking confirmed'] : ['Advance payment received', 'Booking confirmed'];
        }
        if (($advanceChanged && $booking->advance_status === 'waived') || ($statusChanged && !$booking->advance_required)) {
            return ['Booking confirmed'];
        }
        $titles = $statusChanged && !$owner ? ['Booking accepted'] : [];
        if ($advanceChanged && $booking->advance_status === 'awaiting_payment') {
            if ($booking->getRawOriginal('advance_status') === 'submitted') {
                return ['Payment reference needs correction'];
            }
            $titles[] = $owner ? 'Advance payment requested' : 'Advance payment required';
        } elseif ($advanceChanged && $booking->advance_status === 'submitted') {
            $titles[] = $customer ? 'Advance payment sent' : 'Payment reference received';
        }
        return $titles;
    }
}
