<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use LogicException;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    public function email(): string
    {
        return $this->stringValue('email');
    }

    public function password(): string
    {
        return $this->stringValue('password');
    }

    private function stringValue(string $key): string
    {
        $value = $this->validated($key);

        if (! is_string($value)) {
            throw new LogicException("Validated [{$key}] must be a string.");
        }

        return $value;
    }
}