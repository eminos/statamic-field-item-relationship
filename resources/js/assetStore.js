import { reactive } from 'vue';
import { normalizeAssetPayload } from './core.js';

/**
 * Asset data shared by every Field Item Relationship field on the page,
 * so several fields pointing at the same assets only fetch them once.
 * Requests made in the same tick are batched into a single call.
 */
export const assetCache = reactive({});

const requested = new Set();
let queue = [];
let scheduled = false;

export function rememberAssets(assets) {
    Object.entries(assets || {}).forEach(([id, asset]) => {
        const normalized = normalizeAssetPayload({ id, ...asset });
        if (normalized) {
            assetCache[normalized.id] = normalized;
            requested.add(normalized.id);
        }
    });
}

export function requestAssets(ids, axios, url) {
    const missing = ids.filter((id) => id && !requested.has(id));
    if (!missing.length || !axios || !url) return;

    missing.forEach((id) => requested.add(id));
    queue.push(...missing);

    if (scheduled) return;
    scheduled = true;

    queueMicrotask(async () => {
        const batch = [...new Set(queue)];
        queue = [];
        scheduled = false;

        try {
            const response = await axios.post(url, { assets: batch });
            const list = Array.isArray(response.data) ? response.data : (response.data?.data ?? []);
            list.map(normalizeAssetPayload).filter(Boolean).forEach((asset) => (assetCache[asset.id] = asset));
        } catch (e) {
            // Thumbnails are a nicety; allow a retry later and fall back to labels.
            batch.forEach((id) => requested.delete(id));
        }
    });
}
