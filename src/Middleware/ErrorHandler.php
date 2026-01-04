<?php

declare(strict_types=1);

namespace GrabyHttp\Middleware;

use GrabyHttp\Exception\ExtractionException;
use GrabyHttp\Exception\InvalidHtmlException;
use GrabyHttp\Exception\InvalidUrlException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Response;

/**
 * Middleware for handling errors and exceptions in the application.
 */
class ErrorHandler implements MiddlewareInterface
{
    private LoggerInterface $logger;
    private bool $displayErrorDetails;

    /**
     * @param LoggerInterface $logger Logger instance
     * @param bool $displayErrorDetails Whether to display detailed error information
     */
    public function __construct(LoggerInterface $logger, bool $displayErrorDetails = false)
    {
        $this->logger = $logger;
        $this->displayErrorDetails = $displayErrorDetails;
    }

    /**
     * Process the request and handle any exceptions.
     *
     * @param ServerRequestInterface $request The request
     * @param RequestHandlerInterface $handler The request handler
     * @return ResponseInterface The response
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (InvalidHtmlException|InvalidUrlException $e) {
            return $this->handleError($request, $e, 400);
        } catch (ExtractionException $e) {
            $statusCode = $this->determineStatusCode($e);

            return $this->handleError($request, $e, $statusCode);
        } catch (\InvalidArgumentException $e) {
            return $this->handleError($request, $e, 400);
        } catch (\RuntimeException $e) {
            $statusCode = $this->determineStatusCode($e);

            return $this->handleError($request, $e, $statusCode);
        } catch (\Exception $e) {
            $this->logger->error('Unhandled exception', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_uri' => (string) $request->getUri(),
                'request_method' => $request->getMethod(),
            ]);

            return $this->handleError($request, $e, 500);
        }
    }

    /**
     * Handle an error and create an appropriate response.
     *
     * @param ServerRequestInterface $request The request
     * @param \Exception $e The exception
     * @param int $statusCode HTTP status code
     * @return ResponseInterface Error response
     */
    private function handleError(
        ServerRequestInterface $request,
        \Exception $e,
        int $statusCode
    ): ResponseInterface {
        $this->logger->warning('Request error', [
            'status_code' => $statusCode,
            'message' => $e->getMessage(),
            'request_uri' => (string) $request->getUri(),
            'request_method' => $request->getMethod(),
        ]);

        $response = new Response($statusCode);
        $response = $response->withHeader('Content-Type', 'application/json');

        $errorData = [
            'error' => $this->getErrorMessage($e, $statusCode),
        ];

        if ($this->displayErrorDetails) {
            $errorData['details'] = $e->getMessage();
            $errorData['trace'] = $e->getTraceAsString();
        }

        $json = json_encode($errorData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            $response->getBody()->write($json);
        }

        return $response;
    }

    /**
     * Determine HTTP status code from exception message.
     *
     * @param \RuntimeException $e The exception
     * @return int HTTP status code
     */
    private function determineStatusCode(\RuntimeException $e): int
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, 'timeout') || str_contains($message, 'timed out')) {
            return 408;
        }

        if (str_contains($message, 'not found') || str_contains($message, '404')) {
            return 404;
        }

        if (str_contains($message, 'unavailable') || str_contains($message, '503')) {
            return 503;
        }

        return 500;
    }

    /**
     * Get user-friendly error message for status code.
     *
     * @param \Exception $e The exception
     * @param int $statusCode HTTP status code
     * @return string Error message
     */
    private function getErrorMessage(\Exception $e, int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'Bad Request: ' . $e->getMessage(),
            404 => 'Not Found: The requested resource could not be found',
            408 => 'Request Timeout: The request took too long to complete',
            500 => 'Internal Server Error: An unexpected error occurred',
            503 => 'Service Unavailable: The service is temporarily unavailable',
            default => 'An error occurred while processing your request',
        };
    }
}
