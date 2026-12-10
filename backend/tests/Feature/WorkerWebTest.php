<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ActivateAccount;
use Database\Seeders\OfficialAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkerWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_registration_and_review_share_the_mobile_api_state(): void
    {
        Notification::fake();
        $this->get('/login')->assertOk()->assertSee('Đăng ký làm thợ');
        $this->get('/dang-ky-tho')->assertOk()->assertSee('chưa có khu vực');
        $this->get('/admin/workers')->assertRedirect(route('login'));
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa điện', 'slug' => 'dien', 'kind' => 'repair']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'web')->post('/admin/workers/areas', ['name' => 'Khu thử nghiệm'])->assertRedirect('/admin/workers');
        $this->seed(OfficialAreaSeeder::class);
        $area = DB::table('areas')->where('ward_code', '14797')->value('id');
        $this->seed(OfficialAreaSeeder::class);
        $this->assertSame($area, DB::table('areas')->where('ward_code', '14797')->value('id'));
        $this->assertDatabaseCount('provinces', 34);
        $this->assertSame(3308, DB::table('areas')->whereNotNull('ward_code')->count());
        $this->assertSame(709, DB::table('areas')->where('unit_type', 'ward')->count());
        $this->assertSame(2599, DB::table('areas')->where('unit_type', 'commune')->count());
        $this->assertDatabaseHas('areas', ['slug' => 'khu-thu-nghiem', 'ward_code' => null]);

        $this->app['auth']->forgetGuards();
        $this->get('/dang-ky-tho')->assertOk()->assertSee('Gửi hồ sơ')->assertSee('Phường Hạc Thành')->assertSee('Sửa điện')
            ->assertSee('Xã Mường Chanh')->assertSee('optgroup label="Xã"', escape: false)
            ->assertSee('value="38" selected', escape: false);
        $this->getJson('/api/v1/catalog?province_code=38')->assertOk()->assertJsonCount(166, 'areas')->assertJsonCount(34, 'provinces');
        $this->getJson('/api/v1/catalog?province_code=38&unit_type=ward')->assertOk()->assertJsonCount(19, 'areas');
        $this->getJson('/api/v1/catalog?province_code=38&unit_type=commune')->assertOk()->assertJsonCount(147, 'areas');
        $this->getJson('/api/v1/catalog?province_code=01')->assertOk()->assertJsonCount(126, 'areas')->assertJsonPath('areas.0.province_code', '01');
        $data = [
            'name' => 'Người phụ trách', 'email' => 'THO@example.test', 'phone' => '0900000000',
            'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123',
            'display_name' => 'Đội điện', 'is_team' => '1', 'bio' => 'Chuyên sửa điện',
            'province_code' => '38', 'area_ids' => [$area], 'category_ids' => [$category],
        ];
        $this->post('/dang-ky-tho', $data)->assertRedirect('/dang-ky-tho');
        $worker = User::where('email', 'tho@example.test')->firstOrFail();
        $this->assertSame('worker', $worker->active_role);
        $this->assertFalse($worker->hasVerifiedEmail());
        $this->assertDatabaseHas('worker_profiles', ['user_id' => $worker->id, 'status' => 'pending', 'is_team' => true]);
        Notification::assertSentTo($worker, ActivateAccount::class);

        $review = '/admin/workers/'.$worker->id;
        $this->actingAs($admin, 'web')->get('/admin/workers')->assertOk()->assertSee('Đội điện')->assertSee('Chờ duyệt');
        $this->get($review)->assertOk()->assertSee('Chuyên sửa điện')->assertSee('Phường Hạc Thành, Tỉnh Thanh Hóa');
        $this->patch($review.'/review', ['status' => 'approved'])->assertConflict();
        $this->patch('/admin/users/'.$worker->id.'/activate')->assertRedirect();
        $this->flushSession();
        $this->actingAs($worker->refresh(), 'web')->patch($review.'/review', ['status' => 'approved'])->assertForbidden();
        $this->flushSession();
        $this->actingAs($admin, 'web')->patch($review.'/review', ['status' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->patch($review.'/review', ['status' => 'rejected', 'review_note' => 'Cần bổ sung kinh nghiệm'])->assertRedirect($review);
        $this->get('/admin/workers?status=rejected')->assertOk()->assertSee('Đội điện');
        $this->getJson('/api/v1/workers/'.$worker->id)->assertNotFound();
        $this->patch($review.'/review', ['status' => 'approved'])->assertRedirect($review);
        $this->get('/admin/workers?status=approved')->assertOk()->assertSee('Đội điện');
        $this->getJson('/api/v1/workers/'.$worker->id)->assertOk()->assertJsonPath('display_name', 'Đội điện');
        $this->assertDatabaseHas('account_activities', ['user_id' => $worker->id, 'actor_id' => $admin->id, 'action' => 'worker_approved']);
    }

    public function test_registration_rejects_inactive_areas_and_areas_in_another_province(): void
    {
        $this->seed(OfficialAreaSeeder::class);
        $area = DB::table('areas')->where('ward_code', '14797')->value('id');
        $otherProvince = DB::table('areas')->where('province_code', '01')->value('id');
        DB::table('areas')->where('id', $area)->update(['active' => false]);
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'nuoc', 'kind' => 'repair']);
        foreach ([$area, $otherProvince] as $invalidArea) {
            $this->post('/dang-ky-tho', [
                'name' => 'Thợ thử', 'email' => 'thotu@example.test', 'phone' => '0900000000',
                'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123', 'display_name' => 'Thợ thử',
                'is_team' => '0', 'province_code' => '38', 'area_ids' => [$invalidArea], 'category_ids' => [$category],
            ])->assertSessionHasErrors('area_ids.0');
        }
        $this->assertDatabaseMissing('users', ['email' => 'thotu@example.test']);
        $this->assertDatabaseCount('worker_profiles', 0);
    }

    public function test_existing_customer_can_submit_worker_profile_with_their_current_password(): void
    {
        $user = User::factory()->create();
        $this->seed(OfficialAreaSeeder::class);
        $area = DB::table('areas')->where('ward_code', '00376')->where('unit_type', 'commune')->value('id');
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'nuoc', 'kind' => 'repair']);
        $data = [
            'email' => $user->email, 'password' => 'wrong', 'display_name' => 'Thợ sửa nước',
            'is_team' => '0', 'province_code' => '01', 'area_ids' => [$area], 'category_ids' => [$category],
        ];
        $this->get('/dang-ky-tho?existing=1')->assertOk()->assertSee('Mật khẩu hiện tại');
        $this->post('/dang-ky-tho/ho-so', $data)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('worker_profiles', 0);
        $data['password'] = 'password';
        $this->post('/dang-ky-tho/ho-so', $data)->assertRedirect('/dang-ky-tho?existing=1');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('worker_profiles', ['user_id' => $user->id, 'status' => 'pending']);
        $this->assertDatabaseHas('worker_areas', ['worker_id' => $user->id, 'area_id' => $area]);
        $this->assertSame('worker', $user->refresh()->active_role);
    }
}
