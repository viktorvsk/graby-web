<?php

declare(strict_types=1);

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
        $this->assertArrayHasKey('text', $result);
        $this->assertArrayHasKey('full_page_text', $result);
        $this->assertArrayHasKey('extractor_version', $result);

        $this->assertIsString($result['url']);
        $this->assertIsString($result['title']);
        $this->assertIsString($result['content']);
        $this->assertIsString($result['language']);
        $this->assertIsString($result['published_at']);
        $this->assertIsString($result['authors']);
        $this->assertIsString($result['origin_url']);

        $this->assertNotEmpty($result['content'], 'Content should not be empty');
        $this->assertStringContainsString('first paragraph', $result['text']);
        $this->assertStringContainsString('second paragraph', $result['full_page_text']);
    }

    public function testSourceUrlProvidesExtractionContextWithoutFetching(): void
    {
        $html = '<html><body><article><p>Local supplied article content with enough words to extract safely.</p></article></body></html>';

        $result = $this->extractor->extract($html, 'https://tenant.example/jobs?team=eng')->toArray();

        $this->assertSame('https://tenant.example/jobs?team=eng', $result['url']);
        $this->assertSame('https://tenant.example/jobs?team=eng', $result['origin_url']);
    }

    public function testFullPageTextOmitsNonVisibleContent(): void
    {
        $html = '<html><body><script>secretScript()</script><style>.hidden{}</style><main>Visible role list</main></body></html>';

        $result = $this->extractor->extract($html)->toArray();

        $this->assertStringContainsString('Visible role list', $result['full_page_text']);
        $this->assertStringNotContainsString('secretScript', $result['full_page_text']);
    }

    public function testVisibleTextSeparatesAdjacentElements(): void
    {
        $html = '<html><body><article><h1>Open roles</h1><p>Platform Engineer</p><p>Product Designer</p></article></body></html>';

        $result = $this->extractor->extract($html)->toArray();

        $this->assertStringContainsString('Open roles Platform Engineer Product Designer', $result['full_page_text']);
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

    public function testExtractFromHtmlFragment(): void
    {
        $html = '<div><h1>Article Title</h1><p>This is article content with enough text for extraction.</p><p>More content here to make it substantial.</p></div>';

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML fragment');
    }

    public function testExtractFromHtmlMissingDoctype(): void
    {
        $html = <<<'HTML'
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Test Title</title>
</head>
<body>
    <article>
        <h1>Test Title</h1>
        <p>Article content with sufficient text for extraction to work properly.</p>
        <p>Additional paragraph for content extraction.</p>
    </article>
</body>
</html>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML without DOCTYPE');
    }

    public function testExtractFromHtmlMissingHtmlTag(): void
    {
        $html = <<<'HTML'
<head>
    <meta charset="UTF-8">
    <title>Test Title</title>
</head>
<body>
    <article>
        <h1>Test Title</h1>
        <p>Article content with enough text for extraction.</p>
    </article>
</body>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML without html tag');
    }

    public function testExtractFromHtmlMissingLanguageAttribute(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Test Title</title>
</head>
<body>
    <article>
        <h1>Test Title</h1>
        <p>Article content with sufficient text for extraction algorithms.</p>
        <p>More content to ensure proper extraction.</p>
    </article>
</body>
</html>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML without lang attribute');
    }

    public function testExtractFromHtmlMissingCharset(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Test Title</title>
</head>
<body>
    <article>
        <h1>Test Title</h1>
        <p>Article content with enough text for extraction to work.</p>
        <p>Additional paragraph for content.</p>
    </article>
</body>
</html>
HTML;

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML without charset meta tag');
    }

    public function testExtractFromHtmlMalformedUnclosedTags(): void
    {
        $html = '<div><h1>Article Title<p>Content with unclosed paragraph tag<div>More content</div>';

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from malformed HTML with unclosed tags');
    }

    public function testExtractFromPlainText(): void
    {
        $html = 'This is plain text that should be treated as HTML content. It has enough text for extraction to work properly.';

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from plain text');
    }

    public function testExtractFromHtmlFragmentWithParagraph(): void
    {
        $html = '<p>This is a paragraph fragment with enough text content for extraction algorithms to identify and extract it properly.</p><p>Another paragraph to provide more context.</p>';

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from paragraph fragment');
    }

    public function testExtractFromHtmlMissingHeadAndBody(): void
    {
        $html = '<!DOCTYPE html><html lang="en"><article><h1>Title</h1><p>Content with sufficient text for extraction.</p></article></html>';

        $response = $this->extractor->extract($html);

        $this->assertInstanceOf(ExtractionResponse::class, $response);
        $result = $response->toArray();
        $this->assertNotEmpty($result['content'], 'Content should be extracted from HTML missing head and body tags');
    }
}
