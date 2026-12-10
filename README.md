# context-php-jobs

> A high-level PHP wrapper around the official [Context.dev](https://context.dev) PHP SDK ([`context-dev/context-dev-php`](https://github.com/context-hub/context-dev-php)) for extracting **structured job listings** from any website — no headless browser, no proxies, no anti-bot wrangling.

Scraping job boards is painful: JavaScript rendering, Cloudflare, rate limits, rotating proxies… Context.dev handles all of that **server-side**. You pass a URL and a JSON Schema, and get clean, typed data back. This package wraps that SDK with an opinionated, jobs-focused API:

```php
$jobs = (new ContextJobsClient())->extractJobs('https://weworkremotely.com/categories/remote-back-end-programming-jobs');
```

## Requirements

- PHP **8.1+**
- A Context.dev API key ([context.dev](https://context.dev))

## Installation

```bash
composer require web-intelligence-lab/context-php-jobs
```

> The package depends on `context-dev/context-dev-php` (`dev-main`) and `guzzlehttp/guzzle` (`^7.0`), which are installed automatically.

## Configuration

The client reads your API key from the `CONTEXT_DEV_API_KEY` environment variable (same convention as the official SDK):

```bash
export CONTEXT_DEV_API_KEY="sk-..."
```

Alternatively, inject a pre-configured SDK client:

```php
use ContextDev\Client;
use WIL\ContextJobs\ContextJobsClient;

$client = new ContextJobsClient(sdk: new Client(apiKey: 'sk-...'));
```

## Quick start

```php
<?php

use WIL\ContextJobs\ContextJobsClient;
use WIL\ContextJobs\Export\DataExporter;

$client   = new ContextJobsClient(); // reads CONTEXT_DEV_API_KEY
$jobs     = $client->extractJobs(url: 'https://example.com/careers');
$exporter = new DataExporter();

// $jobs is a list of associative arrays:
// [
//   ['title' => 'Senior Backend Engineer', 'company' => 'Acme', 'location' => 'Remote (EU)',
//    'description' => '...', 'date' => '2026-12-01', 'link' => 'https://example.com/jobs/42'],
//   ...
// ]

$exporter->toFile($jobs, 'jobs.csv');   // CSV with header + UTF-8 BOM (Excel-friendly)
$exporter->toFile($jobs, 'jobs.json');  // pretty-printed JSON
```

### Custom schema

`extractJobs()` accepts any JSON Schema describing a top-level object with a `jobs` array (see `ContextJobsClient::DEFAULT_JOB_SCHEMA` as a starting point):

```php
$jobs = $client->extractJobs(
    url: 'https://example.com/careers',
    schema: [
        'type' => 'object',
        'properties' => [
            'jobs' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'title'       => ['type' => 'string'],
                        'salary_min'  => ['type' => ['number', 'null']],
                        'seniority'   => ['type' => ['string', 'null']],
                    ],
                    'required' => ['title'],
                ],
            ],
        ],
        'required' => ['jobs'],
    ],
    instructions: 'Only keep engineering roles based in Europe.',
);
```

### Raw response access

Need the page Markdown or metadata too? Use the lower-level `scrape()`:

```php
$response = $client->scrape(url: 'https://example.com/careers', includeMarkdown: true);

echo $response->markdown->data;
$jobs = ContextJobsClient::parseJobsFrom($response, url: 'https://example.com/careers');
```

## Running the example

```bash
export CONTEXT_DEV_API_KEY="sk-..."
php examples/scrape_jobs.php "https://weworkremotely.com/categories/remote-back-end-programming-jobs"
# → writes ./jobs.csv (pass a second argument ending in .json to export JSON instead)
```

## Error handling

All package errors extend `WIL\ContextJobs\Exception\ContextJobsException`:

| Exception                  | When                                                        |
| -------------------------- | ----------------------------------------------------------- |
| `InvalidUrlException`      | The URL is not a valid `http(s)` URL.                       |
| `ExtractionFailedException`| The API call failed (`ContextDev\Core\Exceptions\APIException` — auth, rate limit, timeout, status errors…) or the JSON output could not be produced. The original SDK exception is preserved via `getPrevious()`. |

```php
use ContextDev\Core\Exceptions\APIException;
use WIL\ContextJobs\Exception\ExtractionFailedException;

try {
    $jobs = $client->extractJobs($url);
} catch (ExtractionFailedException $e) {
    $cause = $e->getPrevious(); // instanceof APIException when the API itself failed
    error_log($e->getMessage());
}
```

## Supported Sites

Because extraction is done by an LLM over a real rendered browser session, this package works on **any public web page**, including heavily scripted job boards:

| Site                     | Status | Notes                                             |
| ------------------------ | ------ | ------------------------------------------------- |
| Indeed                   | ✅ Good | Public search/listing pages work well.            |
| Welcome to the Jungle    | ✅ Good | Company career pages and category listings.       |
| Workable / Greenhouse / Lever company career pages | ✅ Good | Usually static enough for perfect extraction. |
| LinkedIn                 | ⚠️ Not recommended | Aggressive anti-bot systems **and** explicit ToS prohibitions — scraping LinkedIn likely violates their user agreement. Use official partner APIs instead. |
| Pages behind a login     | ❌     | Only publicly reachable pages can be scraped.     |

Always review the target site's Terms of Service and applicable laws (e.g. GDPR for personal data) before scraping, and keep request rates reasonable.

## License

MIT © Web Intelligence Lab
