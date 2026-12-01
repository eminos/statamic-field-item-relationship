<?php

namespace Eminos\StatamicFieldItemRelationship\Tags;

use Eminos\StatamicFieldItemRelationship\Support\SourceResolver;
use Statamic\Contracts\Data\Augmentable;
use Statamic\Facades\GlobalSet;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

class FieldItemRelationshipTag extends Tags
{
    protected static $handle = 'fir';

    /**
     * {{ fir:field }}, {{ fir:field:path.to.key }}, {{ fir:global_set:field:path }}
     * and {{ fir field="..." path="..." }}.
     */
    public function wildcard($inputString)
    {
        [$fieldName, $path] = $this->parseInput($inputString);

        if (! $fieldName) {
            return null;
        }

        [$resolver, $value, $context] = $this->resolverFor($fieldName);

        if (! $resolver || $value === null || $value === '' || $value === []) {
            return null;
        }

        $target = $resolver->resolve($value, $context);

        if ($path === null || $path === '') {
            return $this->output($target);
        }

        if ($resolver->isMultiple()) {
            return collect($target)->map(fn ($item) => $this->extract($item, $path))->all();
        }

        return $this->extract($target, $path);
    }

    public function index()
    {
        return $this->wildcard('index');
    }

    protected function parseInput(string $inputString): array
    {
        if ($inputString === 'index') {
            return [$this->params->get('field'), $this->params->get('path')];
        }

        $inputParts = explode(':', $inputString, 3);

        // Three or more parts could either be global_set:field:path or field:path:path.
        if (count($inputParts) === 3 && $this->isGlobalReference($inputParts[0])) {
            return [$inputParts[0].':'.$inputParts[1], str_replace(':', '.', $inputParts[2])];
        }

        // Two parts: global_set:field, unless the first part is a field in the current context.
        if (count($inputParts) === 2 && $this->isGlobalReference($inputParts[0])) {
            return [$inputParts[0].':'.$inputParts[1], $this->params->get('path')];
        }

        $fieldName = array_shift($inputParts);

        return [$fieldName, str_replace(':', '.', implode('.', $inputParts)) ?: $this->params->get('path')];
    }

    protected function isGlobalReference(string $handle): bool
    {
        // Globals are injected into the context too, so only a real field value takes precedence.
        return ! ($this->context->get($handle) instanceof Value) && (bool) GlobalSet::find($handle);
    }

    /**
     * Assets render as their URL when used as a single tag, and expose their
     * fields when used as a tag pair.
     */
    protected function output(mixed $target): mixed
    {
        if ($target instanceof Augmentable) {
            return $this->isPair ? $target->toAugmentedArray() : (string) $target;
        }

        if (is_array($target) && array_is_list($target) && collect($target)->contains(fn ($item) => $item instanceof Augmentable)) {
            return $this->isPair
                ? collect($target)->map(fn ($item) => $item instanceof Augmentable ? $item->toAugmentedArray() : $item)->all()
                : collect($target)->map(fn ($item) => (string) $item)->implode(', ');
        }

        return $target;
    }

    /**
     * @return array{0: ?SourceResolver, 1: mixed, 2: mixed}
     */
    protected function resolverFor(string $fieldName): array
    {
        if (str_contains($fieldName, ':')) {
            [$globalHandle, $handle] = explode(':', $fieldName, 2);

            if (! $global = GlobalSet::find($globalHandle)) {
                return [null, null, null];
            }

            $field = $global->blueprint()?->field($handle);
            $variables = $global->inCurrentSite() ?? $global->inDefaultSite();

            if (! $field || ! $variables) {
                return [null, null, null];
            }

            $resolver = new SourceResolver($field->config(), $variables, $variables->locale());

            return [$resolver, $variables->get($handle), null];
        }

        $contextValue = $this->context->get($fieldName);

        if (! $contextValue instanceof Value || ! $field = $contextValue->field()) {
            return [null, null, null];
        }

        $resolver = new SourceResolver(
            $field->config(),
            $field->parent(),
            $this->siteOf($field->parent()),
            $field,
        );

        return [$resolver, $contextValue->raw(), $this->context];
    }

    protected function siteOf(mixed $parent): ?string
    {
        if ($parent && method_exists($parent, 'locale')) {
            $locale = $parent->locale();

            return is_string($locale) ? $locale : null;
        }

        return null;
    }

    protected function extract(mixed $item, string $path): mixed
    {
        if ($item instanceof Augmentable) {
            $value = data_get($item->toAugmentedArray(), $path);

            return $value instanceof Value ? $value->value() : $value;
        }

        return data_get($item, $path);
    }
}
