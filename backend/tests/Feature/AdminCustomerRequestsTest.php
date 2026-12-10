<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCustomerRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_a_real_customer_post_without_exposing_private_photos(): void
    {
        Notification::fake();
        Storage::fake('local');
        $customer = User::factory()->create(['name' => 'Khách thử']);
        $admin = User::factory()->create(['is_admin' => true]);
        $coordinator = User::factory()->create(['name' => 'Điều phối viên', 'is_admin' => true]);
        $worker = User::factory()->create();
        $area = DB::table('areas')->insertGetId(['name' => 'Khu A', 'slug' => 'khu-a']);
        $category = DB::table('categories')->insertGetId(['name' => 'Sửa nước', 'slug' => 'sua-nuoc', 'kind' => 'repair']);

        $this->get('/admin/requests')->assertRedirect(route('login'));
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/requests', [
            'title' => 'Kiểm tra vòi nước', 'description' => 'Vòi nước bị rò',
            'address' => 'Địa chỉ riêng', 'area_id' => $area, 'category_id' => $category,
        ])->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $created = $this->postJson('/api/v1/requests', [
            'title' => 'Kiểm tra vòi nước', 'description' => 'Vòi nước bị rò',
            'address' => 'Địa chỉ riêng', 'area_id' => $area, 'contact_phone' => '0901234567',
            'photos' => [UploadedFile::fake()->image('voi-nuoc.jpg')],
        ])->assertCreated()->assertJsonPath('status', 'awaiting_classification')->json();
        $job = $created['id'];
        $path = '/admin/requests/'.$job;
        $photo = $path.'/photos/'.$created['photos'][0]['id'];

        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'web')->get($photo)->assertForbidden();
        $this->flushSession();
        $this->actingAs($admin, 'web')->get('/admin')->assertOk()->assertSee('Tin đăng của khách');
        $this->get('/admin/requests?status=awaiting_classification&moderation=pending&unanswered=1&q=0901234567')->assertOk()
            ->assertSee('Kiểm tra vòi nước')->assertSee('Khách thử')->assertSee('Xem chi tiết')->assertDontSee('Địa chỉ riêng');
        $this->get($path)->assertOk()->assertSee('Địa chỉ riêng')->assertSee('0901234567')
            ->assertSee('Vòi nước bị rò')->assertSee('Khu A')->assertSee($photo)->assertSee('Đăng tin');
        $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->patch($path.'/approve')->assertConflict();
        $this->patch($path.'/classify', ['category_id' => $category])->assertRedirect($path);
        $this->patch($path.'/approve')->assertRedirect($path);
        $this->patch($path.'/approve')->assertRedirect($path);
        $this->assertSame(1, DB::table('request_events')->where(['request_id' => $job, 'type' => 'approved'])->count());
        $this->patch($path.'/coordinator', ['coordinator_id' => $customer->id])->assertSessionHasErrors('coordinator_id');
        $this->patch($path.'/coordinator', ['coordinator_id' => $coordinator->id])->assertRedirect($path);
        $this->assertDatabaseHas('service_requests', ['id' => $job, 'category_id' => $category, 'coordinator_id' => $coordinator->id]);

        $proposal = DB::table('proposals')->insertGetId([
            'request_id' => $job, 'worker_id' => $worker->id, 'round' => 1, 'kind' => 'repair',
            'status' => 'selected', 'estimated_price' => 160000,
        ]);
        $appointment = DB::table('appointments')->insertGetId([
            'request_id' => $job, 'proposal_id' => $proposal, 'worker_id' => $worker->id,
            'kind' => 'repair', 'status' => 'confirmed', 'scheduled_at' => now()->addDay(),
        ]);
        DB::table('service_requests')->where('id', $job)->update(['active_appointment_id' => $appointment, 'status' => 'booked']);
        $this->get($path)->assertOk()->assertSee('160.000')->assertSee('Đã xác nhận');
        $this->get('/admin/requests?unanswered=1')->assertOk()->assertDontSee('Kiểm tra vòi nước');
        $this->post($path.'/cancel', [])->assertSessionHasErrors('reason');
        $this->delete($path, [])->assertSessionHasErrors('confirm');
        $this->delete($path, ['confirm' => '1', 'delete_reason' => 'Khách yêu cầu xóa'])->assertRedirect('/admin/requests');
        $this->assertDatabaseHas('appointments', ['id' => $appointment, 'status' => 'cancelled', 'cancelled_by' => $admin->id]);
        $this->assertDatabaseHas('service_requests', ['id' => $job, 'status' => 'cancelled', 'active_appointment_id' => null]);
        $this->get('/admin/requests')->assertOk()->assertDontSee('Kiểm tra vòi nước');
        $this->get('/admin/requests?moderation=deleted')->assertOk()->assertSee('Kiểm tra vòi nước');
        $this->get($path)->assertOk()->assertSee('Khách yêu cầu xóa')->assertSee('Đã xóa');
        $this->get($photo)->assertOk();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/requests/'.$job)->assertNotFound();
    }
}
