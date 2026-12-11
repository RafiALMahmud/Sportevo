<?php

use App\Services\AdvancePayment;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('bookings:expire-advances', function () {
    $this->info(app(AdvancePayment::class)->expireDue().' unpaid booking holds expired.');
})->purpose('Release accepted bookings whose advance payment deadline elapsed without a submitted reference');
Schedule::command('bookings:expire-advances')->everyMinute()->withoutOverlapping();

Artisan::command('listings:import {path=database/data/venue-listings.csv}', function (string $path) {
    $file = fopen(base_path($path), 'r');
    if (! $file) {
        throw new RuntimeException('Cannot open '.$path);
    }
    $headers = fgetcsv($file);
    $sports = App\Models\Sport::pluck('id', 'name');
    $existing = App\Models\Turf::withTrashed()->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();
    $created = $skipped = 0;
    DB::transaction(function () use ($file, $headers, $sports, &$existing, &$created, &$skipped) {
        while (($values = fgetcsv($file)) !== false) {
            $row = array_combine($headers, $values);
            $key = mb_strtolower(trim($row['name']));
            if ($key === '' || isset($existing[$key])) {
                $skipped++;
                continue;
            }
            $turf = App\Models\Turf::create(['name' => trim($row['name']), 'location' => trim($row['address']) ?: trim($row['area']).', '.$row['city'],
                'phone' => trim($row['phone']) ?: null, 'email' => null, 'turf_manager_id' => null, 'is_approved' => true,
                'latitude' => $row['latitude'] !== '' ? (float) $row['latitude'] : null, 'longitude' => $row['longitude'] !== '' ? (float) $row['longitude'] : null,
                'price_per_slot' => 0, 'commission_rate' => 10, 'advance_enabled' => false]);
            $turf->sports()->sync(collect(explode('|', $row['sports']))->map(fn ($s) => $sports[trim($s)] ?? null)->filter()->values()->all());
            $existing[$key] = true;
            $created++;
        }
    });
    fclose($file);
    $this->info("{$created} listings created, {$skipped} skipped (already present).");
})->purpose('Import listing-only venues (name, location, phone) from a CSV');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('privacy:snapshot', function () {
    $directory = storage_path('app/private/encryption-snapshots');
    if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
        throw new RuntimeException('Cannot create snapshot directory.');
    }
    $path = $directory.'/personal-data-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.encrypted';
    $handle = fopen($path, 'xb');
    if (! $handle) {
        throw new RuntimeException('Cannot create encrypted snapshot.');
    }
    try {
        DB::transaction(function () use ($handle) {
            foreach (['users', 'turfs', 'activities', 'email_deliveries'] as $table) {
                foreach (DB::table($table)->orderBy('id')->lazyById(100) as $row) {
                    $line = Crypt::encryptString(json_encode(['table' => $table, 'row' => $row], JSON_THROW_ON_ERROR))."\n";
                    if (fwrite($handle, $line) !== strlen($line)) {
                        throw new RuntimeException('Snapshot write failed.');
                    }
                }
            }
        });
    } finally {
        fclose($handle);
    }
    $this->info('Encrypted personal-table snapshot: '.$path);
    $this->info('Preserve the existing APP_KEY separately. This snapshot supplements a complete database backup.');
})->purpose('Create an encrypted raw snapshot of the tables changed by personal-data encryption');
