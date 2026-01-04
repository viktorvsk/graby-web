<?php

namespace GrabyHttp\Tests\Extractor;

use Graby\Graby;
use GrabyHttp\Extractor\HtmlExtractor;
use GrabyHttp\Response\ExtractionResponse;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class HtmlExtractorTest extends TestCase
{
    private Graby $graby;
    private Logger $logger;
    private HtmlExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->graby = new Graby([
            'extractor' => [
                'default_parser' => 'libxml',
                'allowed_parsers' => ['libxml', 'html5lib'],
            ],
            'http_client' => [
                'max_redirect' => 5,
            ],
        ]);

        $this->logger = new Logger('test');
        $this->logger->pushHandler(new NullHandler());

        $this->extractor = new HtmlExtractor($this->graby, $this->logger);
    }

    public function testExtractFromHtmlReturnsValidResponse(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Test Article Title</title>
    <meta name="author" content="John Doe, Jane Smith">
    <meta property="article:published_time" content="2024-01-15T10:00:00Z">
    <meta http-equiv="Content-Language" content="en">
</head>
<body>
    <article>
        <h1>Test Article Title</h1>
        <p>This is the first paragraph of the article content.</p>
        <p>This is the second paragraph with more detailed information about the topic.</p>
        <p>Here is another paragraph that adds depth to the article.</p>
    </article>
</body>
</html>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);

        $result = $response->toArray();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('url', $result);
        $this->assertArrayHasKey('title', $result);
        $this->assertArrayHasKey('content', $result);
        $this->assertArrayHasKey('language', $result);
        $this->assertArrayHasKey('published_at', $result);
        $this->assertArrayHasKey('authors', $result);
        $this->assertArrayHasKey('origin_url', $result);

        $this->assertIsString($result['url']);
        $this->assertIsString($result['title']);
        $this->assertIsString($result['content']);
        $this->assertIsString($result['language']);
        $this->assertIsString($result['published_at']);
        $this->assertIsString($result['authors']);
        $this->assertIsString($result['origin_url']);

        $this->assertNotEmpty($result['content'], 'Content should not be empty');
    }

    public function testExtractFromHtmlWithMinimalContent(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Simple Article Title</title>
</head>
<body>
    <main>
        <article>
            <header>
                <h1>Simple Article Title</h1>
            </header>
            <div class="content">
                <p>This is the main content of the article. It contains enough text for content extraction algorithms to identify it as the primary content.</p>
                <p>Here is another paragraph that provides additional context and makes the content more substantial for extraction purposes.</p>
                <p>A third paragraph ensures there is sufficient content for the extraction process to work effectively.</p>
            </div>
        </article>
    </main>
</body>
</html>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);

        $result = $response->toArray();

        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML with proper structure');
    }

    public function testExtractFromHtmlThrowsExceptionForEmptyHtml(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('HTML parameter is required');

        $this->extractor->extract('');
    }

    public function testExtractFromHtmlThrowsExceptionForWhitespaceOnly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('HTML parameter is required');

        $this->extractor->extract('   ');
    }
}

