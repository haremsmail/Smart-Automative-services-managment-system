<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\EstimateController;
use App\Http\Controllers\Api\V1\InspectionController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RepairRequestController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\WorkOrderController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\IotController;
use App\Http\Controllers\Api\V1\VehicleCareController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 📱 API ی ئەپی کڕیار (Customer App), وەشانی ١
|--------------------------------------------------------------------------
| هەموو ناونیشانەکان بە /api/v1 دەستپێدەکەن، و JSON دەگەڕێننەوە.
| پاش چوونەژوورەوە، ئەپ دەبێت ئەمە بنێرێت:  Authorization: Bearer {token}
| بەڵگەنامەی تەواو: docs/API.md
*/

Route::prefix('v1')->group(function () {

    // 🔓 گشتی: بەبێ چوونەژوورەوە (٥ هەوڵ لە خولەکێکدا، دژی هێرشی پاسوۆرد)
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/branches', [CatalogController::class, 'branches']);
        Route::get('/services', [CatalogController::class, 'services']);
        Route::get('/issue-types', [CatalogController::class, 'issueTypes']);
        Route::get('/slots', [CatalogController::class, 'slots']);
    });

    // 🔐 تەنها کڕیاری هاتووە ژوورەوە (Token)
    // 📡 M11: ئامێری IoT / OBD-II (بە کلیلی ئامێر، نەک هەژماری کڕیار)
    Route::post('/iot/diagnostics', [IotController::class, 'diagnostics'])->middleware('throttle:120,1');

    Route::middleware(['auth:sanctum', 'customer', 'throttle:60,1'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);

        // 👤 پرۆفایل و 📍 شوێن
        Route::get('/me', [ProfileController::class, 'show']);
        Route::put('/me', [ProfileController::class, 'update']);
        Route::put('/me/location', [ProfileController::class, 'updateLocation']);
        Route::put('/me/password', [ProfileController::class, 'updatePassword']);

        // 🚗 ئۆتۆمبێلەکانم + 🔧 مێژووی چاککردنەوە
        Route::get('/vehicles', [VehicleController::class, 'index']);
        Route::post('/vehicles', [VehicleController::class, 'store']);
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->whereNumber('vehicle');
        Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/history', [VehicleController::class, 'history'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/care', [VehicleCareController::class, 'show'])->whereNumber('vehicle'); // 🛡️📡 M10/M11

        // 📅 نۆرە بۆ گەراج
        Route::get('/appointments', [AppointmentController::class, 'index']);
        Route::post('/appointments', [AppointmentController::class, 'store']);
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->whereNumber('appointment');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->whereNumber('appointment');

        // 🚨 داواکاری چاککردنەوە (ئۆتۆمبێل لە شوێنێک تێکچووە)
        Route::get('/repair-requests', [RepairRequestController::class, 'index']);
        Route::post('/repair-requests', [RepairRequestController::class, 'store']);
        Route::get('/repair-requests/{repairRequest}', [RepairRequestController::class, 'show'])->whereNumber('repairRequest');
        Route::post('/repair-requests/{repairRequest}/cancel', [RepairRequestController::class, 'cancel'])->whereNumber('repairRequest');

        // 🔍 M4: ڕاپۆرتی تەندروستی ئۆتۆمبێل
        Route::get('/inspections', [InspectionController::class, 'index']);
        Route::get('/inspections/{inspection}', [InspectionController::class, 'show'])->whereNumber('inspection');

        // ✅ M5: پەسەندکردنی دیجیتاڵی
        Route::get('/estimates', [EstimateController::class, 'index']);
        Route::get('/estimates/{estimate}', [EstimateController::class, 'show'])->whereNumber('estimate');
        Route::post('/estimates/{estimate}/decide', [EstimateController::class, 'decide'])->whereNumber('estimate');

        // 🔧 M6: پێشکەوتنی چاککردنەوە
        Route::get('/work-orders', [WorkOrderController::class, 'index']);
        Route::get('/invoices', [InvoiceController::class, 'index']); // 🧾 M8: پسوولەکانم

        // 🔔 Firebase: ناونیشانی مۆبایل بۆ ئاگادارکردنەوەی Push
        Route::post('/device-token', [DeviceTokenController::class, 'store']);
        Route::delete('/device-token', [DeviceTokenController::class, 'destroy']);
    });
});
