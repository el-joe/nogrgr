{{-- One own-product variant row (VEN-016c); index "__INDEX__" inside the JS template. --}}
<fieldset class="grid gap-3 rounded-card border border-line p-4" data-variant-row>
    <legend class="sr-only">{{ __('catalog::vendor.own.variant') }}</legend>
    @if ($variant)
        <input type="hidden" name="variants[{{ $index }}][id]" value="{{ $variant->id }}">
    @endif
    @php($variantImage = $variant ? \App\Modules\Catalog\Services\Vendor\OwnProductService::variantImageUrl($variant) : null)
    <div class="flex flex-wrap items-center gap-3" data-variant-image>
        <div class="group/tile relative size-24 overflow-hidden rounded-control bg-subtle" data-variant-image-preview @unless ($variantImage) hidden @endunless>
            <img src="{{ $variantImage }}" alt="" class="ui-checker size-full object-contain" loading="lazy">
            <button type="button" data-variant-image-remove class="absolute end-1.5 top-1.5 grid size-7 place-items-center rounded-chip bg-surface/90 text-ink opacity-0 shadow-card transition-opacity group-hover/tile:opacity-100 [@media(hover:none)]:opacity-100 hover:text-danger focus-visible:opacity-100" aria-label="{{ __('ui.upload.remove_image') }}" title="{{ __('ui.upload.remove_image') }}">
                <x-ui::icon name="trash" :size="16" />
            </button>
        </div>
        <label for="variant-{{ $index }}-image" data-variant-image-add class="flex size-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-control border-[1.5px] border-dashed border-line-strong bg-subtle px-1 text-center text-xs font-medium text-ink-brand transition-colors hover:border-primary hover:bg-primary-subtle" @if ($variantImage) hidden @endif>
            <x-ui::icon name="image" :size="20" />
            {{ __('catalog::vendor.own.variant_image') }}
            <input type="file" id="variant-{{ $index }}-image" name="variants[{{ $index }}][image]" accept="image/png,image/jpeg,image/webp,image/avif,image/gif" class="sr-only" data-variant-image-input>
        </label>
        <input type="hidden" name="variants[{{ $index }}][remove_image]" value="0" data-variant-image-flag>
        <p class="max-w-xs text-xs text-ink-muted">{{ __('catalog::vendor.own.variant_image_hint') }}</p>
        <p class="w-full text-xs text-danger" data-error-for="variants.{{ $index }}.image"></p>
    </div>
    <div class="grid gap-3 md:grid-cols-2">
        @foreach ($locales as $code => $language)
            <x-ui::input :name="'variants['.$index.'][title]['.$code.']'" :id="'variant-'.$index.'-title-'.$code" :label="__('catalog::vendor.own.fields.variant_title', ['locale' => strtoupper($code)])" :value="$variant?->getTranslation('title', $code, false)" :required="$code === $fallback" :dir="$language['dir'] ?? 'ltr'" maxlength="120" />
        @endforeach
    </div>
    <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto_auto]">
        <x-ui::input :name="'variants['.$index.'][sku]'" :id="'variant-'.$index.'-sku'" :label="__('catalog::vendor.own.fields.sku')" :value="$variant?->sku" dir="ltr" />
        <x-ui::input :name="'variants['.$index.'][price]'" :id="'variant-'.$index.'-price'" type="number" step="0.01" min="0" :label="__('catalog::vendor.own.fields.base_price')" :value="$variant?->price?->toDecimal()" required dir="ltr" inputmode="decimal" />
        <x-ui::input :name="'variants['.$index.'][sale_price]'" :id="'variant-'.$index.'-sale'" type="number" step="0.01" min="0" :label="__('catalog::vendor.own.fields.sale_price')" :value="$variant?->sale_price?->toDecimal()" dir="ltr" inputmode="decimal" />
        <x-ui::input :name="'variants['.$index.'][stock]'" :id="'variant-'.$index.'-stock'" type="number" min="0" :label="__('catalog::vendor.edit.stock')" :value="$variant?->stock ?? 0" required dir="ltr" inputmode="numeric" />
        <x-ui::checkbox :name="'variants['.$index.'][is_active]'" :id="'variant-'.$index.'-active'" :label="__('catalog::vendor.products.active')" :checked="$variant?->is_active ?? true" unchecked-value="0" />
        <x-ui::icon-button icon="trash" :label="__('catalog::vendor.own.remove_variant')" data-variant-remove />
    </div>
</fieldset>
