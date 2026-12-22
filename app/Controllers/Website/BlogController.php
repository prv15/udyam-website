<?php

declare(strict_types=1);

namespace App\Controllers\Website;

use App\Core\Controller;
use App\Models\AdminRecord;
use App\Services\PageService;

class BlogController extends Controller
{
    public function __construct(
        private readonly AdminRecord $records,
        private readonly PageService $pages
    ) {
    }

    public function show(string $slug): void
    {
        $all = $this->records->publishedForModule('blog', 60);
        $article = null;
        $related = [];

        foreach ($all as $item) {
            $itemSlug = (string) ($item['slug'] ?? '');
            $itemId = (string) ($item['id'] ?? '');
            if ($article === null && ($itemSlug === $slug || (ctype_digit($slug) && $itemId === $slug))) {
                $article = $item;
            } else {
                $related[] = $item;
            }
        }

        if ($article === null) {
            $this->abort404();
        }

        $chrome = $this->pages->siteChrome();
        $title = (string) ($article['title'] ?? 'Insight');

        $this->view('website/blog', [
            'title' => $title . ' | Udyam Ventures',
            'metaDescription' => (string) ($article['excerpt'] ?? ''),
            'article' => $article,
            'related' => array_slice($related, 0, 3),
            'header' => $chrome['header'],
            'footer' => $chrome['footer'],
            'bodyClass' => 'udyam-home inner-website-page',
        ]);
    }
}
