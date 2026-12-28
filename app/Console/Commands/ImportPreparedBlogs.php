<?php

namespace App\Console\Commands;

use App\Services\BlogImportService;
use Illuminate\Console\Command;

class ImportPreparedBlogs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'blogs:import {--publish : Publish imported articles immediately instead of saving as drafts}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import the 6 prepared JobNBiz career & hiring blog articles into the blogs table';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(BlogImportService $importer)
    {
        $publish = (bool) $this->option('publish');
        $result = $importer->import($publish);

        $statusLabel = $publish ? 'published' : 'draft';
        foreach ($result['created'] as $slug) {
            $this->info("Created ({$statusLabel}): {$slug}");
        }
        foreach ($result['skipped'] as $slug) {
            $this->line("Skipped (already exists): {$slug}");
        }

        $this->info(sprintf(
            'Done. Created: %d, Skipped: %d',
            count($result['created']),
            count($result['skipped'])
        ));

        return 0;
    }
}
