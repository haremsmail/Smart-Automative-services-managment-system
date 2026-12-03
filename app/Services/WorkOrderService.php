<?php

namespace App\Services;

use App\Models\CustomerNotification;
use App\Models\Estimate;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\JobTimeLog;
use App\Models\Part;
use App\Models\QcCheck;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M6 🔧 فەرمانی کار و چاودێری وەستاکان
 *
 *  خەمڵاندنی پەسەندکراو (M5) ← فەرمانی کار ← Job Card بۆ هەر کارێک
 *  ← وەستا ▶️ ⏸️ ✅ (کاتی ڕاستەقینە لە بەرامبەر Flat Rate)
 *  ← ✅ QC ← 🔔 ئامادەیە ← 🚗 دراوەتەوە
 */
class WorkOrderService
{
    public function __construct(private AuditService $audit, private InventoryService $inventory) {}

    // ------------------------------------------------------------------ دروستکردن

    /** 🔗 M5 ← M6: هەر دێڕێکی پەسەندکراو دەبێت بە Job Card */
    public function createFromEstimate(User $actor, Estimate $estimate): WorkOrder
    {
        $this->authorize($actor, 'workorders.manage');

        if (! in_array($estimate->status, ['approved', 'partially_approved'], true)) {
            throw new DomainException('سەرەتا کڕیار دەبێت خەمڵاندنەکە پەسەند بکات.');
        }
        if ($existing = WorkOrder::where('estimate_id', $estimate->id)->first()) {
            throw new DomainException(__('فەرمانی کار پێشتر دروستکراوە: :no', ['no' => $existing->wo_number]));
        }

        $estimate->load(['lines.inspectionItem', 'vehicle', 'inspection']);
        $approved = $estimate->lines->where('approval_status', 'approved');

        return DB::transaction(function () use ($actor, $estimate, $approved) {
            $wo = WorkOrder::create([
                'wo_number' => 'TMP-'.uniqid(),
                'branch_id' => $estimate->branch_id ?? $actor->branch_id,
                'estimate_id' => $estimate->id,
                'inspection_id' => $estimate->inspection_id,
                'customer_id' => $estimate->customer_id,
                'vehicle_id' => $estimate->vehicle_id,
                'advisor_id' => $actor->id,
                'mileage_in' => $estimate->inspection?->odometer_reading ?? $estimate->vehicle?->current_mileage,
                'status' => 'open',
                'diagnosis' => $estimate->notes,
            ]);
            $wo->update(['wo_number' => sprintf('WO-%05d', $wo->id)]);

            foreach ($approved->values() as $i => $line) {
                $note = $line->inspectionItem?->notes;
                $wo->jobCards()->create([
                    'estimate_line_id' => $line->id,
                    'service_id' => $line->service_id,
                    'sort_order' => $i,
                    'title' => $line->description,
                    'instructions' => trim(implode("\n", array_filter([
                        $line->priority === 'urgent' ? '🔴 '.__('پێویستە ئێستا') : null,
                        $note ? '🔍 '.__('پشکنین').': '.$note : null,
                        $estimate->notes ? '👨‍💼 '.$estimate->notes : null,
                    ]))) ?: null,
                    'flat_rate_hours' => $line->estimated_hours ?? $line->service?->standard_hours ?? 1,
                    'status' => 'pending',
                ]);
            }

            $this->audit->record($actor, 'work_order.created', $wo, [], ['estimate' => $estimate->estimate_number, 'jobs' => $approved->count()]);

            return $wo->load('jobCards');
        });
    }

    /** ➕ کاری زیادە (بەبێ خەمڵاندن) */
    public function addJob(User $actor, WorkOrder $wo, string $title, float $hours, ?string $instructions = null): JobCard
    {
        $this->authorize($actor, 'workorders.manage');
        $this->ensureOpen($wo);

        return $wo->jobCards()->create([
            'title' => $title, 'flat_rate_hours' => max(0.1, $hours), 'instructions' => $instructions,
            'sort_order' => (int) $wo->jobCards()->max('sort_order') + 1, 'status' => 'pending',
        ]);
    }

    public function assign(User $actor, JobCard $job, ?int $technicianId): void
    {
        $this->authorize($actor, 'workorders.manage');
        $this->ensureOpen($job->workOrder);
        if ($job->status === 'in_progress') {
            throw new DomainException('ناتوانرێت وەستا بگۆڕدرێت لە کاتی کارکردندا. سەرەتا بیوەستێنە.');
        }
        if ($technicianId && ! User::whereKey($technicianId)->whereHas('role', fn ($q) => $q->where('name', 'technician'))->exists()) {
            throw new DomainException('ئەم کەسە وەستا نییە.');
        }

        $job->update(['technician_id' => $technicianId]);
        $this->audit->record($actor, 'job_card.assigned', $job, [], ['technician_id' => $technicianId]);
    }

    // ------------------------------------------------------------------ ⏱️ کاتی کار (تابلێتی وەستا)

    /** ▶️ دەستپێکردن یان بەردەوامبوون */
    public function start(User $tech, JobCard $job): void
    {
        $this->authorizeWorker($tech, $job);
        $this->ensureOpen($job->workOrder);
        if (! in_array($job->status, ['pending', 'paused'], true)) {
            throw new DomainException('ئەم کارە ناتوانرێت دەستپێبکرێت.');
        }

        // وەستا لە یەک کاتدا تەنها یەک کار دەکات
        $running = JobCard::where('technician_id', $tech->id)->where('status', 'in_progress')->where('id', '!=', $job->id)->first();
        if ($running) {
            throw new DomainException(__('سەرەتا کاری «:title» بوەستێنە یان تەواوی بکە.', ['title' => $running->title]));
        }

        DB::transaction(function () use ($tech, $job) {
            $job->update(['status' => 'in_progress', 'technician_id' => $job->technician_id ?? $tech->id, 'started_at' => $job->started_at ?? now()]);
            JobTimeLog::create(['job_card_id' => $job->id, 'technician_id' => $tech->id, 'started_at' => now()]);

            $wo = $job->workOrder;
            if ($wo->status === 'open') {
                $wo->update(['status' => 'in_progress', 'started_at' => now()]);
            }
        });
    }

    /** ⏸️ وەستاندن، بە هۆکار */
    public function pause(User $tech, JobCard $job, string $reason, ?string $note = null): void
    {
        $this->authorizeWorker($tech, $job);
        if ($job->status !== 'in_progress') {
            throw new DomainException('ئەم کارە لە کاردا نییە.');
        }
        if (! array_key_exists($reason, JobCard::PAUSE_REASONS)) {
            throw new DomainException('هۆکاری وەستاندن هەڵبژێرە.');
        }

        DB::transaction(function () use ($job, $reason, $note) {
            $this->closeLog($job, $reason, $note);
            $job->update(['status' => 'paused']);
        });
    }

    /** ✅ تەواوکردن. ئەگەر هەموو کارەکان تەواو بوون ← چاوەڕێی QC */
    public function finish(User $tech, JobCard $job, ?string $note = null): void
    {
        $this->authorizeWorker($tech, $job);
        if (! in_array($job->status, ['in_progress', 'paused'], true)) {
            throw new DomainException('سەرەتا کارەکە دەستپێبکە.');
        }

        DB::transaction(function () use ($job, $note) {
            if ($job->status === 'in_progress') {
                $this->closeLog($job, null, $note);
            }
            $job->update(['status' => 'done', 'completed_at' => now()]);

            $wo = $job->workOrder()->first();
            if ($wo->jobCards()->where('status', '!=', 'done')->doesntExist()) {
                $wo->update(['status' => 'qc']);
            }
        });
    }

    private function closeLog(JobCard $job, ?string $reason, ?string $note): void
    {
        $log = $job->openLog()->first();
        if (! $log) {
            return;
        }
        $minutes = max(1, (int) $log->started_at->diffInMinutes(now()));
        $log->update(['ended_at' => now(), 'duration_minutes' => $minutes, 'pause_reason' => $reason, 'notes' => $note]);
        $job->increment('actual_minutes', $minutes);
    }

    // ------------------------------------------------------------------ 🔗 پارچە (M6 ↔ M7)

    /** پارچەیەک بەکاردێت ← لە کۆگا کەم دەبێتەوە */
    public function usePart(User $actor, JobCard $job, Part $part, float $qty, ?Warehouse $warehouse = null): JobCardPart
    {
        if (! $actor->hasPermission('workorders.manage') && $job->technician_id !== $actor->id) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
        $this->ensureOpen($job->workOrder);
        $warehouse ??= $this->inventory->defaultWarehouse($job->workOrder->branch_id);

        return DB::transaction(function () use ($actor, $job, $part, $qty, $warehouse) {
            $this->inventory->issue($actor, $part, $warehouse, $qty, 'JobCard', $job->id, $job->workOrder->wo_number);

            return $job->parts()->create([
                'part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'quantity' => $qty,
                'unit_price' => $part->selling_price, 'issued_by' => $actor->id,
            ]);
        });
    }

    // ------------------------------------------------------------------ ✅ QC و ڕادەستکردن

    /**
     * ✅ پشکنینی کوالیتی: $items = ['road_test' => true, 'clean' => false, ...]
     * هەموو ✓ ← ئامادەیە + 🔔 ئاگاداری کڕیار · هەر ✗ ← دەگەڕێتەوە بۆ وەستا
     */
    public function submitQc(User $actor, WorkOrder $wo, array $items, ?string $findings = null): QcCheck
    {
        $this->authorize($actor, 'qc.perform');
        if ($wo->status !== 'qc') {
            throw new DomainException('هێشتا هەموو کارەکان تەواو نەبوون.');
        }

        $checked = collect(QcCheck::CHECKLIST)->mapWithKeys(fn ($label, $key) => [$key => (bool) ($items[$key] ?? false)])->all();
        $passed = ! in_array(false, $checked, true);
        if (! $passed && trim((string) $findings) === '') {
            throw new DomainException('بنووسە چی کێشەیەک هەیە بۆ ئەوەی وەستا بیزانێت.');
        }

        return DB::transaction(function () use ($actor, $wo, $checked, $passed, $findings) {
            $qc = $wo->qcChecks()->create([
                'inspector_id' => $actor->id, 'road_test_done' => $checked['road_test'], 'passed' => $passed,
                'items' => $checked, 'findings' => $findings, 'checked_at' => now(),
            ]);

            if ($passed) {
                $wo->update(['status' => 'ready', 'ready_at' => now()]);
                CustomerNotification::create([
                    'customer_id' => $wo->customer_id, 'user_id' => $actor->id, 'channel' => 'system',
                    'type' => 'work_order', 'ref_id' => $wo->id,
                    'title' => 'ئۆتۆمبێلەکەت ئامادەیە ✅',
                    'body' => "{$wo->vehicle?->plate_number}: ".__('چاککردنەوە تەواو بوو و پشکنینی کوالیتی تێپەڕی. دەتوانیت وەریبگریتەوە.'),
                    'status' => 'sent', 'sent_at' => now(),
                ]);
            } else {
                $wo->update(['status' => 'in_progress']); // 🔁 دەگەڕێتەوە بۆ وەستا
            }

            $this->audit->record($actor, 'work_order.qc', $wo, [], ['passed' => $passed]);

            return $qc;
        });
    }

    /** 🔁 کارێک دووبارە دەکرێتەوە (دوای QC ی شکستخواردوو) */
    public function reopenJob(User $actor, JobCard $job): void
    {
        $this->authorize($actor, 'workorders.manage');
        $this->ensureOpen($job->workOrder);
        if ($job->status !== 'done') {
            throw new DomainException('ئەم کارە هێشتا تەواو نەبووە.');
        }
        $job->update(['status' => 'paused', 'completed_at' => null]);
        $job->workOrder->update(['status' => 'in_progress']);
    }

    /** 🚗 ڕادەستکردنەوە بە کڕیار */
    public function deliver(User $actor, WorkOrder $wo): void
    {
        $this->authorize($actor, 'workorders.manage');
        if ($wo->status !== 'ready') {
            throw new DomainException('ئۆتۆمبێلەکە هێشتا ئامادە نییە (QC تێنەپەڕیوە).');
        }
        $wo->update(['status' => 'delivered', 'delivered_at' => now(), 'closed_at' => now()]);
        $this->audit->record($actor, 'work_order.delivered', $wo);
    }

    // ------------------------------------------------------------------ 📊 ڕاپۆرت

    /**
     * 🏆 کارایی وەستاکان لە ماوەیەکدا (تەنها کارە تەواوبووەکان)
     * ⬅️ [technician, jobs, flat_hours, actual_hours, efficiency]
     */
    public function efficiencyReport(\DateTimeInterface $from, \DateTimeInterface $to): Collection
    {
        return JobCard::with('technician')
            ->where('status', 'done')
            ->whereNotNull('technician_id')
            ->whereBetween('completed_at', [$from, $to])
            ->get()
            ->groupBy('technician_id')
            ->map(function (Collection $jobs) {
                $flat = (float) $jobs->sum('flat_rate_hours');
                $minutes = (int) $jobs->sum('actual_minutes');

                return [
                    'technician' => $jobs->first()->technician,
                    'jobs' => $jobs->count(),
                    'flat_hours' => $flat,
                    'actual_hours' => round($minutes / 60, 2),
                    // بە خولەک حساب دەکرێت، نەک کاتژمێری خڕکراوە (وردتر)
                    'efficiency' => $minutes > 0 ? (int) round($flat * 60 / $minutes * 100) : null,
                ];
            })
            ->sortByDesc('efficiency')
            ->values();
    }

    // ------------------------------------------------------------------

    private function ensureOpen(WorkOrder $wo): void
    {
        if (in_array($wo->status, ['delivered', 'cancelled'], true)) {
            throw new DomainException('ئەم فەرمانی کارە داخراوە.');
        }
    }

    private function authorizeWorker(User $tech, JobCard $job): void
    {
        if (! $tech->hasPermission('jobs.work')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
        if ($job->technician_id !== null && $job->technician_id !== $tech->id) {
            throw new AuthorizationException('ئەم کارە بۆ وەستایەکی ترە.');
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
