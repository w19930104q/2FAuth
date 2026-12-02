<?php

// Largely inspired by Firefly III remote user implementation (https://github.com/firefly-iii)
// See https://github.com/firefly-iii/firefly-iii/blob/main/app/Support/Authentication/RemoteUserGuard.php

namespace App\Services\Auth;

use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;

class ReverseProxyGuard implements Guard
{
    use GuardHelpers;

    /**
     * The proxy user name resolved from the trusted header on the current
     * request. Kept so downstream middleware can cross-check identity.
     *
     * @var string|null
     */
    protected ?string $currentProxyUserName = null;

    /**
     * Resolved proxy user id, set after a successful retrieval.
     *
     * @var int|null
     */
    protected ?int $currentProxyUserId = null;

    /**
     * Create a new authentication guard.
     */
    public function __construct(UserProvider $provider)
    {
        $this->provider = $provider;
    }

    /**
     * {@inheritDoc}
     */
    public function user()
    {
        // If we've already retrieved the user for the current request we can just
        // return it back immediately. We do not want to fetch the user data on
        // every call to this method because that would be tremendously slow.
        if (! is_null($this->user)) {
            return $this->user;
        }

        if (! request()->isFromTrustedProxy()) {
            Log::warning('Reverse proxy authentication rejected: request does not come from a trusted proxy.');

            return $this->user = null;
        }

        // Get the user identifier from $_SERVER or apache filtered headers
        $remoteUserHeader = config('auth.auth_proxy_headers.user');
        $remoteUserHeader = $remoteUserHeader ?: 'REMOTE_USER';
        $identifier       = [];
        $identifier['id'] = null;

        try {
            $identifier['id'] = request()->server($remoteUserHeader) ?? apache_request_headers()[$remoteUserHeader] ?? null;
        } catch (\Throwable $e) { // @codeCoverageIgnore
            // Do nothing
        }

        if (! $identifier['id'] || is_array($identifier['id'])) {
            Log::error(sprintf('Proxy remote-user header %s is empty or missing.', var_export($remoteUserHeader, true)));

            return $this->user = null;
        }

        // Get the email identifier from $_SERVER
        $remoteEmailHeader   = config('auth.auth_proxy_headers.email');
        $identifier['email'] = null;

        if ($remoteEmailHeader) {
            try {
                $remoteEmail = (string) (request()->server($remoteEmailHeader) ?? apache_request_headers()[$remoteEmailHeader] ?? null);
            } catch (\Throwable $e) {
                $remoteEmail = null;
            }

            if ($remoteEmail) {
                $identifier['email'] = $remoteEmail;
            }
        }

        // Stash the raw proxy identity so downstream consumers can
        // cross-validate without re-parsing headers.
        $this->currentProxyUserName = $identifier['id'];

        $user = $this->provider->retrieveById($identifier);

        if ($user) {
            $this->currentProxyUserId = $user->id;

            // When a request carries a laravel_token cookie issued for a
            // *different* user than the current proxy identity, the stale
            // token must not be honoured.  Detect the mismatch here and
            // queue the cookie for removal so the next SPA refresh obtains a
            // fresh token for the correct proxy identity.
            $tokenCookieName = 'laravel_token';
            $tokenJwt = request()->cookie($tokenCookieName);
            if ($tokenJwt) {
                try {
                    $parts = explode('.', $tokenJwt);
                    if (count($parts) === 3) {
                        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
                        $tokenUserId = $payload['sub'] ?? null;
                        if ($tokenUserId && (int) $tokenUserId !== (int) $user->id) {
                            Log::warning(sprintf(
                                'Stale laravel_token detected: token belongs to user #%s but proxy identity is user #%s (%s). Forcing token refresh.',
                                var_export($tokenUserId, true),
                                var_export($user->id, true),
                                var_export($this->currentProxyUserName, true)
                            ));
                            Cookie::queue(Cookie::forget($tokenCookieName));
                        }
                    }
                } catch (\Throwable $e) {
                    // Cannot decode — remove the cookie to be safe.
                    Cookie::queue(Cookie::forget($tokenCookieName));
                }
            }
        }

        return $this->user = $user;
    }

    /**
     * Return the raw proxy user name from the current request.
     */
    public function getCurrentProxyUserName() : ?string
    {
        // Trigger resolution if not yet done.
        if (is_null($this->currentProxyUserName) && is_null($this->user)) {
            $this->user();
        }

        return $this->currentProxyUserName;
    }

    /**
     * Return the resolved proxy user id from the current request.
     */
    public function getCurrentProxyUserId() : ?int
    {
        if (is_null($this->currentProxyUserId) && is_null($this->user)) {
            $this->user();
        }

        return $this->currentProxyUserId;
    }

    /**
     * Validate a user's credentials.
     *
     * @return bool
     *
     * @codeCoverageIgnore
     */
    public function validate(array $credentials = [])
    {
        return $this->check();
    }
}
