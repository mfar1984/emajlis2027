<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public static function pages(): array
    {
        return [
            'BM' => ['/', 'ms', 'Majlis anda, dilihat dari setiap meja'],
            'EN' => ['/en', 'en', 'Your event, seen from every table'],
            '中文' => ['/zh', 'zh-Hans', '从每一桌，看见您的盛会'],
        ];
    }

    #[DataProvider('pages')]
    public function test_landing_page_renders_in_each_language(string $url, string $lang, string $headline): void
    {
        $this->get($url)
            ->assertOk()
            ->assertSee('<html lang="'.$lang.'">', false)
            ->assertSee($headline)
            ->assertSee('hreflang="x-default"', false)
            ->assertSee(['RM99', 'RM149', 'RM499']);
    }

    public function test_no_translation_key_leaks_into_the_page(): void
    {
        foreach (['/', '/en', '/zh'] as $url) {
            $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $this->get($url)->getContent()));

            foreach (array_keys($this->translations('ms')) as $key) {
                $this->assertStringNotContainsString($key, $text);
            }
        }
    }

    public function test_every_language_has_the_same_keys(): void
    {
        $keys = array_keys($this->translations('ms'));

        $this->assertSame($keys, array_keys($this->translations('en')));
        $this->assertSame($keys, array_keys($this->translations('zh')));
    }

    public function test_marketing_pages_do_not_start_a_session(): void
    {
        $this->get('/')->assertOk()->assertCookieMissing(config('session.cookie'));
    }

    public function test_demo_opens_the_camera_on_the_landing_page(): void
    {
        $this->get('/demo')->assertRedirect(url('/').'#demo');
        $this->get('/en/demo')->assertRedirect(url('/en').'#demo');
    }

    public function test_pages_not_built_yet_are_not_indexed(): void
    {
        foreach (array_column(config('site.upcoming'), 0) as $page) {
            $this->get("/$page")->assertOk()->assertSee('name="robots" content="noindex"', false);
        }
    }

    public function test_company_details_are_placeholders_until_configured(): void
    {
        config(['site.company' => null, 'site.whatsapp' => null]);
        $this->get('/')->assertSee('[Nama syarikat berdaftar]')->assertDontSee('wa.me');

        config(['site.company' => 'Contoh Sdn Bhd', 'site.whatsapp' => '60123456789']);
        $this->get('/')->assertSee('Contoh Sdn Bhd')->assertDontSee('[Nama syarikat berdaftar]')->assertSee('https://wa.me/60123456789', false);
    }

    public function test_testimonials_appear_only_when_there_are_real_ones(): void
    {
        $this->get('/')->assertDontSee('Kata tuan rumah');

        config(['site.testimonials' => [['name' => 'Ujian', 'event' => 'Aqiqah', 'quote' => 'Petikan ujian', 'image' => 'meja']]]);
        $this->get('/')->assertSee('Kata tuan rumah')->assertSee('Petikan ujian');
    }

    public function test_unknown_page_shows_the_custom_404(): void
    {
        $this->get('/tiada')->assertNotFound()->assertSee('Halaman ini tidak dijumpai');
    }

    private function translations(string $locale): array
    {
        return json_decode(file_get_contents(lang_path("$locale.json")), true);
    }
}
