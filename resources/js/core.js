/**
 * Pure helpers for the Field Item Relationship fieldtype.
 * Kept free of Vue/Statamic so they can be unit tested.
 */
import { get } from './helpers.js';

export const ASSET_ID_PATTERN = /^[^:\s]+::.+/;

export function isEmpty(value) {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

export function isPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/**
 * Resolve the source value for a "sibling or ancestor" source.
 * Walks up from the field's own location in the publish values, so a FIR
 * field inside a Grid row / Replicator set can point at a field in the same
 * row, a parent row or the top level.
 *
 * @param {Object} values       The publish container values.
 * @param {String[]} pathKeys   The field's path keys, e.g. ['grid', '0', 'fir_field'].
 * @param {String} handle       The source field handle.
 */
export function resolveSiblingValue(values, pathKeys, handle) {
    if (!values || !handle) return undefined;

    const keys = Array.isArray(pathKeys) && pathKeys.length ? pathKeys.slice(0, -1) : [];

    for (let depth = keys.length; depth >= 0; depth--) {
        let container = values;
        let found = true;

        for (const key of keys.slice(0, depth)) {
            if (container === null || container === undefined || typeof container !== 'object') {
                found = false;
                break;
            }
            container = container[key];
        }

        if (found && container && typeof container === 'object' && !Array.isArray(container) && handle in container) {
            return container[handle];
        }
    }

    return undefined;
}

/**
 * Turn the source value into a list of items. Objects become {key, value} pairs.
 */
export function buildItems(sourceValue) {
    if (isEmpty(sourceValue)) return [];

    if (isPlainObject(sourceValue)) {
        return Object.keys(sourceValue).map((key) => ({ key, value: sourceValue[key] }));
    }

    if (Array.isArray(sourceValue)) return sourceValue;

    // A single scalar (e.g. an Assets field limited to one file).
    return [sourceValue];
}

export function itemsAreObjects(items) {
    return items.length > 0 && isPlainObject(items[0]);
}

export function itemsAreAssets(items, sourceFieldtype) {
    if (sourceFieldtype === 'assets') return true;
    if (sourceFieldtype && sourceFieldtype !== 'assets') return false;

    return items.length > 0 && items.every((item) => typeof item === 'string' && ASSET_ID_PATTERN.test(item));
}

/**
 * Compute the display label of an item.
 */
export function optionLabel(item, labelSource, { config = {}, asset = null } = {}) {
    if (labelSource) {
        if (labelSource.startsWith('`') && labelSource.endsWith('`')) {
            try {
                const o = item;
                // eslint-disable-next-line no-new-func
                return String(new Function('o', `return ${labelSource};`).call({ config }, o));
            } catch (e) {
                return String(labelSource);
            }
        }

        const label = get(item, labelSource, undefined);

        if (label !== undefined && label !== null) return String(label);
    }

    if (asset && asset.basename) return asset.basename;

    if (typeof item === 'string' && ASSET_ID_PATTERN.test(item)) {
        return item.split('::').pop().split('/').pop();
    }

    if (isPlainObject(item)) {
        if (item.key !== undefined && item.value !== undefined && Object.keys(item).length === 2) {
            return isPlainObject(item.value) ? String(item.key) : String(item.value);
        }

        return JSON.stringify(item);
    }

    return String(item);
}

/**
 * The value that should be saved when the item at `index` is selected.
 */
export function savedValueFor(item, index, { saveAs, objectKey, sourceIsObject = false, itemsAreObjects: objects = false } = {}) {
    if (item === undefined) return null;

    switch (saveAs) {
        case 'key':
            return sourceIsObject ? item.key : index;
        case 'value':
            return sourceIsObject ? item.value : item;
        case 'index':
            return index;
        case 'id':
            return objects ? (item._id ?? item.id ?? null) : null;
        case 'object_key':
            return objects ? (get(item, objectKey) ?? null) : null;
        case 'object':
            return item;
        default:
            return null;
    }
}

function sameAsset(a, b) {
    if (typeof a !== 'string' || typeof b !== 'string') return false;
    if (a === b) return true;

    // Tolerate legacy values saved as a plain path (e.g. "red.jpg" vs "assets::red.jpg").
    const pathA = a.includes('::') ? a.split('::').slice(1).join('::') : a;
    const pathB = b.includes('::') ? b.split('::').slice(1).join('::') : b;

    return pathA === pathB;
}

/**
 * Find the index of the item that a saved value refers to. Returns -1 when not found.
 */
export function indexOfSaved(saved, items, { saveAs, objectKey, sourceIsObject = false, isAssets = false } = {}) {
    if (isEmpty(saved) || !items.length) return -1;

    switch (saveAs) {
        case 'key':
            if (sourceIsObject) return items.findIndex((item) => item.key === saved);
            return toIndex(saved, items);
        case 'index':
            return toIndex(saved, items);
        case 'value':
            if (sourceIsObject) return items.findIndex((item) => item.value === saved);
            if (isAssets) return items.findIndex((item) => sameAsset(item, saved));
            return items.findIndex((item) => item === saved);
        case 'id': {
            const id = isPlainObject(saved) ? (saved._id ?? saved.id) : saved;
            return items.findIndex((item) => isPlainObject(item) && (item._id === id || item.id === id));
        }
        case 'object_key':
            return items.findIndex((item) => get(item, objectKey) === saved);
        case 'object': {
            if (!objectKey) return items.findIndex((item) => JSON.stringify(item) === JSON.stringify(saved));
            const needle = isPlainObject(saved) ? get(saved, objectKey) : saved;
            return items.findIndex((item) => get(item, objectKey) === needle);
        }
        default:
            return -1;
    }
}

function toIndex(saved, items) {
    const index = typeof saved === 'number' ? saved : /^\d+$/.test(String(saved)) ? parseInt(saved, 10) : NaN;

    return Number.isInteger(index) && index >= 0 && index < items.length ? index : -1;
}

/**
 * Validate the configuration against the shape of the source data.
 * Returns an error message, or null when everything is fine.
 */
export function configError({ config, sourceValue, items, sourceFound, globalError, isAssets }) {
    const field = config.source_field;
    const saveAs = config.save_as;

    if (config.source_type === 'global' && globalError) return globalError;

    if (config.source_type !== 'global' && !sourceFound) {
        return `The source field "${field}" could not be found.`;
    }

    if (isEmpty(sourceValue)) return null;

    if (!saveAs) return 'Please choose what to "Save as" in the field configuration.';

    if (isAssets && !['value', 'index'].includes(saveAs)) {
        return `The source field "${field}" is an Assets field. Please set "Save as" to "Value" (recommended) or "Index".`;
    }

    if (isPlainObject(sourceValue) && !['key', 'value'].includes(saveAs)) {
        return `The source field "${field}" data is an object. Please set the "Save as" to "Key" or "Value".`;
    }

    if (!isPlainObject(sourceValue) && !itemsAreObjects(items) && !['value', 'index'].includes(saveAs)) {
        return `The source field "${field}" data is a simple array of strings. Please set the "Save as" to "Value" or "Index".`;
    }

    if (!isPlainObject(sourceValue) && itemsAreObjects(items) && saveAs === 'value') {
        return `The source field "${field}" data is an array of objects. To save the entire object, please set the "Save as" option to "Object" instead of "Value".`;
    }

    if (saveAs === 'object_key' && !config.object_key) {
        return 'Please set the "Object key" in the field configuration.';
    }

    return null;
}

/**
 * Pick the image (asset id or URL) for an item.
 */
export function optionImageRef(item, index, { isAssets, imageSource, optionImages = {} }) {
    if (isAssets) return typeof item === 'string' ? item : null;

    if (optionImages && optionImages[index]) return optionImages[index];

    if (!imageSource || !isPlainObject(item)) return null;

    let image = get(item, imageSource);
    if (Array.isArray(image)) image = image[0];

    return typeof image === 'string' && image !== '' ? image : null;
}

/**
 * Turn an asset payload into the URL to show in the picker.
 */
export function thumbnailFor(ref, assets = {}) {
    if (!ref) return null;

    const asset = assets[ref] ?? Object.values(assets).find((a) => a && sameAsset(a.id, ref));

    if (asset) {
        if (asset.invalid) return null;
        return asset.thumbnail ?? ((asset.is_svg || asset.isSvg || asset.is_image || asset.isImage) ? asset.url : null) ?? null;
    }

    // A plain URL / path.
    if (/^(https?:)?\/\//.test(ref) || ref.startsWith('/')) return ref;

    return null;
}

/**
 * Normalize asset data coming from either our preload or the CP assets-fieldtype endpoint.
 */
export function normalizeAssetPayload(asset) {
    if (!asset || !asset.id) return null;

    return {
        id: asset.id,
        basename: asset.basename ?? asset.id.split('::').pop().split('/').pop(),
        url: asset.url ?? null,
        extension: asset.extension ?? null,
        is_image: Boolean(asset.is_image ?? asset.isImage),
        is_svg: Boolean(asset.is_svg ?? asset.isSvg),
        thumbnail: asset.thumbnail ?? null,
        invalid: Boolean(asset.invalid),
    };
}

/**
 * Apply a selection change in multiple mode, honouring max items.
 * Additions beyond the limit are rejected (the previous selection is kept);
 * removals are always allowed.
 */
export function limitSelection(previous, next, max) {
    const prev = Array.isArray(previous) ? previous : [];
    const list = Array.isArray(next) ? next : [];
    const limit = parseInt(max, 10);

    if (!Number.isInteger(limit) || limit < 1) return list;
    if (list.length <= limit) return list;

    return list.length > prev.length ? prev : list.slice(0, limit);
}
