<?php

namespace RyanMitchell\StatamicTranslationManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use KKomelin\TranslatableStringExporter\Core\StringExtractor;
use RyanMitchell\StatamicTranslationManager\Extractor\TranslationStringExtractor;
use RyanMitchell\StatamicTranslationManager\Facades\TranslationManager;
use RyanMitchell\StatamicTranslationManager\Models;
use Statamic\Http\Controllers\Controller;

class TemplateController extends Controller
{
    private $locales;

    public function index(Request $request)
    {
        $this->locales = Models\Language::all()->pluck('name');

        $missingTranslations = $this->findMissingStringsInTemplates();

        $data = [
            'addToPackText' => __('statamic-translation-manager::default.add_to_pack'),
            'missing' => $missingTranslations,
            'missingTransaltionsHeading' => __('statamic-translation-manager::default.missing_translations'),
            'noneMissingMsg' => __('statamic-translation-manager::default.no_missing_translations'),
            'scanType' => 'templates',
            'title' => __('statamic-translation-manager::default.template_scan'),
        ];

        return Inertia::render('statamic-translation-manager::Scan', $data);
    }

    public function add(string $locale)
    {
        abort_unless(Models\Language::where('name', $locale)->exists(), 404);

        $this->locales = [$locale];

        $missingTranslations = $this->findMissingStringsInTemplates()
            ->get($locale)
            ->mapWithKeys(fn ($trans) => [$trans => ''])
            ->all();

        TranslationManager::addTranslations($locale, $missingTranslations);

        session()->flash('success', __('statamic-translation-manager::default.translations_added'));

        return redirect(cp_route('translation-manager.edit', ['locale' => $locale]));
    }

    private function findMissingStringsInTemplates()
    {
        $bladeStrings = (new StringExtractor())->extract();
        $antlersStrings = (new TranslationStringExtractor())->extract();

        $translationStrings = array_merge($bladeStrings, $antlersStrings);

        $missingTranslations = [];
        foreach ($translationStrings as $string) {
            if ($string) {
                $missingTranslations = array_merge($missingTranslations, $this->checkStringInLocales($string));
            }
        }

        $missingTranslations = collect($missingTranslations)
            ->filter()
            ->unique()
            ->sortBy('string')
            ->sortBy('locale')
            ->groupBy('locale')
            ->map(function ($locale) {
                return $locale->map(fn ($string) => $string['string']);
            });

        return $missingTranslations;
    }

    private function checkStringInLocales(string $string): array
    {
        $missing = [];

        foreach ($this->locales as $locale) {
            if (! $this->hasTranslation($string, $locale)) {
                $missing[] = [
                    'locale' => $locale,
                    'string' => $string,
                ];
            }
        }

        return $missing;
    }

    private function hasTranslation($string, $locale): bool
    {
        return Lang::has($string."", $locale);
    }
}
