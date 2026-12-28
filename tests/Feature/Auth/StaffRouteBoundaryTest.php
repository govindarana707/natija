<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\EnsureStaffSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StaffRouteBoundaryTest extends TestCase
{
    public function test_every_staff_preview_requires_authentication_role_and_password_gate(): void
    {
        $count = 0;
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin/') || str_starts_with($route->uri(), 'teacher/')) {
                $role = str_starts_with($route->uri(), 'admin/') ? 'Admin' : 'Teacher';
                $this->assertContains('auth', $route->gatherMiddleware());
                $this->assertContains(EnsureStaffSession::class, $route->gatherMiddleware());
                $this->assertContains(EnsureStaffRole::class.':'.$role, $route->gatherMiddleware());
                $uri = preg_replace_callback('/\{([^}]+)\}/', fn ($match) => $match[1] === 'kind' ? (str_contains($route->uri(), 'exports') ? 'students' : 'class') : '1', $route->uri());
                $this->call($route->methods()[0], '/'.$uri)->assertRedirect(route('preview.login'));
                $count++;
            }
        }
        $this->assertSame(74, $count);
        $this->get('/staff/marks-imports/1')->assertRedirect(route('preview.login'));
        $this->post('/staff/marks-imports/1/apply', ['confirmed' => 1])->assertRedirect(route('preview.login'));
        $this->post('/staff/marks-imports/1/cancel', ['confirmed' => 1])->assertRedirect(route('preview.login'));
        $this->get('/logout')->assertStatus(405);
        $this->post('/register', [])->assertNotFound();
    }
}
