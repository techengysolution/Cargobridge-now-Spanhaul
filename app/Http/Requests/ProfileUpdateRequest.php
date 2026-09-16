<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Interface language. Optional on purpose: the name/email form posts
            // without it and must keep working, and the language switcher posts it
            // on its own. Validated against the list in config/localization.php so
            // a hand-edited payload can never store a locale with no file.
            'preferred_locale' => [
                'sometimes', 'nullable', 'string', 'max:5',
                Rule::in(array_keys((array) config('localization.locales', ['en' => []]))),
            ],
        ];
    }
}
