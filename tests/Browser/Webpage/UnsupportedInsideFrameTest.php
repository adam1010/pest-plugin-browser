<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Exceptions\NotSupportedInsideFrameException;

it('refuses methods that only work on the whole page inside an iframe', function (string $method): void {
    Route::get('/', fn (): string => '<h1>Main Page</h1><iframe class="outer" src="/outer"></iframe>');
    Route::get('/outer', fn (): string => '<h2>Outer</h2><iframe class="inner" src="/inner"></iframe>');
    Route::get('/inner', fn (): string => '<h3>Inner</h3>');

    $refuse = function (AwaitableWebpage $frame) use ($method): void {
        expect(fn (): mixed => $frame->{$method}())->toThrow(
            NotSupportedInsideFrameException::class,
            "The [$method()] method is not supported inside [withinFrame()]; call it on the page instead.",
        );
    };

    visit('/')->withinFrame('.outer', function (AwaitableWebpage $outer) use ($refuse): void {
        $refuse($outer);

        $outer->withinFrame('.inner', function (AwaitableWebpage $inner) use ($refuse): void {
            $refuse($inner);

            $inner->assertSee('Inner');
        });

        $outer->assertSee('Outer');
    })->assertSee('Main Page');
})->with(['refresh', 'back', 'forward', 'assertScreenshotMatches']);
