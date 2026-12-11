<?php

use Illuminate\Filesystem\Filesystem;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$directory = $argv[1] ?? '';
if (! preg_match('#\A/tmp/kokontozai-concurrency-[a-f0-9]+\z#', $directory)) {
    throw new RuntimeException('Unexpected concurrency directory.');
}
(new Filesystem)->deleteDirectory($directory);
if (is_dir($directory)) {
    throw new RuntimeException('Concurrency directory cleanup failed.');
}
