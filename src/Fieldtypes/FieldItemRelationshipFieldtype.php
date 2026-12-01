<?php

namespace Eminos\StatamicFieldItemRelationship\Fieldtypes;

use Eminos\StatamicFieldItemRelationship\Support\SourceResolver;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Fields\Fieldtype;
use Statamic\Support\Str;

class FieldItemRelationshipFieldtype extends Fieldtype
{
    protected $categories = ['relationship'];

    protected $icon = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M24 30v-6M6 30h36v12H6V30Zm0-17.5v-1M6 18v-1M6 7V6m36 6.5v-1m0 6.5v-1m0-10V6m0 12h-1M7 18H6M7 6H6m8 0h-1m8 0h-1m1 12h-1m8-12h-1M14 18h-1m15 0h-1m8-12h-1m1 12h-1m8-12h-1"/></svg>';

    public const INPUT_SELECT = 'select';

    public const INPUT_RADIO = 'radio';

    public const INPUT_BUTTON_GROUP = 'button_group';

    public const INPUT_IMAGE_GRID = 'image_grid';

    /**
     * The image grid reuses Statamic's ChoiceGrid UI component, added in Statamic 6.44.
     * On older versions the option is hidden and existing fields fall back to the
     * select dropdown (which still shows thumbnails).
     */
    public const IMAGE_GRID_MIN_STATAMIC = '6.44.0';

    public function defaultValue()
    {
        return $this->isMultiple() ? [] : null;
    }

    /**
     * Pre-process the data before it gets sent to the publish page.
     */
    public function preProcess($data)
    {
        if ($this->isMultiple()) {
            if ($data === null || $data === '') {
                return [];
            }

            return is_array($data) && array_is_list($data) ? $data : [$data];
        }

        // A field that used to be "multiple" may still hold a list.
        if (is_array($data) && array_is_list($data) && $this->config('save_as') !== 'object') {
            return $data[0] ?? null;
        }

        return $data;
    }

    /**
     * Process the data before it gets saved.
     */
    public function process($data)
    {
        if ($this->isMultiple()) {
            if ($data === null || $data === '') {
                return null;
            }

            $values = collect(is_array($data) && array_is_list($data) ? $data : [$data])
                ->reject(fn ($value) => $value === null || $value === '')
                ->values()
                ->all();

            return $values === [] ? null : $values;
        }

        if (is_array($data) && array_is_list($data) && $this->config('save_as') !== 'object') {
            return $data[0] ?? null;
        }

        return $data === '' ? null : $data;
    }

    /**
     * When the source is an assets field, augment to Asset objects so
     * {{ my_field:url }} / {{ glide :src="my_field" }} work out of the box.
     * Other sources keep returning the saved value (use the {{ fir }} tag).
     */
    public function augment($value)
    {
        $resolver = $this->resolver();

        if (! $resolver->isAssetsSource()) {
            return $value;
        }

        return $resolver->resolve($value);
    }

    public function preProcessIndex($data)
    {
        if ($data === null || $data === '' || $data === []) {
            return null;
        }

        $resolver = $this->resolver();

        if ($resolver->isAssetsSource()) {
            return collect($this->isMultiple() ? (array) $data : [$data])
                ->map(function ($value) use ($resolver) {
                    $item = $resolver->resolve($value);

                    // A "multiple" resolver returns a list, even for one value.
                    if (is_array($item)) {
                        $item = $item[0] ?? null;
                    }

                    return $item?->basename() ?? (is_string($value) ? Str::afterLast(Str::afterLast($value, '::'), '/') : null);
                })
                ->filter()
                ->implode(', ');
        }

        return collect(is_array($data) && array_is_list($data) ? $data : [$data])
            ->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value))
            ->implode(', ');
    }

    public function preload()
    {
        $resolver = $this->resolver();

        $meta = [
            'source_fieldtype' => $resolver->sourceFieldtype(),
            'source_value' => null,
            'error_message' => null,
            'assets' => [],
            'option_images' => [],
        ];

        if ($resolver->sourceType() === SourceResolver::SOURCE_GLOBAL) {
            $handle = $resolver->globalSetHandle();

            if (! $resolver->globalSet()) {
                return array_merge($meta, [
                    'error_message' => __('Global set ":handle" not found.', ['handle' => $handle]),
                ]);
            }

            if (! $resolver->sourceField()) {
                return array_merge($meta, [
                    'error_message' => __('Field ":field" not found in global set ":handle".', [
                        'field' => $resolver->sourceHandle(),
                        'handle' => $handle,
                    ]),
                ]);
            }

            // An existing but empty source field is not an error; the field shows "no items".
            $sourceValue = $resolver->normalizedValue() ?? [];

            $meta['source_value'] = $sourceValue;
            $meta['option_images'] = $this->optionImages($resolver, $sourceValue);
        }

        $assetIds = [];

        if ($resolver->isAssetsSource()) {
            $assetIds = $resolver->assetIds($resolver->normalizedValue());
        }

        $assetIds = array_values(array_unique(array_merge($assetIds, array_values(array_filter($meta['option_images'])))));

        $meta['assets'] = $assetIds ? $resolver->assetData($assetIds) : [];

        return $meta;
    }

    /**
     * For object sources with an "option image source", map item index => asset id.
     * Only needed for global sources; sibling values come from the publish form.
     */
    protected function optionImages(SourceResolver $resolver, mixed $sourceValue): array
    {
        $key = $this->config('option_image_source');

        if (! $key || ! is_array($sourceValue) || $resolver->isAssetsSource()) {
            return [];
        }

        $nestedContainer = $this->nestedAssetsContainer($resolver, $key);

        return collect($sourceValue)
            ->map(function ($item) use ($key, $nestedContainer) {
                $image = is_array($item) ? data_get($item, $key) : null;

                if (is_array($image)) {
                    $image = $image[0] ?? null;
                }

                if (! is_string($image) || $image === '') {
                    return null;
                }

                if (Str::contains($image, '::')) {
                    return $image;
                }

                return $nestedContainer ? $nestedContainer.'::'.$image : null;
            })
            ->all();
    }

    /**
     * Find the asset container of an assets field nested inside the source field
     * (e.g. a Grid with an "image" column).
     */
    protected function nestedAssetsContainer(SourceResolver $resolver, string $key): ?string
    {
        $handle = Str::before($key, '.');
        $sourceField = $resolver->sourceField();

        $nested = collect($sourceField?->get('fields', []))
            ->first(fn ($field) => ($field['handle'] ?? null) === $handle);

        if ($container = data_get($nested, 'field.container')) {
            return $container;
        }

        $containers = \Statamic\Facades\AssetContainer::all();

        return $containers->count() === 1 ? $containers->first()->handle() : null;
    }

    protected function configFieldItems(): array
    {
        $globalSets = collect(GlobalSet::all())
            ->mapWithKeys(fn ($globalSet) => [$globalSet->handle() => $globalSet->title()])
            ->toArray();

        return [
            [
                'display' => __('Source'),
                'fields' => [
                    'source_type' => [
                        'type' => 'button_group',
                        'display' => __('Source type'),
                        'instructions' => __('Where is the source field located?'),
                        'options' => [
                            'sibling_or_ancestor' => __('Sibling or ancestor'),
                            'global' => __('Global'),
                        ],
                        'default' => 'sibling_or_ancestor',
                    ],
                    'source_global_set' => [
                        'type' => 'select',
                        'display' => __('Source global set'),
                        'instructions' => __('The global set where the source field is located.'),
                        'if' => [
                            'source_type' => 'global',
                        ],
                        'clearable' => true,
                        'options' => $globalSets,
                    ],
                    'source_field' => [
                        'type' => 'text',
                        'display' => __('Source field'),
                        'instructions' => __('The handle of the field from which to retrieve the items. Can be any field that stores a list (List, Grid, Replicator, Assets, Array, Checkboxes...).'),
                    ],
                ],
            ],
            [
                'display' => __('Options'),
                'fields' => [
                    'option_label_source' => [
                        'type' => 'text',
                        'display' => __('Option label source'),
                        'instructions' => __('If the source field saves its value as an array of objects, which object key should be the label.<br>You can use dot notation to access nested keys.<br>For more advanced use cases, you can use a string literal (\`back ticks\`) and use the `o` variable to access the option value object.'),
                    ],
                    'option_image_source' => [
                        'type' => 'text',
                        'display' => __('Option image source'),
                        'instructions' => __('If the source items are objects (e.g. Grid rows) with an Assets field, the key of that field. It is used to show thumbnails. Not needed when the source itself is an Assets field.'),
                    ],
                    'save_as' => [
                        'type' => 'select',
                        'display' => __('Save as'),
                        'instructions' => __('What should be saved to the field? For Assets sources, use "Value" (the asset ID).'),
                        'options' => [
                            'key' => __('Key'),
                            'value' => __('Value'),
                            'index' => __('Index'),
                            'id' => __('Item ID'),
                            'object_key' => __('Object key (field handle)'),
                            'object' => __('Object'),
                        ],
                    ],
                    'object_key' => [
                        'type' => 'text',
                        'display' => __('Object key'),
                        'instructions' => __('The object key (field handle) to save and use when retrieving the object.'),
                        'if' => [
                            'save_as' => 'contains object',
                        ],
                    ],
                ],
            ],
            [
                'display' => __('Selection'),
                'fields' => [
                    'multiple' => [
                        'type' => 'toggle',
                        'display' => __('Allow multiple'),
                        'instructions' => __('Allow selecting more than one item. The value is saved as a list.'),
                        'default' => false,
                    ],
                    'max_items' => [
                        'type' => 'integer',
                        'display' => __('Max items'),
                        'instructions' => __('The maximum number of items that can be selected.'),
                        'min' => 1,
                        'if' => [
                            'multiple' => true,
                        ],
                    ],
                    'input_type' => [
                        'type' => 'select',
                        'display' => __('Input type'),
                        'instructions' => static::supportsImageGrid()
                            ? __('How the options are presented. Radio buttons become checkboxes when multiple selections are allowed. The image grid shows thumbnails for Assets sources or when an option image source is set.')
                            : __('How the options are presented. Radio buttons become checkboxes when multiple selections are allowed. The image grid input type requires Statamic :version or newer.', ['version' => static::IMAGE_GRID_MIN_STATAMIC]),
                        'options' => array_filter([
                            self::INPUT_SELECT => __('Select dropdown'),
                            self::INPUT_RADIO => __('Radio buttons / Checkboxes'),
                            self::INPUT_BUTTON_GROUP => __('Button group'),
                            self::INPUT_IMAGE_GRID => static::supportsImageGrid() ? __('Image grid') : null,
                        ]),
                        'default' => self::INPUT_SELECT,
                    ],
                    'inline' => [
                        'type' => 'toggle',
                        'display' => __('Inline'),
                        'instructions' => __('Show the radio buttons / checkboxes next to each other.'),
                        'default' => false,
                        'if' => [
                            'input_type' => 'equals radio',
                        ],
                    ],
                    'columns' => [
                        'type' => 'integer',
                        'display' => __('Columns'),
                        'instructions' => __('How many images per row.'),
                        'default' => 4,
                        'min' => 1,
                        'if' => [
                            'input_type' => 'equals image_grid',
                        ],
                        // Kept (so saved values survive) but hidden when the image grid isn't available.
                        'visibility' => static::supportsImageGrid() ? 'visible' : 'hidden',
                    ],
                    'aspect_ratio' => [
                        'type' => 'select',
                        'display' => __('Aspect ratio'),
                        'options' => [
                            '1/1' => '1:1',
                            '4/3' => '4:3',
                            '3/2' => '3:2',
                            '16/9' => '16:9',
                            '3/4' => '3:4',
                        ],
                        'default' => '4/3',
                        'if' => [
                            'input_type' => 'equals image_grid',
                        ],
                        // Kept (so saved values survive) but hidden when the image grid isn't available.
                        'visibility' => static::supportsImageGrid() ? 'visible' : 'hidden',
                    ],
                    'show_labels' => [
                        'type' => 'toggle',
                        'display' => __('Show labels'),
                        'instructions' => __('Show the option label (or file name) below each image.'),
                        'default' => true,
                        'if' => [
                            'input_type' => 'equals image_grid',
                        ],
                        // Kept (so saved values survive) but hidden when the image grid isn't available.
                        'visibility' => static::supportsImageGrid() ? 'visible' : 'hidden',
                    ],
                ],
            ],
        ];
    }

    /**
     * Whether the running Statamic version ships the ChoiceGrid component used by the image grid.
     */
    public static function supportsImageGrid(?string $version = null): bool
    {
        $version ??= \Statamic\Statamic::version();

        // Unknown or dev versions (e.g. "dev-main", "6.x-dev"): assume the latest.
        if (! $version || ! preg_match('/^v?(\d+\.\d+(\.\d+)?)/', $version, $matches)) {
            return true;
        }

        return version_compare($matches[1], static::IMAGE_GRID_MIN_STATAMIC, '>=');
    }

    public function isMultiple(): bool
    {
        return (bool) $this->config('multiple', false);
    }

    public function resolver(?string $site = null): SourceResolver
    {
        return new SourceResolver(
            $this->config(),
            $this->field?->parent(),
            $site ?? $this->resolveSiteHandle(),
            $this->field,
        );
    }

    protected function resolveSiteHandle(): ?string
    {
        $parent = $this->field?->parent();

        if ($parent && method_exists($parent, 'site')) {
            $site = $parent->site();

            if ($site instanceof \Statamic\Sites\Site) {
                return $site->handle();
            }

            if (is_string($site)) {
                return $site;
            }
        }

        if ($parent && method_exists($parent, 'locale') && is_string($parent->locale())) {
            return $parent->locale();
        }

        return optional(Site::selected())->handle() ?? optional(Site::current())->handle();
    }
}
