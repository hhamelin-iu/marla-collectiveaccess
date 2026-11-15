/*
 * Welcoming MARLA Quick-Start banner on the Providence Dashboard.
 * Expects window.MARLA_DASH_LINKS = { intake, objects, works, lots } set by marlaIntakePlugin.
 */
document.addEventListener('DOMContentLoaded', function () {
	var links = window.MARLA_DASH_LINKS;
	if (!links) { return; }
	var dash = document.querySelector('#mainContentFull .dashboard, .dashboard');
	if (!dash || document.getElementById('marla-dash-banner')) { return; }

	var banner = document.createElement('div');
	banner.id = 'marla-dash-banner';
	banner.className = 'marla-dash-banner';

	var text = document.createElement('div');
	text.className = 'marla-dash-banner-text';
	var h2 = document.createElement('h2');
	h2.textContent = 'MARLA Collection Workspace';
	var p = document.createElement('p');
	p.textContent = 'Accession new donations, link physical artifacts to Playable Works, and audit IP holdings.';
	text.appendChild(h2);
	text.appendChild(p);

	var actions = document.createElement('div');
	actions.className = 'marla-dash-actions';

	[
		{ label: '+ Start Intake Workflow', href: links.intake, cls: 'marla-dash-btn primary' },
		{ label: 'Browse Artifacts', href: links.objects, cls: 'marla-dash-btn' },
		{ label: 'Playable Works', href: links.works, cls: 'marla-dash-btn' },
		{ label: 'Accession Lots', href: links.lots, cls: 'marla-dash-btn' }
	].forEach(function (item) {
		if (!item.href) { return; }
		var a = document.createElement('a');
		a.href = item.href;
		a.className = item.cls;
		a.textContent = item.label;
		actions.appendChild(a);
	});

	banner.appendChild(text);
	banner.appendChild(actions);
	dash.parentNode.insertBefore(banner, dash);
});
