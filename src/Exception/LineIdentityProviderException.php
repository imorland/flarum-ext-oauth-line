<?php

/*
 * This file is part of ianm/oauth-line.
 *
 * Copyright (c) 2022 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\OAuthLine\Exception;

use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use Psr\Http\Message\ResponseInterface;

class LineIdentityProviderException extends IdentityProviderException
{
    /**
     * @param array<string, mixed>|string $data
     */
    public static function clientException(ResponseInterface $response, array|string $data): static
    {
        $message = is_array($data) ? ($data['error_description'] ?? $data['error'] ?? null) : null;

        return static::fromResponse(
            $response,
            $message ?: (string) $response->getReasonPhrase()
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function oauthException(ResponseInterface $response, array $data): static
    {
        $message = ($data['error_description'] ?? '') ?: $data['error'];

        return static::fromResponse(
            $response,
            $message
        );
    }

    /**
     * @param ResponseInterface $response
     * @param string|null       $message
     *
     * @return static
     */
    protected static function fromResponse(ResponseInterface $response, $message = null)
    {
        return new static($message, $response->getStatusCode(), (string) $response->getBody());
    }
}
