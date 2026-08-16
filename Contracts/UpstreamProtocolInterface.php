<?php

namespace App\Apps\CmsproAiproxy\Contracts;

interface UpstreamProtocolInterface
{
    /**
     * 非流式Chat补全
     */
    public function chatCompletions(array $params): array;

    /**
     * 流式Chat补全，返回Generator逐块输出
     */
    public function chatCompletionsStream(array $params): \Generator;

    /**
     * 从上游获取可用模型列表
     */
    public function discoverModels(): array;

    /**
     * 连通性测试
     */
    public function testConnection(): array;
}
