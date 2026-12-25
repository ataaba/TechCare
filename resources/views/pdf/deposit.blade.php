<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17191c}h1{font-size:18px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border:1px solid #c7cbd1;padding:6px;text-align:left;vertical-align:top}.r{text-align:right}</style></head><body>
<h1>Bon de dépôt {{ $reception->reference }}</h1>
@include('pdf.partials.issuer', ['issuer' => $tenant->issuer(), 'logo' => $tenant->logoDataUri()])
<table>
<tr><th>Dossier</th><td>{{ $ticket->reference }}</td></tr>
<tr><th>Client</th><td>{{ $ticket->contact_name }} — {{ $ticket->contact_phone }}</td></tr>
<tr><th>Date</th><td>{{ $tenant->localTime($reception->created_at) }}</td></tr>
<tr><th>Reçu par</th><td>{{ $agent ?: '—' }}</td></tr>
<tr><th>État</th><td>{{ $reception->condition }}</td></tr>
<tr><th>Accessoires</th><td>{{ $reception->accessories ?: '—' }}</td></tr>
<tr><th>Numéro de série</th><td>{{ $reception->serial_number ?: '—' }}</td></tr>
<tr><th>Défauts apparents</th><td>{{ $reception->visible_defects ?: '—' }}</td></tr>
</table>
<p>Signature du client :<br>@if($signature)<img src="{{ $signature }}" style="max-height:70px;max-width:220px;border:1px solid #c7cbd1" alt="Signature">@endif</p>
@if($tenant->setting('documents.deposit_terms'))<p>{{ $tenant->setting('documents.deposit_terms') }}</p>@endif
<img src="{{ $qr }}" width="110" alt="Suivi">
</body></html>
