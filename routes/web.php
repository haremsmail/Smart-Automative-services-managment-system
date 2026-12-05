<?php

use App\Livewire\Appointments\Board as AppointmentsBoard;
use App\Livewire\Appointments\Form as AppointmentForm;
use App\Livewire\Appointments\Show as AppointmentShow;
use App\Livewire\Audit\Index as AuditIndex;
use App\Livewire\Booking\Create as BookingCreate;
use App\Livewire\Booking\Manage as BookingManage;
use App\Livewire\RepairRequests\Index as RepairRequestsIndex;
use App\Livewire\RepairRequests\Show as RepairRequestShow;
use App\Livewire\RepairRequests\MyJobs as RepairRequestMyJobs;
use App\Http\Controllers\InspectionMediaController;
use App\Livewire\Estimates\Index as EstimatesIndex;
use App\Livewire\Estimates\PublicApproval;
use App\Livewire\Estimates\Show as EstimateShow;
use App\Livewire\Inspections\Index as InspectionsIndex;
use App\Livewire\Inspections\PublicReport;
use App\Livewire\Inspections\Show as InspectionShow;
use App\Livewire\Inventory\Bins as InventoryBins;
use App\Livewire\Inventory\Parts as InventoryParts;
use App\Livewire\Inventory\PartShow as InventoryPartShow;
use App\Livewire\Inventory\PurchaseOrders as InventoryPurchaseOrders;
use App\Livewire\Inventory\Reorder as InventoryReorder;
use App\Livewire\Inventory\Suppliers as InventorySuppliers;
use App\Livewire\Admin\Backups as AdminBackups;
use App\Http\Controllers\BackupDownloadController;
use App\Livewire\Sales\Pos as SalesPos;
use App\Livewire\Sales\Invoices as SalesInvoices;
use App\Livewire\Sales\InvoiceShow as SalesInvoiceShow;
use App\Livewire\Sales\Receivables as SalesReceivables;
use App\Livewire\Sales\Reports as SalesReports;
use App\Livewire\Procurement\Dashboard as ProcurementDashboard;
use App\Livewire\Procurement\OrderForm as ProcurementOrderForm;
use App\Livewire\Procurement\Receive as ProcurementReceive;
use App\Livewire\Procurement\SupplierShow as ProcurementSupplierShow;
use App\Livewire\Procurement\SupplierPortal as ProcurementSupplierPortal;
use App\Http\Controllers\PublicDocumentController;
use App\Livewire\Warranty\Index as WarrantyIndex;
use App\Livewire\Iot\Predictive as IotPredictive;
use App\Livewire\Iot\Equipment as IotEquipment;
use App\Livewire\Finance\Dashboard as FinanceDashboard;
use App\Livewire\Finance\Expenses as FinanceExpenses;
use App\Livewire\Finance\Commissions as FinanceCommissions;
use App\Livewire\Finance\Payroll as FinancePayroll;
use App\Livewire\WorkOrders\Index as WorkOrdersIndex;
use App\Livewire\WorkOrders\Show as WorkOrderShow;
use App\Livewire\Workshop\Efficiency;
use App\Livewire\Workshop\MyTasks;
use App\Livewire\Scheduling\Bays as ServiceBays;
use App\Livewire\Scheduling\Services as ServicesCatalog;
use App\Livewire\Scheduling\Technicians as TechniciansSchedule;
use App\Livewire\Auth\Login;
use App\Livewire\Branches\Index as BranchesIndex;
use App\Livewire\Customers\Form as CustomerForm;
use App\Livewire\Customers\Index as CustomersIndex;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\Vehicles\Form as VehicleForm;
use App\Livewire\Vehicles\Index as VehiclesIndex;
use App\Livewire\Vehicles\Show as VehicleShow;
use App\Livewire\Roles\Form as RoleForm;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Users\Form as UserForm;
use App\Livewire\Users\Index as UsersIndex;
use App\Livewire\Users\Show as UserShow;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\EnsureUserIsActive;

// 🌍 گۆڕینی زمان: /lang/ku · /lang/ar · /lang/en ← دەگەڕێتەوە بۆ هەمان پەڕە
Route::get('/lang/{locale}', function (string $locale) {
    abort_unless(array_key_exists($locale, \App\Http\Middleware\SetLocale::LOCALES), 404);
    session(['locale' => $locale]);

    return redirect()->back(fallback: '/')->withCookie(cookie()->forever('locale', $locale));
})->name('locale.switch');

// پەڕەی سەرەکی: هەر کەسە دەچێتە یەکەم پەڕەیەک کە دەسەڵاتی هەیە (وەستا ← تابلۆ، کاشێر ← کڕیاران...)
Route::get('/', function () {
    $route = Auth::user()->homeRoute();

    return $route ? redirect()->route($route) : response()->view('no-access');
})->middleware('auth')->name('home');

// نۆرەی ئۆنلاینی کڕیار (گشتی، بەبێ چوونەژوورەوە)
Route::get('/book', BookingCreate::class)->name('booking.create');
Route::get('/book/{token}', BookingManage::class)->name('booking.manage')->where('token', '[A-Za-z0-9]{40}');

// 📄 M4: ڕاپۆرتی تەندروستی ئۆتۆمبێل + ✅ M5: پەسەندکردنی کڕیار (گشتی، بە لینکی تایبەت)
Route::get('/r/{token}', PublicReport::class)->name('report.show')->where('token', '[A-Za-z0-9]{40}');
Route::get('/r/{token}/media/{media}', [InspectionMediaController::class, 'public'])->name('report.media')->where('token', '[A-Za-z0-9]{40}');
Route::get('/a/{token}', PublicApproval::class)->name('approval.show')->where('token', '[A-Za-z0-9]{40}');
// 🧾 M8: پسوولەی ئەلیکترۆنی + 🔗 M9: لینکی دابینکەر بۆ بینین و پشتڕاستکردنەوەی فەرمانی کڕین
Route::get('/receipt/{token}', [PublicDocumentController::class, 'receipt'])->name('receipt.show')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1');
Route::get('/po/{token}', ProcurementSupplierPortal::class)->name('po.public')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1');

// پەڕەی چوونەژوورەوە (Livewire)
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', function (AuditService $audit) {
  $audit->record(Auth::user(), 'logout');

    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();

    return redirect()->route('login');
})->name('logout');

Route::middleware('auth')->group(function () {
    // ئاگاداری: /users/create دەبێت پێش /users/{user} بێت
    Route::get('/users', UsersIndex::class)->name('users.index')->middleware('can:users.view');
    Route::get('/users/create', UserForm::class)->name('users.create')->middleware('can:users.create');
    Route::get('/users/{user}', UserShow::class)->name('users.show')->middleware('can:users.view');
    Route::get('/users/{user}/edit', UserForm::class)->name('users.edit')->middleware('can:users.update');

    Route::get('/roles', RolesIndex::class)->name('roles.index')->middleware('can:roles.manage');
    Route::get('/roles/create', RoleForm::class)->name('roles.create')->middleware('can:roles.manage');
    Route::get('/roles/{role}/edit', RoleForm::class)->name('roles.edit')->middleware('can:roles.manage');

    Route::get('/branches', BranchesIndex::class)->name('branches.index')->middleware('can:branches.manage');

    // 💾 پاشەکەوت (تەنها بەڕێوەبەر)
    Route::get('/admin/backups', AdminBackups::class)->name('backups.index')->middleware('can:backups.manage');
    Route::get('/admin/backups/{name}/download', BackupDownloadController::class)->name('backups.download')->where('name', '\d{4}-\d{2}-\d{2}_\d{6}')->middleware(['can:backups.manage', 'throttle:10,1']);
    Route::get('/audit', AuditIndex::class)->name('audit.index')->middleware('can:audit.view');

    // مۆدیوڵی ٢: کڕیار و ئۆتۆمبێل
    // show ـەکان ژمارە وەردەگرن (نەک model) تا تۆماری ئەرشیفکراویش ببینرێت
    Route::get('/customers', CustomersIndex::class)->name('customers.index')->middleware('can:customers.view');
    Route::get('/customers/create', CustomerForm::class)->name('customers.create')->middleware('can:customers.create');
    Route::get('/customers/{customer}', CustomerShow::class)->name('customers.show')->whereNumber('customer')->middleware('can:customers.view');
    Route::get('/customers/{customer}/edit', CustomerForm::class)->name('customers.edit')->middleware('can:customers.update');

    Route::get('/vehicles', VehiclesIndex::class)->name('vehicles.index')->middleware('can:vehicles.view');
    Route::get('/vehicles/create', VehicleForm::class)->name('vehicles.create')->middleware('can:vehicles.create');
    Route::get('/vehicles/{vehicle}', VehicleShow::class)->name('vehicles.show')->whereNumber('vehicle')->middleware('can:vehicles.view');
    Route::get('/vehicles/{vehicle}/edit', VehicleForm::class)->name('vehicles.edit')->middleware('can:vehicles.update');

    // مۆدیوڵی ٣: نۆرەبڕین و ڕێکخستنی زیرەکی وۆرکشۆپ
    Route::get('/appointments', AppointmentsBoard::class)->name('appointments.board')->middleware('can:appointments.view');
    Route::get('/appointments/create', AppointmentForm::class)->name('appointments.create')->middleware('can:appointments.manage');
    Route::get('/appointments/{appointment}', AppointmentShow::class)->name('appointments.show')->middleware('can:appointments.view');

    Route::get('/services', ServicesCatalog::class)->name('services.index')->middleware('can:services.manage');
    Route::get('/bays', ServiceBays::class)->name('bays.index')->middleware('can:bays.manage');
    Route::get('/technicians', TechniciansSchedule::class)->name('technicians.index')->middleware('can:technicians.manage');

    // 🚨 داواکاری چاککردنەوە (لە ئەپی کڕیارەوە دێت)
    // M4 🔍 پشکنینی دیجیتاڵی
    Route::get('/inspections', InspectionsIndex::class)->name('inspections.index')->middleware('can:inspections.view');
    Route::get('/inspections/media/{media}', [InspectionMediaController::class, 'staff'])->name('inspections.media')->middleware('can:inspections.view');
    Route::get('/inspections/{inspection}', InspectionShow::class)->name('inspections.show')->middleware('can:inspections.view');
    // M5 💬 خەمڵاندن و پەسەندکردن
    Route::get('/estimates', EstimatesIndex::class)->name('estimates.index')->middleware('can:estimates.view');
    Route::get('/estimates/{estimate}', EstimateShow::class)->name('estimates.show')->middleware('can:estimates.view');

    // M6 🔧 فەرمانی کار و چاودێری وەستاکان
    Route::get('/work-orders', WorkOrdersIndex::class)->name('work-orders.index')->middleware('can:workorders.view');
    Route::get('/work-orders/{workOrder}', WorkOrderShow::class)->name('work-orders.show')->middleware('can:workorders.view');
    Route::get('/my-tasks', MyTasks::class)->name('my-tasks')->middleware('can:jobs.work');
    Route::get('/workshop/efficiency', Efficiency::class)->name('workshop.efficiency')->middleware('can:workorders.view');

    // M7 📦 کۆگای زیرەک و پارچەکان
    Route::get('/inventory/parts', InventoryParts::class)->name('inventory.parts')->middleware('can:inventory.view');
    Route::get('/inventory/parts/{part}', InventoryPartShow::class)->name('inventory.parts.show')->middleware('can:inventory.view');
    Route::get('/inventory/bins', InventoryBins::class)->name('inventory.bins')->middleware('can:inventory.view');
    Route::get('/inventory/reorder', InventoryReorder::class)->name('inventory.reorder')->middleware('can:inventory.view');
    Route::get('/inventory/purchase-orders', InventoryPurchaseOrders::class)->name('inventory.purchase-orders')->middleware('can:inventory.view');
    Route::get('/inventory/suppliers', InventorySuppliers::class)->name('inventory.suppliers')->middleware('can:inventory.view');

    // 💰 M8: فرۆشتنی ڕاستەوخۆ و سندوق (POS)
    Route::get('/pos', SalesPos::class)->name('pos')->middleware('can:sales.create');
    Route::get('/sales/invoices', SalesInvoices::class)->name('sales.invoices')->middleware('can:sales.view');
    Route::get('/sales/invoices/{invoice}', SalesInvoiceShow::class)->name('sales.invoices.show')->whereNumber('invoice')->middleware('can:sales.view');
    Route::get('/sales/receivables', SalesReceivables::class)->name('sales.receivables')->middleware('can:sales.reports');
    Route::get('/sales/reports', SalesReports::class)->name('sales.reports')->middleware('can:sales.reports');

    // 🚚 M9: کڕین و دابینکەران
    Route::get('/procurement', ProcurementDashboard::class)->name('procurement.dashboard')->middleware('can:inventory.view');
    Route::get('/procurement/orders/create', ProcurementOrderForm::class)->name('procurement.orders.create')->middleware('can:purchasing.manage');
    Route::get('/procurement/orders/{purchaseOrder}/edit', ProcurementOrderForm::class)->name('procurement.orders.edit')->whereNumber('purchaseOrder')->middleware('can:purchasing.manage');
    Route::get('/procurement/orders/{purchaseOrder}/receive', ProcurementReceive::class)->name('procurement.orders.receive')->whereNumber('purchaseOrder')->middleware('can:inventory.manage');
    Route::get('/procurement/suppliers/{supplier}', ProcurementSupplierShow::class)->name('procurement.suppliers.show')->whereNumber('supplier')->middleware('can:inventory.view');

    // 🛡️ M10: گەرەنتی و داواکارییەکان
    Route::get('/warranties', WarrantyIndex::class)->name('warranties.index')->middleware('can:warranty.view');

    // 📡 M11: چاککردنەوەی پێشبینیکراو (IoT) و ئامێرەکان
    Route::get('/predictive', IotPredictive::class)->name('predictive.index')->middleware('can:iot.view');
    Route::get('/equipment', IotEquipment::class)->name('equipment.index')->middleware('can:equipment.manage');

    // 📊 M12: حسابات و شیکاری دارایی
    Route::get('/finance', FinanceDashboard::class)->name('finance.dashboard')->middleware('can:finance.view');
    Route::get('/finance/expenses', FinanceExpenses::class)->name('finance.expenses')->middleware('can:expenses.manage');
    Route::get('/finance/commissions', FinanceCommissions::class)->name('finance.commissions')->middleware('can:commissions.manage');
    Route::get('/finance/payroll', FinancePayroll::class)->name('finance.payroll')->middleware('can:payroll.manage');

    Route::get('/my-jobs', RepairRequestMyJobs::class)->name('my-jobs')->middleware('can:repair_requests.view'); // 🧰 وەستا: کاری من + ناردنی شوێن
    Route::get('/repair-requests', RepairRequestsIndex::class)->name('repair-requests.index')->middleware('can:repair_requests.view');
    Route::get('/repair-requests/{repairRequest}', RepairRequestShow::class)->name('repair-requests.show')->middleware('can:repair_requests.view');
});
