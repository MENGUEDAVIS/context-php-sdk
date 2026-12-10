<?php

declare(strict_types=1);

/**
 * Demo script for the context-php-jobs package.
 *
 * Usage:
 *   CONTEXT_DEV_API_KEY=sk-... php examples/scrape_jobs.php [URL] [OUTPUT_PATH]
 *
 * - URL defaults to a fictional jobs board page when omitted.
 * - OUTPUT_PATH defaults to ./jobs.csv (use a .json path to export JSON instead).
 */

use WIL\ContextJobs\ContextJobsClient;
use WIL\ContextJobs\Exception\ContextJobsException;
use WIL\ContextJobs\Export\DataExporter;

// Composer autoloader (works from examples/ inside the package, or from a consuming project).
foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        break;
    }
}

$url = $argv[1] ?? 'https://boards.example.com/p/wil-demo-careers';
$outputPath = $argv[2] ?? __DIR__ . '/../jobs.csv';

if ('' === trim((string) getenv('CONTEXT_DEV_API_KEY'))) {
    fwrite(STDERR, "error: the CONTEXT_DEV_API_KEY environment variable is not set.\n");
    fwrite(STDERR, "       Get a key at https://context.dev and run: export CONTEXT_DEV_API_KEY=sk-...\n");
    exit(1);
}

echo "Scraping job listings from: {$url}\n";

try {
    // 1. Extract structured jobs (Context.dev handles browsing, proxies & anti-bot server-side).
    $client = new ContextJobsClient();
    $jobs = $client->extractJobs(url: $url);

    printf("Extracted %d job(s).\n", count($jobs));

    // Preview the first three results.
    foreach (array_slice($jobs, 0, 3) as $job) {
        printf(
            " - %s @ %s (%s)\n",
            $job['title'] ?? '(untitled)',
            $job['company'] ?? 'unknown',
            $job['location'] ?? 'unknown location',
        );
    }

    // 2. Export everything to CSV (swap the extension for .json to get JSON output).
    $exporter = new DataExporter();
    $exporter->toFile(jobs: $jobs, path: $outputPath);

    printf("Done. Results written to: %s\n", $outputPath);
} catch (ContextJobsException $e) {
    fwrite(STDERR, sprintf("extraction failed: %s\n", $e->getMessage()));

    if (null !== $e->getPrevious()) {
        fwrite(STDERR, sprintf("caused by: %s\n", $e->getPrevious()->getMessage()));
    }

    exit(1);
}
