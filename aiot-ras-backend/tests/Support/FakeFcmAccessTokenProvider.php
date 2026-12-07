<?php

namespace Tests\Support;

use App\Contracts\FcmAccessTokenProvider;

/**
 * Penyedia token akses palsu agar tes tidak pernah menghubungi Google.
 */
class FakeFcmAccessTokenProvider implements FcmAccessTokenProvider
{
    public function __construct(private ?string $accessToken = 'fake-fcm-access-token') {}

    public function token(): ?string
    {
        return $this->accessToken;
    }
}
