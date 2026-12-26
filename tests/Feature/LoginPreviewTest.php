<?php

namespace Tests\Feature;

use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class LoginPreviewTest extends TestCase
{
    public function test_existing_login_design_posts_real_credentials_without_mock_controls(): void
    {
        $this->view('portal.login', ['schoolName' => 'Synthetic School', 'errors' => new ViewErrorBag])
            ->assertSee('Staff Login')->assertSee('Synthetic School')->assertSee('Username or email')
            ->assertSee('method="POST" action="'.route('staff.login').'"', false)
            ->assertSee('name="_token"', false)->assertSee('name="password"', false)
            ->assertSee('autocomplete="current-password"', false)->assertSee('Back to Results')
            ->assertSee('images/branding/natija-logo-compact.png', false)->assertSee('Powered by')
            ->assertDontSee('Mock preview options')->assertDontSee('data-login-preview', false)
            ->assertDontSee('aria-invalid="true"', false);
    }

    public function test_login_displays_only_triggered_errors_and_never_a_password_value(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['identifier' => 'The supplied credentials are invalid.']));
        $this->view('portal.login', ['schoolName' => 'Synthetic School', 'errors' => $errors])
            ->assertSee('The supplied credentials are invalid.')->assertSee('aria-invalid="true"', false)
            ->assertDontSee('data-admin-preview-link', false)->assertDontSee('value="secret"', false);
    }
}
