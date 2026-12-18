<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RequestAccess;
use App\Services\RequestEvents;
use App\Services\RequestExpiry;
use App\Services\RequestPhotoStorage;
use App\Services\RequestWorkflow;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class RequestController extends Controller
{
    public function __construct(
        private RequestAccess $access,
        private RequestEvents $events,
        private RequestWorkflow $workflow,
        private RequestPhotoStorage $photos,
        private RequestExpiry $expiry,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => 'sometimes|in:customer,worker,worker_completed,available,latest',
            'matching' => 'sometimes|boolean',
            'page' => 'sometimes|integer|min:1',
            'status' => 'sometimes|string|max:32',
            'kind' => 'sometimes|in:repair,installation,renovation',
            'area_id' => 'sometimes|integer|min:1',
            'category_id' => 'sometimes|integer|min:1',
        ]);
        if (($data['scope'] ?? null) === 'latest') {
            return $this->latest($request->user(), $request->boolean('matching'),
                isset($data['page']) ? (int) $data['page'] : null, $data['kind'] ?? null);
        }
        $scope = $data['scope'] ?? $request->user()->active_role ?? 'customer';
        $query = $this->access->visibleJobs($request->user(), $scope)
            ->select(['id', 'title', 'category_id', 'area_id', 'kind', 'status', 'moderation_status', 'preferred_from', 'preferred_to', 'updated_at']);
        foreach (['status', 'kind', 'area_id', 'category_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }

        $maskTitle = in_array($scope, ['available', 'worker_completed'], true);
        if ($maskTitle) {
            $query->addSelect(['address', 'contact_phone']);
        }
        if ($scope === 'available') {
            $query->addSelect([
                'area' => DB::table('areas')->select('name')->whereColumn('id', 'service_requests.area_id'),
                'category' => DB::table('categories')->select('name')->whereColumn('id', 'service_requests.category_id'),
            ]);
        }
        if ($scope === 'worker_completed') {
            $query->addSelect(['completed_at' => DB::table('request_events')
                ->select('created_at')->whereColumn('request_id', 'service_requests.id')
                ->where('type', 'complete')->orderByDesc('id')->limit(1)])
                ->orderByDesc('completed_at');
        }

        return response()->json($query->addSelect('created_at')->orderByDesc('id')->paginate(20)
            ->through(function (object $job) use ($maskTitle) {
                if ($maskTitle) {
                    $job->title = $this->maskText($job->title, $job);
                    unset($job->address, $job->contact_phone);
                }
                $job->expires_at = $this->expiry->deadline($job);

                return $job;
            }));
    }

    private function latest(User $actor, bool $matching, ?int $page, ?string $kind): JsonResponse
    {
        $jobs = $this->access->openListings()
            ->when($matching, fn (Builder $query) => $query->whereIn('service_requests.id',
                $this->access->visibleJobs($actor, 'available')->select('id')))
            ->when($kind, fn (Builder $query) => $query->where('service_requests.kind', $kind))
            ->orderByDesc('service_requests.created_at')->orderByDesc('service_requests.id')
            ->select(['service_requests.id', 'service_requests.title', 'service_requests.created_at',
                'service_requests.address', 'service_requests.contact_phone', 'areas.name as area', 'categories.name as category']);
        $preview = fn (object $job) => [
            'id' => $job->id, 'title' => $this->maskText($job->title, $job), 'created_at' => $job->created_at,
            'area' => $job->area, 'category' => $job->category,
        ];

        return response()->json($page === null
            ? ['data' => $jobs->limit(10)->get()->map($preview)]
            : $jobs->paginate(15, page: $page)->through($preview));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->jobData($request);
        $category = isset($data['category_id']) ? DB::table('categories')->where('active', true)->find($data['category_id']) : null;
        abort_if(isset($data['category_id']) && ! $category, 422, 'Hạng mục chưa mở.');
        abort_if(! $category && empty($data['photos']), 422, 'Cần một ảnh để hỗ trợ phân loại.');
        abort_if($category?->kind === 'renovation' && empty($data['photos']), 422, 'Cần ảnh hiện trạng để đăng việc cải tạo.');
        $actor = $request->user();
        $phone = $data['contact_phone'] ?? $actor->phone;
        if (! filled($phone)) {
            throw ValidationException::withMessages(['contact_phone' => 'Cần nhập số điện thoại liên hệ.']);
        }
        $data['contact_phone'] = $phone;
        $paths = [];
        try {
            $job = DB::transaction(function () use ($actor, $data, $category, &$paths) {
                $id = DB::table('service_requests')->insertGetId($this->jobFields($data) + [
                    'customer_id' => $actor->id,
                    'category_id' => $category?->id,
                    'kind' => $category?->kind,
                    'status' => RequestWorkflow::initialStatus($category?->kind),
                    'moderation_status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->savePhotos($id, $data['photos'] ?? [], $paths);
                $job = $this->access->job($id);
                $this->events->record($job, $actor, 'created');

                return $job;
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }

        return response()->json($this->jobPayload($actor, $job), 201);
    }

    public function update(Request $request, int $job): JsonResponse
    {
        $data = $this->jobData($request, updating: true);
        $actor = $request->user();
        $paths = [];
        try {
            $updated = DB::transaction(function () use ($actor, $job, $data, &$paths) {
                $entry = $this->access->job($job, lock: true);
                abort_unless($entry->customer_id === $actor->id, 403);
                abort_unless(in_array($entry->status, ['awaiting_classification', 'awaiting_offer', 'awaiting_survey'], true), 409);
                $proposalExists = DB::table('proposals')->where(['request_id' => $job, 'round' => $entry->round])->exists();
                abort_if($proposalExists, 409, 'Yêu cầu đã có đề nghị.');
                $count = DB::table('request_photos')->where('request_id', $job)->count();
                abort_if($count + count($data['photos'] ?? []) > 8, 422, 'Mỗi yêu cầu chứa tối đa 8 ảnh.');
                $values = $this->jobFields($data);
                if (array_key_exists('contact_phone', $values) && ! filled($values['contact_phone'])) {
                    throw ValidationException::withMessages(['contact_phone' => 'Cần nhập số điện thoại liên hệ.']);
                }
                if ($values === [] && empty($data['photos'])) {
                    return $entry;
                }
                $from = array_key_exists('preferred_from', $values) ? $values['preferred_from'] : $entry->preferred_from;
                $to = array_key_exists('preferred_to', $values) ? $values['preferred_to'] : $entry->preferred_to;
                abort_if($to !== null && ($from === null || Carbon::parse($to)->lte(Carbon::parse($from))), 422, 'Khung giờ mong muốn không hợp lệ.');
                $this->savePhotos($job, $data['photos'] ?? [], $paths);
                DB::table('service_requests')->where('id', $job)->update($values + [
                    'moderation_status' => 'pending', 'updated_at' => now(),
                ]);
                $this->events->record($entry, $actor, 'updated');

                return $this->access->job($job);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }

        return response()->json($this->jobPayload($actor, $updated));
    }

    public function show(Request $request, int $job): JsonResponse
    {
        if ($request->query('view') === 'listing') {
            return $this->listing($request->user(), $job);
        }

        $entry = $this->viewable($request, $job);

        return response()->json($this->jobPayload($request->user(), $entry));
    }

    private function listing(User $actor, int $id): JsonResponse
    {
        $entry = $this->access->job($id);
        if (! $this->access->canView($actor, $entry)) {
            $preview = $this->access->openListings()->where('service_requests.id', $id)
                ->first(['service_requests.id', 'service_requests.title', 'service_requests.created_at',
                    'service_requests.status', 'service_requests.kind', 'service_requests.preferred_from',
                    'service_requests.preferred_to', 'service_requests.desired_start',
                    'areas.name as area', 'categories.name as category']);
            abort_unless($preview, 404, 'Tin này hiện không còn trong danh sách tìm thợ.');
            $preview->title = $this->maskText($preview->title, $entry);
            $preview->address = '***';
            $preview->contact_phone = '***';
            $preview->expires_at = $this->expiry->deadline($entry);

            return response()->json($preview)->header('Cache-Control', 'private, no-store');
        }

        $detail = Arr::only($this->jobPayload($actor, $entry), [
            'id', 'title', 'created_at', 'status', 'kind', 'moderation_status', 'description',
            'preferred_from', 'preferred_to', 'desired_start', 'square_meters', 'budget', 'photos', 'address', 'contact_phone',
            'expires_at', 'round',
        ]);
        $detail['area'] = DB::table('areas')->where('id', $entry->area_id)->value('name');
        $detail['category'] = $entry->category_id ? DB::table('categories')->where('id', $entry->category_id)->value('name') : null;
        $detail['is_owner'] = $actor->id === $entry->customer_id;
        if ($detail['is_owner']) {
            $detail['address'] = '***';
            $detail['contact_phone'] = '***';
        }
        $detail['can_propose'] = $actor->active_role === 'worker'
            && $this->access->canApply($actor, $entry);
        $detail['own_proposal'] = $detail['is_owner'] ? null : DB::table('proposals')
            ->where(['request_id' => $id, 'round' => $entry->round, 'worker_id' => $actor->id,
                'kind' => $entry->kind === 'renovation' ? 'survey' : 'repair'])
            ->first(['id', 'status', 'scheduled_at', 'estimated_price', 'survey_fee', 'note']);
        $detail['appointment'] = $entry->active_appointment_id ? DB::table('appointments')
            ->where(['id' => $entry->active_appointment_id, 'request_id' => $id])
            ->when(! $detail['is_owner'], fn ($query) => $query->where('worker_id', $actor->id))
            ->first(['id', 'kind', 'status', 'scheduled_at', 'customer_confirmed_at', 'worker_confirmed_at']) : null;

        return response()->json($detail)->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $request, int $job, int $photo): StreamedResponse|JsonResponse
    {
        $this->viewable($request, $job, includeDeleted: $request->routeIs('admin.requests.photo') && $request->user()->is_admin);
        $entry = DB::table('request_photos')->where(['id' => $photo, 'request_id' => $job])->first();
        $disk = Storage::disk('local');
        abort_unless($entry && $disk->exists($entry->path), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        if ($request->query('format') === 'inline') {
            $bytes = $disk->get($entry->path);
            abort_unless(is_string($bytes) && $bytes !== '', 404);

            return response()->json(['mime' => $entry->mime_type, 'content' => base64_encode($bytes)], headers: $headers);
        }

        return $disk->response($entry->path, headers: $headers + ['Content-Type' => $entry->mime_type]);
    }

    public function removePhoto(Request $request, int $job, int $photo): JsonResponse
    {
        DB::transaction(function () use ($request, $job, $photo) {
            $entry = $this->access->job($job, lock: true);
            abort_unless($entry->customer_id === $request->user()->id, 403);
            abort_unless(in_array($entry->status, ['awaiting_classification', 'awaiting_offer', 'awaiting_survey'], true), 409);
            abort_if(DB::table('proposals')->where(['request_id' => $job, 'round' => $entry->round])->exists(), 409);
            $query = DB::table('request_photos')->where('request_id', $job);
            $target = (clone $query)->where('id', $photo)->first();
            abort_unless($target, 404);
            abort_if(($entry->kind === null || $entry->kind === 'renovation') && $query->count() <= 1, 422, 'Cần giữ ít nhất một ảnh.');
            $query->where('id', $photo)->delete();
            DB::table('service_requests')->where('id', $job)->update(['moderation_status' => 'pending', 'updated_at' => now()]);
            DB::afterCommit(fn () => Storage::disk('local')->delete($target->path));
            $this->events->record($entry, $request->user(), 'photo_removed', details: ['photo_id' => $photo]);
        }, attempts: 3);

        return response()->json(status: 204);
    }

    public function proposals(Request $request, int $job): JsonResponse
    {
        $entry = $this->viewable($request, $job);
        $query = DB::table('proposals')->where('proposals.request_id', $job)
            ->leftJoin('worker_profiles', 'worker_profiles.user_id', '=', 'proposals.worker_id')
            ->select('proposals.*', 'worker_profiles.display_name as worker_name');
        if (! $this->access->ownerOrAdmin($request->user(), $entry)) {
            $query->where('proposals.worker_id', $request->user()->id);
        }

        return response()->json($query->orderByDesc('proposals.id')->paginate(20)->through(function ($proposal) {
            $proposal->items = $proposal->items === null ? null : json_decode($proposal->items, true, flags: JSON_THROW_ON_ERROR);

            return $proposal;
        }));
    }

    public function propose(Request $request, int $job): JsonResponse
    {
        $data = $request->validate([
            'kind' => 'required|in:repair,survey,quote',
            'scheduled_at' => 'exclude_if:kind,quote|required|date|after:now',
            'estimated_price' => [
                'exclude_if:kind,quote', 'nullable', 'integer', 'min:0', 'max:1000000000000',
                Rule::requiredIf(fn () => $request->input('kind') === 'repair' && ! $request->filled('survey_fee')),
            ],
            'survey_fee' => 'exclude_if:kind,quote|nullable|integer|min:0|max:1000000000000',
            'items' => 'exclude_unless:kind,quote|required|list|min:1|max:100',
            'items.*' => 'required|array:type,description,amount',
            'items.*.type' => 'required|in:labor,material',
            'items.*.description' => 'required|string|max:300',
            'items.*.amount' => 'required|integer|min:0|max:1000000000000',
            'duration_days' => 'exclude_unless:kind,quote|required|integer|min:1|max:3650',
            'warranty' => 'exclude_unless:kind,quote|nullable|string|max:500',
            'note' => 'nullable|string|max:3000',
        ]);

        return response()->json($this->workflow->propose($request->user(), $job, $data));
    }

    public function select(Request $request, int $job, int $proposal): JsonResponse
    {
        $actor = $request->user();

        return response()->json($this->jobPayload($actor, $this->workflow->select($actor, $job, $proposal)));
    }

    public function appointments(Request $request, int $job): JsonResponse
    {
        $entry = $this->viewable($request, $job);
        $query = DB::table('appointments')->where('request_id', $job);
        if (! $this->access->ownerOrAdmin($request->user(), $entry)) {
            $query->where('worker_id', $request->user()->id);
        }

        return response()->json($query->orderByDesc('id')->paginate(20));
    }

    public function confirm(Request $request, int $job, int $appointment): JsonResponse
    {
        return response()->json($this->workflow->confirm($request->user(), $job, $appointment));
    }

    public function completeSurvey(Request $request, int $job, int $appointment): JsonResponse
    {
        return response()->json($this->workflow->completeSurvey($request->user(), $job, $appointment));
    }

    public function start(Request $request, int $job): JsonResponse
    {
        return $this->advance($request, $job, 'start');
    }

    public function finish(Request $request, int $job): JsonResponse
    {
        return $this->advance($request, $job, 'finish');
    }

    public function complete(Request $request, int $job): JsonResponse
    {
        return $this->advance($request, $job, 'complete');
    }

    public function cancel(Request $request, int $job): JsonResponse
    {
        $reason = $request->validate(['reason' => 'required|string|max:2000'])['reason'];
        $actor = $request->user();

        return response()->json($this->jobPayload($actor, $this->workflow->cancel($actor, $job, $reason)));
    }

    public function reopen(Request $request, int $job): JsonResponse
    {
        $actor = $request->user();

        return response()->json($this->jobPayload($actor, $this->workflow->reopen($actor, $job)));
    }

    public function history(Request $request, int $job): JsonResponse
    {
        abort_unless($this->access->ownerOrAdmin($request->user(), $this->access->job($job)), 403);

        return response()->json(DB::table('request_events')->where('request_id', $job)->orderByDesc('id')->paginate(30)
            ->through(function ($event) {
                $event->details = $event->details === null ? null : json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);

                return $event;
            }));
    }

    private function advance(Request $request, int $job, string $action): JsonResponse
    {
        $actor = $request->user();

        return response()->json($this->jobPayload($actor, $this->workflow->advance($actor, $job, $action)));
    }

    private function viewable(Request $request, int $id, bool $includeDeleted = false): object
    {
        $job = $this->access->job($id, includeDeleted: $includeDeleted);
        abort_unless($this->access->canView($request->user(), $job), 403);

        return $job;
    }

    private function jobPayload(User $user, object $job): array
    {
        $data = (array) $job;
        if (! $this->access->canSeeAddress($user, $job)) {
            $data['address'] = '***';
            $data['contact_phone'] = '***';
            $data['title'] = $this->maskText($job->title, $job);
            $data['description'] = $this->maskText($job->description, $job);
        }
        $data['expires_at'] = $this->expiry->deadline($job);
        unset($data['deleted_at']);
        if (! $this->access->ownerOrAdmin($user, $job)) {
            if ($job->worker_id !== $user->id) {
                unset($data['selected_proposal_id'], $data['worker_id'], $data['active_appointment_id'], $data['coordinator_id']);
            }
        }
        $data['photos'] = DB::table('request_photos')->where('request_id', $job->id)->orderBy('id')->pluck('id')
            ->map(fn (int $id) => ['id' => $id, 'url' => route('requests.photo', ['job' => $job->id, 'photo' => $id], absolute: false)]);

        return $data;
    }

    private function maskText(string $text, object $job): string
    {
        return str_ireplace(array_filter([$job->address, $job->contact_phone]), '***', $text);
    }

    private function jobData(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes|required' : 'required';

        return $request->validate([
            'title' => $required.'|string|max:150',
            'description' => $required.'|string|max:6000',
            'address' => $required.'|string|max:500',
            'contact_phone' => 'sometimes|nullable|string|max:30',
            'area_id' => $updating ? 'prohibited' : ['required', 'integer', Rule::exists('areas', 'id')->where('active', true)],
            'category_id' => $updating ? 'prohibited' : ['nullable', 'integer', Rule::exists('categories', 'id')->where('active', true)],
            'preferred_from' => $updating ? 'nullable|date|after:now' : 'nullable|required_with:preferred_to|date|after:now',
            'preferred_to' => $updating ? 'nullable|date|after:now' : 'nullable|required_with:preferred_from|date|after:preferred_from',
            'square_meters' => 'nullable|numeric|decimal:0,2|min:0.01|max:999999.99',
            'budget' => 'nullable|integer|min:0|max:1000000000000',
            'desired_start' => 'nullable|date_format:Y-m-d|after_or_equal:today',
            'photos' => 'sometimes|array|list|max:8',
            'photos.*' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
    }

    private function jobFields(array $data): array
    {
        unset($data['photos'], $data['category_id']);
        foreach (['preferred_from', 'preferred_to'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = Carbon::parse($data[$field])->utc();
            }
        }

        return $data;
    }

    private function savePhotos(int $job, array $photos, array &$paths): void
    {
        foreach ($photos as $photo) {
            [$path, $mime] = $this->photos->store($job, $photo);
            $paths[] = $path;
            DB::table('request_photos')->insert([
                'request_id' => $job, 'path' => $path, 'mime_type' => $mime,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
