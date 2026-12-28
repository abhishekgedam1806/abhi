<?php

namespace App\Services;

use App\Blog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BlogImportService
{
    private const DATA_FILE = 'data/jobnbiz_blog_articles_2027.json';

    /**
     * Load prepared blog articles from the bundled JSON dataset.
     *
     * @return array<int, array<string, mixed>>
     */
    public function loadArticles(): array
    {
        $path = database_path(self::DATA_FILE);
        if (!is_file($path)) {
            throw new \RuntimeException('Prepared blog dataset not found at ' . $path);
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON in prepared blog dataset: ' . json_last_error_msg());
        }

        return $decoded;
    }

    /**
     * Count how many prepared articles are not yet present in the blogs table.
     */
    public function pendingCount(): int
    {
        if (!Schema::hasTable('blogs')) {
            return 0;
        }

        $articles = $this->loadArticles();
        $slugs = array_values(array_filter(array_column($articles, 'slug')));
        if (empty($slugs)) {
            return 0;
        }

        $existing = Blog::whereIn('slug', $slugs)->pluck('slug')->all();

        return count(array_diff($slugs, $existing));
    }

    /**
     * Count already-imported prepared articles missing featured image or embedded infographic.
     */
    public function pendingImageSyncCount(): int
    {
        if (!Schema::hasTable('blogs')) {
            return 0;
        }

        $articles = $this->loadArticles();
        $slugs = array_values(array_filter(array_column($articles, 'slug')));
        if (empty($slugs)) {
            return 0;
        }

        $count = 0;
        $existingBlogs = Blog::whereIn('slug', $slugs)->get(['slug', 'image', 'content']);
        foreach ($existingBlogs as $blog) {
            if (empty($blog->image) || strpos((string) $blog->content, '-infographic.webp') === false) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Import missing prepared articles idempotently, optionally syncing media onto existing slugs.
     *
     * @return array{created: array<int, string>, updated: array<int, string>, skipped: array<int, string>}
     */
    public function import(bool $publish = false, bool $updateExisting = false): array
    {
        $articles = $this->loadArticles();
        $slugs = array_values(array_filter(array_column($articles, 'slug')));
        $existingBlogs = empty($slugs)
            ? collect()
            : Blog::whereIn('slug', $slugs)->get()->keyBy('slug');

        $columns = array_flip(Schema::getColumnListing('blogs'));
        $created = [];
        $updated = [];
        $skipped = [];

        DB::transaction(function () use ($articles, $existingBlogs, $columns, $publish, $updateExisting, &$created, &$updated, &$skipped) {
            foreach ($articles as $item) {
                $slug = trim((string) ($item['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }

                $existing = $existingBlogs->get($slug);
                if ($existing) {
                    if (!$updateExisting) {
                        $skipped[] = $slug;
                        continue;
                    }

                    $needsUpdate = empty($existing->image) || strpos((string) $existing->content, '-infographic.webp') === false;
                    if (!$needsUpdate) {
                        $skipped[] = $slug;
                        continue;
                    }

                    $existing->image = (string) ($item['image'] ?? $existing->image ?? '');
                    $existing->content = (string) ($item['content'] ?? $existing->content);
                    $existing->save();
                    $updated[] = $slug;
                    continue;
                }

                $attributes = [
                    'heading'           => $item['heading'] ?? '',
                    'slug'              => $slug,
                    'cate_id'           => '',
                    'content'           => $item['content'] ?? '',
                    'image'             => (string) ($item['image'] ?? ''),
                    'featured'          => 0,
                    'is_published'      => $publish ? 1 : 0,
                    'lang'              => $item['lang'] ?? 'en',
                    'focus_keyword'     => $item['focus_keyword'] ?? null,
                    'meta_title'        => $item['meta_title'] ?? null,
                    'meta_keywords'     => $item['meta_keywords'] ?? null,
                    'meta_descriptions' => $item['meta_descriptions'] ?? null,
                    'canonical_url'     => null,
                    'robots_index'      => $item['robots_index'] ?? 'index',
                    'robots_follow'     => $item['robots_follow'] ?? 'follow',
                    'twitter_card'      => $item['twitter_card'] ?? 'summary_large_image',
                    'author_name'       => $item['author_name'] ?? 'Abhishek Sharma',
                    'author_title'      => $item['author_title'] ?? 'Career Consultant & Lead Editor',
                    'author_bio'        => $item['author_bio'] ?? null,
                ];

                $blog = new Blog();
                foreach ($attributes as $column => $value) {
                    if (isset($columns[$column])) {
                        $blog->{$column} = $value;
                    }
                }
                $blog->save();

                $created[] = $slug;
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }
}
