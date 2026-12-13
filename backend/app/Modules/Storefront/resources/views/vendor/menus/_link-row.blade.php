{{--
    One menu link row (Store design › Menus): drag handle, label + destination, on / off
    switch, ⋯ (edit / delete). $link (StoreMenuLink), $targets (StoreMenuService::targetOptions()),
    $canManage. A link whose destination is gone is hidden on the storefront and flagged here.
--}}
@php
    use App\Modules\Storefront\Enums\BuiltinStoreLink;
    use App\Modules\Storefront\Enums\MenuLinkTarget;

    $ref = (string) $link->target_ref;
    $destination = match ($link->target_type) {
        MenuLinkTarget::Page => $targets['pages'][$ref] ?? null,
        MenuLinkTarget::Category => $targets['categories'][$ref] ?? null,
        MenuLinkTarget::Product => '#'.$ref,
        MenuLinkTarget::Builtin => BuiltinStoreLink::tryFrom($ref)?->label(),
        MenuLinkTarget::Custom => $link->url,
    };
    $missing = $destination === null;
    $label = trim((string) $link->label) ?: ($missing || $link->target_type === MenuLinkTarget::Custom ? __('content::store_menus.links.untitled') : $destination);
@endphp
<li class="flex items-center gap-2 rounded-control border border-line bg-surface px-2 py-2 transition-shadow" data-id="{{ $link->id }}">
    @if ($canManage)
        <button type="button" class="grid size-8 shrink-0 cursor-grab place-items-center rounded-control text-ink-muted hover:bg-subtle hover:text-ink active:cursor-grabbing" data-drag-handle aria-label="{{ __('content::store_menus.links.drag', ['label' => $label]) }}" title="{{ __('content::store_menus.links.drag', ['label' => $label]) }}">
            <x-ui::icon name="menu" :size="16" />
        </button>
    @endif
    <span class="grid min-w-0 flex-1 gap-0.5">
        <span @class(['truncate text-sm font-medium', 'text-ink' => $link->is_active && ! $missing, 'text-ink-muted' => ! $link->is_active || $missing])>{{ $label }}</span>
        <span class="flex min-w-0 items-center gap-1.5 text-xs text-ink-secondary">
            <x-ui::badge>{{ $link->target_type->label() }}</x-ui::badge>
            @if ($missing)
                <span class="truncate text-warning">{{ __('content::store_menus.links.target_missing') }}</span>
            @else
                <span class="truncate" @if ($link->target_type === MenuLinkTarget::Custom) dir="ltr" @endif>{{ $destination }}</span>
                @if ($link->isExternal())<x-ui::icon name="link" :size="12" :label="__('content::store_menus.links.external')" />@endif
            @endif
        </span>
    </span>
    @if ($canManage)
        <x-ui::switch :name="'link_active_'.$link->id" :id="'menu-link-active-'.$link->id" :checked="$link->is_active" :url="vendor_route('store.menus.links.toggle', ['link' => $link->id])" field="is_active" :aria-label="__('content::store_menus.links.show_named', ['label' => $label])" />
        <x-ui::row-actions>
            <x-ui::dropdown-item icon="edit" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.links.edit', ['link' => $link->id])">{{ __('content::store_menus.links.edit') }}</x-ui::dropdown-item>
            <x-ui::dropdown-divider />
            <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('content::store_menus.links.delete_message')" :data-confirm-title="__('content::store_menus.links.delete_title')" data-confirm-method="DELETE" :data-confirm-url="vendor_route('store.menus.links.destroy', ['link' => $link->id])">{{ __('content::store_menus.links.delete') }}</x-ui::dropdown-item>
        </x-ui::row-actions>
    @else
        <x-ui::status :status="$link->is_active ? 'active' : 'inactive'">{{ __($link->is_active ? 'content::store_menus.links.active' : 'ui.status.inactive') }}</x-ui::status>
    @endif
</li>
