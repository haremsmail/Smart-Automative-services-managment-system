<?php
namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * دەسەڵاتەکان و ڕۆڵە سەرەکییەکان دروست دەکات.
     * دەکرێت چەند جار بکرێت بێ ئەوەی داتا دووبارە بێت.
     */
    public function run(): void
    {
        $allNames = [];

        foreach (config('permissions.groups') as $module => $permissions) {
            foreach ($permissions as $name => $label) {
                Permission::updateOrCreate(
                    ['name' => $name],
                    ['display_name' => $label, 'module' => $module, 'description' => $label]
                );
                $allNames[] = $name;
            }
        }

        $roles = [
            'admin' => ['display_name' => 'بەڕێوەبەر', 'permissions' => $allNames],
            'advisor' => ['display_name' => 'ڕاوێژکار', 'permissions' => [
                'users.view',
                'customers.view', 'customers.create', 'customers.update',
                'vehicles.view', 'vehicles.create', 'vehicles.update', 'vehicles.transfer',
                'appointments.view', 'appointments.manage',
                'repair_requests.view', 'repair_requests.manage',
                'inspections.view', 'inspections.perform', 'inspections.send',
                'estimates.view', 'estimates.manage',
                'workorders.view', 'workorders.manage', 'qc.perform', 'inventory.view',
                'sales.view', 'sales.create', 'payments.create',
            ]],
            'technician' => ['display_name' => 'وەستا', 'permissions' => [
                'vehicles.view', 'appointments.view', 'repair_requests.view',
                'inspections.view', 'inspections.perform',
                'workorders.view', 'jobs.work', 'inventory.view',
            ]],
            'storekeeper' => ['display_name' => 'کۆگادار', 'permissions' => [
                'inventory.view', 'inventory.manage', 'purchasing.manage', 'workorders.view', 'vehicles.view',
            ]],
            'cashier' => ['display_name' => 'کاشێر', 'permissions' => [
                'payments.create', 'pos.open_session', 'sales.view', 'sales.create', 'inventory.view',
                'customers.view', 'customers.create', 'vehicles.view', 'appointments.view',
            ]],
            'customer' => ['display_name' => 'کڕیار', 'permissions' => []],
        ];

        foreach ($roles as $name => $config) {
            $role = Role::updateOrCreate(
                ['name' => $name],
                ['display_name' => $config['display_name'], 'is_system' => true]
            );

            $ids = Permission::whereIn('name', $config['permissions'])->pluck('id');
            $role->permissions()->sync($ids);
        }
    }
}
