'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright');

const baseUrl = process.env.CBT_HERO_E2E_BASE_URL || 'http://127.0.0.1:8080';
const fixturePath = process.env.CBT_HERO_BROWSER_E2E_FIXTURE || '/tmp/cbt-hero-browser-fixture.json';
const fixture = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
        // Real participant portal and real CI4 login/session cookie.
        await page.goto(baseUrl + '/', {waitUntil: 'networkidle'});
        assert.equal(await page.locator('[data-participant-login-form]').count(), 1);
        await page.locator('[name="username"]').fill(fixture.username);
        await page.locator('[name="password"]').fill(fixture.password);
        await Promise.all([
            page.waitForURL('**/ujian', {timeout: 15000}),
            page.locator('[data-participant-login-form] button[type="submit"]').click()
        ]);

        const session = await page.evaluate(async () => {
            const response = await fetch('/api/auth/session', {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json'}
            });
            return {status: response.status, body: await response.json()};
        });
        assert.equal(session.status, 200, 'real participant session endpoint must accept the login cookie');
        assert.equal(session.body?.ok, true);
        assert.equal(session.body?.data?.logged_in, true);
        assert.equal(session.body?.data?.username, fixture.username);

        // Rehydrate the same client identity that the real confirmation/start
        // flow persists in localStorage before redirecting to the workspace.
        await page.evaluate(({attemptId, clientUuid, generation}) => {
            localStorage.setItem('cbtHeroAttempt:' + attemptId, JSON.stringify({
                attempt_id: attemptId,
                client_uuid: clientUuid,
                client_generation: Number(generation),
                saved_at: new Date().toISOString()
            }));
        }, {
            attemptId: fixture.attempt_id,
            clientUuid: fixture.client_uuid,
            generation: fixture.client_generation
        });

        // The real workspace immediately pauses if the browser is not in
        // fullscreen. Activate DOM fullscreen from a genuine browser click so
        // the E2E exercises the same participant runtime guard as production.
        await page.addInitScript(() => {
            document.addEventListener('click', () => {
                if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                    document.documentElement.requestFullscreen().catch(() => {});
                }
            }, {once: true, capture: true});
        });

        // Load the real protected workspace and let its bootstrap use the same
        // CI4 session, client identity, attempt ownership checks and MariaDB assignment.
        await page.goto(baseUrl + '/attempt/' + fixture.attempt_id, {waitUntil: 'domcontentloaded'});
        await page.locator('body').click({position: {x: 8, y: 8}});
        assert.equal(await page.locator('#examWorkspace').count(), 1,
            'authenticated participant must reach the real protected Attempt workspace');
        await page.waitForFunction(() =>
            Boolean(window.CbtExamRuntime?.bootstrap?.package?.items?.length),
        undefined, {timeout: 15000});

        // Initial entry can trigger the production fullscreen pause guard.
        // Once Chromium is fullscreen, use the real resume control/API.
        const resumeButton = page.locator('#examFullscreenResumeButton');
        if (await resumeButton.isVisible().catch(() => false)) {
            await resumeButton.click();
            await page.waitForFunction(() =>
                window.CbtExamRuntime && window.CbtExamRuntime.paused === false
                && window.CbtExamRuntime.inputLocked === false,
            undefined, {timeout: 10000});
        }

        assert.equal(Number(await page.locator('#examWorkspace').getAttribute('data-attempt-id')), fixture.attempt_id);

        const mutation = {
            mutation_id: 'chromium-real-backend-' + fixture.attempt_id,
            item_id: fixture.item_id,
            client_revision: 1,
            answer_payload: fixture.answer_payload,
            is_flagged: false,
            answered_at_client: new Date().toISOString(),
            client_elapsed_ms: 1250
        };
        const syncBody = {
            base_server_revision: 0,
            mutations: [mutation]
        };

        // Simulate a dropped network request. The browser retries the exact same
        // durable mutation ID against the real Answer Sync endpoint.
        let abortFirstSync = true;
        await page.route('**/api/attempt/' + fixture.attempt_id + '/sync', async route => {
            if (abortFirstSync) {
                abortFirstSync = false;
                await route.abort('failed');
                return;
            }
            await route.continue();
        });

        const firstAttempt = await page.evaluate(async ({attemptId, body, clientId, generation}) => {
            try {
                const response = await fetch('/api/attempt/' + attemptId + '/sync', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'X-CBT-Client-Id': clientId,
                        'X-CBT-Client-Generation': String(generation)
                    },
                    body: JSON.stringify(body)
                });
                return {reachedServer: true, status: response.status, body: await response.json()};
            } catch (error) {
                return {reachedServer: false, error: String(error)};
            }
        }, {
            attemptId: fixture.attempt_id,
            body: syncBody,
            clientId: fixture.client_uuid,
            generation: fixture.client_generation
        });
        assert.equal(firstAttempt.reachedServer, false, 'first browser sync request must be interrupted');

        const sync = await page.evaluate(async ({attemptId, body, clientId, generation}) => {
            const response = await fetch('/api/attempt/' + attemptId + '/sync', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-CBT-Client-Id': clientId,
                    'X-CBT-Client-Generation': String(generation)
                },
                body: JSON.stringify(body)
            });
            return {status: response.status, body: await response.json()};
        }, {
            attemptId: fixture.attempt_id,
            body: syncBody,
            clientId: fixture.client_uuid,
            generation: fixture.client_generation
        });

        assert.equal(sync.status, 200, 'real MariaDB Answer Sync must return HTTP 200: ' + JSON.stringify(sync.body));
        assert.equal(sync.body?.ok, true, JSON.stringify(sync.body));
        assert.equal(sync.body?.data?.acks?.length, 1);
        assert.equal(sync.body.data.acks[0].accepted, true, JSON.stringify(sync.body.data.acks[0]));
        assert.equal(sync.body.data.acks[0].mutation_id, mutation.mutation_id);
        assert.equal(Number(sync.body.data.server_sync_revision), 1);

        // OP-01: race two independent Answer Sync requests on the same Attempt/item.
        const parallelMutations = [2, 3].map(clientRevision => ({
            mutation_id: 'chromium-op01-' + fixture.attempt_id + '-' + clientRevision,
            item_id: fixture.item_id, client_revision: clientRevision,
            answer_payload: fixture.answer_payload, is_flagged: clientRevision === 3,
            answered_at_client: new Date().toISOString(), client_elapsed_ms: 2000 + clientRevision
        }));
        const parallelSync = await page.evaluate(async ({attemptId, mutations, revision, clientId, generation}) => {
            const headers = {'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'X-CBT-Client-Id': clientId, 'X-CBT-Client-Generation': String(generation)};
            return Promise.all(mutations.map(async mutation => {
                const response = await fetch('/api/attempt/' + attemptId + '/sync', {method: 'POST',
                    credentials: 'same-origin', headers,
                    body: JSON.stringify({base_server_revision: revision, mutations: [mutation]})});
                return {status: response.status, body: await response.json()};
            }));
        }, {attemptId: fixture.attempt_id, mutations: parallelMutations,
            revision: sync.body.data.server_sync_revision, clientId: fixture.client_uuid,
            generation: fixture.client_generation});
        assert.ok(parallelSync.every(result => result.status === 200 && result.body?.ok === true),
            'OP-01 concurrent sync requests must be handled: ' + JSON.stringify(parallelSync));
        const parallelAcks = parallelSync.flatMap(result => result.body.data.acks || []);
        assert.ok(parallelAcks.some(ack => ack.accepted === true), 'OP-01 must accept a newer mutation');
        const op01ServerRevision = Math.max(...parallelSync.map(result => Number(result.body.data.server_sync_revision)));
        assert.ok(op01ServerRevision >= 2 && op01ServerRevision <= 3,
            'OP-01 server revision must advance monotonically: ' + op01ServerRevision);

        // OP-02: race a new Sync mutation against FINALIZE. If Sync wins, the
        // stale FINALIZE is rejected and retried with its committed revision. If
        // FINALIZE wins, the concurrent mutation must be rejected as post-FINAL.
        const raceMutation = {mutation_id: 'chromium-op02-' + fixture.attempt_id,
            item_id: fixture.item_id, client_revision: 4, answer_payload: fixture.answer_payload,
            is_flagged: false, answered_at_client: new Date().toISOString(), client_elapsed_ms: 4000};
        const finishKey = 'chromium-finalize-' + fixture.attempt_id;
        const race = await page.evaluate(async ({attemptId, mutation, revision, clientId, generation, key}) => {
            const common = {'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'X-CBT-Client-Id': clientId, 'X-CBT-Client-Generation': String(generation)};
            const syncPromise = fetch('/api/attempt/' + attemptId + '/sync', {method: 'POST',
                credentials: 'same-origin', headers: common,
                body: JSON.stringify({base_server_revision: revision, mutations: [mutation]})})
                .then(async response => ({status: response.status, body: await response.json()}));
            const finalizePromise = fetch('/api/attempt/' + attemptId + '/finalize', {method: 'POST',
                credentials: 'same-origin', headers: {...common, 'Idempotency-Key': key},
                body: JSON.stringify({finish_reason: 'SUBMIT', last_server_revision: revision})})
                .then(async response => ({status: response.status, body: await response.json()}));
            const [syncResult, finalizeResult] = await Promise.all([syncPromise, finalizePromise]);
            return {syncResult, finalizeResult};
        }, {attemptId: fixture.attempt_id, mutation: raceMutation, revision: op01ServerRevision,
            clientId: fixture.client_uuid, generation: fixture.client_generation, key: finishKey});
        assert.ok([200, 409].includes(race.syncResult.status), 'OP-02 Sync must return HTTP 200 or controlled 409: ' + JSON.stringify(race.syncResult));
        assert.ok([200, 409].includes(race.finalizeResult.status), 'OP-02 FINALIZE must return HTTP 200 or controlled 409: ' + JSON.stringify(race.finalizeResult));
        const raceSyncAccepted = race.syncResult.body?.ok === true
            && race.syncResult.body?.data?.acks?.some(ack => ack.accepted === true);
        let finalized = race.finalizeResult;
        let finalRevision = op01ServerRevision;
        if (race.finalizeResult.body?.ok === true) {
            assert.equal(race.finalizeResult.status, 200);
            assert.equal(race.syncResult.status, 409,
                'OP-02 if FINALIZE wins, the concurrent Sync must be rejected with HTTP 409');
            assert.equal(raceSyncAccepted, false,
                'OP-02 if FINALIZE wins, the concurrent new mutation must be rejected');
        } else {
            assert.equal(race.finalizeResult.status, 409,
                'OP-02 if Sync wins, stale FINALIZE must be rejected with HTTP 409');
            assert.equal(raceSyncAccepted, true,
                'OP-02 if Sync wins, its mutation must commit before FINALIZE retry');
            finalRevision = Number(race.syncResult.body.data.server_sync_revision);
            finalized = await page.evaluate(async ({attemptId, revision, clientId, generation, key}) => {
                const response = await fetch('/api/attempt/' + attemptId + '/finalize', {
                    method: 'POST', credentials: 'same-origin',
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Idempotency-Key': key, 'X-CBT-Client-Id': clientId,
                        'X-CBT-Client-Generation': String(generation)},
                    body: JSON.stringify({finish_reason: 'SUBMIT', last_server_revision: revision})});
                return {status: response.status, body: await response.json()};
            }, {attemptId: fixture.attempt_id, revision: finalRevision,
                clientId: fixture.client_uuid, generation: fixture.client_generation, key: finishKey});
        }
        assert.equal(finalized.status, 200, 'OP-02 FINALIZE must succeed after lock-order reconciliation');
        assert.equal(finalized.body?.ok, true, 'OP-02 final result: ' + JSON.stringify(finalized.body));
        assert.ok(finalized.body?.data?.redirect, 'FINALIZE must return the real result redirect');

        const replay = await page.evaluate(async ({attemptId, revision, clientId, generation, key}) => {
            const response = await fetch('/api/attempt/' + attemptId + '/finalize', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Idempotency-Key': key,
                    'X-CBT-Client-Id': clientId,
                    'X-CBT-Client-Generation': String(generation)
                },
                body: JSON.stringify({
                    finish_reason: 'SUBMIT',
                    last_server_revision: revision
                })
            });
            return {status: response.status, body: await response.json()};
        }, {
            attemptId: fixture.attempt_id,
            revision: finalRevision,
            clientId: fixture.client_uuid,
            generation: fixture.client_generation,
            key: finishKey
        });

        assert.equal(replay.status, 200, 'FINALIZE idempotency replay must succeed');
        assert.equal(replay.body?.ok, true, JSON.stringify(replay.body));

        console.log('PASS: Chromium real CI4 login/session + interrupted sync retry + OP-01 parallel Answer Sync + OP-02 Sync/FINALIZE race + idempotent FINALIZE replay');
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
