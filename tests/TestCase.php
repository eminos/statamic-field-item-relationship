<?php

namespace Eminos\StatamicFieldItemRelationship\Tests;

use Eminos\StatamicFieldItemRelationship\Fieldtypes\FieldItemRelationshipFieldtype;
use Eminos\StatamicFieldItemRelationship\ServiceProvider;
use Eminos\StatamicFieldItemRelationship\Support\SourceResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Statamic\Contracts\Data\Augmentable;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    /** Handle of the FIR field created by the helpers below. */
    public const FIR = 'fir_field';

    /** Handle of the sibling source field created by the helpers below. */
    public const SOURCE = 'source_field';

    public const LIST_ITEMS = ['Item 1', 'Item 2', 'Item 3'];

    public const OBJECT_ITEMS = [
        ['id' => 'a', 'slug' => 'alpha', 'name' => 'Alpha', 'meta' => ['deep' => ['label' => 'Deep A']]],
        ['id' => 'b', 'slug' => 'beta', 'name' => 'Beta', 'meta' => ['deep' => ['label' => 'Deep B']]],
        ['id' => 'c', 'slug' => 'gamma', 'name' => 'Gamma', 'meta' => ['deep' => ['label' => 'Deep C']]],
    ];

    public const KEYED_ITEMS = ['sm' => 'Small', 'md' => 'Medium', 'lg' => 'Large'];

    protected ?string $viewsPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewsPath = sys_get_temp_dir().'/fir-test-views-'.getmypid().'-'.uniqid();
        File::ensureDirectoryExists($this->viewsPath);
        View::addLocation($this->viewsPath);
    }

    protected function tearDown(): void
    {
        if ($this->viewsPath) {
            File::deleteDirectory($this->viewsPath);
        }

        parent::tearDown();
    }

    // --- Rendering ---------------------------------------------------------

    /**
     * Render an Antlers template the way a site does: as a view file.
     *
     * Antlers::parse() treats its input as untrusted *user content* and only
     * allows a small allowlist of tags, so addon tags render nothing there.
     * Templates on disk are trusted, which is what real sites use.
     */
    public function render(string $template, Augmentable|array $data = []): string
    {
        $name = 'fir_'.md5($template);

        File::put("{$this->viewsPath}/{$name}.antlers.html", $template);

        $data = $data instanceof Augmentable ? $data->toAugmentedArray() : $data;

        return trim(view($name, $data)->render());
    }

    // --- Sites -------------------------------------------------------------

    public function setUpTwoSites(): void
    {
        Site::setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
            'de' => ['name' => 'German', 'url' => '/de/', 'locale' => 'de_DE'],
        ]);
    }

    // --- Content -----------------------------------------------------------

    /** Config of a FIR field, with sensible defaults for a sibling source. */
    public function firConfig(array $config = []): array
    {
        return array_merge([
            'type' => 'field_item_relationship',
            'source_type' => 'sibling_or_ancestor',
            'source_field' => self::SOURCE,
            'save_as' => 'value',
        ], $config);
    }

    /** Config of a FIR field pointing at a field in a global set. */
    public function globalFirConfig(string $globalSet, string $field, array $config = []): array
    {
        return $this->firConfig(array_merge([
            'source_type' => 'global',
            'source_global_set' => $globalSet,
            'source_field' => $field,
        ], $config));
    }

    public function makeCollection(array $fields, string $handle = 'pages'): void
    {
        Collection::make($handle)->sites(Site::all()->keys()->all())->save();

        Blueprint::makeFromFields($fields)
            ->setHandle($handle)
            ->setNamespace("collections.{$handle}")
            ->save();
    }

    public function makeEntry(array $data, string $collection = 'pages', ?string $site = null): EntryInstance
    {
        $entry = Entry::make()
            ->collection($collection)
            ->locale($site ?? Site::default()->handle())
            ->slug('test-'.uniqid())
            ->data($data);

        $entry->save();

        return $entry;
    }

    /**
     * An entry with a FIR field (self::FIR) next to its source field (self::SOURCE).
     */
    public function entryWithSiblingSource(array $firConfig, mixed $source, mixed $saved, array $sourceField = ['type' => 'yaml']): EntryInstance
    {
        $this->makeCollection([
            self::SOURCE => $sourceField,
            self::FIR => $this->firConfig($firConfig),
        ]);

        return $this->makeEntry([self::SOURCE => $source, self::FIR => $saved]);
    }

    /**
     * An entry with a FIR field (self::FIR) whose source lives in a global set.
     */
    public function entryWithGlobalSource(array $firConfig, mixed $saved, ?string $site = null): EntryInstance
    {
        $this->makeCollection([self::FIR => $firConfig]);

        return $this->makeEntry([self::FIR => $saved], site: $site);
    }

    /**
     * @param  array  $fields  Blueprint fields of the global set.
     * @param  array  $data  Either the data of the default site, or [site => data] when $localized.
     */
    public function makeGlobalSet(string $handle, array $fields, array $data, bool $localized = false): GlobalSetContract
    {
        $data = $localized ? $data : [Site::default()->handle() => $data];

        $set = GlobalSet::make($handle)->title(ucfirst($handle))->sites(array_fill_keys(array_keys($data), null));
        $set->save();

        foreach ($data as $site => $values) {
            $set->in($site)->data($values)->save();
        }

        Blueprint::makeFromFields($fields)->setHandle($handle)->setNamespace('globals')->save();

        return GlobalSet::find($handle);
    }

    // --- Assets ------------------------------------------------------------

    /**
     * An "assets" container on a fake disk holding red.jpg, green.jpg,
     * nested/blue.png, logo.svg and manual.pdf.
     */
    public function setUpAssets(string $container = 'assets'): void
    {
        $disk = "fir_{$container}";

        Storage::fake($disk, ['url' => "/{$container}"]);

        AssetContainer::make($container)->disk($disk)->save();

        foreach (['red.jpg', 'green.jpg', 'nested/blue.png'] as $path) {
            Storage::disk($disk)->put($path, UploadedFile::fake()->image(basename($path), 30, 20)->getContent());
        }

        Storage::disk($disk)->put('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>');
        Storage::disk($disk)->put('manual.pdf', '%PDF-1.4');
    }

    // --- Subjects under test ------------------------------------------------

    public function fieldtype(mixed $parent, string $handle = self::FIR): FieldItemRelationshipFieldtype
    {
        return $parent->blueprint()->field($handle)->setParent($parent)->fieldtype();
    }

    public function resolver(mixed $parent, string $handle = self::FIR, ?string $site = null): SourceResolver
    {
        return SourceResolver::forField($parent->blueprint()->field($handle)->setParent($parent), $site);
    }

    /** A fieldtype that is not attached to any content, for config-only behaviour. */
    public function looseFieldtype(array $config = []): FieldItemRelationshipFieldtype
    {
        return (new \Statamic\Fields\Field('fir', $this->firConfig($config)))->fieldtype();
    }
}
