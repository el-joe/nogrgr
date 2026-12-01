{{--
    Heading of the Souqify account pages (1:75718, 1:75734, 1:75862, 1:75976): breadcrumbs
    over the 40px page title; the slot sits at the end of the title row (search, actions).
    $trail: list of [label, url] before the current page; phones show the title in the app bar.
--}}
@props(['title', 'current', 'trail' => [], 'heading' => true])
<header class="sqa-head">
    <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sqa-crumbs">
        <ol>
            @foreach (array_merge([[__st('shell.home'), route('storefront.home')]], $trail) as [$label, $url])
                <li><a href="{{ $url }}">{{ $label }}</a><span class="sqa-ico sqa-ico-crumb rtl:-scale-x-100" aria-hidden="true"></span></li>
            @endforeach
            <li><span aria-current="page">{{ $current }}</span></li>
        </ol>
    </nav>
    @if ($heading)
        <div class="sqa-titlerow">
            <h1>{{ $title }}</h1>
            {{ $slot }}
        </div>
    @endif
</header>
