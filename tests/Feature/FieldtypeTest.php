<?php

use Eminos\StatamicFieldItemRelationship\Fieldtypes\FieldItemRelationshipFieldtype;
use Eminos\StatamicFieldItemRelationship\Tests\TestCase;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Facades\Site;

/*
 * The fieldtype: what goes to the publish form (preProcess / preload), what
 * is saved (process), what templates get (augment) and what listings show.
 */

it('is registered under its handle', function () {
    $entry = $this->entryWithSiblingSource([], TestCase::LIST_ITEMS, null);

    expect($this->fieldtype($entry))->toBeInstanceOf(FieldItemRelationshipFieldtype::class)
        ->and(FieldItemRelationshipFieldtype::handle())->toBe('field_item_relationship');
});

// --- preProcess / process ---

describe('preProcess', function () {
    it('passes single values through and unwraps lists', function (mixed $saved, mixed $expected, string $saveAs = 'value') {
        expect($this->looseFieldtype(['save_as' => $saveAs])->preProcess($saved))->toBe($expected);
    })->with([
        'string' => ['Item 2', 'Item 2'],
        'index 0' => [0, 0, 'index'],
        'null' => [null, null],
        'list left over from a multiple field' => [['b', 'a'], 'b', 'id'],
        'empty list' => [[], null],
        'object' => [['id' => 'b', 'name' => 'Beta'], ['id' => 'b', 'name' => 'Beta'], 'object'],
        'list with save_as object is kept' => [[['id' => 'b']], [['id' => 'b']], 'object'],
    ]);

    it('always hands a list to a multiple field', function (mixed $saved, array $expected, string $saveAs = 'value') {
        expect($this->looseFieldtype(['save_as' => $saveAs, 'multiple' => true])->preProcess($saved))->toBe($expected);
    })->with([
        'list' => [['Item 2', 'Item 3'], ['Item 2', 'Item 3']],
        'scalar' => ['Item 2', ['Item 2']],
        'index 0' => [0, [0], 'index'],
        'null' => [null, []],
        'empty string' => ['', []],
        'empty list' => [[], []],
        'single object' => [['id' => 'b'], [['id' => 'b']], 'object'],
        'list of objects' => [[['id' => 'b'], ['id' => 'a']], [['id' => 'b'], ['id' => 'a']], 'object'],
    ]);
});

describe('process', function () {
    it('saves a single value', function (mixed $submitted, mixed $expected, string $saveAs = 'value') {
        expect($this->looseFieldtype(['save_as' => $saveAs])->process($submitted))->toBe($expected);
    })->with([
        'string' => ['Item 2', 'Item 2'],
        'index 0 is kept' => [0, 0, 'index'],
        'null' => [null, null],
        'empty string becomes null' => ['', null],
        'list is unwrapped' => [['b', 'a'], 'b', 'id'],
        'empty list becomes null' => [[], null],
        'object' => [['id' => 'b', 'name' => 'Beta'], ['id' => 'b', 'name' => 'Beta'], 'object'],
        'list with save_as object is kept' => [[['id' => 'b']], [['id' => 'b']], 'object'],
    ]);

    it('saves a list for a multiple field', function (mixed $submitted, mixed $expected, string $saveAs = 'value') {
        expect($this->looseFieldtype(['save_as' => $saveAs, 'multiple' => true])->process($submitted))->toBe($expected);
    })->with([
        'list' => [['Item 2', 'Item 3'], ['Item 2', 'Item 3']],
        'scalar is wrapped' => ['Item 2', ['Item 2']],
        'index 0 is kept' => [[0, 2], [0, 2], 'index'],
        'blank entries are removed and the list is reindexed' => [[null, 'Item 2', '', 'Item 3'], ['Item 2', 'Item 3']],
        'null' => [null, null],
        'empty string' => ['', null],
        'empty list' => [[], null],
        'only blanks' => [[null, ''], null],
        'single object is wrapped' => [['id' => 'b'], [['id' => 'b']], 'object'],
    ]);
});

it('defaults to null, or an empty list when multiple', function () {
    expect($this->looseFieldtype()->defaultValue())->toBeNull()
        ->and($this->looseFieldtype(['multiple' => true])->defaultValue())->toBe([])
        ->and($this->looseFieldtype()->isMultiple())->toBeFalse()
        ->and($this->looseFieldtype(['multiple' => true])->isMultiple())->toBeTrue();
});

// --- augment ---

describe('augment', function () {
    it('returns the saved value unchanged for non-asset sources', function (array $config, mixed $source, mixed $saved) {
        $entry = $this->entryWithSiblingSource($config, $source, $saved);

        expect($this->fieldtype($entry)->augment($saved))->toBe($saved)
            ->and($entry->augmentedValue(TestCase::FIR)->value())->toBe($saved);
    })->with([
        'list / value' => [['save_as' => 'value'], TestCase::LIST_ITEMS, 'Item 2'],
        'list / index' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 1],
        'list / key' => [['save_as' => 'key'], TestCase::LIST_ITEMS, 2],
        'grid / id' => [['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'b'],
        'grid / object_key' => [['save_as' => 'object_key', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, 'beta'],
        'grid / object' => [['save_as' => 'object', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, ['slug' => 'beta', 'name' => 'Stale']],
        'object / key' => [['save_as' => 'key'], TestCase::KEYED_ITEMS, 'md'],
        'object / value' => [['save_as' => 'value'], TestCase::KEYED_ITEMS, 'Medium'],
        'multiple' => [['save_as' => 'index', 'multiple' => true], TestCase::LIST_ITEMS, [2, 0]],
        'null' => [['save_as' => 'index'], TestCase::LIST_ITEMS, null],
        'missing source field' => [['save_as' => 'index', 'source_field' => 'nope'], TestCase::LIST_ITEMS, 1],
    ]);

    it('returns the saved value unchanged for a non-asset global source', function () {
        $this->makeGlobalSet('settings', ['colors' => ['type' => 'list']], ['colors' => ['Red', 'Green']]);

        $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'colors', ['save_as' => 'index']), 1);

        expect($entry->augmentedValue(TestCase::FIR)->value())->toBe(1);
    });

    describe('with an assets source', function () {
        beforeEach(function () {
            $this->setUpAssets();
            $this->assetsField = ['type' => 'assets', 'container' => 'assets'];
            $this->paths = ['red.jpg', 'green.jpg', 'nested/blue.png'];
        });

        it('returns an asset', function (string $saveAs, mixed $saved) {
            $entry = $this->entryWithSiblingSource(['save_as' => $saveAs], $this->paths, $saved, $this->assetsField);

            $asset = $entry->augmentedValue(TestCase::FIR)->value();

            expect($asset)->toBeInstanceOf(AssetContract::class)
                ->and($asset->id())->toBe('assets::green.jpg')
                ->and($asset->url())->toBe('/assets/green.jpg');
        })->with([
            'asset id' => ['value', 'assets::green.jpg'],
            'legacy path' => ['value', 'green.jpg'],
            'index' => ['index', 1],
        ]);

        it('returns a list of assets for a multiple field', function () {
            $saved = ['assets::nested/blue.png', 'red.jpg', 'assets::deleted.jpg'];

            $entry = $this->entryWithSiblingSource(['multiple' => true], $this->paths, $saved, $this->assetsField);

            $assets = $entry->augmentedValue(TestCase::FIR)->value();

            expect($assets)->toBeArray()->toHaveCount(2)->each->toBeInstanceOf(AssetContract::class)
                ->and(assetIds($assets))->toBe(['assets::nested/blue.png', 'assets::red.jpg']);
        });

        it('returns nothing for empty or dangling values', function (array $config, mixed $saved, mixed $expected) {
            $entry = $this->entryWithSiblingSource($config, $this->paths, $saved, $this->assetsField);

            expect($this->fieldtype($entry)->augment($saved))->toBe($expected);
        })->with([
            'null' => [[], null, null],
            'deleted asset' => [[], 'assets::deleted.jpg', null],
            'null (multiple)' => [['multiple' => true], null, []],
            'empty list (multiple)' => [['multiple' => true], [], []],
        ]);

        it('returns assets for a global assets source', function () {
            $this->makeGlobalSet('brand', ['logos' => $this->assetsField], ['logos' => ['red.jpg', 'logo.svg']]);

            $entry = $this->entryWithGlobalSource($this->globalFirConfig('brand', 'logos'), 'assets::logo.svg');

            expect($entry->augmentedValue(TestCase::FIR)->value()->id())->toBe('assets::logo.svg');
        });

        it('makes the asset usable in templates without the fir tag', function () {
            $entry = $this->entryWithSiblingSource([], $this->paths, 'assets::green.jpg', $this->assetsField);

            expect($this->render('{{ fir_field:url }}|{{ fir_field }}{{ basename }}{{ /fir_field }}', $entry))->toBe('/assets/green.jpg|green.jpg');
        });
    });
});

// --- listings ---

describe('preProcessIndex', function () {
    it('shows the saved value for non-asset sources', function (array $config, mixed $saved, ?string $expected) {
        $entry = $this->entryWithSiblingSource($config, TestCase::OBJECT_ITEMS, $saved);

        expect($this->fieldtype($entry)->preProcessIndex($saved))->toBe($expected);
    })->with([
        'string' => [['save_as' => 'id'], 'b', 'b'],
        'index 0' => [['save_as' => 'index'], 0, '0'],
        'list' => [['save_as' => 'id', 'multiple' => true], ['c', 'a'], 'c, a'],
        'object' => [['save_as' => 'object'], ['id' => 'b', 'name' => 'Beta'], '{"id":"b","name":"Beta"}'],
        'null' => [['save_as' => 'id'], null, null],
        'empty string' => [['save_as' => 'id'], '', null],
        'empty list' => [['save_as' => 'id', 'multiple' => true], [], null],
    ]);

    it('shows basenames for assets sources', function (array $config, mixed $saved, ?string $expected) {
        $this->setUpAssets();

        $entry = $this->entryWithSiblingSource($config, ['red.jpg', 'green.jpg', 'nested/blue.png'], $saved, ['type' => 'assets', 'container' => 'assets']);

        expect($this->fieldtype($entry)->preProcessIndex($saved))->toBe($expected);
    })->with([
        'asset id' => [['save_as' => 'value'], 'assets::nested/blue.png', 'blue.png'],
        'legacy path' => [['save_as' => 'value'], 'nested/blue.png', 'blue.png'],
        'index' => [['save_as' => 'index'], 1, 'green.jpg'],
        'deleted asset falls back to the file name' => [['save_as' => 'value'], 'assets::nested/deleted.jpg', 'deleted.jpg'],
        'multiple' => [['save_as' => 'value', 'multiple' => true], ['assets::nested/blue.png', 'assets::red.jpg'], 'blue.png, red.jpg'],
        'multiple with a deleted asset' => [['save_as' => 'value', 'multiple' => true], ['assets::gone.jpg', 'assets::red.jpg'], 'gone.jpg, red.jpg'],
        'multiple indexes' => [['save_as' => 'index', 'multiple' => true], [2, 0], 'blue.png, red.jpg'],
        'null' => [['save_as' => 'value'], null, null],
    ]);
});

// --- preload ---

describe('preload', function () {
    it('only reports the source fieldtype for sibling sources', function () {
        // Sibling values come from the publish form, not from the meta.
        $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 1, ['type' => 'list']);

        expect($this->fieldtype($entry)->preload())->toBe([
            'source_fieldtype' => 'list',
            'source_value' => null,
            'error_message' => null,
            'assets' => [],
            'option_images' => [],
        ]);
    });

    it('reports a missing sibling source field without an error', function () {
        $entry = $this->entryWithSiblingSource(['source_field' => 'nope'], TestCase::LIST_ITEMS, null);

        expect($this->fieldtype($entry)->preload())->toMatchArray(['source_fieldtype' => null, 'source_value' => null, 'error_message' => null]);
    });

    it('includes the source value of a global source', function (array $firConfig) {
        $this->makeGlobalSet('settings', ['people' => ['type' => 'grid']], ['people' => TestCase::OBJECT_ITEMS]);

        $entry = $this->entryWithGlobalSource($this->firConfig($firConfig + ['source_type' => 'global', 'source_field' => 'people', 'save_as' => 'id']), 'b');

        expect($this->fieldtype($entry)->preload())->toBe([
            'source_fieldtype' => 'grid',
            'source_value' => TestCase::OBJECT_ITEMS,
            'error_message' => null,
            'assets' => [],
            'option_images' => [],
        ]);
    })->with([
        'source_global_set' => [['source_global_set' => 'settings']],
        'legacy source_global' => [['source_global' => 'settings']],
    ]);

    it('reports a missing global set', function () {
        $entry = $this->entryWithGlobalSource($this->globalFirConfig('gone', 'people'), null);

        expect($this->fieldtype($entry)->preload())->toMatchArray([
            'source_fieldtype' => null,
            'source_value' => null,
            'error_message' => 'Global set "gone" not found.',
        ]);
    });

    it('reports a field that does not exist in the global set', function () {
        $this->makeGlobalSet('settings', ['people' => ['type' => 'grid']], ['people' => TestCase::OBJECT_ITEMS]);

        $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'nope'), null);

        expect($this->fieldtype($entry)->preload())->toMatchArray([
            'source_value' => null,
            'error_message' => 'Field "nope" not found in global set "settings".',
        ]);
    });

    it('treats an existing but empty global source field as having no items, not as an error', function () {
        $this->makeGlobalSet('settings', ['empty' => ['type' => 'list']], ['empty' => []]);

        $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'empty'), null);

        expect($this->fieldtype($entry)->preload())->toMatchArray([
            'source_value' => [],
            'error_message' => null,
        ]);
    });

    it('uses the global values of the site of the entry', function () {
        $this->setUpTwoSites();

        $this->makeGlobalSet('settings', ['colors' => ['type' => 'list']], [
            'en' => ['colors' => ['Red', 'Green']],
            'de' => ['colors' => ['Rot', 'Grün']],
        ], localized: true);

        $this->makeCollection([TestCase::FIR => $this->globalFirConfig('settings', 'colors', ['save_as' => 'index'])]);

        $english = $this->makeEntry([TestCase::FIR => 1], site: 'en');
        $german = $this->makeEntry([TestCase::FIR => 1], site: 'de');

        // The current site must not matter: in the control panel it is the site of the CP url.
        Site::setCurrent('en');

        expect($this->fieldtype($english)->preload()['source_value'])->toBe(['Red', 'Green'])
            ->and($this->fieldtype($german)->preload()['source_value'])->toBe(['Rot', 'Grün'])
            ->and($this->fieldtype($german)->resolver()->resolve(1))->toBe('Grün')
            ->and($this->fieldtype($english)->resolver()->resolve(1))->toBe('Green');
    });

    it('uses the selected site when the field has no parent', function () {
        $this->setUpTwoSites();

        $this->makeGlobalSet('settings', ['colors' => ['type' => 'list']], [
            'en' => ['colors' => ['Red']],
            'de' => ['colors' => ['Rot']],
        ], localized: true);

        $fieldtype = $this->looseFieldtype(['source_type' => 'global', 'source_global_set' => 'settings', 'source_field' => 'colors']);

        Site::setSelected('de');
        expect($fieldtype->preload()['source_value'])->toBe(['Rot']);

        Site::setSelected('en');
        expect($fieldtype->preload()['source_value'])->toBe(['Red']);
    });

    describe('with assets', function () {
        beforeEach(function () {
            $this->setUpAssets();
            $this->assetsField = ['type' => 'assets', 'container' => 'assets'];
        });

        it('includes asset data for a sibling assets source', function () {
            $entry = $this->entryWithSiblingSource([], ['red.jpg', 'manual.pdf', 'deleted.jpg'], 'assets::red.jpg', $this->assetsField);

            $meta = $this->fieldtype($entry)->preload();

            expect($meta)->toMatchArray(['source_fieldtype' => 'assets', 'source_value' => null, 'error_message' => null, 'option_images' => []])
                ->and(array_keys($meta['assets']))->toBe(['assets::red.jpg', 'assets::manual.pdf', 'assets::deleted.jpg'])
                ->and($meta['assets']['assets::red.jpg'])->toMatchArray([
                    'id' => 'assets::red.jpg',
                    'basename' => 'red.jpg',
                    'url' => '/assets/red.jpg',
                    'is_image' => true,
                    'thumbnail' => cp_route('assets.thumbnails.show', ['encoded_asset' => base64_encode('assets::red.jpg'), 'size' => 'small']),
                ])
                ->and($meta['assets']['assets::manual.pdf'])->toMatchArray(['basename' => 'manual.pdf', 'is_image' => false, 'thumbnail' => null])
                ->and($meta['assets']['assets::deleted.jpg'])->toBe(['id' => 'assets::deleted.jpg', 'invalid' => true, 'basename' => 'deleted.jpg']);
        });

        it('includes ids as source value and asset data for a global assets source', function () {
            $this->makeGlobalSet('brand', ['logos' => $this->assetsField], ['logos' => ['nested/blue.png', 'logo.svg']]);

            $entry = $this->entryWithGlobalSource($this->globalFirConfig('brand', 'logos'), null);

            $meta = $this->fieldtype($entry)->preload();

            expect($meta['source_fieldtype'])->toBe('assets')
                ->and($meta['source_value'])->toBe(['assets::nested/blue.png', 'assets::logo.svg'])
                ->and($meta['option_images'])->toBe([])
                ->and(array_keys($meta['assets']))->toBe(['assets::nested/blue.png', 'assets::logo.svg'])
                ->and($meta['assets']['assets::nested/blue.png'])->toMatchArray(['basename' => 'blue.png', 'url' => '/assets/nested/blue.png', 'is_image' => true])
                ->and($meta['assets']['assets::logo.svg'])->toMatchArray(['is_svg' => true, 'thumbnail' => '/assets/logo.svg']);
        });

        it('maps option images of a global grid source', function () {
            $rows = [
                ['id' => 'a', 'name' => 'Alpha', 'image' => ['red.jpg']],
                ['id' => 'b', 'name' => 'Beta'],
                ['id' => 'c', 'name' => 'Gamma', 'image' => 'nested/blue.png'],
                ['id' => 'd', 'name' => 'Delta', 'image' => ['assets::green.jpg', 'red.jpg']],
                ['id' => 'e', 'name' => 'Epsilon', 'image' => []],
            ];

            $this->makeGlobalSet('team', ['people' => [
                'type' => 'grid',
                'fields' => [
                    ['handle' => 'name', 'field' => ['type' => 'text']],
                    ['handle' => 'image', 'field' => $this->assetsField],
                ],
            ]], ['people' => $rows]);

            $entry = $this->entryWithGlobalSource($this->globalFirConfig('team', 'people', ['save_as' => 'id', 'option_image_source' => 'image']), 'a');

            $meta = $this->fieldtype($entry)->preload();

            expect($meta['source_value'])->toBe($rows)
                ->and($meta['option_images'])->toBe([
                    0 => 'assets::red.jpg',
                    1 => null,
                    2 => 'assets::nested/blue.png',
                    3 => 'assets::green.jpg',
                    4 => null,
                ])
                ->and(array_keys($meta['assets']))->toBe(['assets::red.jpg', 'assets::nested/blue.png', 'assets::green.jpg'])
                ->and($meta['assets']['assets::nested/blue.png'])->toMatchArray(['basename' => 'blue.png', 'is_image' => true]);
        });

        it('uses the container of the nested assets field for option images', function () {
            $this->setUpAssets('documents');

            $this->makeGlobalSet('team', ['people' => [
                'type' => 'grid',
                'fields' => [['handle' => 'image', 'field' => ['type' => 'assets', 'container' => 'documents']]],
            ]], ['people' => [['id' => 'a', 'image' => ['red.jpg']]]]);

            $entry = $this->entryWithGlobalSource($this->globalFirConfig('team', 'people', ['save_as' => 'id', 'option_image_source' => 'image']), null);

            expect($this->fieldtype($entry)->preload()['option_images'])->toBe(['documents::red.jpg']);
        });

        it('has no option images without an option image source', function () {
            $this->makeGlobalSet('team', ['people' => ['type' => 'grid']], ['people' => [['id' => 'a', 'image' => ['red.jpg']]]]);

            $entry = $this->entryWithGlobalSource($this->globalFirConfig('team', 'people', ['save_as' => 'id']), null);

            expect($this->fieldtype($entry)->preload())->toMatchArray(['option_images' => [], 'assets' => []]);
        });
    });
});

// --- config ---

describe('config fields', function () {
    it('exposes all options with their defaults', function () {
        $this->makeGlobalSet('settings', [], []);

        $fields = $this->looseFieldtype()->configFields()->all();

        $summary = $fields->map(fn ($field) => ['type' => $field->type(), 'default' => $field->get('default')])->all();

        expect($summary)->toBe([
            'source_type' => ['type' => 'button_group', 'default' => 'sibling_or_ancestor'],
            'source_global_set' => ['type' => 'select', 'default' => null],
            'source_field' => ['type' => 'text', 'default' => null],
            'option_label_source' => ['type' => 'text', 'default' => null],
            'option_image_source' => ['type' => 'text', 'default' => null],
            'save_as' => ['type' => 'select', 'default' => null],
            'object_key' => ['type' => 'text', 'default' => null],
            'multiple' => ['type' => 'toggle', 'default' => false],
            'max_items' => ['type' => 'integer', 'default' => null],
            'input_type' => ['type' => 'select', 'default' => 'select'],
            'inline' => ['type' => 'toggle', 'default' => false],
            'columns' => ['type' => 'integer', 'default' => 4],
            'aspect_ratio' => ['type' => 'select', 'default' => '4/3'],
            'show_labels' => ['type' => 'toggle', 'default' => true],
        ]);
    });

    it('offers the expected choices', function () {
        $this->makeGlobalSet('settings', [], []);
        $this->makeGlobalSet('brand', [], []);

        $fields = $this->looseFieldtype()->configFields()->all();

        $options = fn (string $handle) => array_keys($fields[$handle]->get('options'));

        expect($options('source_type'))->toBe(['sibling_or_ancestor', 'global'])
            ->and($options('save_as'))->toBe(['key', 'value', 'index', 'id', 'object_key', 'object'])
            ->and($options('input_type'))->toBe(['select', 'radio', 'button_group', 'image_grid'])
            ->and($options('aspect_ratio'))->toBe(['1/1', '4/3', '3/2', '16/9', '3/4'])
            ->and($fields['source_global_set']->get('options'))->toEqualCanonicalizing(['settings' => 'Settings', 'brand' => 'Brand']);
    });

    it('hides the image grid input type on Statamic versions before 6.44', function (string $version) {
        // AddonTestCase already mocks the version; swap in our own.
        \Facades\Statamic\Version::swap(new class($version) { public function __construct(private string $v) {} public function get() { return $this->v; } });
        \Statamic\Facades\Blink::flush(); // config fields are cached per request

        $field = $this->looseFieldtype()->configFields()->all()['input_type'];

        $fields = $this->looseFieldtype()->configFields()->all();

        expect(array_keys($field->get('options')))->toBe(['select', 'radio', 'button_group'])
            ->and($field->get('instructions'))->toContain('requires Statamic 6.44.0 or newer')
            ->and($fields['columns']->get('visibility'))->toBe('hidden')
            ->and($fields['aspect_ratio']->get('visibility'))->toBe('hidden')
            ->and($fields['show_labels']->get('visibility'))->toBe('hidden');
    })->with(['6.0.0', '6.20.3', '6.43.9']);

    it('offers the image grid input type from Statamic 6.44', function (string $version) {
        // AddonTestCase already mocks the version; swap in our own.
        \Facades\Statamic\Version::swap(new class($version) { public function __construct(private string $v) {} public function get() { return $this->v; } });
        \Statamic\Facades\Blink::flush(); // config fields are cached per request

        $options = $this->looseFieldtype()->configFields()->all()['input_type']->get('options');

        expect(array_keys($options))->toContain('image_grid');
    })->with(['6.44.0', '6.44.1', '6.50.0', '7.0.0']);

    it('decides image grid support from the Statamic version string', function (?string $version, bool $expected) {
        expect(FieldItemRelationshipFieldtype::supportsImageGrid($version))->toBe($expected);
    })->with([
        ['6.0.0', false],
        ['6.43.2', false],
        ['6.44.0', true],
        ['v6.50.1', true],
        ['7.0.0', true],
        ['dev-main', true],
        ['6.x-dev', true],
    ]);

    it('only shows dependent options when they apply', function () {
        $fields = $this->looseFieldtype()->configFields()->all();

        expect($fields['source_global_set']->get('if'))->toBe(['source_type' => 'global'])
            ->and($fields['object_key']->get('if'))->toBe(['save_as' => 'contains object'])
            ->and($fields['max_items']->get('if'))->toBe(['multiple' => true])
            ->and($fields['max_items']->get('min'))->toBe(1)
            ->and($fields['inline']->get('if'))->toBe(['input_type' => 'equals radio'])
            ->and($fields['columns']->get('if'))->toBe(['input_type' => 'equals image_grid'])
            ->and($fields['aspect_ratio']->get('if'))->toBe(['input_type' => 'equals image_grid'])
            ->and($fields['show_labels']->get('if'))->toBe(['input_type' => 'equals image_grid']);
    });
});
