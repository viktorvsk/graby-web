<?php

namespace GrabyHttp\Extractor;

use GrabyHttp\Response\ExtractionResponse;
use Graby\Graby;
use Psr\Log\LoggerInterface;

class HtmlExtractor
{
    private Graby $graby;
    private LoggerInterface $logger;
    private int $maxHtmlSize;

    public function __construct(Graby $graby, LoggerInterface $logger, int $maxHtmlSize = 10485760)
    {
        $this->graby = $graby;
        $this->logger = $logger;
        $this->maxHtmlSize = $maxHtmlSize;
    }

    public function extract(string $html): ExtractionResponse
    {
        if (empty(trim($html))) {
            throw new \InvalidArgumentException('HTML parameter is required');
        }

        $htmlSize = strlen($html);
        if ($htmlSize === 0) {
            throw new \InvalidArgumentException('HTML content cannot be empty');
        }
        
        if ($htmlSize > $this->maxHtmlSize) {
            throw new \InvalidArgumentException(
                sprintf('HTML content exceeds maximum size of %d bytes', $this->maxHtmlSize)
            );
        }
        
        if ($htmlSize < 10) {
            throw new \InvalidArgumentException('HTML content is too short to be valid');
        }

        try {
            $this->logger->info('Extracting content from HTML', ['size' => $htmlSize]);
            
            if (!mb_check_encoding($html, 'UTF-8')) {
                $html = mb_convert_encoding($html, 'UTF-8', mb_detect_encoding($html) ?: 'UTF-8');
            }
            
            $html = $this->normalizeHtml($html);
            
            $reflection = new \ReflectionClass($this->graby);
            $extractorProperty = $reflection->getProperty('extractor');
            $extractorProperty->setAccessible(true);
            $extractor = $extractorProperty->getValue($this->graby);
            
            $url = 'http://example.com';
            
            $extractorReflection = new \ReflectionClass($extractor);
            
            $buildSiteConfigMethod = $extractorReflection->getMethod('buildSiteConfig');
            $buildSiteConfigMethod->setAccessible(true);
            $buildSiteConfigMethod->invoke($extractor, $url);
            
            $processMethod = $extractorReflection->getMethod('process');
            $processMethod->setAccessible(true);
            $processResult = $processMethod->invoke($extractor, $html, $url, null, false);
            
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
            
            $contentBlock = $getContentMethod->invoke($extractor);
            $extractedTitle = $getTitleMethod->invoke($extractor);
            $extractedLanguage = $getLanguageMethod->invoke($extractor);
            $extractedDate = $getDateMethod->invoke($extractor);
            $extractedAuthors = $getAuthorsMethod->invoke($extractor);
            
            $extractedHtml = '';
            if (null !== $contentBlock) {
                if ($contentBlock instanceof \DOMElement) {
                    $tagName = strtolower($contentBlock->tagName);
                    if (in_array($tagName, ['div', 'article', 'section', 'header', 'footer', 'li', 'td'], true)) {
                        $extractedHtml = $contentBlock->innerHTML ?? '';
                    } else {
                        $extractedHtml = $contentBlock->ownerDocument->saveXML($contentBlock);
                    }
                } elseif (is_string($contentBlock)) {
                    $extractedHtml = $contentBlock;
                }
                
                $extractedHtml = preg_replace('!<p>[\s\h\v]*</p>!u', '', (string) $extractedHtml);
                $extractedHtml = trim($extractedHtml);
            }
            
            if (empty($extractedHtml) && false === $processResult) {
                $this->logger->warning('Graby process returned false, attempting fallback extraction');
                $extractedHtml = $this->extractFallbackContent($html);
            }
            
            $result = [
                'url' => $url,
                'title' => $extractedTitle ?? '',
                'html' => $extractedHtml,
                'language' => $extractedLanguage ?? '',
                'date' => $extractedDate,
                'authors' => $extractedAuthors ?? [],
            ];
            
            if (is_string($result['authors'])) {
                $result['authors'] = [$result['authors']];
            }
            
            if (empty($result['html']) && empty($result['title'])) {
                throw new \RuntimeException('Failed to extract content from HTML: no extractable content found');
            }

            return ExtractionResponse::fromGrabyResult($result, $url);
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error extracting from HTML', [
                'size' => $htmlSize,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw new \RuntimeException('Failed to extract content from HTML: ' . $e->getMessage(), 0, $e);
        }
    }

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
        
        $isFragment = !$hasDoctype && !$hasHtmlTag;
        
        if ($isFragment) {
            $this->logger->info('Detected HTML fragment, wrapping in document structure');
            $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';
            return $html;
        }
        
        if (!$hasDoctype) {
            $this->logger->info('Adding missing DOCTYPE');
            if ($hasHtmlTag) {
                $html = '<!DOCTYPE html>' . $html;
            } else {
                $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';
                return $html;
            }
        }
        
        if (!$hasHtmlTag) {
            $this->logger->info('Adding missing html tag');
            $html = '<html lang="en">' . $html . '</html>';
        }
        
        if (!$hasLang) {
            $this->logger->info('Adding missing lang attribute to html tag');
            $html = preg_replace('/(<html[^>]*)(>)/i', '$1 lang="en"$2', $html, 1);
        }
        
        if (!$hasHeadTag) {
            $this->logger->info('Adding missing head tag');
            if ($hasBodyTag) {
                $html = preg_replace('/(<body[^>]*>)/i', '<head><meta charset="UTF-8"></head>$1', $html, 1);
            } else {
                $html = preg_replace('/(<html[^>]*>)/i', '$1<head><meta charset="UTF-8"></head>', $html, 1);
            }
        } elseif (!$hasCharset) {
            $this->logger->info('Adding missing charset meta tag');
            $html = preg_replace('/(<head[^>]*>)/i', '$1<meta charset="UTF-8">', $html, 1);
        }
        
        if (!$hasBodyTag) {
            $this->logger->info('Adding missing body tag');
            $html = preg_replace('/(<\/head>)/i', '$1<body>', $html, 1);
            if (!preg_match('/<\/body>/i', $html)) {
                $html = preg_replace('/(<\/html>)/i', '</body>$1', $html, 1);
            }
        }
        
        return $html;
    }

    private function extractFallbackContent(string $html): string
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body instanceof \DOMElement) {
            $content = $dom->saveHTML($body);
            $content = preg_replace('/<\/?body[^>]*>/i', '', $content);
            $content = trim($content);
            if (!empty($content)) {
                return $content;
            }
        }
        
        $content = strip_tags($html);
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);
        
        if (!empty($content) && strlen($content) > 20) {
            return '<p>' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        
        return '';
    }
}

