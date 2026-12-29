<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\PostService;
use Illuminate\Console\Command;

/**
 * เผยแพร่โพสต์ที่ตั้งเวลาไว้เมื่อถึงกำหนด — ตั้งไว้ทุกนาทีใน routes/console.php
 *
 * ก่อนหน้านี้ไม่มีใครเรียก PostService::publishScheduledPost() เลย โพสต์ที่ตั้งเวลาไว้
 * จึงค้าง is_published = 0 ตลอดไป และไม่เคยขึ้นฟีดเลยแม้เลยกำหนดไปแล้ว
 */
class PublishScheduledPosts extends Command
{
    protected $signature = 'posts:publish-scheduled';

    protected $description = 'Publish scheduled posts whose time has come.';

    public function handle(PostService $posts): int
    {
        $published = 0;

        Post::query()
            ->where('is_scheduled', true)
            ->where('is_published', false)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->chunkById(100, function ($due) use ($posts, &$published) {
                foreach ($due as $post) {
                    $posts->publishScheduledPost($post);
                    $published++;
                }
            });

        $this->info("Published {$published} scheduled post(s).");

        return self::SUCCESS;
    }
}
