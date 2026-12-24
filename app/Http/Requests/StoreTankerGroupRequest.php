<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreTankerGroupRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize the phone number before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => PhoneNumber::normalize($this->input('phone')),
            'lane_landmark' => is_string($this->input('lane_landmark')) ? trim($this->input('lane_landmark')) : $this->input('lane_landmark'),
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minShares = max(2, (int) config('paani.tanker.min_shares', 2));
        $maxShares = max($minShares, (int) config('paani.tanker.max_shares', 20));

        return [
            'lane_landmark' => ['required', 'string', 'min:3', 'max:120'],
            'shares_needed' => ['required', 'integer', "between:{$minShares},{$maxShares}"],
            'total_price_pkr' => [
                'required',
                'integer',
                'between:'.(int) config('paani.tanker.min_total_price_pkr', 500).','.(int) config('paani.tanker.max_total_price_pkr', 200000),
            ],
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'regex:'.PhoneNumber::PAKISTANI_MOBILE_REGEX],
            'shares' => ['required', 'integer', 'min:1', 'lt:shares_needed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a Pakistani mobile number, e.g. 0300 1234567.',
            'shares.lt' => 'Leave at least one share for neighbours to join.',
        ];
    }
}
