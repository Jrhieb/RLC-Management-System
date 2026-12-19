<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response(): void
    {
        // Quick smoke test ito para ma-catch kung hindi mag-boot ang public home route.
        $response = $this->get(route('home'));

        $response->assertOk();
    }
}
