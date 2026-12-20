<?php

declare(strict_types=1);

use Surface\Column;
use Surface\NodeSnapshot;
use Surface\Text;

require __DIR__ . '/../autoload.php';

$tree = new Column('root', array_map(static fn(int $i) => new Text("row$i", "Line $i"), range(1, 2000)));
$samples = [];
for ($i = 0; $i < 31; ++$i) {
    $nodes = [];
    $start = hrtime(true);
    $json = json_encode(NodeSnapshot::serialize($tree, $nodes), JSON_THROW_ON_ERROR);
    $samples[] = hrtime(true) - $start;
}
sort($samples);
printf(
    "Median %.3f ms; peak %d bytes; SHA-256 %s\n",
    $samples[15] / 1e6,
    memory_get_peak_usage(),
    hash('sha256', $json),
);
