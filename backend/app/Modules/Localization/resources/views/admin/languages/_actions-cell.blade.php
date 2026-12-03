@if (auth('admin')->user()?->can('localization.languages.manage'))
    {{-- AI entries are disabled with the reason when the admin-translation provider cannot run (decision #187). --}}
    @php($aiUnavailable = $language->is_active ? \App\Modules\Ai\Support\AiActions::reason(\App\Modules\Ai\Enums\AiAction::AdminTranslation) : null)
    <div class="flex items-center justify-end gap-1">
        <x-ui::icon-button icon="edit" size="sm" :label="__('localization::admin.edit_named', ['name' => $language->name])" :href="route('admin.localization.languages.edit', $language)" />
        @if ($language->is_active || ! ($language->isCore() || $language->is_default))
            <x-ui::row-actions>
                <x-ui::dropdown-item icon="edit" :href="route('admin.localization.languages.edit', $language)">{{ __('localization::admin.edit') }}</x-ui::dropdown-item>
                @if ($language->is_active && $language->code !== \App\Modules\Localization\Models\Language::FALLBACK)
                    {{-- Decision #184: catalogue + static texts of the language in one go. --}}
                    @if ($aiUnavailable !== null)
                        <x-ui::dropdown-item icon="sparkles" :reason="$aiUnavailable" data-ai-unavailable>{{ __('localization::admin.languages.ai.generate') }}</x-ui::dropdown-item>
                    @else
                        <x-ui::dropdown-item icon="sparkles" data-ai-generate-start :data-url="route('admin.localization.ai-translation.generate')" :data-locale="$language->code" :data-ai-title="__('localization::admin.languages.ai.generate_title', ['language' => $language->name])" :data-ai-message="__('localization::admin.languages.ai.generate_message', ['language' => $language->name])" :data-ai-confirm="__('localization::admin.languages.ai.generate_confirm')">{{ __('localization::admin.languages.ai.generate') }}</x-ui::dropdown-item>
                    @endif
                @endif
                @if ($language->is_active)
                    {{-- ADM-091b: fill the central catalogue texts still missing in this language. --}}
                    @if ($aiUnavailable !== null)
                        <x-ui::dropdown-item icon="sparkles" :reason="$aiUnavailable" data-ai-unavailable>{{ __('ai::admin_translation.actions.translate_catalog') }}</x-ui::dropdown-item>
                    @else
                        <x-ui::dropdown-item icon="sparkles" data-ai-catalog-start :data-url="route('admin.localization.ai-translation.catalog')" :data-locale="$language->code" :data-ai-title="__('ai::admin_translation.actions.translate_catalog_title', ['language' => $language->name])" :data-ai-message="__('ai::admin_translation.actions.translate_catalog_message', ['language' => $language->name])" :data-ai-confirm="__('ai::admin_translation.actions.start')">{{ __('ai::admin_translation.actions.translate_catalog') }}</x-ui::dropdown-item>
                    @endif
                @endif
                @unless ($language->isCore() || $language->is_default)
                    <x-ui::dropdown-divider />
                    <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('localization::admin.languages.delete_message')" :data-confirm-title="__('localization::admin.languages.delete_title', ['name' => $language->name])" data-confirm-method="DELETE" :data-confirm-url="route('admin.localization.languages.destroy', $language)">{{ __('ui.delete') }}</x-ui::dropdown-item>
                @endunless
            </x-ui::row-actions>
        @endif
    </div>
@endif
