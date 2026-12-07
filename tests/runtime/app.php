<?php

declare(strict_types=1);

$autoload = getenv('SURFACE_AUTOLOAD');
require $autoload ? $autoload : throw new RuntimeException('Run with the Surface SDK.');

use Surface\App;
use Surface\Text;

foreach ([
    'PDO',
    'pdo_sqlite',
    'sqlite3',
    'openssl',
    'curl',
    'mbstring',
    'intl',
    'dom',
    'SimpleXML',
    'xml',
    'xmlreader',
    'xmlwriter',
    'zip',
    'sodium',
    'bcmath',
    'fileinfo',
    'session',
    'tokenizer',
    'ctype',
    'filter',
    'Phar',
] as $extension) {
    if (!extension_loaded($extension)) {
        throw new RuntimeException("Missing embedded PHP extension: {$extension}");
    }
}

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE items (name TEXT NOT NULL)');
$db->prepare('INSERT INTO items VALUES (?)')->execute(['SurfacePHP']);
$name = $db->query('SELECT name FROM items')->fetchColumn();

App::run(new Text('runtime', 'Embedded PHP ' . PHP_VERSION . ": {$name}"));
