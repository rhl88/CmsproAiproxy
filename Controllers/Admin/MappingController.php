<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\MappingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class MappingController extends Controller
{
    protected $service;

    public function __construct(MappingService $service) { $this->service = $service; }

    public function index(Request $request) { return response()->json($this->service->getList($request->all())); }
    public function show(int $id) { return response()->json($this->service->find($id)); }
    public function store(Request $request) { return response()->json($this->service->create($request->all())); }
    public function update(Request $request, int $id) { return response()->json($this->service->update($id, $request->all())); }
    public function destroy(int $id) { return response()->json($this->service->delete($id)); }
    public function updateStatus(Request $request, int $id) { return response()->json($this->service->updateStatus($id, $request->input('status', 0))); }
    public function usedModels(int $channelId) { return response()->json($this->service->getUsedModelsByChannel($channelId)); }

    /**
     * 探测上游模型的上下文上限
     * 接收 channel_id + actual_model，发送最小测试请求并拉取模型元数据，返回建议的 context_length / max_output_tokens
     */
    public function probe(Request $request)
    {
        $channelId = (int) $request->input('channel_id', 0);
        $actualModel = (string) $request->input('actual_model', '');
        return response()->json($this->service->probeContextLimit($channelId, $actualModel));
    }
}
