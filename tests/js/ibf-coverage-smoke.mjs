import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import {fileURLToPath} from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

function makeEl(tag = 'div') {
	const el = {
		tag,
		children: [],
		attributes: {},
		listeners: {},
		style: {},
		classList: {
			_classes: new Set(),
			contains(c) { return this._classes.has(c); },
			add(c) { this._classes.add(c); }
		},
		value: '',
		textContent: '',
		innerHTML: '',
		parentNode: null,
		nextSibling: null,
		appendChild(child) { child.parentNode = el; el.children.push(child); return child; },
		insertBefore(child) { child.parentNode = el; el.children.unshift(child); return child; },
		remove() {
			if (el.parentNode) {
				el.parentNode.children = el.parentNode.children.filter((c) => c !== el);
				el.parentNode = null;
			}
		},
		addEventListener(type, handler) { (el.listeners[type] ||= []).push(handler); },
		dispatch(type, event = {}) {
			event.target = event.target ?? el;
			event.preventDefault ||= () => { event.defaultPrevented = true; };
			(el.listeners[type] || []).forEach((h) => h(event));
		},
		setAttribute(name, value) { el.attributes[name] = String(value); },
		getAttribute(name) { return name in el.attributes ? el.attributes[name] : null; },
		querySelector() { return el._qs?.() ?? null; },
		querySelectorAll() { return el._qsa?.() ?? []; },
		closest() { return el._closest?.() ?? null; },
		focus() { el.focused = true; }
	};
	return el;
}

function makeDocument({ids = {}, queryAll = {}, querySelectorAll = {}} = {}) {
	const docListeners = {};
	return {
		readyState: 'loading',
		_listeners: docListeners,
		addEventListener(type, handler) { (docListeners[type] ||= []).push(handler); },
		fireReady() { (docListeners['DOMContentLoaded'] || []).forEach((h) => h()); },
		getElementById(id) { return ids[id] ?? null; },
		querySelector(sel) { return queryAll[sel] ?? null; },
		querySelectorAll(sel) { return querySelectorAll[sel] ?? []; },
		createElement(tag) { return makeEl(tag); }
	};
}

function runModule(relPath, sandbox) {
	const file = path.join(root, relPath);
	const context = vm.createContext(sandbox);
	vm.runInContext(fs.readFileSync(file, 'utf8'), context, {filename: file});
}

// --- admin-fields.js: Zeilen hinzufuegen/entfernen, Optionen bei "Auswahl" ---
{
	const container = makeEl('tbody');
	container._qsa = () => container.children;
	container.querySelectorAll = (sel) => (sel === '.flz-ibf-feld-row' ? container.children : []);
	const addBtn = makeEl('button');
	const doc = makeDocument({ids: {'flz-ibf-felder-rows': container, 'flz-ibf-feld-add': addBtn}});

	// Vorhandene Row mit Typ-Select und Options-Textarea
	const select = makeEl('select');
	select.value = 'text';
	const options = makeEl('textarea');
	options.style.display = 'none';
	const row = makeEl('tr');
	row._qs = (sel) => (sel === '.flz-ibf-feld-type' ? select : sel === '.flz-ibf-feld-options' ? options : null);
	row._closest = () => row;
	row.querySelector = (sel) => (sel.includes('[label]') ? {name: 'flz_ibf_meta[felder][3][label]'} : row._qs(sel));
	container.appendChild(row);

	runModule('assets/js/admin-fields.js', {document: doc, window: {}});
	doc.fireReady();

	// Toggle bei bestehender Row: text -> Optionen versteckt
	assert.equal(options.style.display, 'none');
	select.value = 'select';
	select.classList.add('flz-ibf-feld-type');
	select._closest = () => row;
	container.dispatch('change', {target: select});
	assert.equal(options.style.display, '', 'Optionen sichtbar bei Typ select');

	// Zeile hinzufuegen
	const before = container.children.length;
	addBtn.dispatch('click');
	assert.equal(container.children.length, before + 1, 'Add-Button Sociales neue Zeile');

	// Entfernen: letzte Zeile (>1 vorhanden) wird entfernt
	const removeBtn = makeEl('button');
	removeBtn.classList.add('flz-ibf-feld-remove');
	const lastRow = container.children[container.children.length - 1];
	lastRow._closest = () => lastRow;
	removeBtn._closest = () => lastRow;
	container.dispatch('click', {target: removeBtn});
	assert.equal(container.children.length, before, 'Entfernen entfernt Zeile bei >1 Zeilen');
}

// --- admin-list.js: Notiz-Badges und Krank-Link ---
{
	const datalist = makeEl('datalist');
	datalist.options = [{value: 'Nachweis ausstehend'}, {value: ''}, {value: 'Grippe'}];
	const input = makeEl('input');
	input.value = '  alter Text ';
	input.parentNode = makeEl('div');
	const krank = makeEl('a');
	krank.setAttribute('href', 'admin.php?action=krank&id=5');
	const doc = makeDocument({
		ids: {'flz-ibf-notiz-datalist': datalist},
		querySelectorAll: {'.flz-ibf-aktion-krank': [krank], '.flz-ibf-notiz-input': [input]}
	});
	let promptResult = 'Grippe';
	const sandbox = {
		document: doc,
		window: {
			prompt: () => promptResult,
			location: {href: ''},
			setTimeout: (fn) => fn()
		}
	};
	runModule('assets/js/admin-list.js', sandbox);
	doc.fireReady();

	// Krank-Link mit Hinweis -> URL mit Parameter
	krank.dispatch('click', {});
	assert.match(sandbox.window.location.href, /flz_ibf_hinweis=Grippe/);

	// Abbruch (prompt null) -> keine Navigation
	promptResult = null;
	sandbox.window.location.href = '';
	krank.dispatch('click', {});
	assert.equal(sandbox.window.location.href, '', 'Abbruch navigiert nicht');

	// Fokus oeffnet Badge-Popup mit Standard-Tags + Datalist (dedupliziert)
	input.dispatch('focus');
	const popup = input.parentNode.children.find((c) => c.classList && c.attributes.role === 'listbox');
	assert.ok(popup, 'Popup wird eingefuegt');
	assert.equal(popup.style.display, '');
	const labels = popup.children.map((b) => b.textContent);
	assert.ok(labels.includes('mehrfach teilgenommen'));
	assert.ok(labels.includes('Grippe'), 'Datalist-Tag uebernommen');
	assert.equal(new Set(labels.map((l) => l.toLowerCase())).size, labels.length, 'Duplikate entfernt');

	// Klick auf Badge haengt Tag an den Feldwert an
	const badge = popup.children.find((b) => b.textContent === 'Grippe');
	badge.dispatch('mousedown', {});
	assert.match(input.value, /Grippe$/);
	assert.ok(input.focused, 'Fokus bleibt/kehrt ins Input');

	// Erneuter Klick auf selben Tag -> kein Duplikat
	badge.dispatch('mousedown', {});
	assert.equal(input.value.match(/Grippe/g).length, 1);

	// Blur versteckt Popup
	input.dispatch('blur');
	assert.equal(popup.style.display, 'none');
}

// --- block.js: Block-Registrierung und edit() ---
{
	const registered = {};
	const wp = {
		element: {createElement: (type, props, ...children) => ({type, props, children}), Fragment: 'Fragment'},
		blocks: {registerBlockType: (name, def) => { registered[name] = def; }},
		serverSideRender: 'ServerSideRender',
		blockEditor: {InspectorControls: 'InspectorControls'},
		components: {PanelBody: 'PanelBody', TextControl: 'TextControl'},
		i18n: {__: (s) => s}
	};
	runModule('assets/js/block.js', {window: {wp}});

	assert.ok(registered['flz-ibf/anmeldung'], 'Block registriert');
	const setAttrs = [];
	const tree = registered['flz-ibf/anmeldung'].edit({attributes: {fortbildungId: 7}, setAttributes: (a) => setAttrs.push(a)});
	assert.ok(tree, 'edit() liefert Elementbaum');
	assert.equal(registered['flz-ibf/anmeldung'].save(), null, 'save() ist null (dynamisch)');
	// onChange der TextControl parst int
	const textControl = tree.children[0].children[0].children[0];
	textControl.props.onChange('42');
	assert.equal(setAttrs.length, 1);
	assert.equal(setAttrs[0].fortbildungId, 42);
}

// --- termine-admin.js: Zeilen aus Template hinzufuegen, entfernen, renumber ---
{
	const list = makeEl('div');
	list.querySelectorAll = (sel) => (sel === '.flz-ibf-termin-row' ? list.children : []);
	const addBtn = makeEl('button');
	const template = makeEl('template');
	template.innerHTML = '<div class="flz-ibf-termin-row"><input name="flz_ibf_termine_rows[__INDEX__][start]" /><button class="flz-ibf-termin-remove">x</button></div>';
	const doc = makeDocument({
		ids: {
			'flz-ibf-termin-list': list,
			'flz-ibf-termin-add': addBtn,
			'flz-ibf-termin-template': template
		}
	});
	// createElement('div') mit innerHTML -> holder.querySelector liefert Row-Stub
	const origCreate = doc.createElement.bind(doc);
	doc.createElement = (tag) => {
		const el = origCreate(tag);
		if (tag === 'div') {
			Object.defineProperty(el, 'innerHTML', {
				set(html) {
					el._html = html;
					const row = makeEl('div');
					row.classList.add('flz-ibf-termin-row');
					const inputEl = makeEl('input');
					inputEl.setAttribute('name', (html.match(/name="([^"]+)"/) || [])[1] || '');
					const btn = makeEl('button');
					btn.classList.add('flz-ibf-termin-remove');
					row._qsa = () => [inputEl];
					row.querySelector = (sel) => (sel === 'input' ? inputEl : sel === '.flz-ibf-termin-remove' ? btn : null);
					row.querySelectorAll = (sel) => (sel === 'input' ? [inputEl] : []);
					btn._closest = () => row;
					row._closest = () => row;
					el._qs = () => row;
				}
			});
		}
		return el;
	};

	runModule('assets/js/termine-admin.js', {document: doc, window: {}});
	doc.fireReady();

	addBtn.dispatch('click');
	assert.equal(list.children.length, 1, 'Termin-Zeile hinzugefuegt');
	const row = list.children[0];
	assert.equal(row.attributes['aria-label'], 'Terminblock 1', 'renumber setzt aria-label');
	assert.match(row.querySelector('input').getAttribute('name'), /flz_ibf_termine_rows\[0\]\[start\]/, 'Index renummeriert');

	addBtn.dispatch('click');
	assert.equal(list.children.length, 2);
	assert.equal(list.children[1].attributes['aria-label'], 'Terminblock 2');

	// Entfernen der ersten Zeile -> Renummerierung
	const removeBtn = list.children[0].querySelector('.flz-ibf-termin-remove');
	list.dispatch('click', {target: removeBtn});
	assert.equal(list.children.length, 1, 'Zeile entfernt');
	assert.equal(list.children[0].attributes['aria-label'], 'Terminblock 1', 'neu nummeriert nach Entfernen');
}

console.log('OK: flz_ibf_anmeldung JavaScript coverage smokes');
