// Accessibility audit for the MARLA public catalog. See docs/ACCESSIBILITY.md.
//
//   cd tests/a11y && npm install && BASE=http://localhost:8081 node audit.js
//
// For each sample page: axe-core with the WCAG 2.0-2.2 A/AA rules (desktop), no
// console errors, one main landmark and one h1, and no sideways scrolling on a phone.
// Exits non-zero if anything fails. Read-only: it only loads pages.
const { chromium, devices } = require('playwright');
const { AxeBuilder } = require('@axe-core/playwright');

const ROOT = (process.env.BASE || 'http://localhost:8081').replace(/\/$/, '');
const B = ROOT + '/index.php';
// Override with PAGES="url1 url2" when these sample records change.
const PAGES = process.env.PAGES ? process.env.PAGES.split(/\s+/) : [
	ROOT + '/',
	B + '/Browse/occurrences',
	B + '/Browse/objects',
	B + '/Detail/occurrences/c6r3bghd',
	B + '/Detail/objects/2024.1.12',
	B + '/Search/objects?search=mario',
];
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

(async () => {
	const browser = await chromium.launch();
	let failures = 0;
	const fail = (url, msg) => { failures++; console.log(`FAIL ${url}\n     ${msg}`); };

	const desktop = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
	const errors = [];
	desktop.on('console', m => m.type() === 'error' && errors.push(m.text()));
	desktop.on('pageerror', e => errors.push(String(e)));
	for (const url of PAGES) {
		errors.length = 0;
		const before = failures;
		const res = await desktop.goto(url, { waitUntil: 'networkidle', timeout: 60000 });
		if (!res || res.status() !== 200) { fail(url, `HTTP ${res && res.status()}`); continue; }
		const axe = await new AxeBuilder({ page: desktop }).withTags(TAGS).analyze();
		for (const v of axe.violations) {
			fail(url, `axe ${v.impact} ${v.id}: ${v.help} (${v.nodes.length}x, e.g. ${v.nodes[0].target.join(' ')})`);
		}
		const s = await desktop.evaluate(() => ({
			mains: document.querySelectorAll('main, [role=main]').length,
			h1s: document.querySelectorAll('h1').length,
		}));
		if (s.mains !== 1) fail(url, `${s.mains} main landmarks (want 1)`);
		if (s.h1s !== 1) fail(url, `${s.h1s} h1 elements (want 1)`);
		for (const e of errors) fail(url, `console error: ${e.slice(0, 160)}`);
		if (failures === before) console.log(`ok   ${url}`);
	}

	const phone = await (await browser.newContext(devices['iPhone 13'])).newPage();
	for (const url of PAGES) {
		await phone.goto(url, { waitUntil: 'networkidle', timeout: 60000 });
		if (await phone.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)) {
			fail(url, 'scrolls sideways on a phone (iPhone 13 viewport)');
		}
	}

	await browser.close();
	console.log(failures ? `\n${failures} problem(s).` : '\nAll checks passed.');
	process.exit(failures ? 1 : 0);
})();
