<?php

namespace App\Services\Marketing;

/**
 * The questions shown on the public FAQ page and in its search-engine markup.
 */
class MarketingFaqs
{
    /**
     * @return array<int, array{question:string, answer:string}>
     */
    public function all(): array
    {
        return [
            [
                'question' => 'What is AccoNova?',
                'answer' => 'AccoNova is a web-based business management platform that connects CRM, finance, invoicing, inventory, purchasing, teams, reporting, approvals and AI-assisted workflows in one workspace.',
            ],
            [
                'question' => 'Is AccoNova an ERP or a CRM?',
                'answer' => 'It combines both. AccoNova manages customer and supplier relationships while also covering operational ERP workflows such as invoices, payments, inventory, purchasing, staff operations and reporting.',
            ],
            [
                'question' => 'Who is AccoNova designed for?',
                'answer' => 'AccoNova is designed for small and growing businesses that want one connected system instead of separate tools for customers, money, inventory, staff and operational reporting.',
            ],
            [
                'question' => 'Does AccoNova support invoicing and payments?',
                'answer' => 'Yes. AccoNova supports sales and purchase documents, receipts, payments, allocation workflows, customer advances, collections and finance reporting.',
            ],
            [
                'question' => 'Can AccoNova manage inventory and multiple warehouses?',
                'answer' => 'Yes. The platform includes products, inventory, warehouses, transfers, stock movements, production workflows and inventory intelligence features.',
            ],
            [
                'question' => 'Does AccoNova include reporting and dashboards?',
                'answer' => 'Yes. It includes operational dashboards, reporting tools, aging reports, KPI tracking, trend comparisons and configurable report-building workflows.',
            ],
            [
                'question' => 'How does AccoNova AI work?',
                'answer' => 'AccoNova AI is designed to work through permission-checked business tools so users can ask questions and get help from the data and workflows they are authorized to access.',
            ],
            [
                'question' => 'Can teams have different permissions?',
                'answer' => 'Yes. AccoNova supports organization roles, granular permissions, approvals and controlled access so people can work with the areas relevant to their responsibilities.',
            ],
            [
                'question' => 'Can I migrate existing business data?',
                'answer' => 'AccoNova includes import workflows for several business areas and is designed to support migration of structured historical data such as parties, products and financial records.',
            ],
            [
                'question' => 'Can I change plans as my company grows?',
                'answer' => 'Yes. AccoNova plans are designed for different team sizes and capacity needs, with additional seats, storage and AI capacity available as required.',
            ],
        ];
    }
}
