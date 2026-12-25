<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><style>@page{margin:8px}body{font-family:DejaVu Sans,sans-serif;text-align:center;font-size:10px}</style></head><body>
<strong>{{ $ticket->reference }}</strong><br>{{ $reception->reference }}<br>
<img src="{{ $qr }}" width="130" alt="Suivi"><br>{{ $ticket->contact_name }}
</body></html>
