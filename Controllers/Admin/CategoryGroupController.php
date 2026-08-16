<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\CategoryGroupService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CategoryGroupController extends Controller
{
    protected $service;

    public function __construct(CategoryGroupService $service) { $this->service = $service; }

    public function index(Request $request) { return response()->json($this->service->getList($request->all())); }
    public function all() { return response()->json($this->service->all()); }
    public function show(int $id) { return response()->json($this->service->find($id)); }
    public function store(Request $request) { return response()->json($this->service->create($request->all())); }
    public function update(Request $request, int $id) { return response()->json($this->service->update($id, $request->all())); }
    public function destroy(int $id) { return response()->json($this->service->delete($id)); }
}
