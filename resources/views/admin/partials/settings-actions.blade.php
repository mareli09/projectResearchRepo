{{--
  Save and "Reset to default" for one settings group. The reset button submits the separate form
  #reset-{group} at the end of the page (forms cannot be nested), which asks for confirmation first.
--}}
@php($isDefault = ! in_array($group, $changed, true))
<div class="{{ $class ?? '' }} flex flex-col gap-1.5">
    <div class="flex flex-wrap items-center gap-2">
        <x-button type="submit" variant="primary">{{ $label }}</x-button>
        @unless ($isDefault)
            <x-button type="submit" form="reset-{{ $group }}">Reset to default</x-button>
        @endunless
    </div>
    <p class="small text-muted">
        @if ($isDefault)<span class="pill pill-ok">Default</span>@else<span class="pill pill-warn">Changed</span>@endif
        Default: {{ \App\Domain\Admin\SystemSettings::defaultsText($group) }}.
    </p>
</div>
