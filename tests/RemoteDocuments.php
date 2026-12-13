<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use Femiwiki\ActivityPubKeys\DocumentFetcher;
use Femiwiki\ActivityPubKeys\RemoteKeys;
use Femiwiki\ActivityPubKeys\Verifier;
use Femiwiki\HttpSignatures\Cavage;
use Femiwiki\HttpSignatures\Digest;
use GuzzleHttp\Psr7\HttpFactory;

/**
 * Remote actors, keys and signed requests for tests
 */
trait RemoteDocuments
{
    protected const KEY_ID = 'https://remote.example/users/a#main-key';
    protected const OWNER = 'https://remote.example/users/a';
    protected const KEY_DOCUMENT_ID = 'https://remote.example/keys/a';
    protected const NOW = 1_792_320_000;

    private QueueClient $client;

    private Verifier $verifier;

    /**
     * @return array<string, mixed>
     */
    private static function newActor(string $publicKeyPem, string $keyId = self::KEY_ID): array
    {
        return [
            'id' => self::OWNER,
            'type' => 'Person',
            'publicKey' => ['id' => $keyId, 'owner' => self::OWNER, 'publicKeyPem' => $publicKeyPem],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function newKeyDocument(string $publicKeyPem, string $owner = self::OWNER): array
    {
        return ['id' => self::KEY_DOCUMENT_ID, 'owner' => $owner, 'publicKeyPem' => $publicKeyPem];
    }

    /**
     * @param list<mixed> $documents What each fetch answers, in turn
     */
    private function newRemoteKeys(array $documents): RemoteKeys
    {
        $this->client = new QueueClient($documents);
        $keys = new RemoteKeys(new DocumentFetcher($this->client, new HttpFactory()), new ArrayCache());
        $this->verifier = new Verifier($keys);
        return $keys;
    }

    private function fetches(): int
    {
        return count($this->client->requests);
    }

    /**
     * @return array<string, string>
     */
    private static function newSignedPost(string $privateKeyPem, string $body, string $keyId = self::KEY_ID): array
    {
        $headers = [
            'host' => 'fedi.example.org',
            'date' => gmdate('D, d M Y H:i:s \G\M\T', self::NOW),
            'digest' => Digest::of($body),
        ];
        $headers['signature'] = Cavage::sign('POST', '/actors/inbox', $headers, $keyId, $privateKeyPem);
        return $headers;
    }
}
