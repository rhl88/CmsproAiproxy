<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\CategoryGroup;
use App\Http\Responses\ApiResponse;

class CategoryGroupService
{
    public function getList(array $params): array
    {
        $query = CategoryGroup::query();

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('sort')->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    public function all(): array
    {
        $items = CategoryGroup::where('status', 1)->orderBy('sort')->get();
        return ApiResponse::success($items->map(fn ($item) => $this->formatItem($item))->toArray());
    }

    public function find(int $id): array
    {
        $item = CategoryGroup::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类分组不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    public function create(array $data): array
    {
        $item = CategoryGroup::create($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = CategoryGroup::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类分组不存在');
        }
        $item->update($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = CategoryGroup::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类分组不存在');
        }
        // 将该分组下的分类设为 null
        $item->categories()->update(['category_group_id' => null]);
        $item->delete();
        return ApiResponse::success();
    }

    protected function formatItem(CategoryGroup $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'description' => $item->description,
            'sort' => $item->sort,
            'status' => $item->status,
            'categories_count' => $item->categories()->count(),
            'create_time' => $item->create_time,
            'update_time' => $item->update_time,
        ];
    }
}
