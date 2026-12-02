<?php

namespace App\Services;

use App\Jobs\TranslateComplexDescription;
use App\Models\Turf;

class ComplexDetails
{
    public const INPUTS = ['description', 'description_bn', 'description_en', 'description_auto_translate', 'facilities'];
    public static function attributes(array $input, ?Turf $turf = null): array
    {
        if (array_key_exists('description', $input)) {
            $source = trim($input['description'] ?? '');
            $bangla = preg_match('/[\x{0980}-\x{09FF}]/u', $source) === 1;
            $input['description_bn'] = $bangla ? $source : null;
            $input['description_en'] = $bangla
                ? ($turf?->description_auto_translate && trim($turf->description_bn ?? '') === $source ? $turf->description_en : null)
                : ($source !== '' ? $source : null);
            $input['description_auto_translate'] = $bangla;
            unset($input['description']);
        }
        return $input;
    }
    public static function rules(): array
    {
        return ['description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_bn' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'description_auto_translate' => ['sometimes', 'boolean'],
            'facilities' => ['sometimes', 'nullable', 'bail', 'array', 'max:30', function ($attribute, $value, $fail) {
                $labels = array_map(fn ($label) => mb_strtolower(trim($label)), array_filter($value, 'is_string'));
                if (count($labels) !== count(array_unique($labels))) $fail('Facility names must be unique.');
            }],
            'facilities.*' => ['bail', 'required', 'string', 'max:80', 'not_regex:/[\x00-\x1F]/']];
    }

    public static function schedule(Turf $turf, bool $retry = false): void
    {
        if (!$retry && !$turf->wasRecentlyCreated && !$turf->wasChanged(['description_bn', 'description_auto_translate'])) return;
        if (!$turf->description_auto_translate) {
            $turf->updateQuietly(['description_translation_status' => null]);
            return;
        }
        $source = trim($turf->description_bn ?? '');
        $available = config('services.translation.provider') === 'mymemory' || (config('services.translation.provider') === 'google' && config('services.translation.key'));
        $status = !$source ? null : ($available ? 'queued' : 'not_configured');
        $values = ['description_translation_status' => $status];
        if ($source || ($turf->wasChanged('description_bn') && !$turf->wasChanged('description_en'))) $values['description_en'] = null;
        $turf->updateQuietly($values);
        if ($status === 'queued') TranslateComplexDescription::dispatch($turf->id, $source)->afterCommit();
    }
}
