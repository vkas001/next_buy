<?php

namespace Tests\Feature;

use App\Support\Modules\ModuleApi;
use App\Support\Modules\ModuleApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModuleApiGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_dispatches_to_module_endpoint_and_returns_payload(): void
    {
        Route::get('api/company/setup/ping', fn () => response()->json(['pong' => true, 'module' => 'setup']));

        $result = ModuleApi::get('setup', 'ping', [], ['X-Tenant-ID' => 't1']);

        $this->assertSame(['pong' => true, 'module' => 'setup'], $result);
    }

    public function test_context_headers_are_carried_onto_sub_request(): void
    {
        Route::get('api/company/setup/echo-headers', function (Request $request) {
            return response()->json([
                'company' => $request->header('X-Company-ID'),
                'branch' => $request->header('X-Branch-ID'),
                'fiscal_year' => $request->header('X-Fiscal-Year-ID'),
            ]);
        });

        $result = ModuleApi::get('setup', 'echo-headers', [], [
            'X-Company-ID' => '42',
            'X-Branch-ID' => '7',
            'X-Fiscal-Year-ID' => '3',
        ]);

        $this->assertSame([
            'company' => '42',
            'branch' => '7',
            'fiscal_year' => '3',
        ], $result);
    }

    public function test_non_2xx_response_throws_module_api_exception(): void
    {
        Route::post('api/company/setup/reject', fn () => response()->json(['message' => 'Validation failed'], 422));

        try {
            ModuleApi::post('setup', 'reject', ['x' => 1], ['X-Tenant-ID' => 't1']);
            $this->fail('Expected ModuleApiException');
        } catch (ModuleApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('Validation failed', $e->payload['message']);
        }
    }

    public function test_missing_route_throws_module_api_exception(): void
    {
        $this->expectException(ModuleApiException::class);
        $this->expectExceptionMessage('Module API');

        ModuleApi::get('setup', 'does-not-exist');
    }

    public function test_post_sends_json_body(): void
    {
        Route::post('api/company/setup/echo-post', function (Request $request) {
            return response()->json([
                'received' => $request->input('name'),
                'age' => $request->input('age'),
            ]);
        });

        $result = ModuleApi::post('setup', 'echo-post', ['name' => 'Alice', 'age' => 30], ['X-Tenant-ID' => 't1']);

        $this->assertSame(['received' => 'Alice', 'age' => 30], $result);
    }
}
