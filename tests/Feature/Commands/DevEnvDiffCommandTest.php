<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->envFile = base_path('.env');
    $this->exampleFile = base_path('.env.example');
    $this->originalEnv = is_file($this->envFile) ? File::get($this->envFile) : null;
    $this->originalExample = is_file($this->exampleFile) ? File::get($this->exampleFile) : null;

    File::put($this->envFile, implode("\n", [
        'APP_NAME=Demo',
        'APP_KEY=base64:REALAPPKEYvalue000000000000000000000000000=',
        'DB_PASSWORD=S3cr3t-DB-pass',
        'STRIPE_SECRET=sk_live_ABCDEF123456',
        'MAIL_PASSWORD=',
    ])."\n");

    File::put($this->exampleFile, implode("\n", [
        'APP_NAME=Demo',
        'APP_KEY=',
        'DB_PASSWORD=example',
        'MAIL_PASSWORD=',
        'REDIS_PASSWORD=redis-example',
    ])."\n");
});

afterEach(function (): void {
    $this->originalEnv === null ? File::delete($this->envFile) : File::put($this->envFile, $this->originalEnv);
    $this->originalExample === null ? File::delete($this->exampleFile) : File::put($this->exampleFile, $this->originalExample);
});

function devEnvDiffJson(array $parameters = []): array
{
    Artisan::call('dev:env:diff', ['--format' => 'json'] + $parameters);

    return json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
}

it('masks the values in the JSON output by default', function (): void {
    $result = devEnvDiffJson();

    expect(json_encode($result))->not->toContain('REALAPPKEYvalue')
        ->not->toContain('S3cr3t-DB-pass')
        ->not->toContain('sk_live_ABCDEF123456')
        ->not->toContain('redis-example')
        ->and($result['values_masked'])->toBeTrue()
        ->and($result['missing_in_compare'])->toBe(['STRIPE_SECRET' => '********'])
        ->and($result['missing_in_env'])->toBe(['REDIS_PASSWORD' => '********'])
        ->and($result['different_values'])->toBe([
            'APP_KEY' => ['env' => '********', 'compare' => ''],
            'DB_PASSWORD' => ['env' => '********', 'compare' => '********'],
        ]);
});

it('masks the values written with --output', function (): void {
    $report = storage_path('env-diff-test.json');

    try {
        Artisan::call('dev:env:diff', ['--output' => $report]);

        expect(File::get($report))->not->toContain('S3cr3t-DB-pass')
            ->not->toContain('sk_live_ABCDEF123456')
            ->toContain('STRIPE_SECRET');
    } finally {
        File::delete($report);
    }
});

it('shows the values with --show-values', function (): void {
    $result = devEnvDiffJson(['--show-values' => true]);

    expect($result['values_masked'])->toBeFalse()
        ->and($result['missing_in_compare'])->toBe(['STRIPE_SECRET' => 'sk_live_ABCDEF123456'])
        ->and($result['different_values']['DB_PASSWORD'])->toBe(['env' => 'S3cr3t-DB-pass', 'compare' => 'example']);
});

it('lists every difference in the table output without the values', function (): void {
    Artisan::call('dev:env:diff');
    $output = Artisan::output();

    expect($output)->toContain('Missing in .env.example:')
        ->toContain('STRIPE_SECRET')
        ->toContain('Missing in .env:')
        ->toContain('REDIS_PASSWORD')
        ->toContain('Value differences:')
        ->toContain('DB_PASSWORD')
        ->toContain('--show-values')
        ->not->toContain('S3cr3t-DB-pass')
        ->not->toContain('sk_live_ABCDEF123456')
        ->not->toContain('in sync');
});

it('reports files in sync', function (): void {
    File::put($this->envFile, "APP_NAME=Demo\n");
    File::put($this->exampleFile, "APP_NAME=Demo\n");

    Artisan::call('dev:env:diff');

    expect(Artisan::output())->toContain('Environment files are in sync');
});
