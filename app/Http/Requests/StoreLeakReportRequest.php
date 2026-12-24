<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLeakReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'note' => ['nullable', 'string', 'max:500'],
            'lat' => ['required', 'numeric', 'between:24.5,25.5'],
            'lng' => ['required', 'numeric', 'between:66.5,67.6'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'Please attach a photo of the leak.',
            'photo.uploaded' => 'The photo could not be uploaded. It may be too large; please choose a photo under 5 MB.',
            'photo.max' => 'The photo must be 5 MB or smaller.',
            'lat.between' => 'Location must be within Karachi.',
            'lng.between' => 'Location must be within Karachi.',
        ];
    }
}
