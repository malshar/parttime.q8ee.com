<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\User;
use App\Services\Attestations\AttestationDocument;
use App\Services\Attestations\PdfConverter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An instructor's complete file for one term as a single PDF: the Check List, every document on
 * the checklist (uploaded this term or on file from an earlier one, rejected copies left out) and
 * the (kh-3) attestation of every month. Word files and images are converted to PDF first. When
 * the files cannot be joined (Ghostscript missing, a file that cannot be converted or read), the
 * same files are returned as a ZIP instead, so the download never fails for one bad scan.
 */
class Dossier
{
    public function __construct(
        private ApplicationWorkflow $workflow,
        private ChecklistDocument $checklist,
        private AttestationDocument $attestations,
        private PdfConverter $converter,
        private PdfMerger $merger,
    ) {}

    /** @return array{path: string, merged: bool} a file under generated/tmp, for the caller to send and delete */
    public function build(Application $application, User $by): array
    {
        $disk = Storage::disk('local');
        $dir = 'generated/tmp/dossier-'.$application->id.'-'.Str::random(12);
        $disk->makeDirectory($dir);
        $work = $disk->path($dir);
        $output = $disk->path($dir.'-out');

        try {
            $files = $this->collect($application, $by, $work);

            $converted = $this->converter->convertMany(array_values(array_filter($files, fn ($f) => ! $this->isPdf($f))));
            foreach ($files as $i => $file) {
                if (($converted[$file] ?? null) !== null) {
                    @unlink($file);
                    $files[$i] = $converted[$file];
                }
            }

            $allPdf = array_filter($files, fn ($f) => ! $this->isPdf($f)) === [];
            if ($allPdf && $this->merger->merge($files, $output.'.pdf')) {
                return ['path' => $output.'.pdf', 'merged' => true];
            }

            $zip = new \ZipArchive;
            $zip->open($output.'.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach ($files as $file) {
                if (! $zip->addFile($file, basename($file))) {
                    throw new \RuntimeException('Failed to add a file to the instructor file.');
                }
            }
            $zip->close();

            return ['path' => $output.'.zip', 'merged' => false];
        } catch (\Throwable $e) {
            @unlink($output.'.pdf');
            @unlink($output.'.zip');
            throw $e;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** @return list<string> the files in their final order, copied into $work under numbered ASCII names */
    private function collect(Application $application, User $by, string $work): array
    {
        $files = [];
        $place = function (string $source, string $name, bool $move) use (&$files, $work): void {
            $target = sprintf('%s/%02d-%s', $work, count($files) + 1, $name);
            $move ? File::move($source, $target) : File::copy($source, $target);
            $files[] = $target;
        };

        $place($this->checklist->build($application, $by), 'checklist.docx', true);

        foreach ($this->workflow->checklist($application) as $code => $row) {
            /** @var ?Document $head */
            $head = $row['document'] ?? $row['source'];
            if ($head === null || $head->status === Document::STATUS_REJECTED) {
                continue;
            }
            foreach ($head->parts()->get() as $part) {
                $source = Storage::disk('local')->path($part->path);
                if (! is_file($source)) {
                    continue;
                }
                $ext = strtolower(pathinfo($part->path, PATHINFO_EXTENSION)) ?: 'pdf';
                $place($source, "{$code}-{$part->part}.{$ext}", false);
            }
        }

        $months = $application->attestations()->with('weeks', 'application.instructor', 'application.term')
            ->orderBy('year')->orderBy('month')->get();
        if ($months->isNotEmpty()) {
            $place($this->attestations->combinedDocx($months), 'attestation.docx', true);
        }

        return $files;
    }

    private function isPdf(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }
}
