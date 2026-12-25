<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Marketing\SolutionPages;
use Illuminate\View\View;

class MarketingSolutionController extends Controller
{
    public function __construct(private SolutionPages $pages) {}

    public function smallBusinessErp(): View
    {
        return $this->render($this->pages->smallBusinessErp());
    }

    public function crm(): View
    {
        return $this->render($this->pages->crm());
    }

    public function inventory(): View
    {
        return $this->render($this->pages->inventory());
    }

    public function invoicing(): View
    {
        return $this->render($this->pages->invoicing());
    }

    public function reporting(): View
    {
        return $this->render($this->pages->reporting());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(array $data): View
    {
        return view('marketing.pages.solution', $data);
    }
}
