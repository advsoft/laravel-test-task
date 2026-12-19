<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\ApiErrorCode;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final class IssueApiTokenAction
{
    /** Label stored on `personal_access_tokens.name` (Sanctum requirement). */
    private const string ACCESS_TOKEN_NAME = 'api';

    /**
     * Bcrypt of a string that is not any user's password. Unknown emails still
     * pay for one Hash::check, so response time does not reveal whether the email exists.
     */
    private const string UNKNOWN_USER_PASSWORD_HASH = '$2y$12$K0D/1hv.M7zoQMxm.shz2.e9OU1iFWaSimNUXzbjXWj1Dz3YZJio2';

    public function handle(string $email, #[SensitiveParameter] string $password): string
    {
        $user = User::query()->where('email', $email)->first();
        $storedHash = self::UNKNOWN_USER_PASSWORD_HASH;

        if ($user instanceof User) {
            $storedHash = $user->getAuthPassword();
        }

        $passwordMatches = Hash::check($password, $storedHash);

        if (! $user instanceof User || ! $passwordMatches) {
            throw new AuthenticationException(ApiErrorCode::Unauthenticated->message());
        }

        return $user->createToken(self::ACCESS_TOKEN_NAME)->plainTextToken;
    }
}
