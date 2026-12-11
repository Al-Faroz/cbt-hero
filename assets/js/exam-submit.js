(() => {
    'use strict';

    const runtime = window.CbtExamRuntime;
    const db = window.CbtExamDb;
    if (!runtime || !db) return;

    const button = document.getElementById('examSubmit');
    const modalNode = document.getElementById('examSubmitModal');
    const confirmButton = document.getElementById('examSubmitConfirm');
    const submitModal = modalNode ? bootstrap.Modal.getOrCreateInstance(modalNode) : null;
    let finalizing = false;
    let timeoutRetryTimer = null;
    let timeoutRetryDelay = 1000;

    const scheduleTimeoutRetry = () => {
        if (!navigator.onLine || timeoutRetryTimer) return;
        const jitter = Math.floor(Math.random() * 500);
        timeoutRetryTimer = setTimeout(() => {
            timeoutRetryTimer = null;
            void finalize('TIMEOUT', true);
        }, timeoutRetryDelay + jitter);
        timeoutRetryDelay = Math.min(30000, timeoutRetryDelay * 2);
    };

    const key = () => 'finalize:' + (window.crypto?.randomUUID?.()
        ?? (Date.now() + '-' + Math.random().toString(36).slice(2)));

    const runtimeState = async () =>
        await db.runtime_state.get(runtime.attemptId) || {attempt_id: runtime.attemptId};

    const saveRuntimeState = state => db.runtime_state.put({...state, attempt_id: runtime.attemptId, updated_at: Date.now()});

    const cleanup = async () => {
        const attemptId = runtime.attemptId;
        await db.transaction(
            'rw',
            db.attempt_meta, db.question_cache, db.answer_store, db.sync_queue, db.media_manifest, db.media_cache, db.runtime_state,
            async () => {
                await db.attempt_meta.delete(attemptId);
                await db.question_cache.where('attempt_id').equals(attemptId).delete();
                await db.answer_store.where('attempt_id').equals(attemptId).delete();
                await db.sync_queue.where('attempt_id').equals(attemptId).delete();
                await db.media_manifest.where('attempt_id').equals(attemptId).delete();
                await db.media_cache.where('attempt_id').equals(attemptId).delete();
                await db.runtime_state.delete(attemptId);
            }
        );
        localStorage.removeItem('cbtHeroAttempt:' + attemptId);
    };

    const finalize = async (reason, timeoutMode = false) => {
        if (finalizing) return false;
        finalizing = true;
        if (button) button.disabled = true;

        try {
            await window.CbtExamRenderer?.flushPending?.();
            runtime.lockInputs(reason === 'TIMEOUT' ? 'Waktu habis · menyimpan' : 'Menyelesaikan ujian...');
            const drained = await window.CbtExamSync?.drain(timeoutMode ? 15000 : 12000, timeoutMode);
            if (!drained) {
                if (timeoutMode) {
                    const state = await runtimeState();
                    state.timeout_pending = true;
                    state.finish_key = state.finish_key || key();
                    state.finish_reason = state.finish_reason || reason;
                    await saveRuntimeState(state);
                    runtime.setSyncState(
                        navigator.onLine ? 'Menunggu sinkron jawaban' : 'Waktu habis · menunggu koneksi',
                        'pending'
                    );
                    scheduleTimeoutRetry();
                    return false;
                }
                const state = await runtimeState();
                const rejected = window.CbtExamSync?.unresolvedRejectedMutations?.(state)
                    || (Array.isArray(state.rejected_mutations)
                        ? state.rejected_mutations.filter(row => String(row.status || 'REJECTED') !== 'RESOLVED') : []);
                if (rejected.length) {
                    throw new Error(
                        rejected.length + ' jawaban ditolak server. Periksa soal yang ditolak, perbaiki jawabannya, lalu sinkronkan kembali sebelum menyelesaikan ujian.'
                    );
                }
                throw new Error('Masih ada jawaban yang belum diterima server. Tunggu koneksi stabil lalu coba Selesai lagi.');
            }

            const state = await runtimeState();
            state.finish_key = state.finish_key || key();
            // Keep the original reason stable with the idempotency key across retries.
            state.finish_reason = state.finish_reason || reason;
            state.timeout_pending = reason === 'TIMEOUT';
            await saveRuntimeState(state);

            const response = await fetch(runtime.apiBase + '/finalize', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    'Idempotency-Key': state.finish_key,
                    ...runtime.clientHeaders()
                },
                body: JSON.stringify({
                    finish_reason: state.finish_reason || reason,
                    last_server_revision: runtime.serverSyncRevision
                })
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || result?.ok !== true)
                throw new Error(result?.error?.message ?? 'Ujian belum dapat diselesaikan.');

            if (timeoutRetryTimer) clearTimeout(timeoutRetryTimer);
            timeoutRetryTimer = null;
            timeoutRetryDelay = 1000;
            await cleanup();
            window.location.assign(result.data.redirect);
            return true;
        } catch (error) {
            if (timeoutMode) {
                runtime.setSyncState('Waktu habis · finalisasi tertunda', 'pending');
                const state = await runtimeState();
                state.timeout_pending = true;
                state.finish_key = state.finish_key || key();
                state.finish_reason = state.finish_reason || reason;
                await saveRuntimeState(state);
                scheduleTimeoutRetry();
            } else {
                runtime.unlockInputs();
                if (button) button.disabled = false;
                window.alert(error.message || 'Ujian belum dapat diselesaikan.');
            }
            return false;
        } finally {
            finalizing = false;
        }
    };

    const submitSummary = async () => {
        const items = runtime.bootstrap?.package?.items || [];
        const answers = await db.answer_store.where('attempt_id').equals(runtime.attemptId).toArray();
        const byItem = new Map(answers.map(row => [Number(row.item_id), row]));
        const state = await runtimeState();
        const rejected = window.CbtExamSync?.unresolvedRejectedMutations?.(state)
            || (Array.isArray(state.rejected_mutations)
                ? state.rejected_mutations.filter(row => String(row.status || 'REJECTED') !== 'RESOLVED') : []);
        const rejectedItemIds = new Set(rejected.map(row => Number(row.item_id || 0)));

        let answered = 0;
        let flagged = 0;
        for (const item of items) {
            const itemId = Number(item.item_id);
            const row = byItem.get(itemId);
            // Local answers rejected by the server are not counted as answered.
            if (!rejectedItemIds.has(itemId)
                && window.CbtExamRenderer?.isAnswered(row?.answer_payload, item.question_type)) answered++;
            if (row?.is_flagged) flagged++;
        }
        const total = items.length;
        const unanswered = Math.max(0, total - answered);

        const set = (id, value) => {
            const node = document.getElementById(id);
            if (node) node.textContent = String(value);
        };
        set('examSubmitTotal', total);
        set('examSubmitAnswered', answered);
        set('examSubmitUnanswered', unanswered);
        set('examSubmitFlagged', flagged);
        const warning = document.getElementById('examSubmitWarning');
        if (warning) {
            warning.textContent = rejected.length
                ? rejected.length + ' jawaban ditolak server. Periksa dan jawab ulang soal terkait; jawaban yang ditolak tidak dihitung sebagai jawaban tersimpan.'
                : 'Masih ada soal yang belum dijawab. Anda tetap dapat menyelesaikan ujian jika memang ingin mengakhiri pengerjaan.';
            warning.hidden = unanswered < 1 && rejected.length < 1;
        }
    };

    button?.addEventListener('click', async () => {
        if (runtime.inputLocked) return;
        await window.CbtExamRenderer?.flushPending?.();
        await submitSummary();
        window.CbtExamNavigation?.closePalette?.();
        submitModal?.show();
    });

    confirmButton?.addEventListener('click', async () => {
        if (runtime.inputLocked || finalizing) return;
        confirmButton.disabled = true;
        submitModal?.hide();
        await finalize('SUBMIT', false);
        confirmButton.disabled = false;
    });

    document.addEventListener('cbt:timeout', () => finalize('TIMEOUT', true));

    window.addEventListener('online', async () => {
        const state = await runtimeState().catch(() => null);
        if (state?.timeout_pending) {
            if (timeoutRetryTimer) clearTimeout(timeoutRetryTimer);
            timeoutRetryTimer = null;
            timeoutRetryDelay = 1000;
            runtime.lockInputs('Waktu habis · menyelesaikan');
            await finalize('TIMEOUT', true);
        }
    });

    document.addEventListener('cbt:bootstrap-ready', async () => {
        const state = await runtimeState().catch(() => null);
        if (state?.timeout_pending) {
            runtime.lockInputs('Waktu habis · menyelesaikan');
            if (navigator.onLine) finalize('TIMEOUT', true);
        }
    });

    window.CbtExamSubmit = {finalize};
})();
