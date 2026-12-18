<?php

namespace Tests\Feature;

use App\Jobs\CheckExpoReceipt;
use App\Jobs\SendExpoPush;
use App\Models\User;
use App\Notifications\ActivateAccount;
use App\Notifications\MarketplaceUpdate;
use App\Notifications\ResetAccountPassword;
use App\Services\ExpoPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MarketplaceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_activation_and_reset_revokes_tokens(): void
    {
        Notification::fake();
        $login = ['email' => 'nhatha@example.com', 'password' => 'MatKhau123', 'device_name' => 'Android'];
        $this->api('POST', 'auth/register', [
            'name' => 'Nhà thử nghiệm', 'email' => 'NhaTha@example.com',
            'password' => $login['password'], 'password_confirmation' => $login['password'], 'is_admin' => true,
        ])->assertCreated();
        $user = User::where('email', $login['email'])->firstOrFail();
        $this->assertFalse($user->is_admin);
        $this->api('POST', 'auth/login', $login)->assertForbidden();

        $link = null;
        Notification::assertSentTo($user, ActivateAccount::class, function ($notice) use ($user, &$link) {
            $link = $notice->toMail($user)->actionUrl;

            return true;
        });
        $parts = parse_url($link);
        $url = $parts['path'].'?'.$parts['query'];
        $this->getJson($url.'0')->assertForbidden();
        $this->getJson($url)->assertOk();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());

        $token = $this->api('POST', 'auth/login', $login)->assertOk()->assertJsonMissingPath('user.password')->json('token');
        $this->api('GET', 'me', token: $token)->assertOk()->assertJsonPath('email', $login['email']);
        $this->api('POST', 'auth/password/forgot', ['email' => $login['email']])->assertOk();
        $reset = null;
        Notification::assertSentTo($user, ResetAccountPassword::class, function ($notice) use ($user, &$reset) {
            $reset = $notice->toMail($user)->introLines[1];

            return true;
        });
        $payload = ['email' => $login['email'], 'token' => $reset, 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'];
        $this->api('POST', 'auth/password/reset', $payload)->assertOk();
        $this->api('GET', 'me', token: $token)->assertUnauthorized();
        $this->api('POST', 'auth/password/reset', $payload)->assertUnprocessable();
        $newToken = $this->api('POST', 'auth/login', array_replace($login, ['password' => $payload['password']]))->assertOk()->json('token');
        $this->api('POST', 'auth/logout', token: $newToken)->assertNoContent();
        $this->api('GET', 'me', token: $newToken)->assertUnauthorized();
    }

    public function test_avatar_upload_is_optional_and_private_on_registration_and_profile_update(): void
    {
        Notification::fake();
        $fields = [
            'name' => 'Tài khoản thử ảnh',
            'email' => 'avatar@example.com',
            'password' => 'MatKhau123',
            'password_confirmation' => 'MatKhau123',
        ];
        $this->post('/api/v1/auth/register', [
            ...$fields, 'avatar' => UploadedFile::fake()->create('text.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->assertDatabaseMissing('users', ['email' => $fields['email']]);
        $this->post('/api/v1/auth/register', [
            ...$fields, 'avatar' => UploadedFile::fake()->image('avatar.jpg', 32, 32),
        ], ['Accept' => 'application/json'])->assertCreated();

        $account = User::where('email', $fields['email'])->firstOrFail();
        Notification::assertSentTo($account, ActivateAccount::class);
        $account->markEmailAsVerified();
        $login = $this->api('POST', 'auth/login', [
            'email' => $fields['email'], 'password' => $fields['password'], 'device_name' => 'Android',
        ])->assertOk();
        $token = $login->json('token');
        $avatar = $login->json('user.avatar_url');
        $this->assertStringStartsWith('/api/v1/me/avatar?v=', $avatar);
        $this->api('GET', 'me', token: $token)->assertJsonPath('avatar_url', $avatar);
        $this->api('GET', 'me/avatar')->assertUnauthorized();
        $this->api('GET', 'me/avatar?format=inline')->assertUnauthorized();
        $this->api('GET', 'me/avatar', token: $token)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        [$other] = $this->account();
        $this->api('GET', 'me', token: $other)->assertJsonPath('avatar_url', null);
        $this->api('GET', 'me/avatar', token: $other)->assertNotFound();
        $this->api('GET', 'me/avatar?format=inline', token: $other)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $newAvatar = $this->post('/api/v1/me', [
            '_method' => 'PATCH', 'name' => 'Đã đổi tên', 'phone' => '0912345678',
            'avatar' => UploadedFile::fake()->image('avatar.png', 32, 32),
        ], ['Accept' => 'application/json', 'Authorization' => "Bearer $other"])
            ->assertOk()->assertJsonPath('name', 'Đã đổi tên')->assertJsonPath('phone', '0912345678')->json('avatar_url');
        $this->assertStringStartsWith('/api/v1/me/avatar?v=', $newAvatar);
        $this->assertNotSame($avatar, $newAvatar);
        $this->api('GET', 'me/avatar', token: $other)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->api('GET', 'me/avatar', token: $token)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_mobile_avatar_can_be_saved_as_json_and_invalid_data_does_not_replace_it(): void
    {
        Notification::fake();
        $photo = UploadedFile::fake()->image('mobile-avatar.jpg', 1000, 800);
        $encoded = base64_encode(file_get_contents($photo->getRealPath()));
        $registration = [
            'name' => 'Khách thử ảnh', 'email' => 'mobile-avatar@example.test',
            'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123', 'avatar_base64' => $encoded,
        ];
        $this->api('POST', 'auth/register', $registration)->assertCreated();
        $customer = User::where('email', $registration['email'])->firstOrFail();
        $customer->markEmailAsVerified();
        $token = $customer->createToken('Android')->plainTextToken;
        $first = $this->api('GET', 'me', token: $token)->assertOk()->json('avatar_url');
        $replacement = $this->api('PATCH', 'me', ['name' => 'Tên mới', 'avatar_base64' => $encoded], $token)
            ->assertOk()->assertJsonPath('name', 'Tên mới')->json('avatar_url');
        $this->assertNotSame($first, $replacement);
        $response = $this->api('GET', 'me/avatar', token: $token)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(768, getimagesizefromstring($response->getContent())[0]);
        $inline = $this->api('GET', 'me/avatar?format=inline', token: $token)->assertOk()
            ->assertJsonPath('mime', 'image/jpeg')->json('content');
        $this->assertSame($response->getContent(), base64_decode($inline));
        $this->api('PATCH', 'me', ['name' => 'Tên không được lưu', 'avatar_base64' => '?'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('avatar_base64');
        $this->api('PATCH', 'me', ['avatar_base64' => base64_encode('Not an image')], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->api('GET', 'me', token: $token)->assertJsonPath('name', 'Tên mới')->assertJsonPath('avatar_url', $replacement);
    }

    public function test_worker_directory_filters_public_approved_profiles(): void
    {
        [$area, $category] = $this->catalog();
        DB::table('provinces')->insert(['code' => '38', 'name' => 'Thanh Hóa']);
        DB::table('areas')->where('id', $area)->update(['province_code' => '38']);
        $otherCategory = DB::table('categories')->insertGetId(['name' => 'Thợ lắp đặt', 'slug' => 'lap-dat-thu', 'kind' => 'installation']);
        [$admin] = $this->account(admin: true);
        [$customer] = $this->account();
        [, $approved] = $this->worker($admin, $area, $category);
        [, $other] = $this->worker($admin, $area, $otherCategory);
        [, $locked] = $this->worker($admin, $area, $category);
        $locked->forceFill(['suspended_at' => now()])->save();
        [$pendingToken] = $this->account();
        $this->api('PUT', 'me/worker-profile', [
            'display_name' => 'Chưa duyệt', 'is_team' => false,
            'area_ids' => [$area], 'category_ids' => [$category],
        ], $pendingToken)->assertOk();

        $this->api('GET', 'workers')->assertUnauthorized();
        $this->api('GET', 'workers', token: $customer)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', "workers?province_code=38&area_id=$area&category_id=$category", token: $customer)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $approved->id)
            ->assertJsonPath('data.0.areas.0', 'Khu vực thử')->assertJsonPath('data.0.categories.0', 'Dịch vụ thử')
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.phone')->assertJsonMissingPath('data.0.review_note');
        $this->api('GET', "workers/{$other->id}", token: $customer)->assertOk();
        $this->api('GET', "workers/{$locked->id}", token: $customer)->assertNotFound();
    }

    public function test_home_lists_ranked_workers_and_recent_moderated_job_previews(): void
    {
        [$area, $category] = $this->catalog();
        [$token, $customer] = $this->account();
        $workers = User::factory()->count(12)->create();
        $workers->each(fn (User $worker) => DB::table('worker_profiles')->insert([
            'user_id' => $worker->id, 'display_name' => $worker->name, 'status' => 'approved',
        ]));
        $workers[11]->forceFill(['suspended_at' => now()])->save();
        $job = [
            'customer_id' => $customer->id, 'area_id' => $area, 'category_id' => $category,
            'kind' => 'repair', 'title' => 'Tin đã duyệt', 'description' => 'Nội dung riêng',
            'contact_phone' => '0912345678', 'address' => 'Địa chỉ riêng',
            'status' => 'awaiting_offer', 'moderation_status' => 'approved',
        ];
        $first = DB::table('service_requests')->insertGetId($job + ['created_at' => now()->subDay()]);
        $latest = DB::table('service_requests')->insertGetId($job + ['created_at' => now()->subHour()]);
        $pending = DB::table('service_requests')->insertGetId(array_replace($job, ['moderation_status' => 'pending', 'created_at' => now()]));
        DB::table('service_requests')->insert($job + ['deleted_at' => now(), 'created_at' => now()]);
        DB::table('service_requests')->insert($job + ['worker_id' => $workers[0]->id, 'created_at' => now()]);
        $completed = DB::table('service_requests')->insertGetId(array_replace($job, [
            'status' => 'completed', 'worker_id' => $workers[10]->id, 'created_at' => now(),
        ]));
        DB::table('reviews')->insert([
            'request_id' => $completed, 'customer_id' => $customer->id, 'worker_id' => $workers[10]->id, 'rating' => 5,
            'comment' => 'Đến đúng hẹn.',
        ]);
        DB::table('service_requests')->insert(array_replace($job, [
            'status' => 'cancelled', 'worker_id' => $workers[10]->id, 'created_at' => now(),
        ]));

        $ranked = $this->api('GET', 'workers?featured=1', token: $token)->assertOk()
            ->assertJsonCount(10, 'data')->assertJsonPath('data.0.user_id', $workers[10]->id)
            ->assertJsonPath('data.0.average_rating', 5)->assertJsonPath('data.0.review_count', 1);
        $this->assertNotContains($workers[11]->id, array_column($ranked->json('data'), 'user_id'));
        $this->api('GET', 'requests?scope=latest')->assertUnauthorized();
        [$viewer] = $this->account();
        $this->api('GET', 'requests?scope=latest', token: $viewer)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $latest)->assertJsonPath('data.1.id', $first)
            ->assertJsonPath('data.0.area', 'Khu vực thử')->assertJsonPath('data.0.category', 'Dịch vụ thử')
            ->assertJsonMissingPath('data.0.contact_phone')->assertJsonMissingPath('data.0.address')
            ->assertJsonMissingPath('data.0.description')->assertJsonMissingPath('data.0.customer_id');
        $this->api('GET', "requests/$latest", token: $viewer)->assertForbidden();
        $this->api('GET', "requests/$latest?view=listing", token: $viewer)->assertOk()
            ->assertJsonPath('title', 'Tin đã duyệt')->assertJsonPath('area', 'Khu vực thử')
            ->assertJsonMissingPath('description')->assertJsonMissingPath('photos')->assertJsonPath('address', '***')
            ->assertJsonPath('contact_phone', '***');
        $this->api('GET', "requests/$pending?view=listing", token: $viewer)->assertNotFound();
        $this->api('GET', "requests/$latest?view=listing", token: $token)->assertOk()
            ->assertJsonPath('description', 'Nội dung riêng')->assertJsonPath('address', '***')
            ->assertJsonPath('contact_phone', '***');
        $this->api('GET', "requests/$latest", token: $token)->assertJsonPath('address', 'Địa chỉ riêng')
            ->assertJsonPath('contact_phone', '0912345678');
        $worker = $workers[10]->id;
        $this->api('GET', "workers/$worker", token: $viewer)->assertOk()
            ->assertJsonPath('completed_count', 1)->assertJsonPath('review_count', 1);
        $this->api('GET', "workers/$worker/reviews", token: $viewer)->assertOk()
            ->assertJsonPath('data.0.rating', 5)->assertJsonPath('data.0.comment', 'Đến đúng hẹn.')
            ->assertJsonMissingPath('data.0.customer_id');

        DB::table('service_requests')->insert(array_fill(0, 15, $job + ['created_at' => now()->subDays(2)]));
        $workerAsCustomer = $workers[1]->createToken('customer-view')->plainTextToken;
        $this->api('GET', 'requests?scope=latest&matching=1', token: $workerAsCustomer)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'requests?scope=latest&page=1', token: $workerAsCustomer)->assertOk()
            ->assertJsonCount(15, 'data')->assertJsonPath('total', 17)->assertJsonPath('last_page', 2)
            ->assertJsonPath('data.0.id', $latest)->assertJsonPath('data.0.area', 'Khu vực thử')
            ->assertJsonStructure(['data' => [['created_at']]])->assertJsonMissingPath('data.0.address');
        $this->api('GET', 'requests?scope=latest&page=2', token: $workerAsCustomer)->assertOk()
            ->assertJsonPath('current_page', 2)->assertJsonCount(2, 'data');
    }

    public function test_repair_reserves_one_appointment_and_protects_address_photos_and_threads(): void
    {
        Notification::fake();
        Storage::fake('local');
        [$area, $category] = $this->catalog();
        [$admin] = $this->account(admin: true);
        [$customer, $customerUser] = $this->account();
        [$worker, $workerUser] = $this->worker($admin, $area, $category);
        [$other, $otherUser] = $this->worker($admin, $area, $category);
        [$outsider] = $this->account();

        $request = $this->api('POST', 'requests', [
            'area_id' => $area, 'category_id' => $category, 'title' => 'Sửa rò rỉ',
            'description' => 'Nước chảy dưới bồn', 'address' => 'Địa chỉ riêng', 'contact_phone' => '0912345678',
            'photos' => [UploadedFile::fake()->image('sink.jpg')],
        ], $customer)->assertCreated()->json();
        $id = $request['id'];
        $photo = $request['photos'][0]['url'];
        $this->app['auth']->forgetGuards();
        $this->get($photo)->assertUnauthorized();
        $this->api('GET', "requests/$id", token: $outsider)->assertForbidden();
        $this->assertSame('pending', $request['moderation_status']);
        $this->api('GET', 'requests?scope=available', token: $worker)->assertJsonCount(0, 'data');
        $this->api('GET', "requests/$id", token: $worker)->assertForbidden();
        $this->api('PATCH', "admin/requests/$id/approve", token: $admin)->assertJsonPath('moderation_status', 'approved');
        $this->api('PATCH', "requests/$id", ['description' => 'Nước vẫn chảy dưới bồn'], $customer)->assertJsonPath('moderation_status', 'pending');
        $this->api('GET', 'requests?scope=available', token: $worker)->assertJsonCount(0, 'data');
        $this->api('PATCH', "admin/requests/$id/approve", token: $admin)->assertOk();
        $this->api('GET', 'requests?scope=available', token: $worker)->assertJsonPath('data.0.id', $id);
        $this->api('GET', 'requests?scope=available&kind=repair', token: $worker)->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonStructure(['data' => [['area', 'category']]])
            ->assertJsonMissingPath('data.0.contact_phone');
        $this->api('GET', 'requests?scope=available&kind=renovation', token: $worker)->assertJsonCount(0, 'data');
        $this->api('GET', 'requests?scope=available&kind=repair', token: $outsider)->assertJsonCount(0, 'data');
        $this->api('GET', 'requests?scope=latest&matching=1', token: $worker)->assertJsonPath('data.0.id', $id);
        $this->api('GET', 'requests?scope=latest&matching=1', token: $outsider)->assertJsonCount(0, 'data');
        $otherArea = DB::table('areas')->insertGetId(['name' => 'Khu vực khác', 'slug' => 'khu-vuc-khac']);
        $otherCategory = DB::table('categories')->insertGetId([
            'name' => 'Lắp đặt', 'slug' => 'lap-dat', 'kind' => 'installation',
        ]);
        DB::table('worker_areas')->where('worker_id', $workerUser->id)->update(['area_id' => $otherArea]);
        DB::table('worker_categories')->where('worker_id', $workerUser->id)->update(['category_id' => $otherCategory]);
        $this->api('GET', 'requests?scope=available', token: $worker)->assertJsonCount(0, 'data');
        $this->api('GET', 'requests?scope=latest&page=1&kind=repair', token: $worker)->assertJsonPath('data.0.id', $id);
        $this->api('GET', 'requests?scope=latest&page=1&kind=installation', token: $worker)->assertJsonCount(0, 'data');
        $this->api('GET', "requests/$id", token: $worker)->assertOk()->assertJsonPath('address', '***')->assertJsonPath('contact_phone', '***');
        $this->app['auth']->forgetGuards();
        $this->get($photo, ['Authorization' => 'Bearer '.$worker, 'Accept' => 'application/json'])->assertOk();
        $photoEndpoint = "requests/$id/photos/".$request['photos'][0]['id'].'?format=inline';
        $inline = $this->api('GET', $photoEndpoint, token: $worker)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('mime', 'image/jpeg');
        $bytes = base64_decode($inline->json('content'), true);
        $this->assertStringStartsWith("\xff\xd8", $bytes);
        $this->api('GET', $photoEndpoint, token: $outsider)->assertForbidden();
        $this->api('GET', "requests/$id?view=listing", token: $worker)->assertOk()
            ->assertJsonPath('can_propose', true)->assertJsonPath('description', 'Nước vẫn chảy dưới bồn')
            ->assertJsonCount(1, 'photos')->assertJsonPath('address', '***');
        $this->api('GET', "requests/$id?view=listing", token: $customer)->assertOk()
            ->assertJsonPath('is_owner', true)->assertJsonPath('can_propose', false);

        $offer = ['kind' => 'repair', 'scheduled_at' => now()->addDay()->toIso8601String(), 'estimated_price' => 120000,
            'note' => 'Tôi có kinh nghiệm sửa rò rỉ dưới bồn.'];
        $this->api('POST', "requests/$id/proposals", $offer, $outsider)->assertForbidden();
        $this->api('PATCH', 'me/worker-profile/availability', ['available' => false], $worker)->assertOk();
        $this->api('POST', "requests/$id/proposals", $offer, $worker)->assertForbidden();
        $this->api('PATCH', 'me/worker-profile/availability', ['available' => true], $worker)->assertOk();
        $first = $this->api('POST', "requests/$id/proposals", $offer, $worker)->assertOk()->json('id');
        $this->api('GET', "requests/$id?view=listing", token: $worker)->assertJsonPath('own_proposal.note', $offer['note']);
        $this->api('GET', "requests/$id/proposals", token: $customer)->assertJsonPath('data.0.note', $offer['note']);
        $this->api('GET', "requests/$id?view=listing", token: $other)->assertJsonPath('own_proposal', null);
        unset($offer['estimated_price']);
        $second = $this->api('POST', "requests/$id/proposals", $offer + ['survey_fee' => 25000], $other)->assertOk()->json('id');
        $this->api('POST', "requests/$id/threads/{$workerUser->id}/messages", ['body' => 'Chiều có thể đến không?'], $customer)->assertCreated();
        $this->api('GET', "requests/$id/threads/{$workerUser->id}/messages", token: $other)->assertForbidden();
        $this->api('GET', "requests/$id/threads/{$otherUser->id}/messages", token: $other)->assertJsonCount(0, 'data');
        $appointment = $this->api('POST', "requests/$id/proposals/$first/select", token: $customer)->assertOk()->json('active_appointment_id');
        $this->api('POST', "requests/$id/proposals/$first/select", token: $customer)->assertJsonPath('active_appointment_id', $appointment);
        $this->api('POST', "requests/$id/proposals/$second/select", token: $customer)->assertConflict();
        $this->api('GET', "requests/$id", token: $worker)->assertJsonPath('address', '***')->assertJsonPath('contact_phone', '***');
        $this->api('GET', "requests/$id", token: $other)->assertJsonPath('address', '***');
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $other)->assertForbidden();
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $worker)->assertJsonPath('status', 'pending');
        $this->api('GET', "requests/$id?view=listing", token: $worker)->assertJsonPath('address', '***')->assertJsonPath('contact_phone', '***');
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $customer)->assertJsonPath('status', 'confirmed');
        $this->api('GET', "requests/$id?view=listing", token: $worker)->assertJsonPath('address', 'Địa chỉ riêng')->assertJsonPath('contact_phone', '0912345678');
        $this->api('GET', "requests/$id", token: $other)->assertJsonPath('address', '***')->assertJsonPath('contact_phone', '***');
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $customer)->assertOk();
        $this->assertDatabaseCount('connection_fees', 1);
        $this->assertDatabaseCount('appointments', 1);
        $this->api('POST', "requests/$id/start", token: $worker)->assertJsonPath('status', 'in_progress');
        $cost = $this->api('POST', "requests/$id/cost-changes", ['amount' => 25000, 'reason' => 'Thay gioăng'], $worker)->assertCreated()->json('id');
        $this->api('POST', "requests/$id/finish", token: $worker)->assertConflict();
        $this->api('PATCH', "requests/$id/cost-changes/$cost", ['status' => 'approved'], $customer)->assertOk();
        $this->api('POST', "requests/$id/finish", token: $worker)->assertJsonPath('status', 'awaiting_customer');
        $this->api('GET', 'requests?scope=worker_completed', token: $worker)->assertJsonCount(0, 'data');
        $this->api('POST', "requests/$id/complete", token: $customer)->assertJsonPath('status', 'completed');
        $this->api('GET', 'requests?scope=worker_completed', token: $worker)->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonStructure(['data' => [['completed_at']]])
            ->assertJsonMissingPath('data.0.contact_phone');
        $this->api('GET', 'requests?scope=worker_completed', token: $other)->assertJsonCount(0, 'data');
        $this->api('GET', "requests/$id", token: $worker)->assertJsonPath('address', '***')->assertJsonPath('contact_phone', '***');
        $this->api('PUT', "requests/$id/review", ['rating' => 5], $customer)->assertJsonPath('customer_id', $customerUser->id);
        $this->api('GET', "workers/{$workerUser->id}/reviews", token: $customer)->assertJsonPath('data.0.rating', 5);
    }

    public function test_expired_listings_cannot_be_reopened_or_confirmed_but_booked_work_continues(): void
    {
        Notification::fake();
        $this->freezeTime();
        [$area, $category] = $this->catalog();
        [$admin] = $this->account(admin: true);
        [$customer] = $this->account();
        [$worker] = $this->worker($admin, $area, $category);
        $fields = [
            'title' => 'Sửa bồn rửa', 'description' => 'Bồn bị rò nước', 'address' => 'Địa chỉ riêng',
            'contact_phone' => '0912345678', 'area_id' => $area, 'category_id' => $category,
        ];
        $selectJob = function () use ($customer, $admin, $worker, $fields) {
            $job = $this->api('POST', 'requests', $fields, $customer)->assertCreated()->json('id');
            $this->api('PATCH', "admin/requests/$job/approve", token: $admin)->assertOk();
            $offer = $this->api('POST', "requests/$job/proposals", [
                'kind' => 'repair', 'scheduled_at' => now()->addDay()->toISOString(), 'estimated_price' => 150000,
            ], $worker)->assertOk()->json('id');
            $appointment = $this->api('POST', "requests/$job/proposals/$offer/select", token: $customer)
                ->assertOk()->json('active_appointment_id');

            return [$job, $appointment];
        };
        [$waiting, $pending] = $selectJob();
        [$booked, $confirmed] = $selectJob();
        $this->api('POST', "requests/$booked/appointments/$confirmed/confirm", token: $worker)->assertOk();
        $this->api('POST', "requests/$booked/appointments/$confirmed/confirm", token: $customer)->assertOk();
        DB::table('service_requests')->whereIn('id', [$waiting, $booked])->update(['created_at' => now()->subDays(5)]);

        $this->api('GET', 'requests?scope=customer', token: $customer)
            ->assertJsonPath('data.0.status', 'booked')->assertJsonPath('data.1.status', 'expired');
        $this->assertDatabaseHas('appointments', ['id' => $pending, 'status' => 'cancelled']);
        $this->api('POST', "requests/$waiting/appointments/$pending/confirm", token: $worker)->assertConflict();
        $this->api('POST', "requests/$waiting/reopen", token: $customer)->assertConflict();
        $this->api('PATCH', "admin/requests/$waiting/approve", token: $admin)->assertConflict();
        $this->api('GET', 'requests?scope=latest', token: $customer)->assertJsonCount(0, 'data');
        $this->api('GET', "requests/$booked?view=listing", token: $worker)->assertJsonPath('address', 'Địa chỉ riêng');

        $new = $this->api('POST', 'requests', $fields, $customer)->assertCreated()
            ->assertJsonPath('expires_at', now()->addDays(5)->startOfSecond()->toISOString())->json('id');
        $this->assertNotSame($waiting, $new);
    }

    public function test_renovation_requires_survey_and_allows_competing_quotes(): void
    {
        Notification::fake();
        Storage::fake('local');
        [$area, $category] = $this->catalog('renovation');
        [$admin] = $this->account(admin: true);
        [$customer, $customerUser] = $this->account();
        $customerUser->update(['phone' => '0912345678']);
        [$teamA, $first] = $this->worker($admin, $area, $category);
        [$teamB, $second] = $this->worker($admin, $area, $category);
        $id = $this->api('POST', 'requests', [
            'area_id' => $area, 'title' => 'Sơn phòng', 'description' => 'Sơn lại phòng',
            'address' => 'Địa chỉ riêng', 'photos' => [UploadedFile::fake()->image('room.png')],
        ], $customer)->assertCreated()->assertJsonPath('status', 'awaiting_classification')->json('id');
        $this->api('PATCH', "admin/requests/$id/classify", ['category_id' => $category], $admin)->assertJsonPath('status', 'awaiting_survey');
        $this->api('PATCH', "admin/requests/$id/approve", token: $admin)->assertOk();
        $this->api('GET', 'admin/requests?unanswered=1', token: $admin)->assertJsonPath('data.0.id', $id);

        $quote = ['kind' => 'quote', 'duration_days' => 2, 'items' => [
            ['type' => 'labor', 'description' => 'Nhân công', 'amount' => 150000],
            ['type' => 'material', 'description' => 'Sơn', 'amount' => 200000],
        ]];
        $this->api('POST', "requests/$id/proposals", $quote, $teamA)->assertConflict();

        $quotes = [];
        foreach ([$teamA, $teamB] as $team) {
            $survey = $this->api('POST', "requests/$id/proposals", [
                'kind' => 'survey', 'scheduled_at' => now()->addDay()->toIso8601String(),
            ], $team)->assertOk()->json('id');
            $appointment = $this->api('POST', "requests/$id/proposals/$survey/select", token: $customer)->assertOk()->json('active_appointment_id');
            $this->api('GET', "requests/$id", token: $team)->assertJsonPath('address', 'Địa chỉ riêng');
            $this->api('POST', "requests/$id/appointments/$appointment/complete", token: $team)->assertJsonPath('status', 'completed');
            $this->api('GET', "requests/$id", token: $team)->assertJsonPath('address', '***');
            $quotes[] = $this->api('POST', "requests/$id/proposals", $quote, $team)
                ->assertOk()->assertJsonPath('estimated_price', 350000)->json('id');
        }
        $this->api('POST', "requests/$id/proposals/{$quotes[1]}/select", token: $customer)->assertJsonPath('worker_id', $second->id);
        $this->api('POST', "requests/$id/proposals/{$quotes[0]}/select", token: $customer)->assertConflict();
        $this->api('POST', "requests/$id/start", token: $teamA)->assertForbidden();
        $this->api('POST', "requests/$id/start", token: $teamB)->assertJsonPath('status', 'in_progress');
        $this->api('POST', "requests/$id/finish", token: $teamB)->assertOk();
        $this->api('POST', "requests/$id/complete", token: $customer)->assertJsonPath('status', 'completed');
        $this->assertDatabaseCount('connection_fees', 2);

        $this->api('GET', "requests/$id/threads/{$first->id}/messages", token: $teamB)->assertForbidden();
    }

    public function test_cancel_reopen_admin_posts_support_and_fee_records(): void
    {
        Notification::fake();
        [$area, $category] = $this->catalog();
        [$admin, $adminUser] = $this->account(admin: true);
        [$customer, $customerUser] = $this->account();
        [$worker] = $this->worker($admin, $area, $category);
        $post = ['title' => 'Lưu ý khi sửa điện', 'slug' => 'luu-y-sua-dien', 'body' => 'Tắt nguồn trước khi kiểm tra.'];
        $this->api('POST', 'admin/posts', $post, $customer)->assertForbidden();
        $postId = $this->api('POST', 'admin/posts', $post, $admin)->assertCreated()->json('id');
        $this->api('GET', "posts/{$post['slug']}")->assertNotFound();
        $this->api('PATCH', "admin/posts/$postId", ['published' => true], $admin)->assertOk();
        $this->api('GET', "posts/{$post['slug']}")->assertJsonPath('title', $post['title']);
        $this->api('DELETE', "admin/posts/$postId", token: $admin)->assertNoContent();

        $id = $this->api('POST', 'requests', [
            'title' => 'Thay đèn', 'description' => 'Đèn hỏng', 'address' => 'Địa chỉ riêng',
            'area_id' => $area, 'category_id' => $category, 'contact_phone' => '0912345678',
        ], $customer)->assertCreated()->json('id');
        $this->api('PATCH', "admin/requests/$id/coordinator", ['coordinator_id' => $adminUser->id], $admin)->assertOk();
        $this->api('PATCH', "admin/requests/$id/approve", token: $admin)->assertOk();
        $offer = ['kind' => 'repair', 'estimated_price' => 100000, 'scheduled_at' => now()->addDays(2)->toIso8601String()];
        $proposal = $this->api('POST', "requests/$id/proposals", $offer, $worker)->assertOk()->json('id');
        $appointment = $this->api('POST', "requests/$id/proposals/$proposal/select", token: $customer)->assertOk()->json('active_appointment_id');
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $customer)->assertOk();
        $this->api('POST', "requests/$id/appointments/$appointment/confirm", token: $worker)->assertOk();
        $fee = $this->api('GET', 'admin/fees', token: $admin)->assertJsonPath('data.0.status', 'eligible')->json('data.0.id');
        $this->api('PATCH', "admin/fees/$fee", ['status' => 'collected', 'amount' => 25000], $admin)->assertOk();
        $this->api('POST', "requests/$id/cancel", ['reason' => 'Khách bận'], $customer)->assertJsonPath('status', 'cancelled');
        $this->api('PATCH', "admin/fees/$fee", ['status' => 'refunded', 'refund_reason' => 'Hủy trước lịch'], $admin)->assertOk();
        $ticket = $this->api('POST', "requests/$id/tickets", ['kind' => 'cancellation', 'description' => 'Yêu cầu hỗ trợ'], $customer)->assertCreated()->json('id');
        $this->api('PATCH', "admin/tickets/$ticket", ['status' => 'resolved', 'resolution' => 'Đã hoàn phí'], $admin)->assertOk();
        $this->api('GET', "requests/$id/tickets", token: $customer)->assertJsonPath('data.0.status', 'resolved');
        $this->api('POST', "requests/$id/reopen", token: $customer)->assertJsonPath('round', 2)->assertJsonPath('moderation_status', 'pending');
        $this->api('POST', "requests/$id/proposals/$proposal/select", token: $customer)->assertConflict();
        $this->api('PATCH', "admin/requests/$id/approve", token: $admin)->assertOk();
        $new = $this->api('POST', "requests/$id/proposals", $offer, $worker)->assertOk()->json('id');
        $this->assertNotEquals($proposal, $new);

        $today = now()->toDateString();
        $this->api('GET', "admin/metrics?from=$today&to=$today", token: $admin)->assertOk()
            ->assertJsonPath('requests_responded', 1)->assertJsonPath('collected_vnd', 25000)->assertJsonPath('refunded_vnd', 25000);
        $this->api('PATCH', "admin/users/{$customerUser->id}/status", ['suspended' => true], $admin)->assertOk();
        $this->api('GET', 'me', token: $customer)->assertUnauthorized();
    }

    public function test_notifications_are_private_and_invalid_expo_devices_are_removed(): void
    {
        [$token, $user] = $this->account();
        [$other] = $this->account();
        $user->notifyNow(new MarketplaceUpdate('request_available', 1234), ['database']);
        $notification = $this->api('GET', 'notifications', token: $token)->assertOk()
            ->assertJsonPath('data.0.data.request_id', 1234)->json('data.0.id');
        $this->api('PATCH', "notifications/$notification/read", token: $other)->assertNotFound();
        $this->api('PATCH', "notifications/$notification/read", token: $token)->assertNoContent();

        config(['services.expo.enabled' => true]);
        $this->api('PUT', 'me/push-device', ['token' => 'ExpoPushToken[sample_123]'], $token)->assertNoContent();
        $device = DB::table('push_devices')->where('user_id', $user->id)->value('id');
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://exp.host/--/api/v2/push/send' => Http::response(['data' => [['status' => 'ok', 'id' => 'sample-ticket']]]),
            'https://exp.host/--/api/v2/push/getReceipts' => Http::response(['data' => [
                'sample-ticket' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
            ]]),
        ]);

        $expo = app(ExpoPush::class);
        (new SendExpoPush($device, $user->id, ['event' => 'request_available', 'request_id' => 1234]))->handle($expo);
        Queue::assertPushed(CheckExpoReceipt::class);
        Http::assertSent(fn ($request) => $request->data()[0]['data']['request_id'] === 1234);
        (new CheckExpoReceipt($device, $user->id, 'sample-ticket'))->handle($expo);
        $this->assertDatabaseMissing('push_devices', ['id' => $device]);

        $this->api('PUT', 'me/push-device', ['token' => 'ExpoPushToken[sample_123]'], $token)->assertNoContent();
        $this->api('POST', 'auth/logout', token: $token)->assertNoContent();
        $this->assertDatabaseMissing('push_devices', ['user_id' => $user->id]);
    }

    private function catalog(string $kind = 'repair'): array
    {
        $area = DB::table('areas')->insertGetId(['name' => 'Khu vực thử', 'slug' => 'thu-nghiem']);
        $category = DB::table('categories')->insertGetId(['name' => 'Dịch vụ thử', 'slug' => 'dich-vu-thu', 'kind' => $kind]);

        return [$area, $category];
    }

    private function worker(string $admin, int $area, int $category): array
    {
        [$token, $user] = $this->account();
        $this->api('PUT', 'me/worker-profile', [
            'display_name' => $user->name, 'area_ids' => [$area], 'category_ids' => [$category], 'is_team' => true,
        ], $token)->assertOk()->assertJsonPath('status', 'pending');
        $this->api('PATCH', "admin/worker-profiles/{$user->id}/review", ['status' => 'approved'], $admin)->assertOk();

        return [$token, $user];
    }

    private function account(bool $admin = false): array
    {
        $user = User::factory()->create(['is_admin' => $admin]);

        return [$user->createToken('test', expiresAt: now()->addHour())->plainTextToken, $user];
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];

        return $this->json($method, '/api/v1/'.$path, $data, $headers);
    }
}
