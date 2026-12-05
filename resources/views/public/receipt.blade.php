@php
    $money = fn ($v) => number_format((float) $v);
    $paidOut = $invoice->payments->where('amount', '>', 0);
    $change = (float) $invoice->payments->sum('change_given');
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Http\Middleware\SetLocale::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $invoice->invoice_number }} | AutoMaster</title>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        :root { --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --paper: #ffffff; --bg: #f1f5f9; --accent: #2563eb; --ok: #059669; --bad: #e11d48; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Vazirmatn', system-ui, sans-serif; background: var(--bg); color: var(--ink); }
        .receipt { max-width: 420px; margin: 24px auto; background: var(--paper); border-radius: 18px; padding: 24px 22px; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); }
        .center { text-align: center; }
        .brand { font-size: 22px; font-weight: 800; } .brand span { color: var(--accent); }
        .muted { color: var(--muted); font-size: 12px; }
        .no { font-family: ui-monospace, monospace; font-weight: 800; font-size: 16px; letter-spacing: .5px; }
        hr { border: 0; border-top: 1px dashed #94a3b8; margin: 14px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        td { padding: 4px 0; vertical-align: top; } .end { text-align: end; white-space: nowrap; }
        .total { font-size: 22px; font-weight: 800; }
        .badge { display: inline-block; padding: 3px 12px; border-radius: 999px; font-size: 12px; font-weight: 800; }
        .paid { background: #d1fae5; color: var(--ok); } .unpaid, .partial { background: #ffe4e6; color: var(--bad); } .void { background: #e2e8f0; color: var(--muted); text-decoration: line-through; }
        #qr { display: flex; justify-content: center; margin: 12px 0 4px; } #qr img, #qr canvas { width: 110px; height: 110px; }
        .btn { display: inline-block; margin: 4px; padding: 10px 16px; border-radius: 12px; font-weight: 800; font-size: 14px; text-decoration: none; border: 0; cursor: pointer; }
        .btn-dark { background: var(--ink); color: #fff; } .btn-green { background: #16a34a; color: #fff; }
        @media print {
            @page { size: 80mm auto; margin: 3mm; }
            body { background: #fff; } .receipt { box-shadow: none; margin: 0; max-width: none; padding: 0; border-radius: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="receipt">
    <div class="center">
        <div class="brand">Auto<span>Master</span></div>
        <div class="muted">{{ $invoice->branch?->name }} @if ($invoice->branch?->phone) · <span dir="ltr">{{ $invoice->branch->phone }}</span> @endif</div>
        @if ($invoice->branch?->address) <div class="muted">{{ $invoice->branch->address }}</div> @endif
        <hr>
        <div class="no">{{ $invoice->invoice_number }}</div>
        <div class="muted">{{ $invoice->created_at->format('Y-m-d H:i') }} · {{ $invoice->typeLabel() }}</div>
        <div style="margin-top:8px"><span class="badge {{ $invoice->status }}">{{ $invoice->statusLabel() }}</span></div>
    </div>

    @if ($invoice->customer || $invoice->workOrder?->vehicle)
        <hr>
        @if ($invoice->customer) <div>👤 {{ $invoice->customer->full_name }}</div> @endif
        @if ($invoice->workOrder?->vehicle) <div class="muted">🚗 {{ $invoice->workOrder->vehicle->make }} {{ $invoice->workOrder->vehicle->model }} · {{ $invoice->workOrder->vehicle->plate_number }}</div> @endif
    @endif

    <hr>
    <table>
        @foreach ($invoice->lines as $l)
            <tr><td>{{ $l->description }}<div class="muted">{{ (float) $l->quantity }} × {{ $money($l->unit_price) }}</div></td><td class="end">{{ $money($l->subtotal) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td class="muted">{{ __('کۆی سەرەتایی') }}</td><td class="end">{{ $money($invoice->subtotal) }}</td></tr>
        @if ((float) $invoice->discount_amount > 0) <tr><td class="muted">{{ __('داشکاندن') }}</td><td class="end">-{{ $money($invoice->discount_amount) }}</td></tr> @endif
        @if ((float) $invoice->tax_amount > 0) <tr><td class="muted">{{ __('باج') }}</td><td class="end">{{ $money($invoice->tax_amount) }}</td></tr> @endif
        <tr><td><b>{{ __('کۆی گشتی') }}</b></td><td class="end total">{{ $money($invoice->grand_total) }} <small>{{ __('د.ع') }}</small></td></tr>
        @foreach ($paidOut as $p)
            <tr><td class="muted">{{ \App\Models\Payment::methodLabel($p->payment_method) }}</td><td class="end">{{ $money($p->tendered ?: $p->amount) }}</td></tr>
        @endforeach
        @if ($change > 0) <tr><td class="muted">{{ __('گەڕاندنەوەی پارە') }}</td><td class="end">{{ $money($change) }}</td></tr> @endif
        @if ($invoice->balance() > 0)
            <tr><td><b style="color:var(--bad)">{{ __('ماوە') }}</b></td><td class="end" style="color:var(--bad);font-weight:800">{{ $money($invoice->balance()) }}</td></tr>
            @if ($invoice->due_date) <tr><td class="muted">{{ __('کۆتا ڕێکەوتی پارەدان') }}</td><td class="end">{{ $invoice->due_date->format('Y-m-d') }}</td></tr> @endif
        @endif
    </table>

    <hr>
    <div id="qr"></div>
    <div class="center muted">{{ __('سوپاس بۆ متمانەتان 🙏') }}</div>

    <div class="center no-print" style="margin-top:16px">
        <button type="button" class="btn btn-dark" onclick="window.print()">🖨️ {{ __('چاپکردن') }}</button>
        <a class="btn btn-green" href="https://wa.me/?text={{ rawurlencode($invoice->invoice_number.' '.url()->current()) }}" target="_blank" rel="noopener">💬 WhatsApp</a>
    </div>
</div>
<script>
    new QRCode(document.getElementById('qr'), { text: @js(url()->current()), width: 110, height: 110, correctLevel: QRCode.CorrectLevel.M });
    @if ($autoPrint) window.addEventListener('load', () => setTimeout(() => window.print(), 400)); @endif
</script>
</body>
</html>
