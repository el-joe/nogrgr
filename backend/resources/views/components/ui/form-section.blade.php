{{--
    Form section card (vendor form card r24): title + description, then a grid that is two
    columns from md up and one column on phones. columns="1" keeps a single column;
    a field spans both with class="md:col-span-2".
--}}
@props(['title' => null, 'description' => null, 'columns' => 2])
<section {{ $attributes->class(['ui-form-section grid gap-5 rounded-[24px] bg-surface p-4 sm:p-6']) }}>
    @if ($title || $description)
        <header class="grid gap-1">
            @if ($title)
                <h2 class="ui-form-section-title text-xl font-semibold text-ink">{{ $title }}</h2>
            @endif
            @if ($description)
                <p class="text-sm text-ink-muted">{{ $description }}</p>
            @endif
        </header>
    @endif
    <div @class(['grid gap-4', 'md:grid-cols-2 md:gap-x-6' => (int) $columns === 2])>
        {{ $slot }}
    </div>
</section>
