'use strict';

const assert = require('node:assert/strict');
const {chromium} = require('playwright');

const attemptId = 91001;
const html = `<!doctype html><html><head><meta name="csrf-token" content="ci"></head><body>
<div id="examOfflineBanner" hidden></div>
</body></html>`;

async function boot(page) {
    await page.route('https://cbt-hero.test/e2e', route => route.fulfill({status: 200, contentType: 'text/html', body: html}));
    await page.goto('https://cbt-hero.test/e2e');
    await page.addScriptTag({path: 'assets/vendor/dexie/dexie.min.js'});
    await page.addScriptTag({path: 'assets/js/exam-db.js'});
    await page.evaluate(id => {
        window.CbtExamRuntime = {
            attemptId: id,
            apiBase: 'https://cbt-hero.test/api/attempt/' + id,
            clientUuid: 'browser-e2e-client-0001',
            clientGeneration: 1,
            serverSyncRevision: 0,
            inputLocked: false,
            tabBlocked: false,
            bootstrap: {attempt: {status: 'ACTIVE', paused: false}, package: {items: []}},
            clientHeaders() {
                return {
                    'X-CBT-Client-Id': this.clientUuid,
                    'X-CBT-Client-Generation': String(this.clientGeneration)
                };
            },
            setSyncState() {},
            emit() {},
            lockInputs() {},
            hardLock() {}
        };
    }, attemptId);
    await page.addScriptTag({path: 'assets/js/exam-sync.js'});
    await page.evaluate(() => window.CbtExamDb.open());
}

async function bootTab(page, id) {
    const tabHtml = `<!doctype html><html><body><div id="examWorkspace" data-attempt-id="${id}"></div></body></html>`;
    await page.route('https://cbt-hero.test/tab-' + id, route => route.fulfill({
        status: 200, contentType: 'text/html', body: tabHtml
    }));
    await page.goto('https://cbt-hero.test/tab-' + id);
    await page.evaluate(attemptId => {
        window.CbtExamRuntime = {
            attemptId,
            tabBlocked: false,
            hardLock() { this.tabBlocked = true; }
        };
    }, id);
    await page.addScriptTag({path: 'assets/js/exam-tab-lock.js'});
}

async function waitForState(page, predicate) {
    await page.waitForFunction(async ({id, predicateName}) => {
        const state = await window.CbtExamDb.runtime_state.get(id);
        if (predicateName === 'rejected') {
            return (await window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count()) === 0
                && Array.isArray(state?.rejected_mutations)
                && state.rejected_mutations.length === 1;
        }
        if (predicateName === 'resolved') {
            return (await window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count()) === 0
                && state?.rejected_mutations?.[0]?.status === 'RESOLVED';
        }
        return false;
    }, {id: attemptId, predicateName: predicate}, {timeout: 5000});
}

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext({offline: true});
    let page = await context.newPage();
    try {
        await boot(page);
        await page.evaluate(async id => {
            await window.CbtExamDb.sync_queue.put({
                mutation_id: 'mutation-rejected-1',
                attempt_id: id,
                item_id: 7,
                client_revision: 1,
                answer_payload: 'A',
                is_flagged: false,
                answered_at_client: new Date().toISOString(),
                client_elapsed_ms: 1000,
                queued_at: Date.now()
            });
            await window.CbtExamDb.runtime_state.put({attempt_id: id, rejected_mutations: []});
        }, attemptId);

        const offlineDrain = await page.evaluate(() => window.CbtExamSync.drain(500, false));
        assert.equal(offlineDrain, false, 'offline queue must not report a successful drain');

        await page.close();
        page = await context.newPage();
        await boot(page);
        const persisted = await page.evaluate(async id => ({
            queue: await window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count(),
            state: await window.CbtExamDb.runtime_state.get(id)
        }), attemptId);
        assert.equal(persisted.queue, 1, 'queued answer must survive a browser page reload');
        assert.deepEqual(persisted.state.rejected_mutations, []);

        let ackMode = 'reject';
        await page.route('https://cbt-hero.test/**/sync', async route => {
            const body = ackMode === 'reject'
                ? {
                    ok: true,
                    data: {
                        server_sync_revision: 1,
                        acks: [{
                            mutation_id: 'mutation-rejected-1',
                            item_id: 7,
                            client_revision: 1,
                            accepted: false,
                            reason: 'ANSWER_INVALID',
                            server_revision: 0
                        }]
                    }
                }
                : {
                    ok: true,
                    data: {
                        server_sync_revision: 2,
                        acks: [{
                            mutation_id: 'mutation-accepted-2',
                            item_id: 7,
                            client_revision: 2,
                            accepted: true,
                            reason: null,
                            server_revision: 2
                        }]
                    }
                };
            await route.fulfill({status: 200, contentType: 'application/json', body: JSON.stringify(body)});
        });

        await context.setOffline(false);
        await waitForState(page, 'rejected');
        const rejectedDrain = await page.evaluate(() => window.CbtExamSync.drain(500, false));
        assert.equal(rejectedDrain, false, 'permanent server rejection must block normal finalization');

        await page.evaluate(async id => {
            await window.CbtExamDb.answer_store.put({
                attempt_id: id, item_id: 7, client_revision: 2,
                server_revision: 0, answer_payload: 'B', is_flagged: false
            });
            await window.CbtExamDb.sync_queue.put({
                mutation_id: 'mutation-accepted-2',
                attempt_id: id,
                item_id: 7,
                client_revision: 2,
                answer_payload: 'B',
                is_flagged: false,
                answered_at_client: new Date().toISOString(),
                client_elapsed_ms: 2000,
                queued_at: Date.now()
            });
        }, attemptId);
        ackMode = 'accept';
        await page.evaluate(() => window.CbtExamSync.syncOnce());
        await waitForState(page, 'resolved');
        const finalDrain = await page.evaluate(() => window.CbtExamSync.drain(500, false));
        assert.equal(finalDrain, true, 'accepted re-answer must resolve prior rejection and permit normal drain');

        const tabOne = await context.newPage();
        const tabTwo = await context.newPage();
        await bootTab(tabOne, attemptId + 1);
        await bootTab(tabTwo, attemptId + 1);
        const tabStates = await Promise.all([
            tabOne.evaluate(() => window.CbtExamRuntime.tabBlocked),
            tabTwo.evaluate(() => window.CbtExamRuntime.tabBlocked)
        ]);
        assert.deepEqual(tabStates, [false, true], 'a second real browser tab must be hard-locked');
        await tabOne.close();
        await tabTwo.close();

        process.stdout.write('PASS: Chromium IndexedDB offline recovery + real two-tab lock\\n');
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => {
    process.stderr.write(String(error?.stack || error) + '\\n');
    process.exitCode = 1;
});
