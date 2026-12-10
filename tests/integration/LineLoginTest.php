<?php

/*
 * This file is part of ianm/oauth-line.
 *
 * Copyright (c) 2022 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\OAuthLine\Tests\integration;

use Dflydev\FigCookies\SetCookies;
use Flarum\Settings\SettingsRepositoryInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\LoginProvider;
use Flarum\User\RegistrationToken;
use IanM\OAuthLine\Providers\Line;
use IanM\OAuthLine\Providers\LineProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class LineLoginTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
    private array $history = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'ianm-oauth-line');

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
            ],
        ]);

        $this->setting('fof-oauth.line', 1);
        $this->setting('fof-oauth.line.client_id', 'test');
        $this->setting('fof-oauth.line.client_secret', 'test');
    }

    #[Test]
    public function the_authorization_redirect_goes_to_line(): void
    {
        $response = $this->send($this->request('GET', '/auth/line'));

        $this->assertSame(302, $response->getStatusCode());

        $location = $response->getHeaderLine('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://access.line.me/oauth2/v2.1/authorize?', $location);
        $this->assertSame('test', $query['client_id']);
        $this->assertSame('profile openid email', $query['scope']);
        $this->assertSame('normal', $query['bot_prompt']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['code_challenge']);
    }

    #[Test]
    public function an_email_matching_an_existing_user_logs_them_in_and_links_line(): void
    {
        $this->mockLine(['userId' => 'U1234', 'displayName' => 'Line User'], ['email' => 'normal@machine.local']);

        $response = $this->oauthCallback();

        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(
            2,
            LoginProvider::query()->where('provider', 'line')->where('identifier', 'U1234')->value('user_id')
        );
        $this->assertNotEmpty(array_filter(
            SetCookies::fromResponse($response)->getAll(),
            fn ($cookie) => str_ends_with($cookie->getName(), 'remember') && $cookie->getValue()
        ), 'Expected a remember cookie');

        parse_str((string) $this->history[0]['request']->getBody(), $tokenRequest);
        $this->assertNotEmpty($tokenRequest['code_verifier'], 'Expected the PKCE verifier in the token request');
    }

    #[Test]
    public function a_rejected_id_token_shows_the_login_error_instead_of_a_server_error(): void
    {
        $this->mockLine(['userId' => 'U1234', 'displayName' => 'Line User'], ['error' => 'invalid_request', 'error_description' => 'IdToken expired.'], 400);

        $response = $this->oauthCallback();

        $this->assertNotSame(500, $response->getStatusCode(), (string) $response->getBody());
        $this->assertNull(LoginProvider::query()->where('provider', 'line')->first());
    }

    #[Test]
    public function a_new_user_gets_a_registration_token_with_the_line_details(): void
    {
        $this->mockLine([
            'userId'      => 'U5678',
            'displayName' => 'New Line User',
            'pictureUrl'  => 'https://profile.line-scdn.net/abc',
        ], ['email' => 'new@machine.local']);

        $response = $this->oauthCallback();

        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());

        $token = RegistrationToken::query()->where('provider', 'line')->where('identifier', 'U5678')->firstOrFail();

        $this->assertSame('new@machine.local', $token->user_attributes['email']);
        $this->assertSame('https://profile.line-scdn.net/abc/large', $token->user_attributes['avatar_url']);
        $this->assertSame('New Line User', $token->payload['displayName']);
    }

    /**
     * Run the real LINE client against canned token, profile and ID-token verify responses.
     */
    private function mockLine(array $profile, array $verify, int $verifyStatus = 200): void
    {
        $container = $this->app()->getContainer();

        $json = fn (int $status, array $body) => new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));

        $stack = HandlerStack::create(new MockHandler([
            $json(200, ['access_token' => 'token', 'token_type' => 'Bearer', 'expires_in' => 3600, 'id_token' => 'jwt']),
            $json(200, $profile),
            $json($verifyStatus, $verify),
        ]));
        $stack->push(Middleware::history($this->history));

        $client = new LineProvider([
            'clientId'     => 'test',
            'clientSecret' => 'test',
            'redirectUri'  => 'http://localhost/auth/line',
        ]);
        $client->setHttpClient(new Client(['handler' => $stack]));

        $provider = $this->getMockBuilder(Line::class)
            ->setConstructorArgs([$container->make(SettingsRepositoryInterface::class)])
            ->onlyMethods(['provider'])
            ->getMock();
        $provider->expects($this->atLeastOnce())->method('provider')->willReturn($client);

        $container->instance(Line::class, $provider);
    }

    private function oauthCallback(): ResponseInterface
    {
        $init = $this->send($this->request('GET', '/auth/line'));

        $this->assertSame(302, $init->getStatusCode());

        parse_str((string) parse_url($init->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        $cookies = [];
        foreach (SetCookies::fromResponse($init)->getAll() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $this->send(
            $this->request('GET', '/auth/line')
                ->withQueryParams(['code' => 'code', 'state' => $query['state']])
                ->withCookieParams($cookies)
        );
    }
}
