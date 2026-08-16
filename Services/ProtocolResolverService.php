<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\AnthropicAdapter;
use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Adapters\GeminiAdapter;
use App\Apps\CmsproAiproxy\Adapters\OpenAICompatibleAdapter;
use App\Apps\CmsproAiproxy\Models\Channel;

class ProtocolResolverService
{
    /**
     * 解析渠道的上游协议标识
     */
    public function resolveUpstreamProtocolCode(Channel $channel): string
    {
        // Cline 供应商最优先：本质为 OpenAI 兼容协议，但必须走 ClineAdapter
        // 附加产品标识头，显式 upstream_protocol 也不覆盖该分发
        if ((string) $channel->provider === 'cline') {
            return 'cline';
        }

        $code = (string) ($channel->upstream_protocol ?? '');

        if ($code !== '') {
            return $code;
        }

        return match ((string) $channel->provider) {
            'gemini' => 'gemini',
            'anthropic' => 'anthropic',
            default => 'openai_compatible',
        };
    }

    /**
     * 根据渠道创建上游协议实例
     */
    public function makeUpstreamProtocol(Channel $channel): AnthropicAdapter|ClineAdapter|GeminiAdapter|OpenAICompatibleAdapter
    {
        $code = $this->resolveUpstreamProtocolCode($channel);

        return match ($code) {
            'gemini' => new GeminiAdapter($channel),
            'anthropic' => new AnthropicAdapter($channel),
            'cline' => new ClineAdapter($channel),
            default => new OpenAICompatibleAdapter($channel),
        };
    }
}
