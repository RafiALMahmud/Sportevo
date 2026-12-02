<?php

namespace App\Jobs;

use App\Models\Turf;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class TranslateComplexDescription implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;
    public int $tries = 3;
    public int $timeout = 25;
    public function __construct(public int $turfId, public string $source, public int $offset = 0, public array $parts = []) {}
    public function backoff(): array { return [60, 300]; }
    private function current(?Turf $turf): bool
    {
        return $turf && $turf->description_auto_translate && trim($turf->description_bn ?? '') === $this->source;
    }
    public function handle(): void
    {
        $turf = Turf::find($this->turfId);
        if (!$this->current($turf) || $turf->description_translation_status === 'translated') return;
        if (config('services.translation.provider') === 'mymemory') {
            $this->translateFree();
            return;
        }
        if (config('services.translation.provider') !== 'google') { $this->finish(null, 'not_configured'); return; }
        $key = config('services.translation.key');
        if (!$key) { $this->finish(null, 'not_configured'); return; }
        try {
            $response = Http::connectTimeout(5)->timeout(15)->withHeaders(['X-Goog-Api-Key' => $key])->post(
                'https://translation.googleapis.com/language/translate/v2',
                ['q' => $this->source, 'source' => 'bn', 'target' => 'en', 'format' => 'text']);
            $text = $response->json('data.translations.0.translatedText');
            if (!$response->successful() || !is_string($text) || !trim($text) || mb_strlen($text) > 8000) throw new RuntimeException();
        } catch (\Throwable $e) {
            // Never expose provider responses, keys or transport request URLs to job logs.
            throw new RuntimeException('Complex description translation is temporarily unavailable.');
        }
        $this->finish(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'translated');
    }

    private function translateFree(): void
    {
        // MyMemory accepts at most 500 UTF-8 bytes per segment. Process one
        // segment per short queue job so long Bangla text cannot time out mail workers.
        $segment = mb_strcut($this->source, $this->offset, 480, 'UTF-8');
        $space = strrpos($segment, ' ');
        if ($this->offset + strlen($segment) < strlen($this->source) && $space !== false && $space > 240) $segment = substr($segment, 0, $space + 1);
        if (!$segment) return;
        try {
            $text = Cache::remember('description-translation:bn-en:'.hash('sha256', $segment), 604800, function () use ($segment) {
                $response = Http::connectTimeout(5)->timeout(15)->get('https://api.mymemory.translated.net/get', ['q' => $segment, 'langpair' => 'bn|en']);
                $text = $response->json('responseData.translatedText');
                if (!$response->successful() || (int) $response->json('responseStatus') !== 200 || $response->json('quotaFinished') || !is_string($text) || !trim($text) || mb_strlen($text) > 8000) throw new RuntimeException();
                return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            });
        } catch (\Throwable $e) {
            throw new RuntimeException('Complex description translation is temporarily unavailable.');
        }
        $parts = [...$this->parts, $text];
        $next = $this->offset + strlen($segment);
        if ($next < strlen($this->source)) {
            self::dispatch($this->turfId, $this->source, $next, $parts)->afterCommit();
            return;
        }
        $english = implode(' ', $parts);
        if (mb_strlen($english) > 8000) throw new RuntimeException('Complex description translation is too long.');
        $this->finish($english, 'translated');
    }
    private function finish(?string $text, string $status): void
    {
        DB::transaction(function () use ($text, $status) {
            $turf = Turf::whereKey($this->turfId)->lockForUpdate()->first();
            if ($this->current($turf)) $turf->updateQuietly(['description_en' => $text, 'description_translation_status' => $status]);
        });
    }
    public function failed(?\Throwable $exception): void { $this->finish(null, 'failed'); }
}
