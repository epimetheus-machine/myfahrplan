<?php

/**
 * Returns the importmap for this application.
 *
 * All third-party modules are vendored into assets/lib/ and referenced by
 * local path: nothing is downloaded from a CDN, neither at build time nor at
 * runtime. See assets/lib/README.md for versions and sources.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    'bootstrap' => [
        'path' => './assets/lib/bootstrap/bootstrap.bundle.min.js',
    ],
    'htmx.org' => [
        'path' => './assets/lib/htmx/htmx.esm.js',
    ],
];
