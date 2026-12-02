<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The whole guard against server-side request forgery: host list, address check,
 * a resolved address pinned into the request, and limits on time, size and type.
 */
final class PlatformFetcher
{
    // A host equals one of these or ends in a dot plus one, so `evil-printables.com` fails.
    public const array PLATFORMS = [
        'printables.com' => 'Printables',
    ];

    public const int MAX_IMAGE_BYTES = 5_242_880;

    public const int MAX_PAGE_BYTES = 2_097_152;

    private const float BUDGET = 5.0;

    private const float MIN_SLICE = 0.5;

    private const int MAX_REDIRECTS = 3;

    private const string USER_AGENT = 'krausgedruckt/1.0 (+https://www.krausgedruckt.de)';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly HostResolver $hostResolver,
    ) {
    }

    public function platformOf(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (false === is_string($host) || '' === $host || str_starts_with($host, '.')) {
            return null;
        }

        $host = strtolower($host);

        foreach (self::PLATFORMS as $domain => $name) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @throws LookupFailedException
     */
    public function fetchPage(string $url): string
    {
        return $this->fetch($url, ['text/html'], self::MAX_PAGE_BYTES)['body'];
    }

    /**
     * A redirect is refused: the other side may not repeat the body.
     *
     * @throws LookupFailedException
     */
    public function postJson(string $url, string $payload): string
    {
        return $this->fetch($url, ['application/json'], self::MAX_PAGE_BYTES, $payload)['body'];
    }

    /**
     * @return array{body: string, type: string}
     *
     * @throws LookupFailedException
     */
    public function fetchImage(string $url): array
    {
        return $this->fetch($url, ['image/avif', 'image/gif', 'image/jpeg', 'image/png', 'image/webp'], self::MAX_IMAGE_BYTES);
    }

    /**
     * @param list<string> $allowedTypes
     *
     * @return array{body: string, type: string}
     *
     * @throws LookupFailedException
     */
    private function fetch(string $url, array $allowedTypes, int $maxBytes, ?string $payload = null): array
    {
        $deadline = microtime(true) + self::BUDGET;
        $target = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; ++$hop) {
            $checked = $this->guard($target);

            try {
                $options = [
                    'headers' => ['User-Agent' => self::USER_AGENT],
                    'max_duration' => $this->remaining($deadline),
                    'max_redirects' => 0,
                    'resolve' => [$checked['host'] => $checked['ip']],
                    'timeout' => $this->remaining($deadline),
                ];

                if (null !== $payload) {
                    $options['headers']['Content-Type'] = 'application/json';
                    $options['body'] = $payload;
                }

                $response = $this->httpClient->request(null === $payload ? 'GET' : 'POST', $checked['url'], $options);

                $status = $response->getStatusCode();

                if ($status >= 300 && $status < 400) {
                    if (null !== $payload) {
                        throw new LookupFailedException(LookupFailure::Unreachable, 'A posted request was redirected.');
                    }

                    $location = $response->getHeaders(false)['location'][0] ?? null;

                    if (false === is_string($location) || '' === $location) {
                        throw new LookupFailedException(LookupFailure::Unreachable, 'Redirect without a target.');
                    }

                    $target = $this->absolutize($location, $checked['url']);

                    continue;
                }

                if (200 !== $status) {
                    throw new LookupFailedException(LookupFailure::Unreachable, sprintf('Answered %d.', $status));
                }

                $type = $this->checkedType($response->getHeaders(false), $allowedTypes);

                return ['body' => $this->readAtMost($response, $maxBytes), 'type' => $type];
            } catch (HttpExceptionInterface $exception) {
                throw new LookupFailedException(LookupFailure::Unreachable, $exception->getMessage(), $exception);
            }
        }

        throw new LookupFailedException(LookupFailure::Unreachable, 'Too many redirects.');
    }

    /**
     * @return array{host: string, ip: string, url: string}
     *
     * @throws LookupFailedException
     */
    private function guard(string $url): array
    {
        $parts = parse_url($url);

        if (false === $parts || ($parts['scheme'] ?? null) !== 'https') {
            throw new LookupFailedException(LookupFailure::UnsupportedAddress, 'Only https is fetched.');
        }

        if (isset($parts['port']) && 443 !== $parts['port']) {
            throw new LookupFailedException(LookupFailure::UnsupportedAddress, 'Only the default port is fetched.');
        }

        // Credentials in the authority would be handed to the platform.
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new LookupFailedException(LookupFailure::UnsupportedAddress, 'No credentials are sent.');
        }

        if (null === $this->platformOf($url)) {
            throw new LookupFailedException(LookupFailure::UnsupportedAddress, 'Host is not a platform we read.');
        }

        $host = strtolower($parts['host']);
        $addresses = $this->hostResolver->resolve($host);

        if ([] === $addresses) {
            throw new LookupFailedException(LookupFailure::Unreachable, 'Host does not resolve.');
        }

        // Every answer is checked, so a public-and-private name fails.
        foreach ($addresses as $address) {
            if (false === filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new LookupFailedException(LookupFailure::UnsupportedAddress, 'Host points into a reserved range.');
            }
        }

        // Rebuilt from the checked parts, never the string the visitor typed: every
        // disagreement between two parsers of one address is a way around the guard.
        return [
            'host' => $host,
            'ip' => $addresses[0],
            'url' => 'https://'.$host.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''),
        ];
    }

    /**
     * @throws LookupFailedException
     */
    private function remaining(float $deadline): float
    {
        $left = $deadline - microtime(true);

        if ($left <= 0) {
            throw new LookupFailedException(LookupFailure::Unreachable, 'Ran out of time.');
        }

        return max(self::MIN_SLICE, $left);
    }

    /**
     * @param array<string, list<string>> $headers
     * @param list<string>                $allowedTypes
     *
     * @throws LookupFailedException
     */
    private function checkedType(array $headers, array $allowedTypes): string
    {
        $header = $headers['content-type'][0] ?? '';
        $type = strtolower(trim(explode(';', $header)[0]));

        if (false === in_array($type, $allowedTypes, true)) {
            throw new LookupFailedException(LookupFailure::Unreachable, sprintf('Answered with %s.', '' !== $type ? $type : 'no media type'));
        }

        return $type;
    }

    /**
     * `Content-Length` is written by the other side and may understate.
     *
     * @throws LookupFailedException
     */
    private function readAtMost(ResponseInterface $response, int $maxBytes): string
    {
        $body = '';

        foreach ($this->httpClient->stream($response) as $chunk) {
            $body .= $chunk->getContent();

            if (strlen($body) > $maxBytes) {
                throw new LookupFailedException(LookupFailure::Unreachable, sprintf('Answer exceeds %d bytes.', $maxBytes));
            }
        }

        return $body;
    }

    private function absolutize(string $location, string $base): string
    {
        if (str_starts_with($location, 'https://') || str_starts_with($location, 'http://')) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = 'https://'.($parts['host'] ?? '');

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $path = $parts['path'] ?? '/';

        return $origin.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }
}
