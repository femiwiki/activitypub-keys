<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use Femiwiki\ActivityPubKeys\DocumentFetcher;
use Femiwiki\ActivityPubKeys\KeyDocuments;
use Femiwiki\ActivityPubKeys\KeyFinder;
use Femiwiki\ActivityPubKeys\RemoteKeys;
use Femiwiki\ActivityPubKeys\Verifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RemoteKeys::class)]
#[CoversClass(Verifier::class)]
#[CoversClass(KeyDocuments::class)]
#[CoversClass(KeyFinder::class)]
#[CoversClass(DocumentFetcher::class)]
class RemoteKeysTest extends TestCase
{
    use RemoteDocuments;

    public function testVerifyReturnsTheOwner(): void
    {
        [$private, $public] = KeyPair::generate();
        $keys = $this->newRemoteKeys([self::newActor($public)]);
        $headers = self::newSignedPost($private, '{}');
        $this->assertSame(self::OWNER, $this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(self::OWNER, $this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(1, $this->fetches(), 'the key is cached');
    }

    public function testVerifyRetriesWithAFreshKey(): void
    {
        [$private, $public] = KeyPair::generate();
        $stale = KeyPair::generate()[1];
        $keys = $this->newRemoteKeys([self::newActor($stale), self::newActor($public)]);
        // Cached by an earlier request
        $keys->getKey(self::KEY_ID);
        $headers = self::newSignedPost($private, '{}');
        $this->assertSame(self::OWNER, $this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(2, $this->fetches());
    }

    public function testVerifyDoesNotRefetchAKeyJustFetched(): void
    {
        [$private] = KeyPair::generate();
        $other = KeyPair::generate()[1];
        $keys = $this->newRemoteKeys([self::newActor($other), self::newActor($other)]);
        $headers = self::newSignedPost($private, '{}');
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(1, $this->fetches());
    }

    public function testVerifyDoesNotRefetchAMissingKey(): void
    {
        [$private] = KeyPair::generate();
        $keys = $this->newRemoteKeys([]);
        $headers = self::newSignedPost($private, '{}');
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(1, $this->fetches(), 'a key that could not be fetched is not asked for again');
    }

    public function testVerifyRefetchesAKeyOnceAWhile(): void
    {
        [$private] = KeyPair::generate();
        $other = KeyPair::generate()[1];
        $keys = $this->newRemoteKeys(array_fill(0, count: 5, value: self::newActor($other)));
        $keys->getKey(self::KEY_ID);
        $headers = self::newSignedPost($private, '{}');
        for ($i = 0; $i < 3; $i++) {
            $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        }
        $this->assertSame(2, $this->fetches(), 'one fetch to cache the key, one to refresh it');
    }

    public function testVerifyRefuses(): void
    {
        [$private, $public] = KeyPair::generate();
        $keys = $this->newRemoteKeys([self::newActor($public), self::newActor($public)]);
        $headers = self::newSignedPost($private, '{}');
        $this->assertNull(
            $this->verifier->verify('POST', '/actors/category_1/inbox', $headers, '{}', self::NOW),
            'another target',
        );
        $this->assertNull(
            $this->verifier->verify('POST', '/actors/inbox', $headers, '{"a":1}', self::NOW),
            'another body',
        );
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', [], '{}', self::NOW), 'no signature');
    }

    public function testMissIsCached(): void
    {
        $keys = $this->newRemoteKeys([null, null]);
        $this->assertNull($keys->getKey(self::KEY_ID));
        $this->assertNull($keys->getKey(self::KEY_ID));
        $this->assertSame(1, $this->fetches(), 'a key that could not be fetched is not asked for again');
        $this->assertNull($keys->refreshKey(self::KEY_ID));
        $this->assertSame(2, $this->fetches(), 'unless refreshed');
    }

    public function testForget(): void
    {
        $public = KeyPair::generate()[1];
        $keys = $this->newRemoteKeys([self::newActor($public), self::newActor($public)]);
        $keys->getKey(self::KEY_ID);
        $keys->forget(self::KEY_ID);
        $keys->getKey(self::KEY_ID);
        $this->assertSame(2, $this->fetches());
    }
}
