<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\FcmPushSender;
use App\Support\PushMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushTestController extends Controller
{
    public function __construct(
        protected FcmPushSender $sender
    ) {}

    /**
     * POST /api/v1/admin/push/test
     */
    public function __invoke(Request $request, PushMessage $message): JsonResponse
    {
        if (! config('push.enabled')) {
            return response()->json([
                'message' => 'Push notification dinonaktifkan.',
                'sent' => 0,
                'failed' => 0,
            ]);
        }

        $sent = 0;
        $failed = 0;
        $notification = $message->test();

        foreach ($request->user()->pushTokens()->get() as $pushToken) {
            if ($this->sender->send($pushToken, $notification)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return response()->json([
            'message' => 'Notifikasi uji selesai diproses.',
            'sent' => $sent,
            'failed' => $failed,
        ]);
    }
}
