<?php

namespace RyanMitchell\StatamicTranslationManager\Tests\Unit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RyanMitchell\StatamicTranslationManager\Facades\TranslationManager;
use RyanMitchell\StatamicTranslationManager\Tests\TestCase;

class TranslationManagerTest extends TestCase
{
    private $lang = 'statamic';

    public function setUp(): void
    {
        parent::setUp();

        file_put_contents(lang_path("{$this->lang}.php"), '<?php return [];');
    }

    public function tearDown(): void
    {
        parent::tearDown();

        array_map('unlink', array_filter((array) glob(lang_path()."/{$this->lang}/*")));
        unlink(lang_path("{$this->lang}.php"));
    }

    #[Test]
    public function can_save_translations()
    {
        $strings = include(lang_path("{$this->lang}.php"));
        $this->assertNull(Arr::get($strings, 'some_new_key'));

        TranslationManager::saveTranslations($this->lang, [
            '__default' => [
                [
                    'key' => 'some_new_key',
                    'string' => 'Yes',
                ],
            ]
        ]);

        $strings = include(lang_path("{$this->lang}.php"));

        $this->assertSame(Arr::get($strings, 'some_new_key'), 'Yes');
    }

    #[Test]
    public function can_save_mixed_key_translations()
    {
        $strings = include(lang_path("{$this->lang}.php"));
        $this->assertNull(Arr::get($strings, 'some_new_key'));
        $this->assertNull(Arr::get($strings, 'another_key.one'));

        TranslationManager::saveTranslations($this->lang, [
            '__default' => [
                [
                    'key' => 'some_new_key',
                    'string' => 'Yes',
                ],
                [
                    'key' => 'another_key.one',
                    'string' => 'No',
                ],
            ]
        ]);

        $strings = include(lang_path("{$this->lang}.php"));

        $this->assertSame(Arr::get($strings, 'some_new_key'), 'Yes');
        $this->assertSame(Arr::get($strings, 'another_key.one'), 'No');
    }

    #[Test]
    public function can_add_translations()
    {
        $strings = include(lang_path("{$this->lang}.php"));
        $this->assertNull(Arr::get($strings, 'some_new_key'));

        TranslationManager::addTranslations($this->lang, [
            'some_new_key' => 'Yes',
        ]);

        $strings = include(lang_path("{$this->lang}.php"));

        $this->assertSame(Arr::get($strings, 'some_new_key'), 'Yes');
    }

    #[Test]
    public function can_add_mixed_key_translations()
    {
        $strings = include(lang_path("{$this->lang}.php"));
        $this->assertNull(Arr::get($strings, 'some_new_key'));
        $this->assertNull(Arr::get($strings, 'another_key.one'));
        $this->assertNull(Arr::get($strings, 'Ellipsis...'));

        TranslationManager::addTranslations($this->lang, [
            'some_new_key' => 'Yes',
            'another_key.one' => 'No',
            'Ellipsis...' => 'Ellipsis...',
        ]);

        $strings = include(lang_path("{$this->lang}.php"));
        $strings2 = include(lang_path("{$this->lang}/another_key.php"));

        $this->assertSame(Arr::get($strings, 'some_new_key'), 'Yes');
        $this->assertSame(Arr::get($strings2, 'one'), 'No');
        $this->assertSame(Arr::get($strings, 'Ellipsis...'), 'Ellipsis...');
    }

    #[Test]
    public function it_rejects_path_traversal_in_the_locale()
    {
        $target = base_path('traversal-target.php');
        @unlink($target);

        try {
            TranslationManager::saveTranslations('../traversal-target', [
                '__default' => [['key' => 'a', 'string' => 'b']],
            ]);
            $this->fail('Expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            //
        }

        $this->assertFileDoesNotExist($target);
        $this->assertFileDoesNotExist(lang_path('../traversal-target.php'));
    }

    #[Test]
    public function it_rejects_path_traversal_in_the_namespace()
    {
        $this->expectException(InvalidArgumentException::class);

        TranslationManager::saveTranslations($this->lang, [
            '../../traversal-target' => [['key' => 'a', 'string' => 'b']],
        ]);
    }

    #[Test]
    public function dotted_keys_with_unsafe_namespaces_are_not_undotted_into_file_paths()
    {
        TranslationManager::addTranslations($this->lang, [
            '../../traversal-target.key' => 'value',
        ]);

        $this->assertFileDoesNotExist(lang_path('../../traversal-target.php'));

        $strings = include(lang_path("{$this->lang}.php"));
        $this->assertSame('value', $strings['../../traversal-target.key']);
    }
}
