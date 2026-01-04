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
            
            if (false === $processResult) {
                throw new \RuntimeException('Failed to extract content from HTML: process returned false');
            }
            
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
}

