'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

function harness(source, fieldCount = 1) {
    const listeners = new Map();
    const jqueryHandlers = [];
    let changes = 0;
    let focused = null;
    class Element {
        constructor(tag, attributes = {}) { this.tag = tag; this.attributes = {...attributes}; this.children = []; this.parent = null; this.value = attributes.value || ''; this.name = attributes.name || ''; this.disabled = false; this.hidden = false; this.textContent = ''; }
        appendChild(child) { child.parent = this; this.children.push(child); return child; }
        matches(selector) { return selector.split(',').some(part => { part = part.trim(); if (part[0] === '[') { const match = part.match(/^\[([^=\]]+)(?:="([^"]*)")?\]$/); return match && this.hasAttribute(match[1]) && (match[2] === undefined || this.getAttribute(match[1]) === match[2]); } if (part === '.acf-clone') { return this.attributes.class === 'acf-clone'; } return this.tag === part; }); }
        querySelectorAll(selector) { const found = []; for (const child of this.children) { if (child.matches(selector)) found.push(child); found.push(...child.querySelectorAll(selector)); } return found; }
        querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
        closest(selector) { let current = this; while(current) { if(current.matches(selector)) return current; current = current.parent; } return null; }
        contains(other) { return other === this || this.children.some(child => child.contains(other)); }
        hasAttribute(name) { return Object.hasOwn(this.attributes, name); }
        getAttribute(name) { return this.hasAttribute(name) ? this.attributes[name] : null; }
        setAttribute(name, value) { this.attributes[name] = String(value); }
        get isConnected() { return form.contains(this); }
        get nextElementSibling() { return this.parent && this.parent.children[this.parent.children.indexOf(this) + 1]; }
        get previousElementSibling() { return this.parent && this.parent.children[this.parent.children.indexOf(this) - 1]; }
        remove() { this.parent.children.splice(this.parent.children.indexOf(this), 1); this.parent = null; }
        focus() { focused = this; }
        dispatchEvent(event) { if(event.type === 'change') changes++; }
        set innerHTML(value) { this.children = []; if(this.tag !== 'tr') throw new Error('Unexpected fixture markup'); this.appendChild(new Element('td')).appendChild(new Element('input', {'data-sp-breakpoint-label':''})); this.appendChild(new Element('td')).appendChild(new Element('input', {'data-sp-breakpoint-width':''})); this.appendChild(new Element('td')).appendChild(new Element('button', {'data-sp-breakpoint-remove':''})); }
    }
    const form = new Element('form');
    const definitions = [{key:'tablet',label:'Tablet',below:1024},{key:'mobile',label:'Mobile',below:576}];
    const roots = [];
    function addRow(root, data) { const row = new Element('tr', {'data-sp-breakpoint-row':'','data-key':data.key}); row.innerHTML = ''; row.querySelector('[data-sp-breakpoint-label]').value = data.label; row.querySelector('[data-sp-breakpoint-width]').value = String(data.below); root.querySelector('[data-sp-breakpoint-rows]').appendChild(row); return row; }
    for(let i=0;i<fieldCount;i++) {
        const root = form.appendChild(new Element('div', {'data-sp-breakpoint-settings':'','data-defaults':JSON.stringify(definitions)}));
        root.appendChild(new Element('input', {'data-sp-breakpoints-value':'',name:'acf_fields[field_'+i+'][responsive_breakpoints]',value:JSON.stringify(definitions)}));
        root.appendChild(new Element('tbody', {'data-sp-breakpoint-rows':''}));
        const error = root.appendChild(new Element('p', {'data-sp-breakpoint-error':''})); error.hidden = true;
        for(const key of ['add','reset']) root.appendChild(new Element('button', {['data-sp-breakpoint-'+key]:''}));
        definitions.forEach(row => addRow(root,row)); roots.push(root);
    }
    const document = {addEventListener(name, handler) { if(!listeners.has(name)) listeners.set(name,[]); listeners.get(name).push(handler); },createElement(tag) { return new Element(tag); }};
    const jquery = target => ({on(name, selector, handler) { jqueryHandlers.push({target,handler:handler||selector}); }});
    vm.runInNewContext(source,{document,window:{jQuery:jquery},Event:class {constructor(type,options){this.type=type;Object.assign(this,options);}},Set,WeakSet,JSON,Number,Array,Date,Math});
    function event(target, original) { return {target,originalEvent:original,prevented:false,stopped:false,preventDefault(){this.prevented=true;if(original)original.prevented=true;},stopImmediatePropagation(){this.stopped=true;if(original)original.stopped=true;}}; }
    function emit(name,target) { const e=event(target); for(const handler of listeners.get(name)||[]) {handler(e);if(e.stopped)break;}return e; }
    function submit(kind='native') { const e=event(form); if(kind==='native')for(const handler of listeners.get('submit')||[]) {handler(e);if(e.stopped)break;} if(!e.stopped)for(const binding of jqueryHandlers) {if(binding.target!==document&&binding.target!==form)continue;binding.handler(event(form,kind==='native'?e:undefined));if(e.stopped)break;} return e; }
    function input(root,index,name,value) {const control=root.querySelectorAll('[data-sp-breakpoint-row]')[index].querySelector('[data-sp-breakpoint-'+name+']');control.value=value;emit('input',control);return control;}
    return {roots,form,emit,submit,input,changes:()=>changes,focused:()=>focused,rows:root=>root.querySelectorAll('[data-sp-breakpoint-row]'),state:root=>JSON.parse(root.querySelector('[data-sp-breakpoints-value]').value)};
}

const source = fs.readFileSync(path.join(__dirname,'../acf/sp-background-media/assets/background-breakpoints.js'),'utf8');
let checks=0;
function check(name,fn) {fn();checks++;}
check('untouched large group does not send changes on save',()=>{const h=harness(source,36);h.submit();assert.equal(h.changes(),0);});
check('typing does not synthesize ACF changes',()=>{const h=harness(source);for(const text of ['S','Sm','Small tablet'])h.input(h.roots[0],0,'label',text);assert.equal(h.changes(),0);assert.equal(h.state(h.roots[0])[0].label,'Small tablet');assert.equal(h.state(h.roots[0])[0].key,'tablet');});
check('removing a row sends exactly one change',()=>{const h=harness(source);h.emit('click',h.rows(h.roots[0])[1].querySelector('[data-sp-breakpoint-remove]'));assert.equal(h.changes(),1);assert.equal(h.state(h.roots[0]).length,1);});
check('restoring unchanged defaults does not dirty the field',()=>{const h=harness(source);h.emit('click',h.roots[0].querySelector('[data-sp-breakpoint-reset]'));assert.equal(h.changes(),0);});
check('restore adds the missing default once',()=>{const h=harness(source);h.emit('click',h.rows(h.roots[0])[1].querySelector('[data-sp-breakpoint-remove]'));h.emit('click',h.roots[0].querySelector('[data-sp-breakpoint-reset]'));assert.equal(h.changes(),2);assert.equal(h.state(h.roots[0]).length,2);});
check('duplicates block native submit and focus invalid width',()=>{const h=harness(source);const control=h.input(h.roots[0],1,'width','1024');const e=h.submit();assert.equal(e.prevented,true);assert.equal(h.focused(),control);});
check('jQuery-only submits validate on the form before ACF delegates',()=>{const h=harness(source);h.input(h.roots[0],1,'width','1024');h.submit('jquery');assert.equal(h.roots[0].querySelector('[data-sp-breakpoint-error]').hidden,false);assert.ok(h.focused());});
check('empty draft cannot erase the last valid configuration',()=>{const h=harness(source);h.emit('click',h.roots[0].querySelector('[data-sp-breakpoint-add]'));assert.equal(h.submit().prevented,true);assert.equal(h.state(h.roots[0]).length,2);});
check('new tab gets a stable key and sorts by width',()=>{const h=harness(source);h.emit('click',h.roots[0].querySelector('[data-sp-breakpoint-add]'));h.input(h.roots[0],2,'label','Small tablet');h.input(h.roots[0],2,'width','767');const first=h.state(h.roots[0])[1];h.input(h.roots[0],2,'label','Portrait');assert.equal(h.state(h.roots[0])[1].key,first.key);assert.equal(h.state(h.roots[0])[1].below,767);});
check('unrelated inputs do not affect breakpoint settings',()=>{const h=harness(source);h.emit('input',h.form);h.submit();assert.equal(h.changes(),0);});
if(process.argv[2]) { const before=harness(fs.readFileSync(process.argv[2],'utf8'),36);before.submit();const after=harness(source,36);after.submit();console.log('36 untouched fields, native save change events: '+before.changes()+' before / '+after.changes()+' after'); }
console.log('Background breakpoint admin: '+checks+' checks passed.');
