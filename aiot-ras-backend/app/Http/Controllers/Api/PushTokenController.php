<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Push\DestroyPushTokenRequest;
use App\Http\Requests\Push\StorePushTokenRequest;
use App\Models\PushToken;
use Illuminate\Http\JsonResponse;

class PushTokenController extends Controller
{
    /**
     * POST /api/v1/push-tokens
     */
    public function store(StorePushTokenRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        $pushToken = PushToken::where('token', $validated['token'])->first();
        $created = $pushToken === null;

        if ($created) {
            $pushToken = new PushToken(['token' => $validated['token']]);
        }

        $pushToken->fill([
            'user_id' => $user->id,
            'platform' => $validated['platform'],
            'device_label' => $validated['device_label'] ?? null,
            'last_used_at' => now(),
        ]);
        $pushToken->save();

        return response()->json([
            'message' => $created ? 'Token perangkat terdaftar.' : 'Token perangkat diperbarui.',
            'data' => [
                'platform' => $pushToken->platform,
                'device_label' => $pushToken->device_label,
                'last_used_at' => $pushToken->last_used_at?->toIso8601String(),
            ],
        ], $created ? 201 : 200);
    }

    /**
     * DELETE /api/v1/push-tokens
     */
    public function destroy(DestroyPushTokenRequest $request): JsonResponse
    {
        PushToken::where('user_id', $request->user()->id)
            ->where('token', $request->validated('token'))
            ->delete();

        return response()->json([
            'message' => 'Token perangkat dihapus.',
        ]);
    }
}
