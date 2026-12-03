<?php

namespace App\Modules\Localization\Http\Controllers\Admin;

use App\Modules\Localization\DataTables\LanguagesDataTable;
use App\Modules\Localization\DTOs\LanguageData;
use App\Modules\Localization\Enums\ActiveState;
use App\Modules\Localization\Events\LanguageGenerationRequested;
use App\Modules\Localization\Http\Concerns\AnswersDomainErrors;
use App\Modules\Localization\Http\Requests\Admin\LanguageRequest;
use App\Modules\Localization\Http\Requests\Admin\ToggleActiveRequest;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Services\CountryService;
use App\Modules\Localization\Services\LanguageService;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin › Localization › Languages (ADM-091 / 091a): ISO list, create / edit,
 * active switch and delete. Arabic and English are locked (always active, free).
 */
class LanguageController extends Controller
{
    use AnswersDomainErrors;

    public function __construct(
        private readonly LanguageService $languages,
        private readonly CountryService $countries,
    ) {}

    public function index(Request $request): View
    {
        return view('localization::admin.languages.index', [
            'tab' => $request->query('tab') === 'all' ? 'all' : ActiveState::Active->value,
            'counts' => $this->languages->counts(),
        ]);
    }

    public function data(Request $request, LanguagesDataTable $table): JsonResponse
    {
        return $table->toJsonFromRequest($request, LanguagesDataTable::FILTERS);
    }

    public function create(): View
    {
        return view('localization::admin.languages.form', [
            'language' => null,
            'countries' => $this->countries->options(),
        ]);
    }

    public function store(LanguageRequest $request): JsonResponse
    {
        try {
            $language = $this->languages->create(LanguageData::fromArray($request->payload()));
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        $generating = $this->generate($request, $language);

        return JsonResponder::created(__($generating ? 'localization::admin.languages.created_generating' : 'localization::admin.languages.created', ['name' => $language->name]), redirect: route('admin.localization.languages.index', $language->is_active ? [] : ['tab' => 'all']));
    }

    public function edit(Language $language): View
    {
        return view('localization::admin.languages.form', [
            'language' => $language,
            'countries' => $this->countries->options(),
        ]);
    }

    public function update(LanguageRequest $request, Language $language): JsonResponse
    {
        return $this->attempt(
            function () use ($request, $language): void {
                $this->generate($request, $this->languages->update($language, LanguageData::fromArray($request->payload())));
            },
            __($request->wantsGeneration() ? 'localization::admin.languages.updated_generating' : 'localization::admin.languages.updated', ['name' => $language->name]),
            route('admin.localization.languages.index'),
        );
    }

    /**
     * "Save and generate with AI": hand the language to the Ai module's admin runs.
     */
    private function generate(LanguageRequest $request, Language $language): bool
    {
        if (! $request->wantsGeneration() || $language->code === Language::FALLBACK) {
            return false;
        }

        $adminId = $request->user('admin')?->getAuthIdentifier();
        LanguageGenerationRequested::dispatch($language->code, is_numeric($adminId) ? (int) $adminId : null);

        return true;
    }

    public function toggle(ToggleActiveRequest $request, Language $language): JsonResponse
    {
        return $this->attempt(
            fn () => $this->languages->setActive($language, $request->active()),
            __($request->active() ? 'localization::admin.languages.activated' : 'localization::admin.languages.deactivated', ['name' => $language->name]),
        );
    }

    public function destroy(Language $language): JsonResponse
    {
        return $this->attempt(
            fn () => $this->languages->delete($language),
            __('localization::admin.languages.deleted', ['name' => $language->name]),
        );
    }
}
