<?php

/*
 * Sets one value in a .env file safely, whatever characters it contains.
 * Used by deploy/install.sh:  K=DB_PASSWORD V='p@ss"word$1' php deploy/set-env.php /path/.env
 * The value comes from the environment (not the command line), so it never shows in the process list.
 */
[$file, $key, $value] = [$argv[1] ?? '', (string) getenv('K'), (string) getenv('V')];
if ($file === '' || ! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
    fwrite(STDERR, "usage: K=KEY V=value php set-env.php /path/.env\n");
    exit(1);
}
// Single quotes are taken literally by Laravel's .env reader ($ and \ need no escaping);
// a value containing a single quote uses double quotes with escaping instead.
$quoted = ! str_contains($value, "'")
    ? "'".$value."'"
    : '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
$line = $key.'='.($value === '' ? '' : $quoted);
$text = is_file($file) ? (string) file_get_contents($file) : '';
$pattern = '/^'.preg_quote($key, '/').'=.*$/m';
$text = preg_match($pattern, $text)
    ? preg_replace_callback($pattern, fn () => $line, $text, 1)
    : rtrim($text)."\n".$line."\n";
file_put_contents($file, $text);
