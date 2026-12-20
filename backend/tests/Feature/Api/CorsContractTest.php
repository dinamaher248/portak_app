<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Tests\TestCase;

/** Step 10: a browser client (Flutter web, the portals) must be able to send every header the API documents. */
final class CorsContractTest extends TestCase
{
    public function test_preflight_allows_the_documented_request_headers_for_a_listed_origin(): void
    {
        config(['cors.allowed_origins' => ['https://portal.example.test']]);

        $response = $this->call('OPTIONS', '/api/v1/customer/wallet/deduction-requests/x/approve', [], [], [], [
            'HTTP_ORIGIN' => 'https://portal.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,accept-language,idempotency-key,x-request-id',
        ]);

        $response->assertSuccessful();
        $allowed = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));
        foreach (['authorization', 'content-type', 'accept-language', 'idempotency-key', 'x-request-id'] as $header) {
            $this->assertStringContainsString($header, $allowed);
        }
    }

    public function test_an_unlisted_origin_gets_no_cors_grant(): void
    {
        config(['cors.allowed_origins' => ['https://portal.example.test']]);

        $response = $this->call('OPTIONS', '/api/v1/customer/wallet', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        // With one configured origin the library answers with THAT origin (the browser then refuses the mismatch); it must never echo ours or '*'.
        $this->assertNotContains($response->headers->get('Access-Control-Allow-Origin'), ['https://evil.example.test', '*']);
    }
}
