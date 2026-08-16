<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;

class ModelDiscoveryService
{
    protected ProtocolResolverService $resolver;

    public function __construct()
    {
        $this->resolver = new ProtocolResolverService();
    }

    /**
     * 从上游渠道拉取并标准化模型列表
     */
    public function discover(Channel $channel): array
    {
        $protocol = $this->resolver->makeUpstreamProtocol($channel);

        $raw = $protocol->discoverModels();

        return $this->normalizeModels($raw);
    }

    /**
     * 标准化模型结构为统一格式
     */
    public function normalizeModels(array $raw): array
    {
        $models = [];

        foreach ($raw as $item) {
            $name = $item['name'] ?? $item['id'] ?? '';
            if ($name === '') {
                continue;
            }

            $models[] = [
                'name' => $name,
                'type' => $item['type'] ?? '',
                'description' => $item['description'] ?? '',
            ];
        }

        return $models;
    }

    /**
     * 根据模型名规则建议映射分类
     */
    public function suggestMappings(array $discovered, array $categories): array
    {
        $suggestions = [];

        $keywordMap = [];
        foreach ($categories as $cat) {
            $alias = $cat['alias'] ?? '';
            $name = $cat['name'] ?? '';
            if ($alias !== '') {
                $keywordMap[$alias] = $cat['id'] ?? 0;
            }
        }

        foreach ($discovered as $model) {
            $modelName = $model['name'] ?? '';
            $suggestedCatId = 0;

            // 精确同名优先
            if (isset($keywordMap[$modelName])) {
                $suggestedCatId = $keywordMap[$modelName];
            }

            $suggestions[] = [
                'model_name' => $modelName,
                'model_type' => $model['type'] ?? '',
                'suggested_category_id' => $suggestedCatId,
            ];
        }

        return $suggestions;
    }
}