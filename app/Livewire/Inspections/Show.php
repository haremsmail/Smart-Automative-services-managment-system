<?php

namespace App\Livewire\Inspections;

use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionMedia;
use App\Models\User;
use App\Services\AiDamageAnalyzer;
use App\Services\EstimateService;
use App\Services\InspectionService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * 📋 پەڕەی پشکنین (بۆ تابلێت دیزاین کراوە):
 * هەر خاڵێک: 🟢🟡🔴 + تێبینی + 📸 وێنە/🎥 ڤیدیۆ + 🤖 AI
 */
#[Layout('components.layouts.app')]
#[Title('پشکنین')]
class Show extends Component
{
    use WithFileUploads;

    /** 🔒 وێبگەڕ ناتوانێت بیگۆڕێت (پاراستن لە دەستکاریکردن) */

    #[Locked]

    public int $inspectionId;

    /** @var array<int, string> تێبینی هەر خاڵێک */
    public array $notes = [];

    /** @var array<int, mixed> فایلی هەر خاڵێک */
    public array $uploads = [];

    public string $summary = '';

    public ?string $reportUrl = null;

    public function mount(Inspection $inspection): void
    {
        $this->authorize('inspections.view');
        $this->inspectionId = $inspection->id;
        $this->summary = (string) $inspection->summary;
        $this->notes = $inspection->items()->pluck('notes', 'id')->map(fn ($n) => (string) $n)->all();
        $this->reportUrl = $inspection->public_token ? route('report.show', $inspection->public_token) : null;
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function inspection(): Inspection
    {
        return Inspection::findOrFail($this->inspectionId);
    }

    private function item(int $id): InspectionItem
    {
        return InspectionItem::where('inspection_id', $this->inspectionId)->findOrFail($id);
    }

    private function run(callable $action, ?string $ok = null): void
    {
        try {
            $action();
            if ($ok) {
                $this->dispatch('flash', message: $ok, type: 'ok');
            }
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: $e->getMessage(), type: 'error');
        }
    }

    public function setCondition(int $itemId, string $condition, InspectionService $s): void
    {
        $this->run(fn () => $s->setCondition($this->me(), $this->item($itemId), $condition, $this->notes[$itemId] ?? null ?: null));
    }

    public function saveNote(int $itemId, InspectionService $s): void
    {
        $item = $this->item($itemId);
        if ($item->condition === 'pending') {
            return; // تێبینی لەگەڵ دۆخ هەڵدەگیرێت
        }
        $this->run(fn () => $s->setCondition($this->me(), $item, $item->condition, $this->notes[$itemId] ?: null, $item->measured_value));
    }

    /** 📸 کاتێک فایل هەڵبژێردرا ← ڕاستەوخۆ هەڵدەگیرێت */
    public function updatedUploads($value, $key): void
    {
        $this->validate(
            ["uploads.$key" => 'file|mimes:jpg,jpeg,png,webp,mp4,mov,webm|max:51200'],
            ["uploads.$key.mimes" => 'تەنها وێنە (JPG/PNG/WEBP) یان ڤیدیۆ (MP4/MOV).', "uploads.$key.max" => 'فایلەکە زۆر گەورەیە (زۆرترین 50MB).'],
        );

        $s = app(InspectionService::class);
        $this->run(fn () => $s->addMedia($this->me(), $this->item((int) $key), $this->uploads[$key]), 'فایل زیادکرا 📸');
        unset($this->uploads[$key]);
    }

    public function analyze(int $mediaId, AiDamageAnalyzer $ai): void
    {
        $this->authorize('inspections.perform');
        $media = InspectionMedia::whereHas('inspectionItem', fn ($q) => $q->where('inspection_id', $this->inspectionId))->findOrFail($mediaId);

        $result = $ai->analyze($media);
        $this->dispatch('flash', message: $result->ai_status === 'done' ? '🤖 AI وێنەکەی شیکردەوە' : ($result->ai_result['summary'] ?? 'AI شکستی هێنا'), type: $result->ai_status === 'done' ? 'ok' : 'error');
    }

    public function deleteMedia(int $mediaId, InspectionService $s): void
    {
        $media = InspectionMedia::whereHas('inspectionItem', fn ($q) => $q->where('inspection_id', $this->inspectionId))->findOrFail($mediaId);
        $this->run(fn () => $s->deleteMedia($this->me(), $media), 'سڕایەوە');
    }

    public function complete(InspectionService $s): void
    {
        $this->run(fn () => $s->complete($this->me(), $this->inspection(), $this->summary ?: null), 'پشکنین تەواو بوو ✅');
    }

    /** 📤 ناردنی ڕاپۆرت: 'app' ← ئەپی کڕیار · 'whatsapp' ← ئەپ + WhatsApp */
    public function send(InspectionService $s, string $channel = 'app'): void
    {
        $this->run(function () use ($s, $channel) {
            $inspection = $this->inspection();
            $this->reportUrl = $s->send($this->me(), $inspection, $channel);

            if ($channel === 'whatsapp') {
                $link = $s->whatsappLink($inspection->fresh('customer', 'vehicle'), $this->reportUrl);
                if (! $link) {
                    throw new DomainException('ئەم کڕیارە ژمارەی تەلەفۆنی نییە.');
                }
                $this->dispatch('open-link', url: $link); // WhatsApp لە تابێکی نوێ
            }
        }, $channel === 'app' ? '📱 نێردرا بۆ ئەپی کڕیار' : '💬 WhatsApp ئامادەیە: Send دابگرە');
    }

    public function createEstimate(EstimateService $s)
    {
        try {
            $estimate = $s->createFromInspection($this->me(), $this->inspection());
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: $e->getMessage(), type: 'error');

            return null;
        }

        return $this->redirectRoute('estimates.show', $estimate);
    }

    public function render(AiDamageAnalyzer $ai)
    {
        $inspection = Inspection::with(['vehicle', 'customer', 'inspector', 'items.media', 'estimates'])->findOrFail($this->inspectionId);

        return view('livewire.inspections.show', [
            'i' => $inspection,
            'groups' => $inspection->items->groupBy('category'),
            'counts' => $inspection->counts(),
            'aiReady' => $ai->isConfigured(),
            'whatsapp' => $this->reportUrl ? app(InspectionService::class)->whatsappLink($inspection, $this->reportUrl) : null,
            // 📱 کڕیار ئەپی هەیە؟ (هەژماری ئەپ = user_id)
            'hasApp' => $inspection->customer?->user_id !== null,
        ])->title($inspection->reference ?? 'پشکنین');
    }
}
