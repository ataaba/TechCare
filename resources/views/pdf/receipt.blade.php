<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#17191c}h1{font-size:18px}</style></head><body>
<h1>{{ $payment->amount < 0 ? 'Remboursement' : 'Reçu' }} {{ $payment->reference }}</h1>
@include('pdf.partials.issuer')
<p>Client : {{ $ticket->contact_name }}<br>Dossier : {{ $ticket->reference }}<br>
Date : {{ $company->localTime($payment->created_at) }}<br>
Mode : {{ str_replace('_', ' ', $payment->method) }} {{ $payment->external_reference }}</p>
<p><strong>Montant : {{ \App\Domains\Support\Money::format(abs($payment->amount)) }}</strong></p>
@if($due !== null)<p>Reste à payer : {{ \App\Domains\Support\Money::format($due) }}</p>@endif
@if($footer)<p>{{ $footer }}</p>@endif
</body></html>
