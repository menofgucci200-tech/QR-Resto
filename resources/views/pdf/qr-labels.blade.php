<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #111; }
        table { width: 100%; border-collapse: separate; border-spacing: 6mm; }
        td { width: 50%; border: 1px dashed #bbb; border-radius: 4mm; text-align: center; padding: 5mm 3mm; vertical-align: top; }
        .name { font-size: 13pt; font-weight: bold; }
        .seat { font-size: 20pt; font-weight: bold; color: #c2410c; margin: 2mm 0; }
        .qr { width: 42mm; height: 42mm; }
        .hint { font-size: 9pt; color: #444; margin-top: 2mm; }
    </style>
</head>
<body>
@foreach ($labels->chunk(8) as $page)
    <table @if (! $loop->last) style="page-break-after: always" @endif>
        @foreach ($page->chunk(2) as $row)
            <tr>
                @foreach ($row as $label)
                    <td>
                        <div class="name">{{ $establishment->name }}</div>
                        <div class="seat">{{ $label['label'] }}</div>
                        <img class="qr" src="{{ $label['qr'] }}" alt="">
                        <div class="hint">Scannez pour voir le menu et commander</div>
                    </td>
                @endforeach
                @if ($row->count() === 1)<td style="border: none"></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
