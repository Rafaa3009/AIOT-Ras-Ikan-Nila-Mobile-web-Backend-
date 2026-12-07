<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\WebPushConfig;
use Illuminate\Http\Response;

class FirebaseMessagingServiceWorkerController extends Controller
{
    /**
     * GET /firebase-messaging-sw.js
     */
    public function __invoke(): Response
    {
        abort_unless(WebPushConfig::configured(), 404);

        return response()
            ->view('web.firebase-messaging-sw', [
                'firebaseConfig' => WebPushConfig::client(),
            ])
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Service-Worker-Allowed', '/')
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
