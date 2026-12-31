<?php

declare(strict_types=1);

namespace Pest\Browser\Exceptions;

use RuntimeException;

/**
 * @internal
 */
final class NotSupportedInsideFrameException extends RuntimeException
{
    /**
     * Creates a new exception instance.
     */
    public function __construct(string $method)
    {
        parent::__construct("The [$method()] method is not supported inside [withinFrame()]; call it on the page instead.");
    }
}
