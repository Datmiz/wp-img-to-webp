<?php

namespace WebPOptimizer\Converter\Drivers;

interface ImageDriverInterface {

    public function isAvailable(): bool;

    public function name(): string;

    public function convert(string $src, string $dst, int $quality, array $options): array;
}
