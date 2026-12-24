<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AssignTankerDriverRequest extends FormRequest
{
    /**
     * Only admins may assign drivers (the route is also behind the admin middleware).
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_admin;
    }

    /**
     * Normalize the phone number before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'driver_phone' => PhoneNumber::normalize($this->input('driver_phone')),
            'driver_name' => is_string($this->input('driver_name')) ? trim($this->input('driver_name')) : $this->input('driver_name'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'driver_name' => ['required', 'string', 'max:60'],
            'driver_phone' => ['required', 'string', 'regex:'.PhoneNumber::PAKISTANI_MOBILE_REGEX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'driver_phone.regex' => 'Enter a Pakistani mobile number, e.g. 0300 1234567.',
        ];
    }
}
