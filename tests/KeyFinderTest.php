<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use Closure;
use Femiwiki\ActivityPubKeys\DocumentFetcher;
use Femiwiki\ActivityPubKeys\KeyDocuments;
use Femiwiki\ActivityPubKeys\KeyFinder;
use Femiwiki\ActivityPubKeys\Origin;
use Femiwiki\ActivityPubKeys\RemoteKeys;
use Femiwiki\ActivityPubKeys\Verifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyFinder::class)]
#[CoversClass(Origin::class)]
#[CoversClass(RemoteKeys::class)]
#[CoversClass(Verifier::class)]
#[CoversClass(KeyDocuments::class)]
#[CoversClass(DocumentFetcher::class)]
class KeyFinderTest extends TestCase
{
    use RemoteDocuments;

    public function testVerifyTakesAKeyDocumentThatTheOwnerLists(): void
    {
        [$private, $public] = KeyPair::generate();
        $keys = $this->newRemoteKeys([
            self::newKeyDocument($public),
            self::newActor($public, self::KEY_DOCUMENT_ID),
        ]);
        $headers = self::newSignedPost($private, '{}', self::KEY_DOCUMENT_ID);
        $this->assertSame(self::OWNER, $this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
        $this->assertSame(2, $this->fetches(), 'the key document and its owner');
    }

    /**
     * @return iterable<string, array{Closure(string, string): list<mixed>}>
     */
    public static function provideUnconfirmedOwner(): iterable
    {
        yield 'owner on another host' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public, 'https://other.example/users/a'),
                ['id' => 'https://other.example/users/a'] + self::newActor($public, self::KEY_DOCUMENT_ID),
            ],
        ];
        yield 'owner over http' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public, 'http://remote.example/users/a'),
                ['id' => 'http://remote.example/users/a'] + self::newActor($public, self::KEY_DOCUMENT_ID),
            ],
        ];
        yield 'owner without the key' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public),
                self::newActor($public),
            ],
        ];
        yield 'owner with another key under that id' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public),
                self::newActor($other, self::KEY_DOCUMENT_ID),
            ],
        ];
        yield 'owner document that is another actor' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public),
                ['id' => 'https://remote.example/users/b'] + self::newActor($public, self::KEY_DOCUMENT_ID),
            ],
        ];
        yield 'owner document that is the key document' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public),
                self::newKeyDocument($public),
            ],
        ];
        yield 'owner not found' => [
            static fn(string $public, string $other): array => [
                self::newKeyDocument($public),
            ],
        ];
    }

    /**
     * @param Closure(string, string): list<mixed> $documents
     */
    #[DataProvider('provideUnconfirmedOwner')]
    public function testVerifyRefusesAKeyDocumentWithAnUnconfirmedOwner(Closure $documents): void
    {
        [$private, $public] = KeyPair::generate();
        $keys = $this->newRemoteKeys($documents($public, KeyPair::generate()[1]));
        $headers = self::newSignedPost($private, '{}', self::KEY_DOCUMENT_ID);
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
    }

    public function testVerifyRefusesAnActorDocumentForAnotherActor(): void
    {
        [$private, $public] = KeyPair::generate();
        $actor = ['id' => 'https://remote.example/users/b'] + self::newActor($public);
        $keys = $this->newRemoteKeys([$actor, $actor]);
        $headers = self::newSignedPost($private, '{}');
        $this->assertNull($this->verifier->verify('POST', '/actors/inbox', $headers, '{}', self::NOW));
    }

    /**
     * @return iterable<string, array{mixed, null|array{pem: string, owner: string}}>
     */
    public static function provideFindKey(): iterable
    {
        $key = ['id' => self::KEY_ID, 'owner' => self::OWNER, 'publicKeyPem' => 'PEM'];
        $found = ['pem' => 'PEM', 'owner' => self::OWNER];
        yield 'actor' => [['publicKey' => $key], $found];
        yield 'key document' => [$key, $found];
        yield 'list of keys' => [['publicKey' => [['id' => 'other'] + $key, $key]], $found];
        yield 'other id' => [['publicKey' => ['id' => 'other'] + $key], null];
        yield 'no owner' => [['publicKey' => ['id' => self::KEY_ID, 'publicKeyPem' => 'PEM']], null];
        yield 'not JSON' => [null, null];
    }

    /**
     * @param null|array{pem: string, owner: string} $expected
     */
    #[DataProvider('provideFindKey')]
    public function testFindKey(mixed $document, ?array $expected): void
    {
        $this->assertSame($expected, KeyDocuments::findKey($document, self::KEY_ID));
    }
}
