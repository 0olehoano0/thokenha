<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'province_code' => ['sometimes', 'string', Rule::exists('provinces', 'code')],
            'unit_type' => 'sometimes|in:ward,commune',
        ]);
        $areas = DB::table('areas')->where('active', true)->orderBy('name')->orderBy('id');
        if (isset($filters['province_code'])) {
            $areas->where('province_code', $filters['province_code'])->whereNotNull('ward_code');
        }
        if (isset($filters['unit_type'])) {
            $areas->where('unit_type', $filters['unit_type']);
        }

        return response()->json([
            'categories' => DB::table('categories')->where('active', true)->orderBy('name')->get(),
            'provinces' => DB::table('provinces')->orderBy('name')->get(),
            'areas' => $areas->get(),
        ]);
    }

    public function all(string $collection): JsonResponse
    {
        return response()->json(DB::table($this->table($collection))->orderBy('name')->paginate(50));
    }

    public function store(Request $request, string $collection): JsonResponse
    {
        $table = $this->table($collection);
        $data = $request->validate($this->rules($table) + [
            'kind' => $table === 'categories' ? 'required|in:repair,installation,renovation' : 'prohibited',
        ]);
        $id = DB::table($table)->insertGetId($data);

        return response()->json(DB::table($table)->find($id), 201);
    }

    public function update(Request $request, string $collection, int $entry): JsonResponse
    {
        $table = $this->table($collection);
        abort_unless(DB::table($table)->where('id', $entry)->exists(), 404);
        $data = $request->validate($this->rules($table, $entry));
        if ($data !== []) {
            DB::table($table)->where('id', $entry)->update($data);
        }

        return response()->json(DB::table($table)->find($entry));
    }

    private function table(string $collection): string
    {
        abort_unless(in_array($collection, ['areas', 'categories'], true), 404);

        return $collection;
    }

    private function rules(string $table, ?int $entry = null): array
    {
        $required = $entry ? 'sometimes|required' : 'required';
        $unique = Rule::unique($table, 'slug');

        return [
            'name' => $required.'|string|max:120',
            'slug' => [$required, 'string', 'max:120', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $entry ? $unique->ignore($entry) : $unique],
            'active' => 'sometimes|boolean',
        ];
    }
}
