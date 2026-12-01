import { beforeEach, describe, expect, it, vi } from 'vitest';

const URL = '/cp/assets-fieldtype';

/** The store keeps module level state, so every test gets a fresh copy. */
let store;

beforeEach(async () => {
    vi.resetModules();
    store = await import('../assetStore.js');
});

/** An axios double that answers with a payload for every requested id. */
function fakeAxios(respond = (ids) => ({ data: ids.map((id) => ({ id, url: `/files/${id.split('::')[1]}`, isImage: true })) })) {
    return {
        post: vi.fn(async (url, body) => respond(body.assets)),
    };
}

/** Let the queued microtask and the awaited request finish. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

describe('rememberAssets', () => {
    it('stores normalized assets by id', () => {
        store.rememberAssets({
            'assets::red.jpg': { basename: 'red.jpg', url: '/assets/red.jpg', is_image: true, thumbnail: '/thumb/red' },
            'assets::gone.jpg': { invalid: true },
        });

        expect(store.assetCache['assets::red.jpg']).toEqual({
            id: 'assets::red.jpg',
            basename: 'red.jpg',
            url: '/assets/red.jpg',
            extension: null,
            is_image: true,
            is_svg: false,
            thumbnail: '/thumb/red',
            invalid: false,
        });
        expect(store.assetCache['assets::gone.jpg']).toMatchObject({ invalid: true, basename: 'gone.jpg' });
    });

    it('ignores empty input', () => {
        store.rememberAssets(null);
        store.rememberAssets(undefined);
        store.rememberAssets({});

        expect(Object.keys(store.assetCache)).toEqual([]);
    });

    it('prevents remembered assets from being requested again', async () => {
        const axios = fakeAxios();

        store.rememberAssets({ 'assets::red.jpg': { url: '/assets/red.jpg' } });
        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();

        expect(axios.post).not.toHaveBeenCalled();
    });
});

describe('requestAssets', () => {
    it('fetches missing assets and caches the normalized response', async () => {
        const axios = fakeAxios();

        store.requestAssets(['assets::red.jpg', 'assets::green.jpg'], axios, URL);

        // Nothing happens synchronously.
        expect(axios.post).not.toHaveBeenCalled();

        await flush();

        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post).toHaveBeenCalledWith(URL, { assets: ['assets::red.jpg', 'assets::green.jpg'] });
        expect(store.assetCache['assets::green.jpg']).toMatchObject({
            id: 'assets::green.jpg',
            basename: 'green.jpg',
            url: '/files/green.jpg',
            is_image: true,
        });
    });

    it('batches requests made in the same tick into one call without duplicates', async () => {
        const axios = fakeAxios();

        // Three fields on the same page, partly pointing at the same assets.
        store.requestAssets(['assets::red.jpg', 'assets::green.jpg'], axios, URL);
        store.requestAssets(['assets::green.jpg', 'assets::blue.png'], axios, URL);
        store.requestAssets(['assets::red.jpg', 'assets::red.jpg'], axios, URL);
        await flush();

        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post.mock.calls[0][1]).toEqual({ assets: ['assets::red.jpg', 'assets::green.jpg', 'assets::blue.png'] });
    });

    it('does not request the same asset twice in later ticks', async () => {
        const axios = fakeAxios();

        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();
        store.requestAssets(['assets::red.jpg', 'assets::green.jpg'], axios, URL);
        await flush();
        store.requestAssets(['assets::red.jpg', 'assets::green.jpg'], axios, URL);
        await flush();

        expect(axios.post).toHaveBeenCalledTimes(2);
        expect(axios.post.mock.calls[1][1]).toEqual({ assets: ['assets::green.jpg'] });
    });

    it('does not re-request assets the server did not return', async () => {
        const axios = fakeAxios(() => ({ data: [] }));

        store.requestAssets(['assets::deleted.jpg'], axios, URL);
        await flush();
        store.requestAssets(['assets::deleted.jpg'], axios, URL);
        await flush();

        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(store.assetCache['assets::deleted.jpg']).toBeUndefined();
    });

    it('accepts responses wrapped in a data key and skips entries without an id', async () => {
        const axios = fakeAxios(() => ({ data: { data: [{ id: 'assets::red.jpg', url: '/assets/red.jpg' }, { url: '/no-id.jpg' }, null] } }));

        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();

        expect(Object.keys(store.assetCache)).toEqual(['assets::red.jpg']);
    });

    it('survives an unexpected response shape', async () => {
        const axios = fakeAxios(() => ({ data: null }));

        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();

        expect(Object.keys(store.assetCache)).toEqual([]);
    });

    it('allows a retry after a failed request', async () => {
        const axios = fakeAxios();
        axios.post.mockRejectedValueOnce(new Error('Network down'));

        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();

        expect(store.assetCache['assets::red.jpg']).toBeUndefined();

        store.requestAssets(['assets::red.jpg'], axios, URL);
        await flush();

        expect(axios.post).toHaveBeenCalledTimes(2);
        expect(store.assetCache['assets::red.jpg']).toMatchObject({ url: '/files/red.jpg' });
    });

    it('ignores empty ids and does nothing without ids, axios or url', async () => {
        const axios = fakeAxios();

        store.requestAssets([], axios, URL);
        store.requestAssets([null, '', undefined], axios, URL);
        store.requestAssets(['assets::red.jpg'], null, URL);
        store.requestAssets(['assets::red.jpg'], axios, '');
        await flush();

        expect(axios.post).not.toHaveBeenCalled();

        // The calls without axios / url must not mark the asset as requested.
        store.requestAssets([null, 'assets::red.jpg'], axios, URL);
        await flush();

        expect(axios.post).toHaveBeenCalledWith(URL, { assets: ['assets::red.jpg'] });
    });

    it('keeps the cache reactive', async () => {
        const { isReactive } = await import('vue');

        expect(isReactive(store.assetCache)).toBe(true);
    });
});
