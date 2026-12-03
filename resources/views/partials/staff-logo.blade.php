{{-- Logo de l'établissement (ou ses initiales) : $brand, $size --}}
@if ($brand?->logoUrl())
    <img src="{{ $brand->logoUrl() }}" alt="" class="{{ $size }} shrink-0 rounded-xl border border-gray-100 object-contain">
@else
    <div class="{{ $size }} flex shrink-0 items-center justify-center rounded-xl bg-brand-600 text-sm font-bold text-white">{{ $brand?->initials() ?? 'QR' }}</div>
@endif
