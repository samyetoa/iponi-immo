<?php

namespace App\Concerns;

use App\Models\User;
use App\Services\PhoneLoginCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function phoneRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'regex:/^\+?[0-9 ().-]{8,20}$/',
            function (string $attribute, mixed $value, \Closure $fail) use ($userId) {
                $phone = PhoneLoginCode::normalizePhone($value);
                $taken = User::where('phone', $phone)->when($userId, fn ($q) => $q->whereKeyNot($userId))->exists();
                if ($taken) {
                    $fail(__('validation.unique', ['attribute' => $attribute]));
                }
            },
        ];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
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

    /**
     * Staff sign in by phone: their email may be left empty (see withEmail()).
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function optionalEmailRules(?int $userId = null): array
    {
        return ['nullable', ...array_slice($this->emailRules($userId), 1)];
    }

    /**
     * An email left empty becomes a placeholder; an account that already has one keeps it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withEmail(array $data, ?User $user = null): array
    {
        if ($user !== null && ! array_key_exists('email', $data)) {
            return $data;
        }
        if (blank($data['email'] ?? null)) {
            $data['email'] = $user !== null && ! $user->hasRealEmail() ? $user->email : User::placeholderEmail();
        }

        return $data;
    }
}
