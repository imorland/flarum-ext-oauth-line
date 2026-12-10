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

use IanM\OAuthLine\Providers\LineResourceOwner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LineResourceOwnerTest extends TestCase
{
    #[Test]
    public function it_reads_the_line_profile_fields(): void
    {
        $owner = new LineResourceOwner([
            'userId'      => 'U1234',
            'displayName' => 'Line User',
            'pictureUrl'  => 'https://profile.line-scdn.net/abc',
            'email'       => 'user@example.com',
        ]);

        $this->assertSame('U1234', $owner->getId());
        $this->assertSame('Line User', $owner->getName());
        $this->assertSame('https://profile.line-scdn.net/abc', $owner->getPicture());
        $this->assertSame('user@example.com', $owner->getEmail());
        $this->assertSame('U1234', $owner->toArray()['userId']);
    }

    #[Test]
    public function missing_fields_are_null(): void
    {
        $owner = new LineResourceOwner(['userId' => 'U1234']);

        $this->assertNull($owner->getName());
        $this->assertNull($owner->getPicture());
        $this->assertNull($owner->getEmail());
    }
}
