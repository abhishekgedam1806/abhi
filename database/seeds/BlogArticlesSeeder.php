<?php

use App\Services\BlogImportService;
use Illuminate\Database\Seeder;

class BlogArticlesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $result = (new BlogImportService())->import(false);

        if ($this->command) {
            $this->command->info(sprintf(
                'BlogArticlesSeeder: created %d draft(s), skipped %d existing.',
                count($result['created']),
                count($result['skipped'])
            ));
        }
    }
}
