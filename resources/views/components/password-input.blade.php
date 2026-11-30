@props(['id' => 'password', 'model' => 'password', 'autocomplete' => 'current-password'])
{{-- Champ mot de passe avec un œil pour afficher / masquer la saisie --}}
<div x-data="{ show: false }" class="relative">
    <input id="{{ $id }}" type="password" :type="show ? 'text' : 'password'" wire:model="{{ $model }}" autocomplete="{{ $autocomplete }}"
        autocapitalize="off" spellcheck="false" {{ $attributes->merge(['class' => 'input pr-11!']) }}>
    <button type="button" @click="show = !show; $nextTick(() => $el.previousElementSibling.focus())"
        aria-controls="{{ $id }}" aria-label="Afficher le mot de passe" :aria-label="show ? 'Masquer le mot de passe' : 'Afficher le mot de passe'"
        :aria-pressed="show.toString()" :title="show ? 'Masquer' : 'Afficher'"
        class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-gray-400 transition hover:text-gray-700 focus-visible:text-brand-700 focus-visible:outline-none">
        <svg x-show="!show" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
        </svg>
        <svg x-show="show" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-2.4 3.3M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.9 9.9 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/>
        </svg>
    </button>
</div>
