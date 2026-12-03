<?php

namespace App\Modules\Integrations\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Generate new secret" of the Python AI worker card (decision #215): no input — the
 * route's `integrations.manage` permission is the gate.
 */
class GenerateWorkerSecretRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
