<?php

namespace App\Http\Controllers;

use App\Services\StateBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /** Every change answers with a short message and the fresh state for this person. */
    protected function done(string $message = '', array $extra = []): JsonResponse
    {
        return response()->json(['message' => $message, 'state' => app(StateBuilder::class)->for(Auth::user())] + $extra);
    }

    /** The dates chosen with DateRange.vue, both or neither. */
    protected function dates(Request $request): array
    {
        $d = $request->validate(['from' => 'nullable|required_with:to|date_format:Y-m-d', 'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from']);

        return [$d['from'] ?? null, $d['to'] ?? null];
    }

    /** Only what falls on the chosen dates. $time: the column holds the hour as well. */
    protected function within($query, Request $request, string $column, bool $time = false)
    {
        [$from, $to] = $this->dates($request);

        return $query->when($from, fn ($q) => $q->whereBetween($column, $time ? ["$from 00:00:00", "$to 23:59:59"] : [$from, $to]));
    }

    /** A signature from SignPad.vue, as PNG bytes. */
    protected function drawing(string $image): string
    {
        $bytes = str_starts_with($image, 'data:image/png;base64,') ? base64_decode(substr($image, 22), true) : false;
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        $size && $size[2] === IMAGETYPE_PNG && $size[0] >= 40 && $size[0] <= 2400 && $size[1] <= 1600 || $this->refuse('image', __('Sign in the box again.'));

        return $bytes;
    }

    protected function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
