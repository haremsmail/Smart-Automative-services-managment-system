<?php

namespace App\Livewire\Workshop;

use App\Models\JobCard;
use App\Models\User;
use App\Services\TechnicianCopilot;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🧑‍🔧 تابلێتی وەستا: کارەکانم
 * ▶️ دەستپێکردن · ⏸️ وەستاندن (بە هۆکار) · ✅ تەواوکردن · 🤖 یاریدەدەری AI
 */
#[Layout('components.layouts.app')]
#[Title('کارەکانم')]
class MyTasks extends Component
{
    public ?int $pausing = null;
    public string $pauseReason = 'part';

    public ?int $chatJob = null;
    public string $question = '';

    public function mount(): void
    {
        $this->authorize('jobs.work');
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    /** تەنها کارەکانی خۆم، یان ئەوانەی هێشتا وەستایان نییە */
    private function job(int $id): JobCard
    {
        return JobCard::where(fn ($q) => $q->where('technician_id', $this->me()->id)->orWhereNull('technician_id'))->findOrFail($id);
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            $this->dispatch('flash', message: __($ok), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function start(int $id, WorkOrderService $s): void
    {
        $this->run(fn () => $s->start($this->me(), $this->job($id)), '▶️ دەستت پێکرد');
    }

    public function askPause(int $id): void
    {
        $this->pausing = $id;
        $this->pauseReason = 'part';
    }

    public function pause(WorkOrderService $s): void
    {
        $this->run(function () use ($s) {
            $s->pause($this->me(), $this->job((int) $this->pausing), $this->pauseReason);
            $this->pausing = null;
        }, '⏸️ وەستێنرا');
    }

    public function finish(int $id, WorkOrderService $s): void
    {
        $this->run(fn () => $s->finish($this->me(), $this->job($id)), '✅ کارەکە تەواو بوو');
    }

    public function openChat(int $id): void
    {
        $this->chatJob = $this->chatJob === $id ? null : $id;
        $this->question = '';
    }

    public function ask(TechnicianCopilot $copilot): void
    {
        $this->validate(['question' => 'required|string|max:2000'], ['question.required' => __('پرسیارێک بنووسە.')]);
        $this->run(function () use ($copilot) {
            $copilot->ask($this->me(), $this->job((int) $this->chatJob), $this->question);
            $this->question = '';
        }, '🤖 وەڵام گەیشت');
    }

    public function render(TechnicianCopilot $copilot)
    {
        $jobs = JobCard::with(['workOrder.vehicle', 'workOrder.customer', 'openLog', 'parts.part', 'copilotMessages'])
            ->where('technician_id', $this->me()->id)
            ->whereIn('status', ['pending', 'in_progress', 'paused'])
            ->whereHas('workOrder', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->get();

        return view('livewire.workshop.my-tasks', [
            'jobs' => $jobs,
            'doneToday' => JobCard::where('technician_id', $this->me()->id)->where('status', 'done')->whereDate('completed_at', today())->get(),
            'aiReady' => $copilot->isConfigured(),
        ]);
    }
}
