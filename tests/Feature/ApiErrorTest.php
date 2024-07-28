<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class ApiErrorTest extends TestCase
{
    public function test_unknown_api_routes_return_json_without_an_accept_header(): void
    {
        $this->get('/api/v1/unknown')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_internal_errors_return_no_exception_details_or_trace(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/v1/test-failure', static function (): never {
            throw new RuntimeException('Private exception detail');
        });

        $this->get('/api/v1/test-failure')
            ->assertInternalServerError()
            ->assertExactJson(['message' => 'Server Error']);
    }
}
