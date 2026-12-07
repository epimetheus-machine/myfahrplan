# Vendored third-party assets

These files are copied verbatim from the published npm packages and served
locally through AssetMapper. No CDN is used.

| Package | Version | Files | License |
|---|---|---|---|
| [bootstrap](https://getbootstrap.com/) | 6.0.0-alpha.2 | `dist/css/bootstrap.min.css`, `dist/js/bootstrap.bundle.min.js` | MIT (`bootstrap/LICENSE`) |
| [htmx.org](https://htmx.org/) | 2.0.11 | `dist/htmx.esm.js` | 0BSD (`htmx/LICENSE`) |
| [lucide-static](https://lucide.dev/) | 1.88.0 | selected `icons/*.svg` in `assets/icons/lucide/` (license comment removed) | ISC (`assets/icons/lucide/LICENSE`) |

To update a package, download it with `npm pack <name>@<version>`, copy the
files listed above and update this table.

The source map files are not vendored; the `sourceMappingURL` comments in the
Bootstrap files only matter when browser developer tools are open.
