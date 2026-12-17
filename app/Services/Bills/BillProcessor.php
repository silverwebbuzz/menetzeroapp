<?php

namespace App\Services\Bills;

use App\Models\BillUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload -> store -> read -> calculate, for one bill.
 *
 * The file is saved and its row written before the model is called, so a bill
 * is kept even when reading it fails. Files go to the private disk under
 * bills/YYYY/MM and are never deleted here.
 */
class BillProcessor
{
    public const DISK = 'local';

    public function __construct(
        private readonly BillExtractor $extractor,
        private readonly BillEmissionCalculator $calculator,
    ) {
    }

    public function store(UploadedFile $file, array $attributes = []): BillUpload
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = $file->storeAs('bills/' . now()->format('Y/m'), Str::uuid() . '.' . $extension, self::DISK);

        return BillUpload::create($attributes + [
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'disk' => self::DISK,
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'status' => BillUpload::STATUS_PENDING,
        ]);
    }

    public function process(BillUpload $upload): BillUpload
    {
        try {
            $contents = Storage::disk($upload->disk)->get($upload->path);
            if ($contents === null) {
                throw new BillExtractionException('The uploaded file could not be found.');
            }

            $result = $this->extractor->extract($contents, $upload->mime_type);

            $upload->fill([
                'status' => BillUpload::STATUS_EXTRACTED,
                'extraction' => $result['data'],
                'reviewed_data' => null,
                'calculation' => $this->calculator->calculate($result['data']),
                'error' => null,
                'model' => $result['model'],
                'input_tokens' => $result['usage']['input_tokens'],
                'output_tokens' => $result['usage']['output_tokens'],
                'cache_write_tokens' => $result['usage']['cache_write_tokens'],
                'cache_read_tokens' => $result['usage']['cache_read_tokens'],
                'cost_usd' => $result['cost_usd'],
                'duration_ms' => $result['duration_ms'],
                'extracted_at' => now(),
            ])->save();
        } catch (BillExtractionException $e) {
            $upload->update(['status' => BillUpload::STATUS_FAILED, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Bill processing failed', ['bill_upload_id' => $upload->id, 'error' => $e->getMessage()]);
            $upload->update(['status' => BillUpload::STATUS_FAILED, 'error' => 'Something went wrong while reading this bill. Please try again.']);
        }

        return $upload;
    }

    /** Save a reviewer's corrections and recalculate from them. */
    public function review(BillUpload $upload, array $data, string $status, ?string $reviewer, ?string $notes): BillUpload
    {
        $upload->fill([
            'reviewed_data' => $data,
            'calculation' => $this->calculator->calculate($data),
            'status' => $status,
            'reviewer_name' => $reviewer,
            'review_notes' => $notes,
            'reviewed_at' => in_array($status, [BillUpload::STATUS_APPROVED, BillUpload::STATUS_REJECTED], true) ? now() : null,
        ])->save();

        return $upload;
    }
}
