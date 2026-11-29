<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Part;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * 📸 ناسینەوەی وێنەیی (OCR): وێنەی پارچە یان قوتووەکەی ← Claude ژمارەی پارچە، براند و ناو دەخوێنێتەوە
 * ← لە کۆگا دەگەڕێت (SKU / OEM / Barcode). ئەگەر نەبوو ← فۆرمی پارچەی نوێ خۆکارانە پڕ دەکاتەوە.
 */
class PartOcrService
{
    private const SUPPORTED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * ⬅️ ['ok' => bool, 'message' => string, 'data' => [part_number, oem_number, barcode, brand, name, description], 'match' => ?Part]
     */
    public function read(UploadedFile $image): array
    {
        if (! $this->isConfigured()) {
            return $this->fail(__('AI ڕێکنەخراوە (ANTHROPIC_API_KEY لە .env نییە). زانیارییەکان بە دەست بنووسە.'));
        }
        $mime = (string) $image->getMimeType();
        if (! in_array($mime, self::SUPPORTED, true)) {
            return $this->fail(__('جۆری وێنە پشتگیری ناکرێت (JPG/PNG/WEBP).'));
        }

        try {
            $client = new Client(apiKey: config('services.anthropic.key'));
            $message = $client->messages->create(
                model: config('services.anthropic.model'),
                maxTokens: 16000,
                messages: [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode((string) file_get_contents($image->getRealPath()))]],
                        ['type' => 'text', 'text' => <<<'TXT'
                            This is a photo of a car spare part or its box/label in a garage warehouse.
                            Read the printed text exactly as written. Return the manufacturer part number,
                            the OEM / cross-reference number if printed, the barcode digits if readable, the brand,
                            and a short part name (e.g. "Oil filter", "Front brake pads"). Use an empty string for
                            anything you cannot read with confidence. Do not guess numbers.
                            TXT],
                    ],
                ]],
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            );

            if ($message->stopReason === 'refusal') {
                return $this->fail(__('AI ئەم وێنەیەی نەخوێندەوە.'));
            }
            foreach ($message->content as $block) {
                if ($block->type === 'text' && is_array($data = json_decode($block->text, true))) {
                    $data = array_map(fn ($v) => is_string($v) ? trim($v) : '', $data);

                    return ['ok' => true, 'message' => __('🤖 AI وێنەکەی خوێندەوە.'), 'data' => $data, 'match' => $this->match($data)];
                }
            }

            return $this->fail(__('وەڵامی AI نەخوێنرایەوە.'));
        } catch (AuthenticationException) {
            return $this->fail(__('کلیلی AI (ANTHROPIC_API_KEY) هەڵەیە.'));
        } catch (RateLimitException) {
            return $this->fail(__('AI زۆر سەرقاڵە. خولەکێکی تر هەوڵ بدەرەوە.'));
        } catch (APIConnectionException) {
            return $this->fail(__('پەیوەندی بە AI ەوە نەکرا. ئینتەرنێت بپشکنە.'));
        } catch (APIStatusException $e) {
            Log::warning('Part OCR failed', ['type' => $e->type?->value]);

            return $this->fail(__('هەڵەیەک لە AI ڕوویدا. دواتر هەوڵ بدەرەوە.'));
        }
    }

    /** 🔎 گەڕان لە کۆگا بە ژمارەکان (بەبێ بۆشایی و هێڵ) */
    public function match(array $data): ?Part
    {
        $keys = collect([$data['part_number'] ?? '', $data['oem_number'] ?? '', $data['barcode'] ?? ''])
            ->map(fn ($v) => strtoupper(preg_replace('/[\s\-\.]/', '', (string) $v)))
            ->filter(fn ($v) => strlen($v) >= 3)
            ->unique();

        if ($keys->isEmpty()) {
            return null;
        }

        return Part::query()->where(function ($q) use ($keys) {
            foreach (['sku', 'oem_number', 'barcode'] as $col) {
                $q->orWhereIn(\DB::raw("UPPER(REPLACE(REPLACE(REPLACE($col, ' ', ''), '-', ''), '.', ''))"), $keys->all());
            }
        })->first();
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'data' => [], 'match' => null];
    }

    private static function schema(): array
    {
        $str = ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => ['part_number' => $str, 'oem_number' => $str, 'barcode' => $str, 'brand' => $str, 'name' => $str, 'description' => $str],
            'required' => ['part_number', 'oem_number', 'barcode', 'brand', 'name', 'description'],
            'additionalProperties' => false,
        ];
    }
}
