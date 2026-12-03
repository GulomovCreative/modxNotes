<?php
/**
 * Check that _build/config.inc.php, modxNotes::VERSION and the release tag name the same version.
 *
 * Usage: php _build/ci/version.php [tag]
 *
 * The tag may be X.Y.Z or X.Y.Z-<release>, with or without a leading "v".
 */

$root = dirname(__DIR__, 2) . '/';
$config = require $root . '_build/config.inc.php';
require $root . 'core/components/modxnotes/model/modxnotes.class.php';

$version = $config['version'];
$errors = [];

if (modxNotes::VERSION !== $version) {
    $errors[] = 'modxNotes::VERSION is ' . modxNotes::VERSION . ", _build/config.inc.php says {$version}.";
}

$tag = isset($argv[1]) ? trim($argv[1]) : '';
if ($tag !== '' && !in_array(preg_replace('/^v/', '', $tag), [$version, $version . '-' . $config['release']], true)) {
    $errors[] = "The tag {$tag} does not match version {$version}-{$config['release']} from _build/config.inc.php.";
}

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}

echo "{$version}-{$config['release']}\n";
