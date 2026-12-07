/*
 * Main JavaScript entry point, included via the importmap() Twig function.
 *
 * Bootstrap registers its data API (data-bs-*) when it is imported.
 * htmx processes hx-* attributes once the document is loaded.
 */
import './lib/bootstrap/bootstrap.min.css';
import './styles/app.css';

import 'bootstrap';
import htmx from 'htmx.org';

window.htmx = htmx;
