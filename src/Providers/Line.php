<?php

/*
 * This file is part of ianm/oauth-line.
 *
 * Copyright (c) 2022 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\OAuthLine\Providers;

use Flarum\Forum\Auth\Registration;
use FoF\OAuth\Provider;
use League\OAuth2\Client\Provider\AbstractProvider;

class Line extends Provider
{
    /**
     * @var LineProvider
     */
    protected $provider;

    public function name(): string
    {
        return 'line';
    }

    public function link(): string
    {
        return 'https://developers.line.biz/console/';
    }

    public function fields(): array
    {
        return [
            'client_id'     => 'required',
            'client_secret' => 'required',
        ];
    }

    public function provider(string $redirectUri): AbstractProvider
    {
        return $this->provider = new LineProvider([
            'clientId'     => $this->getSetting('client_id'),
            'clientSecret' => $this->getSetting('client_secret'),
            'redirectUri'  => $redirectUri,
        ]);
    }

    public function pkceEnabled(): bool
    {
        return false;
    }

    public function options(): array
    {
        return [
            'scope'      => ['profile', 'openid', 'email'],
            'bot_prompt' => 'normal',
        ];
    }

    public function suggestions(Registration $registration, mixed $user, string $token): void
    {
        /** @var LineResourceOwner $user */
        $registration
            ->suggestUsername($user->getName() ?? '')
            ->setPayload($user->toArray());

        if ($email = $this->getProviderVerifiedEmail($user, $token)) {
            $registration->provideTrustedEmail($email);
        }

        $this->provideAvatar($registration, $this->avatarUrl($user, $token));
    }

    /**
     * @param LineResourceOwner $user
     */
    public function avatarUrl(mixed $user, string $token): ?string
    {
        $picture = $user->getPicture();

        return $picture ? $picture.'/large' : null;
    }

    /**
     * LINE only returns an email from the ID token after the user consents to share the address
     * registered (and confirmed) on their LINE account, so it is trusted as verified.
     *
     * @param LineResourceOwner $user
     */
    public function getProviderVerifiedEmail(mixed $user, string $token): ?string
    {
        return $user->getEmail() ?: null;
    }
}
