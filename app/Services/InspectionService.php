<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CustomerNotification;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionMedia;
use App\Models\InspectionTemplate;
use App\Models\User;
use App\Models\Vehicle;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M4 🔍 پشکنینی دیجیتاڵی (MPI)
 * دەستپێکردن ← هەر خاڵێک 🟢🟡🔴 + وێنە/ڤیدیۆ (+ 🤖 AI) ← تەواوکردن ← ناردنی ڕاپۆرت بۆ کڕیار
 */
class InspectionService
{
    /** لیستی پشکنینی ستاندارد (٢٢ خاڵ). ئەگەر هیچ قاڵبێک نەبوو، ئەمە دروست دەکرێت. */
    public const DEFAULT_TEMPLATE = [
        'ژێر بۆنێت' => ['ڕۆنی بزوێنەر', 'ئاوی ڕادیاتەر (Coolant)', 'ڕۆنی بریک', 'ڕۆنی سوکان', 'باتری و تەرمیناڵ', 'قایش (Belts)', 'بۆری و لاستیکەکان (Hoses)', 'فلتەری هەوا'],
        'تایە و بریک' => ['تایەی پێشەوەی ڕاست', 'تایەی پێشەوەی چەپ', 'تایەی دواوەی ڕاست', 'تایەی دواوەی چەپ', 'پاتی بریکی پێشەوە', 'پاتی بریکی دواوە'],
        'ڕووناکی و شووشە' => ['گڵۆپی پێشەوە', 'گڵۆپی دواوە و بریک', 'سیگناڵەکان', 'مەسحەی شووشە'],
        'جەستە و ژێرەوە' => ['جەستەی ئۆتۆمبێل (ڕووشان و لێدان)', 'شووشەی پێشەوە', 'ئەگزۆز', 'ئەمۆرتیسەر'],
    ];

    public function __construct(private AuditService $audit) {}

    public function defaultTemplate(): InspectionTemplate
    {
        $template = InspectionTemplate::where('is_active', true)->with('items')->orderBy('id')->first();
        if ($template) {
            return $template;
        }

        return DB::transaction(function () {
            $template = InspectionTemplate::create(['name' => 'پشکنینی گشتی (MPI) ٢٢ خاڵ', 'description' => 'پشکنینی ستاندارد بۆ هەموو ئۆتۆمبێلێک', 'is_active' => true]);
            $order = 0;
            foreach (self::DEFAULT_TEMPLATE as $category => $names) {
                foreach ($names as $name) {
                    $template->items()->create(['category' => $category, 'item_name' => $name, 'order' => ++$order]);
                }
            }

            return $template->load('items');
        });
    }

    // ------------------------------------------------------------------ دەستپێکردن

    public function start(User $actor, Vehicle $vehicle, ?int $odometer = null, ?Appointment $appointment = null, ?InspectionTemplate $template = null): Inspection
    {
        $this->authorize($actor, 'inspections.perform');
        $template ??= $this->defaultTemplate();

        return DB::transaction(function () use ($actor, $vehicle, $odometer, $appointment, $template) {
            $inspection = Inspection::create([
                'vehicle_id' => $vehicle->id,
                'customer_id' => $vehicle->customer_id,
                'branch_id' => $appointment?->branch_id ?? $actor->branch_id,
                'appointment_id' => $appointment?->id,
                'inspector_id' => $actor->id,
                'template_id' => $template->id,
                'odometer_reading' => $odometer,
                'status' => 'in_progress',
            ]);
            $inspection->forceFill(['reference' => sprintf('INS-%05d', $inspection->id)])->save();

            foreach ($template->items()->orderBy('order')->get() as $i => $t) {
                $inspection->items()->create([
                    'template_item_id' => $t->id,
                    'category' => $t->category,
                    'sort_order' => $i,
                    'name' => $t->item_name,
                    'condition' => 'pending',
                ]);
            }

            $this->audit->record($actor, 'inspection.started', $inspection, [], ['vehicle' => $vehicle->plate_number]);

            return $inspection;
        });
    }

    // ------------------------------------------------------------------ پشکنینی هەر خاڵێک

    public function setCondition(User $actor, InspectionItem $item, string $condition, ?string $notes = null, ?string $measured = null): void
    {
        $this->authorize($actor, 'inspections.perform');
        $this->ensureEditable($item->inspection);

        if (! array_key_exists($condition, InspectionItem::CONDITIONS) || $condition === 'pending') {
            throw new DomainException('دۆخی نەناسراو.');
        }

        $item->update(['condition' => $condition, 'notes' => $notes, 'measured_value' => $measured]);
    }

    /** 📸 وێنە یان 🎥 ڤیدیۆ بۆ خاڵێک */
    public function addMedia(User $actor, InspectionItem $item, UploadedFile $file, ?string $caption = null): InspectionMedia
    {
        $this->authorize($actor, 'inspections.perform');
        $this->ensureEditable($item->inspection);

        $type = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'photo';
        $path = $file->store("inspections/{$item->inspection_id}", 'local');

        return $item->media()->create(['media_type' => $type, 'file_path' => $path, 'caption' => $caption]);
    }

    public function deleteMedia(User $actor, InspectionMedia $media): void
    {
        $this->authorize($actor, 'inspections.perform');
        $this->ensureEditable($media->inspectionItem->inspection);

        Storage::disk('local')->delete($media->file_path);
        $media->delete();
    }

    // ------------------------------------------------------------------ تەواوکردن و ناردن

    public function complete(User $actor, Inspection $inspection, ?string $summary = null): void
    {
        $this->authorize($actor, 'inspections.perform');
        $this->ensureEditable($inspection);

        $pending = $inspection->items()->where('condition', 'pending')->count();
        if ($pending > 0) {
            throw new DomainException("هێشتا {$pending} خاڵ نەپشکنراوە.");
        }

        $inspection->forceFill([
            'status' => 'completed',
            'summary' => $summary,
            'health_score' => $this->healthScore($inspection),
            'completed_at' => now(),
        ])->save();

        $this->audit->record($actor, 'inspection.completed', $inspection, [], ['health_score' => $inspection->health_score]);
    }

    /**
     * 🧮 نمرەی تەندروستی ٠–١٠٠: 🟢 = ١٠٠، 🟡 = ٦٠، 🔴 = ١٠ (تێکڕا)
     */
    public function healthScore(Inspection $inspection): int
    {
        $weights = ['good' => 100, 'fair' => 60, 'poor' => 10];
        $items = $inspection->items()->whereIn('condition', array_keys($weights))->pluck('condition');

        return $items->isEmpty() ? 0 : (int) round($items->avg(fn ($c) => $weights[$c]));
    }

    /**
     * 📤 ڕاپۆرتی تەندروستی دەنێرێت بۆ کڕیار. $channel:
     *   app      ← لە ئەپی کڕیاردا وەک «ڕاپۆرتی نوێ» دەردەکەوێت
     *   whatsapp ← هەمان شت + نامەی WhatsApp ئامادە دەکرێت (ڕاوێژکار Send دادەگرێت)
     * ⬅️ لینکی ڕاپۆرت
     */
    public function send(User $actor, Inspection $inspection, string $channel = 'app'): string
    {
        $this->authorize($actor, 'inspections.send');
        if (! in_array($channel, ['app', 'whatsapp'], true)) {
            throw new DomainException('ڕێگای ناردن نەناسراوە.');
        }
        if ($inspection->status === 'in_progress') {
            throw new DomainException('سەرەتا پشکنینەکە تەواو بکە.');
        }

        $inspection->forceFill([
            'status' => 'sent',
            'public_token' => $inspection->public_token ?? Str::random(40),
            'sent_at' => now(),
            'viewed_at' => null, // 🔔 لە ئەپدا دووبارە وەک «نوێ» دەردەکەوێت
        ])->save();

        $url = route('report.show', $inspection->public_token);

        CustomerNotification::create([
            'customer_id' => $inspection->customer_id,
            'user_id' => $actor->id,
            'channel' => $channel === 'app' ? 'system' : 'whatsapp',
            'type' => 'inspection',
            'ref_id' => $inspection->id,
            'title' => 'ڕاپۆرتی تەندروستی ئۆتۆمبێلەکەت ئامادەیە 🔍',
            'body' => "{$inspection->vehicle?->plate_number}: نمرەی تەندروستی {$inspection->health_score}/100. {$url}",
            // WhatsApp: ڕاوێژکار خۆی Send دادەگرێت ← تا ئەو کاتە «queued»
            'status' => $channel === 'app' ? 'sent' : 'queued',
            'sent_at' => $channel === 'app' ? now() : null,
        ]);

        $this->audit->record($actor, 'inspection.sent', $inspection, [], ['via' => $channel]);

        return $url;
    }

    /** لینکی WhatsApp بە نامەی ئامادە (wa.me). null ئەگەر کڕیار ژمارەی نەبێت. */
    public function whatsappLink(Inspection $inspection, string $url): ?string
    {
        $customer = $inspection->customer;
        $phone = EstimateService::internationalPhone($customer?->whatsapp ?: $customer?->phone);
        if (! $phone) {
            return null;
        }

        $text = "سڵاو {$customer->full_name} 👋\n"
            ."گەراجی AutoMaster: ئۆتۆمبێلەکەت ({$inspection->vehicle?->plate_number}) پشکنرا.\n"
            ."🔍 نمرەی تەندروستی: {$inspection->health_score}/100\n"
            ."ڕاپۆرتی تەواو و وێنەکان:\n{$url}";

        return "https://wa.me/{$phone}?text=".rawurlencode($text);
    }

    public function markViewed(Inspection $inspection): void
    {
        if ($inspection->viewed_at === null) {
            $inspection->forceFill(['viewed_at' => now()])->save();
        }
    }

    // ------------------------------------------------------------------

    private function ensureEditable(Inspection $inspection): void
    {
        if (! $inspection->isEditable()) {
            throw new DomainException('ئەم پشکنینە تەواو بووە و ناگۆڕدرێت.');
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
