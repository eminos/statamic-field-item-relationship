<?php

use Eminos\StatamicFieldItemRelationship\Support\SourceResolver;
use Eminos\StatamicFieldItemRelationship\Tests\TestCase;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Site;
use Statamic\Fields\Value;

/*
 * SourceResolver: where the source field lives, what it holds, and which
 * source item(s) a saved value refers to.
 */

// --- locating the source ---

describe('sibling source', function () {
    it('finds the source field on the blueprint of the parent', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 1, ['type' => 'list']);

        $resolver = $this->resolver($entry);

        expect($resolver->sourceType())->toBe(SourceResolver::SOURCE_SIBLING)
            ->and($resolver->sourceHandle())->toBe(TestCase::SOURCE)
            ->and($resolver->sourceField()->handle())->toBe(TestCase::SOURCE)
            ->and($resolver->sourceFieldtype())->toBe('list')
            ->and($resolver->isAssetsSource())->toBeFalse()
            ->and($resolver->rawValue())->toBe(TestCase::LIST_ITEMS)
            ->and($resolver->normalizedValue())->toBe(TestCase::LIST_ITEMS);
    });

    it('defaults to a sibling source when no source type is configured', function () {
        expect((new SourceResolver(['source_field' => 'x']))->sourceType())->toBe(SourceResolver::SOURCE_SIBLING);
    });

    it('returns nothing when the source field does not exist', function () {
        $entry = $this->entryWithSiblingSource(['source_field' => 'nope', 'save_as' => 'index'], TestCase::LIST_ITEMS, 1);

        $resolver = $this->resolver($entry);

        expect($resolver->sourceField())->toBeNull()
            ->and($resolver->sourceFieldtype())->toBeNull()
            ->and($resolver->rawValue())->toBeNull()
            ->and($resolver->resolve(1))->toBeNull();
    });

    it('returns nothing when no source field is configured', function () {
        $entry = $this->entryWithSiblingSource(['source_field' => null, 'save_as' => 'index'], TestCase::LIST_ITEMS, 1);

        expect($this->resolver($entry)->sourceField())->toBeNull()
            ->and($this->resolver($entry)->rawValue())->toBeNull();
    });

    it('reads sibling values from a given context instead of the parent', function (Closure $context) {
        $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 1);

        $context = $context(['From context 1', 'From context 2']);

        expect($this->resolver($entry)->rawValue($context))->toBe(['From context 1', 'From context 2'])
            ->and($this->resolver($entry)->resolve(1, $context))->toBe('From context 2');
    })->with([
        'plain array' => [fn ($items) => [TestCase::SOURCE => $items]],
        'array of Value objects' => [fn ($items) => [TestCase::SOURCE => new Value($items, TestCase::SOURCE)]],
        'Antlers context' => [fn ($items) => new \Statamic\Tags\Context([TestCase::SOURCE => new Value($items, TestCase::SOURCE)])],
    ]);

    it('works without a parent when a context is given', function () {
        $resolver = new SourceResolver($this->firConfig(['save_as' => 'key']));

        expect($resolver->rawValue())->toBeNull()
            ->and($resolver->sourceField())->toBeNull()
            ->and($resolver->resolve('lg', [TestCase::SOURCE => TestCase::KEYED_ITEMS]))->toBe('Large');
    });
});

describe('global source', function () {
    beforeEach(function () {
        $this->makeGlobalSet('settings', ['colors' => ['type' => 'list']], ['colors' => ['Red', 'Green', 'Blue']]);
    });

    it('finds the source field in the global set', function () {
        $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'colors', ['save_as' => 'index']), 2);

        $resolver = $this->resolver($entry);

        expect($resolver->sourceType())->toBe(SourceResolver::SOURCE_GLOBAL)
            ->and($resolver->globalSetHandle())->toBe('settings')
            ->and($resolver->globalSet()->handle())->toBe('settings')
            ->and($resolver->sourceFieldtype())->toBe('list')
            ->and($resolver->rawValue())->toBe(['Red', 'Green', 'Blue'])
            ->and($resolver->resolve(2))->toBe('Blue');
    });

    it('ignores the context for global sources', function () {
        $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'colors', ['save_as' => 'index']), 0);

        expect($this->resolver($entry)->resolve(0, ['colors' => ['Context colour']]))->toBe('Red');
    });

    it('accepts the legacy source_global config key', function () {
        $resolver = new SourceResolver($this->firConfig([
            'source_type' => 'global',
            'source_global' => 'settings',
            'source_field' => 'colors',
            'save_as' => 'index',
        ]));

        expect($resolver->globalSetHandle())->toBe('settings')
            ->and($resolver->resolve(1))->toBe('Green');
    });

    it('prefers source_global_set over the legacy key', function () {
        $resolver = new SourceResolver(['source_global_set' => 'settings', 'source_global' => 'old']);

        expect($resolver->globalSetHandle())->toBe('settings');
    });

    it('returns nothing when the global set does not exist', function (array $config) {
        $resolver = new SourceResolver($this->firConfig(array_merge(['source_type' => 'global', 'source_field' => 'colors', 'save_as' => 'index'], $config)));

        expect($resolver->globalSet())->toBeNull()
            ->and($resolver->globalVariables())->toBeNull()
            ->and($resolver->sourceField())->toBeNull()
            ->and($resolver->rawValue())->toBeNull()
            ->and($resolver->normalizedValue())->toBeNull()
            ->and($resolver->resolve(1))->toBeNull();
    })->with([
        'unknown handle' => [['source_global_set' => 'gone']],
        'no handle configured' => [[]],
    ]);

    it('returns nothing when the field is missing from the global set', function () {
        $resolver = new SourceResolver($this->globalFirConfig('settings', 'nope', ['save_as' => 'index']));

        expect($resolver->globalSet())->not->toBeNull()
            ->and($resolver->sourceField())->toBeNull()
            ->and($resolver->rawValue())->toBeNull()
            ->and($resolver->resolve(0))->toBeNull();
    });
});

describe('multisite global source', function () {
    beforeEach(function () {
        $this->setUpTwoSites();

        $this->makeGlobalSet('settings', ['colors' => ['type' => 'list']], [
            'en' => ['colors' => ['Red', 'Green']],
            'de' => ['colors' => ['Rot', 'Grün']],
        ], localized: true);

        $this->config = $this->globalFirConfig('settings', 'colors', ['save_as' => 'index']);
    });

    it('reads the values of the given site', function () {
        expect((new SourceResolver($this->config, null, 'en'))->rawValue())->toBe(['Red', 'Green'])
            ->and((new SourceResolver($this->config, null, 'de'))->rawValue())->toBe(['Rot', 'Grün'])
            ->and((new SourceResolver($this->config, null, 'de'))->resolve(1))->toBe('Grün')
            ->and((new SourceResolver($this->config, null, 'de'))->globalVariables()->locale())->toBe('de');
    });

    it('falls back to the current site when no site is given', function () {
        Site::setCurrent('de');
        expect((new SourceResolver($this->config))->rawValue())->toBe(['Rot', 'Grün']);

        Site::setCurrent('en');
        expect((new SourceResolver($this->config))->rawValue())->toBe(['Red', 'Green']);
    });

    it('falls back to the default site when the global set is not available in the site', function () {
        $this->makeGlobalSet('english_only', ['colors' => ['type' => 'list']], ['en' => ['colors' => ['Only English']]], localized: true);

        $resolver = new SourceResolver($this->globalFirConfig('english_only', 'colors', ['save_as' => 'index']), null, 'de');

        expect($resolver->rawValue())->toBe(['Only English']);
    });
});

// --- resolving saved values ---

describe('resolving non-asset sources', function () {
    it('resolves every save_as variant', function (array $config, mixed $source, mixed $saved, mixed $expected) {
        $entry = $this->entryWithSiblingSource($config, $source, $saved);

        expect($this->resolver($entry)->resolve($saved))->toBe($expected);
    })->with([
        'list / value' => [['save_as' => 'value'], TestCase::LIST_ITEMS, 'Item 2', 'Item 2'],
        'list / value that is no longer in the source' => [['save_as' => 'value'], TestCase::LIST_ITEMS, 'Removed', 'Removed'],
        'list / index' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 2, 'Item 3'],
        'list / index 0' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 0, 'Item 1'],
        'list / index as numeric string' => [['save_as' => 'index'], TestCase::LIST_ITEMS, '1', 'Item 2'],
        'list / index out of range' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 7, null],
        'list / key' => [['save_as' => 'key'], TestCase::LIST_ITEMS, 1, 'Item 2'],
        'grid / index' => [['save_as' => 'index'], TestCase::OBJECT_ITEMS, 1, TestCase::OBJECT_ITEMS[1]],
        'grid / id' => [['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'c', TestCase::OBJECT_ITEMS[2]],
        'grid / unknown id' => [['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'zzz', null],
        'grid / object_key' => [['save_as' => 'object_key', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, 'beta', TestCase::OBJECT_ITEMS[1]],
        'grid / nested object_key' => [['save_as' => 'object_key', 'object_key' => 'meta.deep.label'], TestCase::OBJECT_ITEMS, 'Deep C', TestCase::OBJECT_ITEMS[2]],
        'grid / unknown object_key value' => [['save_as' => 'object_key', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, 'delta', null],
        'grid / object is refreshed from the source' => [['save_as' => 'object', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, ['slug' => 'alpha', 'name' => 'Stale'], TestCase::OBJECT_ITEMS[0]],
        'grid / object that was removed keeps the saved copy' => [['save_as' => 'object', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, ['slug' => 'delta', 'name' => 'Delta'], ['slug' => 'delta', 'name' => 'Delta']],
        'grid / object without object_key returns the saved copy' => [['save_as' => 'object'], TestCase::OBJECT_ITEMS, ['slug' => 'alpha', 'name' => 'Stale'], ['slug' => 'alpha', 'name' => 'Stale']],
        'object / key' => [['save_as' => 'key'], TestCase::KEYED_ITEMS, 'lg', 'Large'],
        'object / unknown key' => [['save_as' => 'key'], TestCase::KEYED_ITEMS, 'xl', null],
        'object / value' => [['save_as' => 'value'], TestCase::KEYED_ITEMS, 'Medium', 'Medium'],
        'no save_as configured' => [['save_as' => null], TestCase::LIST_ITEMS, 'Item 2', null],
        'null' => [['save_as' => 'index'], TestCase::LIST_ITEMS, null, null],
        'empty string' => [['save_as' => 'index'], TestCase::LIST_ITEMS, '', null],
        'scalar source' => [['save_as' => 'index'], 'not a list', 0, null],
    ]);

    it('matches replicator style _id keys for save_as id', function () {
        $sets = [['_id' => 'set-1', 'type' => 'text', 'text' => 'One'], ['_id' => 'set-2', 'type' => 'text', 'text' => 'Two']];

        $entry = $this->entryWithSiblingSource(['save_as' => 'id'], $sets, 'set-2');

        expect($this->resolver($entry)->resolve('set-2'))->toBe($sets[1]);
    });

    it('unwraps a list saved in a single field', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, [2, 0]);

        expect($this->resolver($entry)->resolve([2, 0]))->toBe('Item 3')
            ->and($this->resolver($entry)->resolve([]))->toBeNull();
    });

    it('returns a list for multiple fields', function (array $config, mixed $source, mixed $saved, array $expected) {
        $entry = $this->entryWithSiblingSource(array_merge($config, ['multiple' => true]), $source, $saved);

        expect($this->resolver($entry)->resolve($saved))->toBe($expected);
    })->with([
        'values' => [['save_as' => 'value'], TestCase::LIST_ITEMS, ['Item 3', 'Item 1'], ['Item 3', 'Item 1']],
        'indexes keep the saved order' => [['save_as' => 'index'], TestCase::LIST_ITEMS, [2, 0], ['Item 3', 'Item 1']],
        'keys' => [['save_as' => 'key'], TestCase::KEYED_ITEMS, ['lg', 'sm'], ['Large', 'Small']],
        'ids, dropping missing items' => [['save_as' => 'id'], TestCase::OBJECT_ITEMS, ['b', 'gone', 'a'], [TestCase::OBJECT_ITEMS[1], TestCase::OBJECT_ITEMS[0]]],
        'object keys' => [['save_as' => 'object_key', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, ['gamma'], [TestCase::OBJECT_ITEMS[2]]],
        'objects' => [['save_as' => 'object', 'object_key' => 'id'], TestCase::OBJECT_ITEMS, [['id' => 'c'], ['id' => 'a']], [TestCase::OBJECT_ITEMS[2], TestCase::OBJECT_ITEMS[0]]],
        'a single object saved before the field became multiple' => [['save_as' => 'object', 'object_key' => 'id'], TestCase::OBJECT_ITEMS, ['id' => 'b', 'name' => 'Stale'], [TestCase::OBJECT_ITEMS[1]]],
        'a scalar saved before the field became multiple' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 1, ['Item 2']],
        'index 0 as scalar' => [['save_as' => 'index'], TestCase::LIST_ITEMS, 0, ['Item 1']],
        'null' => [['save_as' => 'index'], TestCase::LIST_ITEMS, null, []],
        'empty string' => [['save_as' => 'index'], TestCase::LIST_ITEMS, '', []],
        'empty list' => [['save_as' => 'index'], TestCase::LIST_ITEMS, [], []],
    ]);
});

// --- assets ---

describe('assets source', function () {
    beforeEach(function () {
        $this->setUpAssets();
        $this->assetsField = ['type' => 'assets', 'container' => 'assets'];
        $this->paths = ['red.jpg', 'green.jpg', 'nested/blue.png'];
        $this->ids = ['assets::red.jpg', 'assets::green.jpg', 'assets::nested/blue.png'];
    });

    it('normalizes asset paths to asset ids', function () {
        $entry = $this->entryWithSiblingSource([], $this->paths, null, $this->assetsField);

        $resolver = $this->resolver($entry);

        expect($resolver->isAssetsSource())->toBeTrue()
            ->and($resolver->rawValue())->toBe($this->paths)
            ->and($resolver->normalizedValue())->toBe($this->ids);
    });

    it('yields identical ids for sibling and global sources', function () {
        $this->makeGlobalSet('brand', ['images' => $this->assetsField], ['images' => $this->paths]);

        $sibling = $this->resolver($this->entryWithSiblingSource([], $this->paths, null, $this->assetsField));
        $global = new SourceResolver($this->globalFirConfig('brand', 'images'));

        expect($global->isAssetsSource())->toBeTrue()
            ->and($global->normalizedValue())->toBe($this->ids)
            ->and($global->normalizedValue())->toBe($sibling->normalizedValue());
    });

    it('normalizes a single asset (max_files: 1) and empty values to a list', function (mixed $source, array $expected) {
        $entry = $this->entryWithSiblingSource([], $source, null, $this->assetsField + ['max_files' => 1]);

        expect($this->resolver($entry)->normalizedValue())->toBe($expected);
    })->with([
        'single path' => ['red.jpg', ['assets::red.jpg']],
        'null' => [null, []],
        'empty string' => ['', []],
        'empty list' => [[], []],
    ]);

    it('converts ids, paths and assets to asset ids', function () {
        $resolver = $this->resolver($this->entryWithSiblingSource([], $this->paths, null, $this->assetsField));

        expect($resolver->assetId('red.jpg'))->toBe('assets::red.jpg')
            ->and($resolver->assetId('other::red.jpg'))->toBe('other::red.jpg')
            ->and($resolver->assetId(Asset::find('assets::nested/blue.png')))->toBe('assets::nested/blue.png')
            ->and($resolver->assetId(''))->toBeNull()
            ->and($resolver->assetId(null))->toBeNull()
            ->and($resolver->assetId(['red.jpg']))->toBeNull()
            ->and($resolver->assetIds(['red.jpg', null, 'assets::green.jpg', '']))->toBe(['assets::red.jpg', 'assets::green.jpg']);
    });

    it('uses the container of the source field when there are several', function () {
        $this->setUpAssets('documents');

        $entry = $this->entryWithSiblingSource([], ['manual.pdf'], null, ['type' => 'assets', 'container' => 'documents']);

        expect($this->resolver($entry)->normalizedValue())->toBe(['documents::manual.pdf']);
    });

    it('falls back to the only container when the source field does not name one', function () {
        $entry = $this->entryWithSiblingSource([], ['red.jpg'], null, ['type' => 'assets']);

        expect($this->resolver($entry)->normalizedValue())->toBe(['assets::red.jpg']);

        // With a second container the path is ambiguous.
        AssetContainer::make('documents')->disk('fir_assets')->save();

        expect($this->resolver($entry)->normalizedValue())->toBe([]);
    });

    it('resolves a saved value to an asset', function (string $saveAs, mixed $saved, ?string $expectedId) {
        $entry = $this->entryWithSiblingSource(['save_as' => $saveAs], $this->paths, $saved, $this->assetsField);

        $asset = $this->resolver($entry)->resolve($saved);

        if ($expectedId === null) {
            expect($asset)->toBeNull();

            return;
        }

        expect($asset)->toBeInstanceOf(AssetContract::class)
            ->and($asset->id())->toBe($expectedId);
    })->with([
        'value: asset id' => ['value', 'assets::green.jpg', 'assets::green.jpg'],
        'value: legacy path' => ['value', 'green.jpg', 'assets::green.jpg'],
        'value: nested legacy path' => ['value', 'nested/blue.png', 'assets::nested/blue.png'],
        'value: deleted asset' => ['value', 'assets::deleted.jpg', null],
        'index' => ['index', 2, 'assets::nested/blue.png'],
        'index out of range' => ['index', 5, null],
        'null' => ['value', null, null],
    ]);

    it('resolves multiple values to a list of assets', function (string $saveAs, array $saved, array $expectedIds) {
        $entry = $this->entryWithSiblingSource(['save_as' => $saveAs, 'multiple' => true], $this->paths, $saved, $this->assetsField);

        $assets = $this->resolver($entry)->resolve($saved);

        expect($assets)->toBeArray()->each->toBeInstanceOf(AssetContract::class)
            ->and(assetIds($assets))->toBe($expectedIds);
    })->with([
        'ids' => ['value', ['assets::nested/blue.png', 'assets::red.jpg'], ['assets::nested/blue.png', 'assets::red.jpg']],
        'mixed ids and legacy paths' => ['value', ['green.jpg', 'assets::red.jpg'], ['assets::green.jpg', 'assets::red.jpg']],
        'deleted assets are dropped' => ['value', ['assets::deleted.jpg', 'assets::red.jpg'], ['assets::red.jpg']],
        'indexes' => ['index', [1, 0], ['assets::green.jpg', 'assets::red.jpg']],
        'nothing' => ['value', [], []],
    ]);

    it('resolves assets from a global source', function () {
        $this->makeGlobalSet('brand', ['images' => $this->assetsField], ['images' => $this->paths]);

        $resolver = new SourceResolver($this->globalFirConfig('brand', 'images', ['save_as' => 'index']));

        expect($resolver->resolve(1)->id())->toBe('assets::green.jpg');
    });

    it('builds lightweight asset data for the control panel', function () {
        $data = (new SourceResolver([]))->assetData(['assets::red.jpg', 'assets::logo.svg', 'assets::manual.pdf', 'assets::nested/gone.jpg']);

        expect(array_keys($data))->toBe(['assets::red.jpg', 'assets::logo.svg', 'assets::manual.pdf', 'assets::nested/gone.jpg']);

        expect($data['assets::red.jpg'])->toBe([
            'id' => 'assets::red.jpg',
            'basename' => 'red.jpg',
            'url' => '/assets/red.jpg',
            'extension' => 'jpg',
            'is_image' => true,
            'is_svg' => false,
            'alt' => null,
            'thumbnail' => cp_route('assets.thumbnails.show', ['encoded_asset' => base64_encode('assets::red.jpg'), 'size' => 'small']),
        ]);

        expect($data['assets::red.jpg']['thumbnail'])->toContain('/cp/thumbnails/'.base64_encode('assets::red.jpg'));

        // SVGs are shown as they are, other files have no thumbnail.
        expect($data['assets::logo.svg'])->toMatchArray(['is_svg' => true, 'thumbnail' => '/assets/logo.svg'])
            ->and($data['assets::manual.pdf'])->toMatchArray(['is_image' => false, 'is_svg' => false, 'thumbnail' => null, 'url' => '/assets/manual.pdf'])
            ->and($data['assets::nested/gone.jpg'])->toBe(['id' => 'assets::nested/gone.jpg', 'invalid' => true, 'basename' => 'gone.jpg']);
    });

    it('includes the alt text in the asset data', function () {
        Asset::find('assets::red.jpg')->set('alt', 'A red square')->save();

        expect(SourceResolver::assetPayload(Asset::find('assets::red.jpg'))['alt'])->toBe('A red square');
    });
});
