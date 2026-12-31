<?php

declare(strict_types=1);

use Amp\Websocket\Client\WebsocketConnection;
use Amp\Websocket\WebsocketCloseInfo;
use Amp\Websocket\WebsocketMessage;
use Pest\Browser\Playwright\Client;
use Pest\Browser\Playwright\Context;
use Pest\Browser\Playwright\Page;

beforeEach(function (): void {
    $this->previousClient = new ReflectionProperty(Client::class, 'instance')->getValue();
});

afterEach(function (): void {
    new ReflectionProperty(Client::class, 'instance')->setValue(null, $this->previousClient);
});

it('reports that the Playwright server is gone when it closes while a failure is collected', function (): void {
    $sent = [];

    $connection = $this->createStub(WebsocketConnection::class);
    $connection->method('getCloseInfo')->willReturn(new WebsocketCloseInfo(1006, 'Crashed', microtime(true), true));
    $connection->method('sendText')->willReturnCallback(function (string $request) use (&$sent): void {
        $sent[] = json_decode($request, true, flags: JSON_THROW_ON_ERROR);
    });
    $connection->method('receive')->willReturnCallback(function () use (&$sent): ?WebsocketMessage {
        // The click fails normally; the server is gone by the time the screenshot is asked for.
        return count($sent) === 1
            ? WebsocketMessage::fromText(json_encode(['id' => $sent[0]['id'], 'error' => ['error' => ['message' => 'Timeout 2000ms exceeded.']]], JSON_THROW_ON_ERROR))
            : null;
    });

    $client = new Client;
    new ReflectionProperty(Client::class, 'websocketConnection')->setValue($client, $connection);
    new ReflectionProperty(Client::class, 'instance')->setValue(null, $client);

    $page = new Page(new ReflectionClass(Context::class)->newInstanceWithoutConstructor(), 'page-guid', 'frame-guid');

    expect(fn () => $page->locator('#missing')->click())
        ->toThrow('The Playwright server closed the connection unexpectedly (code 1006: Crashed).')
        ->and(array_column($sent, 'method'))->toBe(['click', 'screenshot']);
});
