<?php

namespace App\Http\Requests;

use App\Enums\LeakTicketStatus;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeakTicketStatusRequest extends FormRequest
{
    /**
     * Only admins may change leak ticket status (also enforced by the admin middleware).
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_admin;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(LeakTicketStatus::class)],
        ];
    }

    public function status(): LeakTicketStatus
    {
        return LeakTicketStatus::from($this->string('status')->toString());
    }
}
