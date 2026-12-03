const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const handlers = {}, nodes = new Map();
const document = {readyState:'loading', getElementById() { return null; }, addEventListener(name, fn) { handlers['native:' + name] = fn; }};
function node(id) { if (!nodes.has(id)) nodes.set(id, {value:'', props:{}, length:0}); return nodes.get(id); }
function $(selector) {
    if (selector === document) return {on(name, fn) { handlers[name] = fn; }};
    const data = typeof selector === 'object' ? selector : node(selector);
    return {
        get length() { return data.length; },
        addClass() { return this; },
        val(value) { if (value === undefined) return data.value; data.value = value; return this; },
        prop(name, value) { if (value === undefined) return data.props[name]; data.props[name] = value; return this; },
        trigger() { return this; }, on(name, fn) { data[name] = fn; return this; },
        append(html) { for (const match of html.matchAll(/id="([^"]+)"/g)) node('#'+match[1]).length = 1; return this; },
        text(value) { data.value=value; return this; }, html() { return String(data.value).replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
    };
}
const inputs = {'_sp_download':{value:'1',props:{}}, '_sp_modal':{value:'42',props:{}}};
const field = {querySelector(selector) { return inputs[Object.keys(inputs).find(key=>selector.includes(key))]; }};
const window = {addEventListener() {}, SP_CONTENT_ACCESS:{modals:[{id:42,title:'Form modal'}]}};
const wpLink = {getAttrs() { return {href:'https://example.test/report.pdf',target:null}; },buildHtml(attrs) { return '<a href="'+attrs.href+'">'; },update() { return 'native-update'; }};
window.wpLink=wpLink;
vm.runInNewContext(fs.readFileSync(__dirname+'/../plugins/sp-content-access/admin.js','utf8'), {window,wpLink,document,jQuery:$,console});
handlers['native:click']({target:{closest(selector) { return selector.includes('acf-field') ? field : null; }}});
handlers['wplink-open']();
assert.strictEqual($('#sp-link-download').prop('checked'), true);
assert.strictEqual($('#sp-link-modal').val(),'42');
assert.strictEqual(wpLink.getAttrs()['data-sp-modal'],'42');
assert.match(wpLink.buildHtml(wpLink.getAttrs()), /data-sp-download="1" data-sp-modal="42"/);
$('#sp-link-modal').val('43');
assert.strictEqual(wpLink.update(),'native-update');
assert.strictEqual(inputs._sp_download.value,'1');
assert.strictEqual(inputs._sp_modal.value,'43');
handlers['wplink-close']();
assert.strictEqual($('#wp-link-target').prop('disabled'),false);
// Opening a new editor link never inherits an earlier ACF field's action.
handlers['wplink-open']();
assert.strictEqual($('#sp-link-download').prop('checked'),false);
assert.strictEqual(wpLink.getAttrs()['data-sp-download'],null);
assert.doesNotMatch(wpLink.buildHtml(wpLink.getAttrs()),/data-sp-download/);
wpLink.isMCE=()=>true;
window.tinymce={activeEditor:{selection:{getNode(){return {}; }},dom:{getParent(){return {getAttribute(name){return {'data-sp-download':'1','data-sp-modal':'42'}[name]; }}; }}}};
handlers['wplink-open']();
assert.strictEqual($('#sp-link-download').prop('checked'),true);
assert.strictEqual($('#sp-link-modal').val(),'42');
console.log('Content access editor: ACF persistence, TinyMCE metadata and context reset passed.');
