<?php

namespace App\Console\Commands;

use App\Services\Importer;
use Illuminate\Console\Command;
use Throwable;

class CmsImport extends Command
{
    protected $signature = 'cms:import
        {data? : The old CMS\'s getData answer, saved as JSON}
        {media? : The folder with the downloaded uploads}
        {--site= : content/site.json of the website repository (what is live today)}
        {--force : Replace changes made in this CMS that the file doesn\'t have}';

    protected $description = 'Replace the CMS content with the old CMS data, or with the website content';

    public function handle(Importer $importer): int
    {
        $data = $this->argument('data');
        if (! $this->option('site') || ($data && ! $this->argument('media'))) {
            $this->error('Give --site=path/to/content/site.json, and with a data file also the uploads folder.');

            return self::FAILURE;
        }

        try {
            $counts = $importer->run($this->option('site'), $data, $this->argument('media'), (bool) $this->option('force'));
        } catch (Throwable $e) {
            report($e);
            $this->error("Nothing was imported. {$e->getMessage()}");

            return self::FAILURE;
        }

        foreach ($counts as $what => $count) {
            $this->line("$what: $count");
        }

        return self::SUCCESS;
    }
}
