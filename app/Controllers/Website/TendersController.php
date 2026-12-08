<?php

declare(strict_types=1);

namespace App\Controllers\Website;

use App\Core\Controller;
use App\Core\Request;
use App\Models\AdminRecord;
use App\Services\PageService;

final class TendersController extends Controller
{
    public function __construct(
        private readonly AdminRecord $records,
        private readonly PageService $pages,
        private readonly Request $request
    ) {
    }

    public function index(): void
    {
        $chrome = $this->pages->siteChrome();
        $cmsPage = $this->pages->getPage('notice-tender');
        $cmsSections = $cmsPage ? $this->pages->sections((int) $cmsPage['id']) : [];

        $type = strtolower(trim($this->request->string('type', 'all')));
        if (!in_array($type, ['all', 'tender', 'notice', 'corrigendum'], true)) {
            $type = 'all';
        }

        $timeline = strtolower(trim($this->request->string('timeline', 'all')));
        if (!in_array($timeline, ['all', 'open', 'upcoming', 'closed'], true)) {
            $timeline = 'all';
        }

        $authority = trim($this->request->string('authority', $this->request->string('invited_by')));

        $filters = [
            'q' => mb_substr(trim($this->request->string('q')), 0, 120),
            'type' => $type,
            'region' => mb_substr(trim($this->request->string('region')), 0, 120),
            'authority' => mb_substr($authority, 0, 160),
            'timeline' => $timeline,
        ];

        $perPage = $this->request->integer('per_page', 12);
        if (!in_array($perPage, [12, 24, 50], true)) {
            $perPage = 12;
        }

        $total = $this->records->publicTendersTotal($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, $this->request->integer('page', 1)));

        $this->view('website/tenders', [
            'title' => 'Notices & Tenders | Udyam Ventures',
            'metaDescription' => 'Browse active tenders, government notices, corrigenda, issuing authorities, deadlines, and official documents on Udyam Ventures.',
            'metaKeywords' => 'tenders, notices, corrigendum, government opportunities, Udyam Ventures',
            'bodyClass' => 'udyam-home inner-website-page',
            'header' => $chrome['header'] ?? [],
            'footer' => $chrome['footer'] ?? [],
            'hero' => $cmsSections['page_hero'] ?? [],
            'cta' => $cmsSections['page_cta'] ?? [],
            'tenders' => $this->records->publicTenders($page, $perPage, $filters),
            'total' => $total,
            'page' => $page,
            'totalPages' => $pages,
            'perPage' => $perPage,
            'filters' => $filters,
            'stats' => $this->records->publicTenderStats(),
            'filterOptions' => $this->records->publicTenderFilterOptions(),
        ]);
    }

    public function show(int $id): void
    {
        $tender = $this->records->findPublicTender($id);
        if ($tender === null) {
            $this->abort404();
        }

        $chrome = $this->pages->siteChrome();
        $cmsPage = $this->pages->getPage('notice-tender');
        $cmsSections = $cmsPage ? $this->pages->sections((int) $cmsPage['id']) : [];

        $related = array_values(array_filter(
            $this->records->publicTenders(1, 4, ['timeline' => 'all']),
            static fn (array $item): bool => (int) ($item['id'] ?? 0) !== $id
        ));
        $related = array_slice($related, 0, 3);

        $fullTitle = trim((string) ($tender['title'] ?? 'Opportunity Brief'));

        $this->view('website/tender-detail', [
            'title' => $fullTitle . ' | Notices & Tenders | Udyam Ventures',
            'metaDescription' => mb_substr($fullTitle, 0, 155),
            'bodyClass' => 'udyam-home inner-website-page',
            'header' => $chrome['header'] ?? [],
            'footer' => $chrome['footer'] ?? [],
            'hero' => $cmsSections['page_hero'] ?? [],
            'tender' => $tender,
            'related' => $related,
        ]);
    }
}
