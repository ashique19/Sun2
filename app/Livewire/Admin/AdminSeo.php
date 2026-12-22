<?php

namespace App\Livewire\Admin;

use App\Services\Seo\SeoAuditService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.admin')]
class AdminSeo extends Component
{
    public string $issueFilter = 'missing_title';

    public string $pageSpeedUrl = '';

    public ?string $pageSpeedError = null;

    public ?string $pageSpeedMessage = null;

    public function mount(): void
    {
        $this->pageSpeedUrl = rtrim((string) config('app.url', 'https://sundoritoma.com'), '/');
    }

    public function setFilter(string $filter): void
    {
        $allowed = [
            'missing_title',
            'missing_description',
            'title_length',
            'description_length',
            'duplicate_titles',
            'missing_image',
            'missing_alt',
            'categories_missing_copy',
        ];

        if (in_array($filter, $allowed, true)) {
            $this->issueFilter = $filter;
        }
    }

    public function runPageSpeed(SeoAuditService $audit, string $strategy = 'mobile'): void
    {
        $this->pageSpeedError = null;
        $this->pageSpeedMessage = null;

        $url = trim($this->pageSpeedUrl);
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->pageSpeedError = 'Please enter a valid URL (e.g. https://sundoritoma.com).';

            return;
        }

        $strategy = in_array($strategy, ['mobile', 'desktop'], true) ? $strategy : 'mobile';

        try {
            $result = $audit->runPageSpeed($url, $strategy);
            if (! ($result['ok'] ?? false)) {
                $this->pageSpeedError = (string) ($result['error'] ?? 'PageSpeed request failed.');

                return;
            }

            $this->pageSpeedMessage = ucfirst($strategy).' PageSpeed check updated.';
        } catch (\Throwable $e) {
            $this->pageSpeedError = 'PageSpeed check failed: '.$e->getMessage();
        }
    }

    public function render(SeoAuditService $audit)
    {
        $summary = $audit->summary();
        $issues = $audit->issues($this->issueFilter, 40);
        $pageSpeed = $audit->cachedPageSpeed();

        return view('livewire.admin.admin-seo', [
            'summary' => $summary,
            'issues' => $issues,
            'pageSpeed' => $pageSpeed,
        ])->title('SEO Analysis — Admin');
    }
}
