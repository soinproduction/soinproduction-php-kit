'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const php = fs.readFileSync(path.join(__dirname, '../acf/sp-term-selector/index.php'), 'utf8');
const source = php.match(/<<<'JS'\n([\s\S]*?)\nJS;/)[1];
const actions = {};
const observed = [];
const acf = { addAction(name, callback) { actions[name] = callback; } };
class IntersectionObserver {
    observe(widget) { observed.push(widget); }
}

// Model only the jQuery operations used before a selector becomes visible.
function jquery(node) {
    if (typeof node === 'function') return node(jquery);
    if (node.jquery) return node;
    return {
        jquery: true,
        length: 1,
        get() { return node; },
        data(key, value) {
            if (value !== undefined) node[key] = value;
            return node[key];
        },
        closest(selector) { return {length: selector === '.acf-clone' && node.isClone ? 1 : 0}; },
        find(selector) {
            if (selector !== '.sp-stax') return this;
            const widgets = [...(node.widgets || [])];
            return {
                addBack(filter) {
                    if (filter === selector && node.isWidget) widgets.push(node);
                    return this;
                },
                each(callback) { widgets.forEach(widget => callback.call(widget)); },
            };
        },
        attr() { return 'terms[mode]'; },
        on() { return this; },
    };
}

const existing = {isWidget: true};
const clone = {isWidget: true, isClone: true};
const document = {widgets: [existing, clone]};
vm.runInNewContext(source, {document, jQuery: jquery, acf, IntersectionObserver, window: {acf, IntersectionObserver}});
assert.deepEqual(observed, [existing], 'only real controls should be observed on page load');

const embedded = {isWidget: true};
const second = {isWidget: true};
const row = jquery({widgets: [embedded, second, clone]});
actions.append(row);
actions.append(row);
assert.deepEqual(observed, [existing, embedded, second], 'each embedded control should initialize once');

const standalone = {isWidget: true};
actions.append(jquery(standalone));
assert.equal(observed.length, 4);
assert.equal(observed[3], standalone, 'the appended element itself can be a selector');
console.log('Smart Taxonomy: existing, embedded, repeated, cloned and standalone controls passed.');
