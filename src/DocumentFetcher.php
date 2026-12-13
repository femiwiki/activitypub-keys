<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

use Closure;
use Femiwiki\HttpSignatures\Cavage;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * GETs of remote ActivityPub documents over https, such as actors and keys.
 *
 * A server in Mastodon's secure mode (AUTHORIZED_FETCH) refuses unsigned fetches, so a signer
 * can be given to sign each request, for example as the server's instance actor with
 * Cavage::signRequest(). The client should not follow redirects.
 */
class DocumentFetcher
{
    public const ACCEPT = 'application/activity+json, application/ld+json';

    /** @var array<string, mixed> Documents fetched by this object, by URL without fragment */
    private array $fetched = [];

    /**
     * @param ClientInterface $client
     * @param RequestFactoryInterface $requestFactory
     * @param null|Closure(RequestInterface): RequestInterface $signer
     */
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly ?Closure $signer = null,
    ) {}

    /**
     * The JSON document at an https URL, without its fragment, or null if it could not be
     * fetched.
     */
    public function fetch(string $url): mixed
    {
        $url = self::withoutFragment($url);
        $response = $this->get($url);
        if ($response === null || $response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return null;
        }
        $document = json_decode((string) $response->getBody(), associative: true);
        $this->fetched[$url] = $document;
        return $document;
    }

    /**
     * The document this object fetched from the URL before, if it did, such as the actor
     * document a signature's key came from.
     */
    public function getFetched(string $url): mixed
    {
        return $this->fetched[self::withoutFragment($url)] ?? null;
    }

    /**
     * The status code a GET of the https URL answers, or null if there was no answer, such as
     * for an actor that may be gone.
     */
    public function getStatus(string $url): ?int
    {
        return $this->get(self::withoutFragment($url))?->getStatusCode();
    }

    private function get(string $url): ?ResponseInterface
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }
        $request = $this->requestFactory->createRequest('GET', $url)->withHeader('Accept', self::ACCEPT);
        try {
            if ($this->signer !== null) {
                $request = ($this->signer)($request);
            }
            return $this->client->sendRequest($request);
        } catch (ClientExceptionInterface) {
            return null;
        }
    }

    private static function withoutFragment(string $url): string
    {
        return explode('#', $url, limit: 2)[0];
    }
}
