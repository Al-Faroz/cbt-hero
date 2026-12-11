'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('assets/js/exam-tab-lock.js', 'utf8');

function createTab(storage, now = 10000) {
    const handlers = new Map();
    const runtime = {
        attemptId: 42,
        tabBlocked: false,
        hardLock(title, message) {
            this.tabBlocked = true;
            this.lock = {title, message};
        }
    };
    const window = {
        CbtExamRuntime: runtime,
        crypto: {randomUUID: () => 'tab-' + Math.random().toString(36).slice(2)},
        setInterval() { return 1; },
        addEventListener(name, callback) {
            const list = handlers.get(name) || [];
            list.push(callback);
            handlers.set(name, list);
        }
    };
    const localStorage = {
        getItem(key) { return storage.has(key) ? storage.get(key) : null; },
        setItem(key, value) { storage.set(key, value); },
        removeItem(key) { storage.delete(key); }
    };
    const context = {
        window,
        localStorage,
        Date: class extends Date {
            static now() { return now; }
        },
        Math,
        JSON,
        clearInterval() {}
    };
    vm.runInNewContext(source, context, {filename: 'exam-tab-lock.js'});
    return {
        runtime,
        fire(name, event = {}) {
            for (const callback of handlers.get(name) || []) callback(event);
        }
    };
}

test('second tab is hard-locked while a fresh tab lease exists', () => {
    const storage = new Map();
    const first = createTab(storage, 10000);
    const second = createTab(storage, 11000);

    assert.equal(first.runtime.tabBlocked, false);
    assert.equal(second.runtime.tabBlocked, true);
    assert.match(second.runtime.lock.title, /tab lain/);
});

test('stale tab lease can be taken over after the heartbeat expiry window', () => {
    const storage = new Map();
    createTab(storage, 10000);
    const next = createTab(storage, 16001);

    assert.equal(next.runtime.tabBlocked, false);
    assert.equal(JSON.parse(storage.get('cbtHeroTabLock:42')).updated_at, 16001);
});

test('a page restored from bfcache locks itself when another tab acquired the lease', () => {
    const storage = new Map();
    const first = createTab(storage, 10000);
    first.fire('pagehide');
    const second = createTab(storage, 11000);

    assert.equal(second.runtime.tabBlocked, false);
    first.fire('pageshow', {persisted: true});

    assert.equal(first.runtime.tabBlocked, true);
    assert.match(first.runtime.lock.title, /tab lain/);
});
