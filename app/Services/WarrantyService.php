<?php

namespace App\Services;

use App\Models\CustomerNotification;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M10 🛡️ گەرەنتی و دەستەبەرکردن (Warranty & Claims Management)
 *
 *  🛡️ گەرەنتی ناوخۆیی: هەر پارچە/خزمەتگوزارییەک ماوەی گەرەنتی خۆی هەیە (مانگ + کیلۆمەتر).
 *      کاتێک پسوولەی کارگە دروست دەبێت ← گەرەنتی خۆکار بۆ ئۆتۆمبێلەکە دروست دەبێت.
 *      پسوولە هەڵبوەشێتەوە ← گەرەنتییەکانیشی هەڵدەوەشێنەوە.
 *  🔍 پشکنینی گەرەنتی: بە تابلۆ / VIN / مۆبایل ← ئایا هێشتا کاردەکات (ڕێکەوت + کیلۆمەتر)؟
 *  📝 داواکاری ناوخۆیی: کڕیار گەڕاوەتەوە ← پەسەند/ڕەت ← ئاگادارکردنەوە بۆ کڕیار (Push)
 *  🏭 داواکاری کۆمپانیای دایک: گەراج داوای پارە دەکات ← نێردرا ← پەسەند/ڕەت ← پارە وەرگیرا
 */
class WarrantyService
{
    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ 🛡️ گەرەنتی

    /**
     * 🧾 دروستکردنی گەرەنتی خۆکار لە پسوولەی کارگە. ⬅️ ژمارەی گەرەنتییە دروستکراوەکان
     * تەنها پسوولەی فەرمانی کار (ئۆتۆمبێلی دیار هەیە)، تەنها دێڕێک کە پارچە/خزمەتگوزارییەکەی ماوەی گەرەنتی هەیە.
     */
    public function createFromInvoice(Invoice $invoice, ?User $actor = null): int
    {
        $wo = $invoice->workOrder;
        if (! $wo || $invoice->voided_at) {
            return 0;
        }
        $invoice->loadMissing('lines.part', 'lines.service');
        $made = 0;
        foreach ($invoice->lines as $line) {
            if ($line->warranties()->exists()) {
                continue; // دووبارە نابێت
            }
            $source = $line->part ?? $line->service;
            $months = (int) ($source?->warranty_months ?? 0);
            if ($months <= 0) {
                continue;
            }
            $this->make([
                'invoice_line_id' => $line->id, 'vehicle_id' => $wo->vehicle_id, 'customer_id' => $wo->customer_id,
                'description' => $line->description, 'start_date' => $invoice->created_at->toDateString(),
                'end_date' => $invoice->created_at->copy()->addMonths($months)->toDateString(),
                'start_mileage' => $wo->mileage_in, 'mileage_limit' => $source->warranty_km ?: null,
                'source' => 'invoice', 'created_by' => $actor?->id,
            ]);
            $made++;
        }

        return $made;
    }

    /** ✍️ گەرەنتی دەستی (بۆ نموونە کارێکی کۆن پێش سیستەم) */
    public function createManual(User $actor, Vehicle $vehicle, string $description, int $months, ?int $km = null, ?string $terms = null): Warranty
    {
        $this->authorize($actor, 'warranty.manage');
        if ($months < 1 || $months > 120) {
            throw new DomainException('ماوەی گەرەنتی دەبێت لە ١ تا ١٢٠ مانگ بێت.');
        }
        $w = $this->make([
            'vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id, 'description' => trim($description),
            'start_date' => today()->toDateString(), 'end_date' => today()->addMonths($months)->toDateString(),
            'start_mileage' => $vehicle->current_mileage ?: null, 'mileage_limit' => $km ?: null,
            'terms' => $terms, 'source' => 'manual', 'created_by' => $actor->id,
        ]);
        $this->audit->record($actor, 'warranty.created', $w, [], ['vehicle' => $vehicle->plate_number, 'months' => $months]);

        return $w;
    }

    /** پسوولە هەڵوەشایەوە ← گەرەنتییەکانی هەڵدەوەشێنەوە */
    public function voidForInvoice(Invoice $invoice): int
    {
        return Warranty::whereIn('invoice_line_id', $invoice->lines()->pluck('id'))->where('status', 'active')->update(['status' => 'void']);
    }

    public function void(User $actor, Warranty $warranty, string $reason): void
    {
        $this->authorize($actor, 'warranty.manage');
        $warranty->update(['status' => 'void', 'terms' => trim(($warranty->terms ? $warranty->terms."\n" : '').'❌ '.$reason)]);
        $this->audit->record($actor, 'warranty.voided', $warranty, [], ['reason' => $reason]);
    }

    /** 🔍 گەڕان بە تابلۆ، VIN یان مۆبایلی کڕیار ⬅️ ئۆتۆمبێلەکان لەگەڵ گەرەنتییەکانیان */
    public function lookup(string $q): Collection
    {
        $q = trim($q);
        if (mb_strlen($q) < 3) {
            return collect();
        }

        return Vehicle::query()
            ->where(fn ($w) => $w->where('plate_number', 'like', "%{$q}%")->orWhere('vin', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', "%{$q}%")))
            ->with(['customer', 'warranties' => fn ($w) => $w->latest('end_date')])
            ->limit(10)->get();
    }

    // ------------------------------------------------------------------ 📝 داواکاری ناوخۆیی

    /** کڕیار گەڕاوەتەوە بە کێشە. گەرەنتی دەبێت هێشتا کار بکات (ڕێکەوت + کیلۆمەتر). */
    public function openInternalClaim(User $actor, Warranty $warranty, string $defect, ?int $mileage = null, ?int $workOrderId = null): WarrantyClaim
    {
        $this->authorize($actor, 'warranty.manage');
        [$ok, $why] = $warranty->check($mileage);
        if (! $ok) {
            throw new DomainException(__('گەرەنتی کار ناکات: :why', ['why' => $why]));
        }
        if ($warranty->claims()->whereIn('status', ['pending', 'submitted'])->exists()) {
            throw new DomainException('داواکارییەکی کراوە بۆ ئەم گەرەنتییە هەیە.');
        }

        return DB::transaction(function () use ($actor, $warranty, $defect, $mileage, $workOrderId) {
            if ($mileage && $mileage > (int) $warranty->vehicle->current_mileage) {
                $warranty->vehicle->update(['current_mileage' => $mileage]);
            }
            $claim = $this->makeClaim([
                'claim_type' => 'internal', 'warranty_id' => $warranty->id, 'vehicle_id' => $warranty->vehicle_id,
                'work_order_id' => $workOrderId, 'part_id' => $warranty->invoiceLine?->part_id,
                'claim_date' => today()->toDateString(), 'mileage' => $mileage,
                'defect_description' => trim($defect), 'status' => 'pending', 'created_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'warranty_claim.opened', $claim, [], ['warranty' => $warranty->warranty_number]);

            return $claim;
        });
    }

    /** ✅/❌ بڕیاری داواکاری ناوخۆیی. cost = تێچووی گەراج بۆ چاککردنەوەی بێبەرامبەر */
    public function decideInternal(User $actor, WarrantyClaim $claim, bool $approve, float $cost = 0, ?string $notes = null): void
    {
        $this->authorize($actor, 'warranty.manage');
        if ($claim->claim_type !== 'internal' || $claim->status !== 'pending') {
            throw new DomainException('ئەم داواکارییە چاوەڕێی بڕیار نییە.');
        }
        DB::transaction(function () use ($actor, $claim, $approve, $cost, $notes) {
            $claim->update([
                'status' => $approve ? 'approved' : 'rejected', 'cost_amount' => $approve ? max(0, round($cost, 2)) : 0,
                'notes' => $notes, 'resolved_at' => now(), 'decided_by' => $actor->id,
            ]);
            if ($customerId = $claim->warranty?->customer_id ?? $claim->vehicle?->customer_id) {
                CustomerNotification::create([
                    'customer_id' => $customerId, 'user_id' => $actor->id, 'channel' => 'system', 'type' => 'warranty', 'ref_id' => $claim->id,
                    'title' => $approve ? __('🛡️ داواکاری گەرەنتییەکەت پەسەندکرا') : __('🛡️ داواکاری گەرەنتییەکەت ڕەتکرایەوە'),
                    'body' => $claim->claim_number.' · '.($claim->vehicle?->plate_number ?? '').($notes ? ' · '.$notes : ''),
                    'status' => 'sent', 'sent_at' => now(),
                ]);
            }
            $this->audit->record($actor, 'warranty_claim.'.($approve ? 'approved' : 'rejected'), $claim, [], ['cost' => $cost]);
        });
    }

    // ------------------------------------------------------------------ 🏭 داواکاری کۆمپانیای دایک

    public function openManufacturerClaim(User $actor, int $supplierId, string $defect, float $claimedAmount, ?int $vehicleId = null, ?int $partId = null, ?int $warrantyId = null, ?int $mileage = null): WarrantyClaim
    {
        $this->authorize($actor, 'warranty.manage');
        if ($claimedAmount <= 0) {
            throw new DomainException('بڕی داواکراو دەبێت لە سفر زیاتر بێت.');
        }
        $claim = $this->makeClaim([
            'claim_type' => 'manufacturer', 'supplier_id' => $supplierId, 'vehicle_id' => $vehicleId, 'part_id' => $partId,
            'warranty_id' => $warrantyId, 'claim_date' => today()->toDateString(), 'mileage' => $mileage,
            'defect_description' => trim($defect), 'claimed_amount' => round($claimedAmount, 2),
            'status' => 'pending', 'created_by' => $actor->id,
        ]);
        $this->audit->record($actor, 'warranty_claim.opened', $claim, [], ['type' => 'manufacturer', 'amount' => $claimedAmount]);

        return $claim;
    }

    public function submit(User $actor, WarrantyClaim $claim): void
    {
        $this->authorize($actor, 'warranty.manage');
        if ($claim->claim_type !== 'manufacturer' || $claim->status !== 'pending') {
            throw new DomainException('تەنها داواکاری کۆمپانیای چاوەڕێ دەنێردرێت.');
        }
        $claim->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->audit->record($actor, 'warranty_claim.submitted', $claim);
    }

    /** وەڵامی کۆمپانیا: پەسەند (بە بڕی قبووڵکراو) یان ڕەت */
    public function decideManufacturer(User $actor, WarrantyClaim $claim, bool $approve, float $amount = 0, ?string $notes = null): void
    {
        $this->authorize($actor, 'warranty.manage');
        if ($claim->claim_type !== 'manufacturer' || $claim->status !== 'submitted') {
            throw new DomainException('سەرەتا داواکارییەکە بنێرە بۆ کۆمپانیا.');
        }
        if ($approve && ($amount <= 0 || $amount > (float) $claim->claimed_amount)) {
            throw new DomainException('بڕی پەسەندکراو دەبێت لە نێوان سفر و بڕی داواکراودا بێت.');
        }
        $claim->update([
            'status' => $approve ? 'approved' : 'rejected', 'reimbursement_amount' => $approve ? round($amount, 2) : 0,
            'notes' => $notes, 'resolved_at' => now(), 'decided_by' => $actor->id,
        ]);
        $this->audit->record($actor, 'warranty_claim.'.($approve ? 'approved' : 'rejected'), $claim, [], ['amount' => $amount]);
    }

    /** 💵 کۆمپانیا پارەکەی دا ← لە ڕاپۆرتی دارایی وەک داهاتی تر دەردەکەوێت */
    public function markPaid(User $actor, WarrantyClaim $claim): void
    {
        $this->authorize($actor, 'warranty.manage');
        if ($claim->claim_type !== 'manufacturer' || $claim->status !== 'approved') {
            throw new DomainException('تەنها داواکاری پەسەندکراو وەک «پارە وەرگیرا» دیاری دەکرێت.');
        }
        $claim->update(['status' => 'paid', 'paid_at' => now()]);
        $this->audit->record($actor, 'warranty_claim.paid', $claim, [], ['amount' => (float) $claim->reimbursement_amount]);
    }

    // ------------------------------------------------------------------ 📊 ئامار

    public function stats(): array
    {
        $claims = WarrantyClaim::query();

        return [
            'active' => Warranty::active()->count(),
            'expiring' => Warranty::active()->whereDate('end_date', '<=', today()->addDays(30))->count(),
            'open_claims' => (clone $claims)->whereIn('status', ['pending', 'submitted'])->count(),
            'awaiting_money' => round((float) (clone $claims)->where('claim_type', 'manufacturer')->where('status', 'approved')->sum('reimbursement_amount'), 2),
            'received' => round((float) (clone $claims)->where('status', 'paid')->sum('reimbursement_amount'), 2),
            'internal_cost' => round((float) (clone $claims)->where('claim_type', 'internal')->where('status', 'approved')->sum('cost_amount'), 2),
            'approval_rate' => ($decided = (clone $claims)->whereIn('status', ['approved', 'rejected', 'paid'])->count())
                ? round((clone $claims)->whereIn('status', ['approved', 'paid'])->count() / $decided * 100) : null,
        ];
    }

    // ------------------------------------------------------------------

    private function make(array $data): Warranty
    {
        $w = Warranty::create($data + ['status' => 'active']);
        $w->update(['warranty_number' => sprintf('WAR-%06d', $w->id)]);

        return $w;
    }

    private function makeClaim(array $data): WarrantyClaim
    {
        $c = WarrantyClaim::create($data);
        $c->update(['claim_number' => sprintf('CLM-%06d', $c->id)]);

        return $c;
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
