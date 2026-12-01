<?php

/*
| x-ui::row-actions: the kebab every vendor list row and product card uses. The shared
| dropdown behaviour (panels/ui/dropdown.js) relies on this markup.
*/

it('renders the kebab trigger and menu with menu aria attributes and the floating hook', function (): void {
    $view = $this->blade(
        '<x-ui::row-actions label="Actions for Tee" id="ra-test"><x-ui::dropdown-item icon="edit" href="/admin/x">Edit</x-ui::dropdown-item></x-ui::row-actions>'
    );

    $view->assertSee('data-dropdown-float', false)
        ->assertSee('data-dropdown-trigger', false)
        ->assertSee('aria-haspopup="menu"', false)
        ->assertSee('aria-expanded="false"', false)
        ->assertSee('aria-controls="ra-test"', false)
        ->assertSee('aria-label="Actions for Tee"', false)
        ->assertSee('id="ra-test"', false)
        ->assertSee('role="menu"', false)
        ->assertSee('role="menuitem"', false);
});

it('gives every kebab its own menu id', function (): void {
    $html = (string) $this->blade('<x-ui::row-actions><x-ui::dropdown-item>One</x-ui::dropdown-item></x-ui::row-actions><x-ui::row-actions><x-ui::dropdown-item>Two</x-ui::dropdown-item></x-ui::row-actions>');

    preg_match_all('/aria-controls="(ra-[^"]+)"/', $html, $controls);
    preg_match_all('/id="(ra-[^"]+)"/', $html, $ids);

    expect($controls[1])->toHaveCount(2)
        ->and(array_unique($controls[1]))->toHaveCount(2)
        ->and($ids[1])->toEqualCanonicalizing($controls[1]);
});
