{{-- Modèle 2 : chevalet de table. A4 plié en deux ; la moitié haute est retournée pour être lisible de l'autre côté. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    @include('pdf.qr._base')
    <style>
        .face { left: 0; width: 210mm; height: 148mm; }
        .flip { transform: rotate(180deg); }
        .panel { left: 0; top: 0; width: 74mm; height: 148mm; background: {{ $c[600] }}; color: #fff; }
        .deco1 { left: 40mm; top: -20mm; width: 60mm; height: 60mm; border-radius: 30mm; background: #fff; opacity: 0.08; }
        .deco2 { left: -25mm; top: 105mm; width: 70mm; height: 70mm; border-radius: 35mm; background: #000; opacity: 0.08; }
        .pname { left: 10mm; top: 42mm; width: 56mm; font-size: 16pt; font-weight: bold; line-height: 1.15; }
        .ptag { left: 10mm; top: 64mm; width: 56mm; font-size: 8.5pt; line-height: 1.35; opacity: 0.9; }
        .ptable { left: 10mm; top: 95mm; width: 56mm; font-size: 8pt; letter-spacing: 0.8mm; opacity: 0.85; }
        .pseat { left: 10mm; top: 100mm; width: 60mm; font-size: 38pt; font-weight: bold; line-height: 1.1; }
        .title { left: 86mm; top: 14mm; width: 114mm; font-size: 17pt; font-weight: bold; color: {{ $c[700] }}; line-height: 1.2; }
        .sub { left: 86mm; top: 23.5mm; width: 114mm; font-size: 8.5pt; color: #6b7280; }
        .qrbox { left: 86mm; top: 33mm; width: 62mm; height: 62mm; padding: 3mm; border: 0.6mm solid {{ $c[100] }}; border-radius: 4mm; }
        .steps { left: 157mm; top: 36mm; width: 46mm; }
        .step { height: 19mm; }
        .num { display: inline-block; width: 7mm; height: 7mm; border-radius: 3.5mm; background: {{ $c[600] }}; color: #fff; font-size: 9pt; font-weight: bold; text-align: center; line-height: 7mm; vertical-align: top; }
        .stxt { display: inline-block; width: 37mm; margin-left: 1.5mm; font-size: 8.5pt; line-height: 1.3; vertical-align: top; }
        .stxt b { color: {{ $c[700] }}; }
        .pay { left: 86mm; top: 104mm; width: 114mm; font-size: 7.5pt; color: #4b5563; line-height: 1.4; border-top: 0.3mm solid #e5e7eb; padding-top: 2.5mm; }
        .paylogo { display: inline-block; width: 16mm; margin-right: 0; text-align: center; font-size: 5.5pt; color: #6b7280; line-height: 1.3; vertical-align: top; }
        .fold { left: 8mm; top: 148mm; width: 194mm; border-top: 0.3mm dashed #b0b0b0; }
        .foldtxt { left: 0; top: 145.3mm; width: 210mm; font-size: 5.5pt; color: #9ca3af; }
    </style>
</head>
<body>
@foreach ($labels as $label)
    <div class="page {{ $loop->last ? '' : 'break' }}">
        @foreach (['abs face flip" style="top: 0;', 'abs face" style="top: 148.5mm;'] as $face)
            <div class="{!! $face !!}">
                <div class="abs panel">
                    <div class="abs deco1"></div><div class="abs deco2"></div>
                    <div class="abs logo-box" style="left: 10mm; top: 12mm; width: 24mm; height: 24mm; line-height: 24mm; border-radius: 5mm;">
                        @if ($logo)<img src="{{ $logo }}" style="width: 22mm; height: 22mm; margin-top: 1mm;">@else<span class="initials" style="display: block; font-size: 16pt; line-height: 1; padding-top: 9mm;">{{ $establishment->initials() }}</span>@endif
                    </div>
                    <div class="abs pname">{{ $establishment->name }}</div>
                    @if ($establishment->tagline)<div class="abs ptag">{{ $establishment->tagline }}</div>@endif
                    <div class="abs ptable">TABLE</div>
                    <div class="abs pseat">{{ $label['table'] }} · {{ $label['letter'] }}</div>
                </div>
                <div class="abs title">Scannez pour commander</div>
                <div class="abs sub">Le menu s’ouvre sur votre téléphone, sans application.</div>
                <div class="abs qrbox"><img src="{{ $label['qr'] }}" style="width: 62mm; height: 62mm;"></div>
                <div class="abs steps">
                    <div class="step"><span class="num">1</span><span class="stxt"><b>Scannez</b><br>ce QR code avec l’appareil photo</span></div>
                    <div class="step"><span class="num">2</span><span class="stxt"><b>Commandez</b><br>et choisissez votre paiement</span></div>
                    <div class="step"><span class="num">3</span><span class="stxt"><b>Payez au serveur</b><br>votre commande part en cuisine</span></div>
                </div>
                @if ($payments->isNotEmpty())
                    <div class="abs pay">
                        <div style="margin-bottom: 1.8mm;"><b>Paiements acceptés</b></div>
                        @foreach ($payments as $payment)
                            <span class="paylogo"><img src="{{ $payment['logo'] }}" style="width: 10mm; height: 10mm;"><br>{{ $payment['label'] }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
        <div class="abs fold"></div>
        <div class="abs foldtxt center">— plier ici —</div>
    </div>
@endforeach
</body>
</html>
