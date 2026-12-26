<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17191c}h1{font-size:18px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border:1px solid #c7cbd1;padding:6px;text-align:left;vertical-align:top}</style></head><body>
<h1>Contrat {{ $contract->reference }} — rapport de {{ $month->format('m/Y') }}</h1>
@include('pdf.partials.issuer')
<p>{{ $tickets->count() }} dossier(s) sur la période.</p>
<table>
<tr><th>Dossier</th><th>Ouvert le</th><th>État</th><th>Terminé le</th><th>Délai tenu</th></tr>
@foreach($tickets as $ticket)
<tr><td>{{ $ticket->reference }}<br>{{ $ticket->description }}</td>
<td>{{ $tenant->localTime($ticket->created_at, 'd/m/Y') }}</td>
<td>{{ $ticket->status->label() }}</td>
<td>{{ $ticket->completed_at ? $tenant->localTime($ticket->completed_at, 'd/m/Y') : '' }}</td>
<td>{{ $ticket->completed_at && $ticket->due_at ? ($ticket->completed_at <= $ticket->due_at ? 'Oui' : 'Non') : '' }}</td></tr>
@endforeach
</table>
</body></html>
