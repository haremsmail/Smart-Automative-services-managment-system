<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Normalize;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * هەژماری کڕیار بۆ ئەپی مۆبایل: تۆمارکردن و چوونەژوورەوە بە ژمارەی تەلەفۆن.
 *
 * یاسای پاراستن: ئەگەر ژمارەکە پێشتر لە گەراج تۆمارکرابێت و ئۆتۆمبێلی هەبێت،
 * کڕیار دەبێت ژمارەی تابلۆی یەکێک لە ئۆتۆمبێلەکانی بنووسێت، بۆ ئەوەی کەسێکی تر
 * نەتوانێت بە ژمارەی خەڵکەوە هەژمار دروست بکات و ئۆتۆمبێل و مێژووەکانیان ببینێت.
 */
class CustomerAccountService
{
    public function __construct(private AuditService $audit) {}

    /**
     * $data: full_name, phone, password, email?, plate_number? (بۆ پشتڕاستکردنەوە)
     */
    public function register(array $data): User
    {
        $phone = Normalize::phone($data['phone']);

        if ($this->findAccountByPhone($phone)) {
            throw ValidationException::withMessages(['phone' => 'ئەم ژمارەیە پێشتر هەژماری هەیە. تکایە بچۆ ژوورەوە.']);
        }

        return DB::transaction(function () use ($data, $phone) {
            $customer = Customer::where('phone', $phone)->whereNull('user_id')->first();

            if ($customer) {
                $this->verifyOwnership($customer, $data['plate_number'] ?? null);
            }

            $user = User::create([
                'name' => trim($data['full_name']),
                'email' => ($data['email'] ?? '') ?: null,
                'phone' => $phone,
                'password' => $data['password'],
                'status' => 'active',
            ]);
            $user->forceFill(['role_id' => Role::where('name', 'customer')->value('id')])->save();

            if ($customer) {
                // کڕیاری کۆنی گەراج ← بە هەژمارە نوێیەکەوە دەبەسترێتەوە، مێژووەکەی دەبینێت
                $customer->forceFill(['user_id' => $user->id])->save();
                $this->audit->record($user, 'customer.app_linked', $customer, [], ['phone' => $phone]);
            } else {
                $customer = Customer::create([
                    'user_id' => $user->id,
                    'customer_type' => 'retail',
                    'full_name' => trim($data['full_name']),
                    'phone' => $phone,
                    'email' => ($data['email'] ?? '') ?: null,
                    'notes' => 'لە ڕێگەی ئەپی مۆبایلەوە تۆمارکرا',
                ]);
                $this->audit->record($user, 'customer.app_registered', $customer, [], ['phone' => $phone]);
            }

            return $user;
        });
    }

    /** چوونەژوورەوە: کڕیار + پاسوۆرد ← User (ئەگەر هەڵە بێت ValidationException) */
    public function attemptLogin(string $phone, string $password): User
    {
        $user = $this->findAccountByPhone(Normalize::phone($phone));

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['phone' => 'ژمارەی تەلەفۆن یان پاسوۆرد هەڵەیە.']);
        }
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['phone' => 'ئەم هەژمارە ناچالاک کراوە. پەیوەندی بە گەراجەوە بکە.']);
        }

        return $user;
    }

    /** هەژماری کڕیار بەم ژمارەیە (تەنها ڕۆڵی customer، نەک ستاف) */
    public function findAccountByPhone(?string $phone): ?User
    {
        if (! $phone) {
            return null;
        }

        return User::where('phone', $phone)
            ->whereHas('role', fn ($q) => $q->where('name', 'customer'))
            ->first();
    }

    private function verifyOwnership(Customer $customer, ?string $plate): void
    {
        $vehicles = $customer->vehicles()->get(['plate_number']);

        if ($vehicles->isEmpty()) {
            return; // هیچ ئۆتۆمبێلێکی نییە، هیچ زانیارییەکی هەستیار نییە
        }

        $given = Normalize::plateKey($plate);
        $match = $given !== '' && $vehicles->contains(fn ($v) => Normalize::plateKey($v->plate_number) === $given);

        if (! $match) {
            throw ValidationException::withMessages([
                'plate_number' => 'ئەم ژمارەیە پێشتر لە گەراج تۆمارکراوە. بۆ پشتڕاستکردنەوە، ژمارەی تابلۆی یەکێک لە ئۆتۆمبێلەکانت بنووسە.',
            ]);
        }
    }
}
