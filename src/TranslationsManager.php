<?php

namespace RyanMitchell\StatamicTranslationManager;

use Brick\VarExporter\ExportException;
use Brick\VarExporter\VarExporter;
use Closure;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RyanMitchell\StatamicTranslationManager\Events\TranslationsSaved;

class TranslationsManager
{
    private array $translations;

    protected Filesystem $filesystem;
    protected Closure $ignoreUndottingFilter;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;

        if (! $this->filesystem->exists(lang_path())) {
            $this->filesystem->makeDirectory(lang_path());
        }

        $this->ignoreUndottingFilter = function ($phrase, $key) {
            return (
                str_contains($key, '.') == false ||
                str_contains($key, ' ') ||
                str_contains($key, '://') ||
                str_contains($key, '@') ||
                str_contains($key, '...') || // Don't treat ellipsis as dot separated nested value
                ! static::isValidNamespace(Str::before($key, '.')) // Never let a key become an unsafe file name
            );
        };
    }

    public function getLocales(): array
    {
        return $this->getLocalesFromFolders()
            ->merge($this->getLocalesFromRootFiles())
            ->filter()
            ->unique()
            ->sort()
            ->toArray();
    }

    public function getLocalesFromFolders(): Collection
    {
        $locales = collect();

        foreach ($this->filesystem->directories(lang_path()) as $dir) {
            if (Str::contains($dir, 'vendor')) {
                continue;
            }

            $name = basename($dir);

            if (! in_array($name, config('statamic-translations.exclude_locales', []))) {
                $locales->push([
                    'name' => $name,
                ]);
            }
        }

        return $locales;
    }

    public function getLocalesFromRootFiles(): Collection
    {
        $locales = collect();

        foreach ($this->filesystem->files(lang_path()) as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);

            if (! in_array($name, config('statamic-translations.exclude_locales', []))) {
                $locales->push([
                    'name' => $name,
                ]);
            }
        }

        return $locales;
    }

    public function getTranslations(): array
    {
        $this->translations = [];

        collect($this->filesystem->allFiles(lang_path()))
            ->filter(function ($file) {
                return ! in_array($file->getFilename(), config('statamic-translations.exclude_files', []));
            })
            ->filter(function ($file) {
                return $this->filesystem->extension($file) == 'php' || $this->filesystem->extension($file) == 'json';
            })
            ->each(function ($file) {
                try {
                    $locale = Str::before($file->getRelativePath(), '/');
                    if ($this->filesystem->extension($file) == 'php') {
                        $strings = Arr::dot($this->filesystem->getRequire($file->getPathname()));
                    }

                    if ($this->filesystem->extension($file) == 'json') {
                        $strings = json_decode($this->filesystem->get($file), true);
                        $strings = Arr::dot($strings);
                    }

                    foreach ($strings as $key => $string) {
                        $namespace = Str::before(Str::after($file->getRelativePathname(), $locale.'/'), '.');

                        if (! in_array($namespace, config('statamic-translations.exclude_namespaces', []))) {
                            if (is_string($string)) {
                                $this->translations[] = [
                                    'file' => $locale == '' ? '__default' : $namespace,
                                    'locale' => $locale == '' ? $namespace : $locale,
                                    'key' => $key,
                                    'string' => $string,
                                ];
                            }
                        }
                    }
                } catch (FileNotFoundException $e) {
                    //
                }
            });

        return $this->translations;
    }

    public function addTranslations(string $locale, array $translations)
    {
        $existingTranslations = collect($this->getTranslations())
            ->where('locale', $locale)
            ->mapWithKeys(fn ($trans) => [($trans['file'] != '__default' ? $trans['file'].'.' : '').$trans['key'] => $trans['string']])
            ->all();

        $translations = collect($existingTranslations + $translations);

        $phrasesToPreventUndotting = $translations->filter($this->ignoreUndottingFilter);

        $translations = Arr::undot($translations->except($phrasesToPreventUndotting->keys())->all());

        $translations['__default'] = $phrasesToPreventUndotting->all();

        foreach ($translations as $namespace => $strings) {
            $string = Arr::dot($strings);
            $newStrings = [];
            foreach ($strings as $key => $string) {
                $newStrings[] = [
                    'key' => $key,
                    'string' => $string,
                ];
            }

            $translations[$namespace] = $newStrings;
        }

        $this->saveTranslations($locale, $translations);
    }

    public function saveTranslations(string $locale, array $translations): void
    {
        foreach ($translations as $namespace => $phrases) {
            $phrases = collect($phrases)
                ->mapWithKeys(fn ($phrase) => [$phrase['key'] => $phrase['string'] ?? '']);

            $phrasesToPreventUndotting = $phrases->filter($this->ignoreUndottingFilter);

            $phrases = Arr::undot($phrases->except($phrasesToPreventUndotting->keys())->all());

            $phrases = $phrases + $phrasesToPreventUndotting->all();

            ksort($phrases);

            $path = $this->resolvePath($locale, $namespace, 'json');

            if (! $this->filesystem->isDirectory(dirname($path))) {
                $this->filesystem->makeDirectory(dirname($path), 0755, true);
            }

            if (! $this->filesystem->exists($path)) {
                $path = $this->resolvePath($locale, $namespace, 'php');

                if (! $this->filesystem->exists($path)) {
                    $this->filesystem->put($path, "<?php\n\nreturn [\n\n]; ".PHP_EOL);
                }
            }

            if ($this->filesystem->extension($path) == 'php') {
                try {
                    $this->filesystem->put($path, "<?php\n\nreturn ".VarExporter::export($phrases, VarExporter::TRAILING_COMMA_IN_ARRAY).';'.PHP_EOL);
                } catch (ExportException $e) {
                    logger()->error($e->getMessage());
                }
            }

            if ($this->filesystem->extension($path) == 'json') {
                $this->filesystem->put($path, json_encode($phrases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            TranslationsSaved::dispatch($locale, $namespace, $translations);
        }
    }

    public static function isValidPathSegment(string $segment): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]+$/', $segment);
    }

    public static function isValidNamespace(string $namespace): bool
    {
        return (bool) preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $namespace);
    }

    protected function resolvePath(string $locale, string $namespace, string $extension): string
    {
        if (! static::isValidPathSegment($locale)) {
            throw new InvalidArgumentException("Invalid locale [{$locale}].");
        }

        if ($namespace != '__default' && ! static::isValidNamespace($namespace)) {
            throw new InvalidArgumentException("Invalid translation namespace [{$namespace}].");
        }

        $filepath = $namespace == '__default' ? $locale : "{$locale}/{$namespace}";

        $base = realpath(lang_path());
        $path = lang_path("{$filepath}.{$extension}");
        $resolvedDir = realpath(dirname($path)) ?: dirname($path);

        if ($base === false || ! str_starts_with($resolvedDir.DIRECTORY_SEPARATOR, $base.DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException("Translation path [{$path}] is outside the lang directory.");
        }

        return $path;
    }
}
