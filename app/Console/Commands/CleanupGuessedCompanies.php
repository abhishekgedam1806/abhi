<?php

namespace App\Console\Commands;

use App\Services\AI\CompanySanitizerService;
use Illuminate\Console\Command;

class CleanupGuessedCompanies extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'companies:cleanup-guessed';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear synthetic www.<company>.com websites, placeholder emails, and unverified badges on auto-created company stubs';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(CompanySanitizerService $sanitizer)
    {
        $stats = $sanitizer->cleanupGuessedCompanies();

        $this->info(sprintf(
            'Scanned %d companies — Websites cleared: %d, Emails sanitized: %d, Verified flags reset: %d',
            $stats['scanned'],
            $stats['websites_cleared'],
            $stats['emails_sanitized'],
            $stats['unverified_reset']
        ));

        return 0;
    }
}
