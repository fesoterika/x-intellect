<?php

namespace Tests\Feature;

use App\Models\HeaderLogo;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\DomCrawler\Crawler;
use Tests\TestCase;

/**
 * Страница «Навигация сайта»: шапка и футер — два независимых меню,
 * поэтому и редактируются они отдельными блоками.
 */
class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_header_and_footer_are_separate_blocks(): void
    {
        MenuItem::create(['label' => 'Вики', 'url' => '/wiki', 'location' => 'header', 'position' => 1]);
        MenuItem::create(['label' => 'Правила', 'url' => '/rules', 'location' => 'footer', 'position' => 1]);

        $html = $this->actingAs($this->admin())->get(route('admin.menu.index'))->getContent();

        $this->assertStringContainsString('Шапка сайта', $html);
        $this->assertStringContainsString('Футер', $html);
        // Пункт шапки — выше заголовка футера, пункт футера — ниже
        $footerCaption = strpos($html, '>Футер</h3>');
        $this->assertLessThan($footerCaption, strpos($html, 'Вики'));
        $this->assertGreaterThan($footerCaption, strpos($html, 'Правила'));
    }

    public function test_footer_highlights_telegram_links_by_their_url(): void
    {
        foreach (['https://telegram.me/+invite', 'https://t.me/channel', '/about/telegram', 'https://t.me.example.com/'] as $url) {
            MenuItem::create(['location' => 'footer', 'label' => 'Ресурс', 'url' => $url, 'position' => 1]);
        }

        $page = $this->get('/')->assertOk();
        $links = (new Crawler($page->getContent()))->filter('.site-footer nav a');
        $highlighted = $links->filter('.site-footer-telegram');

        $this->assertCount(4, $links);
        $this->assertCount(2, $highlighted);
        $this->assertEqualsCanonicalizing(['https://telegram.me/+invite', 'https://t.me/channel'], $highlighted->extract(['href']));
        $this->assertCount(2, $highlighted->filter('svg[aria-hidden="true"]'));
    }

    public function test_admin_can_switch_the_header_logo_and_restore_the_default(): void
    {
        $this->actingAs($this->admin())->get(route('admin.menu.index'))
            ->assertOk()
            ->assertSeeInOrder(['Шапка сайта', 'Логотип шапки', 'Обычный', 'Новогодний', 'Футер'])
            ->assertSee('value="standard" checked', false);

        $this->get(route('home'))->assertOk()->assertDontSee('header-logo-new-year.png');

        $this->put(route('admin.menu.logo.update'), ['logo' => 'new-year'])
            ->assertRedirect(route('admin.menu.index'));

        $this->get(route('home'))->assertOk()
            ->assertSee('src="/images/header-logo-new-year.png"', false)
            ->assertSee('rel="icon" type="image/svg+xml" href="/favicon.svg"', false);

        $this->put(route('admin.menu.logo.update'), ['logo' => 'standard'])
            ->assertRedirect(route('admin.menu.index'));

        $this->get(route('home'))->assertOk()->assertDontSee('header-logo-new-year.png');
    }

    public function test_uploaded_logo_is_available_for_selection_and_a_missing_file_falls_back(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->post(route('admin.menu.logo.store'), [
            'logo_name' => 'Весенний',
            'logo_file' => UploadedFile::fake()->image('spring.png', 152, 152),
        ])->assertRedirect(route('admin.menu.index'));

        $logo = HeaderLogo::query()->sole();
        Storage::disk('public')->assertExists($logo->path);
        $this->get(route('admin.menu.index'))->assertSee('Весенний');
        $this->get(route('home'))->assertDontSee($logo->path);

        $this->put(route('admin.menu.logo.update'), ['logo' => 'upload-'.$logo->id])
            ->assertRedirect(route('admin.menu.index'));
        $this->get(route('home'))->assertSee('src="/storage/'.$logo->path.'"', false);

        Storage::disk('public')->delete($logo->path);
        $this->get(route('home'))->assertOk()
            ->assertDontSee($logo->path)
            ->assertSee('class="xi-header-logo__base" src="/favicon.svg"', false);
    }

    public function test_logo_selection_rejects_unknown_logos_and_upload_rejects_unsupported_files(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin());
        $this->put(route('admin.menu.logo.update'), ['logo' => 'upload-999'])
            ->assertSessionHasErrors('logo');

        $this->post(route('admin.menu.logo.store'), [
            'logo_name' => 'Векторный',
            'logo_file' => UploadedFile::fake()->createWithContent('custom.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])->assertSessionHasErrors('logo_file');

        $this->assertDatabaseCount('header_logos', 0);
        Storage::disk('public')->assertDirectoryEmpty('header-logos');
    }

    public function test_editor_cannot_manage_header_logos(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']));

        $this->put(route('admin.menu.logo.update'), ['logo' => 'new-year'])->assertForbidden();
        $this->post(route('admin.menu.logo.store'))->assertForbidden();
    }

    /** Подпункт показывается внутри блока своего родителя. */
    public function test_child_is_listed_under_its_parent(): void
    {
        $parent = MenuItem::create(['label' => 'Вики', 'url' => '/wiki', 'location' => 'header', 'position' => 1]);
        MenuItem::create(['label' => 'Глоссарий', 'url' => '/glossary', 'location' => 'header', 'position' => 1, 'parent_id' => $parent->id]);
        MenuItem::create(['label' => 'Правила', 'url' => '/rules', 'location' => 'footer', 'position' => 1]);

        $html = $this->actingAs($this->admin())->get(route('admin.menu.index'))->getContent();

        $this->assertLessThan(strpos($html, '>Футер</h3>'), strpos($html, 'Глоссарий'));
    }

    /** В родители предлагаются только корневые пункты шапки. */
    public function test_footer_items_are_not_offered_as_parents(): void
    {
        MenuItem::create(['label' => 'Шапочный', 'url' => '/wiki', 'location' => 'header', 'position' => 1]);
        MenuItem::create(['label' => 'Футерный', 'url' => '/rules', 'location' => 'footer', 'position' => 1]);

        $html = $this->actingAs($this->admin())->get(route('admin.menu.index'))->getContent();

        $this->assertStringContainsString('Шапочный</option>', $html);
        $this->assertStringNotContainsString('Футерный</option>', $html);
    }

    /** Подпункт наследует расположение родителя: иначе он пропал бы с сайта. */
    public function test_child_inherits_parent_location(): void
    {
        $parent = MenuItem::create(['label' => 'Вики', 'url' => '/wiki', 'location' => 'header', 'position' => 1]);

        $this->actingAs($this->admin())->post(route('admin.menu.store'), [
            'label' => 'Глоссарий',
            'url' => '/glossary',
            'location' => 'footer',
            'parent_id' => $parent->id,
        ]);

        $this->assertSame('header', MenuItem::where('label', 'Глоссарий')->first()->location);
    }
}
