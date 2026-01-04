<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Graby\Graby;
use GrabyHttp\Extractor\HtmlExtractor;
use GrabyHttp\Extractor\UrlExtractor;
use GrabyHttp\Middleware\ErrorHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

$logger = new Logger('graby-http');
$logger->pushHandler(new StreamHandler('php://stderr', Logger::INFO));

$app = AppFactory::create();

$displayErrorDetails = filter_var(
    $_ENV['DISPLAY_ERROR_DETAILS'] ?? false,
    FILTER_VALIDATE_BOOLEAN
);

$errorMiddleware = $app->addErrorMiddleware(! $displayErrorDetails, true, true);
$errorHandler = $errorMiddleware->getDefaultErrorHandler();
$errorHandler->forceContentType('application/json');

$app->add(new ErrorHandler($logger, $displayErrorDetails));

$graby = new Graby([
    'extractor' => [
        'default_parser' => 'libxml',
        'allowed_parsers' => ['libxml', 'html5lib'],
    ],
    'http_client' => [
        'max_redirect' => 5,
    ],
]);

$urlExtractor = new UrlExtractor($graby, $logger);
$htmlExtractor = new HtmlExtractor($graby, $logger);

$app->get('/health', function (Request $request, Response $response) {
    $response->getBody()->write(json_encode(['status' => 'ok']));

    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/extract_from_url', function (Request $request, Response $response) use ($urlExtractor) {
    $queryParams = $request->getQueryParams();
    $url = $queryParams['url'] ?? '';

    if (empty($url)) {
        $response->getBody()->write(json_encode([
            'error' => 'Bad Request: URL parameter is required',
        ]));

        return $response
            ->withStatus(400)
            ->withHeader('Content-Type', 'application/json');
    }

    $extractionResponse = $urlExtractor->extract($url);
    $response->getBody()->write($extractionResponse->toJson());

    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/extract_from_html', function (Request $request, Response $response) use ($htmlExtractor) {
    $html = extractHtmlFromRequest($request);

    if (empty($html)) {
        $response->getBody()->write(json_encode([
            'error' => 'Bad Request: HTML parameter is required',
        ]));

        return $response
            ->withStatus(400)
            ->withHeader('Content-Type', 'application/json');
    }

    $extractionResponse = $htmlExtractor->extract($html);
    $response->getBody()->write($extractionResponse->toJson());

    return $response->withHeader('Content-Type', 'application/json');
});

/**
 * Extract HTML content from request body.
 *
 * @param Request $request The request object
 * @return string The HTML content or empty string
 */
function extractHtmlFromRequest(Request $request): string
{
    $contentType = $request->getHeaderLine('Content-Type');

    if (str_contains($contentType, 'application/json')) {
        $body = $request->getBody()->getContents();
        $parsedBody = json_decode($body, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($parsedBody)) {
            return (string) ($parsedBody['html'] ?? '');
        }

        return $body;
    }

    if (str_contains($contentType, 'application/x-www-form-urlencoded')) {
        $parsedBody = $request->getParsedBody();

        return is_array($parsedBody) ? (string) ($parsedBody['html'] ?? '') : '';
    }

    $body = $request->getBody()->getContents();
    $parsedBody = json_decode($body, true);

    if (json_last_error() === JSON_ERROR_NONE && is_array($parsedBody) && isset($parsedBody['html'])) {
        return (string) $parsedBody['html'];
    }

    return $body;
}

$app->run();
