<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\AnthropicAdapter;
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
    public function makeUpstreamProtocol(Channel $channel): AnthropicAdapter|GeminiAdapter|OpenAICompatibleAdapter
    {
        $code = $this->resolveUpstreamProtocolCode($channel);

        return match ($code) {
            'gemini' => new GeminiAdapter($channel),
            'anthropic' => new AnthropicAdapter($channel),
            default => new OpenAICompatibleAdapter($channel),
        };
    }
}
