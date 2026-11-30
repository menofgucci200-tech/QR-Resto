@props(['type'])
{{-- Logo d'un moyen de paiement (App\Enums\PaymentType) --}}
<img src="{{ $type->logoUrl() }}" alt="" loading="lazy" {{ $attributes->merge(['class' => 'shrink-0 rounded-lg object-cover ring-1 ring-black/5']) }}>
