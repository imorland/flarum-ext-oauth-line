<?php

/*
 * This file is part of ianm/oauth-line.
 *
 * Copyright (c) 2022 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\OAuthLine\Tests\unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use IanM\OAuthLine\Exception\InvalidTokenException;
use IanM\OAuthLine\Providers\LineProvider;
use IanM\OAuthLine\Providers\LineResourceOwner;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class LineProviderTest extends TestCase
{
    /** @var array<int, array{request: RequestInterface}> */
    private array $history = [];

    private function provider(array $responses, bool $httpErrors = true): LineProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $provider = new LineProvider(['clientId' => 'channel-id', 'clientSecret' => 'secret', 'redirectUri' => 'http://localhost/auth/line']);
        $provider->setHttpClient(new Client(['handler' => $stack, 'http_errors' => $httpErrors]));

        return $provider;
    }

    private function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    private function token(array $values = ['id_token' => 'jwt']): AccessToken
    {
        return new AccessToken(array_merge(['access_token' => 'token'], $values));
    }

    #[Test]
    public function the_email_comes_from_the_verified_id_token(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234', 'displayName' => 'Line User']),
            $this->json(200, ['sub' => 'U1234', 'email' => 'user@example.com']),
        ]);

        /** @var LineResourceOwner $owner */
        $owner = $provider->getResourceOwner($this->token());

        $this->assertSame('U1234', $owner->getId());
        $this->assertSame('user@example.com', $owner->getEmail());

        $verify = $this->history[1]['request'];
        parse_str((string) $verify->getBody(), $form);
        $this->assertSame('https://api.line.me/oauth2/v2.1/verify', (string) $verify->getUri());
        $this->assertSame('jwt', $form['id_token']);
        $this->assertSame('channel-id', $form['client_id']);
    }

    #[Test]
    public function an_id_token_without_an_email_gives_no_email(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
            $this->json(200, ['sub' => 'U1234']),
        ]);

        $this->assertNull($provider->getResourceOwner($this->token())->getEmail());
    }

    #[Test]
    public function without_an_id_token_the_email_is_not_requested(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
        ]);

        $this->assertNull($provider->getResourceOwner($this->token([]))->getEmail());
        $this->assertCount(1, $this->history);
    }

    #[Test]
    public function a_rejected_id_token_is_an_identity_provider_error(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
            $this->json(400, ['error' => 'invalid_request', 'error_description' => 'IdToken expired.']),
        ]);

        try {
            $provider->getResourceOwner($this->token());
            $this->fail('Expected an exception');
        } catch (InvalidTokenException $e) {
            $this->assertInstanceOf(IdentityProviderException::class, $e);
            $this->assertSame('IdToken expired.', $e->getMessage());
        }
    }

    #[Test]
    public function an_unreachable_verify_endpoint_is_an_identity_provider_error(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
            new ConnectException('Connection refused', new Request('POST', 'https://api.line.me/oauth2/v2.1/verify')),
        ]);

        $this->expectException(IdentityProviderException::class);
        $this->expectExceptionMessage('Could not verify the LINE ID token.');

        $provider->getResourceOwner($this->token());
    }

    #[Test]
    public function a_non_json_verify_error_is_an_identity_provider_error(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
            new Response(502, ['Content-Type' => 'text/html'], '<html>Bad gateway</html>'),
        ]);

        $this->expectException(IdentityProviderException::class);
        $this->expectExceptionMessage('Could not verify the LINE ID token.');

        $provider->getResourceOwner($this->token());
    }

    #[Test]
    public function a_rejected_id_token_is_caught_without_guzzle_http_errors(): void
    {
        $provider = $this->provider([
            $this->json(200, ['userId' => 'U1234']),
            $this->json(400, ['error' => 'invalid_request', 'error_description' => 'IdToken expired.']),
        ], false);

        $this->expectException(InvalidTokenException::class);
        $this->expectExceptionMessage('IdToken expired.');

        $provider->getResourceOwner($this->token());
    }

    #[Test]
    public function a_non_json_profile_error_is_an_identity_provider_error(): void
    {
        $provider = $this->provider([
            new Response(502, ['Content-Type' => 'text/html'], '<html>Bad gateway</html>'),
        ]);

        $this->expectException(IdentityProviderException::class);

        $provider->getResourceOwner($this->token());
    }

    #[Test]
    public function a_rejected_code_reports_lines_error_description(): void
    {
        $provider = $this->provider([
            $this->json(400, ['error' => 'invalid_grant', 'error_description' => 'invalid authorization code']),
        ]);

        $this->expectException(IdentityProviderException::class);
        $this->expectExceptionMessage('invalid authorization code');

        $provider->getAccessToken('authorization_code', ['code' => 'stolen']);
    }
}
