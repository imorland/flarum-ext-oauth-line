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

use Flarum\Forum\Auth\Registration;
use Flarum\Settings\SettingsRepositoryInterface;
use IanM\OAuthLine\Providers\Line;
use IanM\OAuthLine\Providers\LineResourceOwner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LineTest extends TestCase
{
    private function line(array $settings = []): Line
    {
        $repository = $this->createStub(SettingsRepositoryInterface::class);
        $repository->method('get')->willReturnCallback(fn (string $key) => $settings[$key] ?? null);

        return new Line($repository);
    }

    private function owner(array $overrides = []): LineResourceOwner
    {
        return new LineResourceOwner(array_merge([
            'userId'      => 'U1234',
            'displayName' => 'Line User',
            'pictureUrl'  => 'https://profile.line-scdn.net/abc',
            'email'       => 'user@example.com',
        ], $overrides));
    }

    #[Test]
    public function it_provides_the_email_as_trusted_with_the_large_avatar(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(), 'token');

        $this->assertSame('user@example.com', $registration->getProvided()['email']);
        $this->assertSame('https://profile.line-scdn.net/abc/large', $registration->getProvided()['avatar_url']);
        $this->assertSame('LineUser', $registration->getSuggested()['username']);
        $this->assertSame('U1234', $registration->getPayload()['userId']);
    }

    #[Test]
    public function without_an_email_the_user_registers_without_one(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(['email' => null]), 'token');

        $this->assertArrayNotHasKey('email', $registration->getProvided());
        $this->assertArrayNotHasKey('email', $registration->getSuggested());
    }

    #[Test]
    public function without_a_picture_no_avatar_is_provided(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(['pictureUrl' => null]), 'token');

        $this->assertArrayNotHasKey('avatar_url', $registration->getProvided());
    }

    #[Test]
    public function avatars_are_not_provided_when_disabled(): void
    {
        $registration = new Registration();

        $this->line(['fof-oauth.disable_avatars' => '1'])->suggestions($registration, $this->owner(), 'token');

        $this->assertArrayNotHasKey('avatar_url', $registration->getProvided());
    }

    #[Test]
    public function the_verified_email_is_the_line_email(): void
    {
        $this->assertSame('user@example.com', $this->line()->getProviderVerifiedEmail($this->owner(), 'token'));
        $this->assertNull($this->line()->getProviderVerifiedEmail($this->owner(['email' => '']), 'token'));
    }
}
