# activitypub-keys

Fetch ActivityPub actors' public keys, confirm which actor owns each, keep them
in a cache and verify signed requests with them, in PHP.

[HTTP Signatures] leave finding the key a `keyId` names to the application.
This library does it the way the fediverse does: it fetches the key's document
and takes the key only when its owner is confirmed. Either the key came from
the owner's own actor document, or the owner, on the same host as the key,
lists the same key. Signatures themselves are checked by
[femiwiki/http-signatures].

It works with any [PSR-18] HTTP client, [PSR-17] request factory and [PSR-16]
cache.

```php
use Femiwiki\ActivityPubKeys\DocumentFetcher;
use Femiwiki\ActivityPubKeys\RemoteKeys;
use Femiwiki\ActivityPubKeys\Verifier;
use Femiwiki\HttpSignatures\Cavage;
use Psr\Http\Message\RequestInterface;

// $client: a PSR-18 client that does not follow redirects, with a short timeout
$fetcher = new DocumentFetcher(
    $client,
    $requestFactory,
    // Optional: sign the GETs as an actor of your own, for servers that refuse
    // unsigned fetches (Mastodon's secure mode)
    fn (RequestInterface $request): RequestInterface =>
        Cavage::signRequest($request, $instanceKeyId, $instancePrivateKeyPem),
);
$keys = new RemoteKeys($fetcher, $cache);

// The actor that signed the request, or null when the signature is not good
$actorId = (new Verifier($keys))->verify('POST', $target, $headers, $body);

// When an actor is deleted
$keys->forget($keyId);
```

A key that could not be fetched is not asked for again for five minutes, and a
cached key that fails to verify a signature is fetched again at most once per
five minutes. `DocumentFetcher::getFetched()` gives back the actor document a
key came from, so it need not be fetched again.

It was split out of [FediFeeds](https://github.com/femiwiki/FediFeeds), which
keeps its MediaWiki adapters.

Licensed under the [Apache License 2.0](LICENSE).

[HTTP Signatures]: https://datatracker.ietf.org/doc/html/draft-cavage-http-signatures-12
[femiwiki/http-signatures]: https://github.com/femiwiki/http-signatures
[PSR-16]: https://www.php-fig.org/psr/psr-16/
[PSR-17]: https://www.php-fig.org/psr/psr-17/
[PSR-18]: https://www.php-fig.org/psr/psr-18/
