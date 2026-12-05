<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M8 💰 فرۆشتنی ڕاستەوخۆ و سندوق (POS) + M9 🚚 کڕین و دابینکەران
 *
 *  M8: نرخی کۆمەڵ، داشکاندنی کڕیار، پسوولەی ئەلیکترۆنی (لینک + QR)، داخستنی سندوق (Z-Report)
 *  M9: وەرگرتنی بار (GRN) بە پشکنینی قبووڵ/ڕەتکراو، هەڵسەنگاندنی دابینکەر،
 *      پارەدان بە دابینکەر، و لینکی گشتی بۆ ئەوەی دابینکەر فەرمانەکە ببینێت و پشتڕاستی بکاتەوە
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- M8
        Schema::table('parts', function (Blueprint $table) {
            $table->decimal('wholesale_price', 12, 2)->nullable()->after('selling_price');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0)->after('credit_limit');
            $table->unsignedSmallInteger('payment_terms_days')->default(30)->after('discount_percent');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change(); // کڕیاری ڕێبوار (Walk-in) بەبێ ناو
            $table->string('invoice_type', 20)->default('pos')->after('invoice_number')->index(); // pos | workshop
            $table->string('price_tier', 20)->default('retail')->after('invoice_type'); // retail | wholesale
            $table->foreignId('branch_id')->nullable()->after('customer_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $table->decimal('cost_total', 14, 2)->default(0)->after('grand_total'); // بۆ قازانج
            $table->string('public_token', 40)->nullable()->unique()->after('created_by');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->index(['status', 'created_at']);
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0)->after('unit_price');
            $table->decimal('unit_cost', 12, 2)->default(0)->after('discount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('tendered', 14, 2)->nullable()->after('amount'); // پارەی وەرگیراو (کاش)
            $table->decimal('change_given', 14, 2)->default(0)->after('tendered'); // گەڕاندنەوە
            $table->index(['payment_method', 'paid_at']);
        });

        Schema::table('pos_sessions', function (Blueprint $table) {
            $table->decimal('expected_cash', 14, 2)->nullable()->after('closing_cash');
            $table->decimal('cash_difference', 14, 2)->nullable()->after('expected_cash');
        });

        // ---------------------------------------------------------------- M9
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_terms_days')->default(0)->after('payment_terms');
            $table->text('notes')->nullable()->after('address');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('notes');
            $table->timestamp('sent_at')->nullable()->after('ordered_at');
            $table->timestamp('supplier_viewed_at')->nullable();
            $table->timestamp('supplier_confirmed_at')->nullable();
            $table->string('supplier_note', 500)->nullable();
            $table->boolean('is_auto')->default(false); // دروستکراو بە داواکردنی خۆکار
            $table->timestamp('cancelled_at')->nullable();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 30)->unique();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('supplier_invoice_no', 60)->nullable();
            $table->decimal('total_value', 14, 2)->default(0); // بەهای قبووڵکراو
            $table->boolean('on_time')->default(true);
            $table->unsignedTinyInteger('rating')->nullable(); // ⭐ 1-5 هەڵسەنگاندنی کۆگادار
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['supplier_id', 'created_at']);
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained('purchase_order_lines')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('parts');
            $table->decimal('received_qty', 10, 2);
            $table->decimal('accepted_qty', 10, 2);
            $table->decimal('rejected_qty', 10, 2)->default(0);
            $table->string('reject_reason', 255)->nullable();
            $table->decimal('unit_cost', 12, 2);
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20); // cash | transfer | cheque
            $table->string('reference_no', 80)->nullable();
            $table->date('paid_on');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'sent_at', 'supplier_viewed_at', 'supplier_confirmed_at', 'supplier_note', 'is_auto', 'cancelled_at']);
        });
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['payment_terms_days', 'notes']));
        Schema::table('pos_sessions', fn (Blueprint $t) => $t->dropColumn(['expected_cash', 'cash_difference']));
        Schema::table('payments', function (Blueprint $t) {
            $t->dropIndex(['payment_method', 'paid_at']);
            $t->dropColumn(['tendered', 'change_given']);
        });
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn(['discount', 'unit_cost']));
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['status', 'created_at']);
            $t->dropUnique(['public_token']);
            $t->dropConstrainedForeignId('branch_id');
            $t->dropConstrainedForeignId('created_by');
            $t->dropColumn(['invoice_type', 'price_tier', 'cost_total', 'public_token', 'voided_at', 'void_reason']);
        });
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['discount_percent', 'payment_terms_days']));
        Schema::table('parts', fn (Blueprint $t) => $t->dropColumn('wholesale_price'));
    }
};
