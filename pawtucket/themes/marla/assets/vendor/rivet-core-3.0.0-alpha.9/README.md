# Rivet 3.0.0-alpha.9 (Indiana University design system)

Self-hosted copy of the `rivet-core@3.0.0-alpha.9` npm package (`dist/` files only), BSD-3-Clause.
Served from this theme so the public catalog does not load code from a third-party CDN.

To upgrade: `npm pack rivet-core@<version>`, copy `dist/rivet*.css` and `dist/rivet.js` into a new
`rivet-core-<version>/` folder, update the paths in `views/pageFormat/pageHeader.php` and `pageFooter.php`,
and check the header, footer and breadcrumbs on phone and desktop.
