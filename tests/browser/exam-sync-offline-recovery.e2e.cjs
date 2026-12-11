'use strict';

const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const http = require('node:http');

const attemptId = 91001;
const html = `<!doctype html><html><head><meta name="csrf-token" content="ci"></head><body>
<div id="examOfflineBanner" hidden></div>
<button id="examSubmit" type="button">Selesai</button>
<div id="examSubmitModal"></div>
<button id="examSubmitConfirm" type="button">Konfirmasi</button>
<div id="examSubmitTotal"></div><div id="examSubmitAnswered"></div>
<div id="examSubmitUnanswered"></div><div id="examSubmitFlagged"></div>
<div id="examSubmitWarning" hidden></div>
</body></html>`;

async function boot(page, id = attemptId) {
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
            unlockInputs() {},
            hardLock() {}
        };
    }, id);
    await page.addScriptTag({path: 'assets/js/exam-sync.js'});
    await page.evaluate(() => window.CbtExamDb.open());
    await page.addScriptTag({path: 'assets/js/exam-answer-store.js'});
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

async function bootTabPair(pageA, pageB, id) {
    const tabHtml = `<!doctype html><html><body><div id="examWorkspace" data-attempt-id="${id}"></div></body></html>`;
    const url = 'https://cbt-hero.test/simultaneous-' + id;
    await Promise.all([pageA, pageB].map(page => page.route(url, route => route.fulfill({
        status: 200, contentType: 'text/html', body: tabHtml
    }))));
    await Promise.all([pageA.goto(url), pageB.goto(url)]);
    await Promise.all([pageA, pageB].map(page => page.evaluate(attemptId => {
        window.CbtExamRuntime = {
            attemptId,
            tabBlocked: false,
            hardLock() { this.tabBlocked = true; }
        };
    }, id)));
    // Inject both lock scripts in the same turn to maximize startup overlap.
    await Promise.all([pageA.addScriptTag({path: 'assets/js/exam-tab-lock.js'}), pageB.addScriptTag({path: 'assets/js/exam-tab-lock.js'})]);
    await Promise.all([pageA.waitForTimeout(100), pageB.waitForTimeout(100)]);
}

async function bootTabOnServer(page, id, origin) {
    await page.goto(origin + '/tab/' + id);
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
    const server = http.createServer((request, response) => {
        response.writeHead(200, {'Content-Type': 'text/html; charset=utf-8'});
        response.end('<!doctype html><html><head><title>CBT-HERO BFCache</title></head><body>BFCache test</body></html>');
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const origin = 'http://127.0.0.1:' + server.address().port;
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

        await page.evaluate(() => {
            window.bootstrap = {Modal: {getOrCreateInstance() {
                return {
                    show() { window.__submitModalShown = true; },
                    hide() { window.__submitModalShown = false; }
                };
            }}};
            window.CbtExamRenderer = {
                flushPending: async () => {},
                isAnswered: payload => payload !== null && payload !== undefined
            };
            window.CbtExamNavigation = {closePalette() {}};
            window.alert = message => { window.__submitAlert = String(message); };
        });
        await page.addScriptTag({path: 'assets/js/exam-submit.js'});
        let finalizeRequests = 0;
        await page.route('https://cbt-hero.test/api/attempt/' + attemptId + '/finalize', async route => {
            finalizeRequests++;
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ok: true, data: {redirect: 'https://cbt-hero.test/finished'}})
            });
        });
        await page.route('https://cbt-hero.test/finished', route => route.fulfill({
            status: 200, contentType: 'text/html', body: '<h1>Finished</h1>'
        }));
        await page.locator('#examSubmit').click();
        await page.waitForFunction(() => window.__submitModalShown === true);
        await page.locator('#examSubmitConfirm').click();
        await page.waitForFunction(() => Boolean(window.__submitAlert));
        assert.match(await page.evaluate(() => window.__submitAlert), /jawaban ditolak server/i);
        assert.equal(finalizeRequests, 0, 'normal submit must not call FINALIZE while a rejection remains');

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

        await page.evaluate(() => { window.__submitAlert = ''; });
        const inspectPage = await context.newPage();
        await inspectPage.route('https://cbt-hero.test/inspect', route => route.fulfill({
            status: 200, contentType: 'text/html', body: html
        }));
        await inspectPage.goto('https://cbt-hero.test/inspect');
        await inspectPage.addScriptTag({path: 'assets/vendor/dexie/dexie.min.js'});
        await inspectPage.addScriptTag({path: 'assets/js/exam-db.js'});
        await inspectPage.evaluate(() => window.CbtExamDb.open());
        await page.locator('#examSubmit').click();
        await page.waitForFunction(() => window.__submitModalShown === true);
        await page.locator('#examSubmitConfirm').click();
        await page.waitForURL('https://cbt-hero.test/finished', {timeout: 5000});
        assert.equal(finalizeRequests, 1, 'FINALIZE must be called once after the rejected answer is accepted');
        const cleanupState = await inspectPage.evaluate(async id => ({
            queue: await window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count(),
            answers: await window.CbtExamDb.answer_store.where('attempt_id').equals(id).count(),
            runtime: await window.CbtExamDb.runtime_state.get(id),
            identity: localStorage.getItem('cbtHeroAttempt:' + id)
        }), attemptId);
        assert.equal(cleanupState.queue, 0);
        assert.equal(cleanupState.answers, 0);
        assert.equal(cleanupState.runtime, undefined);
        assert.equal(cleanupState.identity, null);
        await inspectPage.close();

        // An interrupted in-flight sync must leave the durable mutation queued.
        // A fresh page retries the exact same mutation ID and receives an accepted ACK.
        const refreshAttemptId = attemptId + 50;
        let syncRequestIds = [];
        const interruptedPage = await context.newPage();
        await boot(interruptedPage, refreshAttemptId);
        await interruptedPage.evaluate(async id => {
            await window.CbtExamDb.sync_queue.put({
                mutation_id: 'mutation-refresh-retry-1',
                attempt_id: id,
                item_id: 19,
                client_revision: 1,
                answer_payload: 'C',
                is_flagged: false,
                answered_at_client: new Date().toISOString(),
                client_elapsed_ms: 3000,
                queued_at: Date.now()
            });
        }, refreshAttemptId);
        await interruptedPage.route('https://cbt-hero.test/api/attempt/' + refreshAttemptId + '/sync', async route => {
            syncRequestIds.push(route.request().postDataJSON().mutations[0].mutation_id);
            await route.abort('failed');
        });
        await interruptedPage.evaluate(() => window.CbtExamSync.syncOnce());
        await interruptedPage.waitForTimeout(50);
        const afterInterruptedFetch = await interruptedPage.evaluate(id =>
            window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count(), refreshAttemptId);
        assert.equal(afterInterruptedFetch, 1, 'an interrupted in-flight sync must retain its mutation');
        await interruptedPage.close();

        const recoveredPage = await context.newPage();
        await boot(recoveredPage, refreshAttemptId);
        const recoveredQueue = await recoveredPage.evaluate(id =>
            window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count(), refreshAttemptId);
        assert.equal(recoveredQueue, 1, 'refresh/reopen must retain the unacknowledged mutation');
        await recoveredPage.route('https://cbt-hero.test/api/attempt/' + refreshAttemptId + '/sync', async route => {
            syncRequestIds.push(route.request().postDataJSON().mutations[0].mutation_id);
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    ok: true,
                    data: {
                        server_sync_revision: 3,
                        acks: [{
                            mutation_id: 'mutation-refresh-retry-1',
                            item_id: 19,
                            client_revision: 1,
                            accepted: true,
                            reason: null,
                            server_revision: 3
                        }]
                    }
                })
            });
        });
        await recoveredPage.evaluate(() => window.CbtExamSync.syncOnce());
        const afterRetry = await recoveredPage.evaluate(id =>
            window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count(), refreshAttemptId);
        assert.equal(afterRetry, 0, 'accepted retry ACK must remove the durable mutation');
        assert.deepEqual(syncRequestIds, ['mutation-refresh-retry-1', 'mutation-refresh-retry-1'],
            'retry must preserve the exact original mutation ID');
        await recoveredPage.close();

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

        // Repeat near-simultaneous startup with fresh Attempt IDs. The safety
        // invariant is that at most one tab may remain active for an Attempt.
        // Both tabs may fail closed during a collision; neither may both proceed.
        // IndexedDB transaction failure must fail closed and must not claim save.
        const storageFailureId = attemptId + 150;
        const storageFailurePage = await context.newPage();
        await boot(storageFailurePage, storageFailureId);
        await storageFailurePage.evaluate(() => {
            window.__hardLockCalled = false;
            window.__inputsLocked = false;
            window.__syncState = null;
            window.CbtExamRuntime.lockInputs = () => { window.__inputsLocked = true; };
            window.CbtExamRuntime.hardLock = () => { window.__hardLockCalled = true; };
            window.CbtExamRuntime.setSyncState = (label, state) => {
                window.__syncState = {label, state};
            };
            window.CbtExamRuntime.emit = (name) => {
                if (name === 'cbt:local-storage-error') window.__storageErrorEmitted = true;
            };
            window.CbtExamDb.transaction = () => Promise.reject(new Error('QuotaExceededError'));
        });
        const storageFailure = await storageFailurePage.evaluate(async id => {
            try {
                await window.CbtExamAnswerStore.save(22, {selected: 'B'}, false);
                return {rejected: false};
            } catch (error) {
                return {
                    rejected: true,
                    message: error.message,
                    hardLock: window.__hardLockCalled,
                    inputsLocked: window.__inputsLocked,
                    syncState: window.__syncState,
                    eventEmitted: window.__storageErrorEmitted,
                    answerCount: await window.CbtExamDb.answer_store.where('attempt_id').equals(id).count(),
                    queueCount: await window.CbtExamDb.sync_queue.where('attempt_id').equals(id).count()
                };
            }
        }, storageFailureId);
        assert.equal(storageFailure.rejected, true, 'failed local transaction must reject save');
        assert.equal(storageFailure.message, 'QuotaExceededError');
        assert.equal(storageFailure.hardLock, true, 'storage failure must hard-lock the Attempt');
        assert.equal(storageFailure.inputsLocked, true, 'storage failure must lock answer inputs');
        assert.equal(storageFailure.syncState.state, 'locked');
        assert.equal(storageFailure.eventEmitted, true);
        assert.equal(storageFailure.answerCount, 0, 'failed transaction must not persist a partial answer');
        assert.equal(storageFailure.queueCount, 0, 'failed transaction must not enqueue a partial mutation');
        await storageFailurePage.close();

        // BFCache restore: tab A releases on pagehide, tab B acquires the
        // same Attempt while A is frozen, and A must hard-lock on persisted pageshow.
        const bfcacheAttemptId = attemptId + 200;
        const cachedTab = await context.newPage();
        const competingTab = await context.newPage();
        const cachedTabCdp = await context.newCDPSession(cachedTab);
        await cachedTabCdp.send('Page.enable');
        await cachedTabCdp.send('Page.setBackForwardCacheEnabled', {enabled: true});
        await bootTabOnServer(cachedTab, bfcacheAttemptId, origin);
        await cachedTab.evaluate(() => {
            window.__pageshowPersisted = false;
            window.addEventListener('pageshow', event => {
                window.__pageshowPersisted = event.persisted;
            });
        });
        await cachedTab.goto(origin + '/away');
        await bootTabOnServer(competingTab, bfcacheAttemptId, origin);
        await cachedTab.goBack({waitUntil: 'load'});
        const bfcacheState = await cachedTab.evaluate(() => ({
            persisted: window.__pageshowPersisted,
            runtimeExists: Boolean(window.CbtExamRuntime),
            blocked: window.CbtExamRuntime?.tabBlocked
        }));
        assert.equal(bfcacheState.persisted, true, 'return navigation must restore the page from BFCache');
        assert.equal(bfcacheState.runtimeExists, true, 'BFCache restore must preserve the active page runtime');
        assert.equal(bfcacheState.blocked, true, 'BFCache restore must detect the competing tab lease');
        await cachedTab.close();
        await competingTab.close();

        for (let round = 0; round < 8; round++) {
            const id = attemptId + 100 + round;
            const left = await context.newPage();
            const right = await context.newPage();
            await bootTabPair(left, right, id);
            const states = await Promise.all([
                left.evaluate(() => window.CbtExamRuntime.tabBlocked),
                right.evaluate(() => window.CbtExamRuntime.tabBlocked)
            ]);
            assert.ok(states.filter(blocked => !blocked).length <= 1,
                'simultaneous startup must never leave two active tabs (round ' + round + ')');
            await left.close();
            await right.close();
        }

        process.stdout.write('PASS: Chromium offline recovery + submit guard + FINALIZE + refresh retry + IndexedDB failure guard + BFCache restore + sequential and simultaneous two-tab lock\\n');
    } finally {
        await context.close();
        await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
})().catch(error => {
    process.stderr.write(String(error?.stack || error) + '\\n');
    process.exitCode = 1;
});
