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
use PHPUnit\Framework\TestCase;

class LineTest extends TestCase
{
    private function line(): Line
    {
        return new Line($this->createStub(SettingsRepositoryInterface::class));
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

    public function test_it_provides_the_email_as_trusted_with_the_large_avatar(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(), 'token');

        $this->assertSame('user@example.com', $registration->getProvided()['email']);
        $this->assertSame('https://profile.line-scdn.net/abc/large', $registration->getProvided()['avatar_url']);
        $this->assertSame('LineUser', $registration->getSuggested()['username']);
        $this->assertSame('U1234', $registration->getPayload()['userId']);
    }

    public function test_without_an_email_the_user_registers_without_one(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(['email' => null]), 'token');

        $this->assertArrayNotHasKey('email', $registration->getProvided());
        $this->assertArrayNotHasKey('email', $registration->getSuggested());
    }

    public function test_without_a_picture_no_avatar_is_provided(): void
    {
        $registration = new Registration();

        $this->line()->suggestions($registration, $this->owner(['pictureUrl' => null]), 'token');

        $this->assertArrayNotHasKey('avatar_url', $registration->getProvided());
    }

    public function test_it_asks_line_for_the_profile_and_email_scopes(): void
    {
        $this->assertSame(['profile', 'openid', 'email'], $this->line()->options()['scope']);
        $this->assertSame('line', $this->line()->name());
    }
}
