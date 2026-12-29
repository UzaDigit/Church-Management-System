<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#142E36;max-width:560px">
<div style="background:#1C3D47;color:#F4F1E6;padding:18px 22px;border-bottom:5px solid #E9B44C;font-size:18px;font-weight:bold">Kingdom Discipleship Training Centre</div>
<div style="padding:22px">
<p>Shalom {{ $c->name }},</p>
<p>Hongera kwa kuhitimu {{ $c->courses()[0] }}. Cheti chako namba <b>{{ $c->number }}</b> kimeambatishwa kwenye barua pepe hii.</p>
@if ($c->token !== 'mfano')<p><a href="{{ $c->link() }}" style="background:#1F6B61;color:#ffffff;padding:12px 18px;border-radius:6px;text-decoration:none;font-weight:bold">Fungua cheti chako</a></p>@else<p><b>Huu ni mfano tu.</b></p>@endif
<p style="color:#4B656C">Congratulations on completing “{{ $c->courses()[1] }}”. Your certificate is attached.</p>
<p>Eng. Kabenda Balete<br>KDTC</p>
</div></div>
