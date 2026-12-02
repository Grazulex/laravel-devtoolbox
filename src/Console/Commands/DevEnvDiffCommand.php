<?php

declare(strict_types=1);

namespace Grazulex\LaravelDevtoolbox\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class DevEnvDiffCommand extends Command
{
    protected $signature = 'dev:env:diff 
                            {--against=.env.example : Compare against this file}
                            {--format=table : Output format (table, json)}
                            {--output= : Save output to file}
                            {--show-values : Show the values in clear (they are masked by default)}';

    protected $description = 'Compare environment configuration files';

    public function handle(): int
    {
        $against = $this->option('against');
        $format = $this->option('format');
        $output = $this->option('output');

        // Only show progress message if not outputting JSON directly
        if ($format !== 'json') {
            $this->info("Comparing .env with {$against}...");
        }

        $envFile = base_path('.env');
        $compareFile = base_path($against);

        if (! file_exists($envFile)) {
            $this->error('.env file not found');

            return self::FAILURE;
        }

        if (! file_exists($compareFile)) {
            $this->error("Comparison file {$against} not found");

            return self::FAILURE;
        }

        $envVars = $this->parseEnvFile($envFile);
        $compareVars = $this->parseEnvFile($compareFile);

        // Values are secrets (APP_KEY, passwords, API keys): mask them unless asked otherwise.
        $showValues = (bool) $this->option('show-values');
        $display = fn (string $value): string => $showValues ? $value : $this->mask($value);

        $result = [
            'missing_in_env' => array_map($display, array_diff_key($compareVars, $envVars)),
            'missing_in_compare' => array_map($display, array_diff_key($envVars, $compareVars)),
            'different_values' => [],
            'values_masked' => ! $showValues,
            'scanned_at' => now()->toISOString(),
        ];

        // Check for different values
        foreach ($envVars as $key => $value) {
            if (isset($compareVars[$key]) && $compareVars[$key] !== $value) {
                $result['different_values'][$key] = [
                    'env' => $display($value),
                    'compare' => $display($compareVars[$key]),
                ];
            }
        }

        if ($output) {
            file_put_contents($output, json_encode($result, JSON_PRETTY_PRINT));
            if ($format !== 'json') {
                $this->info("Results saved to: {$output}");
            }
        } elseif ($format === 'json') {
            $this->line(json_encode($result, JSON_PRETTY_PRINT));
        } else {
            $this->displayResults($result, (string) $against);
        }

        return self::SUCCESS;
    }

    private function parseEnvFile(string $filePath): array
    {
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $vars = [];

        foreach ($lines as $line) {
            if (str_starts_with(mb_trim($line), '#')) {
                continue;
            }

            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $vars[mb_trim($key)] = mb_trim($value);
            }
        }

        return $vars;
    }

    /**
     * Empty values stay visible (a variable left blank is useful to spot),
     * any other value is replaced by a fixed mask.
     */
    private function mask(string $value): string
    {
        return $value === '' ? '' : '********';
    }

    private function displayResults(array $result, string $against): void
    {
        if (empty($result['missing_in_compare']) && empty($result['missing_in_env']) && empty($result['different_values'])) {
            $this->info('✅ Environment files are in sync!');

            return;
        }

        if (! empty($result['missing_in_compare'])) {
            $this->warn("Missing in {$against}:");
            foreach (array_keys($result['missing_in_compare']) as $key) {
                $this->line('  - '.OutputFormatter::escape((string) $key));
            }
            $this->newLine();
        }

        if (! empty($result['missing_in_env'])) {
            $this->warn('Missing in .env:');
            foreach (array_keys($result['missing_in_env']) as $key) {
                $this->line('  - '.OutputFormatter::escape((string) $key));
            }
            $this->newLine();
        }

        if (! empty($result['different_values'])) {
            $this->warn('Value differences:');
            foreach ($result['different_values'] as $key => $diff) {
                $this->line('  '.OutputFormatter::escape((string) $key).':');
                $this->line('    .env: '.OutputFormatter::escape($diff['env']));
                $this->line("    {$against}: ".OutputFormatter::escape($diff['compare']));
            }
        }

        if ($result['values_masked']) {
            $this->newLine();
            $this->line('Values are masked; use --show-values to display them.');
        }
    }
}
