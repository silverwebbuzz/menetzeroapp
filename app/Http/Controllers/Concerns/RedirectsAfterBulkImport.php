<?php

namespace App\Http\Controllers\Concerns;

use App\Support\ImportDuplicateGuard;
use Illuminate\Http\RedirectResponse;

/**
 * The message after a Scope 1 & 2 or Scope 3 file import.
 */
trait RedirectsAfterBulkImport
{
    /**
     * @param  array{imported: int, skipped: int, errors: array<int, string>, duplicates?: array<int, int>, repeats?: array<int, int>}  $result
     */
    protected function redirectAfterBulkImport(array $result, string $label): RedirectResponse
    {
        $errors = $result['errors'];
        $duplicates = $result['duplicates'] ?? [];
        $repeats = $result['repeats'] ?? [];

        $notes = $errors;
        if ($duplicates) {
            $notes[] = 'Already saved, so not added again: row ' . ImportDuplicateGuard::rowList($duplicates)
                . '. If these are new entries that only look the same, upload just these rows with "Also import rows that look already saved" ticked.';
        }
        if ($repeats) {
            $notes[] = 'Imported, but the same as an earlier row in the file: row ' . ImportDuplicateGuard::rowList($repeats)
                . '. Delete the extra entry if this was a mistake.';
        }

        $savedNote = count($duplicates) . (count($duplicates) === 1 ? ' row was' : ' rows were') . ' already saved and not added again.';

        if ($result['imported'] === 0) {
            $page = redirect()->route('quick-input.bulk-import.index')->with('import_errors', $notes);

            // Uploading a file a second time is not a failure.
            return $duplicates && !$errors
                ? $page->with('success', "Nothing new to import. {$savedNote}")
                : $page->with('error', "{$label} import failed. " . implode(' ', array_slice($errors, 0, 5))
                    . ($duplicates ? " {$savedNote}" : ''));
        }

        $message = "Successfully imported {$result['imported']} {$label} " . ($result['imported'] === 1 ? 'entry' : 'entries') . '.';
        if ($duplicates) {
            $message .= " {$savedNote}";
        }
        if ($errors) {
            $message .= ' ' . count($errors) . ' row(s) had errors and were skipped.';
        }
        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} empty row(s) skipped.";
        }

        return redirect()->route('quick-input.index')->with('success', $message)->with('import_errors', $notes);
    }
}
