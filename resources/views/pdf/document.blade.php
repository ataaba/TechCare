<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17191c}h1{font-size:18px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border:1px solid #c7cbd1;padding:6px;text-align:left}.r{text-align:right}</style></head><body>
<h1>{{ $title }}</h1>
@include('pdf.partials.issuer')
<p>Client : {{ $client['name'] ?? $ticket->contact_name }} — {{ $client['phone'] ?? $ticket->contact_phone }}<br>@if(! empty($contract))Contrat : {{ $contract }}@else Dossier : {{ $ticket->reference }}@endif</p>
<table>
<tr><th>Désignation</th><th class="r">Quantité</th><th class="r">Prix unitaire</th><th class="r">Remise</th><th class="r">Montant HT</th></tr>
@foreach($lines as $line)
<tr><td>{{ $line->description }}</td><td class="r">{{ rtrim(rtrim(number_format($line->quantity_milli / 1000, 3, ',', ' '), '0'), ',') }}</td>
<td class="r">{{ \App\Domains\Support\Money::format($line->unit_price) }}</td>
<td class="r">{{ $line->discount_bps ? ($line->discount_bps / 100).' %' : '' }}</td>
<td class="r">{{ \App\Domains\Support\Money::format($line->net) }}</td></tr>
@endforeach
<tr><td colspan="4" class="r">Total HT</td><td class="r">{{ \App\Domains\Support\Money::format($subtotal) }}</td></tr>
<tr><td colspan="4" class="r">Taxes</td><td class="r">{{ \App\Domains\Support\Money::format($tax) }}</td></tr>
<tr><th colspan="4" class="r">Total TTC</th><th class="r">{{ \App\Domains\Support\Money::format($total) }}</th></tr>
</table>
@foreach($notes as $note)<p>{{ $note }}</p>@endforeach
@if(! empty($signature))<p>Signature du client :<br><img src="{{ $signature }}" style="max-height:70px;max-width:220px;border:1px solid #c7cbd1" alt="Signature"></p>@endif
</body></html>
