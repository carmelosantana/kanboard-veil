import test from 'node:test'
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {runInNewContext} from 'node:vm'

function tab(mode = 'off') {
    const listeners = {}
    const addEventListener = (type, fn) => { listeners[type] = fn }
    const fire = (type, event) => listeners[type]?.(event)
    let reloads = 0
    const curtain = {
        dataset: {user: '42'}, open: false,
        showModal() { this.open = true }, close() { this.open = false }, addEventListener,
    }
    const document = {
        addEventListener, documentElement: {dataset: {veil: mode}},
        currentScript: {src: 'https://test/k/plugins/Veil/Assets/js/tabs.js'},
        getElementById: () => curtain,
    }
    const location = {pathname:'/k/', search:'?search=Zephyr', reload: () => reloads++}
    const values = new Map()
    const localStorage = {getItem: k => values.get(k), setItem: (k,v) => values.set(k,v)}
    const src = new URL('../../Assets/js/tabs.js', import.meta.url)
    runInNewContext(readFileSync(src,'utf8'), {document, location, localStorage, URL, window:{addEventListener}})
    fire('DOMContentLoaded')
    return {fire, curtain, reloads: () => reloads,
        change: newValue => fire('storage', {key:[...values.keys()][0], newValue})}
}

test('another tab reloads in both directions and ignores unrelated storage', () => {
    for (const mode of ['on','off']) {
        const t = tab(mode)
        t.fire('storage', {key:'unrelated', newValue:'on'})
        t.change(mode)
        assert.equal(t.reloads(), 0)
        t.change(mode === 'off' ? 'on' : 'off')
        assert.equal(t.reloads(), 1)
    }
})

test('a draft stays covered until the original mode returns', () => {
    const t = tab()
    t.fire('input', {target: {isConnected:true, matches: () => true}})
    t.change('on')
    assert.equal(t.curtain.open, true)
    t.change('off')
    assert.equal(t.curtain.open, false)
    assert.equal(t.reloads(), 0)
})

test('Harbor submits the actual search URL even when the hidden field was masked', () => {
    const t = tab('on')
    const values = new Map([['return_to','/k/?search=████']])
    t.fire('formdata', {target:{matches: () => true}, formData:values})
    assert.equal(values.get('return_to'), '/k/?search=Zephyr')
})
