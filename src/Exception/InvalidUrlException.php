<?php

declare(strict_types=1);

namespace GrabyHttp\Exception;

use InvalidArgumentException;

/**
 * Exception thrown when URL is invalid or cannot be processed.
 */
class InvalidUrlException extends InvalidArgumentException
{
}
