<?php

namespace App\Http\Controllers;

use App\Services\StateBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /** Every change answers with a short message and the fresh state for this person. */
    protected function done(string $message = '', array $extra = []): JsonResponse
    {
        return response()->json(['message' => $message, 'state' => app(StateBuilder::class)->for(Auth::user())] + $extra);
    }

    protected function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
