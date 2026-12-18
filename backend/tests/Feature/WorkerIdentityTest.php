<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\OfficialAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkerIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_apply_and_switch_roles_after_approval(): void
    {
        $this->seed(OfficialAreaSeeder::class);
        $customer = User::factory()->create(['active_role' => 'customer']);
        $admin = User::factory()->create(['is_admin' => true]);
        $area = DB::table('areas')->where('province_code', '38')->whereNotNull('ward_code')->value('id');
        $otherArea = DB::table('areas')->where('province_code', '01')->whereNotNull('ward_code')->value('id');
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'sua-nuoc', 'kind' => 'repair']);
        $uri = '/api/v1/me/worker-profile';
        $data = [
            'display_name' => 'Thợ thử nghiệm', 'phone' => '0912000000', 'current_address' => 'Địa chỉ hiện tại thử nghiệm',
            'experience_years' => '0', 'is_team' => '0', 'province_code' => '38',
            'area_ids' => [$area], 'category_ids' => [$category],
        ];
        $submit = fn (array $fields) => $this->post($uri, $fields, ['Accept' => 'application/json']);

        Sanctum::actingAs($customer);
        $this->getJson($uri)->assertNotFound()->assertJsonPath('code', 'worker_profile_missing');
        $submit(array_diff_key($data, array_flip(['current_address', 'experience_years'])))->assertUnprocessable()
            ->assertJsonValidationErrors(['current_address', 'experience_years', 'id_card_front', 'id_card_back']);
        $submit(array_replace($data, ['area_ids' => [$otherArea]]))->assertUnprocessable()->assertJsonValidationErrors('area_ids.0');
        $this->assertDatabaseMissing('worker_profiles', ['user_id' => $customer->id]);
        $submit($data + [
            'id_card_front' => UploadedFile::fake()->image('front.jpg'),
            'id_card_back' => UploadedFile::fake()->image('back.png'),
        ])->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('experience_years', 0)
            ->assertJsonPath('current_address', $data['current_address'])->assertJsonPath('province_code', '38');
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'active_role' => 'customer']);
        $this->patchJson('/api/v1/me', ['active_role' => 'worker'])->assertUnprocessable();
        $submit($data)->assertConflict();
        $identity = DB::table('worker_identity_details')->where('worker_id', $customer->id)->first();
        $this->assertNotSame($data['current_address'], $identity->current_address);
        $this->assertSame($data['current_address'], Crypt::decryptString($identity->current_address));
        $this->assertNull($identity->permanent_address);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web');
        $page = '/admin/workers/'.$customer->id;
        $this->get($page)->assertOk()->assertSee($data['current_address'])->assertSee('Số năm kinh nghiệm');
        $this->get($page.'/identity/front')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($page.'/identity/back')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->patch($page.'/review', ['status' => 'rejected', 'review_note' => 'Cần sửa địa chỉ.'])->assertRedirect($page);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($customer);
        $this->getJson($uri)->assertOk()->assertJsonPath('review_note', 'Cần sửa địa chỉ.');
        $updated = array_replace($data, ['current_address' => 'Địa chỉ đã sửa']);
        $submit($updated)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('current_address', $updated['current_address'])
            ->assertJsonPath('has_id_card_front', true)->assertJsonPath('has_id_card_back', true);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/worker-profiles/'.$customer->id.'/review', ['status' => 'approved'])->assertOk();
        $this->getJson('/api/v1/workers/'.$customer->id)->assertOk()->assertJsonMissingPath('current_address')
            ->assertJsonMissingPath('has_id_card_back')->assertJsonPath('address', '***')->assertJsonPath('phone', '***');
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'active_role' => 'worker']);
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($customer->refresh());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('active_role', 'worker')->assertJsonPath('worker_status', 'approved');
        $this->patchJson('/api/v1/me', ['active_role' => 'customer'])->assertOk()->assertJsonPath('active_role', 'customer');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('worker_status', 'approved');
    }

    public function test_worker_can_register_with_encrypted_identity_details_visible_only_to_the_right_accounts(): void
    {
        Notification::fake();
        $this->seed(OfficialAreaSeeder::class);
        $area = DB::table('areas')->where('ward_code', '14797')->value('id');
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'sua-nuoc', 'kind' => 'repair']);
        $data = [
            'name' => 'Người phụ trách', 'email' => 'worker@example.test', 'phone' => '0900000000',
            'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123',
            'display_name' => 'Thợ thử nghiệm', 'is_team' => '0', 'province_code' => '38', 'area_ids' => [$area], 'category_ids' => [$category],
            'permanent_address' => 'Địa chỉ thường trú thử nghiệm',
            'id_card_front' => UploadedFile::fake()->image('front.jpg'),
            'id_card_back' => UploadedFile::fake()->image('back.png'),
        ];
        $this->get('/dang-ky-tho')->assertOk()->assertSee('Ảnh mặt trước CCCD')->assertSee('Ảnh mặt sau CCCD');
        $this->post('/dang-ky-tho', $data)->assertRedirect('/dang-ky-tho');
        $worker = User::where('email', $data['email'])->firstOrFail();
        $storedAddress = DB::table('worker_identity_details')->where('worker_id', $worker->id)->value('permanent_address');
        $this->assertStringNotContainsString($data['permanent_address'], $storedAddress);
        $this->assertSame($data['permanent_address'], Crypt::decryptString($storedAddress));
        $images = DB::table('worker_identity_images')->where('worker_id', $worker->id)->pluck('encrypted_content', 'side');
        $this->assertCount(2, $images);
        $this->assertStringStartsWith("\xFF\xD8", Crypt::decryptString($images['front']));

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'web');
        $page = '/admin/workers/'.$worker->id;
        $front = $page.'/identity/front';
        $this->get($page)->assertOk()->assertSee($data['permanent_address'])->assertSee($data['phone'])
            ->assertSee('<img src="'.url($front).'" alt="Ảnh mặt trước CCCD"', false)
            ->assertSee('<img src="'.url($page.'/identity/back').'" alt="Ảnh mặt sau CCCD"', false);
        $response = $this->get($front)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->patch('/admin/users/'.$worker->id.'/activate')->assertRedirect();
        $this->patch($page.'/review', ['status' => 'approved'])->assertRedirect($page);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $customer = User::factory()->create();
        $this->actingAs($customer, 'web')->get($front)->assertForbidden();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/workers/'.$worker->id)->assertOk()->assertJsonMissingPath('permanent_address')
            ->assertJsonPath('phone', '***')->assertJsonPath('address', '***')->assertJsonMissingPath('has_id_card_front');
        $this->get('/api/v1/me/worker-profile/identity/front')->assertNotFound();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($worker->refresh());
        $this->getJson('/api/v1/me/worker-profile')->assertOk()
            ->assertJsonPath('permanent_address', $data['permanent_address'])->assertJsonPath('phone', $data['phone'])
            ->assertJsonPath('has_id_card_front', true)->assertJsonPath('has_id_card_back', true);
        $this->get('/api/v1/me/worker-profile/identity/back')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->post('/api/v1/me/worker-profile', [
            '_method' => 'PUT', 'display_name' => $data['display_name'], 'is_team' => '0',
            'area_ids' => [$area], 'category_ids' => [$category], 'phone' => '0912000000',
            'id_card_front' => UploadedFile::fake()->image('replacement.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('phone', '0912000000');
        $this->assertSame($images['back'], DB::table('worker_identity_images')->where(['worker_id' => $worker->id, 'side' => 'back'])->value('encrypted_content'));
        $this->get('/api/v1/me/worker-profile/identity/front')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->delete('/admin/users/'.$worker->id, ['confirm' => '1'])->assertRedirect();
        $this->assertSoftDeleted($worker);
        $this->assertDatabaseMissing('worker_identity_details', ['worker_id' => $worker->id]);
        $this->assertDatabaseMissing('worker_identity_images', ['worker_id' => $worker->id]);
    }

    public function test_invalid_identity_file_does_not_save_registration_or_flash_address(): void
    {
        $this->seed(OfficialAreaSeeder::class);
        $area = DB::table('areas')->where('ward_code', '14797')->value('id');
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'sua-nuoc', 'kind' => 'repair']);
        $this->from('/dang-ky-tho')->post('/dang-ky-tho', [
            'name' => 'Thợ thử', 'email' => 'invalid@example.test', 'phone' => '0900000000',
            'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123',
            'display_name' => 'Thợ thử', 'is_team' => '0', 'province_code' => '38', 'area_ids' => [$area], 'category_ids' => [$category],
            'permanent_address' => 'Dữ liệu địa chỉ thử',
            'id_card_front' => UploadedFile::fake()->create('identity.pdf', 15, 'application/pdf'),
        ])->assertSessionHasErrors('id_card_front')->assertSessionMissing('_old_input.permanent_address');
        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.test']);
        $this->assertDatabaseCount('worker_identity_images', 0);
    }
}
