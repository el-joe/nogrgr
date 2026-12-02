<?php

namespace App\Modules\Notifications\Http\Requests\Storefront;

use App\Modules\Identity\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET account/inbox[?page=n] — the signed-in customer's notifications, a page at a time.
 */
class CustomerInboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('customer') instanceof Customer;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
