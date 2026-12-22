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
            ->assertSee('Search Again')->assertSee('Download PDF')->assertSee('NOT AN OFFICIAL MARKSHEET');
    }

    public function test_student_portal_is_local_only_and_has_no_verification_endpoint(): void
    {
        $this->post('/results', [])->assertStatus(405);
        $this->app['env'] = 'production';
        $this->get('/results')->assertNotFound();
    }

    public function test_root_and_result_page_share_result_first_structure(): void
    {
        foreach (['/', '/results'] as $url) {
            $response = $this->get($url)->assertOk()
                ->assertSee('Padmakanya Secondary School')
                ->assertSee('Examination and Result Management System')
                ->assertSee('Powered by')->assertSee('images/branding/natija-logo-compact.png', false)
                ->assertSee('No login or account registration is required.');
            $html = $response->getContent();
            $this->assertLessThan(strpos($html, '<div class="portal-shell'), strpos($html, '<header class="portal-public-header'));
            $this->assertStringContainsString('class="portal-header portal-header-inner"', $html);
            $this->assertSame(1, substr_count($html, 'data-marksheet-sheet'));
            $this->assertStringNotContainsString('data-portal-result', $html);
            $this->assertStringContainsString('Class Teacher', $html);
            $this->assertStringContainsString('data-print-portal', $html);
            $this->assertSame(1, preg_match_all('/<button\b[^>]*\bdata-pdf-portal\b[^>]*>/', $html));
            $this->assertStringContainsString('generation pending', $html);
            $this->assertLessThan(strpos($html, '<article class="marksheet-paper"'), strpos($html, 'data-pdf-portal'));
            $header = explode('</header>', explode('<header', $html)[1])[0];
            $this->assertStringContainsString('Staff Login', $header);
            $this->assertStringNotContainsString('Student results', $header);
            $this->assertStringNotContainsString('Padmakanya', $header);
            $this->assertMatchesRegularExpression('/<details class="portal-samples small">/', $html);
            $this->assertGreaterThan(strpos($html, '</form>'), strpos($html, '<details'));
        }
    }
}
