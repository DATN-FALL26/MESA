<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Chọn khu vực');
        $response->assertSee('Quản trị hệ thống');
        $response->assertSee('banner1nen.png');
        $response->assertSee('banner2nen.png');
        $response->assertSee('banner3nen.png');
    }
}
