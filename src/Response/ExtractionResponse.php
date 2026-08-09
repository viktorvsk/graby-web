<?php

declare(strict_types=1);

namespace GrabyHttp\Response;

/**
 * Response object representing extracted content from a URL or HTML.
 */
class ExtractionResponse
{
    private string $url;
    private string $title;
    private string $content;
    private string $language;
    private string $publishedAt;
    private string $authors;
    private string $originUrl;
    private string $text;
    private string $fullPageText;
    private string $extractorVersion;

    /**
     * @param string $url The URL of the extracted content
     * @param string $title The title of the extracted content
     * @param string $content The HTML content of the extracted article
     * @param string $language The language code of the content
     * @param string $publishedAt ISO 8601 formatted publication date
     * @param string $authors Comma-separated list of authors
     * @param string $originUrl The original URL that was processed
     */
    public function __construct(
        string $url = '',
        string $title = '',
        string $content = '',
        string $language = '',
        string $publishedAt = '',
        string $authors = '',
        string $originUrl = '',
        string $text = '',
        string $fullPageText = '',
        string $extractorVersion = 'dev'
    ) {
        $this->url = $url;
        $this->title = $title;
        $this->content = $content;
        $this->language = $language;
        $this->publishedAt = $publishedAt;
        $this->authors = $authors;
        $this->originUrl = $originUrl;
        $this->text = $text;
        $this->fullPageText = $fullPageText;
        $this->extractorVersion = $extractorVersion;
    }

    /**
     * Create an ExtractionResponse from a Graby result array.
     *
     * @param array<string, mixed> $grabyResult The result array from Graby
     * @param string|null $originalUrl The original URL that was processed
     * @return self
     */
    public static function fromGrabyResult(array $grabyResult, ?string $originalUrl = null): self
    {
        $url = '';
        if (isset($grabyResult['url'])) {
            $url = is_string($grabyResult['url']) ? $grabyResult['url'] : '';
        } elseif (isset($grabyResult['html']['url'])) {
            $url = is_string($grabyResult['html']['url']) ? $grabyResult['html']['url'] : '';
        }

        $title = '';
        if (isset($grabyResult['title'])) {
            $title = is_string($grabyResult['title']) ? $grabyResult['title'] : '';
        }

        $content = '';
        if (isset($grabyResult['html'])) {
            if (is_string($grabyResult['html'])) {
                $content = $grabyResult['html'];
            } elseif (is_array($grabyResult['html'])) {
                $content = $grabyResult['html']['body'] ?? $grabyResult['html']['content'] ?? '';
                if (is_array($content)) {
                    $content = '';
                }
            }
        }

        $language = '';
        if (isset($grabyResult['language'])) {
            $language = is_string($grabyResult['language']) ? $grabyResult['language'] : '';
        }

        $date = $grabyResult['date'] ?? null;
        $publishedAt = '';

        if ($date !== null && $date !== '') {
            if (is_numeric($date)) {
                $timestamp = (int) $date;
                if ($timestamp > 0) {
                    $publishedAt = date('c', $timestamp);
                }
            } elseif (is_string($date) && ! empty($date)) {
                try {
                    $dateTime = new \DateTime($date);
                    $publishedAt = $dateTime->format('c');
                } catch (\Exception $e) {
                    $publishedAt = '';
                }
            } elseif ($date instanceof \DateTime) {
                $publishedAt = $date->format('c');
            }
        }

        $authors = '';
        if (isset($grabyResult['authors'])) {
            if (is_array($grabyResult['authors'])) {
                $filtered = array_filter($grabyResult['authors'], function ($author): bool {
                    return is_string($author) && ! empty(trim($author));
                });
                $authors = implode(', ', $filtered);
            } elseif (is_string($grabyResult['authors']) && ! empty(trim($grabyResult['authors']))) {
                $authors = $grabyResult['authors'];
            }
        }

        $originUrl = $originalUrl ?? $url;
        if (empty($originUrl)) {
            $originUrl = '';
        }

        $text = is_string($grabyResult['text'] ?? null) ? $grabyResult['text'] : '';
        $fullPageText = is_string($grabyResult['full_page_text'] ?? null)
            ? $grabyResult['full_page_text']
            : '';
        $extractorVersion = is_string($grabyResult['extractor_version'] ?? null)
            ? $grabyResult['extractor_version']
            : 'dev';

        return new self(
            $url,
            $title,
            $content,
            $language,
            $publishedAt,
            $authors,
            $originUrl,
            $text,
            $fullPageText,
            $extractorVersion
        );
    }

    /**
     * Convert the response to an array.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'title' => $this->title,
            'content' => $this->content,
            'language' => $this->language,
            'published_at' => $this->publishedAt,
            'authors' => $this->authors,
            'origin_url' => $this->originUrl,
            'text' => $this->text,
            'full_page_text' => $this->fullPageText,
            'extractor_version' => $this->extractorVersion,
        ];
    }

    /**
     * Convert the response to JSON string.
     *
     * @return string JSON encoded response
     */
    public function toJson(): string
    {
        $json = json_encode($this->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json !== false ? $json : '{}';
    }
}
