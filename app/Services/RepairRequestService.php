<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\RepairRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Geo;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 🚨 داواکاری چاککردنەوە (فریاکەوتنی ڕێگا):
 * کڕیار لە ئەپەوە دەنێرێت ← نزیکترین لق دەدۆزرێتەوە ← ڕاوێژکار وەستا دەنێرێت (AI یارمەتی دەدات)
 * ← وەستا دەگات ← چاک دەکرێت یان ڕادەکێشرێت بۆ گەراج.
 */
class RepairRequestService
{
    public function __construct(
        private SchedulingService $scheduling,
        private AuditService $audit,
    ) {}

    // ------------------------------------------------------------------ لای کڕیار

    /**
     * $data: vehicle_id, issue_type, description?, latitude, longitude, location_note?
     */
    public function create(User $account, Customer $customer, array $data): RepairRequest
    {
        $vehicle = Vehicle::where('customer_id', $customer->id)->findOrFail($data['vehicle_id']);

        if ($customer->repairRequests()->open()->where('vehicle_id', $vehicle->id)->exists()) {
            throw new DomainException('بۆ ئەم ئۆتۆمبێلە پێشتر داواکارییەکی کراوەت هەیە.');
        }
        if ($customer->repairRequests()->open()->count() >= 2) {
            throw new DomainException('زۆرترین ٢ داواکاری کراوە ڕێگەپێدراوە. تکایە چاوەڕێ بکە.');
        }

        [$branch, $distance] = $this->nearestBranch((float) $data['latitude'], (float) $data['longitude']);

        return DB::transaction(function () use ($account, $customer, $vehicle, $data, $branch, $distance) {
            $request = RepairRequest::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'branch_id' => $branch?->id,
                'issue_type' => $data['issue_type'],
                'description' => ($data['description'] ?? '') ?: null,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'location_note' => ($data['location_note'] ?? '') ?: null,
                'distance_km' => $distance,
                'status' => 'pending',
            ]);
            $request->forceFill(['reference' => 'RR-'.str_pad((string) $request->id, 5, '0', STR_PAD_LEFT)])->save();

            $this->audit->record($account, 'repair_request.created', $request, [], [
                'reference' => $request->reference, 'issue' => $request->issue_type,
                'branch' => $branch?->name, 'distance_km' => $distance,
            ]);

            return $request;
        });
    }

    public function cancelByCustomer(User $account, RepairRequest $request, ?string $reason = null): void
    {
        if (! in_array($request->status, ['pending', 'accepted'], true)) {
            throw new DomainException('وەستا پێشتر نێردراوە. بۆ هەڵوەشاندنەوە پەیوەندی بە گەراجەوە بکە.');
        }

        $request->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason ?: 'هەڵوەشاندنەوە لەلایەن کڕیارەوە', 'closed_at' => now()])->save();
        $this->audit->record($account, 'repair_request.status', $request, ['status' => 'pending'], ['status' => 'cancelled', 'by' => 'customer']);
    }

    // ------------------------------------------------------------------ لای ستاف

    public function accept(User $actor, RepairRequest $request): void
    {
        $this->move($actor, $request, 'accepted', ['accepted_at' => now(), 'handled_by' => $actor->id]);
    }

    /** ناردنی وەستا. ئەگەر $technicianId = 'auto' ← باشترین وەستای ئێستا (AI) */
    public function dispatch(User $actor, RepairRequest $request, int|string $technicianId): void
    {
        $this->authorize($actor);

        $ranking = $this->rankTechnicians($request);
        $chosen = $technicianId === 'auto'
            ? $ranking->firstWhere('available', true)
            : $ranking->first(fn ($r) => $r['user']->id === (int) $technicianId);

        if (! $chosen) {
            throw new DomainException($technicianId === 'auto' ? 'ئێستا هیچ وەستایەکی بەردەست نییە.' : 'ئەم کەسە وەستای ئەم لقە نییە.');
        }
        if (! $chosen['available']) {
            throw new DomainException("{$chosen['user']->name} ئێستا بەردەست نییە (لە شەفتدا نییە یان کاری هەیە).");
        }

        $this->move($actor, $request, 'dispatched', [
            'technician_id' => $chosen['user']->id,
            'dispatched_at' => now(),
            'accepted_at' => $request->accepted_at ?? now(),
            'handled_by' => $request->handled_by ?? $actor->id,
        ], ['technician' => $chosen['user']->name, 'score' => $chosen['score']]);

        $this->notifyCustomer($actor, $request, '🚗 وەستا لە ڕێگادایە', 'وەستا '.explode(' ', trim($chosen['user']->name))[0].' بەرەو شوێنەکەت دێت. لە ئەپ شوێنەکەی ببینە.');
    }

    /** وەستا گەیشت. ڕاوێژکار یان خودی ئەو وەستایەی نێردراوە دەتوانێت دایبنێت. */
    public function markArrived(User $actor, RepairRequest $request): void
    {
        $this->move($actor, $request, 'arrived', ['arrived_at' => now()], allowAssignedTechnician: true);
        $this->notifyCustomer($actor, $request, '📍 وەستا گەیشت', 'وەستاکە گەیشتە شوێنی ئۆتۆمبێلەکەت.');
    }

    /** 🔔 ئاگادارکردنەوە بۆ ئەپی کڕیار (+ Push ئەگەر Firebase ڕێکخرابێت) */
    private function notifyCustomer(User $actor, RepairRequest $request, string $title, string $body): void
    {
        \App\Models\CustomerNotification::create([
            'customer_id' => $request->customer_id, 'user_id' => $actor->id, 'channel' => 'system',
            'type' => 'repair_request', 'ref_id' => $request->id,
            'title' => $title, 'body' => $body, 'status' => 'sent', 'sent_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ 📡 شوێنی ڕاستەوخۆی وەستا

    /**
     * تەلەفۆنی وەستا هەر چەند چرکەیەک شوێنی خۆی دەنێرێت.
     * تەنها ئەو وەستایەی نێردراوە، و تەنها کاتێک لە ڕێگادایە یان گەیشتووە.
     * (لە Audit تۆمار ناکرێت، چونکە هەر ١٠ چرکە جارێک دێت.)
     */
    public function updateTechnicianLocation(User $actor, RepairRequest $request, float $lat, float $lng): void
    {
        if ($request->technician_id !== $actor->id) {
            throw new AuthorizationException('تەنها ئەو وەستایەی نێردراوە دەتوانێت شوێنی خۆی بنێرێت.');
        }
        if (! $request->isTracking()) {
            throw new DomainException('ئەم داواکارییە ئێستا بەدواداچوونی شوێنی نییە.');
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new DomainException('شوێنی GPS هەڵەیە.');
        }

        $request->forceFill([
            'technician_latitude' => $lat,
            'technician_longitude' => $lng,
            'technician_location_at' => now(),
        ])->save();
    }

    /** کارە کراوەکانی وەستا (ئەوانەی بۆی نێردراون و هێشتا تەواو نەبوون) */
    public function activeJobsFor(User $technician): Collection
    {
        return RepairRequest::with(['customer', 'vehicle', 'branch'])
            ->where('technician_id', $technician->id)
            ->whereIn('status', RepairRequest::TRACKING)
            ->orderBy('dispatched_at')
            ->get();
    }

    /** کۆتایی: resolved (لە شوێنی خۆی چاککرا) یان towed (ڕاکێشرا بۆ گەراج) */
    public function close(User $actor, RepairRequest $request, string $outcome, ?string $notes = null): void
    {
        if (! in_array($outcome, ['resolved', 'towed'], true)) {
            throw new DomainException('ئەنجامی نەناسراو.');
        }

        $this->move($actor, $request, $outcome, ['closed_at' => now(), 'resolution_notes' => $notes], ['notes' => $notes]);
    }

    public function reject(User $actor, RepairRequest $request, ?string $reason): void
    {
        $this->move($actor, $request, 'rejected', ['closed_at' => now(), 'cancel_reason' => $reason, 'handled_by' => $actor->id], ['reason' => $reason]);
    }

    /**
     * 🤖 AI Dispatch بۆ ئێستا: هەمان خاڵدانی مۆدیوڵی ٣ (شارەزایی، شەفت، بارکار، لق)
     * بۆ کاتی ئێستا تا یەک کاتژمێر.
     */
    public function rankTechnicians(RepairRequest $request): Collection
    {
        $skill = $request->requiredSkill();
        $start = now()->second(0);

        return $this->scheduling->rankTechnicians($request->branch_id, $start, $start->copy()->addHour(), $skill ? [$skill] : []);
    }

    /** نزیکترین لقی چالاک کە شوێنی (lat/lng) ی هەیە. @return array{0: ?Branch, 1: ?float} */
    public function nearestBranch(float $lat, float $lng): array
    {
        $branches = Branch::where('is_active', true)->get();
        $located = $branches->filter->hasLocation();

        if ($located->isEmpty()) {
            return [$branches->sortBy('id')->first(), null]; // هیچ لقێک شوێنی نییە ← یەکەم لق
        }

        $nearest = $located
            ->map(fn ($b) => ['branch' => $b, 'km' => Geo::distanceKm($lat, $lng, $b->latitude, $b->longitude)])
            ->sortBy('km')
            ->first();

        return [$nearest['branch'], $nearest['km']];
    }

    // ------------------------------------------------------------------

    private function move(User $actor, RepairRequest $request, string $status, array $changes = [], array $extra = [], bool $allowAssignedTechnician = false): void
    {
        $isAssignedTechnician = $allowAssignedTechnician && $request->technician_id !== null && $request->technician_id === $actor->id;
        if (! $isAssignedTechnician) {
            $this->authorize($actor);
        }

        if (! $request->canMoveTo($status)) {
            throw new DomainException('ناتوانرێت لە «'.$request->statusLabel().'» بگۆڕدرێت بۆ «'.RepairRequest::STATUSES[$status].'».');
        }

        $old = $request->status;
        $request->forceFill(['status' => $status] + $changes)->save();
        $this->audit->record($actor, 'repair_request.status', $request, ['status' => $old], array_filter(['status' => $status] + $extra, fn ($v) => $v !== null));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission('repair_requests.manage')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
