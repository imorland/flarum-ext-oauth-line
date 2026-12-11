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

class InvalidTokenException extends IdentityProviderException
{
}
