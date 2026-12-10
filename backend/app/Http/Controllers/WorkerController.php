<?php

namespace App\Http\Controllers;

use App\Services\WorkerIdentity;
use App\Services\WorkerProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class WorkerController extends Controller
{
    public function __construct(private WorkerProfiles $profiles) {}

    public function show(Request $request): JsonResponse
    {
        try {
            return $this->privateResponse($this->profiles->find($request->user()->id, private: true));
        } catch (NotFoundHttpException) {
            return $this->privateResponse((object) [
                'code' => 'worker_profile_missing',
                'message' => 'Tài khoản chưa có hồ sơ thợ.',
            ], 404);
        }
    }

    public function save(Request $request): JsonResponse
    {
        return $this->privateResponse($this->profiles->save($request->user()->id, $request->validate($this->profiles->rules())));
    }

    public function apply(Request $request): JsonResponse
    {
        return $this->privateResponse($this->profiles->apply($request->user()->id, $request->all()));
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate(['available' => 'required|boolean']);
        $id = $request->user()->id;
        $this->profiles->find($id, private: true);
        DB::table('worker_profiles')->where('user_id', $id)->update(['available' => $data['available'], 'updated_at' => now()]);

        return $this->privateResponse($this->profiles->find($id, private: true));
    }

    public function identityImage(Request $request, string $side, WorkerIdentity $identity): Response
    {
        return $identity->image($request->user(), $request->user()->id, $side);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'province_code' => ['sometimes', 'string', Rule::exists('provinces', 'code')],
            'area_id' => ['sometimes', 'integer', Rule::exists('areas', 'id')->where('active', true)],
            'category_id' => ['sometimes', 'integer', Rule::exists('categories', 'id')->where('active', true)],
            'featured' => 'sometimes|boolean',
        ]);
        $query = $this->profiles->approved()->select([
            'worker_profiles.user_id', 'worker_profiles.display_name', 'worker_profiles.is_team', 'worker_profiles.available',
        ]);
        if (isset($filters['province_code']) || isset($filters['area_id'])) {
            $query->whereExists(function ($areas) use ($filters) {
                $areas->from('worker_areas')->join('areas', 'areas.id', '=', 'worker_areas.area_id')
                    ->whereColumn('worker_areas.worker_id', 'worker_profiles.user_id')->where('areas.active', true);
                foreach (['province_code' => 'province_code', 'area_id' => 'id'] as $filter => $column) {
                    if (isset($filters[$filter])) {
                        $areas->where("areas.$column", $filters[$filter]);
                    }
                }
            });
        }
        if (isset($filters['category_id'])) {
            $query->whereExists(fn ($categories) => $categories->from('worker_categories')
                ->whereColumn('worker_categories.worker_id', 'worker_profiles.user_id')
                ->where('worker_categories.category_id', $filters['category_id']));
        }

        $featured = (bool) ($filters['featured'] ?? false);
        $query->orderByDesc('worker_profiles.available');
        if ($featured) {
            $ratings = DB::table('reviews')->select('worker_id')->selectRaw('AVG(rating) AS average_rating, COUNT(*) AS review_count')
                ->groupBy('worker_id');
            $query->leftJoinSub($ratings, 'ratings', 'ratings.worker_id', '=', 'worker_profiles.user_id')
                ->addSelect('ratings.average_rating', 'ratings.review_count')
                ->orderByDesc('ratings.average_rating')->orderByDesc('ratings.review_count');
        }
        $workers = $query->orderBy('worker_profiles.user_id')->paginate($featured ? 10 : 20);
        $ids = $workers->getCollection()->pluck('user_id');
        $areas = DB::table('worker_areas')->join('areas', 'areas.id', '=', 'worker_areas.area_id')
            ->whereIn('worker_areas.worker_id', $ids)->where('areas.active', true)
            ->select('worker_areas.worker_id', 'areas.name')->orderBy('areas.name')->get()->groupBy('worker_id');
        $categories = DB::table('worker_categories')->join('categories', 'categories.id', '=', 'worker_categories.category_id')
            ->whereIn('worker_categories.worker_id', $ids)->where('categories.active', true)
            ->select('worker_categories.worker_id', 'categories.name')->orderBy('categories.name')->get()->groupBy('worker_id');

        return response()->json($workers->through(fn ($worker) => [
            'user_id' => $worker->user_id,
            'display_name' => $worker->display_name,
            'is_team' => (bool) $worker->is_team,
            'available' => (bool) $worker->available,
            ...($featured ? [
                'average_rating' => $worker->average_rating === null ? null : round((float) $worker->average_rating, 2),
                'review_count' => (int) $worker->review_count,
            ] : []),
            'areas' => $areas->get($worker->user_id, collect())->pluck('name'),
            'categories' => $categories->get($worker->user_id, collect())->pluck('name'),
        ]));
    }

    public function publicProfile(int $worker): JsonResponse
    {
        $profile = $this->profiles->find($worker);
        $summary = DB::table('reviews')->where('worker_id', $worker)->selectRaw('COUNT(*) AS count, AVG(rating) AS average')->first();
        $profile->review_count = (int) $summary->count;
        $profile->average_rating = $summary->average === null ? null : round((float) $summary->average, 2);
        $profile->completed_count = DB::table('service_requests')->where('worker_id', $worker)
            ->where('status', 'completed')->whereNull('deleted_at')->count();
        $profile->phone = '***';
        $profile->address = '***';

        return response()->json($profile);
    }

    public function reviews(int $worker): JsonResponse
    {
        $this->profiles->find($worker);

        return response()->json(DB::table('reviews')->where('worker_id', $worker)
            ->select(['id', 'rating', 'comment', 'created_at'])->orderByDesc('id')->paginate(20));
    }

    private function privateResponse(object $profile, int $status = 200): JsonResponse
    {
        return response()->json($profile, $status)->header('Cache-Control', 'private, no-store');
    }
}
