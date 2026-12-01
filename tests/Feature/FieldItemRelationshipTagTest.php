<?php

use Eminos\StatamicFieldItemRelationship\Tests\TestCase;
use Statamic\Facades\Site;

/*
 * The {{ fir }} tag. Templates are rendered as real view files, see TestCase::render().
 */

// --- save_as variants (sibling source) ---

it('returns the value for save_as value', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'value'], TestCase::LIST_ITEMS, 'Item 2');

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Item 2');
});

it('returns the item at index for save_as index', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 1);

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Item 2');
});

it('returns the first item when index is 0', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 0);

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Item 1');
});

it('returns the item at key for save_as key', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'key'], TestCase::LIST_ITEMS, 2);

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Item 3');
});

it('returns the item at a string key for save_as key on an object source', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'key'], TestCase::KEYED_ITEMS, 'md');

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Medium');
});

it('returns the object by id for save_as id', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'b');

    expect($this->render('{{ fir:fir_field:name }}', $entry))->toBe('Beta');
});

it('returns the object by object_key for save_as object_key', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'object_key', 'object_key' => 'slug'], TestCase::OBJECT_ITEMS, 'alpha');

    expect($this->render('{{ fir:fir_field:name }}', $entry))->toBe('Alpha');
});

it('returns the full object for save_as object', function () {
    $entry = $this->entryWithSiblingSource(
        ['save_as' => 'object', 'object_key' => 'slug'],
        TestCase::OBJECT_ITEMS,
        ['id' => 'b', 'slug' => 'beta', 'name' => 'Beta'],
    );

    expect($this->render('{{ fir:fir_field:name }}', $entry))->toBe('Beta');
});

it('returns the current source object for save_as object when the saved copy is stale', function () {
    $entry = $this->entryWithSiblingSource(
        ['save_as' => 'object', 'object_key' => 'slug'],
        TestCase::OBJECT_ITEMS,
        ['id' => 'b', 'slug' => 'beta', 'name' => 'Old name'],
    );

    expect($this->render('{{ fir:fir_field:name }}', $entry))->toBe('Beta');
});

// --- empty / unknown ---

it('returns empty string when value is null', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'value'], TestCase::LIST_ITEMS, null);

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('');
});

it('renders nothing for empty values', function (mixed $saved, array $config) {
    $entry = $this->entryWithSiblingSource($config, TestCase::LIST_ITEMS, $saved);

    expect($this->render('[{{ fir:fir_field }}{{ value }}{{ /fir:fir_field }}]', $entry))->toBe('[]');
})->with([
    'empty string' => ['', ['save_as' => 'value']],
    'empty list (multiple)' => [[], ['save_as' => 'value', 'multiple' => true]],
]);

it('renders nothing when the saved value points at a missing item', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'index'], TestCase::LIST_ITEMS, 9);

    expect($this->render('[{{ fir:fir_field }}]', $entry))->toBe('[]');
});

it('renders nothing for unknown fields and global sets', function (string $template) {
    $entry = $this->entryWithSiblingSource(['save_as' => 'value'], TestCase::LIST_ITEMS, 'Item 2');

    expect($this->render("[{$template}]", $entry))->toBe('[]');
})->with([
    'unknown field' => '{{ fir:nope }}',
    'unknown field with path' => '{{ fir:nope:name }}',
    'unknown global via parameter' => '{{ fir field="nope:chosen" }}',
    'unknown global field via parameter' => '{{ fir field="nope:chosen" path="name" }}',
    'a field that is not a fir field' => '{{ fir:source_field }}',
    'no field at all' => '{{ fir }}',
]);

it('renders nothing for an unknown field of an existing global set', function () {
    $this->makeGlobalSet('settings', ['options' => ['type' => 'yaml']], ['options' => ['A']]);

    expect($this->render('[{{ fir:settings:nope:name }}{{ fir field="settings:nope" }}]'))->toBe('[]');
});

// --- path syntaxes ---

it('returns a nested value via path in tag syntax', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'a');

    expect($this->render('{{ fir:fir_field:slug }}', $entry))->toBe('alpha');
});

it('returns a nested value using field and path parameters', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'c');

    expect($this->render('{{ fir field="fir_field" path="name" }}', $entry))->toBe('Gamma');
});

it('supports deep paths in every syntax', function (string $template) {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'b');

    expect($this->render($template, $entry))->toBe('Deep B');
})->with([
    'dots' => '{{ fir:fir_field:meta.deep.label }}',
    'colons (field:path:path, not a global set)' => '{{ fir:fir_field:meta:deep }}{{ label }}{{ /fir:fir_field:meta:deep }}',
    'colons, four parts' => '{{ fir:fir_field:meta:deep:label }}',
    'path parameter' => '{{ fir field="fir_field" path="meta.deep.label" }}',
    'path parameter on wildcard' => '{{ fir:fir_field path="meta.deep.label" }}',
]);

it('exposes object items as a tag pair', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'c');

    expect($this->render('{{ fir:fir_field }}{{ slug }}/{{ name }}{{ /fir:fir_field }}', $entry))->toBe('gamma/Gamma');
});

// --- multiple ---

it('loops over the items of a multiple field', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id', 'multiple' => true], TestCase::OBJECT_ITEMS, ['c', 'a']);

    expect($this->render('{{ fir:fir_field }}{{ name }},{{ /fir:fir_field }}', $entry))->toBe('Gamma,Alpha,');
});

it('skips missing items of a multiple field', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'id', 'multiple' => true], TestCase::OBJECT_ITEMS, ['c', 'gone', 'a']);

    expect($this->render('{{ fir:fir_field }}{{ name }},{{ /fir:fir_field }}', $entry))->toBe('Gamma,Alpha,');
});

it('returns a list of extracted values for a path on a multiple field', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'index', 'multiple' => true], TestCase::OBJECT_ITEMS, [0, 2]);

    expect($this->render('{{ fir:fir_field:name }}{{ value }}+{{ /fir:fir_field:name }}', $entry))->toBe('Alpha+Gamma+');
});

it('treats a scalar saved in a multiple field as a single selection', function () {
    $entry = $this->entryWithSiblingSource(['save_as' => 'value', 'multiple' => true], TestCase::LIST_ITEMS, 'Item 3');

    expect($this->render('{{ fir:fir_field }}{{ value }},{{ /fir:fir_field }}', $entry))->toBe('Item 3,');
});

// --- global source ---

it('resolves value from a global set source', function () {
    $this->makeGlobalSet('my_globals', ['source_list' => ['type' => 'yaml']], [
        'source_list' => ['Global Item 1', 'Global Item 2', 'Global Item 3'],
    ]);

    // Legacy config key `source_global`.
    $entry = $this->entryWithGlobalSource($this->firConfig([
        'source_type' => 'global',
        'source_global' => 'my_globals',
        'source_field' => 'source_list',
        'save_as' => 'value',
    ]), 'Global Item 2');

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('Global Item 2');
});

it('resolves index from a global set source', function () {
    $this->makeGlobalSet('test_globals', ['items' => ['type' => 'yaml']], ['items' => ['First', 'Second', 'Third']]);

    $entry = $this->entryWithGlobalSource($this->firConfig([
        'source_type' => 'global',
        'source_global' => 'test_globals',
        'source_field' => 'items',
        'save_as' => 'index',
    ]), 0);

    expect($this->render('{{ fir:fir_field }}', $entry))->toBe('First');
});

it('resolves a global source configured with source_global_set', function () {
    $this->makeGlobalSet('settings', ['people' => ['type' => 'yaml']], ['people' => TestCase::OBJECT_ITEMS]);

    $entry = $this->entryWithGlobalSource($this->globalFirConfig('settings', 'people', ['save_as' => 'id']), 'c');

    expect($this->render('{{ fir:fir_field:name }}|{{ fir:fir_field }}{{ slug }}{{ /fir:fir_field }}', $entry))->toBe('Gamma|gamma');
});

it('renders nothing when the configured global set does not exist', function () {
    $entry = $this->entryWithGlobalSource($this->globalFirConfig('gone', 'people', ['save_as' => 'index']), 1);

    expect($this->render('[{{ fir:fir_field }}]', $entry))->toBe('[]');
});

// --- fir fields that live in a global set ---

function settingsWithChosenItem(TestCase $test, array $firConfig, mixed $saved): void
{
    $test->makeGlobalSet('config', [
        'items' => ['type' => 'yaml'],
        'selected_item' => $test->firConfig(array_merge(['source_field' => 'items'], $firConfig)),
    ], [
        'items' => [
            ['id' => 'x', 'slug' => 'x-item', 'label' => 'X Label', 'meta' => ['deep' => 'X Deep']],
            ['id' => 'y', 'slug' => 'y-item', 'label' => 'Y Label', 'meta' => ['deep' => 'Y Deep']],
        ],
        'selected_item' => $saved,
    ]);
}

it('resolves value from global via field parameter', function () {
    $this->makeGlobalSet('settings', [
        'options' => ['type' => 'yaml'],
        'chosen_option' => $this->firConfig(['source_field' => 'options', 'save_as' => 'value']),
    ], [
        'options' => ['Option A', 'Option B'],
        'chosen_option' => 'Option A',
    ]);

    expect($this->render('{{ fir field="settings:chosen_option" }}'))->toBe('Option A');
});

it('resolves nested value from global via three-part tag syntax', function () {
    settingsWithChosenItem($this, ['save_as' => 'id'], 'x');

    expect($this->render('{{ fir:config:selected_item:label }}'))->toBe('X Label');
});

it('resolves deep paths and parameters for a fir field in a global set', function (string $template, string $expected) {
    settingsWithChosenItem($this, ['save_as' => 'id'], 'y');

    expect($this->render($template))->toBe($expected);
})->with([
    'four parts' => ['{{ fir:config:selected_item:meta:deep }}', 'Y Deep'],
    'dotted path' => ['{{ fir:config:selected_item:meta.deep }}', 'Y Deep'],
    'field + path parameters' => ['{{ fir field="config:selected_item" path="meta.deep" }}', 'Y Deep'],
    'pair via field parameter' => ['{{ fir field="config:selected_item" }}{{ slug }}{{ /fir }}', 'y-item'],
]);

it('loops over a multiple fir field in a global set', function () {
    settingsWithChosenItem($this, ['save_as' => 'id', 'multiple' => true], ['y', 'x']);

    expect($this->render('{{ fir field="config:selected_item" }}{{ label }},{{ /fir }}'))->toBe('Y Label,X Label,');
    expect($this->render('{{ fir:config:selected_item:slug }}{{ value }}+{{ /fir:config:selected_item:slug }}'))->toBe('y-item+x-item+');
});

it('resolves a fir field in a global set via two-part tag syntax', function () {
    settingsWithChosenItem($this, ['save_as' => 'id'], 'y');

    expect($this->render('{{ fir:config:selected_item }}{{ label }}{{ /fir:config:selected_item }}'))->toBe('Y Label')
        ->and($this->render('{{ fir:config:selected_item path="slug" }}'))->toBe('y-item');
});

it('treats a handle as a global set even when its variables are in the context', function () {
    settingsWithChosenItem($this, ['save_as' => 'id'], 'x');

    // The cascade injects globals into the view data as Variables, not as field values.
    $context = ['config' => \Statamic\Facades\GlobalSet::find('config')->inDefaultSite()];

    expect($this->render('{{ fir:config:selected_item:label }}', $context))->toBe('X Label')
        ->and($this->render('{{ fir:config:selected_item }}{{ slug }}{{ /fir:config:selected_item }}', $context))->toBe('x-item');
});

it('prefers a field in the context over a global set with the same handle', function () {
    // A global set that happens to be called like the fir field of the entry.
    $this->makeGlobalSet(TestCase::FIR, [
        'options' => ['type' => 'yaml'],
        'name' => $this->firConfig(['source_field' => 'options', 'save_as' => 'index']),
    ], ['options' => ['From the global set'], 'name' => 0]);

    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'b');

    expect($this->render('{{ fir:fir_field:name }}', $entry))->toBe('Beta')
        ->and($this->render('{{ fir:fir_field:meta:deep:label }}', $entry))->toBe('Deep B')
        // Without the entry in the context the same tag addresses the global set.
        ->and($this->render('{{ fir:fir_field:name }}'))->toBe('From the global set');
});

it('prefers a field over a global set when the first of three parts is not a global set handle', function () {
    // "meta" is not a global set, so fir:fir_field:meta:deep is field:path:path.
    $entry = $this->entryWithSiblingSource(['save_as' => 'id'], TestCase::OBJECT_ITEMS, 'a');

    expect($this->render('{{ fir:fir_field:meta:deep:label }}', $entry))->toBe('Deep A');
});

// --- multisite ---

it('uses the global values of the entry site and of the current site', function () {
    $this->setUpTwoSites();

    $this->makeGlobalSet('settings', [
        'colors' => ['type' => 'list'],
        'favourite' => $this->firConfig(['source_field' => 'colors', 'save_as' => 'index']),
    ], [
        'en' => ['colors' => ['Red', 'Green'], 'favourite' => 0],
        'de' => ['colors' => ['Rot', 'Grün'], 'favourite' => 1],
    ], localized: true);

    $this->makeCollection([TestCase::FIR => $this->globalFirConfig('settings', 'colors', ['save_as' => 'index'])]);

    $english = $this->makeEntry([TestCase::FIR => 1], site: 'en');
    $german = $this->makeEntry([TestCase::FIR => 1], site: 'de');

    // A fir field on an entry follows the entry's site...
    expect($this->render('{{ fir:fir_field }}', $english))->toBe('Green');
    expect($this->render('{{ fir:fir_field }}', $german))->toBe('Grün');

    // ...a fir field in a global set follows the current site.
    Site::setCurrent('en');
    expect($this->render('{{ fir:settings:favourite:value }}{{ fir field="settings:favourite" }}'))->toBe('Red');

    Site::setCurrent('de');
    expect($this->render('{{ fir field="settings:favourite" }}'))->toBe('Grün');
});

// --- assets source ---

describe('assets source', function () {
    beforeEach(function () {
        $this->setUpAssets();
        $this->assetsField = ['type' => 'assets', 'container' => 'assets'];
    });

    it('extracts asset properties via a path', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'value'], ['red.jpg', 'nested/blue.png'], 'assets::nested/blue.png', $this->assetsField);

        expect($this->render('{{ fir:fir_field:url }}|{{ fir:fir_field:basename }}|{{ fir:fir_field:extension }}', $entry))
            ->toBe('/assets/nested/blue.png|blue.png|png');
    });

    it('renders the asset url when used as a single tag', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'value'], ['red.jpg', 'green.jpg'], 'assets::green.jpg', $this->assetsField);

        expect($this->render('<img src="{{ fir:fir_field /}}">', $entry))->toBe('<img src="/assets/green.jpg">')
            ->and($this->render('{{ fir field="fir_field" }}', $entry))->toBe('/assets/green.jpg');
    });

    it('renders comma separated urls for a multiple field used as a single tag', function () {
        $entry = $this->entryWithSiblingSource(
            ['save_as' => 'value', 'multiple' => true],
            ['red.jpg', 'green.jpg'],
            ['assets::green.jpg', 'assets::red.jpg'],
            $this->assetsField,
        );

        expect($this->render('{{ fir:fir_field /}}', $entry))->toBe('/assets/green.jpg, /assets/red.jpg');
    });

    it('exposes the asset as a tag pair', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'value'], ['red.jpg', 'green.jpg'], 'assets::green.jpg', $this->assetsField);

        expect($this->render('{{ fir:fir_field }}{{ basename }}|{{ url }}{{ /fir:fir_field }}', $entry))->toBe('green.jpg|/assets/green.jpg');
    });

    it('resolves legacy path values and indexes', function (string $saveAs, mixed $saved) {
        $entry = $this->entryWithSiblingSource(['save_as' => $saveAs], ['red.jpg', 'green.jpg'], $saved, $this->assetsField);

        expect($this->render('{{ fir:fir_field:url }}', $entry))->toBe('/assets/green.jpg');
    })->with([
        'legacy path' => ['value', 'green.jpg'],
        'index' => ['index', 1],
    ]);

    it('loops over multiple assets', function () {
        $entry = $this->entryWithSiblingSource(
            ['save_as' => 'value', 'multiple' => true],
            ['red.jpg', 'green.jpg', 'nested/blue.png'],
            ['assets::nested/blue.png', 'assets::red.jpg'],
            $this->assetsField,
        );

        expect($this->render('{{ fir:fir_field }}{{ url }},{{ /fir:fir_field }}', $entry))->toBe('/assets/nested/blue.png,/assets/red.jpg,');
        expect($this->render('{{ fir:fir_field:basename }}{{ value }}+{{ /fir:fir_field:basename }}', $entry))->toBe('blue.png+red.jpg+');
    });

    it('resolves assets from a global source', function () {
        $this->makeGlobalSet('brand', ['logos' => $this->assetsField], ['logos' => ['red.jpg', 'logo.svg']]);

        $entry = $this->entryWithGlobalSource($this->globalFirConfig('brand', 'logos'), 'assets::logo.svg');

        expect($this->render('{{ fir:fir_field:url }}', $entry))->toBe('/assets/logo.svg');
    });

    it('renders nothing for an asset that no longer exists', function () {
        $entry = $this->entryWithSiblingSource(['save_as' => 'value'], ['red.jpg'], 'assets::deleted.jpg', $this->assetsField);

        expect($this->render('[{{ fir:fir_field:url }}]', $entry))->toBe('[]');
    });
});
