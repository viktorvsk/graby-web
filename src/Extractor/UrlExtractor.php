<?php

declare(strict_types=1);

namespace GrabyHttp\Extractor;

use Graby\Graby;
use GrabyHttp\Exception\ExtractionException;
use GrabyHttp\Exception\InvalidUrlException;
use GrabyHttp\Response\ExtractionResponse;
use Psr\Log\LoggerInterface;

/**
 * Extracts content from a URL using Graby library.
 */
class UrlExtractor
{
    private const MAX_URL_LENGTH = 2048;

    private Graby $graby;
    private LoggerInterface $logger;

    /**
     * @param Graby $graby The Graby instance for content extraction
     * @param LoggerInterface $logger Logger instance
     */
    public function __construct(Graby $graby, LoggerInterface $logger)
    {
        $this->graby = $graby;
        $this->logger = $logger;
    }

    /**
     * Extract content from a URL.
     *
     * @param string $url The URL to extract content from
     * @return ExtractionResponse The extracted content response
     * @throws InvalidUrlException When URL is invalid
     * @throws ExtractionException When extraction fails
     */
    public function extract(string $url): ExtractionResponse
    {
        if (empty(trim($url))) {
            throw new InvalidUrlException('URL parameter is required');
        }

        $decodedUrl = urldecode(trim($url));

        // @phpstan-ignore-next-line
        if ($decodedUrl === '') {
            throw new InvalidUrlException('URL cannot be empty after decoding');
        }

        $normalizedUrl = $this->normalizeUrl($decodedUrl);

        $parsedUrl = parse_url($normalizedUrl);
        if ($parsedUrl === false) {
            throw new InvalidUrlException('Invalid URL format');
        }

        if (! isset($parsedUrl['host'])) {
            throw new InvalidUrlException('URL must include a valid host');
        }

        $scheme = strtolower($parsedUrl['scheme'] ?? 'http');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidUrlException('URL must use http or https protocol');
        }

        if (strlen($normalizedUrl) > self::MAX_URL_LENGTH) {
            throw new InvalidUrlException(
                sprintf('URL exceeds maximum length of %d characters', self::MAX_URL_LENGTH)
            );
        }

        try {
            $this->logger->info('Extracting content from URL', ['url' => $normalizedUrl]);

            $result = $this->graby->fetchContent($normalizedUrl);

            if (! is_array($result) || empty($result)) {
                throw new ExtractionException('Failed to extract content from URL: empty result');
            }

            return ExtractionResponse::fromGrabyResult($result, $normalizedUrl);
        } catch (InvalidUrlException $e) {
            throw $e;
        } catch (ExtractionException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error extracting from URL', [
                'url' => $normalizedUrl,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new ExtractionException('Failed to extract content from URL: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Normalize URL by adding scheme if missing and fixing common issues.
     *
     * @param string $url The URL to normalize
     * @return string The normalized URL
     */
    private function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return $url;
        }

        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:\/\//', $url)) {
            $parsed = parse_url($url);
            if ($parsed !== false && isset($parsed['scheme'])) {
                $scheme = strtolower($parsed['scheme']);
                if (in_array($scheme, ['http', 'https'], true)) {
                    return $url;
                }
            }
        }

        $parsed = parse_url($url);

        if ($parsed !== false && isset($parsed['host'])) {
            $normalized = 'http://';
            if (isset($parsed['user'])) {
                $normalized .= $parsed['user'];
                if (isset($parsed['pass'])) {
                    $normalized .= ':' . $parsed['pass'];
                }
                $normalized .= '@';
            }
            $normalized .= $parsed['host'];
            if (isset($parsed['port'])) {
                $normalized .= ':' . $parsed['port'];
            }
            if (isset($parsed['path'])) {
                $normalized .= $parsed['path'];
            }
            if (isset($parsed['query'])) {
                $normalized .= '?' . $parsed['query'];
            }
            if (isset($parsed['fragment'])) {
                $normalized .= '#' . $parsed['fragment'];
            }

            return $normalized;
        }

        if (preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*\.[a-zA-Z]{2,}(\/.*)?$/', $url)) {
            return 'http://' . $url;
        }

        if (strpos($url, '://') === false && strpos($url, '/') !== 0 && preg_match('/[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $url)) {
            return 'http://' . $url;
        }

        return $url;
    }
}
