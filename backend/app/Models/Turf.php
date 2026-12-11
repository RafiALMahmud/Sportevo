<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Turf extends Model
{
    use HasEncryptedEmail;

    protected $hidden = ['email_hash', 'payment_number'];

    // Listing-only complexes were added by an admin and have no owner account yet.
    protected $appends = ['listing_only', 'profile_url'];

    protected static function booted(): void
    {
        // Issue the share slug once; renaming a complex keeps its existing link working.
        static::created(function (Turf $turf) {
            if (! $turf->slug) {
                $turf->forceFill(['slug' => static::uniqueSlug($turf->name, $turf->id)])->saveQuietly();
            }
        });
    }

    public static function uniqueSlug(?string $name, int $id): string
    {
        $base = mb_substr(\Illuminate\Support\Str::slug((string) $name), 0, 100) ?: 'complex-'.$id;
        $taken = fn ($slug) => \Illuminate\Support\Facades\DB::table('turfs')->where('slug', $slug)->where('id', '!=', $id)->exists();

        return $taken($base) ? $base.'-'.$id : $base;
    }

    public function getProfileUrlAttribute(): ?string
    {
        return $this->slug ? rtrim(config('app.url'), '/').'/c/'.$this->slug : null;
    }

    public function getListingOnlyAttribute(): bool
    {
        return $this->turf_manager_id === null;
    }

    // Public directory: complexes with bookable fields, plus admin-added listings.
    public function scopePubliclyListed($query)
    {
        return $query->where('is_approved', true)
            ->where(fn ($q) => $q->whereHas('fields')->orWhereNull('turf_manager_id'));
    }

    use SoftDeletes;

    public function fields()
    {
        return $this->hasMany(Field::class);
    }

    public function deletionRequest()
    {
        return $this->hasOne(TurfDeletionRequest::class);
    }

    public function refunds()
    {
        return $this->hasMany(CommissionRefund::class);
    }

    protected $fillable = [
        'name',
        'description_bn', 'description_en', 'description_auto_translate', 'description_translation_status', 'facilities',
        'email',
        'phone',
        'location',
        'latitude', 'longitude',
        'price_per_slot',
        'commission_rate',
        'is_approved',
        'booking_request_emails',
        'advance_enabled', 'advance_amount', 'advance_window_minutes', 'payment_provider', 'payment_number',
        'turf_manager_id',
    ];

    protected $casts = [
        'facilities' => 'array', 'description_auto_translate' => 'boolean',
        'latitude' => 'float', 'longitude' => 'float',
        'phone' => 'encrypted',
        'is_approved' => 'boolean',
        'booking_request_emails' => 'boolean',
        'price_per_slot' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'advance_enabled' => 'boolean',
        'advance_amount' => 'decimal:2',
        'advance_window_minutes' => 'integer',
        'payment_number' => 'encrypted',
    ];

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'turf_manager_id')->withTrashed();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function sports(): BelongsToMany
    {
        return $this->belongsToMany(Sport::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TurfPhoto::class)
            ->where(fn ($query) => $query->whereNull('field_id')->orWhereHas('field'))
            // Display picture = first photo of the first field. sort_order restarts per field,
            // so order by field first; id breaks ties so the choice never flips between loads.
            ->orderBy('field_id')->orderBy('sort_order')->orderBy('id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function walletEntries(): HasMany
    {
        return $this->hasMany(WalletEntry::class);
    }

    public function commissionEntries(): HasMany
    {
        return $this->hasMany(WalletEntry::class)->where('type', 'commission_charge');
    }

    public function settlementEntries(): HasMany
    {
        return $this->hasMany(WalletEntry::class)->where('type', 'settlement');
    }

    public function walletBalance(): float
    {
        return round(
            (float) $this->commissionEntries()->sum('amount') - (float) $this->settlementEntries()->sum('amount') - (float) $this->refunds()->sum('amount'),
            2
        );
    }
}
