<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\IssueApiTokenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;

final class AuthController extends Controller
{
    public function login(LoginRequest $request, IssueApiTokenAction $action): JsonResponse
    {
        return response()->json([
            'token' => $action->handle(
                $request->email(),
                $request->password(),
            ),
            'token_type' => 'Bearer',
        ]);
    }
}
