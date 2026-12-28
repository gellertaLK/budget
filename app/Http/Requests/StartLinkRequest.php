<?php

namespace App\Http\Requests;

use App\Banking\AspspData;
use App\Banking\BankCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StartLinkRequest extends FormRequest
{
    private ?AspspData $aspsp = null;

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'aspsp_name' => ['required', 'string', 'max:255'],
            'aspsp_country' => ['required', 'string', 'size:2'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(BankCatalog $catalog): array
    {
        return [function (Validator $validator) use ($catalog): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->aspsp = $catalog->find($this->string('aspsp_name')->toString(), $this->string('aspsp_country')->toString());

            if ($this->aspsp === null) {
                $validator->errors()->add('aspsp_name', 'Ez a bank nem választható.');
            }
        }];
    }

    /** The bank from the cached list, never built from the request. */
    public function aspsp(): AspspData
    {
        return $this->aspsp ?? throw new \LogicException('Request has not been validated.');
    }

    public function messages(): array
    {
        return [
            'aspsp_name.required' => 'Válassz bankot.',
            'aspsp_country.required' => 'Válassz bankot.',
        ];
    }
}
