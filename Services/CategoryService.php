<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Http\Responses\ApiResponse;

class CategoryService
{
    public function getList(array $params): array
    {
        $query = Category::query()->with('categoryGroup');

        if (isset($params['model_type']) && $params['model_type'] !== '') {
            $query->where('model_type', $params['model_type']);
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        if (isset($params['category_group_id']) && $params['category_group_id'] !== '') {
            $query->where('category_group_id', $params['category_group_id']);
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('sort')->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    public function getAll(): array
    {
        $items = Category::with('categoryGroup')->where('status', 1)->orderBy('sort')->get();
        return ApiResponse::success($items->map(fn ($item) => $this->formatItem($item))->toArray());
    }

    public function find(int $id): array
    {
        $item = Category::with('categoryGroup')->find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    public function create(array $data): array
    {
        if (Category::where('alias', $data['alias'])->exists()) {
            return ApiResponse::error(50001, '分类别名已存在');
        }

        if (!empty($data['model_type']) && !Category::isValidModelType($data['model_type'])) {
            return ApiResponse::error(50003, '无效的模型类型，可选值为：' . implode('/', Category::MODEL_TYPES));
        }

        $item = Category::create($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = Category::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类不存在');
        }

        if (isset($data['alias']) && $data['alias'] !== $item->alias) {
            if (Category::where('alias', $data['alias'])->exists()) {
                return ApiResponse::error(50001, '分类别名已存在');
            }
        }

        if (isset($data['model_type']) && !Category::isValidModelType($data['model_type'])) {
            return ApiResponse::error(50003, '无效的模型类型，可选值为：' . implode('/', Category::MODEL_TYPES));
        }

        $item->update($data);
        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = Category::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类不存在');
        }

        $item->mappings()->delete();
        $item->delete();
        return ApiResponse::success();
    }

    public function updateStatus(int $id, int $status): array
    {
        $item = Category::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '分类不存在');
        }

        $item->update(['status' => $status]);
        return ApiResponse::success();
    }

    protected function formatItem(Category $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'alias' => $item->alias,
            'model_type' => $item->model_type,
            'category_group_id' => $item->category_group_id,
            'category_group_name' => $item->categoryGroup ? $item->categoryGroup->name : '',
            'description' => $item->description,
            'sort' => $item->sort,
            'status' => $item->status,
            'mappings_count' => $item->mappings()->count(),
            'create_time' => $item->create_time,
            'update_time' => $item->update_time,
        ];
    }
}
