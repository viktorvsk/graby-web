<?php

declare(strict_types=1);

namespace GrabyHttp\Extractor;

use Graby\Graby;
use GrabyHttp\Exception\ExtractionException;
use GrabyHttp\Exception\InvalidHtmlException;
use GrabyHttp\Response\ExtractionResponse;
use Psr\Log\LoggerInterface;

/**
 * Extracts content from raw HTML using Graby library.
 */
class HtmlExtractor
{
    private const MAX_HTML_SIZE = 10485760;
    private const MIN_HTML_SIZE = 10;

    private Graby $graby;
    private LoggerInterface $logger;
    private int $maxHtmlSize;

    /**
     * @param Graby $graby The Graby instance for content extraction
     * @param LoggerInterface $logger Logger instance
     * @param int $maxHtmlSize Maximum HTML size in bytes (default: 10MB)
     */
    public function __construct(Graby $graby, LoggerInterface $logger, int $maxHtmlSize = self::MAX_HTML_SIZE)
    {
        $this->graby = $graby;
        $this->logger = $logger;
        $this->maxHtmlSize = $maxHtmlSize;
    }

    /**
     * Extract content from HTML string.
     *
     * @param string $html The HTML content to extract from
     * @return ExtractionResponse The extracted content response
     * @throws InvalidHtmlException When HTML is invalid or empty
     * @throws ExtractionException When extraction fails
     */
    public function extract(string $html, ?string $sourceUrl = null): ExtractionResponse
    {
        if (empty(trim($html))) {
            throw new InvalidHtmlException('HTML parameter is required');
        }

        $htmlSize = strlen($html);
        if ($htmlSize === 0) {
            throw new InvalidHtmlException('HTML content cannot be empty');
        }

        if ($htmlSize > $this->maxHtmlSize) {
            throw new InvalidHtmlException(
                sprintf('HTML content exceeds maximum size of %d bytes', $this->maxHtmlSize)
            );
        }

        if ($htmlSize < self::MIN_HTML_SIZE) {
            throw new InvalidHtmlException('HTML content is too short to be valid');
        }

        try {
            $this->logger->info('Extracting content from HTML', ['size' => $htmlSize]);

            if (! mb_check_encoding($html, 'UTF-8')) {
                $detectedEncoding = mb_detect_encoding($html, null, true);
                $converted = mb_convert_encoding($html, 'UTF-8', $detectedEncoding !== false ? $detectedEncoding : 'UTF-8');
                $html = $converted !== false ? $converted : $html;
            }

            $html = $this->normalizeHtml($html);

            $url = $this->sourceUrl($sourceUrl);
            $extractor = $this->getExtractorViaReflection();
            $processResult = $this->processExtractor($extractor, $html, $url);
            $extractionData = $this->invokeExtractorMethods($extractor);
            $extractedHtml = $this->processContentBlock($extractionData['contentBlock'], $html, $processResult);

            $result = [
                'url' => $url,
                'title' => $extractionData['title'] ?? '',
                'html' => $extractedHtml,
                'text' => $this->visibleText($extractedHtml),
                'full_page_text' => $this->visibleText($html),
                'language' => $extractionData['language'] ?? '',
                'date' => $extractionData['date'],
                'authors' => $extractionData['authors'] ?? [],
                'extractor_version' => $this->extractorVersion(),
            ];

            if (is_string($result['authors'])) {
                $result['authors'] = [$result['authors']];
            }

            if (empty($result['html']) && empty($result['title'])) {
                throw new ExtractionException('Failed to extract content from HTML: no extractable content found');
            }

            return ExtractionResponse::fromGrabyResult($result, $url);
        } catch (InvalidHtmlException $e) {
            throw $e;
        } catch (ExtractionException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error extracting from HTML', [
                'size' => $htmlSize,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new ExtractionException('Failed to extract content from HTML: ' . $e->getMessage(), 0, $e);
        }
    }

    private function extractorVersion(): string
    {
        $version = getenv('GRABY_WEB_VERSION');

        return false !== $version ? $version : (string) ($_ENV['GRABY_WEB_VERSION'] ?? 'dev');
    }

    private function sourceUrl(?string $sourceUrl): string
    {
        if ($sourceUrl === null || trim($sourceUrl) === '') {
            return 'http://example.com';
        }

        $url = trim($sourceUrl);
        $parts = parse_url($url);
        if (
            $parts === false
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new InvalidHtmlException('Source URL must be credential-free HTTP(S)');
        }

        return $url;
    }

    private function visibleText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return '';
        }

        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//script|//style|//noscript|//template|//svg') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        $root = $dom->getElementsByTagName('body')->item(0) ?? $dom->documentElement;
        if ($root === null) {
            return '';
        }

        $parts = [];
        foreach ($xpath->query('.//text()', $root) ?: [] as $node) {
            $value = html_entity_decode($node->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value);
            if ($value !== null && trim($value) !== '') {
                $parts[] = trim($value);
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Normalize HTML by adding missing structure elements.
     *
     * @param string $html The HTML to normalize
     * @return string Normalized HTML
     */
    private function normalizeHtml(string $html): string
    {
        $html = trim($html);

        if (empty($html)) {
            return $html;
        }

        $hasDoctype = stripos($html, '<!DOCTYPE') !== false;
        $hasHtmlTag = stripos($html, '<html') !== false;
        $hasHeadTag = stripos($html, '<head') !== false;
        $hasBodyTag = stripos($html, '<body') !== false;
        $hasCharset = stripos($html, 'charset') !== false;
        $hasLang = preg_match('/<html[^>]*\s+lang\s*=/i', $html);

        $isFragment = ! $hasDoctype && ! $hasHtmlTag;

        if ($isFragment) {
            $this->logger->info('Detected HTML fragment, wrapping in document structure');
            $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';

            return $html;
        }

        if (! $hasDoctype) {
            $this->logger->info('Adding missing DOCTYPE');
            if ($hasHtmlTag) {
                $html = '<!DOCTYPE html>' . $html;
            } else {
                $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';

                return $html;
            }
        }

        if (! $hasHtmlTag) {
            $this->logger->info('Adding missing html tag');
            $html = '<html lang="en">' . $html . '</html>';
        }

        if (! $hasLang) {
            $this->logger->info('Adding missing lang attribute to html tag');
            $replaced = preg_replace('/(<html[^>]*)(>)/i', '$1 lang="en"$2', $html, 1);
            $html = $replaced !== null ? $replaced : $html;
        }

        if (! $hasHeadTag) {
            $this->logger->info('Adding missing head tag');
            if ($hasBodyTag) {
                $replaced = preg_replace('/(<body[^>]*>)/i', '<head><meta charset="UTF-8"></head>$1', $html, 1);
                $html = $replaced !== null ? $replaced : $html;
            } else {
                $replaced = preg_replace('/(<html[^>]*>)/i', '$1<head><meta charset="UTF-8"></head>', $html, 1);
                $html = $replaced !== null ? $replaced : $html;
            }
        } elseif (! $hasCharset) {
            $this->logger->info('Adding missing charset meta tag');
            $replaced = preg_replace('/(<head[^>]*>)/i', '$1<meta charset="UTF-8">', $html, 1);
            $html = $replaced !== null ? $replaced : $html;
        }

        if (! $hasBodyTag) {
            $this->logger->info('Adding missing body tag');
            $replaced = preg_replace('/(<\/head>)/i', '$1<body>', $html, 1);
            $html = $replaced !== null ? $replaced : $html;
            if ($html !== null && ! preg_match('/<\/body>/i', $html)) {
                $replaced = preg_replace('/(<\/html>)/i', '</body>$1', $html, 1);
                $html = $replaced !== null ? $replaced : $html;
            }
        }

        return $html;
    }

    /**
     * Get the internal extractor instance from Graby using reflection.
     *
     * @return object The extractor instance
     */
    private function getExtractorViaReflection(): object
    {
        $reflection = new \ReflectionClass($this->graby);
        $extractorProperty = $reflection->getProperty('extractor');
        $extractorProperty->setAccessible(true);

        return $extractorProperty->getValue($this->graby);
    }

    /**
     * Process HTML through the extractor.
     *
     * @param object $extractor The extractor instance
     * @param string $html The HTML to process
     * @param string $url The URL context
     * @return bool True if processing succeeded
     */
    private function processExtractor(object $extractor, string $html, string $url): bool
    {
        $extractorReflection = new \ReflectionClass($extractor);

        $buildSiteConfigMethod = $extractorReflection->getMethod('buildSiteConfig');
        $buildSiteConfigMethod->setAccessible(true);
        $buildSiteConfigMethod->invoke($extractor, $url);

        $processMethod = $extractorReflection->getMethod('process');
        $processMethod->setAccessible(true);

        return (bool) $processMethod->invoke($extractor, $html, $url, null, false);
    }

    /**
     * Invoke extraction methods on the extractor instance.
     *
     * @param object $extractor The extractor instance
     * @return array<string, mixed> Extraction data including content, title, language, date, and authors
     */
    private function invokeExtractorMethods(object $extractor): array
    {
        $extractorReflection = new \ReflectionClass($extractor);

        $getContentMethod = $extractorReflection->getMethod('getContent');
        $getTitleMethod = $extractorReflection->getMethod('getTitle');
        $getLanguageMethod = $extractorReflection->getMethod('getLanguage');
        $getDateMethod = $extractorReflection->getMethod('getDate');
        $getAuthorsMethod = $extractorReflection->getMethod('getAuthors');

        $getContentMethod->setAccessible(true);
        $getTitleMethod->setAccessible(true);
        $getLanguageMethod->setAccessible(true);
        $getDateMethod->setAccessible(true);
        $getAuthorsMethod->setAccessible(true);

        return [
            'contentBlock' => $getContentMethod->invoke($extractor),
            'title' => $getTitleMethod->invoke($extractor),
            'language' => $getLanguageMethod->invoke($extractor),
            'date' => $getDateMethod->invoke($extractor),
            'authors' => $getAuthorsMethod->invoke($extractor),
        ];
    }

    /**
     * Process the extracted content block into HTML string.
     *
     * @param mixed $contentBlock The content block (DOMElement or string)
     * @param string $html Original HTML for fallback
     * @param bool $processResult Whether processing succeeded
     * @return string Processed HTML content
     */
    private function processContentBlock(mixed $contentBlock, string $html, bool $processResult): string
    {
        $extractedHtml = '';

        if ($contentBlock !== null) {
            if ($contentBlock instanceof \DOMElement) {
                $tagName = strtolower($contentBlock->tagName);
                if (in_array($tagName, ['div', 'article', 'section', 'header', 'footer', 'li', 'td'], true)) {
                    $extractedHtml = $contentBlock->innerHTML ?? '';
                } else {
                    $ownerDoc = $contentBlock->ownerDocument;
                    if ($ownerDoc !== null) {
                        $extractedHtml = $ownerDoc->saveXML($contentBlock) ?: '';
                    }
                }
            } elseif (is_string($contentBlock)) {
                $extractedHtml = $contentBlock;
            }

            $replaced = preg_replace('!<p>[\s\h\v]*</p>!u', '', (string) $extractedHtml);
            $extractedHtml = $replaced !== null ? trim($replaced) : '';
        }

        if (empty($extractedHtml) && ! $processResult) {
            $this->logger->warning('Graby process returned false, attempting fallback extraction');
            $extractedHtml = $this->extractFallbackContent($html);
        }

        return $extractedHtml;
    }

    /**
     * Extract content using fallback method when primary extraction fails.
     *
     * @param string $html The HTML to extract from
     * @return string Extracted content or empty string
     */
    private function extractFallbackContent(string $html): string
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body instanceof \DOMElement) {
            $content = $dom->saveHTML($body);
            if ($content !== false) {
                $replaced = preg_replace('/<\/?body[^>]*>/i', '', $content);
                $content = $replaced !== null ? trim($replaced) : '';
                if (! empty($content)) {
                    return $content;
                }
            }
        }

        $content = strip_tags($html);
        $replaced = preg_replace('/\s+/', ' ', $content);
        $content = $replaced !== null ? trim($replaced) : '';

        if (! empty($content) && strlen($content) > 20) {
            return '<p>' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '</p>';
        }

        return '';
    }
}
