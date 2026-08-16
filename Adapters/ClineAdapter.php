<?php

namespace App\Apps\CmsproAiproxy\Adapters;

/**
 * Cline 供应商适配器
 *
 * Cline API（api.cline.bot）基于 OpenAI 兼容协议，但有两点差异：
 * 1. 对话与模型列表请求必须携带产品标识头（X-CLIENT-TYPE 等），
 *    否则受限模型（如 deepseek/deepseek-v4-flash）返回 403
 *    "only available via Cline product surfaces"
 * 2. 非流式响应外层包 {"data": {...}, "success": true}，需解包；
 *    流式响应与模型列表端点 /ai/cline/recommended-models 为分组结构
 */
class ClineAdapter extends OpenAICompatibleAdapter
{
    /**
     * Cline 产品标识头（公共常量，供接口测试页等独立链路复用）
     * 模拟 Cline 客户端身份，服务端据此放行"仅限 Cline 产品表面"的模型
     * 版本号参考 CmsproClineproxy 应用已验证的取值，可通过渠道 headers_config 覆盖
     */
    public const PRODUCT_HEADERS = [
        'X-CLIENT-TYPE'      => 'cline-sdk',
        'X-CLIENT-VERSION'   => '4.1.5',
        'X-PLATFORM'         => 'vscode',
        'X-PLATFORM-VERSION' => '1.99.0',
        'X-CORE-VERSION'     => '4.1.5',
    ];

    protected function extraHeaders(): array
    {
        return self::PRODUCT_HEADERS;
    }

    /**
     * 非流式对话：复用父类请求逻辑，解包 Cline 的 data 外层
     */
    public function chatCompletions(array $params): array
    {
        $result = parent::chatCompletions($params);

        return $this->unwrapResponse($result);
    }

    /**
     * 解包 Cline 非流式响应的 {"data": {...}} 外层为标准 OpenAI 结构
     * 兼容已是标准结构的响应（无 data 外层时原样返回）
     */
    public function unwrapResponse(array $result): array
    {
        if (isset($result['data']['choices']) && is_array($result['data']['choices'])) {
            return $result['data'];
        }

        return $result;
    }

    /**
     * 测试连通性并拉取模型列表
     *
     * Cline 无标准 /models 端点（返回 404），
     * 模型列表从 /ai/cline/recommended-models 获取，响应为分组结构
     */
    public function testConnection(): array
    {
        try {
            $models = $this->fetchClineModels();

            return [
                'success' => true,
                'message' => '连接成功',
                'models_count' => count($models),
                'models' => $models,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 从上游拉取模型列表（供模型发现使用）
     */
    public function discoverModels(): array
    {
        return $this->fetchClineModels();
    }

    /**
     * 拉取 Cline 推荐模型列表并转为标准结构
     *
     * 响应分组：recommended（推荐）/ free（免费）/ clinePass（订阅）/ clineCloud（云），
     * 分组名写入 type 字段，便于前端区分免费与付费模型
     */
    protected function fetchClineModels(): array
    {
        $client = $this->createClient();
        $url = rtrim($this->channel->api_base, '/') . '/ai/cline/recommended-models';

        $response = $client->get($url, [
            'timeout' => 10,
            'connect_timeout' => 5,
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        if (!is_array($data)) {
            throw new \RuntimeException('Cline 模型列表响应解析失败');
        }

        return $this->parseModelsResponse($data);
    }

    /**
     * 解析 /ai/cline/recommended-models 分组响应为标准模型结构
     *
     * 响应分组：recommended（推荐）/ free（免费）/ clinePass（订阅）/ clineCloud（云），
     * 分组名写入 type 字段，便于前端区分免费与付费模型
     */
    public function parseModelsResponse(array $data): array
    {
        $models = [];
        foreach (['recommended', 'free', 'clinePass', 'clineCloud'] as $group) {
            foreach (($data[$group] ?? []) as $item) {
                if (!is_array($item) || ($item['id'] ?? '') === '') {
                    continue;
                }
                $models[] = [
                    'id' => $item['id'],
                    'name' => $item['id'],
                    'type' => $group,
                ];
            }
        }

        return $models;
    }
}
