import test from 'node:test';
import assert from 'node:assert/strict';
import { installNavigationFeedback } from '../../resources/js/navigation.js';

function setup() {
    const win = new EventTarget();
    win.navigation = new EventTarget();
    win.location = { href: 'http://localhost/instructor/dashboard' };
    win.HTMLFormElement = class { target = ''; checkValidity() { return true; } matches() { return false; } };
    const doc = new EventTarget();
    const counts = { starts: 0, stops: 0, navigating: 0 };
    win.addEventListener('iqams:navigating', () => counts.navigating++);
    installNavigationFeedback(win, doc, { start: () => counts.starts++, stop: () => counts.stops++ });
    const click = (href, options = {}) => {
        const link = { href, target: '', hasAttribute: () => false, ...options.link };
        const event = new Event('click', { cancelable: true });
        Object.defineProperties(event, {
            target: { value: { closest: () => link } },
            button: { value: options.button ?? 0 },
            ctrlKey: { value: options.ctrlKey ?? false },
        });
        if (options.prevented) event.preventDefault();
        doc.dispatchEvent(event);
        return event;
    };
    return { win, doc, counts, click };
}

test('sidebar clicks leave the destination and history under native browser control', async () => {
    const { click, counts, win } = setup();
    win.fetch = () => assert.fail('Navigation must not fetch a duplicate document');
    win.history = { pushState: () => assert.fail('Navigation must not push stale URLs') };
    assert.equal(click('/instructor/attendance').defaultPrevented, false);
    assert.equal(click('/instructor/summary').defaultPrevented, false);
    await Promise.resolve();
    assert.equal(counts.starts, 2);
    win.dispatchEvent(new Event('popstate'));
    assert.equal(counts.starts, 2, 'Back/forward must not start a competing async navigation');
});

test('login and confirmed logout use button feedback without a page loader', async () => {
    const { win, doc, counts } = setup();
    for (const attribute of ['data-login-form', 'data-logout-confirmed']) {
        const form = new win.HTMLFormElement();
        form.matches = selector => selector.includes(attribute);
        const event = new Event('submit', { cancelable: true });
        Object.defineProperty(event, 'target', { value: form });
        doc.dispatchEvent(event);
    }
    await Promise.resolve();
    assert.equal(counts.starts, 0);
    assert.equal(counts.navigating, 2);
});

test('downloads, new tabs, modified clicks, hashes and cancelled actions show no loader', () => {
    const { click, counts } = setup();
    click('/export', { link: { hasAttribute: () => true } });
    click('/history', { link: { target: '_blank' } });
    click('/history', { ctrlKey: true });
    click('/history', { button: 1 });
    click('/history', { prevented: true });
    click('#attendance');
    click('mailto:help@example.test');
    assert.equal(counts.starts, 0);
});

test('same-page filters and explicit self links remain native navigations', async () => {
    const { click, counts } = setup();
    assert.equal(click('?month=2026-08').defaultPrevented, false);
    assert.equal(click('/scanner', { link: { target: '_self' } }).defaultPrevented, false);
    await Promise.resolve();
    assert.equal(counts.starts, 2);
});

test('valid forms do not show the page skeleton and back cache resets feedback', async () => {
    const { win, doc, counts } = setup();
    for (const cancelled of [true, false]) {
        const event = new Event('submit', { cancelable: true });
        Object.defineProperty(event, 'target', { value: new win.HTMLFormElement() });
        if (cancelled) event.preventDefault();
        doc.dispatchEvent(event);
    }
    await Promise.resolve();
    assert.equal(counts.starts, 0);
    assert.equal(counts.navigating, 1);
    win.dispatchEvent(new Event('pageshow'));
    assert.equal(counts.stops, 1);
});

test('actions cancelled by a later listener do not start navigation feedback', async () => {
    const { doc, counts, click } = setup();
    doc.addEventListener('click', event => event.preventDefault());
    click('/cancelled');
    await Promise.resolve();
    assert.equal(counts.starts, 0);
});

test('aborting a browser navigation dismisses feedback and resumes polling', async () => {
    const { win, counts, click } = setup();
    let cancellations = 0;
    win.addEventListener('iqams:navigation-cancelled', () => cancellations++);
    click('/instructor/attendance');
    await Promise.resolve();
    const controller = new AbortController();
    const navigation = new Event('navigate');
    Object.defineProperty(navigation, 'signal', { value: controller.signal });
    win.navigation.dispatchEvent(navigation);
    controller.abort();
    assert.equal(counts.starts, 1);
    assert.equal(counts.stops, 1);
    assert.equal(cancellations, 1);
});
