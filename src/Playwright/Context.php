<?php

declare(strict_types=1);

namespace Pest\Browser\Playwright;

use Exception;
use PHPUnit\Framework\TestStatus\TestStatus;

/**
 * @internal
 */
final class Context
{
    use Concerns\InteractsWithPlaywright;

    /**
     * Indicates whether the browser context is closed.
     */
    private bool $closed = false;

    /**
     * The tracing instance of the browser context.
     */
    private ?Tracing $tracing = null;

    /**
     * @var array<int, Page>
     */
    private array $pages = [];

    /**
     * Creates a new context instance.
     */
    public function __construct(
        private readonly Browser $browser,
        private readonly string $guid,
        private readonly ?string $tracingGuid = null,
    ) {
        //
    }

    /**
     * Gets the tracing of the browser context.
     */
    public function tracing(): ?Tracing
    {
        if ($this->tracingGuid === null) {
            return null;
        }

        return $this->tracing ??= new Tracing($this->tracingGuid);
    }

    /**
     * Gets the browser instance.
     */
    public function browser(): Browser
    {
        return $this->browser;
    }

    /**
     * Creates a new page in the context.
     */
    public function newPage(): Page
    {
        $response = Client::instance()->execute($this->guid, 'newPage');

        $frameGuid = '';
        $pageGuid = '';
        $videoGuid = null;

        /** @var array{method: string|null, params: array{type: string|null, guid: string, initializer: array{url: string, video?: array{guid: string}}}, result: array{page: array{guid: string|null}}} $message */
        foreach ($response as $message) {
            if (isset($message['method']) && $message['method'] === '__create__' && (isset($message['params']['type']) && $message['params']['type'] === 'Frame')) {
                $frameGuid = $message['params']['guid'];
            }

            if (isset($message['params']['initializer']['video']['guid'])) {
                $videoGuid = $message['params']['initializer']['video']['guid'];
            }

            if (isset($message['result']['page']['guid'])) {
                $pageGuid = $message['result']['page']['guid'];
            }
        }

        return $this->pages[] = new Page($this, $pageGuid, $frameGuid, $videoGuid);
    }

    /**
     * Closes the browser context.
     */
    public function close(): void
    {
        if ($this->browser->isClosed() || $this->closed) {
            return;
        }

        /** @var TestStatus $status */
        $status = test()->status(); // @phpstan-ignore-line
        $failed = $status->isFailure() || $status->isError();

        if ($failed) {
            sleep(1); // Gives the video of the failure one more second.
        }

        try {
            // fix this...
            // Closing encodes the context's videos, which can outlast any action timeout; 0 waits as long as it takes.
            $response = $this->sendMessage('close', ['timeout' => 0]);
            $this->processVoidResponse($response);
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'has been closed')) {
                return;
            }

            throw $e;
        }

        $this->closed = true;

        if ($failed) {
            foreach ($this->pages as $page) {
                $page->saveVideoRecording();
            }
        }
    }

    /**
     * Checks if the browser context is closed.
     */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Toggles the browser context's offline mode.
     */
    public function setOffline(bool $offline): self
    {
        $response = $this->sendMessage('setOffline', ['offline' => $offline]);
        $this->processVoidResponse($response);

        return $this;
    }

    /**
     * Exposes a binding on pages created in this context.
     */
    public function exposeBinding(string $name): self
    {
        $response = $this->sendMessage('exposeBinding', ['name' => $name]);
        $this->processVoidResponse($response);

        return $this;
    }

    /**
     * Adds a script which will be evaluated.
     */
    public function addInitScript(string $script): self
    {
        $response = $this->sendMessage('addInitScript', ['source' => $script]);
        $this->processVoidResponse($response);

        return $this;
    }

    /**
     * Adds cookies to the browser context.
     *
     * @param  array<int, array<string, mixed>>  $cookies
     */
    public function addCookies(array $cookies): self
    {
        $response = $this->sendMessage('addCookies', ['cookies' => $cookies]);
        $this->processVoidResponse($response);

        return $this;
    }
}
