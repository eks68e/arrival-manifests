<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('access')]
class BackButtonTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_browser_keeps_no_page_before_or_after_login(): void
    {
        $this->assertStringContainsString('no-store', $this->get('/login')->assertOk()->headers->get('Cache-Control'));

        $this->actingAs($this->user('operations'));
        foreach (['/', '/flights', '/reports/arrivals'] as $page) {
            $this->assertStringContainsString('no-store', $this->get($page)->assertOk()->headers->get('Cache-Control'), $page);
        }
    }

    public function test_going_back_to_the_login_page_keeps_the_person_logged_in(): void
    {
        $this->actingAs($this->user('operations'));

        $this->get('/login')->assertRedirect('/');
        $this->assertAuthenticated();
    }
}
