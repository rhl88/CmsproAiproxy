<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\StatsService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class StatsController extends Controller
{
    protected $service;

    public function __construct(StatsService $service) { $this->service = $service; }

    public function overview(Request $request) { return response()->json($this->service->getOverview($request->all())); }
    public function byChannel(Request $request) { return response()->json($this->service->getByChannel($request->all())); }
    public function byModelType(Request $request) { return response()->json($this->service->getByModelType($request->all())); }
    public function byApiKey(Request $request) { return response()->json($this->service->getByApiKey($request->all())); }
    public function trend(Request $request) { return response()->json($this->service->getTrend($request->all())); }
    public function dashboard(Request $request) { return response()->json($this->service->getDashboard($request->all())); }
}
