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
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\LoginProvider;
use Flarum\User\RegistrationToken;
use IanM\OAuthLine\Providers\Line;
use IanM\OAuthLine\Providers\LineProvider;
use IanM\OAuthLine\Providers\LineResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class LineLoginTest extends TestCase
{
    use RetrievesAuthorizedUsers;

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
        $this->assertNotEmpty($query['nonce']);
    }

    #[Test]
    public function an_email_matching_an_existing_user_logs_them_in_and_links_line(): void
    {
        $this->mockLine(['userId' => 'U1234', 'displayName' => 'Line User', 'email' => 'normal@machine.local']);

        $response = $this->oauthCallback();

        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(
            2,
            LoginProvider::query()->where('provider', 'line')->where('identifier', 'U1234')->value('user_id')
        );
    }

    #[Test]
    public function a_new_user_gets_a_registration_token_with_the_line_details(): void
    {
        $this->mockLine([
            'userId'      => 'U5678',
            'displayName' => 'New Line User',
            'pictureUrl'  => 'https://profile.line-scdn.net/abc',
            'email'       => 'new@machine.local',
        ]);

        $response = $this->oauthCallback();

        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());

        $token = RegistrationToken::query()->where('provider', 'line')->where('identifier', 'U5678')->firstOrFail();

        $this->assertSame('new@machine.local', $token->user_attributes['email']);
        $this->assertSame('https://profile.line-scdn.net/abc/large', $token->user_attributes['avatar_url']);
        $this->assertSame('New Line User', $token->payload['displayName']);
    }

    private function mockLine(array $profile): void
    {
        $container = $this->app()->getContainer();

        $client = $this->getMockBuilder(LineProvider::class)
            ->setConstructorArgs([[
                'clientId'     => 'test',
                'clientSecret' => 'test',
                'redirectUri'  => 'http://localhost/auth/line',
            ]])
            ->onlyMethods(['getAccessToken', 'getResourceOwner'])
            ->getMock();

        $client->expects($this->once())->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token', 'expires' => time() + 3600]));
        $client->expects($this->once())->method('getResourceOwner')->willReturn(new LineResourceOwner($profile));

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
