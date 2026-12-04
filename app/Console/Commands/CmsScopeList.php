<?php

namespace App\Console\Commands;

use App\Services\ScopeService;
use App\Services\WriteLock;
use Illuminate\Console\Command;

/** The client's scope categories (feedback of November 2026). Run it again after importing older data. */
class CmsScopeList extends Command
{
    private const NAMES = [
        'Brand Strategy & Positioning', 'Brand Communication Strategy', 'Marketing Comms Strategy & Planning',
        'Corporate Branding', 'Personal Branding', 'Campaign', 'Brand Experience & Events', 'Event Production & Operations',
        'Social Media Management', 'PR & Media Relations', 'Performance Marketing', 'Out-of-Home',
        'Brand Identity & Collaterals', 'Creative & Content Development', 'Photography', 'Videography', 'Web & Digital Experience',
    ];

    /** Old categories that live on under a new name. The others that are not listed above are deleted. */
    private const RENAMES = [
        'Brand Identity' => 'Brand Identity & Collaterals',
        'Brand Experience' => 'Brand Experience & Events',
        'Event Production' => 'Event Production & Operations',
        'Event Operations' => 'Event Production & Operations',
    ];

    protected $signature = 'cms:scope-list {--force : Do not ask first}';

    protected $description = 'Replace the scope list with the 17 categories';

    public function handle(WriteLock $lock, ScopeService $scope): int
    {
        if (! $this->option('force') && ! $this->confirm('Replace the scope list? Works lose the categories that are not in the new list.')) {
            return self::FAILURE;
        }
        $lock->run(fn () => $scope->replaceList(self::NAMES, self::RENAMES, 'setup'));
        $this->info('The scope list has '.count(self::NAMES).' categories. Publish to show the change on the website.');

        return self::SUCCESS;
    }
}
