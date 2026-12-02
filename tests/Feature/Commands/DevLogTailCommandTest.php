<?php

declare(strict_types=1);

it('dev log tail command is registered', function () {
    // Simple test to verify the command is registered
    $this->artisan('dev:log:tail', ['--help'])
        ->assertExitCode(0);
});

it('dev log tail command validates file existence', function () {
    // Test with non-existent file
    $this->artisan('dev:log:tail', [
        '--file' => 'nonexistent.log',
        '--lines' => 5,
    ])
        ->assertExitCode(1);
});

it('shows control characters and console markup from log lines as plain text', function () {
    $log = storage_path('logs/devtoolbox-escape-test.log');
    Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($log));
    Illuminate\Support\Facades\File::put($log, implode("\n", [
        "[2026-12-02 10:00:00] production.WARNING: Failed login for <href=https://evil.example/reset>Reset</> \e]0;pwned\x07\e[2K\e[1Ahidden\ttab \u{9B}31m",
        "#0 continuation <fg=red>line</> \e[31m",
    ])."\n");

    try {
        $output = new Symfony\Component\Console\Output\BufferedOutput(decorated: true);
        Illuminate\Support\Facades\Artisan::call('dev:log:tail', ['--file' => 'devtoolbox-escape-test.log', '--lines' => 5], $output);
        $content = $output->fetch();

        expect($content)
            ->not->toContain("\e]8;;")
            ->not->toContain("\e]0;")
            ->not->toContain("\e[2K")
            ->not->toContain("\x07")
            ->not->toContain("\u{9B}")
            ->toContain('<href=https://evil.example/reset>Reset</>')
            ->toContain('\x1b]0;pwned\x07\x1b[2K\x1b[1Ahidden')
            ->toContain("hidden\ttab")
            ->toContain('\xc2\x9b31m')
            ->toContain('#0 continuation <fg=red>line</> \x1b[31m')
            // The colours added by the command are still rendered.
            ->toContain("[WARNING]\e[39m Failed login for");
    } finally {
        Illuminate\Support\Facades\File::delete($log);
    }
});

it('keeps regular log lines unchanged', function () {
    $log = storage_path('logs/devtoolbox-plain-test.log');
    Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($log));
    Illuminate\Support\Facades\File::put($log, "[2026-12-02 10:00:00] local.ERROR: Order #42 failed: café, ünïcödé & 100% {\"id\":1}\n");

    try {
        Illuminate\Support\Facades\Artisan::call('dev:log:tail', ['--file' => 'devtoolbox-plain-test.log', '--lines' => 5]);

        expect(Illuminate\Support\Facades\Artisan::output())
            ->toContain('[ERROR] Order #42 failed: café, ünïcödé & 100% {"id":1}');
    } finally {
        Illuminate\Support\Facades\File::delete($log);
    }
});
