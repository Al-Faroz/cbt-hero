'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('assets/js/exam-sync.js', 'utf8');

function loadSync(state) {
    const runtime = {
        attemptId: 42,
        serverSyncRevision: 0,
        inputLocked: false,
        bootstrap: {attempt: {status: 'ACTIVE'}},
        setSyncState() {},
        emit() {}
    };
    const db = {
        sync_queue: {
            where() {
                return {
                    equals() {
                        return {
                            async count() { return 0; },
                            async sortBy() { return []; }
                        };
                    }
                };
            }
        },
        runtime_state: {
            async get() { return state; }
        }
    };
    const window = {
        CbtExamRuntime: runtime,
        CbtExamDb: db,
        addEventListener() {}
    };
    const document = {
        getElementById() { return null; },
        addEventListener() {},
        querySelector() { return null; }
    };
    const context = {
        window,
        document,
        navigator: {onLine: true},
        setInterval() {},
        setTimeout,
        clearTimeout,
        queueMicrotask,
        Date,
        Math,
        Promise,
        Map,
        Set
    };

    vm.runInNewContext(source, context, {filename: 'exam-sync.js'});
    return window.CbtExamSync;
}

test('normal drain refuses to treat permanently rejected mutations as a successful ACK drain', async () => {
    const sync = loadSync({
        rejected_mutations: [{
            mutation_id: 'mut-00000001',
            item_id: 7,
            client_revision: 2,
            status: 'REJECTED',
            reason: 'ANSWER_INVALID'
        }]
    });

    assert.equal(await sync.drain(100), false);
});

test('timeout drain may finish after all queued mutations receive a terminal ACK', async () => {
    const sync = loadSync({
        rejected_mutations: [{
            mutation_id: 'mut-00000002',
            item_id: 8,
            client_revision: 1,
            status: 'REJECTED_EXPIRED',
            reason: 'TIME_EXPIRED'
        }]
    });

    assert.equal(await sync.drain(100, true), true);
});

test('resolved rejection history does not block normal finalization', async () => {
    const sync = loadSync({
        rejected_mutations: [{
            mutation_id: 'mut-00000003',
            item_id: 9,
            client_revision: 1,
            status: 'RESOLVED',
            reason: 'REANSWER_REQUIRED'
        }]
    });

    assert.equal(await sync.drain(100), true);
    assert.equal(sync.unresolvedRejectedMutations({
        rejected_mutations: [{status: 'RESOLVED'}]
    }).length, 0);
});


test('a newer accepted answer resolves an earlier rejection for the same item', () => {
    const sync = loadSync({});
    const state = {
        rejected_mutations: [
            {item_id: 7, client_revision: 2, status: 'REJECTED', reason: 'ANSWER_INVALID'},
            {item_id: 8, client_revision: 1, status: 'REJECTED_EXPIRED', reason: 'TIME_EXPIRED'}
        ]
    };

    assert.equal(sync.resolveRejectedMutations(state, {item_id: 7, client_revision: 3}), true);
    assert.equal(state.rejected_mutations[0].status, 'RESOLVED');
    assert.equal(state.rejected_mutations[1].status, 'REJECTED_EXPIRED');
    assert.equal(sync.unresolvedRejectedMutations(state).length, 1);
});

test('REANSWER_REQUIRED can be resolved by a new accepted mutation at the reset revision', () => {
    const sync = loadSync({});
    const state = {
        rejected_mutations: [
            {item_id: 12, client_revision: 1, status: 'REJECTED', reason: 'REANSWER_REQUIRED'}
        ]
    };

    assert.equal(sync.resolveRejectedMutations(state, {item_id: 12, client_revision: 1}), true);
    assert.equal(sync.unresolvedRejectedMutations(state).length, 0);
});
