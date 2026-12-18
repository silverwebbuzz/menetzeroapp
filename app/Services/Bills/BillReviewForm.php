<?php

namespace App\Services\Bills;

use Illuminate\Validation\Rule;

/**
 * The edit-and-approve form on a read bill, shared by the client test page
 * and the public demo so a correction means the same thing on both.
 */
class BillReviewForm
{
    /** @param  list<string>  $actions */
    public static function rules(array $actions): array
    {
        return [
            'action' => ['required', Rule::in($actions)],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'supplier_emirate' => ['required', Rule::in(BillExtractor::EMIRATES)],
            'account_number' => ['nullable', 'string', 'max:191'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'total_amount' => ['nullable', 'numeric'],
            'lines' => ['array'],
            'lines.*.category' => ['required', Rule::in(BillExtractor::CATEGORIES)],
            'lines.*.quantity' => ['nullable', 'numeric'],
            'lines.*.unit' => ['required', Rule::in(BillExtractor::UNITS)],
            'lines.*.remove' => ['nullable', 'boolean'],
            'reviewer_name' => ['nullable', 'string', 'max:191'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Apply the submitted edits to the bill as it stands. Starts from the
     * current version so fields the form does not show (meter numbers,
     * readings, confidence) carry over.
     */
    public static function apply(array $data, array $validated): array
    {
        foreach (['supplier_name', 'supplier_emirate', 'account_number', 'period_start', 'period_end', 'total_amount'] as $field) {
            $data[$field] = $validated[$field] ?? null;
        }
        if ($data['total_amount'] !== null) {
            $data['total_amount'] = (float) $data['total_amount'];
        }

        $lines = [];
        foreach (array_values($data['lines'] ?? []) as $i => $line) {
            $edit = $validated['lines'][$i] ?? null;
            if ($edit === null) {
                $lines[] = $line;
                continue;
            }
            if (!empty($edit['remove'])) {
                continue;
            }
            $line['category'] = $edit['category'];
            $line['unit'] = $edit['unit'];
            $line['quantity'] = isset($edit['quantity']) && $edit['quantity'] !== '' ? (float) $edit['quantity'] : null;
            $lines[] = $line;
        }
        $data['lines'] = $lines;

        return $data;
    }
}
