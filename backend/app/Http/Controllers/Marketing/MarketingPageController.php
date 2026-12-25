<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Marketing\MarketingFaqs;
use App\Services\Marketing\MarketingSeo;
use App\Services\Marketing\PricingPlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public marketing site pages. Titles, markup and copy live in the Marketing services.
 */
class MarketingPageController extends Controller
{
    public function __construct(private MarketingSeo $seo) {}

    public function home(Request $request): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect('/app');
        }

        return $this->render('home', '/', 'AccoNova | ERP, CRM, Invoicing, Inventory & AI for Growing Businesses',
            'Run customers, sales, invoices, payments, inventory, teams, reports and AI-assisted workflows from one connected business platform built for growing companies.',
            [$this->seo->organization(), $this->seo->website(), $this->seo->software()]);
    }

    public function about(): View
    {
        return $this->render('about', '/about', 'About AccoNova | One Connected Business Management Platform',
            'Learn why AccoNova brings CRM, ERP, finance, inventory, team operations, reporting and business intelligence into one connected workspace.',
            [$this->seo->organization(), $this->seo->breadcrumb('About', '/about')]);
    }

    public function features(): View
    {
        return $this->render('features', '/features', 'AccoNova Features | ERP, CRM, Finance, Inventory, Reports & AI',
            'Explore AccoNova features for customer management, invoicing, payments, inventory, purchasing, teams, reporting, approvals, automation and AI-assisted decisions.',
            [$this->seo->software(), $this->seo->breadcrumb('Features', '/features')]);
    }

    public function pricing(PricingPlans $pricing): View
    {
        $plans = $pricing->all();

        return $this->render('pricing', '/pricing', 'AccoNova Pricing | Flexible ERP & Business Management Plans',
            'Compare AccoNova pricing for small and growing businesses. Choose a plan for CRM, invoicing, inventory, reporting, permissions, automation and AI.',
            [array_merge($this->seo->software(), ['offers' => $pricing->offers($plans)]), $this->seo->breadcrumb('Pricing', '/pricing')],
            compact('plans'));
    }

    public function security(): View
    {
        return $this->render('security', '/security', 'AccoNova Security | Tenant Isolation, Permissions & Auditability',
            'See how AccoNova is designed around organization isolation, role-based permissions, auditability, safe workflows and controlled access to business data.',
            [$this->seo->breadcrumb('Security', '/security')]);
    }

    public function faq(MarketingFaqs $questions): View
    {
        $faqs = $questions->all();

        return $this->render('faq', '/faq', 'AccoNova FAQ | ERP, CRM, Invoicing, Inventory & AI Questions',
            'Answers to common questions about AccoNova ERP and CRM software, invoicing, inventory, reporting, teams, AI, pricing, setup and data migration.',
            [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => collect($faqs)->map(fn (array $faq): array => [
                        '@type' => 'Question',
                        'name' => $faq['question'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
                    ])->all(),
                ],
                $this->seo->breadcrumb('FAQ', '/faq'),
            ],
            compact('faqs'));
    }

    public function contact(): View
    {
        return $this->render('contact', '/contact', 'Contact AccoNova | Sales, Product & Support Enquiries',
            'Contact AccoNova about product questions, pricing, migration, sales or support. Tell us what your business needs and our team can follow up.',
            [
                ['@context' => 'https://schema.org', '@type' => 'ContactPage', 'name' => 'Contact AccoNova', 'url' => $this->seo->absolute('/contact')],
                $this->seo->breadcrumb('Contact', '/contact'),
            ]);
    }

    public function privacy(): View
    {
        return $this->render('privacy', '/privacy', 'AccoNova Privacy Policy',
            'Read the AccoNova privacy policy covering account information, business data, service operations, security, retention and privacy choices.',
            [$this->seo->breadcrumb('Privacy', '/privacy')]);
    }

    public function terms(): View
    {
        return $this->render('terms', '/terms', 'AccoNova Terms of Service',
            'Read the terms that govern access to and use of the AccoNova business management service.',
            [$this->seo->breadcrumb('Terms', '/terms')]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $extra
     */
    private function render(string $view, string $path, string $title, string $description, array $schema = [], array $extra = []): View
    {
        return view('marketing.pages.'.$view, $this->seo->page($path, $title, $description, $schema, $extra));
    }
}
