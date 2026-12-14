<?php

declare(strict_types=1);

require dirname(__DIR__) . '/autoload.php';

// Parameter names and defaults are part of the PHP named-argument contract.
$api = [];
foreach (glob(dirname(__DIR__) . '/src/*.php') as $file) {
    $class = new ReflectionClass('Surface\\' . basename($file, suffix: '.php'));
    if (str_contains((string) $class->getDocComment(), '@internal')) {
        continue;
    }
    $name = $class->getShortName();
    $api[$name] = Reflection::getModifierNames($class->getModifiers());
    $api[$name][] = $class->getParentClass() ? $class->getParentClass()->getName() : '';
    foreach ($class->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
        $api[$name . '::' . $constant->getName()] = $constant->getValue();
    }
    foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
        // PHP 8.4 omits asymmetric setter visibility from getModifierNames().
        $modifiers = Reflection::getModifierNames($property->getModifiers());
        $setter = match (true) {
            $property->isProtectedSet() => 'protected(set)',
            $property->isPrivateSet() => 'private(set)',
            default => null,
        };
        if ($setter !== null && !in_array($setter, $modifiers, strict: true)) {
            array_splice($modifiers, offset: 1, length: 0, replacement: [$setter]);
        }
        $api[$name . '::$' . $property->getName()] = [...$modifiers, (string) $property->getType()];
    }
    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (
            $method->getDeclaringClass()->getName() !== $class->getName()
            || str_contains((string) $method->getDocComment(), '@internal')
        ) {
            continue;
        }
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $parameters[] =
                (string) $parameter->getType()
                . ($parameter->isPassedByReference() ? ' &' : ' ')
                . ($parameter->isVariadic() ? '...' : '')
                . '$'
                . $parameter->getName()
                . (
                    $parameter->isDefaultValueAvailable()
                        ? '=' . json_encode($parameter->getDefaultValue(), JSON_THROW_ON_ERROR)
                        : ''
                );
        }
        $returnType = (string) $method->getReturnType();
        $api[$name . '::' . $method->getName() . '()'] =
            implode(' ', Reflection::getModifierNames($method->getModifiers()))
            . '('
            . implode(', ', $parameters)
            . '): '
            . ($returnType === 'self' ? $class->getName() : $returnType);
    }
}
ksort($api);
$baseline = __DIR__ . '/fixtures/php-api-0.3.json';
$encoded = json_encode($api, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
if (($argv[1] ?? '') === '--write') {
    file_put_contents($baseline, $encoded);
} elseif ($encoded !== file_get_contents($baseline)) {
    fwrite(STDERR, data: "PHP contract changed. Review the diff from php tests/php-contract.php --write.\n");
    exit(1);
}
