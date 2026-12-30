<?php

/*
| Which other websites may call this site's API from a visitor's browser (CORS).
|
| None. The TaleemERP phone apps are native apps (CORS does not apply to them) and the
| website calls its own API from the same address. Allowing "*" (Laravel's default)
| would let any other website sign visitors in through our API from its own page and
| read the answer, e.g. a look-alike site. Only this site's own address (and old
| addresses after a move) is allowed.
*/

$own = array_values(array_unique(array_filter(array_map(
    fn ($url) => ($p = parse_url(trim((string) $url))) && isset($p['scheme'], $p['host']) ? $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '') : null,
    [env('APP_URL'), ...explode(',', (string) env('OLD_APP_URLS', ''))],
))));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $own,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
