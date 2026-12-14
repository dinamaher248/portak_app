<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Support\Api\ApiResponse;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiConventionsTest extends TestCase
{
    public function test_unknown_route_returns_json_not_found_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'not_found');
    }

    public function test_wrong_http_method_returns_json_405_envelope(): void
    {
        $this->postJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'method_not_allowed');
    }

    public function test_response_carries_generated_request_id(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk();

        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_valid_incoming_request_id_is_echoed_and_invalid_one_is_replaced(): void
    {
        $this->withHeader('X-Request-Id', 'client-req-12345')
            ->getJson('/api/v1/health')
            ->assertHeader('X-Request-Id', 'client-req-12345');

        $response = $this->withHeader('X-Request-Id', 'bad id with spaces!')
            ->getJson('/api/v1/health');

        $this->assertNotSame('bad id with spaces!', $response->headers->get('X-Request-Id'));
    }

    public function test_default_locale_is_english(): void
    {
        $this->getJson('/api/v1/health')
            ->assertHeader('Content-Language', 'en')
            ->assertJsonPath('message', __('api.health.live', [], 'en'));
    }

    public function test_arabic_is_selected_through_accept_language(): void
    {
        $this->withHeader('Accept-Language', 'ar')
            ->getJson('/api/v1/health')
            ->assertHeader('Content-Language', 'ar')
            ->assertJsonPath('message', __('api.health.live', [], 'ar'));
    }

    public function test_validation_errors_use_the_standard_envelope(): void
    {
        Route::middleware('api')->prefix('api/v1')
            ->post('_probe/validate', fn (ValidationProbeRequest $request) => ApiResponse::success($request->validated()));

        $this->postJson('/api/v1/_probe/validate', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['email']]);
    }

    public function test_form_requests_are_deny_by_default(): void
    {
        Route::middleware('api')->prefix('api/v1')
            ->post('_probe/deny', fn (DenyByDefaultProbeRequest $request) => ApiResponse::success());

        $this->postJson('/api/v1/_probe/deny')
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_cors_does_not_allow_arbitrary_origins(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }
}

final class ValidationProbeRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['email' => ['required', 'email']];
    }
}

final class DenyByDefaultProbeRequest extends ApiFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
