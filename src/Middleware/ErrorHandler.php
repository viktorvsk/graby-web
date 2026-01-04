<?php

namespace GrabyHttp\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Response;

class ErrorHandler implements MiddlewareInterface
{
    private LoggerInterface $logger;
    private bool $displayErrorDetails;

    public function __construct(LoggerInterface $logger, bool $displayErrorDetails = false)
    {
        $this->logger = $logger;
        $this->displayErrorDetails = $displayErrorDetails;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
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

        $response->getBody()->write(json_encode($errorData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response;
    }

    private function determineStatusCode(\RuntimeException $e): int
    {
        $message = strtolower($e->getMessage());

        if (strpos($message, 'timeout') !== false || strpos($message, 'timed out') !== false) {
            return 408;
        }

        if (strpos($message, 'not found') !== false || strpos($message, '404') !== false) {
            return 404;
        }

        if (strpos($message, 'unavailable') !== false || strpos($message, '503') !== false) {
            return 503;
        }

        return 500;
    }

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

