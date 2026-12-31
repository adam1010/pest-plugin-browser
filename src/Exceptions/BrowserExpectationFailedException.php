<?php

declare(strict_types=1);

namespace Pest\Browser\Exceptions;

use Pest\Browser\Playwright\Page;
use Pest\Browser\Playwright\Playwright;
use Pest\Browser\ServerManager;
use Pest\Browser\Support\Trace;
use PHPUnit\Framework\ExpectationFailedException;
use Throwable;
use WeakMap;

/**
 * @internal
 */
final class BrowserExpectationFailedException
{
    /**
     * The exceptions this class created, so a failure already reported is not reported again.
     *
     * @var WeakMap<ExpectationFailedException, true>|null
     */
    private static ?WeakMap $created = null;

    /**
     * Creates a new browser expectation failed exception instance.
     */
    public static function from(Page $page, ExpectationFailedException $e): ExpectationFailedException
    {
        self::$created ??= new WeakMap();

        if (isset(self::$created[$e])) {
            return $e;
        }

        $message = $e->getMessage();

        if (Playwright::shouldDebugAssertions() === false && str_contains($message, 'Screenshot does not match the last one.') === false) {
            $filename = self::attempt(fn (): ?string => $page->screenshot());

            if ($filename !== null) {
                $message .= " A screenshot of the page has been saved to [Tests/Browser/Screenshots/$filename].";
            }
        }

        $trace = $page->context()->tracing()?->path();

        if ($trace !== null) {
            $trace = Trace::relative($trace);

            $message .= " A trace of the test has been saved to [$trace], view it with: npx playwright show-trace $trace";
        }

        $consoleLogs = self::collect($page, fn (Page $page): array => $page->consoleLogs());

        if (count($consoleLogs) > 0) {
            $message .= "\n\nThe following console logs were found:\n".implode("\n", array_map(
                fn (array $error): string => '- '.$error['message'],
                $consoleLogs,
            ));
        }

        $javaScriptErrors = self::collect($page, fn (Page $page): array => $page->javaScriptErrors());

        if (count($javaScriptErrors) > 0) {
            $message .= "\n\nThe following JavaScript errors were found:\n".implode("\n", array_map(
                fn (array $error): string => '- '.$error['message'],
                $javaScriptErrors,
            ));
        }

        $httpThrowable = ServerManager::instance()->http()->lastThrowable();

        if ($httpThrowable instanceof Throwable) {
            $message .= "\n\nThe following exception was thrown by the HTTP server:\n"
                .$httpThrowable::class.': '.$httpThrowable->getMessage()
                ."\n\nStack trace:\n"
                .$httpThrowable->getTraceAsString();
        }

        $exception = new ExpectationFailedException(
            $message,
            $e->getComparisonFailure(),
            $e,
        );

        self::$created[$exception] = true;

        return $exception;
    }

    /**
     * Collects entries from the page and, when it is an iframe, from everything that holds it.
     *
     * @param  callable(Page): array<int, array{message: string}>  $collect
     * @return array<int, array{message: string}>
     */
    private static function collect(Page $page, callable $collect): array
    {
        $entries = [];

        for ($current = $page; $current instanceof Page; $current = $current->parent()) {
            $entries = [...$entries, ...self::attempt(fn (): array => $collect($current)) ?? []];
        }

        return $entries;
    }

    /**
     * Collects a detail for the report, or null when the browser can't give it: the page or iframe may be gone by now, and that must not replace the original error.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $collect
     * @return TReturn|null
     */
    private static function attempt(callable $collect): mixed
    {
        try {
            return $collect();
        } catch (ExpectationFailedException) {
            return null;
        }
    }
}
