<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_login_but_dashboard_requires_authentication(): void
    {
        $this->get('/login')->assertOk()->assertSee('Đăng nhập')->assertSee('name="_token"', escape: false);
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_verified_admin_can_log_in_view_live_dashboard_data_and_log_out(): void
    {
        $admin = User::factory()->create(['name' => 'Quản trị viên', 'is_admin' => true]);
        $area = DB::table('areas')->insertGetId(['name' => 'Khu vực kiểm thử', 'slug' => 'khu-vuc-kiem-thu']);
        DB::table('service_requests')->insert([
            'customer_id' => $admin->id, 'area_id' => $area, 'status' => 'awaiting_offer',
            'title' => 'Sửa vòi nước', 'description' => 'Nước rò rỉ', 'address' => 'Địa chỉ riêng của khách', 'created_at' => now(),
        ]);

        $this->post('/login', ['email' => strtoupper($admin->email), 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get('/admin')->assertOk()->assertSee('Tổng quan quản trị')->assertSee('Sửa vòi nước')
            ->assertSee('Chờ đề nghị')->assertDontSee('Địa chỉ riêng của khách');
        $this->get('/login')->assertRedirect(route('admin.dashboard'));
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_admin_login_rejects_customers_and_unavailable_admin_accounts(): void
    {
        $users = [
            User::factory()->create(),
            User::factory()->unverified()->create(['is_admin' => true]),
            User::factory()->create(['is_admin' => true, 'suspended_at' => now()]),
        ];
        foreach ($users as $user) {
            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect('/login')->assertSessionHasErrors('email');
            $this->assertGuest('web');
        }

        $this->actingAs($users[0], 'web')->get('/admin')->assertForbidden();
    }

    public function test_cli_can_create_an_activation_ready_administrator(): void
    {
        $this->artisan('account:create-admin', ['email' => 'quantri@example.test'])
            ->expectsQuestion('Tên quản trị viên', 'Quản trị viên')
            ->expectsQuestion('Mật khẩu', 'MatKhau123')
            ->expectsQuestion('Nhập lại mật khẩu', 'MatKhau123')
            ->assertSuccessful();

        $admin = User::where('email', 'quantri@example.test')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertTrue(Hash::check('MatKhau123', $admin->password));
    }
}
