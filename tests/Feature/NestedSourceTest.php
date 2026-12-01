<?php

use Eminos\StatamicFieldItemRelationship\Support\SourceResolver;
use Eminos\StatamicFieldItemRelationship\Tests\TestCase;
use Statamic\Contracts\Assets\Asset as AssetContract;

/*
 * FIR fields nested in Replicator sets / Grid rows, whose source field is a
 * sibling in the same set / row, a field of an ancestor row, or top level.
 */

beforeEach(function () {
    $this->setUpAssets();

    $assets = ['type' => 'assets', 'container' => 'assets'];

    $this->makeCollection([
        // Top level source, used from inside sets and rows.
        'gallery' => $assets,
        'slides' => [
            'type' => 'replicator',
            'sets' => [
                'main' => [
                    'display' => 'Main',
                    'sets' => [
                        'quote' => ['fields' => [
                            ['handle' => 'text', 'field' => ['type' => 'text']],
                        ]],
                        'slide' => ['fields' => [
                            ['handle' => 'slide_images', 'field' => $assets],
                            ['handle' => 'slide_cover', 'field' => $this->firConfig(['source_field' => 'slide_images'])],
                            ['handle' => 'slide_cover_index', 'field' => $this->firConfig(['source_field' => 'slide_images', 'save_as' => 'index'])],
                            ['handle' => 'slide_extras', 'field' => $this->firConfig(['source_field' => 'slide_images', 'multiple' => true])],
                            ['handle' => 'from_gallery', 'field' => $this->firConfig(['source_field' => 'gallery', 'save_as' => 'index'])],
                            ['handle' => 'captions', 'field' => [
                                'type' => 'grid',
                                'fields' => [
                                    ['handle' => 'caption', 'field' => ['type' => 'text']],
                                    // The source lives one level up, in the set.
                                    ['handle' => 'caption_image', 'field' => $this->firConfig(['source_field' => 'slide_images', 'save_as' => 'index'])],
                                ],
                            ]],
                        ]],
                    ],
                ],
            ],
        ],
        'tiers' => [
            'type' => 'grid',
            'fields' => [
                ['handle' => 'sizes', 'field' => ['type' => 'list']],
                ['handle' => 'default_size', 'field' => $this->firConfig(['source_field' => 'sizes', 'save_as' => 'index'])],
            ],
        ],
    ]);

    $this->entry = $this->makeEntry([
        'gallery' => ['green.jpg', 'logo.svg'],
        'slides' => [
            ['id' => 'q1', 'type' => 'quote', 'text' => 'Hello'],
            [
                'id' => 's1',
                'type' => 'slide',
                'slide_images' => ['red.jpg', 'nested/blue.png'],
                'slide_cover' => 'assets::nested/blue.png',
                'slide_cover_index' => 0,
                'slide_extras' => ['assets::nested/blue.png', 'assets::red.jpg'],
                'from_gallery' => 1,
                'captions' => [
                    ['id' => 'c1', 'caption' => 'First', 'caption_image' => 1],
                    ['id' => 'c2', 'caption' => 'Second', 'caption_image' => 0],
                ],
            ],
            [
                'id' => 's2',
                'type' => 'slide',
                'slide_images' => ['green.jpg'],
                'slide_cover' => 'green.jpg', // legacy path
                'slide_cover_index' => 0,
            ],
        ],
        'tiers' => [
            ['id' => 't1', 'sizes' => ['S', 'M'], 'default_size' => 1],
            ['id' => 't2', 'sizes' => ['L', 'XL'], 'default_size' => 0],
        ],
    ]);

    /** The FIR field of a slide, the way Statamic builds it for the set at $index. */
    $this->slideField = fn (string $handle, int $index) => $this->entry->blueprint()->field('slides')
        ->setParent($this->entry)->fieldtype()->fields('slide', $index)->get($handle);

    $this->tierField = fn (string $handle, int $index) => $this->entry->blueprint()->field('tiers')
        ->setParent($this->entry)->fieldtype()->fields($index)->get($handle);
});

describe('resolver', function () {
    it('finds an assets source in the same replicator set', function () {
        $resolver = SourceResolver::forField(($this->slideField)('slide_cover', 1));

        expect($resolver->sourceField()->handle())->toBe('slide_images')
            ->and($resolver->isAssetsSource())->toBeTrue()
            ->and($resolver->rawValue())->toBe(['red.jpg', 'nested/blue.png'])
            ->and($resolver->normalizedValue())->toBe(['assets::red.jpg', 'assets::nested/blue.png'])
            ->and($resolver->resolve('assets::nested/blue.png')->id())->toBe('assets::nested/blue.png');
    });

    it('reads the values of the right set', function () {
        $first = SourceResolver::forField(($this->slideField)('slide_cover_index', 1));
        $second = SourceResolver::forField(($this->slideField)('slide_cover_index', 2));

        expect($first->resolve(0)->id())->toBe('assets::red.jpg')
            ->and($second->resolve(0)->id())->toBe('assets::green.jpg')
            ->and($second->resolve(1))->toBeNull();
    });

    it('finds a source in the same grid row', function () {
        $first = SourceResolver::forField(($this->tierField)('default_size', 0));
        $second = SourceResolver::forField(($this->tierField)('default_size', 1));

        expect($first->sourceFieldtype())->toBe('list')
            ->and($first->rawValue())->toBe(['S', 'M'])
            ->and($first->resolve(1))->toBe('M')
            ->and($second->resolve(0))->toBe('L');
    });

    it('finds a source in an ancestor set from a nested grid row', function () {
        $captions = ($this->slideField)('captions', 1)->fieldtype()->fields(1);

        $resolver = SourceResolver::forField($captions->get('caption_image'));

        expect($resolver->isAssetsSource())->toBeTrue()
            ->and($resolver->rawValue())->toBe(['red.jpg', 'nested/blue.png'])
            ->and($resolver->resolve(1)->id())->toBe('assets::nested/blue.png');
    });

    it('still finds a top level source from inside a set', function () {
        $resolver = SourceResolver::forField(($this->slideField)('from_gallery', 1));

        expect($resolver->sourceField()->handle())->toBe('gallery')
            ->and($resolver->rawValue())->toBe(['green.jpg', 'logo.svg'])
            ->and($resolver->resolve(1)->id())->toBe('assets::logo.svg');
    });

    it('knows the source fieldtype of a new set that has no values yet', function () {
        // The control panel builds fields of new sets with index -1.
        $resolver = SourceResolver::forField(($this->slideField)('slide_cover', -1));

        expect($resolver->isAssetsSource())->toBeTrue()
            ->and($resolver->rawValue())->toBeNull()
            ->and($resolver->normalizedValue())->toBe([]);
    });

    it('does not find nested sources without the field', function () {
        // Backwards compatible constructor: config + parent only looks at the top level.
        $resolver = new SourceResolver($this->firConfig(['source_field' => 'slide_images']), $this->entry);

        expect($resolver->sourceField())->toBeNull();
    });
});

describe('fieldtype', function () {
    it('preloads the asset data of the set', function () {
        $meta = ($this->slideField)('slide_cover', 2)->fieldtype()->preload();

        expect($meta['source_fieldtype'])->toBe('assets')
            ->and(array_keys($meta['assets']))->toBe(['assets::green.jpg']);
    });

    it('shows the basename in listings', function () {
        expect(($this->slideField)('slide_cover', 1)->fieldtype()->preProcessIndex('assets::nested/blue.png'))->toBe('blue.png');
    });

    it('augments nested fields to assets', function () {
        $slides = $this->entry->augmentedValue('slides')->value();
        $slide = $slides[1];

        expect($slide->slide_cover)->toBeInstanceOf(AssetContract::class)
            ->and($slide->slide_cover->id())->toBe('assets::nested/blue.png')
            ->and($slide->slide_cover_index->id())->toBe('assets::red.jpg')
            ->and(assetIds($slide->slide_extras))->toBe(['assets::nested/blue.png', 'assets::red.jpg'])
            ->and($slide->from_gallery->id())->toBe('assets::logo.svg')
            ->and($slides[2]->slide_cover->id())->toBe('assets::green.jpg');
    });

    it('keeps returning the saved value for nested non-asset sources', function () {
        $tiers = $this->entry->augmentedValue('tiers')->value();

        expect($tiers[0]->default_size)->toBe(1);
    });
});

describe('templates', function () {
    it('renders nested asset fields without the tag', function () {
        $template = '{{ slides }}{{ if type == "slide" }}{{ slide_cover:url }};{{ /if }}{{ /slides }}';

        expect($this->render($template, $this->entry))->toBe('/assets/nested/blue.png;/assets/green.jpg;');
    });

    it('renders nested asset fields with the tag', function (string $inner, string $expected) {
        $template = '{{ slides }}{{ if type == "slide" }}'.$inner.';{{ /if }}{{ /slides }}';

        expect($this->render($template, $this->entry))->toBe($expected);
    })->with([
        'single tag' => ['{{ fir:slide_cover /}}', '/assets/nested/blue.png;/assets/green.jpg;'],
        'path' => ['{{ fir:slide_cover:basename }}', 'blue.png;green.jpg;'],
        'pair' => ['{{ fir:slide_cover }}{{ extension }}{{ /fir:slide_cover }}', 'png;jpg;'],
        'index' => ['{{ fir:slide_cover_index:basename }}', 'red.jpg;green.jpg;'],
        'multiple' => ['{{ fir:slide_extras }}{{ basename }},{{ /fir:slide_extras }}', 'blue.png,red.jpg,;;'],
        'top level source' => ['{{ fir:from_gallery:basename }}', 'logo.svg;;'],
        'source in the parent set' => ['{{ captions }}{{ caption }}={{ fir:caption_image:basename }} {{ /captions }}', 'First=blue.png Second=red.jpg ;;'],
    ]);

    it('renders nested non-asset fields with the tag', function () {
        expect($this->render('{{ tiers }}{{ fir:default_size }},{{ /tiers }}', $this->entry))->toBe('M,L,');
    });
});
