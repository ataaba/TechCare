<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17191c}h1{font-size:18px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin:12px 0}td,th{border:1px solid #c7cbd1;padding:6px;text-align:left;vertical-align:top}.r{text-align:right}</style></head><body>
<h1>Compte rendu d'intervention — {{ $ticket->reference }}</h1>
@include('pdf.partials.issuer', ['issuer' => $tenant->issuer(), 'logo' => $tenant->logoDataUri()])
<table>
<tr><th>Client</th><td>{{ $ticket->contact_name }} — {{ $ticket->contact_phone }}</td></tr>
<tr><th>Terminé le</th><td>{{ $tenant->localTime($order->completed_at) }}</td></tr>
<tr><th>Temps passé</th><td>{{ intdiv($minutes, 60) }} h {{ str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) }}</td></tr>
</table>
@if($checklist->isNotEmpty())
<table><tr><th>Points contrôlés</th></tr>
@foreach($checklist as $item)<tr><td>{{ $item->done_at ? '✓' : '—' }} {{ $item->label }}</td></tr>@endforeach
</table>
@endif
<p>{!! nl2br(e($order->report)) !!}</p>
@if($signature)<p>Signature de {{ $order->signer_name }} :<br><img src="{{ $signature }}" style="max-height:70px;max-width:220px;border:1px solid #c7cbd1" alt="Signature"></p>@endif
</body></html>
