<?php

namespace Tests\Support;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\QcCheck;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\EstimateService;
use App\Services\SalesService;
use App\Services\WorkOrderService;

/** یارمەتیدەری تاقیکردنەوە: کارمەند + فەرمانی کاری تەواوبوو (خەمڵاندن ← کار ← QC ← پسوولە) */
trait BuildsWorkshopJobs
{
    protected Branch $branch;

    protected function makeBranch(): Branch
    {
        return $this->branch = Branch::create(['name' => 'هەولێر', 'code' => 'EBL', 'is_active' => true]);
    }

    protected function staff(string $role, string $email): User
    {
        $u = User::create(['name' => $role.' '.$email, 'email' => $email, 'password' => 'password123', 'status' => 'active', 'branch_id' => $this->branch->id]);
        $u->forceFill(['role_id' => Role::where('name', $role)->value('id')])->save();

        return $u;
    }

    /**
     * @param  array<int, array{0: string, 1: float, 2?: array}>  $lines  [[وەسف, نرخ, [service_id/part_id...]], ...]
     * ⬅️ [WorkOrder, Invoice|null]
     */
    protected function finishedJob(User $advisor, User $tech, Vehicle $vehicle, array $lines, bool $invoice = true, ?int $mileage = null): array
    {
        $es = app(EstimateService::class);
        $e = $es->create($advisor, $vehicle);
        foreach ($lines as $l) {
            $line = $es->saveLine($advisor, $e, ['description' => $l[0], 'unit_price' => $l[1], 'estimated_hours' => 1]);
            if (! empty($l[2])) {
                $line->forceFill($l[2])->save();
            }
        }
        $es->send($advisor, $e->fresh(), 'app');
        $e = $es->decide($e->fresh(), $e->fresh()->lines->mapWithKeys(fn ($x) => [$x->id => 'approved'])->all());

        $wos = app(WorkOrderService::class);
        $wo = $wos->createFromEstimate($advisor, $e);
        if ($mileage) {
            $wo->update(['mileage_in' => $mileage]);
        }
        foreach ($wo->jobCards as $job) {
            $wos->assign($advisor, $job, $tech->id);
            $wos->start($tech, $job->fresh());
            $wos->finish($tech, $job->fresh());
        }
        $wos->submitQc($advisor, $wo->fresh(), array_fill_keys(array_keys(QcCheck::CHECKLIST), true));

        return [$wo->fresh(), $invoice ? app(SalesService::class)->invoiceFromWorkOrder($advisor, $wo->fresh()) : null];
    }
}
