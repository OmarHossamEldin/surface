<?php

declare(strict_types=1);

require dirname(__DIR__) . '/autoload.php';

use Surface\App;
use Surface\Navigator;
use Surface\Node;
use Surface\Signal;

$uiClasses = [App::class, Navigator::class, Signal::class];
$protocolMethods = ['type', 'props', 'children', 'handle', 'snapshot', 'dispatch', 'tick'];
$groups = ['ui' => [], 'protocol' => [], 'sdk' => []];

foreach (glob(dirname(__DIR__) . '/src/*.php') as $file) {
    $class = new ReflectionClass('Surface\\' . basename($file, suffix: '.php'));
    $isUi =
        $class->getName() === Node::class
        || $class->isSubclassOf(Node::class)
        || in_array($class->getName(), $uiClasses, strict: true);

    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class->getName()) {
            continue;
        }
        $group = 'sdk';
        if ($isUi) {
            $group = in_array($method->getName(), $protocolMethods, strict: true) ? 'protocol' : 'ui';
        }
        $groups[$group][] = $class->getShortName() . '::' . $method->getName();
    }
}

foreach ($groups as &$methods) {
    sort($methods);
}
unset($methods);

printf("NSH-facing PHP API: %d public method declarations\n", count($groups['ui']));
printf("UI runtime protocol: %d public method declarations\n", count($groups['protocol']));
printf("Other PHP SDK API: %d public method declarations\n", count($groups['sdk']));
printf("Total PHP API: %d public method declarations\n", array_sum(array_map('count', $groups)));

foreach ($groups as $group => $methods) {
    echo "\n" . $group . ":\n";
    foreach ($methods as $method) {
        echo '  ' . $method . "\n";
    }
}
