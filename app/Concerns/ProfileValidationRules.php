<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'fname' => ['required', 'string', 'max:255'],
            'lname' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:11'],
            'birthday' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:255'],

            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Get the validation rules used to validate user emails.
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
