{{-- Identité de l'établissement : $brand (Establishment|null) --}}
@php $shades = \App\Support\Branding::shades($brand?->brand_color); @endphp
<meta name="theme-color" content="{{ $shades[600] }}">
@if ($brand?->logoUrl())<link rel="icon" href="{{ $brand->logoUrl() }}">@endif
@if ($brand)<style>:root { {{ $brand->brandVars() }} }</style>@endif
