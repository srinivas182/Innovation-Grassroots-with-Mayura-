<?php

namespace App\Modules\Ecosystem\Support;

/**
 * Server-rendered page metadata for public pages, so search engines and AI
 * answer engines see titles, descriptions and structured data without running
 * JavaScript.
 */
final class Seo
{
    public const SITE_NAME = 'Grassroots Enterprise';

    public const DESCRIPTION = 'South Africa\'s innovation and investment ecosystem: free courses, vetted mentors, team workspaces and mentor-approved pitches to investors.';

    /**
     * @param  list<array<string, mixed>>  $jsonLd
     * @return array{title: string, description: string, canonical: string, image: string, jsonLd: list<array<string, mixed>>}
     */
    public static function page(string $title, ?string $description = null, array $jsonLd = []): array
    {
        return [
            'title' => $title === self::SITE_NAME ? $title : $title.' · '.self::SITE_NAME,
            'description' => $description ?? self::DESCRIPTION,
            'canonical' => url()->current(),
            'image' => url('/logo.svg'),
            'jsonLd' => $jsonLd,
        ];
    }

    /** @return array<string, mixed> */
    public static function organization(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => self::SITE_NAME,
            'url' => url('/'),
            'logo' => url('/logo.svg'),
            'description' => self::DESCRIPTION,
            'areaServed' => ['@type' => 'Country', 'name' => 'South Africa'],
        ];
    }

    /** @return array<string, mixed> */
    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => self::SITE_NAME,
            'url' => url('/'),
            'inLanguage' => 'en-ZA',
        ];
    }

    /**
     * @param  list<array{question: string, answer: string}>  $faqs
     * @return array<string, mixed>
     */
    public static function faqPage(array $faqs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $f): array => [
                '@type' => 'Question',
                'name' => $f['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']],
            ], $faqs),
        ];
    }
}
