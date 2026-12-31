<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Support\Screenshot;
use PHPUnit\Framework\ExpectationFailedException;

function expectFailedClickToReport(AwaitableWebpage $page, string $error): void
{
    // The name a failure's screenshot is saved under.
    $screenshot = Screenshot::path(str_replace('__pest_evaluable_', '', test()->name()));

    if (is_file($screenshot)) {
        unlink($screenshot);
    }

    expect(fn (): mixed => $page->click('#missing'))->toThrow(function (ExpectationFailedException $e) use ($error): void {
        expect($e->getMessage())->toStartWith($error)
            ->toContain('A screenshot of the page has been saved');
    });

    expect($screenshot)->toBeFile();
}

it('reports the error and saves a screenshot when a step outside an iframe fails', function (): void {
    Route::get('/', fn (): string => '<h1>Main Page</h1>');

    expectFailedClickToReport(visit('/')->assertSee('Main Page'), 'Timeout 2000ms exceeded');
});

it('reports the error and saves a screenshot when a step inside an iframe fails', function (): void {
    Route::get('/', fn (): string => '<h1>Main Page</h1><iframe class="outer" src="/outer"></iframe>');
    Route::get('/outer', fn (): string => '<h2>Outer</h2><iframe class="inner" src="/inner"></iframe>');
    Route::get('/inner', fn (): string => '<h3>Inner</h3>');

    visit('/')->withinFrame('.outer', function (AwaitableWebpage $outer): void {
        expectFailedClickToReport($outer, 'Timeout 2000ms exceeded');

        $outer->withinFrame('.inner', function (AwaitableWebpage $inner): void {
            expectFailedClickToReport($inner, 'Timeout 2000ms exceeded');
        });
    });
});

it('reports the error and saves a screenshot when a step fails after its iframe is gone', function (): void {
    Route::get('/', fn (): string => '<h1>Main Page</h1><iframe class="challenge" src="/challenge"></iframe>');
    Route::get('/challenge', fn (): string => '<button onclick="parent.document.querySelector(\'iframe\').remove()">Finish</button>');

    visit('/')->withinFrame('.challenge', function (AwaitableWebpage $frame): void {
        $frame->click('Finish');

        expectFailedClickToReport($frame, 'Frame was detached');
    });
});

it('reports the logs and errors of the pages that hold the iframe, once each', function (): void {
    $scripts = fn (string $name): string => "<script>console.log('$name log'); setTimeout(() => { throw new Error('$name error'); });</script>";

    Route::get('/', fn (): string => $scripts('main').'<iframe class="outer" src="/outer"></iframe>');
    Route::get('/outer', fn (): string => $scripts('outer').'<iframe class="inner" src="/inner"></iframe>');
    Route::get('/inner', fn (): string => $scripts('inner').'<h3>Inner</h3>');

    $steps = fn (): mixed => visit('/')->withinFrame('.outer', function (AwaitableWebpage $outer): void {
        $outer->withinFrame('.inner', function (AwaitableWebpage $inner): void {
            $inner->assertSee('Inner')->click('#missing');
        });
    });

    expect($steps)->toThrow(function (ExpectationFailedException $e): void {
        foreach (['main log', 'outer log', 'inner log', 'main error', 'outer error', 'inner error', 'A screenshot of the page has been saved'] as $detail) {
            expect(mb_substr_count($e->getMessage(), $detail))->toBe(1, "Expected [$detail] once in: {$e->getMessage()}");
        }
    });
});

it('reports the logs of the page when its iframe is gone', function (): void {
    Route::get('/', fn (): string => '<script>console.log("main log")</script><iframe class="challenge" src="/challenge"></iframe>');
    Route::get('/challenge', fn (): string => '<button onclick="parent.document.querySelector(\'iframe\').remove()">Finish</button>');

    $steps = fn (): mixed => visit('/')->withinFrame('.challenge', function (AwaitableWebpage $frame): void {
        $frame->click('Finish')->click('#missing');
    });

    expect($steps)->toThrow(function (ExpectationFailedException $e): void {
        expect($e->getMessage())->toStartWith('Frame was detached')->toContain('- main log');
    });
});
