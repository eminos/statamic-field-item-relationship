<template>
    <div class="field-item-relationship-fieldtype" :data-input-type="inputType">
        <!-- Image grid (reuses Statamic's ChoiceGrid, the same UI as the Image Choice fieldtype) -->
        <template v-if="inputType === 'image_grid'">
            <div v-if="options.length" class="flex flex-col gap-2">
                <ChoiceGrid
                    :key="renderKey"
                    :model-value="choiceGridValue"
                    :options="choiceGridOptions"
                    :multiple="multiple"
                    :name="inputName"
                    :label="config.display || handle"
                    :columns="gridColumns"
                    :aspect-ratio="config.aspect_ratio || '4/3'"
                    gap="sm"
                    :disabled="isReadOnly"
                    @update:model-value="onSelect"
                />
                <div v-if="(hasSelection || maxItems) && !isReadOnly" class="flex items-center justify-between gap-2">
                    <Description v-if="multiple && maxItems" :text="selectionCountText" />
                    <span v-else />
                    <Button v-if="hasSelection" size="sm" variant="ghost" icon="x" :text="__('Clear')" @click="clear" />
                </div>
            </div>
            <Description v-else :text="noOptionsText" />
        </template>

        <!-- Radio buttons / checkboxes -->
        <template v-else-if="inputType === 'radio'">
            <template v-if="options.length">
                <CheckboxGroup
                    v-if="multiple"
                    :key="renderKey"
                    :model-value="selectedValues"
                    :appearance="config.inline ? 'inline' : 'default'"
                    :name="inputName"
                    @update:model-value="onSelect"
                >
                    <Checkbox
                        v-for="option in options"
                        :key="option.value"
                        :id="`${id}_${option.value}`"
                        :value="option.value"
                        :label="option.plainLabel"
                        :read-only="isReadOnly"
                    />
                </CheckboxGroup>
                <RadioGroup
                    v-else
                    :model-value="selectedValue"
                    :appearance="config.inline ? 'inline' : 'default'"
                    :name="inputName"
                    @update:model-value="onSelect"
                >
                    <Radio
                        v-for="option in options"
                        :key="option.value"
                        :id="`${id}_${option.value}`"
                        :value="option.value"
                        :label="option.plainLabel"
                        :read-only="isReadOnly"
                    />
                </RadioGroup>
                <div v-if="!multiple && hasSelection && !isReadOnly" class="mt-2">
                    <Button size="xs" variant="ghost" icon="x" :text="__('Clear')" @click="clear" />
                </div>
            </template>
            <Description v-else :text="noOptionsText" />
        </template>

        <!-- Button group -->
        <template v-else-if="inputType === 'button_group'">
            <ToggleGroup
                v-if="options.length"
                :key="renderKey"
                :model-value="multiple ? selectedValues : selectedValue"
                :multiple="multiple"
                @update:model-value="onSelect"
            >
                <ToggleItem
                    v-for="option in options"
                    :key="option.value"
                    :value="option.value"
                    :label="option.plainLabel"
                    :disabled="isReadOnly"
                />
            </ToggleGroup>
            <Description v-else :text="noOptionsText" />
        </template>

        <!-- Select dropdown (default) -->
        <Combobox
            v-else
            :model-value="multiple ? selectedValues : selectedValue"
            :options="options"
            :multiple="multiple"
            :max-selections="maxItems"
            :searchable="options.length > 8"
            :clearable="true"
            :label-html="true"
            :read-only="isReadOnly"
            @update:model-value="onSelect"
        >
            <template #no-options>
                <div class="my-2 px-2 text-sm" v-text="noOptionsText" />
            </template>
            <template #option="option">
                <div class="flex items-center gap-2">
                    <img
                        v-if="option.image"
                        :src="option.image"
                        alt=""
                        class="size-7 shrink-0 rounded-sm object-cover"
                        loading="lazy"
                    />
                    <span v-html="option.label" />
                </div>
            </template>
            <template #selected-option="{ option }">
                <div class="flex items-center gap-2">
                    <img
                        v-if="option.image"
                        :src="option.image"
                        alt=""
                        class="size-6 shrink-0 rounded-sm object-cover"
                    />
                    <span v-html="option.label" />
                </div>
            </template>
        </Combobox>

        <ErrorMessage v-if="errorMessage" :text="errorMessage" class="mt-2" />
    </div>
</template>

<script setup>
import { computed, getCurrentInstance, ref, watch } from 'vue';
import { assetCache, rememberAssets, requestAssets } from '../assetStore.js';
import { Fieldtype } from '@statamic/cms';
import {
    Button,
    Checkbox,
    CheckboxGroup,
    ChoiceGrid,
    Combobox,
    Description,
    ErrorMessage,
    Radio,
    RadioGroup,
    ToggleGroup,
    ToggleItem,
    injectPublishContext,
} from '@statamic/cms/ui';
import {
    buildItems,
    configError,
    indexOfSaved,
    isEmpty,
    isPlainObject,
    itemsAreAssets,
    itemsAreObjects,
    limitSelection,
    optionImageRef,
    optionLabel,
    resolveSiblingValue,
    savedValueFor,
    thumbnailFor,
} from '../core.js';

const emit = defineEmits(Fieldtype.emits);
const props = defineProps(Fieldtype.props);
const { expose, update, isReadOnly, name, defineReplicatorPreview } = Fieldtype.use(emit, props);
defineExpose(expose);

// Native radio/checkbox inputs are grouped by name across the whole page. The same field
// can appear many times (Replicator sets, Grid rows), so the name must be unique per instance.
const uid = Math.random().toString(36).slice(2, 9);
const inputName = computed(() => `${props.fieldPathPrefix ? props.fieldPathPrefix + '.' : ''}${name.value}--${uid}`);

const __ = (key, replacements) => (window.__ ? window.__(key, replacements) : key);

const publish = injectPublishContext?.() ?? null;
const config = computed(() => props.config || {});
const meta = computed(() => props.meta || {});

const isGlobalSource = computed(() => config.value.source_type === 'global');
const multiple = computed(() => Boolean(config.value.multiple));
const maxItems = computed(() => {
    const max = parseInt(config.value.max_items, 10);
    return multiple.value && Number.isInteger(max) && max > 0 ? max : null;
});
// The image grid uses Statamic's ChoiceGrid (Statamic 6.44+). On older versions the import
// resolves to undefined, so fall back to the select dropdown, which also shows thumbnails.
const supportsImageGrid = Boolean(ChoiceGrid);
const inputType = computed(() => {
    const type = config.value.input_type || 'select';
    return type === 'image_grid' && !supportsImageGrid ? 'select' : type;
});
const gridColumns = computed(() => {
    const columns = parseInt(config.value.columns, 10);
    return Number.isInteger(columns) && columns > 0 ? columns : 4;
});

// ---------------------------------------------------------------------------
// Source
// ---------------------------------------------------------------------------

const publishValues = computed(() => publish?.values?.value ?? {});

// `fieldPathPrefix` is the path of the containing row/set (e.g. "slides.0"), without our handle.
const ownPathKeys = computed(() => [
    ...(props.fieldPathPrefix ? String(props.fieldPathPrefix).split('.') : []),
    props.handle,
]);

const siblingValue = computed(() =>
    resolveSiblingValue(publishValues.value, ownPathKeys.value, config.value.source_field),
);

const sourceFound = computed(() => isGlobalSource.value || siblingValue.value !== undefined);

const sourceValue = computed(() => (isGlobalSource.value ? meta.value.source_value : siblingValue.value));

const sourceIsObject = computed(() => isPlainObject(sourceValue.value));

const items = computed(() => buildItems(sourceValue.value));

const objects = computed(() => itemsAreObjects(items.value));

const isAssets = computed(() => itemsAreAssets(items.value, meta.value.source_fieldtype));

// ---------------------------------------------------------------------------
// Assets (thumbnails)
// ---------------------------------------------------------------------------

rememberAssets(meta.value.assets);

const assets = computed(() => assetCache);

const imageRefs = computed(() =>
    items.value.map((item, index) =>
        optionImageRef(item, index, {
            isAssets: isAssets.value,
            imageSource: config.value.option_image_source,
            optionImages: meta.value.option_images,
        }),
    ),
);

const instance = getCurrentInstance();
const http = () => instance?.proxy?.$axios ?? window.Statamic?.$app?.config?.globalProperties?.$axios ?? null;

watch(
    () => imageRefs.value.filter((ref) => ref && ref.includes('::') && !assetCache[ref]),
    (ids) => requestAssets(ids, http(), typeof window.cp_url === 'function' ? window.cp_url('assets-fieldtype') : null),
    { immediate: true },
);

// ---------------------------------------------------------------------------
// Options
// ---------------------------------------------------------------------------

function stripHtml(html) {
    const div = document.createElement('div');
    div.innerHTML = html;
    return (div.textContent || div.innerText || '').trim();
}

const options = computed(() =>
    items.value.map((item, index) => {
        const ref = imageRefs.value[index];
        const asset = ref ? assets.value[ref] : null;
        const label = optionLabel(item, config.value.option_label_source, { config: config.value, asset });

        return {
            value: String(index),
            label,
            plainLabel: stripHtml(label),
            image: thumbnailFor(ref, assets.value),
        };
    }),
);

const choiceGridOptions = computed(() =>
    options.value.map((option) => ({
        value: option.value,
        label: config.value.show_labels === false ? null : option.plainLabel,
        image: option.image,
    })),
);

// ---------------------------------------------------------------------------
// Selection
// ---------------------------------------------------------------------------

const matchOptions = computed(() => ({
    saveAs: config.value.save_as,
    objectKey: config.value.object_key,
    sourceIsObject: sourceIsObject.value,
    itemsAreObjects: objects.value,
    isAssets: isAssets.value,
}));

const savedValues = computed(() => {
    if (isEmpty(props.value)) return [];
    if (multiple.value) return Array.isArray(props.value) ? props.value : [props.value];
    return [props.value];
});

const selectedValues = computed(() =>
    savedValues.value
        .map((saved) => indexOfSaved(saved, items.value, matchOptions.value))
        .filter((index) => index >= 0)
        .map(String),
);

const selectedValue = computed(() => selectedValues.value[0] ?? null);

const choiceGridValue = computed(() => (multiple.value ? selectedValues.value : selectedValue.value));

const hasSelection = computed(() => selectedValues.value.length > 0);

const selectionCountText = computed(() => __(':count of :max selected', { count: selectedValues.value.length, max: maxItems.value }));

function valueForOption(optionValue) {
    const index = parseInt(optionValue, 10);
    return savedValueFor(items.value[index], index, matchOptions.value);
}

// Bumped to re-render native inputs when a selection is rejected (e.g. max items reached),
// otherwise the browser would keep the rejected checkbox checked.
const renderKey = ref(0);

function onSelect(selection) {
    if (isReadOnly.value) return;

    if (multiple.value) {
        const requested = (Array.isArray(selection) ? selection : []).map(String);

        // Some inputs (e.g. ToggleGroup) echo the model back on every prop change;
        // ignore no-op updates to avoid an update loop.
        if (sameSelection(requested, selectedValues.value)) return;

        const next = limitSelection(selectedValues.value, requested, maxItems.value);
        if (next.length !== requested.length) renderKey.value++;
        const values = next.map(valueForOption).filter((value) => value !== null && value !== undefined);
        update(values.length ? values : null);
        return;
    }

    if (selection === null || selection === undefined || selection === '') {
        if (hasSelection.value) update(null);
        return;
    }

    if (String(selection) === selectedValue.value) return;

    update(valueForOption(selection));
}

function sameSelection(a, b) {
    return a.length === b.length && a.every((value, index) => value === b[index]);
}

function clear() {
    update(null);
}

defineReplicatorPreview(() =>
    selectedValues.value.map((index) => options.value[index]?.plainLabel).filter(Boolean).join(', '),
);

// ---------------------------------------------------------------------------
// Messages
// ---------------------------------------------------------------------------

const noOptionsText = computed(() => `Source field "${config.value.source_field}" has no items.`);

const errorMessage = computed(() => {
    const error = configError({
        config: config.value,
        sourceValue: sourceValue.value,
        items: items.value,
        sourceFound: sourceFound.value,
        globalError: meta.value.error_message,
        isAssets: isAssets.value,
    });

    if (error) return error;

    if (inputType.value === 'image_grid' && items.value.length && !isAssets.value && !config.value.option_image_source) {
        return 'The image grid needs an Assets source field or an "Option image source".';
    }

    return null;
});
</script>
