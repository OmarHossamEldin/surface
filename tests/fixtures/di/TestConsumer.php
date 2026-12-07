<?php

declare(strict_types=1);

final class TestConsumer
{
    public function __construct(
        public TestService $service,
        public int $count = 2,
    ) {}
}
