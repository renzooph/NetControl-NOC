<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_and_login_endpoints_return_successful_response(): void
    {
        $this->get('/up')->assertOk();
        $this->get('/login')->assertOk()->assertSee('NetControl NOC');
    }
}
