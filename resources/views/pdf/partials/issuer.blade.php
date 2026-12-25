<div style="margin-bottom:10px">
@if($logo)<img src="{{ $logo }}" style="max-height:60px;max-width:180px" alt=""><br>@endif
<strong>{{ $issuer['name'] }}</strong><br>{{ $issuer['address'] }} {{ $issuer['phone'] }}
@if($issuer['tax_number'])<br>NINEA : {{ $issuer['tax_number'] }}@endif
</div>
