<?php

namespace Eminos\StatamicFieldItemRelationship\Support;

use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Fields\Field;
use Statamic\Support\Str;

/**
 * Resolves the source field of a Field Item Relationship field and the
 * source item(s) a saved value points at.
 *
 * Used by the fieldtype (preload / augmentation) and the {{ fir }} tag, so
 * the rules for "what does this saved value refer to" live in one place.
 */
class SourceResolver
{
    public const SOURCE_SIBLING = 'sibling_or_ancestor';

    public const SOURCE_GLOBAL = 'global';

    protected ?Field $sourceField = null;

    protected bool $sourceFieldResolved = false;

    /**
     * The Grid / Replicator / Bard field (and row index) whose row holds the
     * source field, when the source is nested. Null for top level sources.
     */
    protected ?Field $sourceContainer = null;

    /**
     * @param  array  $config  The FIR field config.
     * @param  mixed  $parent  The data object the FIR field lives on (entry, term, global variables...).
     * @param  string|null  $site  Site handle used for global sets.
     * @param  Field|null  $field  The FIR field itself. Needed to find sources next to a
     *                             FIR field that is nested in a Grid row / Replicator set.
     */
    public function __construct(
        protected array $config,
        protected mixed $parent = null,
        protected ?string $site = null,
        protected ?Field $field = null,
    ) {
    }

    public static function forField(Field $field, ?string $site = null): static
    {
        return new static($field->config(), $field->parent(), $site, $field);
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function sourceType(): string
    {
        return $this->config('source_type') ?: self::SOURCE_SIBLING;
    }

    public function sourceHandle(): ?string
    {
        return $this->config('source_field');
    }

    public function saveAs(): ?string
    {
        return $this->config('save_as');
    }

    public function isMultiple(): bool
    {
        return (bool) $this->config('multiple', false);
    }

    public function globalSetHandle(): ?string
    {
        // `source_global` is accepted for backwards compatibility with older configs.
        return $this->config('source_global_set') ?: $this->config('source_global');
    }

    public function globalSet()
    {
        $handle = $this->globalSetHandle();

        return $handle ? GlobalSet::find($handle) : null;
    }

    /**
     * The localized global variables for the configured global set.
     */
    public function globalVariables()
    {
        if (! $set = $this->globalSet()) {
            return null;
        }

        $site = $this->site
            ?? optional(Site::current())->handle()
            ?? optional(Site::default())->handle();

        return $set->in($site) ?? $set->inDefaultSite();
    }

    /**
     * The blueprint field definition of the source field, if it can be found.
     */
    public function sourceField(): ?Field
    {
        if ($this->sourceFieldResolved) {
            return $this->sourceField;
        }

        $this->sourceFieldResolved = true;

        if (! $handle = $this->sourceHandle()) {
            return null;
        }

        if ($this->sourceType() === self::SOURCE_GLOBAL) {
            return $this->sourceField = optional($this->globalSet())->blueprint()?->field($handle);
        }

        return $this->sourceField = $this->nestedSourceField($handle) ?? $this->parentBlueprint()?->field($handle);
    }

    /**
     * Look for the source field next to a nested FIR field: first in its own
     * Grid row / Replicator set, then in the rows / sets of its ancestors.
     */
    protected function nestedSourceField(string $handle): ?Field
    {
        $child = $this->field;

        while ($child && $container = $child->parentField()) {
            if ($found = $this->siblingFields($container, $child)->get($handle)) {
                // The child carries the row index of this container.
                $this->sourceContainer = $child;

                return $found;
            }

            $child = $container;
        }

        return null;
    }

    /**
     * The field definitions that live in the same row / set as $child.
     */
    protected function siblingFields(Field $container, Field $child): \Illuminate\Support\Collection
    {
        $fieldtype = $container->fieldtype();
        $index = $child->parentIndex() ?? -1;

        if (method_exists($fieldtype, 'flattenedSetsConfig')) {
            // Replicator / Bard: the set this row uses, or else the set that defines the child.
            $type = data_get($this->rowValues($child), 'type');

            $set = collect($fieldtype->flattenedSetsConfig())
                ->keys()
                ->map(fn ($set) => [$set, $fieldtype->fields($set, $index)->all()])
                ->filter(fn ($set) => $set[1]->has($child->handle()))
                ->sortByDesc(fn ($set) => $set[0] === $type)
                ->first();

            return $set[1] ?? collect();
        }

        if (method_exists($fieldtype, 'fields')) {
            return $fieldtype->fields($index)->all();
        }

        return collect();
    }

    /**
     * The stored values of the row / set that $child lives in.
     */
    protected function rowValues(Field $child): ?array
    {
        $container = $child->parentField();
        $index = $child->parentIndex();

        // Bard indexes do not map onto the stored ProseMirror nodes.
        if (! $container || $index === null || $index < 0 || $container->type() === 'bard') {
            return null;
        }

        if ($container->parentField()) {
            $rows = data_get($this->rowValues($container), $container->handle());
        } else {
            $rows = $this->parent && method_exists($this->parent, 'get') ? $this->parent->get($container->handle()) : null;
        }

        $row = is_array($rows) ? ($rows[$index] ?? null) : null;

        return is_array($row) ? $row : null;
    }

    public function sourceFieldtype(): ?string
    {
        return $this->sourceField()?->type();
    }

    public function isAssetsSource(): bool
    {
        return $this->sourceFieldtype() === 'assets';
    }

    /**
     * The raw, stored value of the source field.
     *
     * @param  mixed  $context  Optional source of sibling values (e.g. an Antlers context or array).
     */
    public function rawValue(mixed $context = null): mixed
    {
        $handle = $this->sourceHandle();

        if (! $handle) {
            return null;
        }

        if ($this->sourceType() === self::SOURCE_GLOBAL) {
            return optional($this->globalVariables())->get($handle);
        }

        if ($context !== null) {
            return $this->valueFromContext($context, $handle);
        }

        $this->sourceField();

        if ($this->sourceContainer) {
            return data_get($this->rowValues($this->sourceContainer), $handle);
        }

        if ($this->parent && method_exists($this->parent, 'get')) {
            return $this->parent->get($handle);
        }

        return null;
    }

    /**
     * The source value in the same shape the control panel sees it.
     * Asset paths are converted to asset IDs (container::path) so values
     * saved from sibling and global sources are identical.
     */
    public function normalizedValue(mixed $context = null): mixed
    {
        $raw = $this->rawValue($context);

        if ($this->isAssetsSource()) {
            return $this->assetIds($raw);
        }

        return $raw;
    }

    /**
     * Resolve a saved FIR value to the source item(s) it refers to.
     * Returns an array of items when the field is configured as multiple.
     */
    public function resolve(mixed $value, mixed $context = null): mixed
    {
        if ($this->isMultiple()) {
            // A single item (scalar or object) may be left over from before the field became "multiple".
            return collect(is_array($value) && array_is_list($value) ? $value : ($value === null || $value === '' ? [] : [$value]))
                ->map(fn ($single) => $this->resolveSingle($single, $context))
                ->reject(fn ($item) => $item === null)
                ->values()
                ->all();
        }

        if (is_array($value) && array_is_list($value) && ! in_array($this->saveAs(), ['object'])) {
            $value = $value[0] ?? null;
        }

        return $this->resolveSingle($value, $context);
    }

    protected function resolveSingle(mixed $value, mixed $context = null): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $source = $this->rawValue($context);
        $items = collect(is_iterable($source) ? $source : []);

        $item = match ($this->saveAs()) {
            'value' => $value,
            'index', 'key' => $items->get($value),
            'id' => $items->first(fn ($item) => is_array($item) && (($item['id'] ?? null) === $value || ($item['_id'] ?? null) === $value)),
            'object_key' => $items->first(fn ($item) => is_array($item) && data_get($item, $this->config('object_key')) === $value),
            'object' => $this->resolveObject($value, $items),
            default => null,
        };

        if ($item !== null && $this->isAssetsSource()) {
            return $this->toAsset($item);
        }

        return $item;
    }

    protected function resolveObject(mixed $value, $items): mixed
    {
        $key = $this->config('object_key');

        if (! $key || ! is_array($value)) {
            return $value;
        }

        $needle = data_get($value, $key);

        return $items->first(fn ($item) => is_array($item) && data_get($item, $key) === $needle) ?? $value;
    }

    /**
     * Convert asset paths / IDs into asset IDs (container::path).
     */
    public function assetIds(mixed $values): array
    {
        if ($values === null || $values === '') {
            return [];
        }

        return collect(is_array($values) ? $values : [$values])
            ->map(fn ($value) => $this->assetId($value))
            ->filter()
            ->values()
            ->all();
    }

    public function assetId(mixed $value): ?string
    {
        if ($value instanceof AssetContract) {
            return $value->id();
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        if (Str::contains($value, '::')) {
            return $value;
        }

        $container = $this->assetContainer();

        return $container ? $container->handle().'::'.$value : null;
    }

    public function toAsset(mixed $value): ?AssetContract
    {
        if ($value instanceof AssetContract) {
            return $value;
        }

        $id = $this->assetId($value);

        return $id ? Asset::find($id) : null;
    }

    /**
     * Lightweight asset data for the control panel (thumbnails, labels).
     */
    public function assetData(array $ids): array
    {
        return collect($ids)
            ->mapWithKeys(function ($id) {
                $asset = Asset::find($id);

                if (! $asset) {
                    return [$id => ['id' => $id, 'invalid' => true, 'basename' => Str::afterLast(Str::afterLast($id, '::'), '/')]];
                }

                return [$id => static::assetPayload($asset)];
            })
            ->all();
    }

    public static function assetPayload(AssetContract $asset): array
    {
        $isImage = $asset->isImage();
        $isSvg = $asset->isSvg();

        return [
            'id' => $asset->id(),
            'basename' => $asset->basename(),
            'url' => $asset->url(),
            'extension' => $asset->extension(),
            'is_image' => $isImage,
            'is_svg' => $isSvg,
            'alt' => $asset->get('alt'),
            'thumbnail' => match (true) {
                $isSvg => $asset->url(),
                $isImage => cp_route('assets.thumbnails.show', [
                    'encoded_asset' => base64_encode($asset->id()),
                    'size' => 'small',
                ]),
                default => null,
            },
        ];
    }

    protected function assetContainer()
    {
        $field = $this->sourceField();

        if ($field && $handle = $field->get('container')) {
            return AssetContainer::find($handle);
        }

        $containers = AssetContainer::all();

        return $containers->count() === 1 ? $containers->first() : null;
    }

    protected function parentBlueprint()
    {
        if ($this->parent && method_exists($this->parent, 'blueprint')) {
            return $this->parent->blueprint();
        }

        return null;
    }

    protected function valueFromContext(mixed $context, string $handle): mixed
    {
        if (is_object($context) && method_exists($context, 'raw')) {
            return $context->raw($handle);
        }

        $value = data_get($context, $handle);

        if (is_object($value) && method_exists($value, 'raw')) {
            return $value->raw();
        }

        return $value;
    }
}
