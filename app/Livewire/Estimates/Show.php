<?php

namespace App\Livewire\Estimates;

use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Models\User;
use App\Services\EstimateService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 👨‍💼 تێبینی ڕاوێژکار (Advisor Notes): خەمڵاندنی تێچوو و کات بۆ هەر کارێک
 * ← 📤 ناردن بە WhatsApp / SMS / ئەپ ← بینینی بڕیاری کڕیار
 */
#[Layout('components.layouts.app')]
#[Title('خەمڵاندن')]
class Show extends Component
{
    /** 🔒 وێبگەڕ ناتوانێت بیگۆڕێت (پاراستن لە دەستکاریکردن) */
    #[Locked]
    public int $estimateId;

    /** @var array<int, array> دێڕەکان بۆ دەستکاریکردن */
    public array $rows = [];

    /** دێڕی نوێ */
    public array $new = ['description' => '', 'line_type' => 'labor', 'quantity' => 1, 'unit_price' => null, 'estimated_hours' => null, 'priority' => 'recommended'];

    public string $notes = '';

    public ?string $approvalUrl = null;

    public ?string $sendLink = null;

    public function mount(Estimate $estimate): void
    {
        $this->authorize('estimates.view');
        $this->estimateId = $estimate->id;
        $this->notes = (string) $estimate->notes;
        $this->approvalUrl = $estimate->public_token ? route('approval.show', $estimate->public_token) : null;
        $this->loadRows();
    }

    private function loadRows(): void
    {
        $this->rows = $this->estimate()->lines->mapWithKeys(fn (EstimateLine $l) => [$l->id => [
            'description' => $l->description,
            'line_type' => $l->line_type,
            'quantity' => (float) $l->quantity,
            'unit_price' => (float) $l->unit_price,
            'estimated_hours' => $l->estimated_hours !== null ? (float) $l->estimated_hours : null,
            'priority' => $l->priority,
        ]])->all();
    }

    private function estimate(): Estimate
    {
        return Estimate::with('lines')->findOrFail($this->estimateId);
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function run(callable $action, ?string $ok = null): bool
    {
        try {
            $action();
            if ($ok) {
                $this->dispatch('flash', message: $ok, type: 'ok');
            }

            return true;
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: $e->getMessage(), type: 'error');

            return false;
        }
    }

    private const LINE_RULES = [
        'description' => 'required|string|max:250',
        'line_type' => 'required|in:labor,part,service',
        'quantity' => 'required|numeric|min:0.01|max:9999',
        'unit_price' => 'required|numeric|min:0|max:999999999',
        'estimated_hours' => 'nullable|numeric|min:0|max:999',
        'priority' => 'required|in:urgent,recommended',
    ];

    public function addLine(EstimateService $s): void
    {
        $data = $this->validate(collect(self::LINE_RULES)->mapWithKeys(fn ($r, $k) => ["new.$k" => $r])->all())['new'];
        if ($this->run(fn () => $s->saveLine($this->me(), $this->estimate(), $data), 'زیادکرا')) {
            $this->new = ['description' => '', 'line_type' => 'labor', 'quantity' => 1, 'unit_price' => null, 'estimated_hours' => null, 'priority' => 'recommended'];
            $this->loadRows();
        }
    }

    public function saveLine(int $id, EstimateService $s): void
    {
        $this->persistRow($id, $s, 'پاشەکەوت کرا');
    }

    /** 💾 پاشەکەوتی خۆکار: هەر کاتێک خانەیەک دەگۆڕێت (نرخ، ژمارە، ...) دێڕەکە ڕاستەوخۆ پاشەکەوت دەبێت */
    public function updatedRows($value, string $key): void
    {
        $id = (int) explode('.', $key)[0];
        if (isset($this->rows[$id]) && $this->estimate()->isDraft()) {
            $this->persistRow($id, app(EstimateService::class));
        }
    }

    private function persistRow(int $id, EstimateService $s, ?string $ok = null): bool
    {
        $data = $this->validate(collect(self::LINE_RULES)->mapWithKeys(fn ($r, $k) => ["rows.$id.$k" => $r])->all())['rows'][$id];
        $estimate = $this->estimate();
        $line = $estimate->lines->firstWhere('id', $id) ?? abort(404);

        return $this->run(fn () => $s->saveLine($this->me(), $estimate, $data, $line), $ok);
    }

    public function removeLine(int $id, EstimateService $s): void
    {
        $estimate = $this->estimate();
        $line = $estimate->lines->firstWhere('id', $id) ?? abort(404);
        if ($this->run(fn () => $s->removeLine($this->me(), $estimate, $line), 'سڕایەوە')) {
            $this->loadRows();
        }
    }

    public function saveNotes(EstimateService $s): void
    {
        $this->validate(['notes' => 'nullable|string|max:2000']);
        $this->run(fn () => $s->updateNotes($this->me(), $this->estimate(), $this->notes ?: null), 'تێبینی پاشەکەوت کرا');
    }

    public function send(string $channel, EstimateService $s): void
    {
        // پێش ناردن، هەموو دێڕەکان پاشەکەوت دەکرێن (بۆ ئەوەی نرخێک لە بیر نەچێت)
        foreach ($this->estimate()->isDraft() ? array_keys($this->rows) : [] as $id) {
            if (! $this->persistRow((int) $id, $s)) {
                return;
            }
        }
        $this->run(function () use ($channel, $s) {
            $result = $s->send($this->me(), $this->estimate(), $channel);
            $this->approvalUrl = $result['url'];
            $this->sendLink = $result['link'];
            if ($result['link']) {
                $this->dispatch('open-link', url: $result['link']); // WhatsApp / SMS لە تابێکی نوێ دەکرێتەوە
            }
        }, $channel === 'app' ? 'نێردرا بۆ ئەپی کڕیار 📱' : 'ئامادەیە: نامەکە بنێرە 📤');
    }

    /** 🔗 M5 ← M6: لە خەمڵاندنی پەسەندکراوەوە فەرمانی کار دروست دەکات */
    public function createWorkOrder(\App\Services\WorkOrderService $s)
    {
        try {
            $wo = $s->createFromEstimate($this->me(), $this->estimate());
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');

            return null;
        }

        return $this->redirectRoute('work-orders.show', $wo);
    }

    public function render()
    {
        $e = Estimate::with(['lines.inspectionItem', 'vehicle', 'customer', 'creator', 'inspection'])->findOrFail($this->estimateId);

        return view('livewire.estimates.show', ['e' => $e])->title($e->estimate_number);
    }
}
