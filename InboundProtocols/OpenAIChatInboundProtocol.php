<?php

namespace App\Apps\CmsproAiproxy\InboundProtocols;

use App\Apps\CmsproAiproxy\Contracts\InboundProtocolInterface;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalRequestBuilder;
use Illuminate\Http\Request;

class OpenAIChatInboundProtocol implements InboundProtocolInterface
{
    public function supports(Request $request): bool
    {
        return $request->is('api/v1/chat/completions') || $request->is('api/v1/models');
    }

    public function parse(Request $request): array
    {
        return (new CanonicalRequestBuilder())->fromOpenAI($request->all());
    }
}
