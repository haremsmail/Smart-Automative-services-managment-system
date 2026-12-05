<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Models\Inspection;
use App\Models\User;
use App\Models\Vehicle;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M5 💬 ڕاوێژکاری و پەسەندکردنی خێرا
 * ڕاوێژکار خەمڵاندنی تێچوو و کات دەنووسێت ← دەینێرێت (WhatsApp / SMS / ئەپ)
 * ← کڕیار هەر پارچەیەک جیا پەسەند یان ڕەت دەکاتەوە ← گەراج دەست بە کار دەکات.
 */
class EstimateService
{
    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ نووسین

    public function create(User $actor, Vehicle $vehicle, ?Inspection $inspection = null, ?string $notes = null): Estimate
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $vehicle, $inspection, $notes) {
            $estimate = Estimate::create([
                'estimate_number' => 'TMP-'.Str::random(10),
                'customer_id' => $vehicle->customer_id,
                'vehicle_id' => $vehicle->id,
                'branch_id' => $inspection?->branch_id ?? $actor->branch_id,
                'created_by' => $actor->id,
                'inspection_id' => $inspection?->id,
                'status' => 'draft',
                'notes' => $notes,
            ]);
            $estimate->forceFill(['estimate_number' => sprintf('EST-%05d', $estimate->id)])->save();

            $this->audit->record($actor, 'estimate.created', $estimate);

            return $estimate;
        });
    }

    /**
     * 🔗 M4 ← M5: لە پشکنینەوە خەمڵاندن دروست دەکات.
     * هەر خاڵێکی 🔴 ← «پێویستە ئێستا»، هەر 🟡 ← «پێشنیار دەکرێت». ڕاوێژکار دواتر نرخ و کات دادەنێت.
     */
    public function createFromInspection(User $actor, Inspection $inspection): Estimate
    {
        if ($inspection->status === 'in_progress') {
            throw new DomainException('سەرەتا پشکنینەکە تەواو بکە.');
        }

        $estimate = $this->create($actor, $inspection->vehicle, $inspection);

        foreach ($inspection->items()->whereIn('condition', ['poor', 'fair'])->get() as $item) {
            $estimate->lines()->create([
                'line_type' => 'labor',
                'inspection_item_id' => $item->id,
                'description' => $item->name.($item->notes ? " ({$item->notes})" : ''),
                'quantity' => 1,
                'estimated_hours' => null,
                'priority' => $item->condition === 'poor' ? 'urgent' : 'recommended',
                'unit_price' => 0,
                'subtotal' => 0,
            ]);
        }

        return $estimate->fresh('lines');
    }

    /** ➕ / ✏️ دێڕ: $data = description, line_type, quantity, unit_price, estimated_hours, priority, discount */
    public function saveLine(User $actor, Estimate $estimate, array $data, ?EstimateLine $line = null): EstimateLine
    {
        $this->authorize($actor);
        $this->ensureDraft($estimate);

        $line ??= new EstimateLine(['estimate_id' => $estimate->id, 'approval_status' => 'pending']);
        if ($line->estimate_id !== $estimate->id) {
            throw new DomainException('ئەم دێڕە سەر بەم خەمڵاندنە نییە.');
        }

        $line->fill([
            'line_type' => $data['line_type'] ?? $line->line_type ?? 'labor',
            'description' => $data['description'],
            'quantity' => $data['quantity'] ?? 1,
            'unit_price' => $data['unit_price'] ?? 0,
            'discount' => $data['discount'] ?? 0,
            'estimated_hours' => $data['estimated_hours'] ?? null,
            'priority' => $data['priority'] ?? 'recommended',
        ]);
        $line->subtotal = $line->computeSubtotal();
        $line->save();

        $this->recalculate($estimate);

        return $line;
    }

    public function removeLine(User $actor, Estimate $estimate, EstimateLine $line): void
    {
        $this->authorize($actor);
        $this->ensureDraft($estimate);
        abort_unless($line->estimate_id === $estimate->id, 404);

        $line->delete();
        $this->recalculate($estimate);
    }

    public function updateNotes(User $actor, Estimate $estimate, ?string $notes): void
    {
        $this->authorize($actor);
        $this->ensureDraft($estimate);
        $estimate->update(['notes' => $notes]);
    }

    public function recalculate(Estimate $estimate): void
    {
        $subtotal = (float) $estimate->lines()->sum('subtotal');
        $estimate->forceFill([
            'subtotal' => $subtotal,
            'grand_total' => max(0, $subtotal + (float) $estimate->tax_amount - (float) $estimate->discount_amount),
        ])->save();
    }

    // ------------------------------------------------------------------ 📤 ناردن

    /**
     * دەینێرێت بۆ کڕیار. $channel = whatsapp | sms | app
     * ⬅️ ['url' => لینکی پەسەندکردن، 'link' => لینکی WhatsApp/SMS کە ڕاوێژکار کلیکی لێدەکات]
     *
     * تێبینی: بۆ ناردنی خۆکاری SMS پێویستی بە خزمەتگوزاریی پارەدار هەیە (Gateway).
     * ئێستا لینکی wa.me / sms: دروست دەکرێت و ڕاوێژکار بە یەک کلیک دەینێرێت.
     */
    public function send(User $actor, Estimate $estimate, string $channel): array
    {
        $this->authorize($actor);
        if (! in_array($channel, ['whatsapp', 'sms', 'app'], true)) {
            throw new DomainException('ڕێگای ناردن نەناسراوە.');
        }
        if (! in_array($estimate->effectiveStatus(), ['draft', 'sent', 'expired'], true)) {
            throw new DomainException('کڕیار پێشتر بڕیاری داوە.');
        }

        $estimate->load('lines', 'vehicle', 'customer');
        if ($estimate->lines->isEmpty()) {
            throw new DomainException('خەمڵاندنەکە هیچ دێڕێکی نییە.');
        }
        if ($estimate->lines->contains(fn ($l) => (float) $l->unit_price <= 0)) {
            throw new DomainException('نرخی هەموو دێڕەکان دابنێ پێش ناردن.');
        }

        $estimate->forceFill([
            'status' => 'sent',
            'public_token' => $estimate->public_token ?? Str::random(40),
            'sent_at' => now(),
            'sent_via' => $channel,
            'expires_at' => now()->addDays(Estimate::VALID_DAYS),
        ])->save();

        $url = route('approval.show', $estimate->public_token);
        $text = $this->messageText($estimate, $url);

        CustomerNotification::create([
            'customer_id' => $estimate->customer_id,
            'user_id' => $actor->id,
            'channel' => $channel === 'app' ? 'system' : $channel,
            'type' => 'estimate',
            'ref_id' => $estimate->id,
            'title' => 'داوای پەسەندکردن: '.$estimate->estimate_number,
            'body' => $text,
            // WhatsApp / SMS: ڕاوێژکار خۆی دەینێرێت ← «queued» تا ئەو کاتە
            'status' => $channel === 'app' ? 'sent' : 'queued',
            'sent_at' => $channel === 'app' ? now() : null,
        ]);

        $this->audit->record($actor, 'estimate.sent', $estimate, [], ['via' => $channel, 'total' => (float) $estimate->grand_total]);

        $phone = self::internationalPhone($estimate->customer?->whatsapp ?: $estimate->customer?->phone);

        return [
            'url' => $url,
            'link' => match ($channel) {
                'whatsapp' => $phone ? "https://wa.me/{$phone}?text=".rawurlencode($text) : null,
                'sms' => $phone ? "sms:+{$phone}?body=".rawurlencode($text) : null,
                default => null,
            },
        ];
    }

    public function messageText(Estimate $estimate, string $url): string
    {
        $hours = $estimate->totalHours();

        return "سڵاو {$estimate->customer?->full_name} 👋\n"
            ."گەراجی AutoMaster: ئۆتۆمبێلەکەت ({$estimate->vehicle?->plate_number}) پشکنرا.\n"
            .'تێچووی خەمڵێنراو: '.number_format((float) $estimate->grand_total).' د.ع'
            .($hours > 0 ? ' · کات: '.rtrim(rtrim(number_format($hours, 1), '0'), '.').' کاتژمێر' : '')."\n"
            ."تکایە لێرە پەسەندی بکە یان ڕەتی بکەرەوە:\n{$url}";
    }

    /** 07501234567 ← 9647501234567 (بۆ wa.me) */
    public static function internationalPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            return '964'.substr($digits, 1);
        }

        return $digits;
    }

    // ------------------------------------------------------------------ ✅ بڕیاری کڕیار

    /**
     * کڕیار بڕیار دەدات: $decisions = [lineId => 'approved'|'declined']
     * هەموو دێڕێک دەبێت وەڵامی هەبێت.
     */
    public function decide(Estimate $estimate, array $decisions, ?string $ip = null, ?Customer $customer = null): Estimate
    {
        if ($customer && $estimate->customer_id !== $customer->id) {
            throw new AuthorizationException('ئەم خەمڵاندنە هی تۆ نییە.');
        }
        if ($estimate->effectiveStatus() === 'expired') {
            throw new DomainException('ماوەی ئەم خەمڵاندنە بەسەرچووە. پەیوەندی بە گەراجەوە بکە.');
        }
        if (! $estimate->awaitingCustomer()) {
            throw new DomainException('ئەم خەمڵاندنە چاوەڕێی بڕیار نییە.');
        }

        return DB::transaction(function () use ($estimate, $decisions, $ip) {
            $lines = $estimate->lines()->lockForUpdate()->get();
            foreach ($lines as $line) {
                $decision = $decisions[$line->id] ?? null;
                if (! in_array($decision, ['approved', 'declined'], true)) {
                    throw new DomainException('تکایە بۆ هەموو دێڕەکان بڕیار بدە.');
                }
                $line->update(['approval_status' => $decision, 'decided_at' => now()]);
            }

            $approved = $lines->where('approval_status', 'approved')->count();
            $status = match (true) {
                $approved === $lines->count() => 'approved',
                $approved === 0 => 'declined',
                default => 'partially_approved',
            };

            $estimate->forceFill([
                'status' => $status,
                'customer_ip' => $ip,
                'decided_at' => now(),
                'approved_at' => $approved > 0 ? now() : null,
            ])->save();

            $this->audit->record(null, 'estimate.decided', $estimate, ['status' => 'sent'], ['status' => $status, 'approved_lines' => $approved]);

            return $estimate->fresh('lines');
        });
    }

    public function markViewed(Estimate $estimate): void
    {
        if ($estimate->viewed_at === null && $estimate->status !== 'draft') {
            $estimate->forceFill(['viewed_at' => now()])->save();
        }
    }

    // ------------------------------------------------------------------

    private function ensureDraft(Estimate $estimate): void
    {
        if (! $estimate->isDraft()) {
            throw new DomainException('ئەم خەمڵاندنە نێردراوە و ناگۆڕدرێت.');
        }
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission('estimates.manage')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
