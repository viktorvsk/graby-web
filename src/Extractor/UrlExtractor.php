<?php

namespace GrabyHttp\Extractor;

use GrabyHttp\Response\ExtractionResponse;
use Graby\Graby;
use Psr\Log\LoggerInterface;

class UrlExtractor
{
    private Graby $graby;
    private LoggerInterface $logger;

    public function __construct(Graby $graby, LoggerInterface $logger)
    {
        $this->graby = $graby;
        $this->logger = $logger;
    }

    public function extract(string $url): ExtractionResponse
    {
        if (empty(trim($url))) {
            throw new \InvalidArgumentException('URL parameter is required');
        }

        $decodedUrl = urldecode(trim($url));
        
        if (empty($decodedUrl)) {
            throw new \InvalidArgumentException('URL cannot be empty after decoding');
        }
        
        $parsedUrl = parse_url($decodedUrl);
        if ($parsedUrl === false) {
            throw new \InvalidArgumentException('Invalid URL format');
        }
        
        if (!isset($parsedUrl['scheme']) || !isset($parsedUrl['host'])) {
            throw new \InvalidArgumentException('URL must include scheme and host');
        }
        
        $scheme = strtolower($parsedUrl['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('URL must use http or https protocol');
        }
        
        if (strlen($decodedUrl) > 2048) {
            throw new \InvalidArgumentException('URL exceeds maximum length of 2048 characters');
        }

        try {
            $this->logger->info('Extracting content from URL', ['url' => $decodedUrl]);
            
            $result = $this->graby->fetchContent($decodedUrl);
            
            if (!is_array($result) || empty($result)) {
                throw new \RuntimeException('Failed to extract content from URL: empty result');
            }

            return ExtractionResponse::fromGrabyResult($result, $decodedUrl);
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error extracting from URL', [
                'url' => $decodedUrl,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw new \RuntimeException('Failed to extract content from URL: ' . $e->getMessage(), 0, $e);
        }
    }
}

