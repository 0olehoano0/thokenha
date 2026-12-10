<?php

namespace App\Http\Controllers;

use App\Services\RequestAccess;
use App\Services\RequestEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequestInteractionController extends Controller
{
    public function __construct(private RequestAccess $access, private RequestEvents $events) {}

    public function threads(Request $request, int $job): JsonResponse
    {
        $entry = $this->access->job($job);
        abort_unless($this->access->ownerOrAdmin($request->user(), $entry), 403);

        return response()->json(DB::table('worker_profiles')
            ->whereIn('user_id', DB::table('proposals')->where('request_id', $job)->select('worker_id'))
            ->select(['user_id as worker_id', 'display_name'])->orderBy('worker_id')->paginate(30));
    }

    public function messages(Request $request, int $job, int $worker): JsonResponse
    {
        $this->thread($request, $this->access->job($job), $worker);

        return response()->json(DB::table('messages')->where(['request_id' => $job, 'worker_id' => $worker])
            ->orderByDesc('id')->cursorPaginate(30));
    }

    public function sendMessage(Request $request, int $job, int $worker): JsonResponse
    {
        $body = $request->validate(['body' => 'required|string|max:4000'])['body'];
        $user = $request->user();

        $message = DB::transaction(function () use ($request, $job, $worker, $body, $user) {
            $entry = $this->access->job($job, lock: true);
            $this->thread($request, $entry, $worker, currentRound: true);
            abort_if(in_array($entry->status, ['completed', 'cancelled'], true), 409, 'Cuộc trao đổi đã đóng.');
            $id = DB::table('messages')->insertGetId([
                'request_id' => $job, 'worker_id' => $worker, 'sender_id' => $user->id, 'body' => $body, 'created_at' => now(),
            ]);

            foreach ([$entry->customer_id, $worker] as $recipient) {
                if ($recipient !== $user->id) {
                    $this->events->notify($recipient, 'message_received', $job);
                }
            }

            return DB::table('messages')->find($id);
        }, attempts: 3);

        return response()->json($message, 201);
    }

    public function costs(Request $request, int $job): JsonResponse
    {
        $entry = $this->access->job($job);
        $actor = $request->user();
        abort_unless($this->access->ownerOrAdmin($actor, $entry) || $this->access->engaged($actor->id, $entry), 403);
        $query = DB::table('cost_changes')->where('request_id', $job);
        if (! $this->access->ownerOrAdmin($actor, $entry)) {
            $query->where('worker_id', $actor->id);
        }

        return response()->json($query->orderByDesc('id')->paginate(20));
    }

    public function addCost(Request $request, int $job): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|integer|min:1|max:1000000000000', 'reason' => 'required|string|max:2000']);
        $actor = $request->user();
        $change = DB::transaction(function () use ($job, $data, $actor) {
            $entry = $this->access->job($job, lock: true);
            abort_unless($entry->worker_id === $actor->id, 403);
            abort_unless(in_array($entry->status, ['booked', 'team_selected', 'in_progress'], true), 409);
            $id = DB::table('cost_changes')->insertGetId($data + [
                'request_id' => $job, 'worker_id' => $actor->id, 'round' => $entry->round,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->events->record($entry, $actor, 'cost_change_proposed', details: ['cost_change_id' => $id]);
            $this->events->notify($entry->customer_id, 'cost_change_proposed', $job);

            return DB::table('cost_changes')->find($id);
        }, attempts: 3);

        return response()->json($change, 201);
    }

    public function decideCost(Request $request, int $job, int $change): JsonResponse
    {
        $status = $request->validate(['status' => 'required|in:approved,rejected'])['status'];
        $actor = $request->user();
        $result = DB::transaction(function () use ($actor, $job, $change, $status) {
            $entry = $this->access->job($job, lock: true);
            abort_unless($entry->customer_id === $actor->id, 403);
            $cost = DB::table('cost_changes')->where(['id' => $change, 'request_id' => $job, 'round' => $entry->round])->first();
            abort_unless($cost, 404);
            if ($cost->status === $status) {
                return $cost;
            }
            abort_unless($cost->status === 'pending' && in_array($entry->status, ['booked', 'team_selected', 'in_progress'], true), 409);
            DB::table('cost_changes')->where('id', $change)->update(['status' => $status, 'updated_at' => now()]);
            $this->events->record($entry, $actor, 'cost_change_'.$status, details: ['cost_change_id' => $change]);
            $this->events->notify($cost->worker_id, 'cost_change_'.$status, $job);

            return DB::table('cost_changes')->find($change);
        }, attempts: 3);

        return response()->json($result);
    }

    public function review(Request $request, int $job): JsonResponse
    {
        $data = $request->validate(['rating' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:2000']);
        $actor = $request->user();
        $review = DB::transaction(function () use ($actor, $job, $data) {
            $entry = $this->access->job($job, lock: true);
            abort_unless($entry->customer_id === $actor->id, 403);
            abort_unless($entry->status === 'completed' && $entry->worker_id, 409);
            DB::table('reviews')->upsert([[
                'request_id' => $job, 'worker_id' => $entry->worker_id, 'customer_id' => $actor->id,
                'rating' => $data['rating'], 'comment' => $data['comment'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]], ['request_id'], ['rating', 'comment', 'updated_at']);

            return DB::table('reviews')->where('request_id', $job)->first();
        }, attempts: 3);

        return response()->json($review);
    }

    public function tickets(Request $request, int $job): JsonResponse
    {
        $this->ticketAccess($request, $job);
        $query = DB::table('support_tickets')->where('request_id', $job);
        if (! $request->user()->is_admin) {
            $query->where('reporter_id', $request->user()->id);
        }

        return response()->json($query->orderByDesc('id')->paginate(20));
    }

    public function openTicket(Request $request, int $job): JsonResponse
    {
        $this->ticketAccess($request, $job);
        $data = $request->validate(['kind' => 'required|in:cancellation,complaint', 'description' => 'required|string|max:4000']);
        $id = DB::table('support_tickets')->insertGetId($data + [
            'request_id' => $job, 'reporter_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(DB::table('support_tickets')->find($id), 201);
    }

    public function fees(Request $request): JsonResponse
    {
        return response()->json(DB::table('connection_fees')->where('worker_id', $request->user()->id)->orderByDesc('id')->paginate(20));
    }

    public function notifications(Request $request): JsonResponse
    {
        return response()->json($request->user()->notifications()->orderByDesc('created_at')->orderByDesc('id')->paginate(30));
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return response()->json(status: 204);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $token = $request->validate([
            'token' => ['required', 'string', 'max:150', 'regex:/\A(?:ExpoPushToken|ExponentPushToken)\[[A-Za-z0-9_-]+\]\z/'],
        ])['token'];
        $actor = $request->user();
        DB::table('push_devices')->upsert([[
            'token' => $token, 'user_id' => $actor->id, 'access_token_id' => $actor->currentAccessToken()->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['token'], ['user_id', 'access_token_id', 'updated_at']);

        return response()->json(status: 204);
    }

    public function removeDevice(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => 'required|string|max:150'])['token'];
        DB::table('push_devices')->where(['token' => $token, 'user_id' => $request->user()->id])->delete();

        return response()->json(status: 204);
    }

    private function thread(Request $request, object $entry, int $worker, bool $currentRound = false): void
    {
        $actor = $request->user();
        abort_unless($actor->id === $worker || $this->access->ownerOrAdmin($actor, $entry), 403);
        abort_unless($this->access->engaged($worker, $entry, $currentRound), 404);
    }

    private function ticketAccess(Request $request, int $job): void
    {
        $entry = $this->access->job($job);
        $actor = $request->user();
        abort_unless($this->access->ownerOrAdmin($actor, $entry) || $this->access->engaged($actor->id, $entry), 403);
    }
}
