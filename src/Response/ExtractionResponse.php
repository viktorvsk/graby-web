<?php

namespace GrabyHttp\Response;

class ExtractionResponse
{
    private string $url;
    private string $title;
    private string $content;
    private string $language;
    private string $publishedAt;
    private string $authors;
    private string $originUrl;

    public function __construct(
        string $url = '',
        string $title = '',
        string $content = '',
        string $language = '',
        string $publishedAt = '',
        string $authors = '',
        string $originUrl = ''
    ) {
        $this->url = $url;
        $this->title = $title;
        $this->content = $content;
        $this->language = $language;
        $this->publishedAt = $publishedAt;
        $this->authors = $authors;
        $this->originUrl = $originUrl;
    }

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
            } elseif (is_string($date) && !empty($date)) {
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
                $filtered = array_filter($grabyResult['authors'], function($author) {
                    return is_string($author) && !empty(trim($author));
                });
                $authors = implode(', ', $filtered);
            } elseif (is_string($grabyResult['authors']) && !empty(trim($grabyResult['authors']))) {
                $authors = $grabyResult['authors'];
            }
        }
        
        $originUrl = $originalUrl ?? $url;
        if (empty($originUrl)) {
            $originUrl = '';
        }
        
        return new self(
            $url,
            $title,
            $content,
            $language,
            $publishedAt,
            $authors,
            $originUrl
        );
    }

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
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

