import { describe, expect, it, test } from 'vitest';
import {
    ASSET_ID_PATTERN,
    buildItems,
    configError,
    indexOfSaved,
    isEmpty,
    isPlainObject,
    itemsAreAssets,
    itemsAreObjects,
    limitSelection,
    normalizeAssetPayload,
    optionImageRef,
    optionLabel,
    resolveSiblingValue,
    savedValueFor,
    thumbnailFor,
} from '../core.js';
import { get } from '../helpers.js';

const LIST = ['Item 1', 'Item 2', 'Item 3'];

const ROWS = [
    { id: 'a', slug: 'alpha', name: 'Alpha', meta: { deep: { label: 'Deep A' } } },
    { id: 'b', slug: 'beta', name: 'Beta', meta: { deep: { label: 'Deep B' } } },
    { id: 'c', slug: 'gamma', name: 'Gamma', meta: { deep: { label: 'Deep C' } } },
];

const KEYED = { sm: 'Small', md: 'Medium', lg: 'Large' };

const ASSETS = ['assets::red.jpg', 'assets::green.jpg', 'assets::nested/blue.png'];

describe('get', () => {
    it('reads dot and bracket paths', () => {
        expect(get(ROWS[0], 'name')).toBe('Alpha');
        expect(get(ROWS[0], 'meta.deep.label')).toBe('Deep A');
        expect(get({ list: [{ x: 1 }, { x: 2 }] }, 'list[1].x')).toBe(2);
        expect(get(ROWS[0], ['meta', 'deep', 'label'])).toBe('Deep A');
    });

    it('returns the default for missing paths and undefined without a path', () => {
        expect(get(ROWS[0], 'meta.nope.label', 'fallback')).toBe('fallback');
        expect(get(ROWS[0], 'nope')).toBeUndefined();
        expect(get(ROWS[0], '', 'fallback')).toBeUndefined();
        // Unlike lodash, a null / falsy value on the way is returned as it is.
        expect(get(null, 'a.b', 'fallback')).toBeNull();
        expect(get({ a: 0 }, 'a.b', 'fallback')).toBe(0);
    });
});

describe('isEmpty / isPlainObject', () => {
    test.each([[null], [undefined], [''], [[]]])('isEmpty(%j) is true', (value) => {
        expect(isEmpty(value)).toBe(true);
    });

    test.each([[0], [false], ['0'], [[0]], [{}]])('isEmpty(%j) is false', (value) => {
        expect(isEmpty(value)).toBe(false);
    });

    it('tells plain objects from arrays, null and scalars', () => {
        expect(isPlainObject({})).toBe(true);
        expect(isPlainObject({ a: 1 })).toBe(true);
        expect(isPlainObject([])).toBe(false);
        expect(isPlainObject(null)).toBe(false);
        expect(isPlainObject('a')).toBe(false);
    });
});

describe('ASSET_ID_PATTERN', () => {
    test.each(['assets::red.jpg', 'main-container::nested/dir/file name.png'])('matches %s', (id) => {
        expect(ASSET_ID_PATTERN.test(id)).toBe(true);
    });

    test.each(['red.jpg', '::red.jpg', 'assets::', 'my assets::red.jpg', 'https://example.com/red.jpg'])('does not match %s', (id) => {
        expect(ASSET_ID_PATTERN.test(id)).toBe(false);
    });
});

describe('resolveSiblingValue', () => {
    const values = {
        colors: ['top'],
        title: 'Top title',
        fir: null,
        grid: [
            { colors: ['row 0'], fir: null },
            { fir: null },
        ],
        replicator: [
            { type: 'text', text: 'Hello' },
            {
                type: 'gallery',
                colors: ['set 1'],
                images: ['assets::red.jpg'],
                inner_grid: [
                    { colors: ['inner row 0'], fir: null },
                    { fir: null },
                ],
            },
        ],
    };

    it('finds a top level sibling', () => {
        expect(resolveSiblingValue(values, ['fir'], 'colors')).toEqual(['top']);
    });

    it('prefers the same grid row', () => {
        expect(resolveSiblingValue(values, ['grid', '0', 'fir'], 'colors')).toEqual(['row 0']);
    });

    it('accepts numeric row indexes', () => {
        expect(resolveSiblingValue(values, ['grid', 0, 'fir'], 'colors')).toEqual(['row 0']);
    });

    it('walks up to the top level when the row does not have the field', () => {
        expect(resolveSiblingValue(values, ['grid', '1', 'fir'], 'colors')).toEqual(['top']);
        expect(resolveSiblingValue(values, ['grid', '0', 'fir'], 'title')).toBe('Top title');
    });

    it('prefers the innermost row of nested fields', () => {
        expect(resolveSiblingValue(values, ['replicator', '1', 'inner_grid', '0', 'fir'], 'colors')).toEqual(['inner row 0']);
    });

    it('walks up to the parent set, then to the top level', () => {
        expect(resolveSiblingValue(values, ['replicator', '1', 'inner_grid', '1', 'fir'], 'colors')).toEqual(['set 1']);
        expect(resolveSiblingValue(values, ['replicator', '1', 'inner_grid', '0', 'fir'], 'images')).toEqual(['assets::red.jpg']);
        expect(resolveSiblingValue(values, ['replicator', '1', 'inner_grid', '0', 'fir'], 'title')).toBe('Top title');
        expect(resolveSiblingValue(values, ['replicator', '0', 'fir'], 'colors')).toEqual(['top']);
    });

    it('never treats a list of rows as a container', () => {
        // "0" is a key of the grid array, but not a field.
        expect(resolveSiblingValue(values, ['grid', '0', 'fir'], '0')).toBeUndefined();
        expect(resolveSiblingValue(values, ['grid', '0', 'fir'], 'length')).toBeUndefined();
    });

    it('returns an existing but empty sibling value as it is', () => {
        expect(resolveSiblingValue({ colors: null }, ['fir'], 'colors')).toBeNull();
        expect(resolveSiblingValue({ grid: [{ colors: [] }], colors: ['top'] }, ['grid', '0', 'fir'], 'colors')).toEqual([]);
    });

    it('survives paths that do not exist in the values', () => {
        expect(resolveSiblingValue(values, ['grid', '7', 'fir'], 'colors')).toEqual(['top']);
        expect(resolveSiblingValue(values, ['nope', '0', 'deeper', '1', 'fir'], 'colors')).toEqual(['top']);
        expect(resolveSiblingValue({ grid: null, colors: ['top'] }, ['grid', '0', 'fir'], 'colors')).toEqual(['top']);
    });

    it('returns undefined when nothing is found or input is missing', () => {
        expect(resolveSiblingValue(values, ['grid', '0', 'fir'], 'nope')).toBeUndefined();
        expect(resolveSiblingValue(null, ['fir'], 'colors')).toBeUndefined();
        expect(resolveSiblingValue(values, ['fir'], '')).toBeUndefined();
    });

    it('falls back to the top level without path keys', () => {
        expect(resolveSiblingValue(values, [], 'colors')).toEqual(['top']);
        expect(resolveSiblingValue(values, undefined, 'colors')).toEqual(['top']);
    });
});

describe('buildItems', () => {
    it('keeps arrays', () => {
        expect(buildItems(LIST)).toBe(LIST);
        expect(buildItems(ROWS)).toBe(ROWS);
    });

    it('turns objects into key / value pairs', () => {
        expect(buildItems(KEYED)).toEqual([
            { key: 'sm', value: 'Small' },
            { key: 'md', value: 'Medium' },
            { key: 'lg', value: 'Large' },
        ]);
    });

    it('wraps a single scalar', () => {
        expect(buildItems('assets::red.jpg')).toEqual(['assets::red.jpg']);
        expect(buildItems(0)).toEqual([0]);
    });

    test.each([[null], [undefined], [''], [[]]])('returns no items for %j', (value) => {
        expect(buildItems(value)).toEqual([]);
    });
});

describe('itemsAreObjects', () => {
    it('looks at the first item', () => {
        expect(itemsAreObjects(ROWS)).toBe(true);
        expect(itemsAreObjects(buildItems(KEYED))).toBe(true);
        expect(itemsAreObjects(LIST)).toBe(false);
        expect(itemsAreObjects([['nested']])).toBe(false);
        expect(itemsAreObjects([])).toBe(false);
    });
});

describe('itemsAreAssets', () => {
    it('trusts the source fieldtype when it is known', () => {
        expect(itemsAreAssets([], 'assets')).toBe(true);
        expect(itemsAreAssets(['red.jpg'], 'assets')).toBe(true);
        expect(itemsAreAssets(ASSETS, 'list')).toBe(false);
    });

    it('detects asset ids when the fieldtype is unknown', () => {
        expect(itemsAreAssets(ASSETS)).toBe(true);
        expect(itemsAreAssets(ASSETS, null)).toBe(true);
        expect(itemsAreAssets([...ASSETS, 'plain'], null)).toBe(false);
        expect(itemsAreAssets(LIST, null)).toBe(false);
        expect(itemsAreAssets(ROWS, null)).toBe(false);
        expect(itemsAreAssets([], null)).toBe(false);
    });
});

describe('optionLabel', () => {
    it('uses the label source, also nested', () => {
        expect(optionLabel(ROWS[1], 'name')).toBe('Beta');
        expect(optionLabel(ROWS[1], 'meta.deep.label')).toBe('Deep B');
        expect(optionLabel({ count: 0 }, 'count')).toBe('0');
    });

    it('evaluates backtick template literals with the item as `o`', () => {
        expect(optionLabel(ROWS[2], '`${o.name} (${o.slug})`')).toBe('Gamma (gamma)');
        expect(optionLabel('Item 1', '`${o.toUpperCase()}!`')).toBe('ITEM 1!');
        expect(optionLabel({ key: 'md', value: 'Medium' }, '`${o.key}: ${o.value}`')).toBe('md: Medium');
    });

    it('exposes the field config to template literals as this.config', () => {
        expect(optionLabel(ROWS[0], '`${this.config.prefix}${o.name}`', { config: { prefix: '# ' } })).toBe('# Alpha');
    });

    it('falls back to the raw template when it throws', () => {
        expect(optionLabel(null, '`${o.name}`')).toBe('`${o.name}`');
        expect(optionLabel(ROWS[0], '`${nope.name}`')).toBe('`${nope.name}`');
    });

    it('falls back when the label source is missing on the item', () => {
        expect(optionLabel('Item 2', 'name')).toBe('Item 2');
        expect(optionLabel({ id: 'a' }, 'name')).toBe('{"id":"a"}');
    });

    it('labels assets by basename', () => {
        expect(optionLabel('assets::nested/blue.png')).toBe('blue.png');
        expect(optionLabel('assets::nested/blue.png', null, { asset: { basename: 'Blue from payload.png' } })).toBe('Blue from payload.png');
        expect(optionLabel('assets::red.jpg', null, { asset: {} })).toBe('red.jpg');
    });

    it('labels key / value pairs by value, or by key when the value is an object', () => {
        expect(optionLabel({ key: 'md', value: 'Medium' })).toBe('Medium');
        expect(optionLabel({ key: 'md', value: { label: 'Medium' } })).toBe('md');
        expect(optionLabel({ key: 'md', value: { label: 'Medium' } }, 'value.label')).toBe('Medium');
    });

    it('stringifies everything else', () => {
        expect(optionLabel('Item 1')).toBe('Item 1');
        expect(optionLabel(42)).toBe('42');
        expect(optionLabel({ id: 'a', name: 'Alpha' })).toBe('{"id":"a","name":"Alpha"}');
        // Three keys: not a key / value pair.
        expect(optionLabel({ key: 'k', value: 'v', extra: 1 })).toBe('{"key":"k","value":"v","extra":1}');
    });
});

describe('savedValueFor', () => {
    const pair = { key: 'md', value: 'Medium' };

    it('saves values', () => {
        expect(savedValueFor('Item 2', 1, { saveAs: 'value' })).toBe('Item 2');
        expect(savedValueFor('assets::red.jpg', 0, { saveAs: 'value' })).toBe('assets::red.jpg');
        expect(savedValueFor(pair, 1, { saveAs: 'value', sourceIsObject: true })).toBe('Medium');
    });

    it('saves indexes and keys', () => {
        expect(savedValueFor('Item 1', 0, { saveAs: 'index' })).toBe(0);
        expect(savedValueFor('Item 3', 2, { saveAs: 'key' })).toBe(2);
        expect(savedValueFor(pair, 1, { saveAs: 'key', sourceIsObject: true })).toBe('md');
        expect(savedValueFor(pair, 1, { saveAs: 'index', sourceIsObject: true })).toBe(1);
    });

    it('saves item ids, preferring _id', () => {
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'id', itemsAreObjects: true })).toBe('b');
        expect(savedValueFor({ _id: 'set-1', id: 'other' }, 0, { saveAs: 'id', itemsAreObjects: true })).toBe('set-1');
        expect(savedValueFor({ name: 'No id' }, 0, { saveAs: 'id', itemsAreObjects: true })).toBeNull();
        expect(savedValueFor('Item 1', 0, { saveAs: 'id' })).toBeNull();
    });

    it('saves object keys, also nested', () => {
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'object_key', objectKey: 'slug', itemsAreObjects: true })).toBe('beta');
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'object_key', objectKey: 'meta.deep.label', itemsAreObjects: true })).toBe('Deep B');
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'object_key', objectKey: 'nope', itemsAreObjects: true })).toBeNull();
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'object_key', itemsAreObjects: true })).toBeNull();
        expect(savedValueFor('Item 1', 0, { saveAs: 'object_key', objectKey: 'slug' })).toBeNull();
    });

    it('saves whole objects', () => {
        expect(savedValueFor(ROWS[1], 1, { saveAs: 'object', itemsAreObjects: true })).toBe(ROWS[1]);
    });

    it('saves nothing for a missing item or an unknown save_as', () => {
        expect(savedValueFor(undefined, 5, { saveAs: 'index' })).toBeNull();
        expect(savedValueFor('Item 1', 0, { saveAs: 'nope' })).toBeNull();
        expect(savedValueFor('Item 1', 0)).toBeNull();
    });
});

describe('indexOfSaved', () => {
    const pairs = buildItems(KEYED);

    it('finds indexes saved as numbers or numeric strings', () => {
        expect(indexOfSaved(1, LIST, { saveAs: 'index' })).toBe(1);
        expect(indexOfSaved('2', LIST, { saveAs: 'index' })).toBe(2);
        expect(indexOfSaved(0, LIST, { saveAs: 'index' })).toBe(0);
        expect(indexOfSaved('0', LIST, { saveAs: 'key' })).toBe(0);
        expect(indexOfSaved(2, LIST, { saveAs: 'key' })).toBe(2);
    });

    test.each([[3], [-1], ['-1'], [1.5], ['1.5'], ['abc'], ['1a'], [true]])('rejects %j as an index', (saved) => {
        expect(indexOfSaved(saved, LIST, { saveAs: 'index' })).toBe(-1);
    });

    it('finds keys and values of object sources', () => {
        expect(indexOfSaved('lg', pairs, { saveAs: 'key', sourceIsObject: true })).toBe(2);
        expect(indexOfSaved('xl', pairs, { saveAs: 'key', sourceIsObject: true })).toBe(-1);
        expect(indexOfSaved('Medium', pairs, { saveAs: 'value', sourceIsObject: true })).toBe(1);
        expect(indexOfSaved('md', pairs, { saveAs: 'value', sourceIsObject: true })).toBe(-1);
    });

    it('finds values strictly', () => {
        expect(indexOfSaved('Item 3', LIST, { saveAs: 'value' })).toBe(2);
        expect(indexOfSaved('item 3', LIST, { saveAs: 'value' })).toBe(-1);
        expect(indexOfSaved('1', [1, 2], { saveAs: 'value' })).toBe(-1);
        expect(indexOfSaved(2, [1, 2], { saveAs: 'value' })).toBe(1);
    });

    it('finds assets by id', () => {
        expect(indexOfSaved('assets::nested/blue.png', ASSETS, { saveAs: 'value', isAssets: true })).toBe(2);
        expect(indexOfSaved('assets::gone.jpg', ASSETS, { saveAs: 'value', isAssets: true })).toBe(-1);
    });

    it('tolerates legacy asset values saved as a plain path, in both directions', () => {
        expect(indexOfSaved('green.jpg', ASSETS, { saveAs: 'value', isAssets: true })).toBe(1);
        expect(indexOfSaved('nested/blue.png', ASSETS, { saveAs: 'value', isAssets: true })).toBe(2);
        expect(indexOfSaved('assets::green.jpg', ['red.jpg', 'green.jpg'], { saveAs: 'value', isAssets: true })).toBe(1);
        // Only for assets, and never by basename alone.
        expect(indexOfSaved('green.jpg', ASSETS, { saveAs: 'value' })).toBe(-1);
        expect(indexOfSaved('blue.png', ASSETS, { saveAs: 'value', isAssets: true })).toBe(-1);
    });

    it('finds items by id or _id', () => {
        expect(indexOfSaved('c', ROWS, { saveAs: 'id' })).toBe(2);
        expect(indexOfSaved('zzz', ROWS, { saveAs: 'id' })).toBe(-1);
        expect(indexOfSaved('set-2', [{ _id: 'set-1' }, { _id: 'set-2' }], { saveAs: 'id' })).toBe(1);
        // A whole object saved before "save as" was changed to id.
        expect(indexOfSaved({ id: 'b', name: 'Stale' }, ROWS, { saveAs: 'id' })).toBe(1);
        expect(indexOfSaved('a', LIST, { saveAs: 'id' })).toBe(-1);
    });

    it('finds items by object key', () => {
        expect(indexOfSaved('beta', ROWS, { saveAs: 'object_key', objectKey: 'slug' })).toBe(1);
        expect(indexOfSaved('Deep C', ROWS, { saveAs: 'object_key', objectKey: 'meta.deep.label' })).toBe(2);
        expect(indexOfSaved('delta', ROWS, { saveAs: 'object_key', objectKey: 'slug' })).toBe(-1);
    });

    it('finds saved objects by object key, or by full equality without one', () => {
        expect(indexOfSaved({ slug: 'gamma', name: 'Stale' }, ROWS, { saveAs: 'object', objectKey: 'slug' })).toBe(2);
        expect(indexOfSaved('gamma', ROWS, { saveAs: 'object', objectKey: 'slug' })).toBe(2);
        expect(indexOfSaved({ ...ROWS[0] }, ROWS, { saveAs: 'object' })).toBe(0);
        expect(indexOfSaved({ ...ROWS[0], name: 'Stale' }, ROWS, { saveAs: 'object' })).toBe(-1);
    });

    it('finds nothing for empty input or an unknown save_as', () => {
        expect(indexOfSaved(null, LIST, { saveAs: 'index' })).toBe(-1);
        expect(indexOfSaved('', LIST, { saveAs: 'value' })).toBe(-1);
        expect(indexOfSaved([], LIST, { saveAs: 'value' })).toBe(-1);
        expect(indexOfSaved(1, [], { saveAs: 'index' })).toBe(-1);
        expect(indexOfSaved('Item 1', LIST, { saveAs: 'nope' })).toBe(-1);
        expect(indexOfSaved('Item 1', LIST)).toBe(-1);
    });

    it('round trips with savedValueFor', () => {
        const cases = [
            [LIST, { saveAs: 'value' }],
            [LIST, { saveAs: 'index' }],
            [ASSETS, { saveAs: 'value', isAssets: true }],
            [ROWS, { saveAs: 'id', itemsAreObjects: true }],
            [ROWS, { saveAs: 'object_key', objectKey: 'slug', itemsAreObjects: true }],
            [ROWS, { saveAs: 'object', objectKey: 'slug', itemsAreObjects: true }],
            [ROWS, { saveAs: 'object', itemsAreObjects: true }],
            [pairs, { saveAs: 'key', sourceIsObject: true }],
            [pairs, { saveAs: 'value', sourceIsObject: true }],
        ];

        cases.forEach(([items, options]) => {
            items.forEach((item, index) => {
                expect(indexOfSaved(savedValueFor(item, index, options), items, options)).toBe(index);
            });
        });
    });
});

describe('configError', () => {
    const check = (config, sourceValue, extra = {}) => {
        const items = buildItems(sourceValue);

        return configError({
            config: { source_field: 'src', ...config },
            sourceValue,
            items,
            sourceFound: true,
            globalError: null,
            isAssets: false,
            ...extra,
        });
    };

    test.each([
        ['list / value', { save_as: 'value' }, LIST],
        ['list / index', { save_as: 'index' }, LIST],
        ['rows / index', { save_as: 'index' }, ROWS],
        ['rows / id', { save_as: 'id' }, ROWS],
        ['rows / object_key', { save_as: 'object_key', object_key: 'slug' }, ROWS],
        ['rows / object', { save_as: 'object' }, ROWS],
        ['object / key', { save_as: 'key' }, KEYED],
        ['object / value', { save_as: 'value' }, KEYED],
    ])('accepts %s', (name, config, source) => {
        expect(check(config, source)).toBeNull();
    });

    it('accepts value and index for assets', () => {
        expect(check({ save_as: 'value' }, ASSETS, { isAssets: true })).toBeNull();
        expect(check({ save_as: 'index' }, ASSETS, { isAssets: true })).toBeNull();
    });

    it('reports a missing sibling source field', () => {
        expect(check({ save_as: 'value' }, undefined, { sourceFound: false })).toBe('The source field "src" could not be found.');
    });

    it('reports the global error, and only for global sources', () => {
        const globalError = 'Global set "gone" not found.';

        expect(check({ source_type: 'global', save_as: 'value' }, null, { globalError, sourceFound: false })).toBe(globalError);
        expect(check({ source_type: 'global', save_as: 'value' }, LIST, { sourceFound: false })).toBeNull();
        expect(check({ save_as: 'value' }, LIST, { globalError })).toBeNull();
    });

    it('does not complain about the config while the source is empty', () => {
        expect(check({}, [])).toBeNull();
        expect(check({ save_as: 'id' }, null)).toBeNull();
    });

    it('asks for a save_as', () => {
        expect(check({}, LIST)).toMatch(/choose what to "Save as"/);
    });

    test.each([['key'], ['id'], ['object_key'], ['object']])('rejects save_as %s for assets', (saveAs) => {
        expect(check({ save_as: saveAs }, ASSETS, { isAssets: true })).toMatch(/is an Assets field/);
    });

    test.each([['index'], ['id'], ['object_key'], ['object']])('rejects save_as %s for object sources', (saveAs) => {
        expect(check({ save_as: saveAs }, KEYED)).toMatch(/data is an object/);
    });

    test.each([['key'], ['id'], ['object_key'], ['object']])('rejects save_as %s for lists of strings', (saveAs) => {
        expect(check({ save_as: saveAs }, LIST)).toMatch(/simple array of strings/);
    });

    it('rejects save_as value for lists of objects', () => {
        expect(check({ save_as: 'value' }, ROWS)).toMatch(/array of objects/);
    });

    it('asks for the object key when saving as object key', () => {
        expect(check({ save_as: 'object_key' }, ROWS)).toMatch(/set the "Object key"/);
        expect(check({ save_as: 'object' }, ROWS)).toBeNull();
    });

    it('names the source field in its messages', () => {
        expect(check({ source_field: 'my_list', save_as: 'id' }, LIST)).toContain('"my_list"');
    });
});

describe('optionImageRef', () => {
    it('uses the item itself for assets sources', () => {
        expect(optionImageRef('assets::red.jpg', 0, { isAssets: true })).toBe('assets::red.jpg');
        expect(optionImageRef({ id: 'a' }, 0, { isAssets: true })).toBeNull();
    });

    it('prefers the preloaded option images (global sources)', () => {
        const optionImages = { 0: 'assets::red.jpg', 1: null };

        expect(optionImageRef({ image: ['other.jpg'] }, 0, { imageSource: 'image', optionImages })).toBe('assets::red.jpg');
        expect(optionImageRef({ image: ['other.jpg'] }, 1, { imageSource: 'image', optionImages })).toBe('other.jpg');
        expect(optionImageRef({ image: ['x.jpg'] }, 0, { imageSource: 'image', optionImages: ['assets::green.jpg'] })).toBe('assets::green.jpg');
    });

    it('reads the image from the item, taking the first of a list', () => {
        expect(optionImageRef({ image: ['assets::red.jpg', 'assets::green.jpg'] }, 0, { imageSource: 'image' })).toBe('assets::red.jpg');
        expect(optionImageRef({ image: 'assets::red.jpg' }, 0, { imageSource: 'image' })).toBe('assets::red.jpg');
        expect(optionImageRef({ media: { cover: ['/img/cover.png'] } }, 0, { imageSource: 'media.cover' })).toBe('/img/cover.png');
    });

    it('returns null when there is no usable image', () => {
        expect(optionImageRef({ image: [] }, 0, { imageSource: 'image' })).toBeNull();
        expect(optionImageRef({ image: '' }, 0, { imageSource: 'image' })).toBeNull();
        expect(optionImageRef({ image: { url: 'x' } }, 0, { imageSource: 'image' })).toBeNull();
        expect(optionImageRef({ name: 'No image' }, 0, { imageSource: 'image' })).toBeNull();
        expect(optionImageRef({ image: ['red.jpg'] }, 0, {})).toBeNull();
        expect(optionImageRef('Item 1', 0, { imageSource: 'image' })).toBeNull();
        expect(optionImageRef({ image: ['red.jpg'] }, 0, { imageSource: 'image', optionImages: null })).toBe('red.jpg');
    });
});

describe('thumbnailFor', () => {
    const assets = {
        'assets::red.jpg': { id: 'assets::red.jpg', thumbnail: '/cp/thumbnails/red/small', url: '/assets/red.jpg', is_image: true },
        'assets::logo.svg': { id: 'assets::logo.svg', thumbnail: null, url: '/assets/logo.svg', is_svg: true },
        'assets::photo.png': { id: 'assets::photo.png', url: '/assets/photo.png', isImage: true },
        'assets::manual.pdf': { id: 'assets::manual.pdf', thumbnail: null, url: '/assets/manual.pdf', is_image: false },
        'assets::gone.jpg': { id: 'assets::gone.jpg', invalid: true, thumbnail: '/should/not/be/used' },
    };

    it('prefers the thumbnail of the asset', () => {
        expect(thumbnailFor('assets::red.jpg', assets)).toBe('/cp/thumbnails/red/small');
    });

    it('falls back to the url for images and svgs without a thumbnail', () => {
        expect(thumbnailFor('assets::logo.svg', assets)).toBe('/assets/logo.svg');
        expect(thumbnailFor('assets::photo.png', assets)).toBe('/assets/photo.png');
    });

    it('has no thumbnail for other files, invalid or unknown assets', () => {
        expect(thumbnailFor('assets::manual.pdf', assets)).toBeNull();
        expect(thumbnailFor('assets::gone.jpg', assets)).toBeNull();
        expect(thumbnailFor('assets::unknown.jpg', assets)).toBeNull();
        expect(thumbnailFor('unknown.jpg', assets)).toBeNull();
    });

    it('matches legacy plain paths to cached assets', () => {
        expect(thumbnailFor('red.jpg', assets)).toBe('/cp/thumbnails/red/small');
    });

    it('passes urls and absolute paths through', () => {
        expect(thumbnailFor('https://example.com/a.png', assets)).toBe('https://example.com/a.png');
        expect(thumbnailFor('//cdn.example.com/a.png')).toBe('//cdn.example.com/a.png');
        expect(thumbnailFor('/img/a.png')).toBe('/img/a.png');
    });

    test.each([[null], [undefined], ['']])('returns null for %j', (ref) => {
        expect(thumbnailFor(ref, assets)).toBeNull();
    });
});

describe('normalizeAssetPayload', () => {
    it('keeps the payload of our preload', () => {
        const payload = {
            id: 'assets::red.jpg',
            basename: 'red.jpg',
            url: '/assets/red.jpg',
            extension: 'jpg',
            is_image: true,
            is_svg: false,
            alt: 'dropped',
            thumbnail: '/cp/thumbnails/red/small',
        };

        expect(normalizeAssetPayload(payload)).toEqual({
            id: 'assets::red.jpg',
            basename: 'red.jpg',
            url: '/assets/red.jpg',
            extension: 'jpg',
            is_image: true,
            is_svg: false,
            thumbnail: '/cp/thumbnails/red/small',
            invalid: false,
        });
    });

    it('accepts the camelCase payload of the control panel', () => {
        expect(normalizeAssetPayload({ id: 'assets::logo.svg', isImage: true, isSvg: true })).toMatchObject({ is_image: true, is_svg: true });
    });

    it('fills in defaults', () => {
        expect(normalizeAssetPayload({ id: 'assets::nested/blue.png' })).toEqual({
            id: 'assets::nested/blue.png',
            basename: 'blue.png',
            url: null,
            extension: null,
            is_image: false,
            is_svg: false,
            thumbnail: null,
            invalid: false,
        });
    });

    it('derives the basename from the id, without the container', () => {
        expect(normalizeAssetPayload({ id: 'assets::red.jpg' }).basename).toBe('red.jpg');
        expect(normalizeAssetPayload({ id: 'assets::a/b/c.png' }).basename).toBe('c.png');
    });

    it('keeps the invalid flag', () => {
        expect(normalizeAssetPayload({ id: 'assets::gone.jpg', invalid: true, basename: 'gone.jpg' })).toMatchObject({ invalid: true, basename: 'gone.jpg' });
    });

    test.each([[null], [undefined], [{}], [{ basename: 'no id.jpg' }]])('returns null for %j', (payload) => {
        expect(normalizeAssetPayload(payload)).toBeNull();
    });
});

describe('limitSelection', () => {
    it('accepts everything without a (valid) limit', () => {
        expect(limitSelection(['a'], ['a', 'b', 'c'], null)).toEqual(['a', 'b', 'c']);
        expect(limitSelection(['a'], ['a', 'b', 'c'], undefined)).toEqual(['a', 'b', 'c']);
        expect(limitSelection(['a'], ['a', 'b', 'c'], 0)).toEqual(['a', 'b', 'c']);
        expect(limitSelection(['a'], ['a', 'b', 'c'], 'abc')).toEqual(['a', 'b', 'c']);
    });

    it('accepts selections up to the limit', () => {
        expect(limitSelection([], ['a'], 2)).toEqual(['a']);
        expect(limitSelection(['a'], ['a', 'b'], 2)).toEqual(['a', 'b']);
        expect(limitSelection(['a'], ['a', 'b'], '2')).toEqual(['a', 'b']);
    });

    it('rejects additions beyond the limit by keeping the previous selection', () => {
        const previous = ['a', 'b'];

        expect(limitSelection(previous, ['a', 'b', 'c'], 2)).toBe(previous);
        expect(limitSelection(['a'], ['a', 'b'], 1)).toEqual(['a']);
    });

    it('always allows removals', () => {
        expect(limitSelection(['a', 'b'], ['a'], 2)).toEqual(['a']);
        expect(limitSelection(['a', 'b'], [], 2)).toEqual([]);
    });

    it('trims a selection that is already over a lowered limit when items are removed', () => {
        expect(limitSelection(['a', 'b', 'c', 'd'], ['a', 'b', 'c'], 2)).toEqual(['a', 'b']);
    });

    it('treats non-arrays as empty selections', () => {
        expect(limitSelection(null, ['a'], 1)).toEqual(['a']);
        expect(limitSelection(null, ['a', 'b'], 1)).toEqual([]);
        expect(limitSelection(['a'], null, 1)).toEqual([]);
        expect(limitSelection(['a'], 'b', 3)).toEqual([]);
    });
});
