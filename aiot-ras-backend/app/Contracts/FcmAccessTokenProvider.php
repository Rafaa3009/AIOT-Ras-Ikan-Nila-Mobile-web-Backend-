<?php

namespace App\Contracts;

interface FcmAccessTokenProvider
{
    /**
     * Token OAuth akun layanan untuk FCM, atau null bila kredensial belum siap.
     */
    public function token(): ?string;
}
