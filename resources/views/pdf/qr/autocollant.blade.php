{{-- Modèle 1 : autocollant carré 9 × 9 cm, 6 par page --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    @include('pdf.qr._base')
    <style>
        .sticker { width: 90mm; height: 90mm; border-radius: 6mm; background: #fff; overflow: hidden; border: 0.8mm solid {{ $c[600] }}; }
        .band { left: 0; top: 0; width: 90mm; height: 20mm; background: {{ $c[600] }}; }
        .name { left: 22mm; top: 4.6mm; width: 64mm; color: #fff; font-size: 11pt; font-weight: bold; line-height: 1.15; white-space: nowrap; overflow: hidden; }
        .tag { left: 22mm; top: 10.6mm; width: 64mm; color: #fff; font-size: 6.5pt; line-height: 1.2; opacity: 0.9; white-space: nowrap; overflow: hidden; }
        .qr { left: 21mm; top: 23mm; width: 46mm; height: 46mm; }
        .pill { left: 17mm; top: 71.5mm; width: 54mm; height: 6.5mm; padding-top: 2mm; border-radius: 4.25mm; background: {{ $c[600] }}; color: #fff; font-size: 13pt; font-weight: bold; line-height: 1; letter-spacing: 0.3mm; }
        .hint { left: 4mm; top: 82mm; width: 80mm; font-size: 6.4pt; color: #6b7280; }
    </style>
</head>
<body>
@foreach ($labels->chunk(6) as $page)
    <div class="page {{ $loop->last ? '' : 'break' }}">
        @foreach ($page->values() as $i => $label)
            <div class="abs sticker" style="left: {{ $i % 2 ? 110 : 10 }}mm; top: {{ 7.5 + intdiv($i, 2) * 96 }}mm;">
                <div class="abs band"></div>
                <div class="abs logo-box" style="left: 4mm; top: 3.5mm; width: 13mm; height: 13mm; line-height: 13mm;">
                    @if ($logo)<img src="{{ $logo }}" style="width: 12mm; height: 12mm; margin-top: 0.5mm;">@else<span class="initials" style="display: block; font-size: 10pt; line-height: 1; padding-top: 4.6mm;">{{ $establishment->initials() }}</span>@endif
                </div>
                <div class="abs name">{{ $establishment->name }}</div>
                <div class="abs tag">{{ $establishment->tagline ?: 'Scannez, commandez, régalez-vous' }}</div>
                <img class="abs qr" src="{{ $label['qr'] }}">
                <div class="abs pill center">TABLE {{ $label['table'] }} · {{ $label['letter'] }}</div>
                <div class="abs hint center">Scannez · Commandez · Payez au serveur</div>
            </div>
        @endforeach
    </div>
@endforeach
</body>
</html>
