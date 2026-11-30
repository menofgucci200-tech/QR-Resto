{{-- Styles communs aux supports QR (DomPDF : positionnement absolu en mm, pas de flexbox) --}}
<style>
    @page { margin: 0; size: A4 portrait; }
    * { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; }
    .page { position: relative; width: 210mm; height: 296.5mm; overflow: hidden; }
    .break { page-break-after: always; }
    .abs { position: absolute; }
    .center { text-align: center; }
    .logo-box { background: #fff; border-radius: 3mm; text-align: center; overflow: hidden; }
    .initials { font-weight: bold; color: {{ $c[700] }}; }
    .cut { border: 0.25mm dashed #c7c7c7; }
</style>
