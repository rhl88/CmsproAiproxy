<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\QuotaService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class QuotaController extends Controller
{
    protected $service;

    public function __construct(QuotaService $service) { $this->service = $service; }

    public function index(Request $request) { return response()->json($this->service->getList($request->all())); }
    public function show(int $id) { return response()->json($this->service->find($id)); }
    public function keyUsage(int $id) { return response()->json($this->service->keyUsage($id)); }
    public function store(Request $request) { return response()->json($this->service->create($request->all())); }
    public function update(Request $request, int $id) { return response()->json($this->service->update($id, $request->all())); }
    public function destroy(int $id) { return response()->json($this->service->delete($id)); }
    public function batchDelete(Request $request) {
        $ids = $request->input('ids', []);
        if (empty($ids)) {
            return response()->json(['code' => 400, 'message' => '请选择要删除的记录']);
        }
        return response()->json($this->service->batchDelete($ids));
    }
}
