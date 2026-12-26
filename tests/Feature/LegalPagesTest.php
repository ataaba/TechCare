<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_information_pages_are_open_to_everyone(): void
    {
        $this->get('/')->assertOk();
        $this->get('/confidentialite')->assertInertia(fn (Assert $page) => $page->component('legal/privacy'));
        $this->get('/conditions')->assertInertia(fn (Assert $page) => $page->component('legal/terms'));

        config(['techcare.contact' => ['email' => 'aide@exemple.test', 'phone' => null]]);
        $this->get('/aide')->assertInertia(fn (Assert $page) => $page->component('legal/help')->where('contact.email', 'aide@exemple.test'));
    }
}
