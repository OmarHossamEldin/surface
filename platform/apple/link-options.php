<?php

declare(strict_types=1);

require __DIR__ . '/../../scripts/build.php';
$flags = trim(output([$argv[1], '--ldflags']));
ensure($flags === '', "Unsupported PHP linker flags: $flags");
$flags = preg_split('/\s+/', trim(output([$argv[1], '--libs'])), flags: PREG_SPLIT_NO_EMPTY);
$libs = [];
while ($flags) {
    $flag = array_shift($flags);
    if (str_starts_with($flag, '-l') && strlen($flag) > 2) {
        $libs[] = substr($flag, 2);
    } else {
        ensure($flag === '-framework' && $flags, "Unsupported PHP library flag: $flag");
        $libs[] = 'framework=' . array_shift($flags);
    }
}
echo implode(' ', $libs) . "\n";
