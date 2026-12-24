<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTankerLocationRequest extends FormRequest
{
    /**
     * The driver token is checked in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same Karachi bounds as leak reports so junk coordinates are rejected.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:24.5,25.5'],
            'lng' => ['required', 'numeric', 'between:66.5,67.6'],
        ];
    }
}
