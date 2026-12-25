<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('access')]
class PublicAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_links_use_the_public_address_when_one_is_set(): void
    {
        config(['app.public_url' => 'https://demo-8000.app.github.dev']);

        $this->get('http://localhost:8000/')->assertRedirect('https://demo-8000.app.github.dev/welcome');
        $this->get('http://localhost:8000/login')->assertOk()
            ->assertSee('https://demo-8000.app.github.dev/', false)
            ->assertDontSee('http://localhost', false);
    }

    public function test_a_header_from_the_visitor_cannot_change_the_address(): void
    {
        $this->get('http://localhost:8000/', ['X-Forwarded-Host' => 'other.example', 'X-Forwarded-Proto' => 'https'])
            ->assertRedirect('http://localhost:8000/welcome');
    }
}
