{{-- Order photo(s) in an 80px square: one photo, or two stacked tiles for a multi-item order (1:75798). --}}
@props(['images' => []])
@php($images = array_values($images))
<span {{ $attributes->class(['sqa-thumbs', 'sqa-thumbs-stack' => count($images) > 1]) }}>
    @forelse (array_slice($images, 0, 2) as $image)
        <span class="sqa-thumb">
            @if ($image)
                <img src="{{ $image }}" alt="" width="80" height="80" loading="lazy" decoding="async">
            @else
                <x-ui::icon name="image" :size="20" />
            @endif
        </span>
    @empty
        <span class="sqa-thumb"><x-ui::icon name="image" :size="20" /></span>
    @endforelse
</span>
