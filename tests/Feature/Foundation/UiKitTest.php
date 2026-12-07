<?php

namespace Tests\Feature\Foundation;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UiKitTest extends TestCase
{
    public function test_ui_kit_page_renders_in_development_and_testing(): void
    {
        $this->get('/ui-kit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dev/ui-kit'));
    }

    public function test_app_name_is_grassroots_enterprise(): void
    {
        $this->assertSame('Grassroots Enterprise', config('app.name'));
    }
}
