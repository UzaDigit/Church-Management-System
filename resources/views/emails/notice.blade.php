<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#142E36;max-width:560px">
<div style="background:#1C3D47;color:#F4F1E6;padding:18px 22px;border-bottom:5px solid #E9B44C;font-size:18px;font-weight:bold">Kingdom Discipleship Training Centre</div>
<div style="padding:22px">
<p>Shalom NAME-HERE,</p>
@foreach ($items as $i)
<p style="font-size:18px;margin-bottom:4px"><b>{{ $i['sw'] }}</b></p>
<p style="color:#4B656C;margin-top:0">{{ $i['en'] }}</p>
@endforeach
@php($page = $items[0]['page'])
@if ($page[0] === '/')
<p><a href="{{ url($page) }}" style="color:#1F6B61;font-weight:bold">{{ url($page) }}</a></p>
@else
<p><a href="{{ url('/app/'.($page === 'home' ? '' : $page)) }}" style="background:#1F6B61;color:#ffffff;padding:12px 18px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block">Fungua KDTC / Open KDTC</a></p>
<p style="color:#4B656C;font-size:13px">Ukitaka kuacha kupokea barua pepe hizi: Wasifu wangu, kisha "Nitumie taarifa kwa barua pepe". / To stop these emails: My profile, then "Send me notices by email".</p>
@endif
</div></div>
