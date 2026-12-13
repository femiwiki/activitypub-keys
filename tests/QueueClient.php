<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * An HTTP client that answers each request with the next document, as JSON, or 404 for null
 */
final class QueueClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param list<mixed> $documents
     */
    public function __construct(
        private array $documents = [],
    ) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $document = $this->documents[count($this->requests)] ?? null;
        $this->requests[] = $request;
        if ($document instanceof ResponseInterface) {
            return $document;
        }
        if ($document === null) {
            return new Response(404);
        }
        return new Response(200, ['Content-Type' => 'application/activity+json'], (string) json_encode($document));
    }
}
