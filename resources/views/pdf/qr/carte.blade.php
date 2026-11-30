{{-- Modèle 3 : carte A6 avec photo de couverture, 4 par page (traits de coupe) --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    @include('pdf.qr._base')
    <style>
        .card { width: 105mm; height: 148.25mm; overflow: hidden; background: #fff; }
        .cover { left: 0; top: 0; width: 105mm; height: 46mm; background: {{ $c[600] }}; overflow: hidden; }
        .shade { left: 0; top: 0; width: 105mm; height: 46mm; background: {{ $c[700] }}; opacity: 0.35; }
        .deco1 { left: 62mm; top: -18mm; width: 55mm; height: 55mm; border-radius: 27.5mm; background: #fff; opacity: 0.1; }
        .deco2 { left: -15mm; top: 22mm; width: 45mm; height: 45mm; border-radius: 22.5mm; background: #000; opacity: 0.08; }
        .name { left: 6mm; top: 61mm; width: 93mm; font-size: 14pt; font-weight: bold; color: {{ $c[700] }}; line-height: 1.15; }
        .tag { left: 8mm; top: 68mm; width: 89mm; font-size: 7.5pt; color: #6b7280; }
        .qr { left: 30mm; top: 74.5mm; width: 45mm; height: 45mm; }
        .pill { left: 26mm; top: 121.5mm; width: 53mm; height: 6.1mm; padding-top: 1.9mm; border-radius: 4mm; background: {{ $c[600] }}; color: #fff; font-size: 12pt; font-weight: bold; line-height: 1; letter-spacing: 0.3mm; }
        .steps { left: 4mm; top: 131.2mm; width: 97mm; font-size: 6.8pt; color: #374151; }
        .steps b { color: {{ $c[700] }}; }
        .pay { left: 4mm; top: 136.8mm; width: 97mm; }
    </style>
</head>
<body>
@foreach ($labels->chunk(4) as $page)
    <div class="page {{ $loop->last ? '' : 'break' }}">
        @foreach ($page->values() as $i => $label)
            <div class="abs card cut" style="left: {{ $i % 2 ? 105 : 0 }}mm; top: {{ intdiv($i, 2) * 148.25 }}mm;">
                <div class="abs cover">
                    @if ($cover)
                        <img class="abs" src="{{ $cover }}" style="left: 0; top: 0; width: 105mm; height: 46mm;">
                        <div class="abs shade"></div>
                    @else
                        <div class="abs deco1"></div><div class="abs deco2"></div>
                    @endif
                </div>
                <div class="abs logo-box" style="left: 41mm; top: 34mm; width: 23mm; height: 23mm; line-height: 23mm; border-radius: 11.5mm; border: 0.8mm solid #fff;">
                    @if ($logo)<img src="{{ $logo }}" style="width: 18mm; height: 18mm; margin-top: 2.5mm;">@else<span class="initials" style="display: block; font-size: 14pt; line-height: 1; padding-top: 8.2mm;">{{ $establishment->initials() }}</span>@endif
                </div>
                <div class="abs name center">{{ $establishment->name }}</div>
                <div class="abs tag center">{{ $establishment->tagline ?: 'Scannez pour voir le menu et commander' }}</div>
                <img class="abs qr" src="{{ $label['qr'] }}">
                <div class="abs pill center">TABLE {{ $label['table'] }} · {{ $label['letter'] }}</div>
                <div class="abs steps center"><b>1</b> Scannez &nbsp;·&nbsp; <b>2</b> Commandez &nbsp;·&nbsp; <b>3</b> Payez au serveur</div>
                @if ($payments->isNotEmpty())
                    <div class="abs pay center">@foreach ($payments as $payment)<img src="{{ $payment['logo'] }}" style="width: 6.5mm; height: 6.5mm; margin: 0 0.6mm;">@endforeach</div>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
