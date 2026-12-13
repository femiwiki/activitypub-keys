<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use Femiwiki\ActivityPubKeys\DocumentFetcher;
use Femiwiki\HttpSignatures\Cavage;
use Femiwiki\HttpSignatures\Signature;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(DocumentFetcher::class)]
class DocumentFetcherTest extends TestCase
{
    private const INSTANCE_KEY_ID = 'https://fedi.example.org/actors/wiki#main-key';

    public function testFetchIsSignedAsTheInstanceActor(): void
    {
        [$private, $public] = KeyPair::generate();
        $client = new QueueClient([['id' => 'https://remote.example/users/a']]);
        $fetcher = new DocumentFetcher(
            $client,
            new HttpFactory(),
            static fn(RequestInterface $request): RequestInterface => Cavage::signRequest(
                $request,
                self::INSTANCE_KEY_ID,
                $private,
            ),
        );

        $document = $fetcher->fetch('https://remote.example/users/a?page=1#main-key');
        $this->assertSame(['id' => 'https://remote.example/users/a'], $document);
        $this->assertSame($document, $fetcher->getFetched('https://remote.example/users/a?page=1#other'));
        $this->assertCount(1, $client->requests);
        $request = $client->requests[0];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://remote.example/users/a?page=1', (string) $request->getUri());
        $this->assertSame(DocumentFetcher::ACCEPT, $request->getHeaderLine('Accept'));

        $headers = [
            'host' => $request->getHeaderLine('Host'),
            'date' => $request->getHeaderLine('Date'),
        ];
        $this->assertSame('remote.example', $headers['host']);
        $parsed = Signature::parse($request->getHeaderLine('Signature'));
        $this->assertNotNull($parsed);
        $this->assertSame(self::INSTANCE_KEY_ID, $parsed->keyId);
        $this->assertSame(['(request-target)', 'host', 'date'], $parsed->headers);
        $this->assertNull($parsed->check('GET', $headers, '', time()));
        $this->assertTrue($parsed->verify('GET', '/users/a?page=1', $headers, $public));
    }

    public function testFetchSkipsWhatIsNotHttps(): void
    {
        $client = new QueueClient([['id' => 'http://remote.example/users/a']]);
        $fetcher = new DocumentFetcher($client, new HttpFactory());
        $this->assertNull($fetcher->fetch('http://remote.example/users/a'));
        $this->assertNull($fetcher->getStatus('http://remote.example/users/a'));
        $this->assertSame([], $client->requests);
    }

    public function testFetchFails(): void
    {
        $fetcher = new DocumentFetcher(new QueueClient([new Response(500), null]), new HttpFactory());
        $this->assertNull($fetcher->fetch('https://remote.example/users/a'));
        $this->assertNull($fetcher->fetch('https://remote.example/users/a'));
    }

    public function testGetStatus(): void
    {
        $fetcher = new DocumentFetcher(new QueueClient([null, new Response(410)]), new HttpFactory());
        $this->assertSame(404, $fetcher->getStatus('https://remote.example/users/a'));
        $this->assertSame(410, $fetcher->getStatus('https://remote.example/users/a#main-key'));
    }
}
