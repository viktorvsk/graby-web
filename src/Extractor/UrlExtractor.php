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

        $parsedUrl = parse_url($decodedUrl);
        if ($parsedUrl === false) {
            throw new InvalidUrlException('Invalid URL format');
        }

        if (! isset($parsedUrl['scheme']) || ! isset($parsedUrl['host'])) {
            throw new InvalidUrlException('URL must include scheme and host');
        }

        $scheme = strtolower($parsedUrl['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidUrlException('URL must use http or https protocol');
        }

        if (strlen($decodedUrl) > self::MAX_URL_LENGTH) {
            throw new InvalidUrlException(
                sprintf('URL exceeds maximum length of %d characters', self::MAX_URL_LENGTH)
            );
        }

        try {
            $this->logger->info('Extracting content from URL', ['url' => $decodedUrl]);

            $result = $this->graby->fetchContent($decodedUrl);

            if (! is_array($result) || empty($result)) {
                throw new ExtractionException('Failed to extract content from URL: empty result');
            }

            return ExtractionResponse::fromGrabyResult($result, $decodedUrl);
        } catch (InvalidUrlException $e) {
            throw $e;
        } catch (ExtractionException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error extracting from URL', [
                'url' => $decodedUrl,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new ExtractionException('Failed to extract content from URL: ' . $e->getMessage(), 0, $e);
        }
    }
}
