<?php

namespace App\Http\Controllers;

use App\Site\Pages;
use App\Site\PublishedContent;
use App\Site\Text;
use Illuminate\Contracts\View\View;

/** The public website. It only ever reads what was published. */
class SiteController extends Controller
{
    private const HOME_WORKS = 4;

    private const LEGAL = ['privacy' => 'Privacy policy', 'terms' => 'Terms and conditions'];

    public function __construct(private PublishedContent $content, private Pages $pages) {}

    public function home(): View
    {
        $content = $this->content->current();
        $featured = array_slice(array_values(array_filter($content['works'], fn ($work) => $work['featured'])), 0, self::HOME_WORKS);

        return view('site.home', [
            'home' => true,
            'base' => '',
            'cards' => array_map($this->pages->card(...), $featured),
            'clients' => $content['clients'],
            'meta' => [
                'title' => 'Up+Above — A strategic creative company',
                'description' => 'We are your uprising brain+butter partner that helps you and your brand upscale by connecting strategy with purpose. Upward thinking. Above creating.',
                'ogTitle' => 'Up+Above — A strategic creative company',
                'ogDescription' => 'Upward thinking. Above creating.',
                'ogImage' => 'assets/figma/banner.webp',
            ],
        ]);
    }

    public function works(): View
    {
        $works = $this->content->current()['works'];
        $names = array_map(fn ($work) => Text::plain($work['title']), array_slice($works, 0, 3));

        return view('site.works', [
            'home' => false,
            'base' => '',
            'cards' => array_map($this->pages->card(...), $works),
            'meta' => [
                'title' => 'All works — Up+Above',
                'description' => 'Case highlights from Up+Above: brand strategy, events and out-of-home campaigns for '
                    .($names ? Text::andList($names) : 'IFFINA+ 2025, Butter Baby and Labinak').'.',
                'ogTitle' => 'All works — Up+Above',
                'ogDescription' => 'Case highlights from Up+Above.',
                'ogImage' => 'assets/figma/banner.webp',
            ],
        ]);
    }

    public function work(string $slug): View
    {
        $work = collect($this->content->current()['works'])->firstWhere('slug', $slug);
        abort_unless($work !== null, 404);

        return view('site.work', [
            'home' => false,
            'base' => '../', // these pages sit one folder down
            'work' => $work,
            'title' => Text::plain($work['title']),
            'gallery' => $this->pages->gallery($work),
            'meta' => $this->pages->meta($work),
        ]);
    }

    /** The privacy policy and the terms. Their words are in the views, not in the CMS. */
    public function legal(string $page): View
    {
        $title = self::LEGAL[$page].' — Up+Above';

        return view("site.$page", [
            'home' => false,
            'base' => '',
            'legal' => true,
            'meta' => [
                'title' => $title,
                'description' => self::LEGAL[$page].' of the Up+Above website.',
                'ogTitle' => $title,
                'ogDescription' => 'Upward thinking. Above creating.',
                'ogImage' => 'assets/figma/banner.webp',
            ],
        ]);
    }
}
