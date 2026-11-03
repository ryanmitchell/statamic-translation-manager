<?php

namespace RyanMitchell\StatamicTranslationManager\Tests\Feature;

use Facades\Statamic\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RyanMitchell\StatamicTranslationManager\Tests\TestCase;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class RouteSecurityTest extends TestCase
{
    private string $lang = 'statamic';

    public function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Version::shouldReceive('get')->andReturn('6.0.0');
        \Statamic\Facades\CP\Nav::shouldReceive('build')->andReturn(collect());
        \Statamic\Facades\CP\Nav::shouldReceive('clearCachedUrls');

        file_put_contents(lang_path("{$this->lang}.php"), '<?php return [];');
    }

    public function tearDown(): void
    {
        @unlink(lang_path("{$this->lang}.php"));
        @unlink(base_path('important-config.php'));

        parent::tearDown();
    }

    public static function routes(): array
    {
        return [
            'index' => ['get', '/cp/translations'],
            'edit' => ['get', '/cp/translations/locale/statamic/edit'],
            'update' => ['post', '/cp/translations/locale/statamic/update'],
            'blueprints' => ['get', '/cp/translations/blueprints'],
            'blueprints.add' => ['get', '/cp/translations/blueprints/statamic/add'],
            'templates' => ['get', '/cp/translations/templates'],
            'templates.add' => ['get', '/cp/translations/templates/statamic/add'],
        ];
    }

    #[Test]
    #[DataProvider('routes')]
    public function cp_users_without_the_permission_are_forbidden(string $method, string $uri)
    {
        $this->actingAs($this->cpUser())
            ->{$method.'Json'}($uri)
            ->assertForbidden();
    }

    #[Test]
    public function cp_users_with_the_permission_can_access_the_addon()
    {
        $this->actingAs($this->cpUser(['manage translations']))
            ->get('/cp/translations')
            ->assertOk();
    }

    #[Test]
    public function path_traversal_in_the_locale_does_not_write_files()
    {
        $target = base_path('important-config.php');
        file_put_contents($target, "<?php\n\nreturn ['db_password' => 'REAL_SECRET'];\n");
        $original = file_get_contents($target);

        foreach (['blueprints', 'templates'] as $scan) {
            $this->actingAs($this->cpUser(['manage translations']))
                ->get("/cp/translations/{$scan}/..%2F..%2Fimportant-config/add")
                ->assertNotFound();
        }

        $this->actingAs($this->cpUser(['manage translations']))
            ->post('/cp/translations/locale/..%2F..%2Fimportant-config/update')
            ->assertNotFound();

        $this->assertSame($original, file_get_contents($target));
    }

    #[Test]
    public function unknown_locales_are_not_found()
    {
        $this->actingAs($this->cpUser(['manage translations']))
            ->get('/cp/translations/blueprints/does_not_exist/add')
            ->assertNotFound();

        $this->assertFileDoesNotExist(lang_path('does_not_exist.php'));
    }

    private function cpUser(array $extraPermissions = [])
    {
        $role = Role::make('test_role')->permissions(array_merge(['access cp'], $extraPermissions));
        $role->save();

        return tap(User::make()->email('cp-'.uniqid().'@example.com')->assignRole($role))->save();
    }
}
