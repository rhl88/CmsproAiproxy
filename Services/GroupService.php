<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Group;
use App\Http\Responses\ApiResponse;

class GroupService
{
    public function getList(array $params): array
    {
        $query = Group::query();
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('id')->paginate($perPage);
        $items->through(fn($item) => $this->formatItem($item));
        return ApiResponse::paginate($items);
    }

    public function all(): array
    {
        $items = Group::where('status', 1)->orderBy('id')->get();
        return ApiResponse::success($items->map(fn($item) => $this->formatItem($item))->toArray());
    }

    public function find(int $id): array
    {
        $item = Group::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分组不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    public function create(array $data): array
    {
        $item = Group::create($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = Group::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分组不存在');
        }
        if ($item->name === 'default' && isset($data['name']) && $data['name'] !== 'default') {
            return ApiResponse::error(50001, '默认分组不可重命名');
        }
        $item->update($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = Group::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分组不存在');
        }
        if ($item->name === 'default') {
            return ApiResponse::error(50001, '默认分组不可删除');
        }
        $item->delete();
        return ApiResponse::success();
    }

    protected function formatItem(Group $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'description' => $item->description,
            'quota_multiplier' => $item->quota_multiplier,
            'status' => $item->status,
            'create_time' => $item->create_time,
            'update_time' => $item->update_time,
        ];
    }
}
