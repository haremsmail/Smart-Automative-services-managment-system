<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * 🧾 پسوولەی ئەلیکترۆنی (گشتی، بە لینکی تایبەت ٤٠ پیتی)
 * کڕیار لە WhatsApp یان QR دەیکاتەوە. تێچوو و قازانج هەرگیز پیشان نادرێت.
 */
class PublicDocumentController extends Controller
{
    public function receipt(Request $request, string $token)
    {
        $invoice = Invoice::with(['lines', 'payments', 'customer', 'branch', 'workOrder.vehicle'])
            ->where('public_token', $token)->firstOrFail();

        return response()
            ->view('public.receipt', ['invoice' => $invoice, 'autoPrint' => $request->boolean('print')])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
