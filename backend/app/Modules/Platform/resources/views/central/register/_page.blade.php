{{--
    Central website page shell for the sign-up / registration pages: the site navbar
    (Figma Navbar 12:42345, with More+) + brand glow + the site footer (FOOTER 12:42562,
    no newsletter strip, as in the Sign Up frame 12:42223). Inputs: $title, $page (data-page hook
    that lazy-loads resources/js/central/register.js).
--}}
<x-layouts.central :title="$title">
    <div class="reg-page relative flex min-h-screen flex-col overflow-x-clip bg-white font-sans text-ink" data-page="{{ $page }}">
        <span class="reg-glow max-lg:hidden" aria-hidden="true"></span>
        <x-central::navbar />
        <main id="main" class="relative flex-1">
            @yield('content')
        </main>
        <x-central::footer :newsletter="false" />
    </div>
</x-layouts.central>
