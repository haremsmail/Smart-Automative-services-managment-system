<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🧾 پسوولەکانی کڕیار لە ئەپدا (M8): کۆی گشتی، دراو، ماوە، و لینکی پسوولەی ئەلیکترۆنی.
 * 🔒 کڕیار تەنها پسوولەکانی خۆی دەبینێت. تێچوو و قازانج هەرگیز نانێردرێت.
 */
class InvoiceController extends Controller
{
    /** GET /api/v1/invoices ← دوایین ٢٠ پسوولە + کۆی قەرزی ماوە */
    public function index(Request $request): JsonResponse
    {
        $customer = $request->user()->customer;
        $invoices = Invoice::with('workOrder.vehicle')->where('customer_id', $customer->id)
            ->whereNull('voided_at')->latest('id')->limit(20)->get();

        return response()->json([
            'data' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->invoice_number,
                'type' => $i->invoice_type,
                'type_label' => $i->typeLabel(),
                'status' => $i->status,
                'status_label' => $i->statusLabel(),
                'total' => (float) $i->grand_total,
                'paid' => (float) $i->paid_amount,
                'balance' => $i->balance(),
                'due_date' => $i->balance() > 0 ? $i->due_date?->toDateString() : null,
                'overdue' => $i->isOverdue(),
                'vehicle' => $i->workOrder?->vehicle?->plate_number,
                'created_at' => $i->created_at->toIso8601String(),
                'receipt_url' => $i->public_token ? route('receipt.show', $i->public_token) : null,
            ])->values(),
            'balance' => $customer->balance(),
        ]);
    }
}
