(() => {
    'use strict';

    const runtime = window.CbtExamRuntime;
    const db = window.CbtExamDb;
    if (!runtime || !db) return;

    const objectUrls = new Map();

    const validImageBlob = blob => blob instanceof Blob
        && blob.size > 0
        && blob.size <= 10 * 1024 * 1024
        && ['image/jpeg', 'image/png', 'image/webp'].includes(String(blob.type || '').toLowerCase());

    const localUrl = value => {
        try {
            const url = new URL(String(value || ''), window.location.href);
            return url.origin === window.location.origin ? url.href : null;
        } catch (_) {
            return null;
        }
    };

    const prepareOne = async media => {
        if (media.kind !== 'IMAGE' || !media.critical || !media.url) return false;
        const mediaId = Number(media.id || media.media_id);
        if (!Number.isInteger(mediaId) || mediaId < 1) return false;

        let blob = null;
        try {
            const cached = await db.media_cache.get([runtime.attemptId, mediaId]);
            if (validImageBlob(cached?.blob)) blob = cached.blob;
            else if (cached) await db.media_cache.delete([runtime.attemptId, mediaId]);
        } catch (_) {}

        if (!blob && navigator.onLine) {
            const url = localUrl(media.url);
            if (url) {
                const controller = new AbortController();
                const timeout = window.setTimeout(() => controller.abort(), 8000);
                try {
                    const response = await fetch(url, {
                        credentials: 'same-origin',
                        headers: {'Accept': 'image/*'},
                        signal: controller.signal
                    });
                    if (response.ok) {
                        const candidate = await response.blob();
                        if (validImageBlob(candidate)) {
                            await db.media_cache.put({
                                attempt_id: runtime.attemptId,
                                media_id: mediaId,
                                blob: candidate,
                                updated_at: Date.now()
                            });
                            // Count/use the image as offline-cached only after IndexedDB confirms the write.
                            blob = candidate;
                        }
                    }
                } catch (_) {
                } finally {
                    window.clearTimeout(timeout);
                }
            }
        }

        if (!blob) return false;
        try {
            const objectUrl = URL.createObjectURL(blob);
            const asset = runtime.mediaMap[String(mediaId)];
            if (asset) {
                const previous = objectUrls.get(mediaId);
                if (previous) {
                    URL.revokeObjectURL(previous);
                    objectUrls.delete(mediaId);
                }
                objectUrls.set(mediaId, objectUrl);
                asset.url = objectUrl;
            } else {
                URL.revokeObjectURL(objectUrl);
                return false;
            }
            return true;
        } catch (_) {
            return false;
        }
    };

    const prepare = async (manifest, options = {}) => {
        const images = (manifest || []).filter(item =>
            item && item.kind === 'IMAGE' && item.critical && item.url
        );
        const results = new Array(images.length).fill(false);
        let cursor = 0;
        const workerCount = Math.min(4, images.length);
        await Promise.all(Array.from({length: workerCount}, async () => {
            while (cursor < images.length) {
                const index = cursor++;
                results[index] = await prepareOne(images[index]).catch(() => false);
            }
        }));
        const cachedCount = results.filter(Boolean).length;
        if (options.emitReady !== false) {
            runtime.emit('cbt:client-event', {
                event_type: 'PACKAGE_READY',
                metadata: {critical_images: images.length, cached_images: cachedCount}
            });
        }
        return {total: images.length, cached: cachedCount};
    };

    window.addEventListener('beforeunload', () => {
        for (const url of objectUrls.values()) URL.revokeObjectURL(url);
        objectUrls.clear();
    });

    window.CbtExamMedia = {prepare};
})();
