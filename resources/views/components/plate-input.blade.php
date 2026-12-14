{{-- Davlat raqami inputi: xulqi resources/js/plate-input.js da. --}}
<x-input {{ $attributes->merge([
    'data-plate-input' => true,
    'autocapitalize' => 'characters',
    'autocomplete' => 'off',
    'spellcheck' => 'false',
]) }} />
