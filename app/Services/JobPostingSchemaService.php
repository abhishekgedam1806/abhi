<?php

namespace App\Services;

use App\Job;
use App\Services\AI\CompanySanitizerService;
use Carbon\Carbon;

class JobPostingSchemaService
{
    private const COUNTRY_CODES = [
        'india' => 'IN',
        'united states' => 'US',
        'usa' => 'US',
        'united arab emirates' => 'AE',
        'uae' => 'AE',
        'united kingdom' => 'GB',
        'uk' => 'GB',
        'canada' => 'CA',
        'australia' => 'AU',
        'singapore' => 'SG',
        'germany' => 'DE',
        'saudi arabia' => 'SA',
        'qatar' => 'QA',
    ];

    /**
     * Build a schema.org JobPosting payload for active, non-expired jobs.
     * Returns null when the job is expired, inactive, or lacks mandatory employer/location data.
     *
     * @return array<string, mixed>|null
     */
    public function build(?Job $job): ?array
    {
        if (!$job || !(bool) $job->is_active || $job->isJobExpired()) {
            return null;
        }

        $title = $this->cleanText((string) $job->title);
        if ($title === '') {
            return null;
        }

        $company = $job->getCompany();
        $companyName = $company ? $this->cleanText((string) $company->name) : '';
        if ($companyName === '') {
            return null;
        }

        $postedAt = $job->created_at ?: $job->updated_at;
        if (empty($postedAt)) {
            return null;
        }

        $description = $this->buildDescription($job);
        if ($description === '') {
            return null;
        }

        $hiringOrg = [
            '@type' => 'Organization',
            'name' => $companyName,
        ];

        $companyWebsite = (!CompanySanitizerService::isLikelyFakeWebsite($company))
            ? $this->normalizeExternalEmployerUrl($company->website ?? '')
            : '';
        if ($companyWebsite !== '') {
            $hiringOrg['sameAs'] = $companyWebsite;
        }

        if (!empty($company->logo) && is_file(public_path('company_logos/' . $company->logo))) {
            $hiringOrg['logo'] = asset('company_logos/' . $company->logo);
        }

        $schema = [
            '@context' => 'https://schema.org/',
            '@type' => 'JobPosting',
            'title' => $title,
            'description' => $description,
            'identifier' => [
                '@type' => 'PropertyValue',
                'name' => $companyName,
                'value' => (string) $job->id,
            ],
            'datePosted' => Carbon::parse($postedAt)->toIso8601String(),
            'employmentType' => $this->mapEmploymentType($job),
            'hiringOrganization' => $hiringOrg,
            'directApply' => !$job->isExternalApply(),
        ];

        if (!empty($job->slug)) {
            $schema['url'] = route('job.detail', [$job->slug]);
        }

        $validThrough = $this->formatValidThrough($job->expiry_date);
        if ($validThrough !== null) {
            $schema['validThrough'] = $validThrough;
        }

        if (!$this->applyLocation($schema, $job)) {
            return null;
        }

        $salary = $this->buildBaseSalary($job);
        if ($salary !== null) {
            $schema['baseSalary'] = $salary;
        }

        return $schema;
    }

    /**
     * Check whether a job has an employer-confirmed salary that is publicly displayed on the page.
     */
    public function hasPublicConfirmedSalary(Job $job): bool
    {
        if ((bool) $job->hide_salary || $job->isExternalApply()) {
            return false;
        }

        $min = (float) ($job->salary_from ?? 0);
        $max = (float) ($job->salary_to ?? 0);

        return $min > 0 || $max > 0;
    }

    private function buildDescription(Job $job): string
    {
        $desc = $this->sanitizeHtml((string) ($job->description ?? ''));
        $benefits = $this->sanitizeHtml((string) ($job->benefits ?? ''));

        $plainDesc = trim(strip_tags($desc));
        $plainBenefits = trim(strip_tags($benefits));

        if ($plainDesc === '') {
            return '';
        }

        if ($plainBenefits !== '' && $plainBenefits !== $plainDesc) {
            $desc .= "\n<h3>Benefits</h3>\n" . $benefits;
        }

        return trim($desc);
    }

    private function sanitizeHtml(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Remove unsafe script/style elements while keeping Google-supported HTML tags
        $cleaned = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $trimmed);
        if (preg_match('/<(?:p|br|ul|ol|li|div|h[1-6]|strong|b|em|i)\b/i', $cleaned)) {
            return trim($cleaned);
        }

        return '<p>' . nl2br(htmlspecialchars($cleaned, ENT_NOQUOTES, 'UTF-8'), false) . '</p>';
    }

    private function formatValidThrough($expiryDate): ?string
    {
        if (empty($expiryDate)) {
            return null;
        }

        $dt = $expiryDate instanceof Carbon ? $expiryDate->copy() : Carbon::parse($expiryDate);
        if ($dt->format('H:i:s') === '00:00:00') {
            $dt->endOfDay();
        }

        return $dt->toIso8601String();
    }

    private function applyLocation(array &$schema, Job $job): bool
    {
        $city = $this->cleanText((string) $job->getCity('city'));
        $state = $this->cleanText((string) $job->getState('state'));
        $countryModel = $job->getCountry();
        $countryName = $countryModel ? $this->cleanText((string) ($countryModel->country ?? '')) : '';
        $countryCode = $this->resolveCountryCode($countryModel, $countryName);
        $street = $this->cleanText((string) ($job->area_name ?? ''));
        $postal = $this->cleanText((string) ($job->postal_code ?? ''));

        $address = ['@type' => 'PostalAddress'];
        if ($street !== '') {
            $address['streetAddress'] = $street;
        }
        if ($city !== '') {
            $address['addressLocality'] = $city;
        }
        if ($state !== '') {
            $address['addressRegion'] = $state;
        }
        if ($postal !== '') {
            $address['postalCode'] = $postal;
        }
        if ($countryCode !== '') {
            $address['addressCountry'] = $countryCode;
        } elseif ($countryName !== '') {
            $address['addressCountry'] = $countryName;
        }

        if ((bool) $job->is_freelance) {
            $schema['jobLocationType'] = 'TELECOMMUTE';
            $schema['applicantLocationRequirements'] = [
                '@type' => 'Country',
                'name' => $countryName !== '' ? $countryName : 'India',
            ];
            if ($city !== '' || $state !== '') {
                $schema['jobLocation'] = [
                    '@type' => 'Place',
                    'address' => $address,
                ];
            }
            return true;
        }

        // Physical roles require at least city, state, or country
        if ($city === '' && $state === '' && empty($address['addressCountry'])) {
            return false;
        }

        $schema['jobLocation'] = [
            '@type' => 'Place',
            'address' => $address,
        ];

        return true;
    }

    private function resolveCountryCode($countryModel, string $countryName): string
    {
        if ($countryModel) {
            foreach (['sort_name', 'iso_code', 'code'] as $prop) {
                if (!empty($countryModel->{$prop}) && preg_match('/^[A-Za-z]{2}$/', trim((string) $countryModel->{$prop}))) {
                    return strtoupper(trim((string) $countryModel->{$prop}));
                }
            }
        }

        $lower = strtolower($countryName);
        return self::COUNTRY_CODES[$lower] ?? '';
    }

    private function mapEmploymentType(Job $job): string
    {
        $typeName = strtolower(trim((string) $job->getJobType('job_type')));

        if ($typeName !== '') {
            if (strpos($typeName, 'full') !== false) {
                return 'FULL_TIME';
            }
            if (strpos($typeName, 'part') !== false) {
                return 'PART_TIME';
            }
            if (strpos($typeName, 'contract') !== false || strpos($typeName, 'freelance') !== false) {
                return 'CONTRACTOR';
            }
            if (strpos($typeName, 'temp') !== false) {
                return 'TEMPORARY';
            }
            if (strpos($typeName, 'intern') !== false) {
                return 'INTERN';
            }
            if (strpos($typeName, 'volunteer') !== false) {
                return 'VOLUNTEER';
            }
            if (strpos($typeName, 'per diem') !== false || strpos($typeName, 'daily') !== false) {
                return 'PER_DIEM';
            }
            return 'OTHER';
        }

        $idMap = [
            1 => 'FULL_TIME',
            2 => 'PART_TIME',
            3 => 'CONTRACTOR',
            4 => 'TEMPORARY',
            5 => 'INTERN',
        ];

        return $idMap[(int) $job->job_type_id] ?? 'OTHER';
    }

    private function buildBaseSalary(Job $job): ?array
    {
        if (!$this->hasPublicConfirmedSalary($job)) {
            return null;
        }

        $min = (float) ($job->salary_from ?? 0);
        $max = (float) ($job->salary_to ?? 0);

        $valueSpec = ['@type' => 'QuantitativeValue', 'unitText' => $this->mapSalaryUnit($job)];
        if ($min > 0 && $max > 0 && $min != $max) {
            $valueSpec['minValue'] = min($min, $max);
            $valueSpec['maxValue'] = max($min, $max);
        } else {
            $valueSpec['value'] = $min > 0 ? $min : $max;
        }

        return [
            '@type' => 'MonetaryAmount',
            'currency' => $this->normalizeCurrency((string) ($job->salary_currency ?? '')),
            'value' => $valueSpec,
        ];
    }

    private function mapSalaryUnit(Job $job): string
    {
        $period = strtolower(trim((string) $job->getSalaryPeriod('salary_period')));

        if (strpos($period, 'year') !== false || strpos($period, 'annu') !== false) {
            return 'YEAR';
        }
        if (strpos($period, 'week') !== false) {
            return 'WEEK';
        }
        if (strpos($period, 'day') !== false || strpos($period, 'daily') !== false) {
            return 'DAY';
        }
        if (strpos($period, 'hour') !== false) {
            return 'HOUR';
        }

        return 'MONTH';
    }

    private function normalizeCurrency(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '' || $clean === '₹' || stripos($clean, 'rs') === 0 || strcasecmp($clean, 'inr') === 0) {
            return 'INR';
        }
        if ($clean === '$') {
            return 'USD';
        }
        if (preg_match('/^[A-Za-z]{3}$/', $clean)) {
            return strtoupper($clean);
        }

        return 'INR';
    }

    private function normalizeExternalEmployerUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || strpos($host, 'jobnbiz.com') !== false) {
            return '';
        }

        return $url;
    }

    private function cleanText(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8')));
    }
}
