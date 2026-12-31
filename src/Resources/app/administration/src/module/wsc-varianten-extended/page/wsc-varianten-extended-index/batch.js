/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

// Parent products per request, keeps every request well below the server timeout
export const BATCH_SIZE = 20;

/**
 * Combines two result payloads: counters are added up, lists and maps are merged,
 * flags are taken from the latest batch.
 */
function mergeResults(total, next) {
    if (total === null) {
        return next;
    }

    const merged = { ...total };

    Object.entries(next).forEach(([key, value]) => {
        const current = merged[key];

        if (typeof value === 'number') {
            merged[key] = (current || 0) + value;
        } else if (Array.isArray(value) && Array.isArray(current)) {
            merged[key] = current.concat(value);
        } else if (value !== null && typeof value === 'object') {
            // PHP sends an empty map as [], a filled one as an object
            merged[key] = { ...current, ...value };
        } else {
            merged[key] = value;
        }
    });

    return merged;
}

/**
 * Runs the request once per batch of ids, one after another.
 * onProgress receives the sum so far, so partial results survive a failing batch.
 */
export async function runInBatches(ids, request, onProgress) {
    let total = null;
    let success = true;

    for (let offset = 0; offset < ids.length; offset += BATCH_SIZE) {
        // eslint-disable-next-line no-await-in-loop
        const response = await request(ids.slice(offset, offset + BATCH_SIZE));

        success = success && response.success;
        total = mergeResults(total, response.data);
        onProgress(total);
    }

    return { success, data: total };
}
