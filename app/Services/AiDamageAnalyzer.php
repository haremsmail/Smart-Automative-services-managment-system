<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\InspectionMedia;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 🤖 پشکنینی وێنە بە AI (Claude Vision)
 * وێنەی جەستەی ئۆتۆمبێل دەنێرێت بۆ Claude ← لیستی ڕووشان، لێدان، ژەنگ... بە JSON دەگەڕێتەوە.
 *
 * ⚙️ پێویستی بە ANTHROPIC_API_KEY ە لە .env. ئەگەر نەبوو، سیستەمەکە بەبێ AI کار دەکات
 * (وەستا خۆی دۆخەکە دیاری دەکات) و ai_status = not_configured.
 */
class AiDamageAnalyzer
{
    private const SUPPORTED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const PROMPT = <<<'TXT'
        You are inspecting a photo of a customer's vehicle for a repair garage in Kurdistan.
        Find visible body damage: scratches, dents, cracks, rust, broken lights, paint damage, tire wear.
        Only report damage you can actually see in the photo. If the photo does not show a vehicle,
        or the damage is unclear, say so in the summary and return an empty damages list.
        Write every "description" and the "summary" in Kurdish Sorani (Arabic script), short and plain,
        so a mechanic and a customer can read it.
        Overall condition: "good" = no damage, "fair" = minor/cosmetic, "poor" = needs repair.
        TXT;

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function analyze(InspectionMedia $media): InspectionMedia
    {
        if ($media->isVideo()) {
            return $this->finish($media, 'skipped', null, ['summary' => 'AI تەنها وێنە دەپشکنێت، نەک ڤیدیۆ.']);
        }
        if (! $this->isConfigured()) {
            return $this->finish($media, 'not_configured', null, ['summary' => 'AI ڕێکنەخراوە (ANTHROPIC_API_KEY لە .env نییە).']);
        }

        $disk = Storage::disk('local');
        $mime = $disk->mimeType($media->file_path);
        if (! in_array($mime, self::SUPPORTED, true)) {
            return $this->finish($media, 'failed', null, ['summary' => 'جۆری وێنە پشتگیری ناکرێت (JPG/PNG/WEBP).']);
        }

        try {
            $client = new Client(apiKey: config('services.anthropic.key'));

            $message = $client->messages->create(
                model: config('services.anthropic.model'),
                maxTokens: 16000,
                messages: [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode($disk->get($media->file_path))]],
                        ['type' => 'text', 'text' => self::PROMPT."\nInspection point: {$media->inspectionItem?->name}"],
                    ],
                ]],
                outputConfig: [
                    'effort' => 'medium',
                    'format' => ['type' => 'json_schema', 'schema' => self::schema()],
                ],
            );

            if ($message->stopReason === 'refusal') {
                return $this->finish($media, 'failed', null, ['summary' => 'AI ئەم وێنەیەی شی نەکردەوە. وەستا خۆی دۆخەکە دیاری بکات.']);
            }

            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $data = json_decode($block->text, true);
                    if (is_array($data)) {
                        return $this->finish($media, 'done', $data['condition'] ?? null, $data);
                    }
                }
            }

            return $this->finish($media, 'failed', null, ['summary' => 'وەڵامی AI نەخوێنرایەوە.']);
        } catch (AuthenticationException) {
            return $this->finish($media, 'failed', null, ['summary' => 'کلیلی AI (ANTHROPIC_API_KEY) هەڵەیە.']);
        } catch (RateLimitException) {
            return $this->finish($media, 'failed', null, ['summary' => 'AI زۆر سەرقاڵە. خولەکێکی تر هەوڵ بدەرەوە.']);
        } catch (APIConnectionException) {
            return $this->finish($media, 'failed', null, ['summary' => 'پەیوەندی بە AI ەوە نەکرا. ئینتەرنێت بپشکنە.']);
        } catch (APIStatusException $e) {
            Log::warning('AI damage analysis failed', ['media' => $media->id, 'type' => $e->type?->value]);

            return $this->finish($media, 'failed', null, ['summary' => 'هەڵەیەک لە AI ڕوویدا. دواتر هەوڵ بدەرەوە.']);
        }
    }

    private function finish(InspectionMedia $media, string $status, ?string $condition, array $result): InspectionMedia
    {
        $media->update(['ai_status' => $status, 'ai_condition' => $condition, 'ai_result' => $result]);

        return $media;
    }

    /** شێوەی JSON ی وەڵام (Structured Output) */
    private static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'condition' => ['type' => 'string', 'enum' => ['good', 'fair', 'poor']],
                'summary' => ['type' => 'string'],
                'damages' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['scratch', 'dent', 'crack', 'rust', 'paint', 'broken_light', 'tire_wear', 'other']],
                            'severity' => ['type' => 'string', 'enum' => ['minor', 'moderate', 'severe']],
                            'location' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                        ],
                        'required' => ['type', 'severity', 'location', 'description'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['condition', 'summary', 'damages'],
            'additionalProperties' => false,
        ];
    }
}
