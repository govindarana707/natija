<?php

namespace Tests\Feature;

use Tests\TestCase;

class StudentPortalTest extends TestCase
{
    public function test_student_portal_loads_without_database_access(): void
    {
        config(['database.default' => 'unconfigured']);

        $this->get('/results')->assertOk()->assertSee('View Examination Result')
            ->assertSee('Symbol Number')->assertSee('Date of Birth (AD)')
            ->assertSee('View Marksheet Preview')->assertSee('NOT AN OFFICIAL MARKSHEET');
    }

    public function test_student_portal_is_local_only_and_has_no_verification_endpoint(): void
    {
        $this->post('/results', [])->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/results')->assertNotFound();
    }
}
