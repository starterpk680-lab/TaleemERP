<?php

namespace Tests\Feature;

use App\Support\Marketing\HomeContent;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_homepage_renders_every_section(): void
    {
        $response = $this->get('/')->assertOk();

        foreach (['id="top"', 'id="about"', 'id="features"', 'id="feature-students"', 'id="feature-fees"', 'id="feature-exams"',
            'id="feature-attendance"', 'id="feature-payroll"', 'id="solutions"', 'id="how-it-works"', 'id="dashboard-preview"',
            'id="faq"', 'id="get-started"'] as $anchor) {
            $response->assertSee($anchor, false);
        }

        $response->assertSee('The simple school management system')
            ->assertSee('One dashboard. Complete control.')
            ->assertSee('Bring your school management into one organised system.');
    }

    public function test_every_feature_and_faq_is_shown(): void
    {
        $response = $this->get('/');

        foreach (HomeContent::features() as $feature) {
            $response->assertSee($feature['title']);
        }
        foreach (HomeContent::faqs() as $faq) {
            $response->assertSee($faq['q']);
        }
    }

    public function test_navigation_links_point_to_real_destinations(): void
    {
        $html = $this->get('/')->getContent();

        preg_match_all('/href="#([a-z0-9-]+)"/', $html, $anchors);
        foreach (array_unique($anchors[1]) as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, "Link #{$id} has no matching section");
        }

        $this->assertStringContainsString('href="'.route('login').'"', $html);
    }

    public function test_preview_data_is_labelled_as_sample(): void
    {
        $this->get('/')->assertSee('Sample');
    }

    public function test_no_contact_details_are_invented_when_not_configured(): void
    {
        config(['taleem.contact' => []]);

        $this->get('/')->assertDontSee('mailto:', false)->assertDontSee('https://wa.me/', false);
    }

    public function test_configured_contact_details_are_shown(): void
    {
        config(['taleem.contact' => ['email' => 'hello@school.test', 'whatsapp' => '0300 1234567']]);

        $this->get('/')->assertSee('mailto:hello@school.test', false)->assertSee('https://wa.me/923001234567', false);
    }
}
