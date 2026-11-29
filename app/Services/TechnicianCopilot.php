<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\CopilotMessage;
use App\Models\JobCard;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;

/**
 * 🤖 یاریدەدەری وەستا (Technician AI Copilot) بە Claude
 * وەستا پرسیار دەکات ← Claude بە پێی ئۆتۆمبێلەکە (جۆر، مۆدێل، ساڵ، کیلۆمەتر) و کارەکە
 * ڕێنمایی هەنگاو بە هەنگاو دەدات، بەبێ ئەوەی پێویستی بە مانواڵی فەرمی بێت.
 *
 * ⚙️ هەمان ANTHROPIC_API_KEY ی مۆدیولی ٤. بەبێ کلیل، پەیامێکی ڕوون دەگەڕێنێتەوە.
 */
class TechnicianCopilot
{
    /** چەند پەیامی پێشوو دەنێردرێت (بۆ بیرهاتنەوەی گفتوگۆ) */
    private const HISTORY = 12;

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function ask(User $user, JobCard $job, string $question): CopilotMessage
    {
        if (! $user->hasPermission('jobs.work') && ! $user->hasPermission('workorders.manage')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
        $question = trim($question);
        if ($question === '' || mb_strlen($question) > 2000) {
            throw new DomainException('پرسیارێک بنووسە (زۆرترین ٢٠٠٠ پیت).');
        }

        $job->copilotMessages()->create(['user_id' => $user->id, 'role' => 'user', 'content' => $question]);

        return $job->copilotMessages()->create(['role' => 'assistant', 'content' => $this->answer($job)]);
    }

    private function answer(JobCard $job): string
    {
        if (! $this->isConfigured()) {
            return __('🤖 یاریدەدەری AI ڕێکنەخراوە. بۆ چالاککردنی، ANTHROPIC_API_KEY لە فایلی .env دابنێ.');
        }

        $history = $job->copilotMessages()->latest('id')->limit(self::HISTORY)->get()->reverse()
            ->map(fn (CopilotMessage $m) => ['role' => $m->role, 'content' => $m->content])->values()->all();

        try {
            $client = new Client(apiKey: config('services.anthropic.key'));
            $message = $client->messages->create(
                model: config('services.anthropic.model'),
                maxTokens: 16000,
                system: $this->systemPrompt($job),
                messages: $history,
                outputConfig: ['effort' => 'medium'],
            );

            if ($message->stopReason === 'refusal') {
                return __('🤖 ناتوانم وەڵامی ئەم پرسیارە بدەمەوە. تکایە بە شێوەیەکی تر بیپرسە یان لە بەرپرسەکەت بپرسە.');
            }

            $text = collect($message->content)->filter(fn ($b) => $b->type === 'text')->map(fn ($b) => $b->text)->implode("\n");

            return trim($text) !== '' ? trim($text) : __('🤖 وەڵامێک نەگەیشت. دووبارە هەوڵ بدەرەوە.');
        } catch (AuthenticationException) {
            return __('🤖 کلیلی AI (ANTHROPIC_API_KEY) هەڵەیە.');
        } catch (RateLimitException) {
            return __('🤖 AI زۆر سەرقاڵە. خولەکێکی تر هەوڵ بدەرەوە.');
        } catch (APIConnectionException) {
            return __('🤖 پەیوەندی بە AI ەوە نەکرا. ئینتەرنێت بپشکنە.');
        } catch (APIStatusException $e) {
            Log::warning('Technician copilot failed', ['job' => $job->id, 'type' => $e->type?->value]);

            return __('🤖 هەڵەیەک لە AI ڕوویدا. دواتر هەوڵ بدەرەوە.');
        }
    }

    private function systemPrompt(JobCard $job): string
    {
        $job->loadMissing('workOrder.vehicle');
        $v = $job->workOrder->vehicle;
        $language = ['ku' => 'Kurdish Sorani (Arabic script)', 'ar' => 'Arabic', 'en' => 'English'][app()->getLocale()] ?? 'Kurdish Sorani (Arabic script)';

        return <<<TXT
            You are an experienced master mechanic helping a technician in a car repair garage in Kurdistan.
            The technician is working on this job right now:

            Vehicle: {$v?->make} {$v?->model} {$v?->year}, engine: {$v?->engine_type}, transmission: {$v?->transmission}, mileage: {$job->workOrder->mileage_in} km
            Job: {$job->title}
            Planned time (flat rate): {$job->flat_rate_hours} hours
            Notes from inspection/advisor: {$job->instructions}

            Give practical, step-by-step repair guidance for this exact vehicle: tools needed, order of steps,
            typical torque values and fluid specs when you know them, common mistakes, and safety warnings.
            If a value depends on the exact engine variant or you are not sure, say so and tell the technician
            where to verify it (label under the hood, service manual, parts catalogue). Never invent part numbers.
            Keep answers short and scannable: numbered steps, short lines. Answer in {$language}.
            TXT;
    }
}
