<?php

namespace App\Console\Commands;

use App\Services\MediaService;
use App\Services\WriteLock;
use Illuminate\Console\Command;

class CmsSweep extends Command
{
    protected $signature = 'cms:sweep';

    protected $description = 'Delete uploads that were never saved into anything, a day after they came in';

    public function handle(WriteLock $lock, MediaService $media): int
    {
        $this->info('Deleted '.$lock->run(fn () => $media->sweepAbandoned()).' unused upload(s).');

        return self::SUCCESS;
    }
}
