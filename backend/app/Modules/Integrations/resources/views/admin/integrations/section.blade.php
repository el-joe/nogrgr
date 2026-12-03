{{--
    Admin › Integrations › one settings tab (ADM-100d Mail, 100e Google login, 100f Apple
    login, 100h Reverb/Pusher, 100j Cloudflare/DNS, AI (provider per action, models per
    task, capability matrix — decision #187), Neozena, Geocoding —
    Figma Admin Panel 53:18783 / 79:87472), and Admin › Settings › Platform tabs (billing,
    commerce, domains — decision #69, same card layout without status / test).
    One form per tab; secrets masked; test result inline + toast.
--}}
@php
    use App\Modules\Ai\Enums\AiAction;
    use App\Modules\Ai\Enums\AiProvider;
    use App\Modules\Ai\Services\Providers\AiCapabilityMap;
    use App\Modules\Ai\Support\AiActions;
    use App\Modules\Integrations\Enums\IntegrationSection;

    /** @var IntegrationSection $section */
    $business = $section->isBusiness();
    $canManage = (bool) auth('admin')->user()?->can($business ? 'settings.manage' : 'integrations.manage');
    $base = 'integrations::admin.sections.'.$section->value;
    $fields = collect($section->fields())->keyBy('key');
    $testUrl = $business ? null : route('admin.integrations.test', $section);
@endphp
<x-layouts.panel surface="admin" :title="$section->label().' · '.__($business ? 'integrations::admin.platform.title' : 'integrations::admin.title')" data-page="admin-integrations">
    @include($business ? 'integrations::admin.integrations._platform-header' : 'integrations::admin.integrations._header', ['active' => $section->value])

    <form id="integration-form" method="POST" action="{{ route($section->route('update'), $section) }}" enctype="multipart/form-data" data-ajax data-unsaved-form novalidate class="grid gap-6">
        @csrf
        @method('PUT')

        @if ($section === IntegrationSection::Ai)
            {{-- OpenAI speech endpoint shutdown (decision #215 j / #219): ad voice-over runs behind VoiceOverEngine; a Realtime-API engine replaces it before the date. --}}
            @php
                $speechShutdown = \Illuminate\Support\Carbon::create(2027, 1, 6)->startOfDay();
            @endphp
            <div class="flex items-start gap-3 rounded-card border border-warning/40 bg-warning-bg px-4 py-3" role="note" data-ai-speech-warning>
                <x-ui::icon name="alert-triangle" :size="20" class="mt-0.5 shrink-0 text-warning" />
                <div class="grid min-w-0 gap-0.5">
                    <p class="text-sm font-medium text-ink">{{ now()->lt($speechShutdown) ? __($base.'.speech_warning_title', ['days' => (int) now()->startOfDay()->diffInDays($speechShutdown)]) : __($base.'.speech_shutdown_title') }}</p>
                    <p class="text-[13px] text-ink-secondary">{{ now()->lt($speechShutdown) ? __($base.'.speech_warning_body') : __($base.'.speech_shutdown_body') }}</p>
                </div>
            </div>

            {{-- Provider per AI action (decision #187): only providers able to do the action are offered. --}}
            <x-ui::card>
                <div class="mb-5 flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink"><x-ui::icon :name="$section->icon()" :size="20" /></span>
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-ink">{{ __($base.'.actions_title') }}</h2>
                        <p class="text-[13px] text-ink-secondary">{{ __($base.'.actions_description') }}</p>
                    </div>
                </div>
                <div class="grid gap-6">
                    @foreach (collect(AiAction::cases())->groupBy(fn (AiAction $action): string => $action->group()) as $group => $actions)
                        <fieldset class="grid gap-3">
                            <legend class="mb-1 text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __($base.'.groups.'.$group) }}</legend>
                            <div class="grid gap-x-5 gap-y-4 md:grid-cols-2">
                                @foreach ($actions as $action)
                                    @php
                                        $field = $fields[$action->settingKey()];
                                        $state = AiActions::unavailable($action);
                                        $single = count($field->options) === 1;
                                    @endphp
                                    <div class="grid gap-1.5" data-ai-action="{{ $action->value }}">
                                        <x-ui::select :name="$field->key" :label="$action->label()" :options="$field->options" :selected="$form[$field->key]['value']" required :search="false" :disabled="! $canManage"
                                            :helper="$action->description().($single ? ' '.__($base.'.only_provider', ['provider' => array_values($field->options)[0]]) : '')" />
                                        <p class="flex items-start gap-1.5 text-xs {{ $state === null ? 'text-success' : 'text-warning' }}" data-ai-action-state>
                                            <x-ui::icon :name="$state === null ? 'check-circle' : 'alert-triangle'" :size="14" class="mt-0.5 shrink-0" />
                                            <span>{{ $state === null ? __($base.'.state.ready') : __($base.'.state.unavailable').' — '.$state->reason }}</span>
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </x-ui::card>

            <div class="grid items-start gap-6 lg:grid-cols-2">
                @foreach (AiProvider::llm() as $provider)
                    <x-ui::card>
                        <div class="mb-5 flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink"><x-ui::icon :name="$provider === AiProvider::OpenAi ? 'openai' : 'server'" :size="20" /></span>
                                <div class="min-w-0">
                                    <h3 class="text-base font-semibold text-ink">{{ $provider->label() }}</h3>
                                    <p class="text-[13px] text-ink-secondary">{{ __($base.'.providers.'.$provider->value) }}</p>
                                </div>
                            </div>
                            @include('integrations::admin.integrations._status', ['key' => $provider->value, 'status' => $statuses[$provider->value]['status']])
                        </div>
                        <div class="grid gap-5">
                            @foreach (['base_url', 'api_key'] as $suffix)
                                @include('integrations::admin.integrations._field', ['field' => $fields[$provider->value.'_'.$suffix], 'state' => $form[$provider->value.'_'.$suffix], 'editable' => $canManage])
                            @endforeach
                        </div>
                        <h4 class="mb-3 mt-6 text-sm font-semibold text-ink">{{ __($base.'.models_title') }}</h4>
                        <div class="grid gap-5 {{ count($provider->tasks()) > 1 ? 'sm:grid-cols-2' : '' }}">
                            @foreach ($provider->tasks() as $task)
                                @include('integrations::admin.integrations._field', ['field' => $fields[$provider->value.'_'.$task->configKey()], 'state' => $form[$provider->value.'_'.$task->configKey()], 'editable' => $canManage])
                            @endforeach
                        </div>
                        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            @include('integrations::admin.integrations._last-test', ['key' => $provider->value, 'last' => $statuses[$provider->value]['last']])
                            @if ($canManage)
                                <x-ui::button variant="secondary" size="sm" icon="zap" data-integration-test="{{ $testUrl }}" data-test-target="{{ $provider->value }}">{{ __('integrations::admin.test.button') }}</x-ui::button>
                            @endif
                        </div>
                    </x-ui::card>
                @endforeach
            </div>

            {{-- Python AI worker (decision #215): price scraper + CLIP image embeddings; no provider keys. --}}
            @php
                $workerClient = app(\App\Modules\Ai\Services\Worker\PythonWorkerClient::class);
                $workerHealth = $workerClient->isConfigured() ? $workerClient->health() : null;
            @endphp
            <x-ui::card id="ai-worker" data-ai-worker>
                <div class="mb-5 flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink"><x-ui::icon name="layers" :size="20" /></span>
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold text-ink">{{ __($base.'.worker_title') }}</h3>
                            <p class="text-[13px] text-ink-secondary">{{ __($base.'.providers.local') }}</p>
                        </div>
                    </div>
                    @include('integrations::admin.integrations._status', ['key' => AiProvider::Local->value, 'status' => $statuses[AiProvider::Local->value]['status']])
                </div>
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach (['local_base_url', 'local_api_key', 'local_timeout', 'local_long_timeout'] as $key)
                        @include('integrations::admin.integrations._field', ['field' => $fields[$key], 'state' => $form[$key], 'editable' => $canManage])
                    @endforeach
                </div>
                @if (session('worker_secret'))
                    <div class="mt-5 grid gap-2 rounded-control border border-success/40 bg-success/5 p-4" data-ai-worker-secret>
                        <p class="text-sm font-medium text-ink">{{ __($base.'.worker_secret_generated') }}</p>
                        <div class="flex items-center gap-2">
                            <code class="ui-control min-w-0 flex-1 truncate text-[13px]" dir="ltr">NOGRGR_WORKER_SECRET={{ session('worker_secret') }}</code>
                            <x-ui::icon-button icon="copy" :label="__($base.'.worker_secret_copy')" data-copy-text="NOGRGR_WORKER_SECRET={{ session('worker_secret') }}" />
                        </div>
                        <p class="text-xs text-ink-secondary">{{ __($base.'.worker_secret_steps') }}</p>
                    </div>
                @endif
                <p class="mt-3 text-xs text-ink-secondary">{{ __($base.'.worker_no_keys') }}</p>
                <h4 class="mb-3 mt-6 text-sm font-semibold text-ink">{{ __($base.'.worker_capabilities') }}</h4>
                @if ($workerHealth === null)
                    <p class="text-xs text-ink-secondary" data-ai-worker-state>{{ __('ai::providers.worker.not_configured') }}</p>
                @elseif (! $workerHealth->reachable)
                    <p class="flex items-start gap-1.5 text-xs text-warning" data-ai-worker-state>
                        <x-ui::icon name="alert-triangle" :size="14" class="mt-0.5 shrink-0" />
                        <span>{{ $workerHealth->error === __('ai::providers.worker.secret_mismatch') ? $workerHealth->error : __('ai::providers.worker.unreachable') }}</span>
                    </p>
                @else
                    <ul class="grid gap-2 sm:grid-cols-2" data-ai-worker-capabilities>
                        @foreach ($workerHealth->lines() as $line)
                            <li class="flex items-start gap-2 rounded-control border border-line px-3 py-2 text-sm" data-capability="{{ $line['key'] }}" data-available="{{ $line['available'] ? '1' : '0' }}">
                                <x-ui::icon :name="$line['available'] ? 'check-circle' : 'x'" :size="16" class="mt-0.5 shrink-0 {{ $line['available'] ? 'text-success' : 'text-ink-muted' }}" />
                                <span class="min-w-0">
                                    <span class="block font-medium text-ink">{{ __('ai::providers.worker.capabilities.'.$line['key']) }}</span>
                                    <span class="block break-words text-xs text-ink-secondary" dir="ltr">{{ $line['detail'] !== '' ? $line['detail'] : __($base.'.matrix_no') }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-ink-secondary">{{ __($base.'.worker_checked', ['time' => \Illuminate\Support\Carbon::parse($workerHealth->checkedAt)->diffForHumans()]) }}</p>
                @endif
                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                    @include('integrations::admin.integrations._last-test', ['key' => AiProvider::Local->value, 'last' => $statuses[AiProvider::Local->value]['last']])
                    @if ($canManage)
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui::button variant="ghost" size="sm" icon="key" type="submit" form="ai-worker-secret-form">{{ __($base.'.worker_secret_generate') }}</x-ui::button>
                            <x-ui::button variant="secondary" size="sm" icon="zap" data-integration-test="{{ $testUrl }}" data-test-target="{{ AiProvider::Local->value }}">{{ __($base.'.worker_check') }}</x-ui::button>
                        </div>
                    @endif
                </div>
            </x-ui::card>
            <p class="text-xs text-ink-secondary">{{ __($base.'.save_first') }}</p>

            @if (Route::has('admin.ai.retailers.index'))
                <x-ui::card>
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink"><x-ui::icon name="tag" :size="20" /></span>
                            <div class="min-w-0">
                                <h2 class="text-base font-semibold text-ink">{{ __($base.'.retailers_title') }}</h2>
                                <p class="text-[13px] text-ink-secondary">{{ __($base.'.retailers_description') }}</p>
                            </div>
                        </div>
                        <x-ui::button variant="secondary" icon="arrow-right" :href="route('admin.ai.retailers.index')">{{ __($base.'.retailers_open') }}</x-ui::button>
                    </div>
                </x-ui::card>
            @endif

            {{-- Read-only capability matrix: AI action × provider (AiCapabilityMap). --}}
            <x-ui::card>
                <div class="mb-4">
                    <h2 class="text-base font-semibold text-ink">{{ __($base.'.matrix_title') }}</h2>
                    <p class="text-[13px] text-ink-secondary">{{ __($base.'.matrix_description') }}</p>
                </div>
                <div class="relative overflow-x-auto rounded-card border border-line">
                    <table class="w-full min-w-[560px] text-start text-sm" data-ai-matrix>
                        <thead class="bg-subtle text-xs text-ink-secondary">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-start font-medium">{{ __($base.'.matrix_action') }}</th>
                                @foreach (AiProvider::cases() as $provider)
                                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ $provider->label() }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach (AiCapabilityMap::matrix() as $row)
                                <tr>
                                    <th scope="row" class="px-4 py-3 text-start font-medium text-ink">{{ $row['action']->label() }}</th>
                                    @foreach ($row['cells'] as $cell)
                                        <td class="px-4 py-3 align-top">
                                            <span class="inline-flex items-start gap-1.5 {{ $cell['supported'] ? 'text-success' : 'text-ink-secondary' }}">
                                                <x-ui::icon :name="$cell['supported'] ? 'check' : 'x'" :size="16" class="mt-0.5 shrink-0" />
                                                <span>{{ $cell['supported'] ? __($base.'.matrix_yes') : __($base.'.matrix_no').' — '.$cell['reason'] }}</span>
                                            </span>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui::card>
        @else
            <x-ui::card class="max-w-3xl">
                <div class="mb-5 flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink"><x-ui::icon :name="$section->icon()" :size="20" /></span>
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-ink">{{ __($base.'.title') }}</h2>
                            <p class="text-[13px] text-ink-secondary">{{ __($base.'.description') }}</p>
                        </div>
                    </div>
                    @unless ($business)
                        @include('integrations::admin.integrations._status', ['key' => $section->value, 'status' => $statuses['']['status']])
                    @endunless
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                    @foreach ($section->fields() as $field)
                        @include('integrations::admin.integrations._field', ['field' => $field, 'state' => $form[$field->key], 'editable' => $canManage])
                    @endforeach

                    @if ($redirectUri)
                        <div class="grid gap-1.5 md:col-span-2">
                            <span class="text-sm font-medium text-ink">{{ __('integrations::admin.redirect_uri') }}</span>
                            <div class="flex items-center gap-2">
                                <code class="ui-control min-w-0 flex-1 truncate text-[13px]" dir="ltr">{{ $redirectUri }}</code>
                                <x-ui::icon-button icon="copy" :label="__('integrations::admin.copy_redirect')" data-copy-text="{{ $redirectUri }}" />
                            </div>
                            <span class="text-xs text-ink-secondary">{{ __($base.'.redirect_help') }}</span>
                        </div>
                    @endif
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                    @if ($business)
                        <span></span>
                    @elseif ($section === IntegrationSection::Mail)
                        <span class="text-xs text-ink-secondary">{{ __($base.'.test_help') }}</span>
                    @else
                        @include('integrations::admin.integrations._last-test', ['key' => $section->value, 'last' => $statuses['']['last']])
                    @endif
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($canManage)
                            @if ($business)
                            @elseif ($section === IntegrationSection::Mail)
                                <x-ui::button variant="ghost" icon="mail" data-overlay-open="mail-test-modal">{{ __('integrations::admin.mail.send_test') }}</x-ui::button>
                            @else
                                <x-ui::button variant="ghost" icon="zap" data-integration-test="{{ $testUrl }}">{{ __($base.'.test') }}</x-ui::button>
                            @endif
                            <x-ui::button type="submit" icon="check">{{ __('integrations::admin.save') }}</x-ui::button>
                        @endif
                    </div>
                </div>
            </x-ui::card>
        @endif

        @if ($section === IntegrationSection::Ai && $canManage)
            <div class="flex justify-end">
                <x-ui::button type="submit" icon="check">{{ __('integrations::admin.save') }}</x-ui::button>
            </div>
        @endif
    </form>

    @if ($section === IntegrationSection::Ai && $canManage)
        {{-- Outside the settings form: rotating the secret never saves unsaved edits. --}}
        <form id="ai-worker-secret-form" method="POST" action="{{ route('admin.integrations.ai.worker-secret') }}" class="hidden">
            @csrf
        </form>
    @endif

    @if ($section === IntegrationSection::Mail && $canManage)
        <x-ui::modal id="mail-test-modal" :title="__('integrations::admin.mail.send_test')" :subtitle="__('integrations::admin.mail.test_modal_help')" close-on-success>
            <form id="mail-test-form" method="POST" action="{{ $testUrl }}" data-ajax novalidate class="grid gap-4">
                @csrf
                <x-ui::input name="email" type="email" :label="__('integrations::admin.mail.test_recipient')" :value="auth('admin')->user()?->email" required dir="ltr" icon="mail" />
            </form>
            <x-slot:footer>
                <x-ui::button variant="secondary" data-overlay-close>{{ __('ui.cancel') }}</x-ui::button>
                <x-ui::button type="submit" form="mail-test-form" icon="mail">{{ __('integrations::admin.mail.send') }}</x-ui::button>
            </x-slot:footer>
        </x-ui::modal>
    @endif
</x-layouts.panel>
