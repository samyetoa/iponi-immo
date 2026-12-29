<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | The addresses of the load balancer or CDN (e.g. Cloudflare) in front of the app, comma separated,
    | or "*" to trust the server that called us directly. Behind a proxy this is required: without it,
    | every visitor seems to come from the proxy's address, so the per-address sign-in limits would lock
    | everyone out together. Leave it empty when visitors reach the app directly: then X-Forwarded-For
    | headers are ignored and cannot be forged to dodge those limits.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
