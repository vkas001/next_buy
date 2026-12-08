<?php

namespace App\Guards;

use Ibiz\Modules\Setup\Models\CompanyUser;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Guards\TokenGuard;
use Laravel\Passport\PassportUserProvider;
use Laravel\Passport\Token;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Tier-aware Passport guard (employee-auth design D3).
 *
 * Fixes the cross-tier id collision: an employee token (`company_id` claim
 * set) must resolve the company-DB user, never a tenant/central User with
 * the same numeric id. When the token carries a company_id the user is
 * resolved via CompanyUser on the activated company connection; otherwise
 * behaviour is identical to the stock Passport TokenGuard.
 */
class TieredTokenGuard extends TokenGuard
{
    public function __construct(
        ResourceServer $server,
        PassportUserProvider $provider,
        ClientRepository $clients,
        Encrypter $encrypter,
        Request $request,
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {
        parent::__construct($server, $provider, $clients, $encrypter, $request);
    }

    public function user(): ?Authenticatable
    {
        // The guard is cached per application instance, but the Request is
        // rebound for every HTTP request â€” point at the current one or the
        // bearer token would be read from the first request of the process.
        $this->request = app('request');

        return parent::user();
    }

    protected function authenticateViaBearerToken(): ?Authenticatable
    {
        if (! $psr = $this->getPsrRequestViaBearerToken()) {
            return null;
        }

        $client = $this->clients->findActive($psr->getAttribute('oauth_client_id'));

        if (! $client ||
            ($client->provider &&
             $client->provider !== $this->provider->getProviderName())) {
            return null;
        }

        $this->setClient($client);

        $oauthUserId = $psr->getAttribute('oauth_user_id');

        if (empty($oauthUserId) || ($oauthUserId === $psr->getAttribute('oauth_client_id') && $client->hasGrantType('client_credentials'))) {
            return null;
        }

        try {
            $user = $this->resolveTieredUser($psr, $oauthUserId);
        } catch (\Exception) {
            return null;
        }

        return $user?->withAccessToken(AccessToken::fromPsrRequest($psr));
    }

    /**
     * Resolve the user the token was issued for, honouring the company tier.
     *
     * Employee tokens (company_id set) resolve via CompanyUser on the correct
     * company DB; management/central tokens use the stock provider (which may
     * be the central or tenant DB depending on initialized tenancy).
     */
    protected function resolveTieredUser(ServerRequestInterface $psr, string|int $oauthUserId): ?Authenticatable
    {
        $tokenId = $psr->getAttribute('oauth_access_token_id');
        $token = $tokenId ? Token::find($tokenId) : null;

        if ($token && $token->company_id !== null) {
            try {
                $this->companyDatabaseManager->setCompanyConnection(
                    (int) $token->company_id,
                    $token->tenant_id,
                );

                return CompanyUser::on('company')->find($oauthUserId);
            } catch (Throwable) {
                return null;
            }
        }

        return $this->provider->retrieveById($oauthUserId);
    }
}

