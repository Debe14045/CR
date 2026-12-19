<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_landing_page_returns_a_successful_response(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Sistem Change Request & IT Monitoring', false)
            ->assertSee('Modul Layanan Change Request')
            ->assertSee(route('login'), false);
    }
}
