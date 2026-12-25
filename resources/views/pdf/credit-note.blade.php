<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17191c}h1{font-size:18px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border:1px solid #c7cbd1;padding:6px;text-align:left;vertical-align:top}.r{text-align:right}</style></head><body>
<h1>Avoir {{ $credit->reference }}</h1>
@include('pdf.partials.issuer')
<table>
<tr><th>Date</th><td>{{ $tenant->localTime($credit->created_at, 'd/m/Y') }}</td></tr>
<tr><th>Client</th><td>{{ $invoice->customer['name'] }} — {{ $invoice->customer['phone'] }}</td></tr>
<tr><th>Facture corrigée</th><td>{{ $invoice->reference }} du {{ $tenant->localTime($invoice->created_at, 'd/m/Y') }}</td></tr>
<tr><th>Motif</th><td>{{ $credit->reason }}</td></tr>
<tr><th>Montant TTC</th><td><strong>{{ \App\Domains\Support\Money::format($credit->amount) }}</strong></td></tr>
</table>
</body></html>
