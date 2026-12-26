import test from 'node:test'
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {runInNewContext} from 'node:vm'

const source = readFileSync(new URL('../../Assets/js/tabs.js', import.meta.url), 'utf8')
const KEY = '/k/plugins/Veil/Assets/js/tabs.js:42'

/** One browser: tabs share localStorage, and a write reaches every other tab as a storage event. */
function browser() {
    const values = new Map()
    const tabs = []
    function open(mode = 'off', revision = 1, session = new Map(), storage = true) {
        const listeners = {}
        const addEventListener = (type, fn) => { listeners[type] = fn }
        const fire = (type, event) => listeners[type]?.(event)
        let reloads = 0
        const curtain = {
            open: false, children: [], showModal() { this.open = true }, close() { this.open = false }, addEventListener,
            append(...nodes) { this.children.push(...nodes) }, setAttribute() {},
        }
        const meta = {dataset: {veilUser: '42', veilRevision: String(revision), title: 'Hidden', heading: 'Changed', hint: 'Turn it back', warning: 'Reloading discards'}}
        const document = {
            title: 'Secret Garden > Call Dana', addEventListener, documentElement: {dataset: {veil: mode}},
            currentScript: {src: 'https://test/k/plugins/Veil/Assets/js/tabs.js'},
            querySelector: s => (s === 'meta[name="veil-tabs"]' ? meta : null),
            createElement: name => (name === 'dialog' ? curtain : {name}),
            body: {append(node) { assert.equal(node, curtain) }},
        }
        const tab = {
            fire, curtain, document, session, reloads: () => reloads,
            type: () => fire('input', {target: {isConnected: true, matches: () => true}}),
            stored: () => values.get(KEY),
        }
        const localStorage = {
            getItem: k => values.get(k) ?? null,
            setItem(k, v) {
                if (values.get(k) === v) return
                values.set(k, v)
                tabs.filter(t => t !== tab).forEach(t => t.fire('storage', {key: k, newValue: v}))
            },
        }
        const sessionStorage = {getItem: k => session.get(k) ?? null, setItem: (k, v) => session.set(k, v), removeItem: k => session.delete(k)}
        const window = {addEventListener}
        const context = {document, window, URL, location: {pathname: '/k/', search: '?search=Zephyr', reload: () => reloads++}, sessionStorage}
        Object.defineProperty(context, 'localStorage', {get() { if (!storage) throw new Error('disabled'); return localStorage }})
        tabs.push(tab)
        runInNewContext(source, context)
        fire('DOMContentLoaded')
        return tab
    }
    return {open, values}
}

test('another tab reloads in both directions and ignores unrelated storage', () => {
    for (const [mode, next] of [['on', 'off'], ['off', 'on']]) {
        const b = browser()
        const t = b.open(mode, 1)
        t.fire('storage', {key: 'unrelated', newValue: '{"revision":9,"mode":"' + next + '"}'})
        b.open(mode, 1)
        assert.equal(t.reloads(), 0)
        b.open(next, 2)
        assert.equal(t.reloads(), 1)
    }
})

test('a draft stays covered until the original mode returns', () => {
    const b = browser()
    const t = b.open('off', 1)
    t.type()
    b.open('on', 2)
    assert.equal(t.curtain.open, true)
    b.open('off', 3)
    assert.equal(t.curtain.open, false)
    assert.equal(t.reloads(), 0)
})

test('a covered tab hides its title and gets it back', () => {
    const b = browser()
    const t = b.open('off', 1)
    t.type()
    b.open('on', 2)
    assert.equal(t.document.title, 'Hidden')
    b.open('on', 4)
    b.open('off', 5)
    assert.equal(t.document.title, 'Secret Garden > Call Dana')
})

test('a late page with an older mode cannot uncover a draft, and reloads itself', () => {
    const b = browser()
    const draft = b.open('off', 1)
    draft.type()
    b.open('on', 2)
    const late = b.open('off', 1)
    assert.equal(draft.curtain.open, true)
    assert.equal(late.curtain.open, true)
    assert.equal(late.document.title, 'Hidden')
    assert.equal(late.reloads(), 1)
    assert.match(late.stored(), /"on"/)
})

test('an older announcement that still gets through is ignored', () => {
    const b = browser()
    const t = b.open('off', 1)
    t.type()
    b.open('on', 2)
    t.fire('storage', {key: KEY, newValue: '{"revision":1,"mode":"off"}'})
    assert.equal(t.curtain.open, true)
})

test('a page restored by Back follows the newest mode', () => {
    const b = browser()
    const t = b.open('off', 1)
    b.values.set(KEY, '{"revision":2,"mode":"on"}')
    t.fire('pageshow', {persisted: true})
    assert.equal(t.reloads(), 1)
})

test('when the server keeps answering with a lower revision, the tab reloads once and then believes it', () => {
    const b = browser()
    b.open('on', 9)
    const first = b.open('off', 3)
    assert.equal(first.reloads(), 1)
    const again = b.open('off', 3, first.session)
    assert.equal(again.reloads(), 0)
    assert.equal(again.curtain.open, false)
    assert.match(again.stored(), /"off"/)
})

test('a draft that has seen the higher revision still hears what the server settled on', () => {
    const b = browser()
    const draft = b.open('off', 9)
    draft.type()
    const first = b.open('on', 3)
    assert.equal(draft.curtain.open, false)
    b.open('on', 3, first.session)
    assert.equal(draft.curtain.open, true)
    b.open('off', 4)
    assert.equal(draft.curtain.open, false)
})

test('the curtain explains itself', () => {
    const t = browser().open('off', 1)
    assert.deepEqual(t.curtain.children.map(n => n.textContent), ['Changed', 'Turn it back', 'Reloading discards'])
})

test('unreadable storage and disabled storage leave the page usable', () => {
    for (const junk of ['on', '{', 'null', '{"revision":"x","mode":"on"}', '{"revision":5,"mode":"maybe"}']) {
        const b = browser()
        b.values.set(KEY, junk)
        const t = b.open('off', 1)
        assert.equal(t.curtain.open, false, junk)
        assert.equal(t.reloads(), 0, junk)
    }
    const t = browser().open('off', 1, new Map(), false)
    assert.equal(t.curtain.open, false)
})

test('Harbor submits the actual search URL even when masking changed the form', () => {
    const submit = (mode, hasButtons) => {
        const t = browser().open(mode, 1)
        const values = new Map([['return_to', '/k/?search=████']])
        // Harbor's data-slot is masked when someone hides a word such as "menu"; its buttons' addresses are not.
        const target = {matches: s => !s.includes('data-slot'), querySelector: s => (hasButtons && s.includes('formaction') ? {} : null)}
        t.fire('formdata', {target, formData: values})
        return values.get('return_to')
    }
    assert.equal(submit('on', true), '/k/?search=Zephyr')
    assert.equal(submit('on', false), '/k/?search=████')
    assert.equal(submit('off', true), '/k/?search=████')
})
