<?php

namespace App\Console\Commands;

use App\Services\PostService;
use Illuminate\Console\Command;

class SendDuePosts extends Command
{
    protected $signature = 'posts:send-due';

    protected $description = "Vaqti kelgan (admin paneldan rejalashtirilgan) postlarni yuboradi";

    public function handle(PostService $posts): int
    {
        $this->info('Yuborildi: ' . $posts->sendDue());

        return self::SUCCESS;
    }
}
