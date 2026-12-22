<?php

namespace RyanMitchell\StatamicTranslationManager\Tests\Unit;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RyanMitchell\StatamicTranslationManager\Facades\TranslationManager;
use RyanMitchell\StatamicTranslationManager\Tests\TestCase;

class NestedFoldersTest extends TestCase
{
    private string $lang = 'statamic';

    public function setUp(): void
    {
        parent::setUp();

        File::ensureDirectoryExists(lang_path("{$this->lang}/frontend"));
        file_put_contents(lang_path("{$this->lang}/frontend/bookmarks.php"), "<?php\n\nreturn ['success' => 'Sent'];\n");
    }

    public function tearDown(): void
    {
        File::deleteDirectory(lang_path($this->lang));
        @unlink(lang_path("{$this->lang}.php"));

        parent::tearDown();
    }

    #[Test]
    public function it_reads_a_file_in_a_nested_folder_under_its_locale()
    {
        $this->assertSame(
            [['file' => 'frontend/bookmarks', 'locale' => $this->lang, 'key' => 'success', 'string' => 'Sent']],
            collect(TranslationManager::getTranslations())->where('key', 'success')->values()->all()
        );
    }

    #[Test]
    public function it_saves_a_nested_namespace_into_its_own_file()
    {
        TranslationManager::saveTranslations($this->lang, [
            'frontend/bookmarks' => [['key' => 'success', 'string' => 'Changed']],
        ]);

        $this->assertSame(['success' => 'Changed'], include lang_path("{$this->lang}/frontend/bookmarks.php"));
    }

    #[Test]
    public function adding_translations_leaves_a_nested_file_where_it_is()
    {
        TranslationManager::addTranslations($this->lang, ['some_new_key' => 'Yes']);

        $this->assertSame(['some_new_key' => 'Yes'], include lang_path("{$this->lang}.php"));
        $this->assertSame(['success' => 'Sent'], include lang_path("{$this->lang}/frontend/bookmarks.php"));
    }

    #[Test]
    public function it_rejects_path_traversal_inside_a_nested_namespace()
    {
        $this->expectException(InvalidArgumentException::class);

        TranslationManager::saveTranslations($this->lang, [
            'frontend/../../traversal-target' => [['key' => 'a', 'string' => 'b']],
        ]);
    }
}
