<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\CookieFactory;
use Laravel\Passport\Http\Middleware\CreateFreshApiToken;

class CustomCreateFreshApiToken extends CreateFreshApiToken
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(CookieFactory $cookieFactory, ?string $guard = null)
    {
        parent::__construct($cookieFactory, $guard);

        $proxyGuard = 'reverse-proxy-guard';

        // When the reverse-proxy guard is the default, use it so the created
        // token always corresponds to the current proxy identity — not to a
        // stale cookie from a previous proxy session.
        if (config('auth.defaults.guard') === $proxyGuard) {
            $this->guard = $proxyGuard;
        }
    }

    /**
     * Determine if the request should receive a fresh token.
     *
     * @codeCoverageIgnore
     */
    protected function requestShouldReceiveFreshToken(Request $request) : bool
    {
        return ! is_null($request->user($this->guard));
    }
}
