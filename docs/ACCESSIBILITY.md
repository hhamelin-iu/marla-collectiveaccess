# Accessibility

Target: **WCAG 2.2 AA** for the public catalog (Pawtucket), which is what IU expects
of public web content. The staff CMS (Providence) is upstream CollectiveAccess. MARLA's
own additions there (the intake screen, the sidebar boxes, `local.css`) are held to the
same standard.

## How to check

```bash
cd tests/a11y && npm install
BASE=http://localhost:8081 node audit.js      # live public catalog
BASE=http://localhost:8083 node audit.js      # a staging container
```

On a set of sample pages, `audit.js` runs axe-core with the WCAG 2.0–2.2 A/AA rules.
It also fails on console errors, on more or less than one `main` landmark or one
`h1`, and on sideways scrolling at phone width. It only loads pages. If the sample
records change, pass different URLs with `PAGES="..."`.

axe finds about a third of real problems. After any change to a page layout, also:

- **Keyboard.** Tab through the page. Every control is reached once, in reading order,
  with a visible focus ring. Cover images and decorative icons are skipped: each card
  has one stop, its title link. On a phone-width window, the filter panel opens as a
  dialog, Esc closes it, and focus returns to the Filter button.
- **Zoom.** Set the browser to 200%. Nothing is cut off and nothing scrolls sideways.
- **Screen reader** (VoiceOver or NVDA). Pages read title first, then facts. Links that
  open a new tab say so.

## Where the fixes live

| What | Where |
| --- | --- |
| Colour tokens, focus ring, underlined links, reduced motion, `.sr-only`, phone breadcrumbs, 24px filter targets | `pawtucket/themes/marla/assets/pawtucket/css/marla-a11y.css` |
| Filter panel as a dialog (focus, Esc, labels) | `pawtucket/themes/marla/assets/pawtucket/js/marla.js` |
| One `main` landmark | `views/pageFormat/pageHeader.php` (`main#main-content` is the landmark; the inner Pawtucket wrapper is a plain `div`) |
| One tab stop per card (image links `tabindex=-1 aria-hidden`) | `views/Browse/browse_results_*_html.php`, `views/Search/*_subview*.php`, `views/Front/front_page_html.php` |
| Decorative platform icons (`aria-hidden`, empty alt) | `marlaGetPlatformIconsHtml()` in `helpers/marlaHelpers.php` |
| Detail pages: heading order, `dl` facts, title before photo in the HTML | `views/Details/ca_*_default_html.php`, `css/marla-detail.css` |
| Providence: labelled intake inputs, contrast of `--marla-muted` and the sidebar badge | `tools/providence_plugin/marlaIntake/themes/default/views/partials/`, `providence/themes/default/css/local.css` |

## Rules for new templates

- Text colours come from the tokens in `marla-a11y.css`. They give at least 4.5:1 on
  the white and light-grey surfaces; check any new pairing with a contrast tool.
- One `h1` per page, and headings that don't skip levels. Use `.sr-only` for a heading
  that is needed for structure but not visually.
- A card or row has one link to its record. Other links to the same place get
  `tabindex="-1" aria-hidden="true"`.
- Icons next to text get `aria-hidden="true"` and `alt=""`. An icon without text gets
  a label.
- Links with `target="_blank"` include `<span class="sr-only"> (opens in a new tab)</span>`.
- Touch targets are at least 24×24 px (44 px for the main buttons on phones).

## Known gaps

- Providence's header quick-search box (`#caQuickSearchFormText`) has no label in upstream
  `menuBar.php`. The intake plugin names it "Quick search" at page load
  (`hookRenderMenuBar`). It skips the box if a label already exists, so it can be
  deleted once upstream fixes the template.
- The Google Maps scripts Pawtucket loads for the "maps" asset group are stripped in
  `pageHeader.php`, because MARLA shows no maps. If maps are ever wanted, remove that
  filter and audit the map widget.
