<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\NewsThumbnails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SampleNewsSeeder extends Seeder
{
    public function run(NewsThumbnails $thumbnails): void
    {
        $author = User::where('is_admin', true)->whereNotNull('email_verified_at')
            ->whereNull('suspended_at')->orderBy('id')->value('id');
        if (! $author) {
            $this->command->warn('Cần tài khoản quản trị đang hoạt động để đăng tin mẫu.');

            return;
        }

        $posts = [
            [
                'slug' => 'mau-chuan-bi-truoc-khi-goi-tho',
                'title' => 'Nên chuẩn bị gì trước khi gọi thợ đến nhà?',
                'summary' => 'Mô tả hiện trạng, chụp ảnh và ghi thời gian bạn có thể tiếp thợ.',
                'body' => "Ghi lại vị trí xảy ra sự cố, thời điểm bạn phát hiện và tình trạng hiện tại. Chụp một ảnh tổng thể để thợ thấy vị trí, rồi chụp cận cảnh nếu điều kiện cho phép.\n\nKhi đăng tin, chọn khu vực và để lại số điện thoại liên hệ. Trước buổi hẹn, thống nhất phí khảo sát, phạm vi công việc dự kiến và giờ thợ có thể đến.",
            ],
            [
                'slug' => 'mau-dau-hieu-ro-nuoc-trong-nha',
                'title' => 'Nhận biết sớm rò rỉ nước trong nhà',
                'summary' => 'Vệt ẩm mới, mùi ẩm hoặc hóa đơn nước tăng có thể là dấu hiệu cần kiểm tra.',
                'body' => "Quan sát các vị trí dễ thấy như bên dưới chậu rửa, quanh bồn cầu và chân tường. Ghi lại vị trí, thời điểm và chụp ảnh vệt ẩm để so sánh nếu tình trạng thay đổi.\n\nNếu chưa rõ nguyên nhân, gửi hình ảnh hiện trạng cho thợ sửa nước để họ chuẩn bị trước buổi khảo sát.",
            ],
            [
                'slug' => 'mau-thong-nhat-gia-truoc-khi-sua',
                'title' => 'Những khoản nên hỏi trước khi chốt lịch sửa',
                'summary' => 'Hỏi rõ phí khảo sát, tiền công, vật tư và cách xử lý chi phí phát sinh.',
                'body' => "Đề nghị thợ ghi rõ phần việc nào đã nằm trong báo giá và vật tư do bên nào chuẩn bị. Hỏi phí khảo sát được tính thế nào nếu bạn đồng ý sửa ngay.\n\nNếu cần thêm công việc sau khi kiểm tra hiện trạng, hai bên nên xác nhận phạm vi và chi phí mới trước khi làm.",
            ],
        ];
        $now = now();
        DB::table('posts')->insertOrIgnore(array_map(fn (array $post) => $post + [
            'author_id' => $author, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ], $posts));

        $images = [
            'mau-chuan-bi-truoc-khi-goi-tho' => 'hero-installation.png',
            'mau-dau-hieu-ro-nuoc-trong-nha' => 'hero-repair.png',
            'mau-thong-nhat-gia-truoc-khi-sua' => 'hero-installation.png',
        ];
        foreach ($images as $slug => $asset) {
            $id = DB::table('posts')->where('slug', $slug)->value('id');
            $path = base_path('../app/assets/'.$asset);
            if ($id && is_file($path) && ! DB::table('post_thumbnails')->where('post_id', $id)->exists()) {
                DB::table('post_thumbnails')->insertOrIgnore([
                    'post_id' => $id, ...$thumbnails->prepare(file_get_contents($path)),
                ]);
            }
        }
    }
}
