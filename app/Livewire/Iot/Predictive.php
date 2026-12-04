<?php

namespace App\Livewire\Iot;

use App\Models\MaintenanceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDiagnostic;
use App\Services\MaintenanceService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * 📡 M11 چاککردنەوەی پێشبینیکراو
 *   تابی «کۆدی کێشە»: کۆدە چالاکەکانی هەموو ئۆتۆمبێلەکان (لە IoT یان سکانەری وەستا) + تۆمارکردنی دەستی
 *   تابی «بیرخستنەوە»: پێشبینی کاتی چاککردنەوەی داهاتوو + ناردن بۆ کڕیار
 *   🔑 کلیلی ئامێری IoT بۆ API
 */
#[Layout('components.layouts.app')]
#[Title('چاککردنەوەی پێشبینیکراو')]
class Predictive extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'codes';

    #[Url]
    public string $filter = 'active';

    public array $scan = ['plate' => '', 'codes' => '', 'mileage' => ''];

    /** کلیلی نوێ تەنها یەک جار پیشان دەدرێت */
    public ?string $newKey = null;

    public function mount(): void
    {
        $this->authorize('iot.view');
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    private function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $msg = $fn();
            $this->dispatch('flash', message: is_string($msg) ? $msg : __($ok), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    /** ✍️ تۆمارکردنی کۆد بە دەست (وەستا بە سکانەر خوێندوویەتیەوە) */
    public function record(MaintenanceService $svc): void
    {
        $this->authorize('iot.manage');
        $this->validate([
            'scan.plate' => 'required|string|max:30',
            'scan.codes' => 'required|string|max:200',
            'scan.mileage' => 'nullable|integer|min:0|max:2000000',
        ]);
        $vehicle = Vehicle::where('plate_number', trim($this->scan['plate']))->orWhere('vin', strtoupper(trim($this->scan['plate'])))->first();
        if (! $vehicle) {
            $this->addError('scan.plate', __('ئۆتۆمبێلەکە نەدۆزرایەوە.'));

            return;
        }
        $codes = preg_split('/[\s,،]+/u', $this->scan['codes'], -1, PREG_SPLIT_NO_EMPTY);
        $bad = array_filter($codes, fn ($c) => ! MaintenanceService::normalizeCode($c));
        if ($bad) {
            $this->addError('scan.codes', __('کۆدی هەڵە: :c (نموونە: P0300)', ['c' => implode(', ', $bad)]));

            return;
        }
        $this->run(function () use ($svc, $vehicle, $codes) {
            foreach ($codes as $code) {
                $svc->recordCode($vehicle, $code, 'manual', $this->scan['mileage'] !== '' ? (int) $this->scan['mileage'] : null, __('سکانەری وەستا'), $this->me());
            }
            $this->scan = ['plate' => '', 'codes' => '', 'mileage' => ''];

            return __('📡 :n کۆد تۆمارکرا', ['n' => count($codes)]);
        }, '');
    }

    public function clear(int $id, MaintenanceService $svc): void
    {
        $this->run(fn () => $svc->clearCode($this->me(), VehicleDiagnostic::findOrFail($id)), '✅ کۆدەکە سڕایەوە');
    }

    public function generate(MaintenanceService $svc): void
    {
        $this->authorize('iot.manage');
        $this->run(fn () => __('🔮 :n بیرخستنەوەی نوێ دروستکرا', ['n' => $svc->generateReminders()]), '');
    }

    public function sendDue(MaintenanceService $svc): void
    {
        $this->authorize('iot.manage');
        $this->run(fn () => __('📲 :n بیرخستنەوە نێردرا', ['n' => $svc->sendDueReminders($this->me())]), '');
    }

    public function sendOne(int $id, MaintenanceService $svc): void
    {
        $this->authorize('iot.manage');
        $this->run(fn () => $svc->notifyReminder(MaintenanceReminder::findOrFail($id), $this->me()), '📲 نێردرا بۆ کڕیار');
    }

    public function close(int $id, bool $done, MaintenanceService $svc): void
    {
        $this->run(fn () => $svc->closeReminder($this->me(), MaintenanceReminder::findOrFail($id), $done), $done ? '✅ ئەنجامدرا' : 'هەڵوەشێنرایەوە');
    }

    public function makeKey(MaintenanceService $svc): void
    {
        try {
            $this->newKey = $svc->generateDeviceKey($this->me());
        } catch (AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(MaintenanceService $svc)
    {
        $codes = $reminders = null;
        if ($this->tab === 'codes') {
            $codes = VehicleDiagnostic::with('vehicle.customer')
                ->when($this->filter === 'active', fn ($q) => $q->where('status', 'active'))
                ->when($this->filter === 'urgent', fn ($q) => $q->where('status', 'active')->whereIn('severity', ['high', 'critical']))
                ->when($this->filter === 'cleared', fn ($q) => $q->where('status', 'cleared'))
                ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
                ->latest('scanned_at')->paginate(20);
        } else {
            $reminders = MaintenanceReminder::with(['vehicle', 'customer'])
                ->when($this->filter === 'active', fn ($q) => $q->whereIn('status', ['pending', 'sent']))
                ->when($this->filter === 'urgent', fn ($q) => $q->where('status', 'pending')->whereDate('due_date', '<=', today()->addDays((int) config('maintenance.days_before', 7))))
                ->when($this->filter === 'cleared', fn ($q) => $q->whereIn('status', ['completed', 'cancelled']))
                ->orderBy('due_date')->paginate(20);
        }

        return view('livewire.iot.predictive', [
            'codes' => $codes,
            'reminders' => $reminders,
            'counts' => [
                'active' => VehicleDiagnostic::where('status', 'active')->count(),
                'urgent' => VehicleDiagnostic::where('status', 'active')->whereIn('severity', ['high', 'critical'])->count(),
                'vehicles' => VehicleDiagnostic::where('status', 'active')->distinct('vehicle_id')->count('vehicle_id'),
                'due' => MaintenanceReminder::where('status', 'pending')->whereDate('due_date', '<=', today()->addDays((int) config('maintenance.days_before', 7)))->count(),
                'sent' => MaintenanceReminder::where('status', 'sent')->count(),
            ],
            'hasKey' => $svc->hasDeviceKey(),
        ]);
    }
}
