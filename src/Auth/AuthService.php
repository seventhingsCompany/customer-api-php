<?php

declare(strict_types=1);

namespace Seventhings\Auth;

use Seventhings\HttpClient;
use Seventhings\Models\Enums\SSOAppTarget;
use Seventhings\Models\Enums\SSOProviderName;
use Seventhings\Models\TokenResponse;

final class AuthService
{
    private string $clientId = '';

    public function __construct(private readonly HttpClient $httpClient) {}

    public function login(string $username, string $password, string $clientId): TokenResponse
    {
        $this->clientId = $clientId;

        $response = $this->httpClient->postUnauthenticated('auth_token', [
            'grant_type' => 'password',
            'username' => $username,
            'password' => $password,
            'client_id' => $clientId,
        ]);

        return TokenResponse::fromArray($response->json());
    }

    public function loginSSO(
        SSOProviderName $provider,
        string $authCode,
        string $clientId,
        ?SSOAppTarget $appTarget = null,
    ): TokenResponse {
        $this->clientId = $clientId;

        // The server requires app_target. Default to mobile: external clients get
        // their code via the mobile target, since the web app redeems web codes itself.
        $response = $this->httpClient->postUnauthenticated('auth_token', [
            'grant_type' => 'sso_auth_code',
            'provider_name' => $provider->value,
            'auth_code' => $authCode,
            'client_id' => $clientId,
            'app_target' => ($appTarget ?? SSOAppTarget::Mobile)->value,
        ]);

        return TokenResponse::fromArray($response->json());
    }

    public function refresh(string $refreshToken): TokenResponse
    {
        $response = $this->httpClient->postUnauthenticated('auth_token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
        ]);

        return TokenResponse::fromArray($response->json());
    }

    public function revokeTokens(): void
    {
        $this->httpClient->delete('auth_token');
    }

    public function ping(): void
    {
        $this->httpClient->getUnauthenticated('');
    }
}
