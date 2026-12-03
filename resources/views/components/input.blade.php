{{-- Labelled input with its error written next to the field (CLAUDE.md §14 WCAG 2.2 AA). --}}
{{-- Password fields get a show/hide button (reveal=false turns it off); the handler is in resources/js/app.js. --}}
@props(['name', 'label', 'type' => 'text', 'hint' => null, 'bag' => 'default', 'errorKey' => null, 'reveal' => true])
@php
    $key = $errorKey ?? $name;
    $error = $errors->getBag($bag)->first($key);
    $id = $attributes->get('id', 'f-'.str_replace(['[', ']', '.'], '-', $name));
    $reveal = $type === 'password' && $reveal;
    // "Show password", "Show new API key", but "Show OpenAI API key" keeps its capitals.
    $revealName = preg_match('/^[A-Z][a-z]+\b/', $label) ? lcfirst($label) : $label;
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">{{ $label }}</label>
    @if ($reveal)<div class="pw-wrap">@endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($name, $attributes->get('value')) }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-err" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif
        {{ $attributes->except(['value', 'id'])->merge(['class' => 'w-full min-h-11 rounded-md border bg-surface px-3 '.($reveal ? 'pr-12 ' : '').($error ? 'border-bad' : 'border-line')]) }}>
    @if ($reveal)
        <button type="button" class="pw-toggle" data-reveal="{{ $id }}" aria-controls="{{ $id }}" aria-pressed="false"
            aria-label="Show {{ $revealName }}" title="Show {{ $revealName }}">
            <svg class="eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-shut" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.9 17.9A10.4 10.4 0 0 1 12 19c-6.4 0-10-7-10-7a18.5 18.5 0 0 1 5.1-5.9M9.9 5.2A9.6 9.6 0 0 1 12 5c6.4 0 10 7 10 7a18.6 18.6 0 0 1-2.2 3.2M14.1 14.1a3 3 0 1 1-4.2-4.2"/><path d="M2 2l20 20"/></svg>
        </button>
    </div>
    @endif
    @if ($hint && ! $error)<p id="{{ $id }}-hint" class="text-[13px] text-muted">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-err" class="field-error">{{ $error }}</p>@endif
</div>
