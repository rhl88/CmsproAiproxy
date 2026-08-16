<?php

namespace App\Apps\CmsproAiproxy\Contracts;

interface TransportInterface
{
    public function request(string $method, string $url, array $options = []): array;

    public function stream(string $method, string $url, array $options = []): iterable;
}
