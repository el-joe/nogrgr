<x-ui::badge :tone="$retailer->is_active ? 'success' : 'neutral'">{{ __($retailer->is_active ? 'ai::retailers.active' : 'ai::retailers.inactive') }}</x-ui::badge>
