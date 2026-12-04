<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M10 🛡️ گەرەنتی و داواکارییەکان  ·  M11 📡 IoT، چاککردنەوەی پێشوەختە و ئامێرەکان  ·  M12 📊 حسابات و شیکاری دارایی
 *
 * خشتە سەرەکییەکان پێشتر دروستکرابوون (warranties, warranty_claims, equipment, equipment_maintenance,
 * vehicle_diagnostics, maintenance_reminders, expenses). ئەم فایلە تەنها ئەو ستوونانە زیاد دەکات کە
 * بۆ کارکردنی ڕاستەقینە پێویستن + خشتەی commission_payouts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- M10 🛡️ گەرەنتی
        // ماوەی گەرەنتی بۆ هەر پارچە و خزمەتگوزارییەک (0 = گەرەنتی نییە)
        Schema::table('parts', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->default(0)->after('selling_price');
            $table->unsignedInteger('warranty_km')->nullable()->after('warranty_months');
        });
        Schema::table('service_catalog', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->default(0)->after('base_price');
            $table->unsignedInteger('warranty_km')->nullable()->after('warranty_months');
        });

        Schema::table('warranties', function (Blueprint $table) {
            $table->foreignId('invoice_line_id')->nullable()->change(); // گەرەنتی دەستی (بەبێ پسوولە)
            $table->string('warranty_number', 30)->nullable()->unique()->after('id');
            $table->foreignId('customer_id')->nullable()->after('vehicle_id')->constrained('customers')->nullOnDelete();
            $table->string('description', 250)->nullable()->after('customer_id');
            $table->unsignedInteger('start_mileage')->nullable()->after('end_date');
            $table->string('source', 20)->default('invoice')->after('status'); // invoice | manual
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['vehicle_id', 'end_date']);
        });

        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->foreignId('warranty_id')->nullable()->change(); // داواکاری کۆمپانیا دەکرێت گەرەنتی ناوخۆیی نەبێت
            $table->string('claim_number', 30)->nullable()->unique()->after('id');
            $table->string('claim_type', 20)->default('internal')->after('claim_number')->index(); // internal | manufacturer
            $table->foreignId('vehicle_id')->nullable()->after('warranty_id')->constrained('vehicles')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->after('vehicle_id')->constrained('suppliers')->nullOnDelete(); // کۆمپانیای دایک / بریکار
            $table->foreignId('part_id')->nullable()->after('supplier_id')->constrained('parts')->nullOnDelete();
            $table->unsignedInteger('mileage')->nullable()->after('claim_date');
            $table->decimal('claimed_amount', 14, 2)->default(0)->after('defect_description'); // داواکراو لە کۆمپانیا
            $table->decimal('cost_amount', 14, 2)->default(0)->after('reimbursement_amount');  // تێچووی گەراج (گەرەنتی ناوخۆیی)
            $table->dateTime('submitted_at')->nullable()->after('status');
            $table->dateTime('paid_at')->nullable()->after('resolved_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // ---------------------------------------------------------------- M11 📡 IoT و ئامێرەکان
        Schema::table('equipment', function (Blueprint $table) {
            $table->unsignedSmallInteger('service_interval_days')->default(180)->after('next_service_due');
            $table->date('last_service_at')->nullable()->after('service_interval_days');
            $table->text('notes')->nullable()->after('status');
        });
        Schema::table('equipment_maintenance', function (Blueprint $table) {
            $table->string('kind', 20)->default('service')->after('equipment_id'); // service | calibration | repair
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('vehicle_diagnostics', function (Blueprint $table) {
            $table->string('source', 20)->default('manual')->after('scanner_device'); // manual | obd
            $table->unsignedInteger('mileage')->nullable()->after('severity');
            $table->dateTime('notified_at')->nullable()->after('scanned_at');
            $table->dateTime('cleared_at')->nullable()->after('notified_at');
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['vehicle_id', 'status']);
        });

        Schema::table('maintenance_reminders', function (Blueprint $table) {
            $table->string('rule_key', 40)->nullable()->after('service_type');
            $table->unsignedInteger('last_service_mileage')->nullable()->after('due_mileage');
            $table->date('last_service_date')->nullable()->after('last_service_mileage');
            $table->dateTime('completed_at')->nullable()->after('sent_at');
            $table->index(['status', 'due_date']);
        });

        // ---------------------------------------------------------------- M12 📊 حسابات و کۆمسیۆن
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->nullable(); // null = ڕێژەی گشتی (ڕێکخستن)
        });

        Schema::create('commission_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('users');
            $table->decimal('labor_total', 14, 2)->default(0);
            $table->decimal('amount', 14, 2);
            $table->unsignedInteger('jobs_count')->default(0);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('commission_payout_id')->nullable()->constrained('commission_payouts')->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->index(['expense_date', 'category']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $t) => $t->dropIndex(['expense_date', 'category']));
        Schema::table('job_cards', fn (Blueprint $t) => $t->dropConstrainedForeignId('commission_payout_id'));
        Schema::dropIfExists('commission_payouts');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('commission_rate'));

        Schema::table('maintenance_reminders', function (Blueprint $t) {
            $t->dropIndex(['status', 'due_date']);
            $t->dropColumn(['rule_key', 'last_service_mileage', 'last_service_date', 'completed_at']);
        });
        Schema::table('vehicle_diagnostics', function (Blueprint $t) {
            $t->dropIndex(['vehicle_id', 'status']);
            $t->dropConstrainedForeignId('cleared_by');
            $t->dropColumn(['source', 'mileage', 'notified_at', 'cleared_at']);
        });
        Schema::table('equipment_maintenance', function (Blueprint $t) {
            $t->dropConstrainedForeignId('created_by');
            $t->dropColumn('kind');
        });
        Schema::table('equipment', fn (Blueprint $t) => $t->dropColumn(['service_interval_days', 'last_service_at', 'notes']));

        Schema::table('warranty_claims', function (Blueprint $t) {
            foreach (['decided_by', 'created_by', 'part_id', 'supplier_id', 'vehicle_id'] as $fk) {
                $t->dropConstrainedForeignId($fk);
            }
            $t->dropUnique(['claim_number']);
            $t->dropIndex(['claim_type']);
            $t->dropColumn(['claim_number', 'claim_type', 'mileage', 'claimed_amount', 'cost_amount', 'submitted_at', 'paid_at']);
        });
        Schema::table('warranties', function (Blueprint $t) {
            $t->dropIndex(['vehicle_id', 'end_date']);
            $t->dropConstrainedForeignId('created_by');
            $t->dropConstrainedForeignId('customer_id');
            $t->dropUnique(['warranty_number']);
            $t->dropColumn(['warranty_number', 'description', 'start_mileage', 'source']);
        });
        Schema::table('service_catalog', fn (Blueprint $t) => $t->dropColumn(['warranty_months', 'warranty_km']));
        Schema::table('parts', fn (Blueprint $t) => $t->dropColumn(['warranty_months', 'warranty_km']));
    }
};
