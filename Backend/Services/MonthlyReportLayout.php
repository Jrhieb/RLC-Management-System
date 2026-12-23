<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Page setup and output shared by the monthly sheets' print, PDF and preview. */
final class MonthlyReportLayout
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'format' => ['required', Rule::in(['preview', 'print', 'pdf', 'csv'])],
            'caseworker' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'caseworker')],
            'pages' => ['nullable', 'regex:/^[1-9][0-9]{0,5}(?:-[1-9][0-9]{0,5})?$/D'],
            'paper' => ['sometimes', Rule::in(['a4', 'letter', 'legal'])],
            'per_sheet' => ['sometimes', Rule::in(['1', '2'])],
            'margins' => ['sometimes', Rule::in(['default', 'narrow', 'wide'])],
            'color' => ['sometimes', Rule::in(['color', 'grayscale'])],
            'scale' => ['sometimes', Rule::in(['75', '90', '100'])],
            'headers' => ['sometimes', 'boolean'],
            'backgrounds' => ['sometimes', 'boolean'],
            'csv_headers' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>
     */
    public static function data(array $rows, array $layout): array
    {
        $pages = array_chunk($rows, 20) ?: [[]];
        $pageCount = count($pages);
        if (isset($layout['pages'])) {
            $range = array_map('intval', explode('-', $layout['pages']));
            $first = $range[0];
            $last = $range[1] ?? $first;
            abort_if($last < $first || $last > $pageCount, 422, "Choose a page range between 1 and {$pageCount}.");
            $pages = array_slice($pages, $first - 1, $last - $first + 1, preserve_keys: true);
        }
        $perSheet = max(1, (int) ($layout['per_sheet'] ?? 1));

        return [
            'sheets' => array_chunk($pages, $perSheet, preserve_keys: true),
            'pageCount' => $pageCount,
            'perSheet' => $perSheet,
            'paper' => $layout['paper'] ?? 'a4',
            'marginMm' => match ($layout['margins'] ?? 'default') {
                'narrow' => 5,
                'wide' => 12,
                default => 9,
            },
            'scale' => (int) ($layout['scale'] ?? 100),
            'grayscale' => ($layout['color'] ?? 'color') === 'grayscale',
            'showHeaders' => (bool) ($layout['headers'] ?? false),
            'showBackgrounds' => (bool) ($layout['backgrounds'] ?? true),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function respond(string $view, array $data, int $beneficiaries, string $filename): Response
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($data['preview']) {
            $headers['X-Beneficiary-Count'] = (string) $beneficiaries;
            $headers['X-Report-Page-Count'] = (string) $data['pageCount'];
        }
        if ($data['print'] || $data['preview']) {
            return response()->view($view, $data, 200, $headers);
        }

        return Pdf::loadView($view, $data)
            ->setPaper($data['paper'], 'landscape')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false)
            ->download($filename)
            ->withHeaders($headers);
    }
}
