<?php

namespace App\Apps\CmsproAiproxy\Contracts;

use Illuminate\Http\Request;

interface InboundProtocolInterface
{
    /**
     * 解析客户端请求为统一标准格式
     */
    public function parse(Request $request): array;

    /**
     * 判断当前请求是否匹配该协议
     */
    public function supports(Request $request): bool;
}
