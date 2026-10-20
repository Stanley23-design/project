<?php

namespace App\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SelectOptions
{
    /** Callers authorize and constrain eligibility before passing a trusted label column. */
    public static function respond(Request $request, Builder $query, string $label, array $columns, ?callable $map = null): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:50', 'selected_id' => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $filters = $validator->validated();
        $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['q'] ?? null, fn ($q, $search) => $q->where($label, 'like', '%'.$search.'%'))
            ->orderBy($label)->orderBy($query->getModel()->qualifyColumn('id'));
        $limit = (int) ($filters['limit'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);
        $rows = $query->offset(($page - 1) * $limit)->limit($limit + 1)->get($columns);
        return response()->json(['results' => $rows->take($limit)->map($map ?? fn ($row) => [
            'id' => (string) $row->id, 'text' => $row->{$label},
        ])->values(), 'pagination' => ['more' => $rows->count() > $limit]]);
    }
}
