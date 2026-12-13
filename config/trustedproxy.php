<?php

$proxies = env('TRUSTED_PROXIES');

return [
    /*
    | Comma-separated IP addresses or CIDRs of reverse proxies in front of the app.
    | Leave empty when exposed directly so client X-Forwarded-* headers cannot spoof IPs.
    */
    'proxies' => $proxies ? array_values(array_filter(array_map('trim', explode(',', (string) $proxies)))) : [],
];
