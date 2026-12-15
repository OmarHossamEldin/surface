<?php

declare(strict_types=1);

require __DIR__ . '/../../scripts/cli.php';
function patchSource(string $file, string $anchor, string $replacement): void
{
    $path = "ext/standard/$file";
    $source = str_replace($anchor, $replacement, file_get_contents($path), $count);
    ensure($count === 1, "Unexpected PHP source in $file");
    file_put_contents($path, $source);
}

$dns =
    "\tZEND_FE(dns_get_record, arginfo_dns_get_record)\n\tZEND_FE(dns_get_mx, arginfo_dns_get_mx)\n\t"
    . 'ZEND_RAW_FENTRY("getmxrr", zif_dns_get_mx, arginfo_getmxrr, 0, NULL, NULL)';
patchSource('basic_functions_arginfo.h', $dns, "#if defined(PHP_WIN32) || defined(HAVE_FULL_DNS_FUNCS)\n$dns\n#endif");
patchSource(
    'php_fopen_wrapper.c',
    "#ifdef HAVE_UNISTD_H\n\t\tdtablesize = getdtablesize();",
    "#if defined(__ANDROID__)\n\t\tlong limit = sysconf(_SC_OPEN_MAX);\n\t\tdtablesize = limit > 0 && limit < INT_MAX ? (int)limit : INT_MAX;\n#elif defined(HAVE_UNISTD_H)\n\t\tdtablesize = getdtablesize();",
);
