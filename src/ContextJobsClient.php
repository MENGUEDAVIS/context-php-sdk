<?php

declare(strict_types=1);

namespace WIL\ContextJobs;

use ContextDev\Client;
use ContextDev\Core\Exceptions\APIException;
use ContextDev\Web\WebScrapeResponse;
use WIL\ContextJobs\Exception\ExtractionFailedException;
use WIL\ContextJobs\Exception\InvalidUrlException;

/**
 * High-level wrapper around the official Context.dev PHP SDK, tuned for
 * extracting structured job listings from any web page.
 *
 * Context.dev handles headless browsing, proxies, anti-bot countermeasures
 * and LLM-based extraction server-side — this client only needs a URL.
 *
 * ```php
 * $client = new ContextJobsClient();                 // reads CONTEXT_DEV_API_KEY
 * $jobs   = $client->extractJobs('https://example.com/jobs');
 * // $jobs === [['title' => ..., 'company' => ..., ...], ...]
 * ```
 */
final class ContextJobsClient
{
    /**
     * Default JSON Schema used by {@see self::extractJobs()}.
     *
     * Describes an object containing a `jobs` array where each entry has the
     * fields commonly found on job-listing pages. Every field except `title`
     * is nullable, since many pages do not state all of them explicitly.
     *
     * @var array<string, mixed>
     */
    public const DEFAULT_JOB_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'jobs' => [
                'type' => 'array',
                'description' => 'All job listings found on the page. Return an empty array if none.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => [
                            'type' => 'string',
                            'description' => 'Job title / position name (e.g. "Senior Backend Engineer").',
                        ],
                        'company' => [
                            'type' => ['string', 'null'],
                            'description' => 'Hiring company or organization name.',
                        ],
                        'location' => [
                            'type' => ['string', 'null'],
                            'description' => 'Work location, city, country, or "Remote" when applicable.',
                        ],
                        'description' => [
                            'type' => ['string', 'null'],
                            'description' => 'Short summary of the role (2-4 sentences), extracted from the listing text.',
                        ],
                        'date' => [
                            'type' => ['string', 'null'],
                            'description' => 'Publication or posting date, normalized to ISO 8601 (YYYY-MM-DD) when possible.',
                        ],
                        'link' => [
                            'type' => ['string', 'null'],
                            'description' => 'Absolute URL to the full job posting.',
                        ],
                    ],
                    'required' => ['title'],
                ],
            ],
        ],
        'required' => ['jobs'],
    ];

    /**
     * Extra guidance sent alongside the schema to improve extraction quality.
     */
    private const EXTRACTION_INSTRUCTIONS = <<<'TXT'
Extract every distinct job listing visible on the page, including paginated previews and featured posts.
- Do not invent data: leave a field null when the page does not state it.
- Resolve relative job URLs to absolute URLs.
- Normalize dates to ISO 8601 (YYYY-MM-DD) when the page gives a concrete date; otherwise keep the raw text (e.g. "posted 3 days ago").
- Skip navigation links, ads and non-job content.
TXT;

    /**
     * @param Client|null $sdk An already-configured official SDK client. When null,
     *                         one is created and automatically reads the
     *                         CONTEXT_DEV_API_KEY environment variable.
     */
    public function __construct(
        private readonly ?Client $sdk = null,
    ) {
        $this->sdk ??= new Client();
    }

    /**
     * Extracts structured job listings from the given URL.
     *
     * @param string               $url             Publicly reachable job-listing page (http/https).
     * @param array<string, mixed> $schema          Optional custom JSON Schema. It must describe a
     *                                              top-level object with a `jobs` array; use
     *                                              {@see self::DEFAULT_JOB_SCHEMA} as a starting point.
     * @param string|null          $instructions    Optional extra extraction guidance for the model.
     * @param bool                 $includeMarkdown Whether to also request the page as Markdown
     *                                              (available via {@see self::scrape()} responses).
     *
     * @return list<array{
     *     title: string,
     *     company?: string|null,
     *     location?: string|null,
     *     description?: string|null,
     *     date?: string|null,
     *     link?: string|null,
     * }>
     *
     * @throws InvalidUrlException       When the URL is not a valid http(s) URL.
     * @throws ExtractionFailedException When the API call fails or the JSON output could not be produced.
     */
    public function extractJobs(
        string $url,
        array $schema = self::DEFAULT_JOB_SCHEMA,
        ?string $instructions = null,
        bool $includeMarkdown = false,
    ): array {
        $response = $this->scrape(
            url: $url,
            schema: $schema,
            instructions: $instructions,
            includeMarkdown: $includeMarkdown,
        );

        return self::parseJobsFrom($response, $url);
    }

    /**
     * Low-level scrape: returns the raw WebScrapeResponse so you can access
     * markdown, metadata, screenshot, etc. in addition to the JSON output.
     *
     * Uses PHP 8.1+ named arguments against the official SDK signature.
     *
     * @param array<string, mixed> $schema
     *
     * @throws InvalidUrlException       When the URL is not a valid http(s) URL.
     * @throws ExtractionFailedException When the underlying API call fails.
     */
    public function scrape(
        string $url,
        array $schema = self::DEFAULT_JOB_SCHEMA,
        ?string $instructions = null,
        bool $includeMarkdown = false,
    ): WebScrapeResponse {
        self::assertValidUrl($url);

        try {
            return $this->sdk->web->scrape(
                url: $url,
                formats: $includeMarkdown
                    ? ['json' => true, 'markdown' => true]
                    : ['json' => true],
                jsonParams: [
                    'schema' => $schema,
                    'instructions' => $instructions ?? self::EXTRACTION_INSTRUCTIONS,
                ],
            );
        } catch (APIException $e) {
            // Every SDK error (auth, rate limit, timeout, status errors…) extends APIException.
            throw new ExtractionFailedException(
                \sprintf('Context.dev scrape failed for "%s": %s', $url, $e->getMessage()),
                (int) $e->getCode(),
                $e,
            );
        }
    }

    /**
     * Validates and normalizes the `json.data` payload of a scrape response into a flat job list.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ExtractionFailedException When the JSON output was not produced or malformed.
     */
    public static function parseJobsFrom(WebScrapeResponse $response, string $url): array
    {
        if (!$response->json->requested || false === $response->json->success) {
            throw new ExtractionFailedException(\sprintf(
                'Context.dev could not produce JSON for "%s" (error: %s, message: %s).',
                $url,
                $response->json->errorCode ?? 'unknown',
                $response->json->message ?? 'no message',
            ));
        }

        $data = $response->json->data ?? [];

        // Tolerate schemas that return the list at the root instead of under "jobs".
        $jobs = $data['jobs'] ?? (\array_is_list($data) ? $data : []);

        /** @var list<array<string, mixed>> $jobs */
        $jobs = \array_values(\array_filter(
            $jobs,
            static fn (mixed $job): bool => \is_array($job) && isset($job['title']),
        ));

        return $jobs;
    }

    /**
     * @throws InvalidUrlException
     */
    private static function assertValidUrl(string $url): void
    {
        $scheme = parse_url(trim($url), PHP_URL_SCHEME);

        if (!\in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidUrlException(\sprintf('"%s" is not a valid http(s) URL.', $url));
        }
    }
}
