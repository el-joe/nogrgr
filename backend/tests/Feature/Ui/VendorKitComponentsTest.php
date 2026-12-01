<?php

/*
| B2 vendor kit components (docs/plan/vendor-panel-redesign.md): product card (square media,
| contained image), theme card (scrolling preview), large modal, error state, form layout
| and enum-driven status pills.
*/

enum KitDemoStatus: string
{
    case Waiting = 'waiting';

    public function tone(): string
    {
        return 'warning';
    }

    public function label(): string
    {
        return 'Waiting for stock';
    }
}

it('renders the product card with a square media box and a contained full-size image', function (): void {
    $view = $this->blade('<x-ui::product-card image="/p.webp" name="Watch" summary="Fast seller" badge="Already added" chip-label="Cheaper by" chip-value="24%" price="$ 94.00" price-label="Door" side-value="12" side-label="Stock"><x-slot:actions><button>Add</button></x-slot:actions></x-ui::product-card>');

    $view->assertSee('aspect-square', false)
        ->assertSee('h-full w-full object-contain', false)
        ->assertDontSee('object-cover', false)
        ->assertSee('alt="Watch"', false)
        ->assertSee('Already added')
        ->assertSee('Cheaper by')
        ->assertSee('$ 94.00')
        ->assertSee('ui-product-card-actions', false)
        ->assertSee('data-layout="card"', false);
});

it('renders the product card row layout and an image placeholder', function (): void {
    $this->blade('<x-ui::product-card layout="row" name="Headphones" price="$ 10.00" />')
        ->assertSee('ui-product-card-row', false)
        ->assertSee('data-layout="row"', false)
        ->assertSee('data-icon="image"', false)
        ->assertDontSee('<img', false);
});

it('renders the theme card with a full-width scrolling preview, active pill and preview link', function (): void {
    $view = $this->blade('<x-ui::theme-card image="/shot.webp" name="Elora" description="Marketplace" active preview-url="/preview"><x-slot:actions><button>Apply</button></x-slot:actions></x-ui::theme-card>');

    $view->assertSee('data-theme-scroll', false)
        ->assertSee('data-theme-shot', false)
        ->assertSee('ui-theme-card-shot', false)
        ->assertSee('href="/preview"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('aria-current="true"', false)
        ->assertSee(__('ui.status.active'))
        ->assertSee(__('ui.theme_card.preview_open', ['name' => 'Elora']), false);

    $this->blade('<x-ui::theme-card name="Plain" />')
        ->assertSee('tabindex="0"', false)
        ->assertDontSee('aria-current', false);
});

it('renders the large modal with sticky header filters, scrolling body and footer note', function (): void {
    $this->blade('<x-ui::modal id="big" size="xl" title="Choose"><x-slot:filters><button>All</button></x-slot:filters>Body<x-slot:note>3 themes</x-slot:note><x-slot:footer><button>Apply</button></x-slot:footer></x-ui::modal>')
        ->assertSee('data-large', false)
        ->assertSee('data-size="xl"', false)
        ->assertSee('ui-modal-large', false)
        ->assertSee('max-w-[960px]', false)
        ->assertSee('ui-modal-filters', false)
        ->assertSee('ui-modal-note', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('data-sheet', false);

    $this->blade('<x-ui::modal id="wide" size="2xl" title="Wide">x</x-ui::modal>')->assertSee('max-w-[1140px]', false);
    $this->blade('<x-ui::modal id="small" title="Small">x</x-ui::modal>')->assertDontSee('data-large', false);
});

it('renders the error state with a retry hook', function (): void {
    $this->blade('<x-ui::error-state description="Could not load" retry-table="orders" />')
        ->assertSee('role="alert"', false)
        ->assertSee('data-retry', false)
        ->assertSee('data-retry-table="orders"', false)
        ->assertSee('Could not load')
        ->assertSee(__('ui.retry'));
});

it('renders the form layout with sections, method spoofing and a sticky actions bar', function (): void {
    $this->blade('<x-ui::form action="/save" method="PUT" width="narrow"><x-ui::form-section title="Details"><input name="a"></x-ui::form-section><x-ui::form-actions><button>Save</button></x-ui::form-actions></x-ui::form>')
        ->assertSee('data-ajax', false)
        ->assertSee('data-validate-blur', false)
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('max-w-[720px]', false)
        ->assertSee('md:grid-cols-2', false)
        ->assertSee('ui-form-actions', false);
});

it('drives the status pill from an enum tone() and label()', function (): void {
    $this->blade('<x-ui::status :status="$status" />', ['status' => KitDemoStatus::Waiting])
        ->assertSee('data-tone="warning"', false)
        ->assertSee('Waiting for stock');
});
