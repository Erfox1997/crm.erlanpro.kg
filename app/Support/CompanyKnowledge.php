<?php

namespace App\Support;

use App\Models\Company;

class CompanyKnowledge
{
    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return ['about', 'products', 'promotions', 'services', 'notes'];
    }

    /**
     * @return array{about: string, products: string, promotions: string, services: string, notes: string}
     */
    public static function fromCompany(Company $company): array
    {
        $stored = is_array($company->settings) ? ($company->settings['knowledge'] ?? []) : [];
        $stored = is_array($stored) ? $stored : [];

        $knowledge = [];
        foreach (self::keys() as $key) {
            $knowledge[$key] = trim((string) ($stored[$key] ?? ''));
        }

        return $knowledge;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{about: string, products: string, promotions: string, services: string, notes: string}
     */
    public static function normalize(array $input): array
    {
        $knowledge = [];
        foreach (self::keys() as $key) {
            $knowledge[$key] = trim((string) ($input[$key] ?? ''));
        }

        return $knowledge;
    }

    public static function prompt(Company $company): string
    {
        $knowledge = self::fromCompany($company);
        $labels = [
            'about' => 'О компании',
            'products' => 'Продукция',
            'promotions' => 'Акции',
            'services' => 'Услуги',
            'notes' => 'Дополнительно',
        ];

        $blocks = [];
        foreach ($labels as $key => $label) {
            if ($knowledge[$key] === '') {
                continue;
            }

            $blocks[] = $label.":\n".$knowledge[$key];
        }

        if ($blocks === []) {
            return '';
        }

        $name = trim((string) $company->name);
        $header = $name !== '' ? 'Компания: '.$name : 'Сведения о компании';

        return $header."\n\n".implode("\n\n", $blocks);
    }
}
