<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sale Invoice {{ $invoice->invoice_no }}</title>
    <style>
        body{font-family:Arial,sans-serif;color:#202327;margin:32px}
        .invoice{max-width:900px;margin:0 auto}
        .header{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #202327;padding-bottom:18px;margin-bottom:24px}
        h1{font-size:24px;margin:0 0 6px}
        h2{font-size:18px;margin:0 0 8px}
        .muted{color:#667085;font-size:13px}
        .meta{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px}
        table{width:100%;border-collapse:collapse;margin:18px 0}
        th,td{padding:10px;border-bottom:1px solid #d9dee5;text-align:left;font-size:14px}
        th{background:#f3f5f7}
        .amounts{width:320px;margin-left:auto}
        .amounts td{border:0;padding:5px 10px}
        .amounts tr:last-child{font-weight:bold;border-top:2px solid #202327}
        .actions{margin:24px 0;text-align:right}
        button{padding:9px 16px;border:0;border-radius:6px;background:#1d9bf0;color:#fff;cursor:pointer}
        @media print{body{margin:0}.actions{display:none}}
    </style>
</head>
<body>
<div class="invoice">
    <div class="actions"><button onclick="window.print()">Print Invoice</button></div>
    <div class="header">
        <div><h1>{{ config('app.name', 'X-Link LTD Billing') }}</h1><div class="muted">Stock Inventory · Sale Invoice</div></div>
        <div style="text-align:right"><h1>SALE INVOICE</h1><strong>{{ $invoice->invoice_no }}</strong><div class="muted">{{ $invoice->invoice_date?->format('d M Y') }}</div></div>
    </div>
    <div class="meta">
        <div><h2>Bill To</h2><strong>{{ $invoice->client?->name }}</strong><div>{{ $invoice->client?->contact_person }}</div><div>{{ $invoice->client?->phone }}</div><div>{{ $invoice->client?->email }}</div><div>{{ $invoice->client?->address }}</div></div>
        <div><h2>Invoice Details</h2><div>Status: <strong>{{ ucfirst($invoice->status) }}</strong></div><div>Recorded: {{ $invoice->created_at?->format('d M Y, h:i A') }}</div></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>Product</th><th>SKU</th><th>Qty</th><th>Unit Price</th><th>Line Total</th></tr></thead>
        <tbody>
        @foreach($invoice->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $item->product?->name }}</td><td>{{ $item->product?->sku }}</td><td>{{ $item->quantity }}</td><td>{{ number_format((float)$item->unit_price, 2) }}</td><td>{{ number_format((float)$item->line_total, 2) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <table class="amounts">
        <tr><td>Subtotal</td><td style="text-align:right">{{ number_format((float)$invoice->subtotal_amount, 2) }}</td></tr>
        <tr><td>Discount</td><td style="text-align:right">{{ number_format((float)$invoice->discount_amount, 2) }}</td></tr>
        <tr><td>Tax</td><td style="text-align:right">{{ number_format((float)$invoice->tax_amount, 2) }}</td></tr>
        <tr><td>Total</td><td style="text-align:right">{{ number_format((float)$invoice->total_amount, 2) }}</td></tr>
        <tr><td>Paid</td><td style="text-align:right">{{ number_format((float)$invoice->paid_amount, 2) }}</td></tr>
        <tr><td>Due</td><td style="text-align:right">{{ number_format(max(0, (float)$invoice->total_amount - (float)$invoice->paid_amount), 2) }}</td></tr>
    </table>
    @if($invoice->notes)<p><strong>Notes:</strong> {{ $invoice->notes }}</p>@endif
    <p class="muted" style="margin-top:48px">Thank you for your business.</p>
</div>
</body>
</html>
