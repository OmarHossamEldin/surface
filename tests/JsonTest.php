<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Surface\Json;
use Surface\Signal;

final class JsonTest extends TestCase
{
    public function testJsonTypesArePreserved(): void
    {
        $value = Json::decode('{"number":42,"values":[true,null,"text"]}');
        self::assertSame(['number' => 42, 'values' => [true, null, 'text']], $value);
        self::assertInstanceOf(stdClass::class, Json::decode('{"number":42}', associative: false));
        self::assertSame(1.5, Json::decode('1.5'));
    }

    public function testNonJsonObjectsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Json::value(['value' => new DateTimeImmutable()]);
    }

    public function testSignalsCanHoldTypedObjects(): void
    {
        $value = new DateTimeImmutable();
        $signal = new Signal($value, key: false);
        self::assertSame($value, $signal->get());
        $next = $value->modify('+1 day');
        $signal->set($next);
        self::assertSame($next, $signal->get());
    }
}
