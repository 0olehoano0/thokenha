<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_manages_accounts_and_can_review_activity(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'web');
        $this->get('/admin')->assertSee('Tài khoản')->assertSee('Tin tức');
        $this->get('/admin/users/create')->assertOk()->assertSee('Kích hoạt ngay');
        $input = [
            'name' => 'Khách kiểm thử', 'email' => 'khach@example.test', 'phone' => '0912345678',
            'password' => 'MatKhau123', 'password_confirmation' => 'MatKhau123',
        ];
        $this->post('/admin/users', $input)->assertRedirect();
        $customer = User::where('email', $input['email'])->firstOrFail();
        $path = '/admin/users/'.$customer->id;
        $this->assertFalse($customer->hasVerifiedEmail());
        $this->get('/admin/users?status=pending&q=khach')->assertOk()->assertSee($input['email']);
        $this->patch($path.'/activate')->assertRedirect($path);
        $this->assertTrue($customer->refresh()->hasVerifiedEmail());

        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $input['email'], 'password' => $input['password'], 'device_name' => 'Android',
        ])->assertOk()->json('token');
        $this->actingAs($admin, 'web');
        $this->get($path)->assertOk()->assertSee('Lịch sử hoạt động')->assertSee('Đăng nhập')->assertSee('API ứng dụng');

        $area = DB::table('areas')->insertGetId(['name' => 'Khu thử', 'slug' => 'khu-thu']);
        DB::table('service_requests')->insert([
            'customer_id' => $customer->id, 'area_id' => $area, 'status' => 'awaiting_offer',
            'title' => 'Sửa nước', 'description' => 'Thử nghiệm', 'address' => 'Địa chỉ riêng', 'created_at' => now(),
        ]);
        $this->get($path.'/edit')->assertOk()->assertSee($input['phone']);
        $this->patch($path, ['name' => 'Tên đã sửa', 'email' => 'moi@example.test', 'phone' => '0900000000'])->assertRedirect($path);
        $this->assertFalse($customer->refresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $customer->id]);
        $this->patch($path.'/activate')->assertRedirect($path);
        $this->patch($path.'/suspension', ['suspended' => '1'])->assertRedirect($path);
        $this->assertNotNull($customer->refresh()->suspended_at);
        $this->patch($path.'/suspension', ['suspended' => '0'])->assertRedirect($path);
        $this->assertNull($customer->refresh()->suspended_at);
        $this->delete($path, ['confirm' => '1'])->assertRedirect('/admin/users');
        $this->assertSoftDeleted($customer);
        $this->assertDatabaseHas('service_requests', ['customer_id' => $customer->id]);
        $this->get('/admin/users?status=deleted')->assertOk()->assertSee('moi@example.test');
        $this->get($path)->assertOk()->assertSee('Xóa tài khoản');
        $this->delete('/admin/users/'.$admin->id, ['confirm' => '1'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_admin_manages_news_that_is_shared_with_the_public_api(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]), 'web');
        $this->get('/admin/news')->assertOk()->assertSee('Thêm tin tức');
        $post = ['title' => 'Hướng dẫn sửa nhà', 'summary' => 'Thông tin', 'body' => 'Nội dung bài viết', 'published' => '0'];
        $this->post('/admin/news', [...$post, 'thumbnail' => UploadedFile::fake()->image('thumbnail.jpg', 800, 500)])->assertRedirect();
        $id = DB::table('posts')->where('slug', 'huong-dan-sua-nha')->value('id');
        $this->assertNotNull($id);
        $this->get('/admin/news?status=draft')->assertOk()->assertSee($post['title']);
        $this->getJson('/api/v1/posts/huong-dan-sua-nha')->assertNotFound();
        $this->get('/api/v1/posts/huong-dan-sua-nha?thumbnail=1')->assertNotFound();
        $this->get("/admin/news/$id/thumbnail")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/admin/news/$id/edit")->assertOk()->assertSee($post['body']);
        $this->patch("/admin/news/$id", ['title' => 'Hướng dẫn mới', 'published' => '1'])->assertRedirect("/admin/news/$id/edit");
        $thumbnail = $this->getJson('/api/v1/posts/huong-dan-sua-nha')->assertOk()
            ->assertJsonPath('title', 'Hướng dẫn mới')->json('thumbnail_url');
        $this->assertStringStartsWith('/api/v1/posts/huong-dan-sua-nha?thumbnail=1&v=', $thumbnail);
        $this->getJson('/api/v1/posts')->assertJsonPath('data.0.thumbnail_url', $thumbnail);
        $image = $this->get($thumbnail)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(560, getimagesizefromstring($image->getContent())[0]);

        $this->patch("/admin/news/$id", ['remove_thumbnail' => '1'])->assertRedirect();
        $this->get($thumbnail)->assertNotFound();
        $this->getJson('/api/v1/posts/huong-dan-sua-nha')->assertJsonPath('thumbnail_url', null);
        $this->delete("/admin/news/$id", ['confirm' => '1'])->assertRedirect('/admin/news');
        $this->getJson('/api/v1/posts/huong-dan-sua-nha')->assertNotFound();
    }

    public function test_only_admin_can_change_the_apps_public_welcome_image(): void
    {
        $settings = '/admin/welcome-image';
        $public = '/api/v1/app/welcome-image';
        $this->get($public)->assertNoContent();
        $this->get($settings)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(), 'web')->put($settings)->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]), 'web');
        $this->get($settings)->assertOk()->assertSee('Ứng dụng đang dùng ảnh mặc định.');
        $this->put($settings, ['image' => UploadedFile::fake()->create('image.txt')])
            ->assertSessionHasErrors('image');
        $this->put($settings, ['image' => UploadedFile::fake()->image('banner.jpg', 1600, 900)])->assertRedirect($settings);
        $this->get($settings)->assertOk()->assertSee('Khôi phục ảnh mặc định');

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $image = $this->get($public)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame(1200, getimagesizefromstring($image)[0]);
        $inline = $this->getJson($public.'?format=inline')->assertOk()->assertJsonPath('mime', 'image/jpeg')->json('content');
        $this->assertSame($image, base64_decode($inline, true));

        $this->actingAs(User::factory()->create(['is_admin' => true]), 'web');
        $this->put($settings, ['image' => UploadedFile::fake()->image('replacement.png', 640, 360)])->assertRedirect($settings);
        $this->get($public)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->delete($settings)->assertRedirect($settings);
        $this->get($public)->assertNoContent();
    }
}
